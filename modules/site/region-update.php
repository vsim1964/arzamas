<?php
declare(strict_types=1);

function region_update_read(): array
{
    $path=CMS_ROOT.'/site/config/region-update.json';
    if(!is_file($path)||is_link($path)||filesize($path)>65536){throw new InvalidArgumentException('Файл обновления региона отсутствует или слишком велик.');}
    $data=json_decode((string)file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
    if(!is_array($data)||($data['format']??null)!=='arzamas-region-update-v1'||!isset(layout_regions()[$data['region']??''])||!is_string($data['label']??null)){throw new InvalidArgumentException('Некорректный профиль обновления региона.');}
    foreach(['before','after'] as $key){
        if(!is_array($data[$key]??null)||!array_is_list($data[$key])||!count($data[$key])||count($data[$key])>20){throw new InvalidArgumentException('Некорректный набор блоков региона.');}
    }
    return $data;
}
function region_update_specs(array $specs): array
{
    $out=[];
    foreach($specs as $s){
        if(!is_array($s)||!in_array($s['kind']??'', ['text','html','site_footer'],true)||!is_int($s['weight']??null)||abs($s['weight'])>10000||!is_bool($s['show_title']??null)){throw new InvalidArgumentException('Некорректный блок обновления региона.');}
        $def=block_definition_normalize(array_replace(block_definition_defaults(),['label'=>$s['label'],'kind'=>$s['kind'],'body'=>$s['body']??'','show_title'=>0]),[],[]);
        $out[]=['definition'=>$def,'weight'=>$s['weight'],'show_title'=>$s['show_title']];
    }
    return $out;
}
function region_update_matches(array $layout,string $region,array $specs,array $library): bool
{
    $items=array_values(array_filter($layout['items'],static fn($r)=>$r['region']===$region));
    if(count($items)!==count($specs)){return false;}
    usort($items,static fn($a,$b)=>$a['weight']<=>$b['weight']);
    usort($specs,static fn($a,$b)=>$a['weight']<=>$b['weight']);
    $byId=array_column($library,null,'id');
    foreach($items as $i=>$item){
        $b=$byId[$item['block_id']]??null;$s=$specs[$i];$d=$s['definition'];
        if(!$b||!$b['enabled']||!$item['enabled']||$item['weight']!==$s['weight']||$item['show_title']!==$s['show_title']||$b['kind']!==$d['kind']||$b['label']!==$d['label']||(string)$b['body']!==$d['body']){return false;}
    }
    return true;
}
function region_update_apply(array $patch,?string $updateKey=null): array
{
    $before=region_update_specs($patch['before']);$after=region_update_specs($patch['after']);$region=$patch['region'];
    return site_profile_transaction(static function(PDO $pdo) use($before,$after,$region,$updateKey): array{
        $settings=$pdo->query('SELECT name,value FROM cms_settings FOR UPDATE')->fetchAll(PDO::FETCH_KEY_PAIR);
        $pdo->query('SELECT id FROM cms_blocks FOR UPDATE')->fetchAll();
        $library=block_library_list();$matches=[];$report=['active'=>0,'draft'=>0,'skipped'=>0,'unchanged'=>0,'blocks'=>0,'warnings'=>[]];
        if($updateKey!==null&&isset($settings[$updateKey])){return $report;}
        foreach($settings as $key=>$value){
            $target=layout_parse_key((string)$key);if(!$target||$value===''){continue;}
            try{$layout=layout_decode($value);}catch(Throwable $e){$report['skipped']++;continue;}
            if($layout['mode']!=='blocks'){continue;}
            if(region_update_matches($layout,$region,$after,$library)){$report['unchanged']++;continue;}
            if(!region_update_matches($layout,$region,$before,$library)){$report['skipped']++;continue;}
            $matches[]=[$target,$layout,$key,$value];
        }
        if(!$matches){if($updateKey!==null&&$report['unchanged']>0){theme_setting_set($pdo,$updateKey,'1');}return $report;}
        $new=[];
        foreach($after as $s){
            $d=$s['definition'];$id=0;
            foreach($library as $b){
                if($b['label']!==$d['label']){continue;}
                if($b['kind']===$d['kind']&&$b['enabled']&&(string)$b['body']===$d['body']){$id=(int)$b['id'];break;}
                throw new InvalidArgumentException('Блок «'.$d['label'].'» уже изменён. Обновление не перезаписывает его.');
            }
            if(!$id){$id=block_save(0,$d);$library[]=$d+['id'=>$id];$report['blocks']++;}
            $new[]=['block_id'=>$id,'region'=>$region,'weight'=>$s['weight'],'enabled'=>true,'show_title'=>$s['show_title']];
        }
        $library=block_library_list();$prepared=site_profile_state($settings);
        foreach($matches as [$t,$layout,$key,$old]){
            $items=array_values(array_filter($layout['items'],static fn($r)=>$r['region']!==$region));
            $layout=layout_normalize($t['scope'],$layout['mode'],array_merge($items,$new),$library,layout_appearance($layout));
            layout_validate_active($t['scope'],$layout,$library);
            // Keep the previous layout in a separate setting; old block definitions are retained.
            if($updateKey!==null){theme_setting_set($pdo,'layout_backup_'.substr(hash('sha256',$updateKey.'|'.$key),0,32),$old);}
            layout_save($pdo,$t['scope'],$t['stage'],$layout,$t['level'],$t['id']);
            if($t['stage']==='draft'&&isset($prepared[$key])&&is_string($prepared[$key])&&hash_equals($prepared[$key],hash('sha256',$old))){
                $prepared[$key]=hash('sha256',json_encode($layout,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
            }
            $report[$t['stage']]++;
        }
        theme_setting_set($pdo,'site_profile_prepared',json_encode($prepared,JSON_THROW_ON_ERROR));
        if($updateKey!==null){theme_setting_set($pdo,$updateKey,'1');}
        return $report;
    });
}
