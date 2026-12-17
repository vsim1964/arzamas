<?php
declare(strict_types=1);

// A trusted local JSON profile contains data only. No PHP callbacks or SQL from the profile.
function site_profile_read(): array
{
    $path=CMS_ROOT.'/site/config/presentations.json';
    if(!is_file($path)||is_link($path)||filesize($path)>262144){throw new InvalidArgumentException('Файл профиля сайта отсутствует или слишком велик.');}
    $p=json_decode((string)file_get_contents($path),true,64,JSON_THROW_ON_ERROR);
    if(!is_array($p)||($p['format']??'')!=='arzamas-site-presentations-v1'||!is_string($p['label']??null)||!valid_label($p['label'])){throw new InvalidArgumentException('Неверный формат профиля сайта.');}
    foreach(['menus'=>50,'views'=>100,'blocks'=>150,'layouts'=>150] as $key=>$limit){
        if(!is_array($p[$key]??null)||count($p[$key])>$limit){throw new InvalidArgumentException('Некорректный раздел профиля: '.$key);}
    }
    return $p;
}
function site_profile_material_key(PDO $pdo,string $key): int
{
    $q=$pdo->prepare("SELECT k.material_id FROM cms_material_keys k JOIN cms_materials m ON m.id=k.material_id WHERE k.machine_name=? AND m.status='published'");
    $q->execute([$key]);return (int)$q->fetchColumn();
}
function site_profile_target(PDO $pdo,array $spec,array $types): array
{
    $scope=$spec['scope']??'';$level='scope';$id=0;
    if(isset($spec['type'])){
        $id=(int)($types[$spec['type']]['id']??0);$level=$scope==='material'?'type':'page';
        if(!in_array($scope,['material','section'],true)||!$id){throw new InvalidArgumentException('Не найден тип для компоновки.');}
    }elseif(isset($spec['material_key'])){
        $id=site_profile_material_key($pdo,$spec['material_key']);$level='page';
        if($scope!=='material'||!$id){throw new InvalidArgumentException('Не найден опубликованный материал для компоновки.');}
    }
    layout_key($scope,'draft',$level,$id);
    return [$scope,$level,$id];
}
function site_profile_placements(array $spec,array $blockIds): array
{
    $items=[];
    foreach($spec['items']??[] as $r){
        if(!is_array($r)||!is_string($r[0]??null)||!array_key_exists($r[0],$blockIds)){throw new InvalidArgumentException('Неизвестный блок профиля.');}
        $id=$blockIds[$r[0]];if($id===null){continue;}
        $items[]=['block_id'=>$id,'region'=>$r[1]??'','weight'=>$r[2]??null,'enabled'=>true,'show_title'=>($r[3]??false)===true];
    }
    return $items;
}
function site_profile_state(array $settings): array
{
    try{$state=json_decode($settings['site_profile_prepared']??'{}',true,32,JSON_THROW_ON_ERROR);return is_array($state)?$state:[];}
    catch(Throwable $e){return [];}
}
function site_profile_transaction(callable $work): mixed
{
    $pdo=database();$name='cms_site_profile_'.substr(hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),0,40);
    $q=$pdo->prepare('SELECT GET_LOCK(?,10)');$q->execute([$name]);$ok=(int)$q->fetchColumn();$q->closeCursor();
    if($ok!==1){throw new RuntimeException('Не удалось заблокировать применение профиля.');}
    try{
        $pdo->beginTransaction();
        try{$out=$work($pdo);$pdo->commit();return $out;}
        catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
    }finally{$q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$name]);}
}
function site_profile_prepare(array $profile,bool $replaceDrafts): array
{
    return site_profile_transaction(static function(PDO $pdo) use($profile,$replaceDrafts): array{
        // Never change existing menus, views, block definitions or active layouts.
        $settings=$pdo->query('SELECT name,value FROM cms_settings FOR UPDATE')->fetchAll(PDO::FETCH_KEY_PAIR);$types=content_types();$byType=array_column($types,null,'machine_name');
        $catalog=view_catalog();$vocabs=vocabularies();$menuIds=[];$viewIds=[];$blockIds=[];
        $report=['menus'=>0,'views'=>0,'blocks'=>0,'drafts'=>0,'skipped'=>0,'warnings'=>[]];
        $menus=array_column(menu_list(),null,'machine_name');
        foreach($profile['menus'] as $key=>$spec){
            $name=$spec['machine_name']??'';$label=$spec['label']??'';
            if(!valid_machine_name($name)||!valid_label($label)){throw new InvalidArgumentException('Некорректное меню профиля.');}
            if(isset($menus[$name])){
                $existing=$menus[$name];if(!$existing['enabled']||$existing['region']!=='manual'){throw new InvalidArgumentException('Меню «'.$label.'» уже существует, но отключено или размещено напрямую. Настройте его либо измените системное имя в профиле.');}
                $menuIds[$key]=(int)$existing['id'];continue;
            }
            $pdo->prepare("INSERT INTO cms_menus(machine_name,label,region,weight,enabled,show_title) VALUES(?,?,'manual',10,1,0)")->execute([$name,$label]);
            $id=(int)$pdo->lastInsertId();$menuIds[$key]=$id;$report['menus']++;
            $insert=$pdo->prepare("INSERT INTO cms_menu_items(menu_id,parent_id,label,target_kind,target_id,external_url,weight,enabled) VALUES(?,NULL,?,?,?,?,?,1)");
            foreach($spec['items'] as $i=>$item){
                $kind=$item['kind']??'';$target=0;$external=$item['url']??'';
                if(isset($item['type'])){$target=(int)($byType[$item['type']]['id']??0);}
                elseif(isset($item['material_key'])){$target=site_profile_material_key($pdo,$item['material_key']);}
                else{$target=(int)($item['target_id']??0);}
                if(!valid_label($item['label']??'')||site_target_path($kind,$target,$external)===null){throw new InvalidArgumentException('Недоступная цель пункта меню: '.($item['label']??''));}
                $insert->execute([$id,$item['label'],$kind,$target,$kind==='external'?$external:'',($i+1)*10]);
            }
        }
        $views=array_column(views_list(),null,'machine_name');
        foreach($profile['views'] as $key=>$spec){
            $name=$spec['machine_name']??'';$label=$spec['label']??'';
            if(!valid_machine_name($name)||!valid_label($label)){throw new InvalidArgumentException('Некорректное представление профиля.');}
            if(isset($views[$name])){
                $old=$views[$name];
                if(!$old['enabled']){throw new InvalidArgumentException('Представление «'.$label.'» уже существует и отключено. Включите его или измените системное имя в профиле.');}
                view_normalize_config(view_decode($old),$catalog,$types);
                $viewIds[$key]=(int)$old['id'];continue;
            }
            $ids=[];foreach($spec['types']??[] as $type){$id=(int)($byType[$type]['id']??0);if(!$id){throw new InvalidArgumentException('Не найден тип для представления: '.$type);}$ids[]=$id;}
            $config=view_normalize_config(array_replace(view_default_config(),$spec,['types'=>$ids]),$catalog,$types);
            $pdo->prepare('INSERT INTO cms_views(machine_name,label,description,enabled,config_json) VALUES(?,?,?,1,?)')->execute([$name,$label,(string)($spec['description']??''),json_encode($config,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
            $viewIds[$key]=(int)$pdo->lastInsertId();$report['views']++;
        }
        $library=block_library_list();$views=views_list();
        foreach($profile['blocks'] as $key=>$spec){
            $kind=$spec['kind']??'';if(!isset(block_registry()[$kind])||isset(block_registry()[$kind]['extension'])){throw new InvalidArgumentException('Профиль требует штатный вид блока: '.$kind);}
            $label=$spec['label']??block_kinds()[$kind];$body=$spec['body']??'';
            if(isset($spec['setting'])){$body=$settings[$spec['setting']]??'';}
            if(isset($spec['menu'])){$body=(string)($menuIds[$spec['menu']]??0);}
            if(!empty($spec['optional'])&&($body===''||($kind==='image_block'&&(!image_path($body)||!is_file(image_path($body))||is_link(image_path($body)))))){
                $blockIds[$key]=null;$report['warnings'][]='Пропущен необязательный блок «'.$label.'»: нет содержимого или файла.';continue;
            }
            $data=block_definition_normalize(array_replace(block_definition_defaults(),['label'=>$label,'kind'=>$kind,'body'=>$body,'view_id'=>isset($spec['view'])?($viewIds[$spec['view']]??0):null,'item_limit'=>$spec['item_limit']??5,'show_title'=>0]),$views,$vocabs);
            $found=null;
            foreach($library as $old){
                if(($spec['system']??false)===true&&$old['kind']===$kind&&$old['enabled']){$found=$old;break;}
                if($old['label']===$label&&$old['kind']===$kind&&$old['enabled']&&(string)$old['body']===(string)$data['body']&&(int)$old['view_id']===(int)$data['view_id']&&(int)$old['vocabulary_id']===(int)$data['vocabulary_id']&&(int)$old['item_limit']===(int)$data['item_limit']){$found=$old;break;}
            }
            if($found){$blockIds[$key]=(int)$found['id'];continue;}
            // Do not overwrite an edited block with the same label.
            foreach($library as $old){if($old['label']===$label){throw new InvalidArgumentException('Блок «'.$label.'» уже существует с другими настройками. Измените название в профиле или настройте существующий блок вручную.');}}
            $id=block_save(0,$data);$blockIds[$key]=$id;$library[]=$data+['id'=>$id];$report['blocks']++;
        }
        $library=block_library_list();$prepared=site_profile_state($settings);$seen=[];
        foreach($profile['layouts'] as $spec){
            [$scope,$level,$id]=site_profile_target($pdo,$spec,$byType);
            $draftKey=layout_key($scope,'draft',$level,$id);$activeKey=layout_key($scope,'active',$level,$id);
            if(isset($seen[$draftKey])){throw new InvalidArgumentException('Повтор цели компоновки.');}$seen[$draftKey]=true;
            if(!empty($settings[$activeKey])){$report['skipped']++;continue;}
            $layout=layout_normalize($scope,'blocks',site_profile_placements($spec,$blockIds),$library);
            layout_validate_active($scope,$layout,$library);
            $json=json_encode($layout,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $hash=hash('sha256',$json);
            if(!empty($settings[$draftKey])&&!hash_equals(hash('sha256',$settings[$draftKey]),$hash)&&!$replaceDrafts){$report['skipped']++;continue;}
            layout_save($pdo,$scope,'draft',$layout,$level,$id);$prepared[$draftKey]=$hash;$report['drafts']++;
        }
        theme_setting_set($pdo,'site_profile_prepared',json_encode($prepared,JSON_THROW_ON_ERROR));
        if(blocks_list()){$report['warnings'][]='Опубликованная компоновка заменяет старые региональные размещения. Проверьте нужные блоки в черновике.';}
        return $report;
    });
}
function site_profile_publish(): array
{
    return site_profile_transaction(static function(PDO $pdo): array{
        $settings=$pdo->query('SELECT name,value FROM cms_settings FOR UPDATE')->fetchAll(PDO::FETCH_KEY_PAIR);$library=block_library_list();$prepared=site_profile_state($settings);$catalog=view_catalog();$types=content_types();$checked=[];
        $report=['published'=>0,'skipped'=>0,'warnings'=>[]];
        foreach($prepared as $key=>$hash){
            $target=layout_parse_key((string)$key);
            if(!$target||$target['stage']!=='draft'||!is_string($hash)){continue;}
            ['scope'=>$scope,'level'=>$level,'id'=>$id]=$target;
            $active=layout_key($scope,'active',$level,$id);$json=$settings[$key]??'';
            if(!empty($settings[$active])||$json===''||!hash_equals($hash,hash('sha256',$json))||layout_target_label($scope,$level,$id)===null){$report['skipped']++;continue;}
            $layout=layout_decode($json);layout_validate_active($scope,$layout,$library);
            $byId=array_column($library,null,'id');
            foreach($layout['items'] as $item){
                $block=$byId[$item['block_id']];
                if($item['enabled']&&$block['enabled']&&$block['kind']==='view'){
                    $viewId=(int)$block['view_id'];if(isset($checked[$viewId])){continue;}
                    $view=view_find($viewId);
                    if(!$view||!$view['enabled']){throw new InvalidArgumentException('Представление блока «'.$block['label'].'» отключено или удалено.');}
                    view_normalize_config(view_decode($view),$catalog,$types);$checked[$viewId]=true;
                }
            }
            layout_save($pdo,$scope,'active',$layout,$level,$id);$report['published']++;
        }
        return $report;
    });
}


// Read-only retirement audit. Count even disabled/draft references so that
// deleting an old extension or definition cannot invalidate a saved layout.
function site_profile_audit(array $settings,array $library,array $placements,array $registry): array
{
    $byId=array_column($library,null,'id');$refs=[];$bad=[];$roots=[];
    foreach(page_type_labels() as $scope=>$label){
        $roots[$scope]=['label'=>$label,'ready'=>false];
        try{
            $json=$settings[layout_key($scope,'active')]??'';
            if($json===''){continue;}
            $layout=layout_decode($json);
            layout_validate_active($scope,$layout,$library);
            $roots[$scope]['ready']=$layout['mode']==='blocks';
        }catch(Throwable $e){$roots[$scope]['ready']=false;}
    }
    foreach($settings as $key=>$value){
        $target=layout_parse_key((string)$key);if(!$target||$value===''){continue;}
        try{$layout=layout_decode($value);}catch(Throwable $e){$bad[]=(string)$key;continue;}
        foreach($layout['items'] as $item){
            $id=$item['block_id'];$stage=$target['stage'];$refs[$id][$stage]=($refs[$id][$stage]??0)+1;
            if(!isset($byId[$id])){$bad[]=(string)$key;}
        }
    }
    foreach($placements as $p){$id=(int)$p['id'];$refs[$id]['placement']=($refs[$id]['placement']??0)+1;}
    $special=[];
    foreach($library as $b){
        $kind=$b['kind'];$def=$registry[$kind]??null;
        if(is_array($def)&&!isset($def['extension'])){continue;}
        $id=(int)$b['id'];$r=$refs[$id]??[];
        $special[]=['id'=>$id,'label'=>$b['label'],'kind'=>$kind,'extension'=>$def['extension']??null,'active'=>$r['active']??0,'draft'=>$r['draft']??0,'placement'=>$r['placement']??0];
    }
    return ['roots'=>$roots,'special'=>$special,'invalid'=>array_values(array_unique($bad))];
}
