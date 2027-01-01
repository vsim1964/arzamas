#!/usr/bin/env python3
"""CSS regression for native, unified and ordinary right material regions."""
import json
import pathlib
import shutil
import subprocess
import tempfile
from html import unescape
import re

ROOT = pathlib.Path(__file__).resolve().parents[1]
CHROME = next((p for n in ('google-chrome', 'chromium', 'chromium-browser') if (p := shutil.which(n))), None)
if not CHROME:
    raise SystemExit('Chromium required')

FIELD = '<dt>Подпись</dt><dd class="article-body"><p>Многострочное значение <a href="#test">источника</a>.</p><p>Второй абзац.</p></dd>'
GROUP = '<dl class="custom-values">' + FIELD + FIELD + '</dl>'
NATIVE = ('<article class="material-article"><div class="material-region-body"><p id="main">Основной текст</p></div>'
          '<aside class="material-region-sidebar" id="native"><div class="material-sidebar-item">' + GROUP + '</div>'
          '<section class="site-block" data-block-kind="material_field" data-block-style="test" data-style-props="font-size color">'
          '<h2>Заголовок</h2>' + GROUP + '</section><section class="site-block">Последний блок</section></aside></article>')
UNIFIED = ('<aside id="unified" class="cms-composition-right" data-region="right">'
           '<section class="site-block" data-block-kind="material_field" data-block-style="test" data-style-props="font-size color">'
           '<h2>Заголовок</h2>' + GROUP + '</section><section class="site-block" data-block-kind="material_common_field">'
           + GROUP + '</section></aside>')
NORMAL = '<aside id="normal" class="region-right"><h2>Заголовок</h2><a href="#test">Ссылка</a></aside>'
LEFT = '<aside class="cms-composition-left region-left"><h2 id="left">Левая колонка</h2></aside>'
PROBE = '''<script>
const s = e => getComputedStyle(e);
const all12 = e => [e, ...e.querySelectorAll('*')].every(x => s(x).fontSize === '12px');
const checks = {};
const n = document.getElementById('native'), u = document.getElementById('unified'), r = document.getElementById('normal');
checks.native12 = all12(n);
checks.unified12 = all12(u);
checks.normal12 = all12(r);
for (const [key, region] of [['native',n],['unified',u]]) {
 const row = region.firstElementChild;
 const values = [...region.querySelectorAll('dd')];
 checks[key+'Gap'] = s(row).marginBottom === '18px' && s(values[0]).marginBottom === '18px';
 checks[key+'Wrap'] = values.every(x => s(x).whiteSpace === 'normal');
 checks[key+'FirstParagraph'] = values.every(x => s(x.firstElementChild).marginTop === '0px');
 checks[key+'Color'] = s(region.querySelector('[data-block-style]')).color === 'rgb(18, 52, 86)';
}
checks.main = s(document.getElementById('main')).fontSize !== '12px';
checks.left = s(document.getElementById('left')).fontSize !== '12px';
document.body.dataset.pageScope = 'catalog';
checks.catalog = !all12(r) && !all12(u);
document.body.dataset.pageScope = 'material';
document.body.dataset.layoutAppearance = 'cards';
checks.cards = all12(r);
const result = document.createElement('pre');
result.id = 'result';
result.textContent = JSON.stringify(checks);
document.body.append(result);
</script>'''
with tempfile.TemporaryDirectory() as d:
    path = pathlib.Path(d) / 'sidebar.html'
    for theme in ('modern', 'classic', 'dark'):
        styles = ['assets/css/main.css', 'themes/base/style.css', f'themes/{theme}/style.css',
                  'assets/css/rich-editor.css', 'assets/css/longread.css', 'assets/css/layout-appearance.css']
        links = ''.join(f'<link rel="stylesheet" href="{(ROOT/p).as_uri()}">' for p in styles)
        # This declaration has the same form and specificity as render_block_styles().
        explicit = '<style>.site-block[data-block-style="test"]{font-size:19px!important;color:#123456!important}</style>'
        variables = '<style>:root{--cms-surface:#fff;--cms-text:#233044;--cms-font:system-ui;--cms-sidebar-font:system-ui,sans-serif;--cms-heading-font:system-ui;--cms-font-size:16px;--cms-radius:8px;--cms-site-width:1100px}</style>'
        path.write_text(f'<!doctype html><html><head><meta charset="utf-8">{links}{variables}{explicit}</head>'
                        f'<body class="public-theme theme-{theme} composed-page" data-page-scope="material" data-layout-appearance="unified">'
                        + NATIVE + UNIFIED + NORMAL + LEFT + PROBE + '</body></html>', encoding='utf8')
        for width in (1280,500):
            p = subprocess.run([CHROME, '--headless', '--no-sandbox', '--disable-gpu', '--disable-dev-shm-usage',
                                '--allow-file-access-from-files', f'--window-size={width},900', '--dump-dom', path.as_uri()],
                               capture_output=True, text=True, timeout=30, check=True)
            matches = re.search(r'<pre id="result">(.*?)</pre>', p.stdout, re.S)
            assert matches, p.stderr[-1000:]
            result = json.loads(unescape(matches.group(1)))
            print(theme, width, result, flush=True)
            assert all(result.values()), result
print('PASS: 12px, 18px and scoped sidebar rules across three themes and two viewport sizes')
