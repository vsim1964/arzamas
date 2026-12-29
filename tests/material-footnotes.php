<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/http.php';
require __DIR__.'/../modules/materials/rich.php';
function check(bool $ok,string $label): void {
    if(!$ok){throw new RuntimeException($label);}
    echo "PASS: $label\n";
}
$raw='<h2>Раздел</h2><p>Текст<sup class="rich-footnote" data-note="Автор &amp; &lt;script&gt; &quot;цитата&quot;" onclick="alert(1)">[99]</sup> и ещё<sup class="rich-footnote" data-note="Другое примечание">[7]</sup>.</p>';
$clean=rich_clean($raw);
check(!str_contains($clean,'onclick')&&str_contains($clean,'[1]')&&str_contains($clean,'[2]'),'safe canonical numbering');
check(rich_clean($clean)===$clean,'storage and editing roundtrip');
check(str_contains(rich_plain($clean),'Автор & <script> "цитата"'),'plain fallback and search retain notes');
$public=rich_footnotes_public(rich_clean($clean,true),42);
$doc=rich_document($public);$xpath=new DOMXPath($doc);
check($xpath->query('//sup/a[@href="#cms-note-42-1"][@id="cms-note-42-1-ref"]')->length===1,'reference links to note');
check($xpath->query('//li[@id="cms-note-42-1"]/a[@href="#cms-note-42-1-ref"]')->length===1,'note links back');
check($xpath->query('//script|//*[@onclick]|//*[@data-note]')->length===0,'no executable markup or exposed edit metadata');
check($xpath->query('//li[@id="cms-note-42-1"]/span')->item(0)->textContent==='Автор & <script> "цитата"','note text escaped');
check($xpath->query('//div[@class="rich-footnotes"]/ol/li')->length===2,'one ordered list at end');
$toc=material_toc_document($public,42);
check(count($toc['entries'])===1&&str_contains($toc['html'],'#cms-note-42-2'),'TOC remains independent');
$deleted=rich_clean('<p><sup class="rich-footnote" data-note="Осталась">[2]</sup></p>');
check(str_contains($deleted,'[1]')&&!str_contains($deleted,'[2]'),'removal renumbers remaining references');
check(rich_footnotes_public('<p>Без сносок</p>',42)==='<p>Без сносок</p>','unannotated articles unchanged');
check(!str_contains(rich_clean('<a href="#fake" id="anything">X</a>'),'href='),'arbitrary fragment links still rejected');
$linked=rich_footnotes_public(rich_clean('<a href="https://example.org">Ссылка<sup class="rich-footnote" data-note="Источник">[1]</sup></a>',true),42);
$xpath=new DOMXPath(rich_document($linked));
check($xpath->query('//a//a')->length===0,'no nested links in public output');
