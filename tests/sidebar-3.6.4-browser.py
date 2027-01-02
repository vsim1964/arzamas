#!/usr/bin/env python3
"""CSS regression for a Macrohistory-like view block and unified material shell."""
import json, pathlib, re, shutil, subprocess, tempfile
from html import unescape
ROOT=pathlib.Path(__file__).resolve().parents[1]
CHROME=next((p for n in ('google-chrome','chromium','chromium-browser') if (p:=shutil.which(n))),None)
if not CHROME:
    raise SystemExit('Chromium required')
styles=['assets/css/main.css','themes/base/style.css']
prefix=''.join(f'<link rel="stylesheet" href="{(ROOT/p).as_uri()}">' for p in styles)
# Reproduce the actual installed Macrohistory rule and CSS loading order.
prefix+='<style>:root{--cms-surface:#fff;--cms-background:#f0eee9;--cms-text:#333;--cms-radius:12px;--cms-sidebar-width:240px}.theme-macrohistory.composed-page .region-right>[data-block-kind="view"]{padding:0;overflow:hidden}</style>'
prefix+=''.join(f'<link rel="stylesheet" href="{(ROOT/p).as_uri()}">' for p in ['assets/css/rich-editor.css','assets/css/layout-appearance.css'])
body='''<main class="cms-composition-main"><div class="cms-composition-columns has-right"><div class="cms-composition-content"><section class="site-block" data-block-kind="material_text"><div class="article-body rich-content"><h1>Первый заголовок</h1><h2>Следующий заголовок</h2></div></section></div><aside class="cms-composition-side cms-composition-right" data-region="right"><section class="site-block" data-block-kind="material_field"><dl class="custom-values"><dt>Автор</dt><dd>Автор текста</dd></dl></section><section class="site-block" data-block-kind="taxonomy"><div class="taxonomy-inline"><a>Первый</a>, <a>Второй</a></div></section></aside></div></main><aside class="region-right"><section class="site-block" data-block-kind="view"><h2 class="block-title">Последние материалы</h2><ul class="view-list"><li class="view-item">Первый</li><li class="view-item">Второй</li></ul></section></aside>'''
probe='''<script>const s=(e,p)=>getComputedStyle(e,p),q=x=>document.querySelector(x);let a=q('.cms-composition-right'),first=a.firstElementChild,last=a.lastElementChild;let checks={start:s(q('.rich-content h1')).marginTop==='0px',internal:parseFloat(s(q('.rich-content h2')).marginTop)>0,border:s(first,'::after').borderBottomWidth==='1px',padding:s(first).paddingBottom==='10px',noLast:s(last,'::after').content==='none',list:s(q('.region-right .view-list')).paddingLeft==='15px',gap:s(q('.region-right .view-item+.view-item')).borderTopWidth==='1px',grid:window.innerWidth>=821?s(q('.cms-composition-columns')).gridTemplateColumns.split(' ').length===2:s(q('.cms-composition-columns')).gridTemplateColumns.split(' ').length===1};let node=document.createElement('pre');node.id='result';node.textContent=JSON.stringify(checks);document.body.append(node);</script>'''
with tempfile.TemporaryDirectory() as d:
    p=pathlib.Path(d)/'fixture.html'
    p.write_text(f'<!doctype html><html><meta charset="utf-8">{prefix}<body class="public-theme theme-macrohistory composed-page" data-page-scope="material" data-layout-appearance="unified">{body}{probe}</body></html>')
    for width in (1280,768,390):
        proc=subprocess.run([CHROME,'--headless','--no-sandbox','--disable-gpu','--disable-dev-shm-usage','--allow-file-access-from-files',f'--window-size={width},900','--dump-dom',p.as_uri()],capture_output=True,text=True,check=True,timeout=45)
        results=json.loads(unescape(re.search(r'<pre id="result">(.*?)</pre>',proc.stdout).group(1)))
        assert all(results.values()),(width,results)
        print(f'PASS: {width}px {results}')
