#!/usr/bin/env python3
"""Exercise the real editor in Chromium without a CMS database."""
import pathlib
import re
import shutil
import subprocess
import tempfile

root = pathlib.Path(__file__).resolve().parents[1]
chrome = next((p for name in ["google-chrome", "chromium", "chromium-browser"] if (p := shutil.which(name))), None)
if not chrome:
    raise SystemExit("Chromium is required for this browser test")
template = (root / "modules/materials/editor.php").read_text()
start = template.index('<div class="rich-editor"')
end = template.index('<?php endif;', start)
template = re.sub(r'<\?[\s\S]*?\?>', '', template[start:end])
script = r"""
(async()=>{
 const s=document.querySelector('[data-rich-surface]'), clear=document.querySelector('[data-command=removeFormat]');
 const status=document.querySelector('[data-rich-status]');
 const check=(condition,msg)=>{if(!condition)throw Error(msg+' / '+s.innerHTML);};
 const selection=(a,b,c,d)=>{const r=document.createRange();r.setStart(a,b);r.setEnd(c,d);s.focus();const sel=getSelection();sel.removeAllRanges();sel.addRange(r);document.dispatchEvent(new Event('selectionchange'));};
 const all=()=>selection(s,0,s,s.childNodes.length);
 s.innerHTML='<h2 class="rich-center">Заголовок</h2><p><strong>Жирный</strong> <em>Курсив</em> <span class="rich-highlight-ffff00 rich-font-georgia">Цвет</span> <a href="https://example.org">Ссылка</a></p><ul><li>Пункт</li></ul><hr><table><tbody><tr><td>Ячейка</td></tr></tbody></table>';
 all();clear.click();
 check(!s.querySelector('h2,strong,em,.rich-center,.rich-highlight-ffff00,.rich-font-georgia'),'clear heading, inline styles and alignment');
 check(s.querySelector('ul li')&&s.querySelector('a')&&s.querySelector('hr')&&s.querySelector('td')&&s.textContent.includes('Заголовок'),'clear preserves structure');
 document.querySelector('[data-command=undo]').click();check(s.querySelector('h2.rich-center')&&s.querySelector('strong'),'undo structural clear');
 document.querySelector('[data-command=redo]').click();check(!s.querySelector('h2,strong')&&s.querySelector('hr'),'redo structural clear');
 s.innerHTML='<p><strong>abcde</strong> tail</p>';
 const t=s.querySelector('strong').firstChild;selection(t,1,t,4);clear.click();
 check(s.textContent==='abcde tail','partial selection preserves all text');
 check(Array.from(s.querySelectorAll('strong,b')).map(x=>x.textContent).join('')==='ae','only selected letters reset');
 // Mock only authenticated response, not the editor or its selection handling.
 let sent=null;
 window.fetch=async(url,options)=>{sent=options.body;return {ok:true,json:async()=>({html:'<h2>Новый</h2><p><strong>Жирный</strong></p><hr>',warnings:[]})};};
 const paste=()=>{const data=new DataTransfer();data.setData('text/html','<h2>Новый</h2><p><b>Жирный</b></p><hr><script>bad</script>');data.setData('text/plain','Новый\nЖирный');s.dispatchEvent(new ClipboardEvent('paste',{clipboardData:data,bubbles:true,cancelable:true}));};
 s.innerHTML='<p>Существующий</p>';selection(s,s.childNodes.length,s,s.childNodes.length);paste();
 await new Promise(resolve=>setTimeout(resolve,100));
 check(sent?.get('source').includes('<script>bad</script>'),'source passes through server check');
 check(s.querySelector('h2')&&s.querySelector('strong,b')&&s.querySelector('hr')&&s.textContent.includes('Существующий'),'formatted paste and insertion position');
 // Pasting a block into an existing heading must not create nested blocks.
 s.innerHTML='<h3>ДоПосле</h3>';const heading=s.querySelector('h3').firstChild;selection(heading,2,heading,2);paste();await new Promise(resolve=>setTimeout(resolve,100));
 check(s.textContent.includes('До')&&s.textContent.includes('После')&&s.querySelector('h2')&&!s.querySelector('h3 h2,h3 p,h3 hr'),'block insertion inside heading preserves structure');
 s.innerHTML='<p>Существующий</p>';selection(s,s.childNodes.length,s,s.childNodes.length);
 s.dispatchEvent(new KeyboardEvent('keydown',{key:'v',ctrlKey:true,shiftKey:true,bubbles:true}));sent=null;paste();
 check(!sent&&!s.querySelector('h2')&&s.textContent.includes('Жирный'),'plain paste');
 s.innerHTML='<p>До</p>';selection(s,s.childNodes.length,s,s.childNodes.length);
 document.querySelector('[data-menu-toggle=import]').click();document.querySelector('[data-action=paste-md]').click();
 document.querySelector('[data-rich-markdown]').value='## Новый\n\n**Жирный**\n\n---';
 sent=null;document.querySelector('[data-rich-import-ok]').click();await new Promise(resolve=>setTimeout(resolve,100));
 check(sent?.get('source').includes('<h2>Новый</h2>')&&sent.get('source').includes('<strong>Жирный</strong>'),'Markdown source converted before import');
 check(s.textContent.includes('До')&&s.querySelector('h2'),'Markdown insertion');
 // Footnotes insert after selection and preserve selected text.
 s.innerHTML='<p>До После</p>';const noteNode=s.querySelector('p').firstChild;
 selection(noteNode,0,noteNode,2);document.querySelector('[data-action=footnote]').click();
 check(document.querySelector('[data-note-dialog]').open,'note dialog opens');
 document.querySelector('[data-note-text]').value='Источник <пример>';
 document.querySelector('[data-note-save]').click();
 check(s.textContent==='До[1] После'&&s.querySelector('sup').dataset.note==='Источник <пример>','note inserted after selection and escaped');
 await new Promise(resolve=>setTimeout(resolve,0));
 check(document.querySelector('[data-note-preview]').textContent.includes('Источник <пример>'),'endnote preview');
 const ref=s.querySelector('sup');ref.click();document.querySelector('[data-note-text]').value='Изменено';document.querySelector('[data-note-save]').click();
 check(s.querySelector('sup').dataset.note==='Изменено','edit existing note');
 s.querySelector('sup').click();document.querySelector('[data-note-delete]').click();
 check(!s.querySelector('sup')&&s.textContent.includes('До После'),'delete note without removing prose');
 document.body.dataset.result='PASS';
})().catch(error=>{document.body.dataset.result='FAIL';document.body.dataset.error=error.message;});
"""
with tempfile.TemporaryDirectory() as tmp:
    fixture = pathlib.Path(tmp) / "editor.html"
    # Inline the current repository assets to avoid dependencies on browser file URL subresource policy.
    marked = (root / "assets/vendor/marked.js").read_text().replace("</script", "<\\/script")
    editor = (root / "assets/js/rich-editor.js").read_text().replace("</script", "<\\/script")
    fixture.write_text('<!doctype html><meta charset="utf-8"><form><input name="csrf" value="test"><textarea id="body"></textarea>' + template + '</form><script>' + marked + '</script><script>' + editor + '</script><script>' + script.replace('</script', '<\\/script') + '</script>', encoding="utf-8")
    result = subprocess.run([chrome, "--headless", "--no-sandbox", "--disable-gpu", "--disable-dev-shm-usage",
                             "--no-first-run", "--no-default-browser-check", "--virtual-time-budget=4000",
                             "--dump-dom", fixture.as_uri()], capture_output=True, text=True, timeout=45)
    if 'data-result="PASS"' not in result.stdout:
        print(re.search(r'<body[^>]*>', result.stdout).group(0) if '<body' in result.stdout else result.stderr[-3000:])
        raise SystemExit("Editor browser regression failed")
    print("PASS: actual editor clear formatting, partial selection, clipboard and Markdown import")
