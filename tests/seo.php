<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
function check_seo(bool $ok,string $label): void{if(!$ok){throw new RuntimeException($label);}echo "PASS: $label\n";}
check_seo(seo_base('HTTP://Example.org:8080/cms')==='http://example.org:8080/cms/','HTTP subfolder and port');
check_seo(seo_base('https://example.org')==='https://example.org/','HTTPS base');
foreach(['//example.org','javascript:alert(1)','https://user@example.org/','https://a.test/?x=1','https://a.test/#x','https://a.test/../x',"https://a.test/\r\nX: yes"] as $bad){
    try{seo_base($bad);throw new RuntimeException('Accepted unsafe base');}catch(InvalidArgumentException $e){}
}
check_seo(seo_text('<b>Пример</b> &amp; текст')==='Пример & текст','plain description');
check_seo(seo_text(str_repeat('я',200))===str_repeat('я',159).'…','Unicode length');
check_seo(seo_text('<script>alert(1)</script>Текст')==='Текст','script removed');
$settings=['seo_base'=>'https://example.org/cms/'];
$context=page_target_context('catalog')+['seo_page'=>2];
$meta=seo_metadata('Каталог','Сайт',$context,$settings,true);
check_seo($meta['canonical']==='https://example.org/cms/catalog.php?page=2'&&!$meta['noindex'],'pagination has own canonical');
$meta=seo_metadata('Поиск','Сайт',page_target_context('search'),$settings,true);
check_seo($meta['noindex']&&$meta['canonical']==='','search noindex');
$meta=seo_metadata('Главная','Сайт',page_target_context('home'),$settings+['seo_noindex'=>'1'],true);
check_seo($meta['noindex']&&$meta['structured']===null,'site-wide noindex');
$meta=seo_metadata('Сайт','Сайт',page_target_context('home'),[],true);
check_seo($meta['title']==='Сайт'&&$meta['canonical']===''&&!$meta['noindex'],'no origin guessed; no duplicated home title');
check_seo(seo_xml('https://a.test/?a=1&b=2')==='https://a.test/?a=1&amp;b=2','valid XML escaping');
