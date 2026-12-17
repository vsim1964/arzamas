<?php
declare(strict_types=1);
function e(string|int|null $v): string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $v): string{return '/'.$v;}
function index_render(array $rows,string $kind,bool $showType=true): string{
    ob_start();require __DIR__.'/../themes/base/templates/index-list.php';return (string)ob_get_clean();
}
function index_check(bool $ok,string $message): void{if(!$ok){throw new RuntimeException($message);}}
$rows=[['id'=>7,'title'=>'A & B','type_label'=>'Понятие']];
$html=index_render($rows,'material');
index_check(str_contains($html,'class="catalog-list index-list"')&&str_contains($html,'material.php?id=7')&&str_contains($html,'A &amp; B')&&str_contains($html,'Понятие'),'material index');
index_check(!str_contains(index_render($rows,'material',false),'catalog-entry-type'),'optional type caption');
$html=index_render([['id'=>9,'label'=>'Термин','depth'=>2]],'term');
index_check(str_contains($html,'term.php?id=9')&&str_contains($html,'— — Термин'),'hierarchy');
$html=index_render([['id'=>2,'label'=>'Словарь','description'=>'Описание']],'vocabulary');
index_check(str_contains($html,'vocabulary.php?id=2')&&str_contains($html,'Описание'),'vocabulary description');
echo "PASS: shared index lists\n";
