#!/usr/bin/env python3
import hashlib
import importlib.util
import json
import subprocess
import tempfile
import unittest
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location("builder", ROOT / "tools" / "build-update.py")
builder = importlib.util.module_from_spec(spec)
spec.loader.exec_module(builder)


class PackageBuilderTest(unittest.TestCase):
    def test_build_and_verify(self):
        with tempfile.TemporaryDirectory() as tmp:
            repo = Path(tmp) / "repo"
            repo.mkdir()
            def git(*args):
                return subprocess.check_output(["git", "-C", str(repo), *args], stderr=subprocess.DEVNULL).decode().strip()
            def put(path, content):
                p = repo / path
                p.parent.mkdir(parents=True, exist_ok=True)
                p.write_text(content, encoding="utf-8")
            def commit(message):
                git("add", "-A")
                git("-c", "user.name=Test", "-c", "user.email=test@example.invalid", "commit", "-qm", message)
                return git("rev-parse", "HEAD")
            git("init", "-q")
            put("core/bootstrap.php", "<?php\nconst CMS_VERSION = '3.3.0';\nconst CMS_SCHEMA_VERSION = 22;\n")
            for path in ("core/migrations.php", "admin/index.php", "index.php", "admin/obsolete.php"):
                put(path, "<?php\n")
            put("site/config/local.php", "must not appear in ZIP")
            put("uploads/photo.jpg", "private fixture")
            old = commit("old")
            put("core/bootstrap.php", "<?php\nconst CMS_VERSION = '3.3.1';\nconst CMS_SCHEMA_VERSION = 23;\n")
            (repo / "admin/obsolete.php").unlink()
            put("admin/new.php", "<?php\n")
            put("database/upgrade/023.json", '[{"op":"add_column","table":"cms_materials","column":"example","type":"TEXT"}]')
            new = commit("new")
            out = Path(tmp) / "update.zip"
            checksum = builder.build(repo, old, new, out)
            self.assertEqual(checksum, hashlib.sha256(out.read_bytes()).hexdigest())
            with zipfile.ZipFile(out) as archive:
                manifest = json.loads(archive.read("manifest.json"))
                self.assertEqual(manifest["delete"], ["admin/obsolete.php"])
                self.assertEqual(manifest["from_schema"], 22)
                self.assertEqual(manifest["to_schema"], 23)
                self.assertEqual(set(archive.namelist()), {"manifest.json"} | {"core/" + p for p in manifest["files"]})
                self.assertTrue(all("site/" not in n and "uploads/" not in n for n in archive.namelist()))
            result = subprocess.run(["php", "-r", 'require $argv[1]; $r=update_package_inspect($argv[2],$argv[3],"3.3.0",22); echo $r["to"];', str(ROOT / "modules/site/update-package.php"), str(out), checksum], check=True, capture_output=True, text=True)
            self.assertEqual(result.stdout, "3.3.1")
            with self.assertRaises(FileExistsError):
                builder.build(repo, old, new, out)
            with self.assertRaises(ValueError):
                builder.build(repo, new, old, Path(tmp) / "downgrade.zip")


if __name__ == "__main__":
    unittest.main()
