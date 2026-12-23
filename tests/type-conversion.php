<?php
declare(strict_types=1);
// Called by the disposable-database integration suite.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}

function test_type_conversion(PDO $pdo,int $author): void
{
    $newType=function(string $key)use($pdo):int{
        $pdo->prepare('INSERT INTO cms_content_types(machine_name,label,description) VALUES(?,?,?)')->execute([$key,$key,'']);
        return (int)$pdo->lastInsertId();
    };
    $old=$newType('conversion_old');$new=$newType('conversion_new');$outer=$newType('conversion_outer');
    $field=function(int $type,string $key,int $target,bool $required=false)use($pdo):int{
        $pdo->prepare("INSERT INTO cms_content_fields(type_id,machine_name,label,field_type,required_flag,options_json,help_text) VALUES(?,?,?,'entity_reference',?,'[]','')")->execute([$type,$key,$key,(int)$required]);
        $id=(int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO cms_reference_fields(field_id,target_type_id,multiple_flag) VALUES(?,?,1)')->execute([$id,$target]);
        return $id;
    };
    $oldLink=$field($old,'peer',$old);$newLink=$field($new,'peer',$new);
    $incoming=$field($outer,'old_related',$old,true);$compatible=$field($outer,'new_related',$new);
    $material=function(int $type,string $title)use($pdo,$author):int{
        $pdo->prepare("INSERT INTO cms_materials(title,body,material_date,status,author_id) VALUES(?,?,'2026-12-20','draft',?)")->execute([$title,'Body',$author]);
        $id=(int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO cms_material_type_map(material_id,type_id) VALUES(?,?)')->execute([$id,$type]);
        return $id;
    };
    $a=$material($old,'Conversion A');$b=$material($old,'Conversion B');$c=$material($old,'Conversion C');$s=$material($outer,'Incoming source');
    $link=$pdo->prepare('INSERT INTO cms_material_references(source_id,field_id,target_id,position) VALUES(?,?,?,?)');
    $link->execute([$a,$oldLink,$b,0]);$link->execute([$b,$oldLink,$a,0]);
    $link->execute([$s,$incoming,$a,0]);$link->execute([$s,$incoming,$c,1]);
    // A legacy inconsistent row can become valid after conversion.
    $link->execute([$s,$compatible,$a,0]);
    $before=snapshot($pdo);$historyBefore=(int)$pdo->query('SELECT COUNT(*) FROM cms_material_type_history')->fetchColumn();
    $plan=type_conversion_batch_plan([$a,$b],$new);
    expect(!$plan['errors']&&count($plan['incoming'])===2&&$plan['items'][$a]['plan']['values'][$newLink]===[$b]&&snapshot($pdo)===$before,'conversion preview projects cyclic references without writes');
    try{change_material_types([$a,$b],$new,$plan['token'],false);throw new RuntimeException('Conversion lacked confirmation');}
    catch(InvalidArgumentException $e){expect(snapshot($pdo)===$before,'unconfirmed conflict rejected without changes');}
    // Same conflict count, different edge: the old count-only token missed this.
    $pdo->prepare('DELETE FROM cms_material_references WHERE source_id=? AND field_id=? AND target_id=?')->execute([$s,$incoming,$a]);
    $link->execute([$s,$incoming,$b,0]);$changed=snapshot($pdo);
    try{change_material_types([$a,$b],$new,$plan['token'],true);throw new RuntimeException('Stale preview accepted');}
    catch(InvalidArgumentException $e){expect(snapshot($pdo)===$changed,'changed conflict identity invalidates preview');}
    $plan=type_conversion_batch_plan([$a,$b],$new);
    $pdo->exec("CREATE TRIGGER conversion_failure BEFORE INSERT ON cms_material_references FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test rollback'");
    try{change_material_types([$a,$b],$new,$plan['token'],true);throw new RuntimeException('Expected rollback');}
    catch(PDOException $e){
        expect(snapshot($pdo)===$changed&&(int)$pdo->query('SELECT COUNT(*) FROM cms_material_type_history')->fetchColumn()===$historyBefore,'conversion failure rolls back links, types and history');
    }finally{$pdo->exec('DROP TRIGGER conversion_failure');}
    $report=change_material_types([$a,$b],$new,$plan['token'],true);
    expect(count($report['converted'])===2&&count($report['removed'])===1&&count($report['kept'])===1&&material_reference_values($a)[$newLink]===[$b]&&material_reference_values($b)[$newLink]===[$a],'batch conversion preserves projected cycle');
    expect(material_reference_values($s)[$incoming]===[$c]&&material_find($a)['body']==='Body'&&count(type_conversion_history($a))===1,'only conflict removed; other link, body and history preserved');
    $retry=type_conversion_batch_plan([$a,$b],$new);
    expect(count($retry['skipped'])===2&&!$retry['items'],'already converted materials skipped');
    $single=type_conversion_plan($c,content_type($old),content_type($new));
    expect($single['blocked']===1,'single conversion lists actual blocker');
    try{change_material_type($c,$old,$new,$single['token'],[],[],false);throw new RuntimeException('Expected confirmation');}
    catch(InvalidArgumentException $e){expect((int)content_type_for_material($c)['id']===$old,'single conversion requires confirmation');}
    change_material_type($c,$old,$new,$single['token'],[],[],true);
    expect(!isset(material_reference_values($s)[$incoming])&&material_reference_values($s)[$compatible]===[$a]&&(int)content_type_for_material($c)['id']===$new,'single conversion removes confirmed incompatible reference');
    $required=$field($new,'required_new',$outer,true);
    $d=$material($old,'Conversion D');
    $blocked=type_conversion_batch_plan([$d],$new);
    expect((bool)$blocked['errors'],'missing required field blocks batch preview');
    try{change_material_types([$d],$new,$blocked['token'],true);throw new RuntimeException('Required field ignored');}
    catch(InvalidArgumentException $e){expect((int)content_type_for_material($d)['id']===$old,'missing required field prevents writes');}
}
