<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();require_admin();
$error='';
try{
    if(!materials_ready()){redirect('admin/');}
    $settings=site_settings();$types=content_types();
    $typeId=material_id($_GET['type']??'');$selected=$typeId?content_type($typeId):null;
    $fields=$selected?content_fields($typeId):[];
    $cfg=geo_config($settings,$typeId);
    $requested=$_GET['kind']??'';$kind=is_string($requested)&&isset(geo_types()[$requested])?$requested:$cfg['type'];
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        verify_csrf();
        try{
            $pdo=database();
            if(post_string('action')==='global'){
                $image=trim(post_string('image'));$locale=post_string('locale');
                if(($image!==''&&geo_url($image)==='')||!preg_match('/\A[a-z]{2}_[A-Z]{2}\z/D',$locale)){throw new InvalidArgumentException('Укажите HTTP(S) адрес изображения и язык вида ru_RU.');}
                $pdo->beginTransaction();
                try{
                    theme_setting_set($pdo,'geo_social_image',$image);
                    theme_setting_set($pdo,'geo_locale',$locale);
                    foreach(geo_robots() as $bot=>$label){theme_setting_set($pdo,'geo_robot_'.$bot,isset($_POST['robots'][$bot])?'1':'0');}
                    $pdo->commit();
                }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
                redirect('admin/geo.php?saved=1');
            }
            if(post_string('action')!=='mapping'||!$selected){throw new InvalidArgumentException('Выберите тип материала.');}
            $cfg=geo_normalize($_POST,$fields,$settings);
            theme_setting_set($pdo,'geo_type_'.$typeId,json_encode($cfg,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
            redirect('admin/geo.php?type='.$typeId.'&saved=1');
        }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    }
    $page=max(1,min(100000,material_id($_GET['page']??'1')));
    $rows=material_list(true,$page,'',$typeId);
    $more=count($rows)>20;$rows=array_slice($rows,0,20);$diagnostics=[];
    foreach($rows as $r){
        $id=(int)$r['id'];$row=material_find($id,true);if(!$row){continue;}
        $type=content_type_for_material($id);
        $src=['kind'=>'material','row'=>$row,'type'=>$type,'fields'=>public_field_values($id),'terms'=>material_terms($id)];
        $context=page_target_context('material',$id)+['source'=>$src];
        $meta=seo_metadata($row['title'],(string)($settings['site_name']??CMS_NAME),$context,$settings,true);
        $issues=[];
        if($meta['canonical']===''){$issues[]='Нет канонического адреса';}
        if(trim((string)($row['summary']??''))===''){$issues[]='Нет собственного анонса';}
        $semantic=geo_config($settings,(int)($type['id']??0));
        if(isset(geo_properties($semantic['type'])['author'])&&empty($meta['structured']['author'])){$issues[]='Не указан / недоступен автор';}
        if($meta['structured']===null){$issues[]='Нет JSON-LD (проверьте адрес и индексацию)';}
        if(($meta['social']['image']??'')===''){$issues[]='Нет изображения карточки';}
        if($semantic['type']==='Person'&&!empty($semantic['map']['identifier'])&&empty($meta['structured']['mainEntity']['identifier'])){$issues[]='ORCID отсутствует или некорректен';}
        $optionsFields=$type?content_fields((int)$type['id']):[];
        foreach(['map','social'] as $group){foreach($semantic[$group] as $p=>$key){if(!array_key_exists($key,geo_field_options($optionsFields,$p,$settings))){$issues[]='Источник недоступен: '.$p;}}}
        $diagnostics[]=['row'=>$row,'meta'=>$meta,'issues'=>$issues];
    }
}catch(Throwable $e){unavailable($e);}
page_start('SEO и GEO — структурированные данные',true);
?>
<div class="admin-header"><h1>SEO и GEO</h1><a href="<?= e(url('admin/seo.php')) ?>">Общие настройки SEO</a></div>
<?php if(isset($_GET['saved'])): ?><p class="notice">Настройки сохранены.</p><?php endif; ?>
<?php if($error!==''): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<section class="panel"><h2>Памятка</h2>
<p>SEO помогает поисковым системам находить страницы, GEO — понимать сущности и связи в ответах ИИ. JSON-LD описывает содержание, Open Graph и Twitter Cards — карточки ссылок. Разметка не гарантирует попадания в индекс или обучение.</p>
<ol><li>Создайте материал типа «Автор» обычными средствами CMS. Настройте ему семантический тип Person и публичные поля биографии, ORCID, латинского имени и ссылок.</li><li>В типе «Статья» подключите публичное поле «Автор материала» (текст, термин либо ссылка на материал типа «Автор»). Здесь укажите его в строке author. Публикатор не является автором.</li><li>Сохраните правила для каждого типа. Ранее опубликованные материалы получат разметку автоматически. Для массового заполнения используйте «Управление материалами → Материалы → Изменить значение поля», режим только пустых полей и предварительную проверку.</li><li>Проверьте диагностику и карточки ниже. ISBN, DOI и ORCID вводите только при наличии. Для изображения социальной сети используйте публичный HTTP(S) URL или основное изображение; встроенное data-изображение не подходит.</li></ol>
<p><a href="<?= e(url('admin/materials.php')) ?>">Управление авторством и массовое заполнение</a> · <a href="<?= e(url('admin/types.php')) ?>">Типы и поля</a></p>
</section>
<section class="panel"><h2>Социальные сети и роботы</h2>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="global">
<label>Резервное изображение карточек (HTTP(S) URL)<input type="url" name="image" value="<?= e($settings['geo_social_image']??'') ?>" maxlength="2048"></label>
<label>Язык карточек Open Graph<input name="locale" value="<?= e($settings['geo_locale']??'ru_RU') ?>" maxlength="5" required></label>
<p>По умолчанию ИИ-роботы не запрещены. Установите галочку только для тех, которым нужно запретить обход всего сайта. Это добровольные правила robots.txt, а не защита от доступа.</p>
<?php foreach(geo_robots() as $bot=>$label): ?><label class="checkbox-label"><input type="checkbox" name="robots[<?= e($bot) ?>]" value="1" <?= ($settings['geo_robot_'.$bot]??'0')==='1'?'checked':'' ?>> Запретить <?= e($bot.' — '.$label) ?></label><?php endforeach; ?>
<button>Сохранить общие настройки</button> <a href="<?= e(url('index.php?seo=robots')) ?>">Проверить robots.txt</a>
</form></section>
<section class="panel"><h2>Семантические типы и источники данных</h2>
<form method="get"><label>Тип материала <select name="type" required><option value="">Выберите тип</option><?php foreach($types as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $typeId===(int)$t['id']?'selected':'' ?>><?= e($t['label'].' — '.geo_config($settings,(int)$t['id'])['type']) ?></option><?php endforeach; ?></select></label><button>Открыть</button></form>
<?php if($selected): ?>
<form method="get"><input type="hidden" name="type" value="<?= $typeId ?>"><label>Семантический тип <select name="kind"><?php foreach(geo_types() as $k=>$label): ?><option value="<?= e($k) ?>" <?= $kind===$k?'selected':'' ?>><?= e($k.' — '.$label) ?></option><?php endforeach; ?></select></label><button>Выбрать свойства</button></form>
<form method="post" action="<?= e(url('admin/geo.php?type='.$typeId.'&kind='.rawurlencode($kind))) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="mapping"><input type="hidden" name="type" value="<?= e($kind) ?>">
<p>Настройка для «<?= e($selected['label']) ?>». Только включённые публичные поля. Не выбранный источник означает отсутствие свойства или штатное значение (заголовок, анонс, основное изображение). Даты и автор не угадываются.</p>
<?php foreach(['map'=>geo_properties($kind),'social'=>geo_social_properties()] as $group=>$properties): ?>
<h3><?= $group==='map'?'Schema.org / JSON-LD':'Переопределения карточек социальных сетей' ?></h3>
<?php foreach($properties as $p=>$label): $value=$cfg[$group][$p]??'';$options=geo_field_options($fields,$p,$settings); ?>
<label><?= e($label.' ('.$p.')') ?><select name="<?= e($group.'['.$p.']') ?>"><?php if(!array_key_exists($value,$options)): ?><option value="" selected>Прежний источник недоступен — выберите новый</option><?php endif; ?><?php foreach($options as $key=>$name): ?><option value="<?= e($key) ?>" <?= $value===$key?'selected':'' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
<?php endforeach; endforeach; ?><button>Сохранить правила типа</button>
</form><?php endif; ?></section>
<section class="panel"><h2>Диагностика и предпросмотр опубликованных материалов</h2>
<p>По 20 материалов на страницу. Выбранный выше тип ограничивает список. <a href="<?= e(url('admin/geo.php')) ?>">Все типы</a>.</p>
<?php foreach($diagnostics as $d): $m=$d['meta'];$r=$d['row']; ?>
<details><summary><?= e($r['title']) ?> — <?= $d['issues']?e(implode('; ',$d['issues'])):'Проверки пройдены' ?></summary>
<p><a href="<?= e(url('admin/material-edit.php?id='.(int)$r['id'])) ?>">Изменить материал</a> · <a href="<?= e(url('material.php?id='.(int)$r['id'])) ?>">Открыть страницу</a></p>
<h3>Карточка ссылки (условный вид)</h3>
<?php if($m['social']['image']!==''): ?><p>Изображение: <a href="<?= e($m['social']['image']) ?>"><?= e($m['social']['image']) ?></a></p><?php endif; ?>
<p><strong><?= e($m['social']['title']) ?></strong><br><?= e($m['social']['description']) ?><br><small><?= e($m['canonical']) ?></small></p>
<h3>JSON-LD</h3><pre><?= e(json_encode($m['structured'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)) ?></pre>
<h3>HTML-метаданные</h3><?php ob_start();seo_head($m);$head=ob_get_clean(); ?><pre><?= e($head) ?></pre>
</details><?php endforeach; ?>
<p><?php if($page>1): ?><a href="<?= e(url('admin/geo.php?type='.$typeId.'&page='.($page-1))) ?>">Предыдущая</a><?php endif; ?> <?php if($more): ?><a href="<?= e(url('admin/geo.php?type='.$typeId.'&page='.($page+1))) ?>">Следующая</a><?php endif; ?></p>
</section>
<?php page_end(); ?>
