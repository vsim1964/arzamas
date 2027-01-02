#!/usr/bin/env python3
"""Exercise the real PHP renderer and free-tag client in a headless browser."""
import os, pathlib, re, shutil, subprocess, tempfile
root=pathlib.Path(__file__).resolve().parents[1]
chrome=next((p for n in ('google-chrome','chromium','chromium-browser') if (p:=shutil.which(n))),None)
jsdom=os.environ.get('ARZ_TEST_JSDOM')
if not chrome and not jsdom:raise SystemExit('Chromium required (or ARZ_TEST_JSDOM for DOM-only testing)')
php="""require 'core/http.php';const CMS_VERSION='test';
require 'modules/taxonomy/free-tags.php';require 'modules/taxonomy/view.php';require 'modules/users/permissions.php';
$group=['id'=>10,'label'=>'Теги','terms'=>[['id'=>1,'label'=>'Капитализм','parent_id'=>null],['id'=>2,'label'=>'Макс Вебер','parent_id'=>null]],'free_tags'=>['enabled'=>true,'moderate'=>false,'autocomplete'=>true,'multiple'=>true,'roles'=>[]]];
render_taxonomy_fields([$group],[1],['id'=>1,'role'=>'administrator'],[10=>'Социальная теория']);"""
html=subprocess.check_output(['php','-r',php],cwd=root,text=True)
html=re.sub(r'<script src="[^"]*(?:taxonomy-dependencies|free-tags)\.js[^"]*" defer></script>','',html)
js='\n'.join((root/'assets/js'/f).read_text() for f in ('taxonomy-dependencies.js','free-tags.js'))
script="""<script>"""+js+r"""</script><script>
const form=document.querySelector('form'), entry=form.querySelector('[data-free-entry]'), chips=form.querySelector('[data-free-chips]'), original=form.querySelector('[data-free-input]'), checks=[];
const fd=()=>new FormData(form);
const type=(value,key)=>{entry.value=value;entry.dispatchEvent(new KeyboardEvent('keydown',{key,bubbles:true,cancelable:true}));};
checks.push(original.hidden&&chips.children.length===2&&entry.list.options.length===2);
type('макс вебер','Enter');
checks.push(fd().getAll('terms[]').join(',')==='1,2');
type('Элиты, Модернизация','Enter');
checks.push(fd().get('free_tags[10]')==='Социальная теория\nЭлиты\nМодернизация');
type('ЭЛИТЫ',',');
checks.push(chips.children.length===5);
Array.from(chips.children).find(b=>b.textContent.startsWith('Капитализм')).click();
checks.push(fd().getAll('terms[]').join(',')==='2');
Array.from(chips.children).find(b=>b.textContent.startsWith('Социальная теория')).click();
checks.push(fd().get('free_tags[10]')==='Элиты\nМодернизация');
entry.value='Последний тег';form.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));
checks.push(fd().get('free_tags[10]')==='Элиты\nМодернизация\nПоследний тег');
document.body.dataset.result=checks.every(Boolean)?'PASS':'FAIL:'+checks.join(',');
</script>"""
with tempfile.TemporaryDirectory() as td:
    f=pathlib.Path(td)/'fixture.html'
    f.write_text('<!doctype html><html lang="ru"><head><meta charset="utf-8"><style>'+(root/'assets/css/main.css').read_text()+'</style></head><body><main><form>'+html+'</form></main>'+script+'</body></html>',encoding='utf-8')
    if jsdom:
        code="const {JSDOM}=require(process.argv[1]); const fs=require('fs'); const dom=new JSDOM(fs.readFileSync(process.argv[2],'utf8'),{runScripts:'dangerously'}); console.log(dom.window.document.body.dataset.result);"
        result=subprocess.check_output(['node','-e',code,jsdom,str(f)],text=True).strip()
        assert result=='PASS',result
        print('PASS: DOM-only interaction and submission test')
        raise SystemExit(0)
    for width in (1200,500):
        r=subprocess.run([chrome,'--headless','--no-sandbox','--disable-gpu',f'--window-size={width},900','--dump-dom',f.as_uri()],capture_output=True,text=True,timeout=30)
        assert r.returncode==0 and 'data-result="PASS"' in r.stdout,(width,re.findall(r'data-result="[^"]+"',r.stdout),r.stderr[-1000:])
        print('PASS: autocomplete, Enter, comma, deduplication, removal and submit at',width)
