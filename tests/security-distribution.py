#!/usr/bin/env python3
"""Detect accidental tracked instance files and common secret patterns (not exhaustive)."""
import re
import subprocess
from pathlib import Path
ROOT = Path(__file__).resolve().parents[1]
files = subprocess.check_output(["git", "ls-files", "-z"], cwd=ROOT).decode().split("\0")
bad = []
instance = re.compile(r"^(?:site/(?:config|uploads|backups|logs|extensions|themes)|config|uploads|extensions)/", re.I)
secret_names = re.compile(r"(?:^|/)(?:local\.php(?:\..*)? |\.env(?:\..*)?|cms-backup-.*\.json|.*\.(?:pem|key|log|bak|zip|sha256))$", re.I | re.X)
tokens = re.compile(rb"(?:-----BEGIN (?:RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----|gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{40,}|AKIA[A-Z0-9]{16})")
for path in filter(None, files):
    if (instance.search(path) and not path.endswith("/.htaccess")) or secret_names.search(path):
        bad.append(path)
        continue
    p = ROOT / path
    if p.is_file() and p != Path(__file__):
        if tokens.search(p.read_bytes()):
            bad.append(path)
if bad:
    raise SystemExit("Potential confidential tracked files (paths only): " + ", ".join(bad))
print("PASS: tracked instance files and common secret signatures")
