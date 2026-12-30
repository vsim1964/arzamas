#!/usr/bin/env python3
"""Check compact list rows, card/table distinction and nested menu spacing."""
import pathlib
import shutil
import subprocess
import tempfile

root = pathlib.Path(__file__).resolve().parents[1]
chrome = next((p for name in ('google-chrome', 'chromium', 'chromium-browser') if (p := shutil.which(name))), None)
if not chrome:
    raise SystemExit('Chromium required')
menu_js=(root/'assets/js/public-menu.js').read_text(encoding='utf-8')
script = """<script>
const boxes=[...document.querySelectorAll('.site-menu .site-menu-list')];
const sides=e=>['paddingTop','paddingRight','paddingBottom','paddingLeft'].map(k=>getComputedStyle(e)[k]);
const before=boxes.length===5&&boxes.slice(1).every(box=>box.hidden&&getComputedStyle(box).display==='none')&&document.querySelector('.site-menu-toggle').getAttribute('aria-expanded')==='false';
</script><script>"""+menu_js+"""</script><script>
const toggles=[...document.querySelectorAll('.site-menu-toggle')];
const initialized=boxes.slice(1).every(box=>box.hidden)&&toggles.every(b=>b.getAttribute('aria-expanded')==='false');
toggles.forEach(b=>b.click());
const opened=boxes.slice(1).every(box=>!box.hidden)&&toggles.every(b=>b.getAttribute('aria-expanded')==='true');
const rows=[...document.querySelectorAll('#list li')];
const cs=e=>getComputedStyle(e);
const check=[
 before, initialized, opened,
 boxes.length===5,
 sides(boxes[0]).every(v=>v==='0px'),
 boxes.slice(1).every(box=>sides(box).every(v=>v==='16px')),
 rows.length===2,
 rows.every(e=>cs(e).borderTopWidth==='0px'&&cs(e).boxShadow==='none'&&cs(e).paddingTop==='3px'),
 rows[1].getBoundingClientRect().top-rows[0].getBoundingClientRect().top<45,
 document.querySelectorAll('#cards article.panel').length===2,
 document.querySelectorAll('#table tbody tr').length===2,
 document.querySelectorAll('#list a').length===2
];
toggles[0].dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}));
check.push(boxes.slice(1).every(box=>box.hidden),toggles.every(b=>b.getAttribute('aria-expanded')==='false'));
document.body.dataset.result=check.every(Boolean)?'PASS':'FAIL:'+check.join(',');
</script>"""
with tempfile.TemporaryDirectory() as directory:
    fixture = pathlib.Path(directory) / 'fixture.html'
    html = subprocess.check_output(['php', str(root/'tests/array-formats.php'), '--html'], text=True)
    fixture.write_text(html.replace('</body>', script+'</body>'), encoding='utf-8')
    for width in [1200, 500]:
        result = subprocess.run([chrome, '--headless', '--no-sandbox', '--disable-gpu', f'--window-size={width},900', '--dump-dom', fixture.as_uri()], capture_output=True, text=True, timeout=30)
        assert result.returncode == 0 and 'data-result="PASS"' in result.stdout, (width, result.stdout[-1500:], result.stderr[-500:])
        print('PASS: array layout and dropdown padding at', width)
