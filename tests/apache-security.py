#!/usr/bin/env python3
"""Run against local Apache (no PHP, no real credentials, no external requests)."""
import http.client
import os
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
import time

ROOT = Path(__file__).resolve().parents[1]
APACHE = os.environ.get("ARZ_APACHE", shutil.which("apache2") or "")
MODULES = Path(os.environ.get("ARZ_APACHE_MODULES", "/usr/lib/apache2/modules"))
if not APACHE:
    raise SystemExit("Set ARZ_APACHE to apache2 executable")
protected = [
    "site/config/install.key", "site/config/local.php", "site/config/.core-update-pending", "site/config/.core-update-test/old-1",
    "site/backups/security-probe.txt", "site/logs/security-probe.txt",
    "site/uploads/probe.php", "site/uploads/probe.jpg.php", "site/uploads/probe.png",
    "uploads/probe.phtml", "core/probe.php", "database/probe.sql", "tools/probe.php",
    "tests/probe.php", "config/local.php", "extensions/probe.php", ".git/config",
    ".env", "cms-backup-test.json", "db.sql", "error.log", "index.php.bak",
    "site/themes/probe.php.jpg", "site/themes/test_theme/templates/material.php", "site/themes/test_theme/theme.json", "site/config/.theme-backup-test_theme/probe.php", "site/extensions/probe.php",
]
with tempfile.TemporaryDirectory(prefix="arz-apache-") as d:
    tmp = Path(d)
    for rewrite in (False, True):
        # Test a subdirectory install too. Omit nested rules deliberately
        # for protected files to test the root fallback.
        web = tmp / "www"; web.mkdir(exist_ok=True)
        site = web / "cms"; site.mkdir(exist_ok=True)
        for path in protected + ["assets/test.css", "index.html", "index.php"]:
            p = site / path; p.parent.mkdir(parents=True, exist_ok=True); p.write_text("harmless probe")
        for path in ["", "site", "site/themes"]:
            shutil.copyfile(ROOT / path / ".htaccess", site / path / ".htaccess")
        with socket.socket() as s:
            s.bind(("127.0.0.1", 0)); port = s.getsockname()[1]
        mods = ["mpm_event", "authz_core", "alias"]
        if rewrite:
            mods.append("rewrite")
        (tmp / "httpd.conf").write_text(
            f'ServerRoot "{tmp}"\nListen 127.0.0.1:{port}\nServerName localhost\n'
            + "".join(f'LoadModule {m}_module "{MODULES}/mod_{m}.so"\n' for m in mods)
            + f'DocumentRoot "{web}"\nErrorLog "{tmp}/error.log"\nPidFile "{tmp}/pid"\n'
            + f'<Directory "{web}">\nAllowOverride All\nRequire all granted\n</Directory>\n'
        )
        with (tmp / "startup.log").open("w+") as log:
            process = subprocess.Popen([APACHE, "-f", str(tmp / "httpd.conf"), "-X"], stdout=log, stderr=log)
            try:
                def get(path):
                    conn = http.client.HTTPConnection("127.0.0.1", port, timeout=5)
                    try:
                        conn.request("GET", "/cms/" + path)
                        response = conn.getresponse(); response.read()
                        return response.status
                    finally:
                        conn.close()
                for _ in range(50):
                    try:
                        get("index.html"); break
                    except OSError:
                        time.sleep(.1)
                for path in protected:
                    assert get(path) in (403, 404), (rewrite, path, get(path))
                assert get("index.html") == 200
                assert get("assets/test.css") == 200
                # No PHP handler is loaded here: a 200 for rewritten endpoints
                # proves Apache reaches the harmless index.php fixture.
                assert get("index.php?seo=sitemap")==200
                assert get("robots.txt")== (200 if rewrite else 404)
                assert get("sitemap.xml")== (200 if rewrite else 404)
                for name in ("robots.txt","sitemap.xml"):
                    (site/name).write_text("existing static file")
                    conn=http.client.HTTPConnection("127.0.0.1",port,timeout=5)
                    try:
                        conn.request("GET","/cms/"+name)
                        response=conn.getresponse()
                        assert response.status==200 and response.read()==b"existing static file"
                    finally:
                        conn.close()
                        (site/name).unlink()
                print("PASS: SEO endpoints and existing files with rewrite="+str(rewrite))
                print("PASS: Apache", "with rewrite" if rewrite else "without rewrite", len(protected), "blocked paths")
            except BaseException:
                log.seek(0); print(log.read())
                if (tmp / "error.log").exists():
                    print((tmp / "error.log").read_text()[-5000:])
                raise
            finally:
                process.terminate(); process.wait(timeout=10)
