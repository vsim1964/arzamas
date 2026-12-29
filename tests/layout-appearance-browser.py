#!/usr/bin/env python3
"""Verify the actual template markup and CSS at desktop and mobile widths."""
import pathlib, shutil, subprocess, tempfile
root=pathlib.Path(__file__).resolve().parents[1]
chrome=next((p for n in ['google-chrome','chromium','chromium-browser'] if (p:=shutil.which(n))),None)
if not chrome:
    raise SystemExit('Chromium required')
js="""<script>
const el=id=>document.getElementById(id), s=id=>getComputedStyle(el(id)), rect=id=>el(id).getBoundingClientRect();
const shell=document.querySelector('.cms-composition-surface');
const unified=document.body.dataset.layoutAppearance==='unified';
const mobile=innerWidth<821;
const field=id=>getComputedStyle(el(id).querySelector('dl'));
const value=id=>getComputedStyle(el(id).querySelector('dd'));
const header=document.querySelector('.cms-composition-header');

const checks=[
 document.querySelectorAll('#title').length===1,
 document.documentElement.scrollWidth<=innerWidth+1,
 el('longread').querySelector('iframe').sandbox.contains('allow-scripts'),
 field('subtitle').borderTopWidth==='0px'&&field('subtitle').borderBottomWidth==='0px'&&field('subtitle').marginTop==='0px'&&field('subtitle').paddingTop==='0px',
 field('individual').borderTopWidth==='0px'&&field('group').borderTopWidth==='1px',
 s('individual').borderTopWidth==='2px'&&s('individual').marginTop==='10px',
 value('subtitle').fontSize==='20px'&&value('subtitle').fontFamily.includes('sans-serif'),
 !unified || (s('title').marginBottom==='8px'&&getComputedStyle(header).borderBottomWidth==='1px'&&rect('subtitle').top-rect('title').bottom<=9),

 unified ? !!shell && ['title','date','text','left','right','after'].every(id=>shell.contains(el(id))) && !shell.contains(el('bottom')) : !shell,
 unified ? s('title').backgroundColor==='rgba(0, 0, 0, 0)' && s('text').borderTopWidth==='0px' : s('title').backgroundColor==='rgb(255, 255, 255)' && s('text').borderTopWidth==='1px',
 !unified || (mobile ? rect('right').top>=rect('text').bottom : rect('right').left>=rect('text').right)
];
document.body.dataset.result=checks.every(Boolean)?'PASS':'FAIL:'+checks;
</script>"""
with tempfile.TemporaryDirectory() as d:
    p=pathlib.Path(d)/'fixture.html'
    for scope in ['home','material']:
        for appearance in ['unified','cards']:
            for width in [1200,500]:
                source=subprocess.check_output(['php',str(root/'tests/layout-appearance.php'),'--html',appearance,scope],text=True)
                p.write_text(source.replace('</body>',js+'</body>'),encoding='utf-8')
                res=subprocess.run([chrome,'--headless','--no-sandbox','--disable-gpu',f'--window-size={width},900','--dump-dom',p.as_uri()],capture_output=True,text=True,timeout=30)
                assert res.returncode==0 and 'data-result="PASS"' in res.stdout, (scope,appearance,width,res.stdout[-1200:],res.stderr[-500:])
                print('OK:',scope,appearance,width)
