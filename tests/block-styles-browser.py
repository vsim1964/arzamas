#!/usr/bin/env python3
"""Test real editor controls and effective typography in Chromium."""
import pathlib
import shutil
import subprocess
import tempfile

root = pathlib.Path(__file__).resolve().parents[1]
chrome = next((p for n in ['google-chrome', 'chromium', 'chromium-browser'] if (p := shutil.which(n))), None)
if not chrome:
    raise SystemExit('Chromium required')
fixture = subprocess.check_output(['php', '-r', '''
require 'core/http.php'; require 'modules/blocks/options.php';
$base=['class'=>'shared','style'=>['font-family'=>'Georgia','font-size'=>'24px','color'=>'#112233']];
$local=['group'=>['mode'=>'all','fields'=>[]],'style'=>['font-size'=>'18px']];
echo '<form id="library">';block_library_style_form($base);echo '</form>';
echo '<form id="placement">';block_options_editor('placement',$local,true,false,$base);echo '</form>';
echo '<dialog id="block-options-dialog" data-fields="[]"></dialog>';
foreach(['base'=>[],'override'=>$local,'theme'=>['inherit_style'=>false]] as $id=>$opts){
    $effective=block_effective_options($opts,$base);
    echo '<section id="'.$id.'" class="site-block"'.block_style_attributes($effective).'><p class="material-subtitle">Subtitle</p></section>';
}
render_block_styles();
'''], cwd=root, text=True)
script = '''
<script>
(()=>{
  const checks={};
  try{
    const dialog=document.getElementById('block-options-dialog');
    const local=document.querySelector('#placement [data-option="style"]');
    const library=document.getElementById('library');
    const field=(label)=>[...dialog.querySelectorAll('label')].find(el=>el.textContent.startsWith(label))?.querySelector('input,select');
    const apply=()=>dialog.querySelector('.form-actions button').click();
    const read=id=>JSON.parse(document.querySelector('#'+id+' input[type=hidden]').value);
    const css=id=>getComputedStyle(document.querySelector('#'+id+' p'));
    checks.base=css('base').fontSize==='24px'&&css('base').color==='rgb(17, 34, 51)'&&css('base').fontFamily.includes('Georgia');
    checks.override=css('override').fontSize==='18px'&&css('override').color==='rgb(17, 34, 51)';
    checks.theme=!document.querySelector('#theme').hasAttribute('data-block-style');
    local.click();
    checks.inheritedHint=field('Цвет текста').placeholder.includes('#112233')&&field('Размер шрифта').value==='18px';
    checks.fontHint=field('Шрифт').options[0].textContent.includes('Georgia');
    field('Насыщенность').value='bold';
    apply();
    checks.partial=read('placement').style['font-size']==='18px'&&read('placement').style['font-weight']==='bold'&&!('color' in read('placement').style)&&read('placement').group.mode==='all';
    local.click();
    field('Источник оформления').value='theme';
    field('Источник оформления').dispatchEvent(new Event('change'));
    checks.optOutHints=!field('Цвет текста').placeholder.includes('#112233');
    apply();
    checks.optOut=read('placement').inherit_style===false;
    local.click();
    [...dialog.querySelectorAll('button')].find(b=>b.textContent==='Восстановить оформление блока').click();
    apply();
    checks.reset=!('style' in read('placement'))&&!('inherit_style' in read('placement'))&&read('placement').group.mode==='all';
    const font=library.elements.namedItem('library_style_fields[font-family]');
    checks.library=font.value==='Georgia'&&library.elements.namedItem('library_style_fields[font-size]').value==='24px';
    font.value='sans-serif';
    checks.librarySave=new FormData(library).get('library_style_fields[font-family]')==='sans-serif';
    library.querySelector('[data-library-style-reset]').click();
    checks.libraryReset=new FormData(library).get('library_style_fields[font-family]')===''&&new FormData(library).get('library_style_fields[font-size]')==='';
    document.body.dataset.result=Object.values(checks).every(Boolean)?'PASS':'FAIL '+JSON.stringify(checks);
  }catch(error){document.body.dataset.result='FAIL '+error.message;}
})();
</script>
'''
with tempfile.TemporaryDirectory() as d:
    path = pathlib.Path(d) / 'fixture.html'
    path.write_text('<!doctype html><meta charset="utf-8"><link rel="stylesheet" href="'+(root/'assets/css/main.css').as_uri()+'"><body>'+fixture+'<script>'+ (root/'assets/js/block-options.js').read_text()+'</script>'+script+'</body>', encoding='utf8')
    r=subprocess.run([chrome,'--headless','--no-sandbox','--disable-gpu','--virtual-time-budget=1000','--window-size=1200,900','--dump-dom',path.as_uri()],capture_output=True,text=True,timeout=30)
    assert r.returncode==0 and 'data-result="PASS"' in r.stdout,(r.stdout[:300],r.stdout[-1500:],r.stderr[-500:])
    print('PASS: library styles, overrides, opt-out and reset in Chromium')
