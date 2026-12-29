#!/usr/bin/env python3
"""Exercise native nested disclosure controls and real fragment navigation in Chrome."""
import pathlib
import shutil
import subprocess
import tempfile

root = pathlib.Path(__file__).resolve().parents[1]
chrome = next((p for n in ['google-chrome', 'chromium', 'chromium-browser'] if (p := shutil.which(n))), None)
if not chrome:
    raise SystemExit('Chromium required')
fixture = subprocess.check_output(['php', '-r', '''
require 'core/http.php'; require 'modules/materials/rich.php';
$article=material_toc_document('<h1>Часть I</h1><h2>Раздел</h2><h3>Детали</h3><h2>Следующий раздел</h2><h1>Часть II</h1>',42);
echo '<nav class="material-toc" aria-label="Оглавление">';
material_toc_list($article['entries'],$article['roots']);
echo '</nav><article class="article-body" style="margin-top:1000px">'.$article['html'].'</article>';
'''], cwd=root, text=True)
script = '''
<script>
(()=>{
  const checks={};
  const finish=()=>{document.body.dataset.result=Object.values(checks).every(Boolean)?'PASS':'FAIL '+JSON.stringify(checks);};
  try {
    const nodes=document.querySelectorAll('.material-toc details'),outer=nodes[0],inner=nodes[1];
    checks.initial=nodes.length===2&&!outer.open&&!inner.open;
    checks.linkColor=getComputedStyle(outer.querySelector('summary a')).color==='rgb(23, 95, 168)';
    checks.block=getComputedStyle(document.querySelector('.material-toc')).display==='block';
    outer.querySelector('summary').click();
    checks.outer=outer.open&&!inner.open;
    inner.querySelector('summary').click();
    const link=inner.querySelector('ul a'),target=link.getAttribute('href');
    checks.inner=inner.open&&!!document.querySelector(target);
    const verify=()=>{
      checks.link=location.hash===target&&outer.open&&inner.open;
      outer.querySelector('summary').click();
      checks.collapse=!outer.open;
      checks.width=document.documentElement.scrollWidth<=innerWidth+1;
      finish();
    };
    // Fragment navigation is a separate browser task; test it after hashchange.
    addEventListener('hashchange',verify,{once:true});
    link.click();
    if(location.hash===target){removeEventListener('hashchange',verify);verify();}
    else{setTimeout(()=>{if(!('link' in checks)){removeEventListener('hashchange',verify);verify();}},250);}
  } catch(error) {document.body.dataset.result='FAIL '+error.message;}
})();
</script>
'''
with tempfile.TemporaryDirectory() as d:
    path = pathlib.Path(d) / 'fixture.html'
    path.write_text('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><link rel="stylesheet" href="'+(root/'assets/css/main.css').as_uri()+'"><body>'+fixture+script+'</body>', encoding='utf8')
    for width in (500,1200):
        r = subprocess.run([chrome,'--headless','--no-sandbox','--disable-gpu','--virtual-time-budget=1000',f'--window-size={width},900','--dump-dom',path.as_uri()],capture_output=True,text=True,timeout=30)
        assert r.returncode == 0 and 'data-result="PASS"' in r.stdout, (r.stdout[:1500],r.stdout[-700:],r.stderr[-600:])
        print('PASS: material outline in Chromium at',width)
