<?php
declare(strict_types=1);
function schema_version(PDO $pdo): int
{
    return (int) $pdo->query('SELECT COALESCE(MAX(version), 0) FROM cms_schema_migrations')->fetchColumn();
}
function apply_sql_file(PDO $pdo, string $file): void
{
    $sql = file_get_contents(CMS_ROOT . '/database/migrations/' . $file);
    if ($sql === false) { throw new RuntimeException('Файл миграции не найден.'); }
    foreach (explode(';',$sql) as $statement) {
        if (trim($statement)!=='') { $pdo->exec(trim($statement)); }
    }
}
function seed_content_types(PDO $pdo, string $baseName='page'): void
{
    $pdo->prepare('INSERT INTO cms_content_types(machine_name,label,description) VALUES(?,?,?) ON DUPLICATE KEY UPDATE machine_name=VALUES(machine_name)')->execute([$baseName,'Страница','Базовый тип для уникальных страниц сайта.']);
    $pdo->prepare("INSERT INTO cms_material_type_map(material_id,type_id) SELECT m.id,t.id FROM cms_materials m CROSS JOIN cms_content_types t LEFT JOIN cms_material_type_map mt ON mt.material_id=m.id WHERE t.machine_name=? AND mt.material_id IS NULL")->execute([$baseName]);
}
// The catalog stores machine names rather than numerical type IDs.
function migration_page_catalog(string $json): string
{
    $config=json_decode($json,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($config)){throw new RuntimeException('Некорректные настройки каталога.');}
    if(is_array($config['types']??null)){
        $config['types']=array_values(array_unique(array_map(static fn($name)=>$name==='material'?'page':$name,$config['types'])));
    }
    if(is_array($config['labels']??null)&&array_key_exists('material',$config['labels'])){
        if(!array_key_exists('page',$config['labels'])){$config['labels']['page']=$config['labels']['material'];}
        unset($config['labels']['material']);
    }
    return json_encode($config,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}
function migrate_base_page_type(PDO $pdo): void
{
    $rows=$pdo->query("SELECT id,machine_name FROM cms_content_types WHERE machine_name IN ('material','page') FOR UPDATE")->fetchAll(PDO::FETCH_ASSOC);
    if(count($rows)!==1||$rows[0]['machine_name']!=='material'){
        throw new RuntimeException('Невозможно переименовать базовый тип: отсутствует material или имя page уже занято.');
    }
    $pdo->prepare("UPDATE cms_content_types SET machine_name='page' WHERE id=?")->execute([$rows[0]['id']]);
    $setting=$pdo->query("SELECT value FROM cms_settings WHERE name='catalog_config' FOR UPDATE")->fetchColumn();
    if($setting!==false){
        $pdo->prepare("UPDATE cms_settings SET value=? WHERE name='catalog_config'")->execute([migration_page_catalog((string)$setting)]);
    }
}
function update_schema(PDO $pdo): void
{
    $lock = 'cms_schema_' . substr(hash('sha256', (string) $pdo->query('SELECT DATABASE()')->fetchColumn()), 0, 40);
    $stmt=$pdo->prepare('SELECT GET_LOCK(?,10)');
    $stmt->execute([$lock]);
    if ((int)$stmt->fetchColumn()!==1){throw new RuntimeException('Не удалось заблокировать обновление схемы.');}
    try{
        $version=schema_version($pdo);
        if($version>CMS_SCHEMA_VERSION||$version<1){throw new RuntimeException('Неподдерживаемая версия схемы.');}
        if($version===1){
            apply_sql_file($pdo,'002_materials.sql');
            $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(2)');
            $version=2;
        }
        if($version===2){
            apply_sql_file($pdo,'003_content_types.sql');
            $pdo->beginTransaction();
            try{
                seed_content_types($pdo,'material');
                $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(3)');
                $pdo->commit();
            }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
            $version=3;
        }
        if($version===3){
            apply_sql_file($pdo,'004_taxonomy.sql');
            $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(4)');
            $version=4;
        }
        if($version===4){
            apply_sql_file($pdo,'005_views.sql');
            $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(5)');
            $version=5;
        }
        if($version===5){
            apply_sql_file($pdo,'006_references.sql');
            $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(6)');
            $version=6;
        }
        if($version===6){
            apply_sql_file($pdo,'007_blocks.sql');
            $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(7)');
            $version=7;
        }
        if($version===7){
            apply_sql_file($pdo,'008_themes.sql');
            $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(8)');
            $version=8;
        }
        if($version===8){
            apply_sql_file($pdo,'009_users.sql');
            $pdo->beginTransaction();
            try{seed_roles($pdo);$pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(9)');$pdo->commit();}
            catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
            $version=9;
        }
        if($version===9){
            apply_sql_file($pdo,'010_site.sql');
            $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(10)');
            $version=10;
        }
        if($version===10){
            apply_sql_file($pdo,'011_rich_editor.sql');
            $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(11)');
            $version=11;
        }
        if($version===11){
            // Data-only migration: keep the original type ID, machine name and custom names.
            $pdo->beginTransaction();
            try{
                $pdo->prepare("UPDATE cms_content_types SET label=? WHERE machine_name='material' AND BINARY label=?")->execute(['Статья','Материал']);
                $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(12)');
                $pdo->commit();
            }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
            $version=12;
        }
        if($version===12){
            apply_sql_file($pdo,'013_material_keys.sql');
            $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(13)');
            $version=13;
        }
        if($version===13){
            apply_sql_file($pdo,'014_material_sidebar.sql');
            $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(14)');
            $version=14;
        }
        if($version===14){
            apply_sql_file($pdo,'015_material_views.sql');
            $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(15)');
            $version=15;
        }
        if($version===15){
            apply_sql_file($pdo,'016_material_review.sql');
            $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(16)');
            $version=16;
        }
        if($version===16){
            $pdo->beginTransaction();
            try{
                $pdo->prepare("UPDATE cms_content_types SET label=? WHERE machine_name='material'")->execute(['Страница']);
                $pdo->prepare("UPDATE cms_content_types SET description=? WHERE machine_name='material' AND BINARY description=?")->execute(['Базовый тип для уникальных страниц сайта.','Базовый тип для обычных публикаций.']);
                $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(17)');
                $pdo->commit();
            }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
            $version=17;
        }
        if($version===17){
            $pdo->beginTransaction();
            try{
                material_backfill_aliases($pdo);
                $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(18)');
                $pdo->commit();
            }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
            $version=18;
        }
        if($version===18){
            apply_sql_file($pdo,'019_material_type_history.sql');
            $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(19)');
            $version=19;
        }
        if($version===19){
            apply_sql_file($pdo,'020_block_placements.sql');
            $pdo->beginTransaction();
            try{
                $pdo->exec("INSERT INTO cms_block_placements(id,block_id,region,weight,enabled,show_title,page_scope,page_key,material_type_id) SELECT id,id,region,weight,1,show_title,page_scope,page_key,material_type_id FROM cms_blocks");
                $pdo->exec("UPDATE cms_blocks SET region='left',weight=10,page_scope='all',page_key='',material_type_id=NULL");
                $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(20)');
                $pdo->commit();
            }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
            $version=20;
        }
        if($version===20){
            $pdo->beginTransaction();
            try{
                migrate_base_page_type($pdo);
                $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(21)');
                $pdo->commit();
            }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
            $version=21;
        }
        if($version===21){
            if(!$pdo->query("SHOW COLUMNS FROM cms_materials LIKE 'summary'")->fetch()){
                $pdo->exec('ALTER TABLE cms_materials ADD COLUMN summary TEXT DEFAULT NULL AFTER body');
            }
            $pdo->exec('INSERT INTO cms_schema_migrations(version) VALUES(22)');
        }
    }finally{
        $stmt=$pdo->prepare('SELECT RELEASE_LOCK(?)');
        $stmt->execute([$lock]);
    }
}
function materials_ready(): bool
{
    return schema_version(database())===CMS_SCHEMA_VERSION;
}
