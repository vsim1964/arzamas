#!/usr/bin/env python3
"""Render actual field and block markup in Chromium, including optional theme packages.

Pass paths to unpacked themes (each contains theme.json and style.css).
"""
import json
import os
import pathlib
import shutil
import subprocess
import sys
import tempfile
from lxml import html

root = pathlib.Path(__file__).resolve().parents[1]
chrome = next((p for n in ['google-chrome','chromium','chromium-browser'] if (p:=shutil.which(n))),None)
fixture_dir=os.environ.get('ARZ_SIDEBAR_FIXTURE_DIR')
if not chrome and not fixture_dir:
    raise SystemExit('Chromium required')
php = r'''
require 'core/http.php'; require 'modules/types/view.php'; require 'modules/blocks/options.php';
require 'modules/themes/model.php';
$theme=json_decode($argv[1],true);
$author=['id'=>1,'label'=>'Автор текста','field_type'=>'text','field_value'=>'Лун Чжэньюй','weight'=>10];
$note=['id'=>2,'label'=>'Комментарий','field_type'=>'textarea','field_value'=>"Первая строка\nВторая строка",'weight'=>20];
$last=['id'=>3,'label'=>'Последнее поле','field_type'=>'text','field_value'=>'Значение','weight'=>30];
function tpl($field,$options=[]){
    $block=['id'=>0,'kind'=>'material_field','label'=>$field['label'],'show_title'=>true,'options'=>$options,'field_element'=>'f_'.$field['id']];
    ob_start();render_public_fields([$field],true,false);$html=ob_get_clean();
    ob_start();require 'themes/base/templates/block.php';return ob_get_clean();
}
$direct=tpl($note);
$styled=tpl($last,['style'=>['font-size'=>'19px','color'=>'#123456','background-color'=>'#ffffff']]);
echo '<style>'.theme_css(array_replace(theme_defaults(),$theme)).'</style>';
echo '<article class="material-article postmo-composed-article"><div class="material-layout has-material-sidebar"><div class="material-region-body">Текст материала</div><aside class="material-region-sidebar" id="native">';
render_positioned_region([$author],'sidebar',true,$direct.$styled,[['field_element'=>'f_2','weight'=>20,'html'=>$direct],['field_element'=>'f_3','weight'=>30,'html'=>$styled]]);
echo '</aside></div></article><article class="material-article postmo-composed-article"><aside class="material-region-sidebar" id="composed">'.tpl($author).$direct.$styled.'</aside></article>';
render_block_styles();
'''
script = '''
<script>
const css=(e,p)=>getComputedStyle(e,p);
const a=document.querySelector('#native'), rows=[...a.children], c=document.querySelector('#composed'), blocks=[...c.children];
const checks={};
const val=rows[0].querySelector('dd'), label=rows[0].querySelector('dt'), para=rows[1].querySelector('dd p'), title=rows[1].querySelector('h2'), styled=rows[2].querySelector('dd');
checks.surface=css(a).paddingTop==='14px'&&css(a).borderRadius==='12px'&&css(a).fontSize==='12px'&&css(a).lineHeight==='17.4px';
checks.font=css(val).fontFamily===css(a).fontFamily&&!/Georgia|Times New Roman/.test(css(val).fontFamily)&&css(label).fontFamily===css(a).fontFamily;
checks.labels=css(label).fontSize==='12px'&&css(title).fontSize==='12px';
checks.values=css(val).fontSize==='12px'&&css(val).lineHeight==='17.4px'&&css(para).textIndent==='0px'&&css(para).lineHeight==='17.4px';
checks.lines=rows.length===3&&rows.slice(0,2).every(r=>css(r).borderBottomWidth==='1px'&&css(r).borderBottomStyle==='solid'&&Math.abs(r.getBoundingClientRect().width-(a.clientWidth-28))<1)&&css(rows[2]).borderBottomWidth==='0px'&&css(val).borderBottomWidth==='0px';
checks.override=css(styled).fontSize==='12px'&&css(styled).color==='rgb(18, 52, 86)';
checks.composed=css(c).paddingTop==='14px'&&css(blocks[0].querySelector('dd')).fontSize==='12px'&&css(blocks[0],'::after').borderBottomWidth==='1px'&&css(blocks[1],'::after').borderBottomWidth==='1px'&&css(blocks[2],'::after').content==='none';
checks.spacing=rows.slice(0,2).every(r=>css(r).marginBottom==='18px')&&blocks.slice(0,2).every(r=>css(r).marginBottom==='18px')&&css(para).marginTop==='0px'&&css(val).whiteSpace==='normal';
checks.clean=css(rows[1].querySelector('.site-block')).backgroundColor==='rgba(0, 0, 0, 0)'&&css(rows[1].querySelector('.site-block')).borderTopWidth==='0px';
checks.themeFont=!document.body.classList.contains('theme-macrohistory')||css(val).fontFamily.includes('Macrohistory Inter');
document.body.setAttribute('data-results',JSON.stringify(checks));
</script>'''
themes=[root/'themes'/x for x in ('modern','classic','dark')]+[pathlib.Path(x).resolve() for x in sys.argv[1:]]
with tempfile.TemporaryDirectory() as tmp:
    for theme in themes:
        cfg=json.loads((theme/'theme.json').read_text())['defaults']
        fixture=subprocess.check_output(['php','-r',php,json.dumps(cfg)],cwd=root,text=True)
        links=''.join(f'<link rel="stylesheet" href="{p.as_uri()}">' for p in [root/'assets/css/main.css',root/'themes/base/style.css',theme/'style.css'])
        if fixture_dir:
            links=''.join('<style>'+p.read_text()+'</style>' for p in [root/'assets/css/main.css',root/'themes/base/style.css',theme/'style.css'])
        path=(pathlib.Path(fixture_dir)/f'{theme.name}.html' if fixture_dir else pathlib.Path(tmp)/'sidebar.html')
        path.write_text(f'<!doctype html><html><meta charset="utf-8">{links}<body class="public-theme theme-{theme.name} composed-page">{fixture}{script}</body></html>')
        if fixture_dir:
            print(path); continue
        result=subprocess.run([chrome,'--headless','--no-sandbox','--disable-dev-shm-usage','--allow-file-access-from-files','--dump-dom','--window-size=1200,900',path.as_uri()],capture_output=True,text=True,check=True,timeout=30)
        checks=json.loads(html.fromstring(result.stdout).xpath('//body/@data-results')[0])
        print(theme.name, checks,flush=True)
        assert all(checks.values()),(theme.name,checks)
