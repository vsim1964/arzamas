#!/usr/bin/env python3
"""Exercise real PHP layout head and body with Chromium; optional live theme CSSOM JSON."""
import argparse, html, json, pathlib, re, shutil, subprocess, tempfile
ROOT=pathlib.Path(__file__).resolve().parents[1]
parser=argparse.ArgumentParser()
parser.add_argument('--theme-snapshot',type=pathlib.Path,help='JSON array of theme CSS and theme-css.php CSS, from a public site')
parser.add_argument('--chrome')
args=parser.parse_args()
chrome=args.chrome or next((p for n in ('google-chrome','chromium','chromium-browser') if (p:=shutil.which(n))),None)
if not chrome:
    raise SystemExit('Chromium required')
if args.theme_snapshot:
    snapshot=json.loads(args.theme_snapshot.read_text())
    theme,custom=(s['css'] for s in snapshot)
else:
    # Exact relevant declarations observed on macrohistory.ru, plus a palette.
    theme='.theme-macrohistory.composed-page .region-right > [data-block-kind="view"]{padding:0;overflow:hidden}.theme-macrohistory.composed-page .region-right > [data-block-kind="view"] > .block-title{padding:14px 15px 11px;margin:0;border-bottom:1px solid #ddd}'
    custom=':root{--cms-surface:#faf8f2;--cms-background:#eeeae0;--cms-text:#333;--cms-site-width:1140px;--cms-sidebar-width:240px;--cms-font:system-ui;--cms-heading-font:system-ui;--cms-font-size:16px;--cms-radius:8px}'
def page(scope,mode):
    source=subprocess.check_output(['php',str(ROOT/'tests/sidebar-3.6.5.php'),'--html',scope,mode],text=True)
    def inline(m):
        path=m[1].split('?')[0].lstrip('/')
        css=theme if path=='site/themes/macrohistory/style.css' else custom if path=='theme-css.php' else (ROOT/path).read_text()
        return '<style>'+css+'</style>'
    source=re.sub(r'<link rel="stylesheet" href="([^"]+)">',inline,source)
    return re.sub(r'<script src="[^"]+" defer></script>','',source)
probe="""<script>const f=document.querySelector('iframe');f.onload=()=>{const w=f.contentWindow,d=w.document,q=s=>d.querySelector(s),s=e=>w.getComputedStyle(e);const b=q('[data-block-id="6"]'),l=b.querySelector('.view-list'),i=l.children[1],center=q('[data-block-id="2"] .view-list'),mode=d.body.dataset.layoutAppearance||'theme';const checks={inset:s(l).paddingLeft===(mode==='theme'?'15px':'0px'),divider:s(i).borderTopWidth==='1px',gap:s(i).marginTop==='10px',noFirst:s(l.firstElementChild).borderTopWidth==='0px',center:s(center.children[1]).borderTopWidth==='0px'&&s(center).paddingLeft==='0px',noOverflow:d.documentElement.scrollWidth<=w.innerWidth+1};document.body.dataset.result=JSON.stringify(checks);};</script>"""
with tempfile.TemporaryDirectory() as tmp:
    path=pathlib.Path(tmp)/'fixture.html'
    for scope,mode in [('view','theme'),('term','theme'),('search','theme'),('view','cards'),('home','unified')]:
        for width in (1280,768,390):
            # iframe has an exact CSS viewport even on desktop Chrome's minimum window width.
            path.write_text('<!doctype html><meta charset="utf-8"><iframe width="'+str(width)+'" height="900" srcdoc="'+html.escape(page(scope,mode),quote=True)+'"></iframe>'+probe)
            res=subprocess.run([chrome,'--headless','--no-sandbox','--disable-gpu','--disable-dev-shm-usage','--allow-file-access-from-files','--window-size=1400,1000','--dump-dom',path.as_uri()],capture_output=True,text=True,timeout=40)
            match=re.search(r'data-result="([^"]+)"',res.stdout)
            assert res.returncode==0 and match,(scope,mode,width,res.stderr[-500:])
            result=json.loads(html.unescape(match[1]))
            assert all(result.values()),(scope,mode,width,result)
            print('PASS:',scope,mode,width,result)
