<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../modules/types/field-registry.php';
function check_registry(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL: $name\n");exit(1);}echo "PASS: $name\n";}
$standard=array_column(standard_field_registry(),null,'machine_name');
check_registry(count($standard)===9&&!isset($standard['sidebar_image']),'nine standard fields; legacy image omitted');
check_registry($standard['toc']['block_kind']==='material_toc'&&$standard['toc']['view_keys']===[],'computed outline is a contextual block, not an Arrays column');
check_registry(field_block_match($standard['title'],['kind'=>'material_title'])==='direct','standard block match');
$f=['id'=>7,'public_flag'=>1,'machine_name'=>'author','field_type'=>'text','view_keys'=>['f_7']];
check_registry(field_block_match($f,['kind'=>'material_field','body'=>'7'])==='direct','exact field ID match');
check_registry(field_block_match($f,['kind'=>'material_field','body'=>'17'])===null,'no partial ID match');
check_registry(field_block_match($f,['kind'=>'material_fields'])==='group','group field usage');
check_registry(field_block_match(array_replace($f,['public_flag'=>0]),['kind'=>'material_fields'])===null,'hidden field omitted from group');
check_registry(field_view_roles(['columns'=>['f_7'],'filters'=>['f_7'],'sort'=>'f_7','conditions'=>[['field'=>'f_7']]],['f_7'])===['Вывод','Публичный фильтр','Сортировка','Условие отбора'],'all view roles');
check_registry(field_view_roles(['columns'=>['f_17']],['f_7'])===[],'no partial view match');
$ctx=['blocks'=>[['id'=>1,'kind'=>'material_field','body'=>'7'],['id'=>2,'kind'=>'view','view_id'=>8],['id'=>3,'kind'=>'material_fields']],
'views'=>[['id'=>8,'config'=>['columns'=>['f_7']]]],
'placements'=>[['id'=>1,'region'=>'right']],
'layouts'=>[['scope'=>'material','level'=>'scope','id'=>0,'stage'=>'draft','items'=>[['block_id'=>2,'region'=>'left']]],['scope'=>'material','level'=>'scope','id'=>0,'stage'=>'active','items'=>[['block_id'=>3,'region'=>'content']]]]];
$u=field_registry_usage($f,$ctx);
check_registry(count($u['blocks'])===3&&count($u['views'])===1&&count($u['placements'])===1&&count($u['layouts'])===1,'direct, grouped and indirect usages');

check_registry($standard['publisher_id']['label']==='Публикатор'&&$standard['publisher_id']['key']==='s_author_id'&&$standard['publisher_id']['view_keys']===['author']&&$standard['publisher_id']['block_kind']==='material_author','publisher label and stable compatibility keys');
check_registry(field_registry_usage_summary($u)==='Отдельные блоки: 1; Через группы или массивы: 2; Обычные размещения: 1; Возможные размещения в компоновках: 1; Массивы: 1','usage counts');
check_registry(field_registry_usage_summary(['blocks'=>[],'placements'=>[],'layouts'=>[],'views'=>[]])==='Нет зарегистрированных зависимостей','empty usage summary');
