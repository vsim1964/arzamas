<?php
declare(strict_types=1);
if(!defined('CMS_ROOT')){http_response_code(404);exit;}
require_once __DIR__.'/engine.php';

function autolink_defaults(): array
{
    return ['types'=>['concept','school_of_thought','person'],'morph'=>true,'aliases'=>true,'first_only'=>true,'preview'=>true,'manual'=>'','exclude'=>''];
}

function autolink_config(array $config): array
{
    $c=array_replace(autolink_defaults(),$config);
    $c['types']=is_array($c['types'])?array_values(array_filter($c['types'],static fn($x)=>is_string($x)&&preg_match('/\A[a-z][a-z0-9_]{0,79}\z/D',$x))):[];
    foreach(['morph','aliases','first_only','preview'] as $key){$c[$key]=$c[$key]===true;}
    foreach(['manual','exclude'] as $key){$c[$key]=is_string($c[$key])?$c[$key]:'';}
    return $c;
}

function autolink_settings_save(array $post,array $previous): array
{
    $known=array_column(content_types(),'machine_name');
    $types=$post['types']??[];
    if(!is_array($types)){throw new InvalidArgumentException('Проверьте типы материалов.');}
    foreach($types as $type){if(!is_string($type)||!in_array($type,$known,true)){throw new InvalidArgumentException('Неизвестный тип материала.');}}
    $c=['types'=>array_values(array_unique($types)),'morph'=>($post['morph']??null)==='1','aliases'=>($post['aliases']??null)==='1','first_only'=>($post['first_only']??null)==='1','preview'=>($post['preview']??null)==='1'];
    foreach(['manual','exclude'] as $key){
        $v=$post[$key]??'';
        if(!is_string($v)||strlen($v)>20000||preg_match('//u',$v)!==1||str_contains($v,"\0")){throw new InvalidArgumentException('Некорректный словарь или превышение 20 КБ.');}
        $c[$key]=trim($v);
    }
    foreach(preg_split('/\R/u',$c['manual'])?:[] as $line){
        if(trim($line)===''){continue;}
        if(!preg_match('/\A\s*([1-9][0-9]*)\s*\|\s*(.+?)\s*\z/u',$line,$m)||!autolink_phrase($m[2])){throw new InvalidArgumentException('Каждый ручной вариант: ID материала | словоформа.');}
    }
    return $c;
}

function autolink_settings_form(array $config): void
{
    $c=autolink_config($config);
    ?>
    <fieldset class="panel"><legend>Типы материалов — цели ссылок</legend>
    <p>Перелинковка действует в текстах всех опубликованных материалов. Ссылки ведут только на выбранные типы.</p>
    <?php foreach(content_types() as $type): ?><label class="checkbox-label"><input type="checkbox" name="types[]" value="<?= e($type['machine_name']) ?>"<?= in_array($type['machine_name'],$c['types'],true)?' checked':'' ?>><?= e($type['label']) ?></label><?php endforeach; ?>
    </fieldset>
    <fieldset class="panel"><legend>Правила</legend>
    <?php foreach(['morph'=>'Учитывать русские словоформы','aliases'=>'Учитывать альтернативные названия и фамилии персоналий','first_only'=>'Только первое упоминание каждого материала','preview'=>'Показывать название и аннотацию при наведении на ссылку'] as $key=>$label): ?>
    <label class="checkbox-label"><input type="checkbox" name="<?= e($key) ?>" value="1"<?= $c[$key]?' checked':'' ?>><?= e($label) ?></label>
    <?php endforeach; ?>
    <p>Вручную заданная ссылка на тот же материал имеет приоритет. Заголовки, код, существующие ссылки и подписи иллюстраций не обрабатываются.</p>
    </fieldset>
    <label for="autolink-manual">Дополнительные словоформы и названия</label>
    <textarea id="autolink-manual" name="manual" rows="7" placeholder="123 | Ролана Барта"><?= e($c['manual']) ?></textarea>
    <small>Один вариант на строку: ID материала | словоформа. ID виден в списке материалов. Варианты учитываются точно, с нормализацией регистра и ё. Ведут только на опубликованные материалы выбранных типов.</small>
    <label for="autolink-exclude">Исключения</label>
    <textarea id="autolink-exclude" name="exclude" rows="6" placeholder="автор"><?= e($c['exclude']) ?></textarea>
    <small>Одна словоформа или фраза на строку. Исключения относятся к совпавшей форме, а не ко всему материалу.</small>
    <?php
}

function autolink_article_filter(string $html,array $row,bool $rich,array $config): string
{
    $c=autolink_config($config);
    if(!$c['types']||$html===''){return $html;}
    static $cache=[];
    $key=hash('sha256',json_encode($c,JSON_THROW_ON_ERROR));
    if(!isset($cache[$key])){
        $marks=implode(',',array_fill(0,count($c['types']),'?'));
        $q=database()->prepare("SELECT m.id,m.title,t.machine_name FROM cms_materials m JOIN cms_material_type_map mt ON mt.material_id=m.id JOIN cms_content_types t ON t.id=mt.type_id WHERE m.status='published' AND t.machine_name IN ($marks) ORDER BY m.id");
        $q->execute($c['types']);$rows=$q->fetchAll();$aliases=[];$previews=[];
        if($c['aliases']){
            $q=database()->prepare("SELECT v.material_id,f.machine_name,v.field_value FROM cms_field_values v JOIN cms_content_fields f ON f.id=v.field_id JOIN cms_material_type_map mt ON mt.material_id=v.material_id AND mt.type_id=f.type_id JOIN cms_materials m ON m.id=v.material_id JOIN cms_content_types t ON t.id=mt.type_id WHERE m.status='published' AND t.machine_name IN ($marks) AND f.public_flag=1 AND f.machine_name IN ('original_term','original_name','full_name','alternative_names','original_title','alternative_titles') AND f.field_type IN ('text','textarea')");
            $q->execute($c['types']);
            while($r=$q->fetch()){
                $split=in_array($r['machine_name'],['alternative_names','alternative_titles'],true)?'/[\r\n;,]+/u':'/\R/u';
                foreach(preg_split($split,$r['field_value'])?:[] as $value){if(trim($value)!==''){$aliases[(int)$r['material_id']][]=trim($value);}}
            }
        }
        if($c['preview']){
            foreach($rows as $r){$previews[(int)$r['id']]=['title'=>$r['title'],'summary'=>''];}
            $q=database()->prepare("SELECT v.material_id,f.machine_name,LEFT(v.field_value,1200) AS field_value FROM cms_field_values v JOIN cms_content_fields f ON f.id=v.field_id JOIN cms_material_type_map mt ON mt.material_id=v.material_id AND mt.type_id=f.type_id JOIN cms_materials m ON m.id=v.material_id JOIN cms_content_types t ON t.id=mt.type_id WHERE m.status='published' AND t.machine_name IN ($marks) AND f.public_flag=1 AND f.machine_name IN ('abstract','annotation','definition','summary') AND f.field_type IN ('text','textarea') ORDER BY FIELD(f.machine_name,'abstract','annotation','definition','summary'), f.id");
            $q->execute($c['types']);
            while($r=$q->fetch()){
                $id=(int)$r['material_id'];
                if(isset($previews[$id])&&$previews[$id]['summary']===''){$previews[$id]['summary']=autolink_preview_text($r['field_value']);}
            }
        }
        $cache[$key]=autolink_index($rows,$aliases,$c);
        $cache[$key]['previews']=$previews;
    }
    $index=$cache[$key];if(!$index['by_first']){return $html;}
    $href=static fn(int $id): string=>url('material.php?id='.$id);
    return autolink_filter($html,$rich,$index,(int)$row['id'],$href,$c['first_only'],$index['previews']);
}

return ['article_filter'=>'autolink_article_filter','settings_form'=>'autolink_settings_form','settings_save'=>'autolink_settings_save'];
