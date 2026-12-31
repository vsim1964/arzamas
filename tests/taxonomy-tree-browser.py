#!/usr/bin/env python3
"""Exercise actual PHP hierarchy renderer and browser-native form submission."""
import pathlib, re, shutil, subprocess, tempfile
root=pathlib.Path(__file__).resolve().parents[1]
chrome=next((p for n in ('google-chrome','chromium','chromium-browser') if (p:=shutil.which(n))),None)
if not chrome:raise SystemExit('Chromium required')
php="""require 'core/http.php';const CMS_VERSION='test';require 'modules/taxonomy/view.php';
$hier=['id'=>101,'label'=>'Тематический указатель','terms'=>[
['id'=>1,'parent_id'=>null,'label'=>'Социальная теория'],
['id'=>2,'parent_id'=>1,'label'=>'Социальные отношения'],
['id'=>3,'parent_id'=>2,'label'=>'Социальные сети'],
['id'=>4,'parent_id'=>null,'label'=>'История'],
['id'=>5,'parent_id'=>4,'label'=>'Исторические периоды']]];
$flat=['id'=>102,'label'=>'Энциклопедии','terms'=>[['id'=>6,'label'=>'Историческая социология','parent_id'=>null]]];
render_taxonomy_fields([$hier,$flat],[3]);"""
html=subprocess.check_output(['php','-r',php],cwd=root,text=True)
html=re.sub(r'<script src="[^"]*taxonomy-dependencies\.js[^"]*" defer></script>','',html)
js=(root/'assets/js/taxonomy-dependencies.js').read_text()
css=(root/'assets/css/main.css').read_text()
script="""<script>"""+js+"""</script><script>
const group=document.querySelector('[data-taxonomy-vocab="101"]'), vocab=group.querySelector('.taxonomy-editor-vocabulary');
const item=id=>group.querySelector('input[value="'+id+'"]');
const branch=id=>item(id).closest('details.taxonomy-editor-branch');
const fd=()=>new FormData(document.querySelector('form')).getAll('terms[]');
const checks=[];
checks.push(!vocab.open&&document.querySelector('[data-taxonomy-vocab="102"] details').open);
checks.push(item(3).checked&&fd().join(',')==='3'&&group.querySelector('[data-taxonomy-count]').textContent.includes('1'));
vocab.querySelector('summary').click();
checks.push(vocab.open&&!branch(1).open&&!branch(4).open);
const label=branch(1).querySelector('label');label.click();
checks.push(item(1).checked&&!branch(1).open&&fd().join(',')==='1,3');
branch(1).querySelector('summary').click();
checks.push(branch(1).open&&!branch(2).open);
branch(2).querySelector('summary').click();
checks.push(branch(2).open&&item(3).getBoundingClientRect().height>0&&!branch(4).open);
item(3).click();checks.push(!item(3).checked&&group.querySelector('[data-taxonomy-count]').textContent.includes('1'));
item(3).click();branch(2).querySelector('summary').click();vocab.querySelector('summary').click();
checks.push(!vocab.open&&fd().join(',')==='1,3'&&group.querySelector('[data-taxonomy-count]').textContent.includes('2'));
document.body.dataset.result=checks.every(Boolean)?'PASS':'FAIL:'+checks.join(',');
</script>"""
with tempfile.TemporaryDirectory() as td:
    f=pathlib.Path(td)/'fixture.html'
    f.write_text('<!doctype html><html lang="ru"><head><meta charset="utf-8"><style>'+css+'</style></head><body><main><form>'+html+'</form></main>'+script+'</body></html>',encoding='utf-8')
    for width in (1200,500):
        r=subprocess.run([chrome,'--headless','--no-sandbox','--disable-gpu',f'--window-size={width},900','--dump-dom',f.as_uri()],capture_output=True,text=True,timeout=30)
        assert r.returncode==0 and 'data-result="PASS"' in r.stdout, (width,re.findall(r'data-result="[^"]+"',r.stdout),r.stderr[-1000:])
        print('PASS: collapsed dictionary, nested branches, checkbox independence, selected count and submission at',width)
