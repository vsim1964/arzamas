#!/usr/bin/env python3
"""Exercise the real PHP taxonomy renderer and JS in Chromium."""
import pathlib
import shutil
import subprocess
import tempfile

root = pathlib.Path(__file__).resolve().parents[1]
chrome = next((p for name in ('google-chrome', 'chromium', 'chromium-browser') if (p := shutil.which(name))), None)
if not chrome:
    raise SystemExit('Chromium required')
source = subprocess.check_output(['php', str(root/'tests/taxonomy-dependencies.php'), '--html'], text=True)
html = source.split('<!--HTML-->', 1)[1]
# Render a real rule form's control structure as well; the PHP server validates the rules separately.
html = html.replace('</body>', '''
<form data-taxonomy-rule-form>
<select name="controller"><option value="0">None</option><option value="10">A</option><option value="20">B</option></select>
<fieldset data-rule-controller="10"><input type="checkbox" name="rule_terms[10][]" value="1"></fieldset>
<fieldset data-rule-controller="20"><input type="checkbox" name="rule_terms[20][]" value="4"></fieldset>
</form></body>''')
js = (root/'assets/js/taxonomy-dependencies.js').read_text()
# Replace the external script in the renderer with the exact same source after both fixtures exist.
import re
html = re.sub(r'<script src="[^"]*taxonomy-dependencies.js[^"]*" defer></script>', '', html)
script = '''<script>'''+js+'''</script><script>
const box=id=>document.querySelector('[data-taxonomy-vocab="'+id+'"]');
const input=id=>document.querySelector('input[name="terms[]"][value="'+id+'"]');
const check=[];
const click=id=>input(id).click();
check.push(box(20).hidden&&box(30).hidden&&!box(10).hidden&&!box(40).hidden);
click(1);check.push(!box(20).hidden&&box(30).hidden);
click(4);click(2);check.push(!box(20).hidden&&!box(30).hidden&&input(4).checked);
click(5);click(1);check.push(!box(20).hidden&&!box(20).querySelector('[data-taxonomy-conflict]').hidden&&input(4).checked&&!input(4).disabled);
check.push(new FormData(document.querySelector('form')).getAll('terms[]').includes('4'));
click(4);check.push(box(20).hidden&&input(4).disabled&&!box(30).hidden&&input(5).checked);
click(1);check.push(!box(20).hidden&&!input(4).disabled);
click(2);check.push(!box(30).hidden&&input(5).checked);
click(5);check.push(box(30).hidden);
const rule=document.querySelector('[data-taxonomy-rule-form]'),select=rule.querySelector('select');
const ruleBox=id=>rule.querySelector('[data-rule-controller="'+id+'"]');
check.push(ruleBox(10).hidden&&ruleBox(20).disabled);
select.value='10';select.dispatchEvent(new Event('change',{bubbles:true}));
ruleBox(10).querySelector('input').click();
check.push(!ruleBox(10).hidden&&!ruleBox(10).disabled&&ruleBox(20).hidden);
select.value='20';select.dispatchEvent(new Event('change',{bubbles:true}));
check.push(ruleBox(10).hidden&&ruleBox(10).disabled&&new FormData(rule).getAll('rule_terms[10][]').length===0&&!ruleBox(20).hidden);
document.body.dataset.result=check.every(Boolean)?'PASS':'FAIL:'+check.join(',');
</script>'''
with tempfile.TemporaryDirectory() as directory:
    fixture=pathlib.Path(directory)/'fixture.html'
    fixture.write_text(html.replace('</body>',script+'</body>'),encoding='utf-8')
    for width in (1200,500):
        result=subprocess.run([chrome,'--headless','--no-sandbox','--disable-gpu',f'--window-size={width},900','--dump-dom',fixture.as_uri()],capture_output=True,text=True,timeout=30)
        assert result.returncode==0 and 'data-result="PASS"' in result.stdout,(width,result.stdout[-2500:],result.stderr[-1000:])
        print('PASS: taxonomy dependency controls at',width)
