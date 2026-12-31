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
    // Round-trip actual exported media, including rollback of the new files.
    $one=(int)$pdo->query("SELECT material_id FROM cms_material_keys WHERE machine_name='one'")->fetchColumn();
    $two=(int)$pdo->query("SELECT material_id FROM cms_material_keys WHERE machine_name='two'")->fetchColumn();
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jv6kAAAAASUVORK5CYII=',true);
    $image=image_store_raster(material_exchange_raster($png,'png'));
    $sidebar=image_store_raster(material_exchange_raster($png,'png'));
    $pdo->prepare('UPDATE cms_materials SET image_name=? WHERE id=?')->execute([$image,$one]);
    material_sidebar_save($pdo,$one,$sidebar);
    $longread=['mode'=>'embedded','source'=>"<!doctype html><p>Longread searchable prose</p><script>let value='NOT-INDEXED';</script>"];
    rich_save($pdo,$one,'<p>One</p><img src="data:image/png;base64,'.base64_encode($png).'" alt="Illustration">',$longread);
    $snapshotFile=tempnam(sys_get_temp_dir(),'arz-longread-snapshot-');
    try{
        file_put_contents($snapshotFile,backup_create());
        $restored=backup_read($snapshotFile);
        $rows=array_column($restored['tables']['cms_rich_materials'],'html','material_id');
        expect(longread_unpack($rows[$one])['longread']===$longread,'snapshot validation preserves exact longread source');
    }finally{@unlink($snapshotFile);}
    $none=material_export($pdo,[$one],null,'none');
    expect($none['count']===1&&!str_contains($none['json'],'data:image'),'single export with images omitted');
    expect(material_json_decode($none['json'],'2026-12-28')['one']['longread']===$longread,'JSON export preserves longread');
    $linked=material_export($pdo,[$one,$two],null,'links','https://example.org/');
    expect($linked['count']===2&&str_contains($linked['json'],'slot=main')&&str_contains($linked['json'],'slot=sidebar'),'selected export with image links');
    expect(material_export($pdo,null,$type,'none')['count']>=3,'type export');
    expect(material_export($pdo,null,null,'none')['count']===(int)$pdo->query('SELECT COUNT(*) FROM cms_materials')->fetchColumn(),'all material export with missing keys assigned');
    // Export by direct and inherited taxonomy assignments, with existing JSON/ZIP formats.
    $pdo->exec("INSERT INTO cms_vocabularies(machine_name,label,description) VALUES('export_scope_test','Export scope test','')");
    $exportVocab=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO cms_type_vocabularies(type_id,vocabulary_id) VALUES(?,?)')->execute([$type,$exportVocab]);
    $termInsert=$pdo->prepare("INSERT INTO cms_terms(vocabulary_id,parent_id,label,description) VALUES(?,?,?,'')");
    $termInsert->execute([$exportVocab,null,'Export parent']);$parent=(int)$pdo->lastInsertId();
    $termInsert->execute([$exportVocab,$parent,'Export child']);$child=(int)$pdo->lastInsertId();
    $termInsert->execute([$exportVocab,$child,'Export grandchild']);$grandchild=(int)$pdo->lastInsertId();
    $three=(int)$pdo->query("SELECT material_id FROM cms_material_keys WHERE machine_name='three'")->fetchColumn();
    $assign=$pdo->prepare('INSERT INTO cms_material_terms(material_id,term_id) VALUES(?,?)');
    $assign->execute([$one,$parent]);$assign->execute([$one,$child]);$assign->execute([$two,$child]);$assign->execute([$three,$grandchild]);
    try{
        $beforeTermPreview=snapshot($pdo);
        expect(material_export_preview($pdo,null,null,[$parent],false)['count']===1&&snapshot($pdo)===$beforeTermPreview,'read-only exact term preview');
        expect(material_export_preview($pdo,null,$type,[$parent,$child],true)['count']===3,'term preview with descendants, type and deduplication');
        $exact=material_export($pdo,null,null,'none','',[$parent]);
        expect(array_keys(material_json_decode($exact['json'],'2026-12-28'))===['one'],'exact term export contains only matching material');
        $tree=material_export($pdo,null,$type,'links','https://example.org/',[$parent,$child],true);
        expect(count(material_json_decode($tree['json'],'2026-12-28'))===3&&str_contains($tree['json'],'slot=main'),'term export with children, type and image links');
        $termZip=material_export($pdo,null,$type,'zip','',[$parent],true);
        try{
            $archive=material_archive_read($termZip['zip'],'2026-12-28');
            expect(count($archive['input'])===3&&isset($archive['input']['one']['media']['main']),'term ZIP compatible with existing importer and media');
        }finally{@unlink($termZip['zip']);}
    }finally{
        $pdo->prepare('DELETE FROM cms_material_terms WHERE term_id IN (?,?,?)')->execute([$parent,$child,$grandchild]);
        $pdo->prepare('DELETE FROM cms_type_vocabularies WHERE vocabulary_id=?')->execute([$exportVocab]);
        foreach([$grandchild,$child,$parent] as $tid){$pdo->prepare('DELETE FROM cms_terms WHERE id=?')->execute([$tid]);}
        $pdo->prepare('DELETE FROM cms_vocabularies WHERE id=?')->execute([$exportVocab]);
    }
    $zip=material_export($pdo,[$one],null,'zip');
    try{
        $archive=material_archive_read($zip['zip'],'2026-12-22');
        $copy=$archive['input']['one'];$copy['key']='media_copy';$copy['data']['title']='Media copy';
        $input=['media_copy'=>$copy];$plan=material_json_preview($pdo,$input);
        $filesBefore=glob(storage_upload_directory(CMS_ROOT).'/*');
        $pdo->exec("CREATE TRIGGER media_failure BEFORE INSERT ON cms_material_references FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test media rollback'");
        try{material_json_apply($pdo,$input,$plan['hash'],$author);throw new RuntimeException('Expected failure');}
        catch(PDOException $e){expect(glob(storage_upload_directory(CMS_ROOT).'/*')===$filesBefore,'failed import removes both images');}
        $pdo->exec('DROP TRIGGER media_failure');
        material_json_apply($pdo,$input,$plan['hash'],$author);
        $copyId=(int)$pdo->query("SELECT material_id FROM cms_material_keys WHERE machine_name='media_copy'")->fetchColumn();
        $mainName=material_find($copyId)['image_name'];$sideName=material_sidebar_image($copyId);
        expect($mainName!==$image&&$sideName!==$sidebar&&file_get_contents(image_path($mainName))===$png&&file_get_contents(image_path($sideName))===$png,'round-trip ZIP with fresh protected image names');
        expect(str_contains(rich_load($copyId),'data:image/png;base64,'),'round-trip inline image');
        expect(rich_record($copyId)['longread']===$longread&&str_contains(material_find($copyId)['body'],'Longread searchable prose')&&!str_contains(material_find($copyId)['body'],'NOT-INDEXED'),'ZIP round-trip longread and searchable body');
    }finally{@unlink($zip['zip']);}
    $stale=batch(row('four','Four'),row('five','Five'));
    $stalePlan=material_json_preview($pdo,$stale['input'],$stale['sources']);
    $pdo->exec("UPDATE cms_material_keys SET machine_name='renamed' WHERE machine_name='three'");
    $changed=snapshot($pdo);
    try{material_json_apply($pdo,$stale['input'],$stalePlan['hash'],$author,$stale['sources']);throw new RuntimeException('Expected stale preview rejection');}
    catch(InvalidArgumentException $e){expect(snapshot($pdo)===$changed&&str_contains($e->getMessage(),'изменились'),'stale preview rejected without writes');}
    require __DIR__.'/type-conversion.php';
    test_type_conversion($pdo,$author);
    // Verify real rendering with database-backed positions in both display modes.
    $positionType=default_content_type_id();
    $positionId=save_typed_material(0,['title'=>'Position test','body'=>'BODY-POSITION-TEST','summary'=>'','material_date'=>'2026-12-20','status'=>'draft'],null,$author,$positionType,[],[]);
    $pdo->prepare("UPDATE cms_materials SET status='published' WHERE id=?")->execute([$positionId]);
    $pdo->prepare("INSERT INTO cms_content_fields(type_id,machine_name,label,field_type,options_json,help_text) VALUES(?,'position_author','Author','text','[]','')")->execute([$positionType]);
    $positionField=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO cms_field_values(material_id,field_id,field_value) VALUES(?,?,?)')->execute([$positionId,$positionField,'AUTHOR-POSITION-TEST']);
    field_display_save($pdo,$positionField,'header');
    $positionRow=material_find($positionId);
    $positionFields=public_field_values($positionId);
    $positionContext=page_target_context('material',$positionId)+['type_id'=>$positionType];
    $positionContext['source']=['kind'=>'material','row'=>$positionRow,'type'=>content_type($positionType),'fields'=>$positionFields,'terms'=>[],'related'=>[]];
    $positionBlocks=[];
    foreach([['material_title','page_header'],['material_metadata','page_header'],['material_text','content'],['material_fields','after_content'],['material_field','after_content']] as $i=>$spec){
        $positionBlocks[]=array_replace(block_definition_defaults(),placement_defaults(),['id'=>$i+100,'kind'=>$spec[0],'region'=>$spec[1],'label'=>$spec[0],'body'=>(string)$positionField,'block_enabled'=>1,'show_title'=>0]);
    }
    $positionContext['layout_mode']='blocks';
    $rendered=[];$parts=[];$claimed=[];
    $positionBlocks[3]['body']='';
    $automaticBlocks=array_slice($positionBlocks,0,4);
    $positionRegions=prepare_public_regions($positionContext,$automaticBlocks,$rendered,$parts,$claimed);
    expect(substr_count(implode('',$positionRegions),'AUTHOR-POSITION-TEST')===1&&str_contains($positionRegions['page_header'],'AUTHOR-POSITION-TEST')&&!$claimed,'automatic position without independent block');
    // Independent placement wins over every automatic position, even if the
    // group has its own composition and happens to precede the block.
    $positionBlocks[4]['region']='page_bottom';
    $positionBlocks[4]['label']='HIDDEN AUTHOR LABEL';
    $positionBlocks[3]['options']=['group'=>['mode'=>'all','fields'=>[]]];
    foreach(array_keys(field_display_positions()) as $position){
        field_display_save($pdo,$positionField,$position);
        $rendered=[];$parts=[];
        $positionRegions=prepare_public_regions($positionContext,$positionBlocks,$rendered,$parts,$claimed);
        $positionHtml=implode('', $positionRegions);
        expect(substr_count($positionHtml,'AUTHOR-POSITION-TEST')===1&&str_contains($positionRegions['page_bottom'],'AUTHOR-POSITION-TEST')&&
            !str_contains($positionHtml,'HIDDEN AUTHOR LABEL')&&!str_contains($positionHtml,'<dt>Author</dt>')&&$claimed===[$positionField=>true]&&
            str_contains($positionRegions['content'],'BODY-POSITION-TEST')&&layout_render_complete('material',$rendered),'independent block wins over '.$position);
    }
    // Legacy group also yields to an explicit placement.
    field_display_save($pdo,$positionField,'legacy');
    $defaultGroup=$positionBlocks;unset($defaultGroup[3]['options']);
    $positionRegions=prepare_public_regions($positionContext,$defaultGroup,placedFieldIds:$claimed);
    expect(substr_count(implode('',$positionRegions),'AUTHOR-POSITION-TEST')===1&&str_contains($positionRegions['page_bottom'],'AUTHOR-POSITION-TEST'),'default group yields to explicit block');
    field_display_save($pdo,$positionField,'header');
    $disabled=$positionBlocks;$disabled[4]['enabled']=0;
    $positionRegions=prepare_public_regions($positionContext,$disabled,placedFieldIds:$claimed);
    expect(!$claimed&&str_contains($positionRegions['page_header'],'AUTHOR-POSITION-TEST'),'disabled placement restores automatic position');
    $wrongType=$positionBlocks;$wrongType[4]['material_type_id']=$positionType+999;
    $positionRegions=prepare_public_regions($positionContext,$wrongType,placedFieldIds:$claimed);
    expect(!$claimed&&str_contains($positionRegions['page_header'],'AUTHOR-POSITION-TEST'),'nonmatching placement does not suppress field');
    // Common block resolves the current attachment; a manually placed
    // subtitle uses the same precedence without changing other settings.
    $key=common_field_promote($pdo,$positionField);
    $common=$positionBlocks;$common[4]['kind']='material_common_field';$common[4]['body']=$key;$common[4]['show_title']=1;
    $positionRegions=prepare_public_regions($positionContext,$common,placedFieldIds:$claimed);
    expect($claimed===[$positionField=>true]&&substr_count(implode('',$positionRegions),'AUTHOR-POSITION-TEST')===1&&
        str_contains($positionRegions['page_bottom'],'HIDDEN AUTHOR LABEL'),'common field block wins and displayed block title works');
    $subtitleContext=$positionContext;$subtitleContext['source']['fields'][0]['machine_name']='subtitle';
    $subtitle=$positionBlocks;$subtitle[4]['kind']='material_subtitle';$subtitle[4]['body']='';
    $positionRegions=prepare_public_regions($subtitleContext,$subtitle,placedFieldIds:$claimed);
    expect($claimed===[$positionField=>true]&&str_contains($positionRegions['page_bottom'],'class="material-subtitle"')&&
        substr_count(implode('',$positionRegions),'AUTHOR-POSITION-TEST')===1,'semantic subtitle wins');
    $positionRegions=prepare_public_regions($positionContext,$subtitle,placedFieldIds:$claimed);
    expect(!$claimed&&str_contains($positionRegions['page_header'],'AUTHOR-POSITION-TEST'),'unbound semantic subtitle preserves automatic output');
    // Group exclusion is not a public permission; explicit placement still works.
    field_group_save($pdo,$positionField,false);
    $positionRegions=prepare_public_regions($positionContext,$positionBlocks,placedFieldIds:$claimed);
    expect($claimed===[$positionField=>true]&&substr_count(implode('',$positionRegions),'AUTHOR-POSITION-TEST')===1,'group-excluded public field still renders independently');
    field_group_save($pdo,$positionField,true);
    $positionContext['layout_mode']='native';
    $nativeBlocks=array_slice($positionBlocks,3);$nativeBlocks[1]['region']='material_header';
    $nativeRegions=prepare_public_regions($positionContext,$nativeBlocks,placedFieldIds:$claimed);
    expect(str_contains($nativeRegions['material_header'],'AUTHOR-POSITION-TEST')&&!str_contains($nativeRegions['after_content'],'AUTHOR-POSITION-TEST'),'native mode independent placement wins');
    $nativeRender=static function(array $row,array $type,array $fields,array $regions,array $claimed): string{
        $previous=$GLOBALS['cms_page_layout']??null;
        $GLOBALS['cms_page_layout']=['regions'=>$regions,'material_explicit_field_ids'=>$claimed];$terms=[];$related=[];$relatedPage=1;
        ob_start();
        try{require CMS_ROOT.'/themes/base/templates/material.php';return (string)ob_get_clean();}
        finally{if($previous===null){unset($GLOBALS['cms_page_layout']);}else{$GLOBALS['cms_page_layout']=$previous;}}
    };
    $nativeHtml=$nativeRender($positionRow,content_type($positionType),$positionFields,$nativeRegions,$claimed);
    expect(substr_count($nativeHtml,'AUTHOR-POSITION-TEST')===1&&strpos($nativeHtml,'AUTHOR-POSITION-TEST')<strpos($nativeHtml,'BODY-POSITION-TEST'),'native article respects manual position without duplicate');
    $nativeRegions=prepare_public_regions($positionContext,[],placedFieldIds:$claimed);
    $nativeHtml=$nativeRender($positionRow,content_type($positionType),$positionFields,$nativeRegions,$claimed);
    expect(!$claimed&&substr_count($nativeHtml,'AUTHOR-POSITION-TEST')===1&&strpos($nativeHtml,'AUTHOR-POSITION-TEST')<strpos($nativeHtml,'BODY-POSITION-TEST'),'removing block restores native automatic position');
    $pdo->prepare('UPDATE cms_content_fields SET public_flag=0 WHERE id=?')->execute([$positionField]);
    expect(public_field_values($positionId)===[],'private positioned field is omitted from public source');
    $positionContext['source']['fields']=public_field_values($positionId);
    $privateRegions=prepare_public_regions($positionContext,$positionBlocks,placedFieldIds:$claimed);
    expect(!$claimed&&!str_contains(implode('',$privateRegions),'AUTHOR-POSITION-TEST'),'private field cannot be made public by placing a block');
    field_display_save($pdo,$positionField,'legacy');
    expect(field_display_position(site_settings(),$positionField)==='legacy','return to previous behavior clears stored position');

    // Library style is shared live by mapped and ordinary placements, and
    // can be overridden without changing settings or block data.
    $styleBlockId=block_save(0,array_replace(block_definition_defaults(),['label'=>'Shared style','kind'=>'text','body'=>'STYLE-LIBRARY-FIXTURE','show_title'=>0]));
    $styleBase=['class'=>'shared-fixture','style'=>['font-size'=>'24px','color'=>'#112233']];
    block_library_style_save($pdo,$styleBlockId,$styleBase);
    expect(block_library_style(site_settings(),$styleBlockId)===$styleBase,'library style persisted');
    $b=block_find($styleBlockId);
    $styleRows=[
        array_replace($b,placement_defaults(),['region'=>'page_header','block_enabled'=>1,'show_title'=>0]),
        array_replace($b,placement_defaults(),['region'=>'right','block_enabled'=>1,'show_title'=>0,'options'=>['style'=>['font-size'=>'18px']]]),
        array_replace($b,placement_defaults(),['region'=>'page_bottom','block_enabled'=>1,'show_title'=>0,'options'=>['inherit_style'=>false]]),
    ];
    $regions=prepare_public_regions($positionContext,$styleRows);
    expect(str_contains($regions['page_header'],'class="site-block shared-fixture"')&&str_contains($regions['page_header'],block_style_attributes($styleBase))&&
        str_contains($regions['right'],block_style_attributes(['style'=>['font-size'=>'18px','color'=>'#112233']]))&&!str_contains($regions['page_bottom'],'data-block-style'),'library styling inherited, partial override and explicit opt-out in real rendering');
    $styleBase['style']['color']='#556677';
    block_library_style_save($pdo,$styleBlockId,$styleBase);
    $regions=prepare_public_regions($positionContext,$styleRows);
    expect(str_contains($regions['page_header'],block_style_attributes($styleBase))&&str_contains($regions['right'],block_style_attributes(['style'=>['font-size'=>'18px','color'=>'#556677']])),'library changes propagate to unchanged placements');
    $ordinary=placement_save(0,$styleBlockId,array_replace(placement_defaults(),['region'=>'page_header','show_title'=>0,'page_scope'=>'material']));
    $regions=prepare_public_regions($positionContext);
    expect(str_contains($regions['page_header'],'STYLE-LIBRARY-FIXTURE')&&str_contains($regions['page_header'],block_style_attributes($styleBase)),'ordinary placement inherits library style');
    theme_setting_set($pdo,'placement_options_'.$ordinary,json_encode(['style'=>['font-size'=>'16px']],JSON_THROW_ON_ERROR));
    $regions=prepare_public_regions($positionContext);
    expect(str_contains($regions['page_header'],block_style_attributes(['style'=>['font-size'=>'16px','color'=>'#556677']])),'ordinary placement retains individual override');
    placement_options_delete($pdo,$ordinary);
    expect(block_library_style(site_settings(),$styleBlockId)===$styleBase,'deleting placement options leaves shared style');
    block_library_style_save($pdo,$styleBlockId,[]);
    expect(!isset(site_settings()['block_library_style_'.$styleBlockId]),'reset deletes shared styling');
    block_library_style_save($pdo,$styleBlockId,$styleBase);
    placement_options_delete($pdo,$styleBlockId,true);
    expect(!isset(site_settings()['block_library_style_'.$styleBlockId]),'whole block deletion removes shared style');
    $pdo->prepare('DELETE FROM cms_blocks WHERE id=?')->execute([$styleBlockId]);

    // A vocabulary field is independent of ordinary taxonomy assignments.
    require_once CMS_ROOT.'/modules/types/exchange.php';
    $pdo->exec("INSERT INTO cms_vocabularies(machine_name,label,description) VALUES('test_authors_340','Authors','')");
    $vocabId=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO cms_terms(vocabulary_id,label,description) VALUES(?,'Test Author 340','')")->execute([$vocabId]);
    $termId=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO cms_content_fields(type_id,machine_name,label,field_type,options_json,help_text) VALUES(?,'test_author_340','Author','term_reference',?,'')")->execute([$positionType,'["test_authors_340"]']);
    $authorField=(int)$pdo->lastInsertId();
    $f=content_field($positionType,$authorField);
    expect(valid_field_value($f,(string)$termId)&&!valid_field_value($f,'999999999'),'term membership validation');
    ob_start();render_custom_field($f,(string)$termId);$editor=ob_get_clean();
    expect(str_contains($editor,'Test Author 340')&&str_contains($editor,'selected'),'term is selected in the material editor');
    $pdo->prepare('INSERT INTO cms_field_values(material_id,field_id,field_value) VALUES(?,?,?)')->execute([$positionId,$authorField,(string)$termId]);
    $public=public_field_values($positionId);
    ob_start();render_positioned_fields($public,'header');$html=ob_get_clean();
    expect(str_contains($html,'Test Author 340')&&str_contains($html,'term.php?id='.$termId),'term link on the public article');
    expect(in_array($positionId,array_map('intval',array_column(published_term_materials($termId,1),'id')),true),'author page includes published article');
    $catalog=view_catalog();expect(view_valid_value($catalog['f_'.$authorField],(string)$termId),'Views validates term field filter');
    ob_start();render_view_cell('f_'.$authorField,$catalog['f_'.$authorField],['values'=>['f_'.$authorField=>(string)$termId]]);$cell=ob_get_clean();
    expect(str_contains($cell,'Test Author 340'),'Views renders term label');
    try{field_term_require_deletable($pdo,$vocabId,$termId);throw new RuntimeException('Expected term protection');}
    catch(InvalidArgumentException $e){expect(true,'used term protected');}
    try{field_term_require_deletable($pdo,$vocabId);throw new RuntimeException('Expected vocabulary protection');}
    catch(InvalidArgumentException $e){expect(true,'used vocabulary protected');}
    $pdo->exec("INSERT INTO cms_content_types(machine_name,label,description) VALUES('test_shared_340','Shared fields','')");
    $otherType=(int)$pdo->lastInsertId();
    field_display_save($pdo,$authorField,'header');
    $otherField=field_shared_attach($pdo,$authorField,$otherType);
    $settings=site_settings();$key=field_shared_key($settings,$authorField);
    expect($key!==''&&$key===field_shared_key($settings,$otherField)&&field_display_position($settings,$otherField)==='header','shared field attachment preserves configuration');
    field_shared_update($pdo,$otherField,'Author updated','Shared help');
    expect(content_field($positionType,$authorField)['label']==='Author updated'&&content_field($otherType,$otherField)['help_text']==='Shared help','shared field metadata synchronized');
    $types=type_json_decode(type_json_export($pdo));
    expect($types['test_shared_340']['fields']['test_author_340']['shared_key']===$key,'shared group survives type export and decode');
    $typePlan=type_json_preview($pdo,$types);
    expect($typePlan['counts']['fields_new']===0,'shared type JSON compatible with existing data');
    $portable=material_json_decode(material_json_export($pdo,$positionId),'2026-12-20');
    $new=array_values($portable)[0];expect($new['fields']['test_author_340']===['Test Author 340'],'portable term path exported');
    $new['key']='author_roundtrip_340';$new['data']['title']='Author round-trip 340';
    $input=['author_roundtrip_340'=>$new];$plan=material_json_preview($pdo,$input);
    material_json_apply($pdo,$input,$plan['hash'],$author);
    $newId=(int)$pdo->query("SELECT material_id FROM cms_material_keys WHERE machine_name='author_roundtrip_340'")->fetchColumn();
    expect(field_values($newId)[$authorField]===(string)$termId,'portable term path imported');

    // Bulk editing uses the same validation and storage as the individual editor.
    require_once CMS_ROOT.'/modules/types/bulk-fields.php';
    $actor=current_user();
    $pdo->prepare("INSERT INTO cms_content_fields(type_id,machine_name,label,field_type,options_json,help_text) VALUES(?,'bulk_author_341','Bulk author','text','[]','')")->execute([$positionType]);
    $bulkField=(int)$pdo->lastInsertId();
    $bulkOther=field_shared_attach($pdo,$bulkField,$otherType);
    $bulkOtherId=save_typed_material(0,['title'=>'Shared bulk test','body'=>'Untouched','summary'=>'','material_date'=>'2026-12-20','status'=>'draft'],null,$author,$otherType,[],[]);
    $pdo->prepare('INSERT INTO cms_field_values(material_id,field_id,field_value) VALUES(?,?,?)')->execute([$positionId,$bulkField,'Original author']);
    $ids=[$positionId,$newId];$plan=bulk_field_plan($ids,$bulkField,'empty','New author',$actor);
    expect($plan['changed']===1&&$plan['skipped']===1&&!isset(field_values($newId)[$bulkField]),'bulk preview changes no field values');
    $report=bulk_field_apply($ids,$bulkField,'empty',$plan['value'],$plan['token'],$author);
    expect($report['changed']===1&&field_values($positionId)[$bulkField]==='Original author'&&field_values($newId)[$bulkField]==='New author','bulk fill preserves nonempty author');
    $plan=bulk_field_plan($ids,$bulkField,'replace','Replacement',$actor);
    $pdo->prepare('UPDATE cms_field_values SET field_value=? WHERE material_id=? AND field_id=?')->execute(['Concurrent edit',$positionId,$bulkField]);
    try{bulk_field_apply($ids,$bulkField,'replace',$plan['value'],$plan['token'],$author);throw new RuntimeException('Expected stale rejection');}
    catch(InvalidArgumentException $e){expect(field_values($newId)[$bulkField]==='New author','stale bulk preview rejected without partial changes');}
    $plan=bulk_field_plan($ids,$bulkField,'replace','Replacement',$actor);
    $pdo->exec("CREATE TRIGGER bulk_field_failure BEFORE UPDATE ON cms_field_values FOR EACH ROW BEGIN IF NEW.material_id=".((int)$newId)." AND NEW.field_id=".((int)$bulkField)." THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test bulk rollback'; END IF; END");
    try{bulk_field_apply($ids,$bulkField,'replace',$plan['value'],$plan['token'],$author);throw new RuntimeException('Expected rollback');}
    catch(PDOException $e){expect(field_values($positionId)[$bulkField]==='Concurrent edit'&&field_values($newId)[$bulkField]==='New author','bulk field transaction rolls back earlier writes');}
    $pdo->exec('DROP TRIGGER bulk_field_failure');
    $report=bulk_field_apply($ids,$bulkField,'replace',$plan['value'],$plan['token'],$author);
    expect($report['changed']===2&&field_values($positionId)[$bulkField]==='Replacement'&&field_values($newId)[$bulkField]==='Replacement','bulk replace updates both values');
    $mixed=[$positionId,$bulkOtherId];$choices=bulk_field_selection($mixed,$actor);
    $sharedChoice=0;
    foreach($choices['fields'] as $fid=>$entry){if($entry['field']['machine_name']==='bulk_author_341'){$sharedChoice=$fid;}}
    expect($sharedChoice>0&&!isset($choices['fields'][$positionField]),'mixed types expose only compatible shared fields');
    $plan=bulk_field_plan($mixed,$sharedChoice,'empty','Shared author',$actor);
    bulk_field_apply($mixed,$sharedChoice,'empty',$plan['value'],$plan['token'],$author);
    expect(field_values($bulkOtherId)[$bulkOther]==='Shared author','shared field writes to destination type field ID');
    $termPlan=bulk_field_plan($ids,$authorField,'replace',(string)$termId,$actor);
    expect($termPlan['unchanged']===2,'term reference validation accepts existing vocabulary term');
    try{bulk_field_plan($ids,$authorField,'replace','999999999',$actor);throw new RuntimeException('Expected invalid term');}
    catch(InvalidArgumentException $e){expect(true,'bulk rejects term outside vocabulary');}
    try{bulk_field_selection($ids,['id'=>999999,'role'=>'member','grants'=>[]]);throw new RuntimeException('Expected permission denial');}
    catch(InvalidArgumentException $e){expect(true,'bulk rejects material without edit permission');}
    expect(field_values($positionId)[$authorField]===(string)$termId&&material_find($bulkOtherId)['body']==='Untouched','bulk leaves unrelated field and body untouched');

    // Entity reference bulk update preserves other references and rejects self-links.
    $pdo->prepare("INSERT INTO cms_content_fields(type_id,machine_name,label,field_type,options_json,help_text) VALUES(?,'bulk_ref_341','Bulk reference','entity_reference','[]','')")->execute([$positionType]);
    $bulkRef=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO cms_reference_fields(field_id,target_type_id,multiple_flag) VALUES(?,?,0)')->execute([$bulkRef,$positionType]);
    $refPlan=bulk_field_plan([$positionId],$bulkRef,'replace',[(string)$newId],$actor);
    bulk_field_apply([$positionId],$bulkRef,'replace',$refPlan['value'],$refPlan['token'],$author);
    expect(field_values($positionId)[$bulkRef]===[$newId],'bulk entity reference written through validated field storage');
    try{bulk_field_plan([$positionId,$newId],$bulkRef,'replace',[(string)$newId],$actor);throw new RuntimeException('Expected self-reference rejection');}
    catch(InvalidArgumentException $e){expect(true,'bulk reference rejects self-link in entire group');}
    $pdo->prepare("INSERT INTO cms_content_fields(type_id,machine_name,label,field_type,options_json,help_text) VALUES(?,'bulk_bool_341','Bulk boolean','boolean','[]','')")->execute([$positionType]);
    $boolField=(int)$pdo->lastInsertId();
    $boolPlan=bulk_field_plan($ids,$boolField,'empty','0',$actor);
    bulk_field_apply($ids,$boolField,'empty',$boolPlan['value'],$boolPlan['token'],$author);
    expect(field_values($newId)[$boolField]==='0','bulk treats zero as a nonempty boolean value');


    // Custom raster field (3.4.4): portable storage, public visibility, ZIP and arrays.
    $pdo->prepare("INSERT INTO cms_content_fields(type_id,machine_name,label,field_type,options_json,help_text) VALUES(?,'cover_344','Cover','image','[]','')")->execute([$positionType]);
    $coverId=(int)$pdo->lastInsertId();
    $cover=json_encode(['src'=>'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a+1sAAAAASUVORK5CYII=','alt'=>'Book cover'],JSON_THROW_ON_ERROR);
    $pdo->prepare('INSERT INTO cms_field_values(material_id,field_id,field_value) VALUES(?,?,?)')->execute([$positionId,$coverId,$cover]);
    expect(field_values($positionId)[$coverId]===$cover,'portable image field value');
    $none=material_export($pdo,[$positionId],null,'none');
    expect(!str_contains($none['json'],'cover_344'),'no-images export drops optional custom image');
    $full=material_export($pdo,[$positionId],null,'zip');
    $exported=json_decode($full['json'],true,512,JSON_THROW_ON_ERROR);
    expect(($exported['materials'][0]['fields']['cover_344']??null)===$cover,'ZIP includes exact custom image value');
    try{
        $archive=material_archive_read($full['zip'],'2026-12-27');
        $copy=reset($archive['input']);$copy['key']='cover_copy_344';$copy['data']['title']='Cover copy 344';
        $input=['cover_copy_344'=>$copy];$plan=material_json_preview($pdo,$input);
        material_json_apply($pdo,$input,$plan['hash'],$author);
        $coverCopy=(int)$pdo->query("SELECT material_id FROM cms_material_keys WHERE machine_name='cover_copy_344'")->fetchColumn();
        expect(field_values($coverCopy)[$coverId]===$cover,'round-trip custom image through full ZIP');
    }finally{@unlink($full['zip']);}
    $fields=public_field_values($positionId);expect(in_array($coverId,array_map('intval',array_column($fields,'id')),true),'public image available to blocks');
    $pdo->prepare('UPDATE cms_content_fields SET public_flag=0 WHERE id=?')->execute([$coverId]);
    expect(!in_array($coverId,array_map('intval',array_column(public_field_values($positionId),'id')),true),'hidden image excluded from public fields');
    $pdo->prepare('UPDATE cms_content_fields SET public_flag=1 WHERE id=?')->execute([$coverId]);
    $cat=view_catalog();
    expect(isset($cat['f_'.$coverId])&&$cat['f_'.$coverId]['kind']==='image','array catalog exposes image');
    $config=view_default_config();$config['columns']=['title','f_'.$coverId];$config['types']=[$positionType];$config['page_size']=100;
    [$rows]=view_results($config,$cat,[],1);
    $byId=array_column($rows,null,'id');
    expect(isset($byId[$positionId])&&($byId[$positionId]['values']['f_'.$coverId]??null)==='Book cover','array reads alt not base64');
    // Dependency rules are checked during preview and again in the locked import.
    $pdo->exec("INSERT INTO cms_vocabularies(machine_name,label,description) VALUES('dep_encyclopedia','Encyclopedia','')");
    $controlVocab=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO cms_terms(vocabulary_id,label,description) VALUES(?,'Postmodern','')")->execute([$controlVocab]);
    $controlTerm=(int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO cms_vocabularies(machine_name,label,description) VALUES('dep_topics','Topics','')");
    $dependentVocab=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO cms_terms(vocabulary_id,label,description) VALUES(?,'Topic','')")->execute([$dependentVocab]);
    $dependentTerm=(int)$pdo->lastInsertId();
    taxonomy_set_binding($type,$controlVocab,true);taxonomy_set_binding($type,$dependentVocab,true);
    taxonomy_dependency_save($dependentVocab,$controlVocab,[$controlTerm]);
    $r=row('dependency_test','Dependency test');
    $r['taxonomy']=['dep_topics'=>[['Topic']]];
    $input=material_json_decode(pack_rows($r),'2026-12-31');$before=snapshot($pdo);
    try{material_json_preview($pdo,$input);throw new RuntimeException('Expected dependency rejection');}
    catch(InvalidArgumentException $e){expect(snapshot($pdo)===$before,'dependency rejects invalid material import preview without writes');}
    $r['taxonomy']['dep_encyclopedia']=[['Postmodern']];
    $input=material_json_decode(pack_rows($r),'2026-12-31');
    $plan=material_json_preview($pdo,$input);material_json_apply($pdo,$input,$plan['hash'],$author);
    $importId=(int)$pdo->query("SELECT material_id FROM cms_material_keys WHERE machine_name='dependency_test'")->fetchColumn();
    expect(material_term_ids($importId)===[$controlTerm,$dependentTerm],'import persists controlling and dependent terms together');
    taxonomy_binding_apply($type,[$controlVocab,$dependentVocab],'detach_keep');
    $json=material_json_export($pdo,$importId);
    $exported=material_json_decode($json,'2026-12-31');
    $exportRow=$exported['dependency_test'];
    expect(isset($exportRow['retained_taxonomy']['dep_encyclopedia'],$exportRow['retained_taxonomy']['dep_topics']),'detached assignments exported explicitly');
    $exportRow['key']='retained_roundtrip';$exportRow['data']['title']='Retained roundtrip';
    $copy=['retained_roundtrip'=>$exportRow];$p=material_json_preview($pdo,$copy);
    material_json_apply($pdo,$copy,$p['hash'],$author);
    $copyId=(int)$pdo->query("SELECT material_id FROM cms_material_keys WHERE machine_name='retained_roundtrip'")->fetchColumn();
    expect(material_term_ids($copyId)===[$controlTerm,$dependentTerm],'import restores detached assignments without attaching vocabularies');
    expect(!in_array($dependentVocab,array_map('intval',array_column(type_vocabularies($type),'id')),true),'retained import does not change type bindings');
    taxonomy_binding_apply($type,[$controlVocab,$dependentVocab],'attach');
    $backupFile=tempnam(sys_get_temp_dir(),'arz-dependency-');
    $pdo->exec("INSERT INTO cms_content_types(machine_name,label,description) VALUES('test_set_360','Set fields','')");
    $setType=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO cms_content_fields(type_id,machine_name,label,field_type,options_json,help_text,public_flag) VALUES(?,'set_note','Note','text','[]','',1)")->execute([$setType]);
    $fid=(int)$pdo->lastInsertId();
    $setId=bin2hex(random_bytes(16));
    $set=['label'=>'Test set','fields'=>[],'types'=>[$setType=>['order'=>[],'omit'=>[]]],'region'=>'material_body','weight'=>10,'show_title'=>true,'options'=>[]];
    field_set_commit($pdo,$setId,$set,[$fid=>10],field_set_revision());
    $shared=field_shared_key(site_settings(),$fid);
    $data=['title'=>'Visibility test','body'=>'Article','summary'=>'','material_date'=>'2026-12-20','status'=>'draft','set_visible'=>[],
        'field_revision'=>editor_form_revision(content_fields($setType),site_settings(),$setType)];
    $mid=save_typed_material(0,$data,null,$author,$setType,[$fid=>'Hidden note'],[]);
    expect(public_field_values($mid)===[]&&field_values($mid)[$fid]==='Hidden note','set checkbox hides but retains article value');
    $data['set_visible']=[$shared=>'1'];
    save_typed_material($mid,$data,null,$author,$setType,[$fid=>'Hidden note'],[]);
    expect(public_field_values($mid)[0]['field_value']==='Hidden note','set visibility restored in editor transaction');
    try{
        file_put_contents($backupFile,backup_create());
        $settings=array_column(backup_read($backupFile)['tables']['cms_settings'],'value','name');
        expect(isset($settings['taxonomy_dependency_'.$dependentVocab]),'full backup includes dependency settings');
        expect(isset($settings["field_set_".$setId]),"full backup includes field sets");
    }finally{@unlink($backupFile);}
}finally{
    foreach([$mainName??null,$sideName??null,$image??null,$sidebar??null] as $name){if($name){remove_image($name);}}
    $server->exec('DROP DATABASE `'.$db['name'].'`');
}
