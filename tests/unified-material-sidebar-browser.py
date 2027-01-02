#!/usr/bin/env python3
"""Browser regression for the actual unified right column markup.

Usage: python tests/unified-material-sidebar-browser.py FIXTURE THEME_CSS THEME_VARIABLES_CSS
FIXTURE is a sanitized HTML export containing the supplied material page's markup.
The theme files are local copies; no external network requests are needed.
"""
import argparse, html, json, pathlib, re, shutil, subprocess, tempfile
ROOT = pathlib.Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser()
parser.add_argument('fixture', type=pathlib.Path)
parser.add_argument('theme', type=pathlib.Path)
parser.add_argument('variables', type=pathlib.Path)
parser.add_argument('--before', type=pathlib.Path)
args=parser.parse_args()
chrome=next((p for n in ['google-chrome','chromium','chromium-browser'] if (p:=shutil.which(n))),None)
if not chrome: raise SystemExit('Chromium required')
src=args.fixture.read_text()
# The local test input is already sanitized by its creator. Drop any original
# stylesheet links and scripts to enforce the actual order used by production.
src=re.sub(r'<link\b[^>]*>','',src,flags=re.I)
src=re.sub(r'<script\b[^>]*>.*?</script>','',src,flags=re.I|re.S)
assert 'cms-composition-right' in src and 'data-layout-appearance="unified"' in src
probe=r'''<script>
(() => {
 const a=document.querySelector('aside.cms-composition-right[data-region="right"]');
 const f=[...a.querySelectorAll(':scope > .site-block[data-block-kind="material_field"]')];
 const s=(e,p)=>getComputedStyle(e,p), r=e=>e.getBoundingClientRect(), px=(n,v)=>Math.abs(parseFloat(n)-v)<.05;
 const metrics=()=>({pad:s(a).paddingTop,radius:s(a).borderRadius,font:s(a).fontSize,leading:s(a).lineHeight,bg:s(a).backgroundColor,
   family:s(a).fontFamily,dt:f.map(e=>s(e.querySelector('dt')).fontSize),dd:f.map(e=>s(e.querySelector('dd')).fontSize),
   ddLeading:f.map(e=>s(e.querySelector('dd')).lineHeight),paragraphs:[...f[2].querySelectorAll('p')].map(e=>[s(e).fontSize,s(e).lineHeight,s(e).textIndent]),
   dividers:f.map(e=>[s(e,'::after').content,s(e,'::after').borderBottomWidth,s(e,'::after').left,s(e,'::after').right]),
   width:f.map(e=>r(e).width),inside:a.clientWidth-28,primary:s(document.querySelector('[data-block-kind="material_text"] .article-body')).fontSize,
   primaryLeading:s(document.querySelector('[data-block-kind="material_text"] .article-body')).lineHeight});
 const m=metrics();
 const checks={actual:f.length===3&&f[0].querySelector('dt').textContent==='Автор текста'&&f[2].querySelector('dt').textContent==='Этимология',
  surface:m.pad==='14px'&&m.radius==='12px'&&m.font==='12px'&&px(m.leading,17.4)&&m.bg!=='rgba(0, 0, 0, 0)',
  text:m.dt.every(x=>x==='12px')&&m.dd.every(x=>x==='12px')&&m.ddLeading.every(x=>px(x,17.4))&&m.paragraphs.every(x=>x[0]==='12px'&&px(x[1],17.4)&&x[2]==='0px'),
  sans:!(/Georgia|Times New Roman/.test(m.family))&&m.family.includes('sans-serif')&&f.every(e=>s(e.querySelector('dd')).fontFamily===m.family),
  separators:m.dividers.slice(0,2).every(x=>x[0]==='""'&&x[1]==='1px'&&x[2]==='0px'&&x[3]==='0px')&&m.dividers[2][0]==='none'&&m.width.every(w=>Math.abs(w-m.inside)<1),
  spacing:f.slice(0,2).every(e=>s(e).marginBottom==='18px')&&f.every(e=>s(e.querySelector('dd')).whiteSpace==='normal')&&s(f[2].querySelector('p')).marginTop==='0px',
  singleSurface:f.every(e=>s(e).backgroundColor==='rgba(0, 0, 0, 0)'&&s(e).borderTopWidth==='0px'&&s(e.querySelector('dl')).borderTopWidth==='0px'&&s(e.querySelector('dd')).borderBottomWidth==='0px')};
 // Other explicit properties retain priority; sidebar text is fixed at 12px.
 const chosen=f[1];chosen.dataset.styleProps='font-size line-height color background-color padding border-radius';
 chosen.style.cssText='font-size:19px!important;line-height:1.7!important;color:#123456!important;background-color:#f5e4c8!important;padding:5px!important;border-radius:6px!important';
 checks.override=s(chosen).paddingTop==='5px'&&s(chosen).borderRadius==='6px'&&s(chosen.querySelector('dd')).fontSize==='12px'&&px(s(chosen.querySelector('dd')).lineHeight,32.3)&&s(chosen.querySelector('dd')).color==='rgb(18, 52, 86)'&&s(chosen).backgroundColor==='rgb(245, 228, 200)';
 chosen.removeAttribute('style');chosen.removeAttribute('data-style-props');
 const menu=document.createElement('section');menu.className='site-block';menu.dataset.blockKind='menu';menu.textContent='Menu';a.append(menu);
 checks.trailingMenu=s(f[2],'::after').borderBottomWidth==='1px';
 const grouped=f[1].cloneNode(true);grouped.dataset.blockKind='material_fields';
 grouped.querySelector('dl').innerHTML+='<dt>Поле 2</dt><dd class="article-body">Текст</dd>';
 a.insertBefore(grouped,menu);
 const dd=grouped.querySelectorAll('dd');
 checks.group=s(dd[0]).marginBottom==='18px'&&s(dd[0]).whiteSpace==='normal'&&s(dd[0]).borderBottomWidth==='1px'&&s(dd[1]).borderBottomWidth==='0px'&&s(grouped,'::after').borderBottomWidth==='1px'&&s(f[2],'::after').borderBottomWidth==='1px';
 grouped.remove();menu.remove();
 // Left and non-material pages are not selected by the new rule.
 const left=a.cloneNode(true);left.className='cms-composition-side cms-composition-left';left.dataset.region='left';a.before(left);
 checks.left=s(left).borderRadius!=='12px' || s(left).paddingTop!== '14px' || s(left.querySelector('dd')).fontSize!=='12px';
 left.remove();
 document.body.dataset.pageScope='catalog';checks.other=s(a).borderRadius!=='12px'||s(a).paddingTop!=='14px'||s(a.querySelector('dd')).fontSize!=='12px';document.body.dataset.pageScope='material';
 document.body.dataset.layoutAppearance='cards';checks.cards=s(a.querySelector('dd')).fontSize!=='12px'||s(a).borderRadius!=='12px';document.body.dataset.layoutAppearance='unified';
 const output=document.createElement('pre');output.id='arz-test-result';output.textContent=JSON.stringify({metrics:m,checks});document.body.append(output);
})();
</script>'''
def run(css, width):
    with tempfile.TemporaryDirectory() as d:
        path=pathlib.Path(d)/'fixture.html'
        files=[ROOT/'assets/css/main.css',ROOT/'themes/base/style.css',args.theme.resolve(),args.variables.resolve(),ROOT/'assets/css/rich-editor.css',ROOT/'assets/css/longread.css',css.resolve()]
        links=''.join(f'<link rel="stylesheet" href="{p.as_uri()}">' for p in files)
        path.write_text(re.sub(r'</head>',links+'</head>',src,count=1,flags=re.I).replace('</body>',probe+'</body>'),encoding='utf-8')
        r=subprocess.run([chrome,'--headless','--no-sandbox','--disable-gpu','--disable-dev-shm-usage','--allow-file-access-from-files',f'--window-size={width},900','--dump-dom',path.as_uri()],capture_output=True,text=True,timeout=45,check=True)
        answer=re.search(r'<pre id="arz-test-result">(.*?)</pre>',r.stdout,re.S)
        assert answer, r.stderr[-1000:]
        return json.loads(html.unescape(answer.group(1)))
for width in [1280,500]:
    res=run(ROOT/'assets/css/layout-appearance.css',width)
    print(f'AFTER {width}: '+json.dumps(res,ensure_ascii=False),flush=True)
    assert all(res['checks'].values()),res
    if args.before:
        before=run(args.before,width)
        print(f'BEFORE {width}: '+json.dumps(before,ensure_ascii=False),flush=True)
        assert not all(before['checks'][k] for k in ['surface','text','separators']),before
        for key in ['primary','primaryLeading']:assert res['metrics'][key]==before['metrics'][key],key
print('PASS: unified sidebar on the supplied material markup, desktop and mobile')
