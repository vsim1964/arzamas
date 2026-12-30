<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../core/http.php';
require_once __DIR__.'/../modules/views/view.php';
require_once __DIR__.'/../modules/site/view.php';
function theme_template(string $slot):string{return __DIR__.'/../themes/base/templates/'.$slot.'.php';}
function check(bool $ok,string $message):void{if(!$ok){throw new RuntimeException($message);}echo "PASS: ".$message."\n";}
function render_fixture(string $format,array $columns,array $rows):string
{
    $catalog=['title'=>['kind'=>'text','label'=>'Заголовок'],'date'=>['kind'=>'date','label'=>'Дата'],'summary'=>['kind'=>'text','label'=>'Анонс']];
    ob_start();
    render_view_results(['format'=>$format,'columns'=>$columns],$catalog,$rows);
    return ob_get_clean();
}
$rows=[
    ['id'=>21,'title'=>'Антилогоцентризм <тест>','material_date'=>'2026-12-30','excerpt'=>'Анонс 1'],
    ['id'=>22,'title'=>'Антифундаментализм','material_date'=>'2026-12-29','excerpt'=>'Анонс 2']
];
if(($argv[1]??'')==='--html'){
    $css=file_get_contents(__DIR__.'/../assets/css/main.css').file_get_contents(__DIR__.'/../themes/base/style.css');
    echo '<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>'.$css.'</style><body class="public-theme" style="--cms-text:#222;--cms-surface:white"><nav class="site-menu site-menu-dropdown site-menu-enhanced">';
    $index=[];
    for($i=1;$i<=5;$i++){
        $index[$i-1]=[['id'=>$i,'enabled'=>1,'target_kind'=>'heading','target_id'=>0,'external_url'=>'','label'=>'Уровень '.$i]];
    }
    echo menu_public_branch($index,0,'dropdown').'</nav><main style="margin-top:320px"><div id="list">'.render_fixture('list',['title'], $rows).'</div><div id="cards">'.render_fixture('cards',['title'],$rows).'</div><div id="table">'.render_fixture('table',['title'],$rows).'</div></main></body></html>';
    exit;
}
foreach(['list','table','cards'] as $format){
    $html=render_fixture($format,['title','date','summary'],$rows);
    check(substr_count($html,'material.php?id=')===2&&!str_contains($html,'>Открыть')&&!str_contains($html,'<th>Материал</th>'),$format.': title links only');
    check(str_contains($html,'&lt;тест&gt;')&&!str_contains($html,'<тест>')&&str_contains($html,'2026-12-30')&&str_contains($html,'Анонс 2'),$format.': escaping and selected fields');
    $noTitle=render_fixture($format,['date'],$rows);
    check(substr_count($noTitle,'material.php?id=')===2&&substr_count($noTitle,'>Открыть')===2,$format.': fallback opening links without titles');
}
$list=render_fixture('list',['title'],$rows);
check(str_contains($list,'<ul class="view-list" role="list">')&&substr_count($list,'<li class="view-item">')===2&&!str_contains($list,'class="panel')&&!str_contains($list,'<article'),'list uses only compact list rows');
check(substr_count(render_fixture('cards',['title'],$rows),'<article class="panel view-item">')===2,'cards retain panels');
check(str_contains(render_fixture('table',['title'],$rows),'<table>'),'table remains a table');
check(str_contains(render_fixture('list',['title'],[]),'Нет материалов'),'empty selection');
$css=file_get_contents(__DIR__.'/../assets/css/main.css');
check(str_contains($css,'.site-menu-dropdown .site-menu-list .site-menu-list{padding:10px}')&&preg_match('/\.site-menu-dropdown\.site-menu-enhanced>ul>li>ul\{[^}]*padding:10px;/', $css)===1,'all nested dropdowns use 10px padding');
