<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
function geo_check(bool $ok,string $message): void{if(!$ok){throw new RuntimeException($message);}echo "PASS: $message\n";}
geo_check(geo_orcid('0000-0002-1825-0097')==='https://orcid.org/0000-0002-1825-0097','ORCID checksum');
geo_check(geo_orcid('0000-0002-1825-0098')==='','invalid ORCID');
geo_check(geo_book_number('978-0-306-40615-7','isbn')==='9780306406157','ISBN checksum');
geo_check(geo_book_number('2049-3630','issn')==='2049-3630','ISSN checksum');
geo_check(geo_date('2026-02-30')===''&&geo_date('2026-12-30 12:00:00')==='2026-12-30T12:00:00Z','valid dates');
foreach(['javascript:alert(1)','https://name:pw@example.org','//example.org','data:image/png;base64,X'] as $bad){geo_check(geo_url($bad)==='','unsafe URL rejected');}
$settings=['seo_base'=>'https://example.org/','geo_type_2'=>json_encode(['type'=>'Article','map'=>['author'=>'f_11','datePublished'=>'s_material_date'],'social'=>['title'=>'f_12']]),'geo_social_image'=>'https://example.org/image.png'];
$f=fn($id,$value)=>['id'=>$id,'label'=>'field','field_type'=>'text','field_value'=>$value,'public_flag'=>1];
$src=['kind'=>'material','type'=>['id'=>2],'row'=>['id'=>8,'status'=>'published','title'=>'Article','summary'=>'Abstract','material_date'=>'2026-12-30','author_id'=>8],'fields'=>[$f(11,'Владимир Симиненко'),$f(12,'Social title')],'terms'=>[]];
$meta=['public'=>true,'noindex'=>false,'canonical'=>'https://example.org/article','label'=>'Article','site'=>'Site','description'=>'Abstract','image'=>'','structured'=>null,'type'=>'article','title'=>'Article — Site'];
$m=geo_metadata($meta,$src,$settings);
geo_check($m['structured']['author']['name']==='Владимир Симиненко','mapped public author');
geo_check($m['structured']['datePublished']==='2026-12-30'&&!isset($m['structured']['dateModified']),'date explicitly mapped');
geo_check($m['social']['title']==='Social title'&&$m['social']['image']==='https://example.org/image.png','social override and fallback');
$m['locale']='ru_RU';ob_start();seo_head($m);$html=ob_get_clean();geo_check(str_contains($html,'twitter:card')&&str_contains($html,'og:title')&&str_contains($html,'application/ld+json'),'head output');
$src['fields']=[];$m=geo_metadata($meta,$src,$settings);geo_check(!isset($m['structured']['author']),'no fallback to publisher');
$src['row']['status']='draft';geo_check(geo_metadata($meta,$src,$settings)===$meta,'draft excluded');
$src['row']['status']='published';$meta['noindex']=true;geo_check(geo_metadata($meta,$src,$settings)===$meta,'noindex excluded');
$meta['noindex']=false;$src['fields']=[$f(11,'<script>alert(1)</script>Автор')];$m=geo_metadata($meta,$src,$settings);geo_check($m['structured']['author']['name']==='Автор','HTML stripped');
geo_check(!isset(geo_field_options([],'author',[])['s_author_id']),'publisher not selectable');
$settings['geo_type_2']=json_encode(['type'=>'Person','map'=>['identifier'=>'f_11']]);$src['fields']=[$f(11,'0000-0002-1825-0097')];$m=geo_metadata($meta,$src,$settings);
geo_check($m['structured']['mainEntity']['identifier']['value']==='0000-0002-1825-0097','profile and ORCID');

$meta['noindex']=false;$settings['geo_type_2']=json_encode(['type'=>'Article','map'=>['author'=>'f_11']]);$src['fields']=[array_replace($f(11,'Private'),['public_flag'=>0])];
geo_check(!isset(geo_metadata($meta,$src,$settings)['structured']['author']),'explicit private field ignored');
$src['fields']=[$f(11,'Disabled')];$settings['field_disabled_11']='1';
geo_check(!isset(geo_metadata($meta,$src,$settings)['structured']['author']),'disabled field ignored');
