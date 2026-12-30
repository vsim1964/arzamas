#!/usr/bin/env python3
"""Use actual server response headers, editor JS and Chromium, not jsdom."""
import html
import os
import pathlib
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.request
import sys

ROOT=pathlib.Path(__file__).resolve().parents[1]
CHROME=next((p for n in ['google-chrome','chromium','chromium-browser'] if (p:=shutil.which(n))),None)
if not CHROME:
    raise SystemExit('Chromium required')
# This runs solely inside the sandbox. No script source is inserted into parent.
SOURCE="""<!doctype html><html><head><style>#probe{color:rgb(17,34,51)}</style></head><body>
<button id="probe" onclick="this.textContent='clicked'">Click</button>
<script>
(async()=>{
 let parentBlocked=false,storageBlocked=false,cookieBlocked=false,fetchBlocked=false;
 try{if(parent!==self)parent.document.body.dataset.escape='FAIL';else parentBlocked=true;}catch(e){parentBlocked=true;}
 try{localStorage.setItem('test','x');}catch(e){storageBlocked=true;}
 try{document.cookie='test=x';}catch(e){cookieBlocked=true;}
 try{await fetch('/forbidden');}catch(e){fetchBlocked=true;}
 const b=document.getElementById('probe');b.click();
 const pass=parentBlocked&&storageBlocked&&cookieBlocked&&fetchBlocked&&b.textContent==='clicked'&&getComputedStyle(b).color==='rgb(17, 34, 51)';
 document.body.dataset.result=pass?'PASS':'FAIL';
 if(parent!==self)parent.postMessage({test:'longread',pass},'*');
})();
</script></body></html>"""
PARENT_JS=r"""
(async()=>{
 const source=document.getElementById('longread-source'), file=document.getElementById('longread-file');
 const fixture=document.getElementById('fixture').textContent;
 const dt=new DataTransfer();dt.items.add(new File([fixture],'sample.html',{type:'text/html'}));
 file.files=dt.files;file.dispatchEvent(new Event('change'));
 for(let i=0;i<40&&source.value!==fixture;i++)await new Promise(r=>setTimeout(r,20));
 if(source.value!==fixture||document.body.dataset.escape){document.body.dataset.result='FAIL file import';return;}
 addEventListener('message',e=>{
   const frame=document.querySelector('[data-longread-preview-frame]');
   if(e.source!==frame.contentWindow||e.origin!=='null'||e.data?.test!=='longread')return;
   document.body.dataset.result=e.data.pass&&!document.body.dataset.escape?'PASS':'FAIL sandbox';
   document.querySelector('[data-longread-close]').click();
 });
 document.querySelector('[data-longread-preview]').click();
})();
"""
with tempfile.TemporaryDirectory(prefix="arz-longread-") as d:
    d=pathlib.Path(d);(d/'source.html').write_text(SOURCE,encoding='utf8')
    (d/'parent.js').write_text(PARENT_JS,encoding='utf8')
    # Fixture is provided as escaped text, exactly like the editor source field.
    (d/'router.php').write_text(r"""<?php
    $root=getenv('ARZ_LONGREAD_ROOT');
    require $root.'/modules/materials/rich.php';
    require $root.'/modules/materials/editor.php';
    require $root.'/core/http.php';
    define('CMS_VERSION','test');
    $p=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
    if($p==='/parent.js'){header('Content-Type: application/javascript');readfile(__DIR__.'/parent.js');exit;}
    if($p==='/assets/js/longread-editor.js'){header('Content-Type: application/javascript');readfile($root.$p);exit;}
    if($p==='/admin/longread-preview.php'){
        if(($_POST['csrf']??'')!=='test-token'){http_response_code(403);exit;}
        longread_frame_output(longread_validate(['mode'=>$_POST['mode']??null,'source'=>$_POST['source']??null]));
    }
    if($p==='/raw'){longread_frame_output(['mode'=>'embedded','source'=>file_get_contents(__DIR__.'/source.html')]);}
    if($p==='/sample'){longread_frame_output(['mode'=>'standalone','source'=>file_get_contents(__DIR__.'/sample.html')]);}
    if($p==='/forbidden'){file_put_contents(__DIR__.'/forbidden','requested');echo 'bad';exit;}
    header("Content-Security-Policy: default-src 'self'; style-src 'self'; form-action 'self'; frame-ancestors 'none'");
    echo '<!doctype html><meta charset="utf-8"><body><form><input name="csrf" value="test-token">';
    render_longread_editor(null,longread_version(null));
    echo '</form><pre hidden id="fixture">'.e(file_get_contents(__DIR__.'/source.html')).'</pre><script src="/parent.js" defer></script>';
    """,encoding='utf8')
    if len(sys.argv)>1:
        # Exercise several real widgets in the supplied user document; keep
        # instrumentation and the document outside the repository.
        sample=pathlib.Path(sys.argv[1]).read_text(encoding='utf8')
        sample += """<script>
        document.querySelector('#theme').click();
        document.querySelector('#counterexample').click();
        document.querySelector('[data-stage="2"]').click();
        document.querySelector('[data-duhem="2"]').click();
        document.body.dataset.sampleResult=(document.body.classList.contains('dark')&&document.querySelector('#counterexample').getAttribute('aria-pressed')==='true'&&document.querySelectorAll('[data-model].excluded').length===2&&document.querySelector('[data-duhem="2"]').getAttribute('aria-pressed')==='true')?'PASS':'FAIL';
        </script>"""
        (d/'sample.html').write_text(sample,encoding='utf8')
    with socket.socket() as sock:
        sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
    env=dict(os.environ,ARZ_LONGREAD_ROOT=str(ROOT))
    base=f'http://127.0.0.1:{port}'
    proc=subprocess.Popen(['php','-S',f'127.0.0.1:{port}',str(d/'router.php')],cwd=d,env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
    try:
        for _ in range(80):
            try:
                with urllib.request.urlopen(base+'/raw',timeout=1) as res:
                    assert res.headers['Content-Security-Policy'].startswith('sandbox allow-scripts;')
                    assert res.headers['X-Frame-Options']=='SAMEORIGIN'
                    assert res.headers['X-Robots-Tag']=='noindex, nofollow'
                    assert res.read().decode()==SOURCE
                break
            except (OSError,urllib.error.URLError):
                time.sleep(.05)
        else: raise AssertionError('PHP server did not start')
        def browser(path):
            done=subprocess.run([CHROME,'--headless','--no-sandbox','--disable-gpu','--disable-dev-shm-usage','--no-first-run','--virtual-time-budget=8000','--dump-dom',base+path],capture_output=True,text=True,timeout=40)
            assert done.returncode==0,done.stderr
            return done.stdout
        # Chromium --dump-dom may return before the asynchronous FileReader
        # and cross-frame postMessage finish. Retry only an inconclusive DOM,
        # never an explicit failure or an observed sandbox escape.
        for attempt in range(3):
            dom=browser('/')
            assert 'data-escape="FAIL"' not in dom
            assert not (d/'forbidden').exists()
            assert 'data-result="FAIL' not in dom,dom[-5000:]
            if 'data-result="PASS"' in dom:
                break
            print('Inconclusive asynchronous browser snapshot; retrying',flush=True)
        assert 'data-result="PASS"' in dom,dom[-5000:]
        print('PASS: actual file import and unsaved preview, CSS, inline JS, opaque origin, blocked parent/storage/cookies/fetch')
        assert 'data-result="PASS"' in browser('/raw')
        print('PASS: raw URL remains sandboxed when opened directly')
        if len(sys.argv)>1:
            assert 'data-sample-result="PASS"' in browser('/sample')
            print('PASS: supplied real longread theme and three interactive controls')
    finally:
        proc.terminate();proc.wait(timeout=10)
