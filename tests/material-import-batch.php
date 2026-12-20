<?php
declare(strict_types=1);
// Integration test: run only in a clean, disposable copy, with an account
// allowed to create/drop a uniquely named database on a test server.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(!getenv('ARZ_TEST_DB_PORT')||!getenv('ARZ_TEST_DB_USER')){echo "SKIP: disposable database required\n";exit;}
require __DIR__.'/../core/bootstrap.php';
require CMS_ROOT.'/core/installer.php';
require_once CMS_ROOT.'/modules/materials/exchange.php';
if(installed()){throw new RuntimeException('Use a clean disposable copy of CMS.');}
$db=['host'=>'127.0.0.1','port'=>(int)getenv('ARZ_TEST_DB_PORT'),'name'=>'arz_batch_test_'.bin2hex(random_bytes(8)),
    'user'=>getenv('ARZ_TEST_DB_USER'),'password'=>getenv('ARZ_TEST_DB_PASSWORD')?:''];
function expect(bool $ok,string $label): void {
    if(!$ok){throw new RuntimeException('FAIL: '.$label);}
    // No output before login/session initialisation.
    fwrite(STDERR,"PASS: $label\n");
}
function fail_preview(array $batch,string $message): void {
    try{material_json_preview(database(),$batch['input'],$batch['sources']);}
    catch(InvalidArgumentException $e){expect(str_contains($e->getMessage(),$message),$message);return;}
    throw new RuntimeException('Expected rejection: '.$message);
}
function pack_rows(array ...$rows): string {
    return json_encode(['format'=>'arzamas-materials','version'=>1,'materials'=>$rows],JSON_THROW_ON_ERROR);
}
function row(string $key,string $title,?string $ref=null): array {
    return ['key'=>$key,'type'=>'page','title'=>$title,'body'=>'<p>Test</p>','body_format'=>'html','status'=>'published',
        'fields'=>$ref===null?(object)[]:['related'=>$ref]];
}
function batch(array $a,array $b): array {
    return material_json_batch([['name'=>'a.json','raw'=>pack_rows($a)],['name'=>'b.json','raw'=>pack_rows($b)]],'2026-12-20');
}
function snapshot(PDO $pdo): array {
    $tables=['cms_materials','cms_material_type_map','cms_material_keys','cms_field_values','cms_material_references','cms_material_terms','cms_rich_materials','cms_aliases'];
    $rows=[];
    foreach($tables as $table){
        $values=$pdo->query('SELECT * FROM '.$table)->fetchAll();usort($values,fn($a,$b)=>strcmp(serialize($a),serialize($b)));$rows[$table]=$values;
    }
    return $rows;
}
$server=connect_database($db,false);
// Reserve the database ourselves so cleanup cannot affect any existing database.
$server->exec('CREATE DATABASE `'.$db['name'].'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try{
    install_cms($db,'Batch test','batchadmin','Test-only-password-2026');
    expect(login('batchadmin','Test-only-password-2026'),'login on disposable installation');
    $pdo=database();$author=(int)current_user()['id'];$type=default_content_type_id();
    $pdo->prepare("INSERT INTO cms_content_fields(type_id,machine_name,label,field_type,options_json,help_text) VALUES(?,'related','Related','entity_reference','[]','')")->execute([$type]);
    $field=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO cms_reference_fields(field_id,target_type_id,multiple_flag) VALUES(?,?,1)')->execute([$field,$type]);
    $before=snapshot($pdo);
    $pair=batch(row('one','One','two'),row('two','Two','one'));
    $plan=material_json_preview($pdo,$pair['input'],$pair['sources']);
    expect($plan['new']===2&&$plan['references']===2&&snapshot($pdo)===$before,'cyclic cross-file references, read-only preview');
    fail_preview(batch(row('missing','Missing','absent'),row('unused','Unused')),'a.json');
    fail_preview(batch(row('first','Same'),row('second','same')),'Повтор заголовка');
    // Force failure after both material rows and keys have been written.
    $pdo->exec("CREATE TRIGGER batch_failure BEFORE INSERT ON cms_material_references FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test rollback'");
    try{material_json_apply($pdo,$pair['input'],$plan['hash'],$author,$pair['sources']);throw new RuntimeException('Expected rollback');}
    catch(PDOException $e){expect(snapshot($pdo)===$before&&!$pdo->inTransaction(),'late reference failure rolls back entire batch');}
    $pdo->exec('DROP TRIGGER batch_failure');
    $result=material_json_apply($pdo,$pair['input'],$plan['hash'],$author,$pair['sources']);
    expect($result['new']===2&&(int)$pdo->query('SELECT COUNT(*) FROM cms_material_references')->fetchColumn()===2,'both files imported with references');
    expect((int)$pdo->query("SELECT COUNT(*) FROM cms_materials WHERE title IN ('One','Two') AND status='draft'")->fetchColumn()===2,'both saved as drafts');
    $after=snapshot($pdo);
    $retry=material_json_preview($pdo,$pair['input'],$pair['sources']);
    expect($retry['skipped']===2&&$retry['new']===0,'re-import skips existing keys');
    material_json_apply($pdo,$pair['input'],$retry['hash'],$author,$pair['sources']);
    expect(snapshot($pdo)===$after,'re-import changes nothing');
    $single=material_json_batch([['name'=>'single.json','raw'=>pack_rows(row('three','Three','one'))]],'2026-12-20');
    $singlePlan=material_json_preview($pdo,$single['input'],$single['sources']);
    material_json_apply($pdo,$single['input'],$singlePlan['hash'],$author,$single['sources']);
    expect((int)$pdo->query('SELECT COUNT(*) FROM cms_material_references')->fetchColumn()===3,'single file links to existing material');
    $stale=batch(row('four','Four'),row('five','Five'));
    $stalePlan=material_json_preview($pdo,$stale['input'],$stale['sources']);
    $pdo->exec("UPDATE cms_material_keys SET machine_name='renamed' WHERE machine_name='three'");
    $changed=snapshot($pdo);
    try{material_json_apply($pdo,$stale['input'],$stalePlan['hash'],$author,$stale['sources']);throw new RuntimeException('Expected stale preview rejection');}
    catch(InvalidArgumentException $e){expect(snapshot($pdo)===$changed&&str_contains($e->getMessage(),'изменились'),'stale preview rejected without writes');}
}finally{
    $server->exec('DROP DATABASE `'.$db['name'].'`');
}
