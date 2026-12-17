<?php
declare(strict_types=1);

// Stable region codes; existing placements retain their original meaning.
function region_registry(): array
{
    return [
        'header'=>['label'=>'Шапка — дополнительные блоки','placement'=>'outer','description'=>'После основной шапки сайта'],
        'navigation'=>['label'=>'Навигация','placement'=>'outer','description'=>'Навигационная полоса'],
        'page_header'=>['label'=>'Над колонками','placement'=>'outer','description'=>'На всю ширину перед основной областью и боковыми колонками'],
        'left'=>['label'=>'Левая колонка','placement'=>'outer','description'=>'Слева от основного содержимого'],
        'content'=>['label'=>'Перед основным содержимым','placement'=>'outer','description'=>'В основной колонке перед выводом страницы'],
        'after_content'=>['label'=>'После основного содержимого','placement'=>'outer','description'=>'В основной колонке после вывода страницы'],
        'right'=>['label'=>'Правая колонка','placement'=>'outer','description'=>'Справа от основного содержимого'],
        'page_bottom'=>['label'=>'Под колонками','placement'=>'outer','description'=>'На всю ширину после основной области и боковых колонок'],
        'footer'=>['label'=>'Подвал — дополнительные блоки','placement'=>'outer','description'=>'Перед стандартным подвалом сайта'],
        'material_header'=>['label'=>'Материал — заголовок (на всю ширину)','placement'=>'material','description'=>'После заголовка внутри материала'],
        'material_body'=>['label'=>'Материал — основной текст','placement'=>'material','description'=>'После текста внутри материала'],
        'material_sidebar'=>['label'=>'Материал — правая колонка','placement'=>'material','description'=>'В информационной колонке материала'],
        'material_related'=>['label'=>'Материал — нижняя область связей','placement'=>'material','description'=>'После связанных материалов внутри статьи'],
    ];
}
function region_available(string $code,array $context): bool
{
    $region=region_registry()[$code]??null;
    $scope=$context['scope']??'';
    if(!$region||!is_string($scope)||!isset(page_registry()[$scope])){return false;}
    return $region['placement']==='outer'||$scope==='material'||($scope==='home'&&!empty($context['material_page']));
}
function region_scope_compatible(string $code,string $scope): bool
{
    $region=region_registry()[$code]??null;
    if(!$region||($scope!=='all'&&!isset(page_registry()[$scope]))){return false;}
    return $region['placement']==='outer'||in_array($scope,['all','material','home'],true);
}
function region_empty_map(array $context): array
{
    $out=[];
    foreach(region_registry() as $code=>$region){if(region_available($code,$context)){$out[$code]='';}}
    return $out;
}
function region_columns(array $regions): string
{
    return (!empty($regions['left'])?' has-left':'').(!empty($regions['right'])?' has-right':'');
}
// HTML is produced by trusted renderers. Empty regions take no space.
function render_page_region(array $regions,string $code,string $class): void
{
    if(!isset(region_registry()[$code])){return;}
    $html=$regions[$code]??'';
    if(is_string($html)&&trim($html)!==''){echo '<div class="'.e($class).'" data-region="'.e($code).'">'.$html.'</div>';}
}
