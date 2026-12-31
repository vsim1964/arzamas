<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/http.php';
require __DIR__.'/../modules/types/model.php';
require __DIR__.'/../modules/types/view.php';
function check(bool $ok,string $label): void {if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "OK: $label\n";}
check(external_source_line('Nöth W. Semiotics — https://doi.org/10.1017/9780511842788.041')==='<a href="https://doi.org/10.1017/9780511842788.041" rel="nofollow noreferrer">Nöth W. Semiotics</a>','named source');
check(external_source_line('https://example.org/')==='<a href="https://example.org/" rel="nofollow noreferrer">https://example.org/</a>','bare URL');
check(external_source_line('Text <script>')==='Text &lt;script&gt;','escape text');
check(external_source_line('Name — javascript:alert(1)')==='Name — javascript:alert(1)','unsafe scheme not linked');
check(substr_count(external_source_line('See https://example.org/a and https://example.org/b'),'<a href=')===2,'two addresses');
check(str_contains(external_source_line('Name — https://example.org/?a=1&b=2'),'a=1&amp;b=2'),'escape href');
check(str_ends_with(external_source_line('Name — https://example.org/.'),'</a>.'),'sentence punctuation');

ob_start();
render_field_paragraphs("  Первый источник\r\n\r\nВторой <текст>\n  Третий");
check(ob_get_clean()==='<p>Первый источник</p><p>Второй &lt;текст&gt;</p><p>Третий</p>','each nonempty source line becomes an escaped paragraph');
ob_start();
render_public_fields([['machine_name'=>'bibliography','label'=>'Литература','field_type'=>'textarea','field_value'=>"A\nB"]],true);
$html=ob_get_clean();
check(str_contains($html,'field-paragraphs')&&str_contains($html,'<p>A</p><p>B</p>'),'Postmo sidebar bibliography paragraphs');
ob_start();
render_public_fields([['machine_name'=>'external_links','label'=>'Источники','field_type'=>'textarea','field_value'=>"https://example.org/a\nhttps://example.org/b"]],true);
$html=ob_get_clean();
check(substr_count($html,'<li>')===2&&substr_count($html,'<a href=')===2,'source list retains two clickable links');

$expected='<a href="https://example.org/a" rel="nofollow noreferrer">Élite — CNRTL</a> — текст &lt;b&gt;';
foreach(['- [Élite — CNRTL](https://example.org/a) — текст <b>','Élite — CNRTL | https://example.org/a | текст <b>'] as $line){
    check(external_source_line($line)===$expected,'annotation outside anchor');
}
check(!str_contains(external_source_line('[X](javascript:alert(1)) — текст'),'<a '),'unsafe annotated link');
ob_start();
render_public_fields([['machine_name'=>'links','label'=>'Внешние ссылки','field_type'=>'textarea','field_value'=>"[A](https://example.org/a_(b)) — текст\nПросто текст"]],false,false);
$html=ob_get_clean();
check(str_contains($html,'href="https://example.org/a_(b)"') && str_contains($html,'</a> — текст</li><li>Просто текст</li>'),'custom name, parentheses and plain text');
