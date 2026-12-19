#!/usr/bin/env python3
"""Build a core-only Arzamas update ZIP from two Git commits. Python 3.8+."""
import argparse
import hashlib
import io
import json
import re
import stat
import subprocess
import tarfile
import zipfile
from pathlib import Path

ROOT_FILES = set(".htaccess CHANGELOG.md README.md block-image.php catalog.php extension-asset.php image.php index.php logo.php material.php route.php search.php taxonomy.php term.php theme-css.php view.php views.php vocabulary.php".split())
CORE_DIRS = set("admin assets core database docs install modules packages tests themes tools".split())
REQUIRED = {"core/bootstrap.php", "core/migrations.php", "admin/index.php", "index.php"}
MAX_FILE = 16 * 1024 * 1024
MAX_TOTAL = 256 * 1024 * 1024
MAX_ARCHIVE = 64 * 1024 * 1024
MAX_ENTRIES = 4000


def allowed(path):
    if len(path) > 240 or not re.fullmatch(r"[A-Za-z0-9._/-]+", path):
        return False
    if re.search(r"(?:^|/)(?:local\.php(?:\..*)?|cms-backup-.*\.json|[^/]+\.(?:pem|key|log|bak|zip|sha256))$", path, re.I):
        return False
    parts = path.split("/")
    for part in parts:
        if (part in ("", ".", "..") or part.endswith(".")
            or re.match(r"^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)", part, re.I)
            or (part.startswith(".") and part != ".htaccess")):
            return False
    return path in ROOT_FILES if len(parts) == 1 else parts[0] in CORE_DIRS


def git(repo, *args):
    return subprocess.check_output(["git", "-c", "core.autocrlf=false", "-c", "core.eol=lf", "-C", str(repo), *args])


def snapshot(repo, ref):
    commit = git(repo, "rev-parse", "--verify", "--end-of-options", ref + "^{commit}").decode().strip()
    archive = git(repo, "archive", "--format=tar", commit)
    files = {}
    folded = set()
    total = 0
    with tarfile.open(fileobj=io.BytesIO(archive), mode="r:") as tar:
        for entry in tar:
            path = entry.name
            if entry.isdir():
                continue
            if path.split("/")[0] not in CORE_DIRS and path not in ROOT_FILES:
                continue
            if not allowed(path) or not entry.isfile() or path.lower() in folded:
                raise ValueError("Invalid core file: " + path)
            total += entry.size
            if entry.size > MAX_FILE or total > MAX_TOTAL or len(files) >= MAX_ENTRIES - 1:
                raise ValueError("Core snapshot exceeds package limits")
            files[path] = tar.extractfile(entry).read()
            folded.add(path.lower())
    if not REQUIRED <= files.keys():
        raise ValueError("Incomplete core snapshot")
    code = files["core/bootstrap.php"].decode("utf-8")
    v = re.search(r"(?m)^const CMS_VERSION\s*=\s*'(\d+\.\d+\.\d+)';", code)
    s = re.search(r"(?m)^const CMS_SCHEMA_VERSION\s*=\s*(\d+);", code)
    if not v or not s:
        raise ValueError("Cannot identify version/schema in bootstrap")
    return commit, v[1], int(s[1]), files


def build(repo, old_ref, new_ref, output):
    old_commit, old_v, old_s, old_files = snapshot(repo, old_ref)
    new_commit, new_v, new_s, new_files = snapshot(repo, new_ref)
    if tuple(map(int, new_v.split("."))) <= tuple(map(int, old_v.split("."))) or new_s < old_s:
        raise ValueError("Target must be a newer stable version with compatible schema")
    if new_s - old_s > 20:
        raise ValueError("Too many migrations")
    seen = set()
    for v in range(old_s + 1, new_s + 1):
        raw = new_files.get(f"database/upgrade/{v:03}.json", b"")
        if not raw or len(raw) > 65536:
            raise ValueError("Missing migration plan")
        plan = json.loads(raw)
        if not isinstance(plan, list) or not plan or len(plan) + len(seen) > 100:
            raise ValueError("Invalid migration plan")
        for op in plan:
            if (not isinstance(op, dict) or set(op) != {"op", "table", "column", "type"}
                or op["op"] != "add_column" or not re.fullmatch(r"cms_[a-z0-9_]{1,60}", op["table"])
                or op["table"] == "cms_schema_migrations" or not re.fullmatch(r"[a-z][a-z0-9_]{0,63}", op["column"])
                or op["type"] not in ("TEXT", "INT", "BIGINT", "VARCHAR(255)", "DATETIME", "TINYINT")
                or (op["table"], op["column"]) in seen):
                raise ValueError("Invalid migration operation")
            seen.add((op["table"], op["column"]))
    if any(p.lower() in {q.lower() for q in new_files} for p in old_files.keys() - new_files.keys()):
        raise ValueError("Case-only renames are not supported")
    manifest = {
        "format": "arzamas-update-v1",
        "from": old_v, "to": new_v, "from_schema": old_s, "to_schema": new_s,
        "source_commit": old_commit, "target_commit": new_commit,
        "source_files": {p: hashlib.sha256(old_files[p]).hexdigest() for p in sorted(old_files)},
        "files": {p: hashlib.sha256(new_files[p]).hexdigest() for p in sorted(new_files)},
        "delete": sorted(old_files.keys() - new_files.keys()),
    }
    raw = (json.dumps(manifest, indent=2, ensure_ascii=True) + "\n").encode()
    if len(raw) > 1024 * 1024 or len(raw) + sum(map(len, new_files.values())) > MAX_TOTAL:
        raise ValueError("Manifest or payload exceeds package limits")
    output = Path(output)
    with output.open("xb") as handle:
        try:
            with zipfile.ZipFile(handle, "w", compression=zipfile.ZIP_DEFLATED) as archive:
                for name, data in [("manifest.json", raw)] + [("core/" + p, new_files[p]) for p in sorted(new_files)]:
                    info = zipfile.ZipInfo(name, date_time=(1980, 1, 1, 0, 0, 0))
                    info.create_system = 3
                    info.external_attr = (stat.S_IFREG | 0o644) << 16
                    info.compress_type = zipfile.ZIP_DEFLATED
                    archive.writestr(info, data)
            if handle.tell() > MAX_ARCHIVE:
                raise ValueError("ZIP exceeds upload limit")
        except BaseException:
            handle.close()
            output.unlink()
            raise
    return hashlib.sha256(output.read_bytes()).hexdigest()


if __name__ == "__main__":
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("old_ref")
    p.add_argument("new_ref")
    p.add_argument("output", type=Path)
    p.add_argument("--repo", type=Path, default=Path(__file__).resolve().parents[1])
    a = p.parse_args()
    print(build(a.repo, a.old_ref, a.new_ref, a.output), a.output)
