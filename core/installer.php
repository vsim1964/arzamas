<?php
declare(strict_types=1);

// New installations only. All objects use ordinary database records.
function seed_starter_site(PDO $pdo): void
{
    $author=(int)$pdo->query("SELECT id FROM cms_users WHERE role='administrator' ORDER BY id LIMIT 1")->fetchColumn();
    $type=(int)$pdo->query("SELECT id FROM cms_content_types WHERE machine_name='page'")->fetchColumn();
    if(!$author||!$type){throw new RuntimeException('Не создан администратор или базовый тип.');}
    $q=$pdo->prepare("INSERT INTO cms_materials(title,body,summary,material_date,status,author_id) VALUES(?,?,?,?, 'published',?)");
    $q->execute(['Добро пожаловать!','Ваш сайт создан на CMS «Арзамас». Откройте управление, чтобы изменить эту страницу, создать собственные типы материалов, поля, словари, меню и представления. В разделе «Настройки страниц» можно изменить размещение блоков.','Ваш новый сайт готов к работе.',date('Y-m-d'),$author]);
    $id=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO cms_material_type_map(material_id,type_id) VALUES(?,?)')->execute([$id,$type]);
    material_ensure_alias($pdo,$id,'Добро пожаловать!');
    theme_setting_set($pdo,'home_kind','material');theme_setting_set($pdo,'home_id',(string)$id);
    $pdo->prepare("INSERT INTO cms_menus(machine_name,label,region,weight,enabled,show_title) VALUES('main','Главное меню','manual',10,1,0)")->execute();
    $menu=(int)$pdo->lastInsertId();
    $q=$pdo->prepare('INSERT INTO cms_menu_items(menu_id,label,target_kind,target_id,weight,enabled) VALUES(?,?,?,?,?,1)');
    $q->execute([$menu,'Главная','home',0,10]);$q->execute([$menu,'Материалы','catalog',0,20]);
    $config=['types'=>[],'columns'=>['title','summary','date'],'conditions'=>[],'filters'=>[],'sort'=>'created_at','direction'=>'desc','format'=>'list','page_size'=>'all'];
    $pdo->prepare("INSERT INTO cms_views(machine_name,label,description,enabled,config_json) VALUES('recent','Последние материалы','Опубликованные материалы сайта.',1,?)")->execute([json_encode($config,JSON_THROW_ON_ERROR)]);
    $view=(int)$pdo->lastInsertId();
    $ids=[];$library=[];
    $insert=$pdo->prepare("INSERT INTO cms_blocks(label,kind,body,view_id,region,weight,enabled,show_title,item_limit) VALUES(?,?,?,?,'left',10,1,?,5)");
    $get=static function(string $kind) use(&$ids,&$library,$insert,$pdo,$menu,$view):int{
        if(isset($ids[$kind])){return $ids[$kind];}
        $label=match($kind){'menu'=>'Главное меню','view'=>'Последние материалы',default=>block_kinds()[$kind]};
        $insert->execute([$label,$kind,$kind==='menu'?(string)$menu:'',$kind==='view'?$view:null,$kind==='material_toc'?1:0]);
        $id=(int)$pdo->lastInsertId();$ids[$kind]=$id;$library[]=['id'=>$id,'kind'=>$kind,'label'=>$label,'enabled'=>1];
        return $id;
    };
    $common=[['site_logo','header',5,false],['site_title','header',10,false],['menu','navigation',10,false],['login','navigation',20,false],['search','header',90,false],['view','right',20,true],['site_footer','footer',10,false]];
    $material=[['material_title','page_header',10,false],['material_date','page_header',20,false],['material_summary','content',10,false],['material_image','content',20,false],['material_text','content',30,false],['material_sidebar_image','after_content',10,false],['material_fields','after_content',20,false],['material_terms','after_content',30,false],['material_incoming','after_content',40,false]];
    foreach(page_registry() as $scope=>$def){
        $spec=$common;
        if($scope==='home'||$scope==='material'){$spec=array_merge($spec,$material);if($scope==='home'){$spec[]=['page_home_main','content',10,false];}}
        elseif($scope==='vocabulary'){$spec=array_merge($spec,[['vocabulary_title','page_header',10,false],['vocabulary_description','content',10,false],['vocabulary_terms','content',20,false]]);}
        elseif($scope==='term'){$spec=array_merge($spec,[['term_path','page_header',10,false],['term_title','page_header',20,false],['term_description','content',10,false],['term_children','content',20,false],['term_materials','content',30,false]]);}
        elseif(($main=page_main_block_kind($scope))!==null){$spec[]=[$main,'content',10,false];}
        $items=[];
        foreach($spec as [$kind,$region,$weight,$show]){$items[]=['block_id'=>$get($kind),'region'=>$region,'weight'=>$weight,'enabled'=>true,'show_title'=>$show];}
        $layout=layout_with_appearance(['mode'=>'blocks','items'=>$items],in_array($scope,['home','material'],true)?'unified':'theme');
        layout_validate_active($scope,$layout,$library);
        layout_save($pdo,$scope,'draft',$layout);layout_save($pdo,$scope,'active',$layout);
    }
    // Available for optional use, not shown by default (author is the account name).
    foreach(['material_author','material_updated','material_status','material_toc'] as $kind){$get($kind);}
}

function install_cms(array $db, string $site, string $username, string $password, ?string $installKey = null, bool $allowCreateDatabase = true): void
{
    if (strlen($site) < 1 || strlen($site) > 255) {
        throw new InvalidArgumentException('Введите название сайта (до 255 байт).');
    }
    if (!preg_match('/\A[A-Za-z0-9_.-]{3,64}\z/D', $username)) {
        throw new InvalidArgumentException('Имя администратора: от 3 до 64 латинских букв, цифр, точек, дефисов или подчёркиваний.');
    }
    if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new InvalidArgumentException('Пароль администратора должен содержать от 12 до 72 байт.');
    }
    if (!valid_database_name($db['name'])) {
        throw new InvalidArgumentException('Имя базы: от 1 до 64 латинских букв, цифр или подчёркиваний.');
    }
    if(!storage_protected_directory(CMS_ROOT.'/site/config')||!storage_protected_directory(storage_upload_directory(CMS_ROOT))||!is_writable(storage_upload_directory(CMS_ROOT))){
        throw new RuntimeException('Проверьте защищённые каталоги site/config и site/uploads.');
    }
    $lock = @fopen(CMS_ROOT . '/site/config/.install.lock', 'c');
    if (!$lock) {
        throw new RuntimeException('Нет прав на запись в папку site/config.');
    }
    $pdo = null;
    $created = [];
    $temporary = null;
    try {
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Установка уже выполняется. Повторите попытку позже.');
        }
        clearstatcache();
        if (installed()) {
            throw new RuntimeException('CMS уже установлена.');
        }

        // Recheck the secret while holding the installation lock.
        require_once CMS_ROOT . '/core/install-access.php';
        if (($installKey !== null || install_key_provisioned())
            && ($installKey === null || !install_key_matches($installKey))) {
            throw new RuntimeException('Установочный ключ недействителен. Обновите страницу установки.');
        }

        try {
            $pdo = connect_database($db);
        } catch (PDOException $error) {
            if (!$allowCreateDatabase || (int) ($error->errorInfo[1] ?? 0) !== 1049) {
                throw $error;
            }
            $server = connect_database($db, false);
            $server->exec('CREATE DATABASE IF NOT EXISTS `' . $db['name'] . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $pdo = connect_database($db);
        }

        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            if (str_starts_with(strtolower($table), 'cms_')) {
                throw new RuntimeException('В базе уже есть таблицы CMS. Выберите новую базу данных. Существующие таблицы не изменены.');
            }
        }

        $sql = file_get_contents(CMS_ROOT . '/database/migrations/001_initial.sql');
        if ($sql === false) {
            throw new RuntimeException('Не найден файл начальной схемы.');
        }
        $second = file_get_contents(CMS_ROOT . '/database/migrations/002_materials.sql');
        if ($second === false) {
            throw new RuntimeException('Не найден файл схемы материалов.');
        }
        $third = file_get_contents(CMS_ROOT . '/database/migrations/003_content_types.sql');
        if ($third === false) { throw new RuntimeException('Не найден файл схемы типов.'); }
        $fourth = file_get_contents(CMS_ROOT . '/database/migrations/004_taxonomy.sql');
        if ($fourth === false) { throw new RuntimeException('Не найден файл схемы таксономии.'); }
        $fifth = file_get_contents(CMS_ROOT . '/database/migrations/005_views.sql');
        if ($fifth === false) { throw new RuntimeException('Не найден файл схемы представлений.'); }
        $sixth = file_get_contents(CMS_ROOT . '/database/migrations/006_references.sql');
        if ($sixth === false) { throw new RuntimeException('Не найден файл схемы связей.'); }
        $seventh = file_get_contents(CMS_ROOT . '/database/migrations/007_blocks.sql');
        if ($seventh === false) { throw new RuntimeException('Не найден файл схемы блоков.'); }
        $eighth = file_get_contents(CMS_ROOT . '/database/migrations/008_themes.sql');
        if ($eighth === false) { throw new RuntimeException('Не найден файл схемы тем.'); }
        $ninth = file_get_contents(CMS_ROOT . '/database/migrations/009_users.sql');
        if ($ninth === false) { throw new RuntimeException('Не найден файл схемы пользователей.'); }
        $tenth=file_get_contents(CMS_ROOT.'/database/migrations/010_site.sql');
        if($tenth===false){throw new RuntimeException('Не найдена схема навигации.');}
        $eleventh=file_get_contents(CMS_ROOT.'/database/migrations/011_rich_editor.sql');
        if($eleventh===false){throw new RuntimeException('Не найдена схема редактора.');}
        $thirteenth=file_get_contents(CMS_ROOT.'/database/migrations/013_material_keys.sql');
        if($thirteenth===false){throw new RuntimeException('Не найдена схема ключей материалов.');}
        $fourteenth=file_get_contents(CMS_ROOT.'/database/migrations/014_material_sidebar.sql');
        if($fourteenth===false){throw new RuntimeException('Не найдена схема боковых изображений.');}
        $fifteenth=file_get_contents(CMS_ROOT.'/database/migrations/015_material_views.sql');
        if($fifteenth===false){throw new RuntimeException('Не найдена схема счётчиков просмотров.');}
        $nineteenth=file_get_contents(CMS_ROOT.'/database/migrations/019_material_type_history.sql');
        if($nineteenth===false){throw new RuntimeException('Не найдена схема архива типов материалов.');}
        $twentieth=file_get_contents(CMS_ROOT.'/database/migrations/020_block_placements.sql');
        if($twentieth===false){throw new RuntimeException('Не найдена схема размещений блоков.');}
        $sql .= "\n" . $second . "\n" . $third . "\n" . $fourth . "\n" . $fifth . "\n" . $sixth . "\n" . $seventh . "\n" . $eighth . "\n" . $ninth . "\n" . $tenth . "\n" . $eleventh . "\n" . $thirteenth . "\n" . $fourteenth . "\n" . $fifteenth . "\n" . $nineteenth . "\n" . $twentieth;
        foreach (explode(';', $sql) as $statement) {
            $statement = trim($statement);
            if ($statement === '') {
                continue;
            }
            if (!preg_match('/\ACREATE TABLE (?:IF NOT EXISTS )?(cms_[a-z_]+)\s*\(/i', $statement, $match)) {
                throw new RuntimeException('Некорректная начальная миграция.');
            }
            $pdo->exec($statement);
            $created[] = $match[1];
        }
        apply_sql_file($pdo,'016_material_review.sql');
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO cms_settings (name, value) VALUES (?, ?)')->execute(['site_name', $site]);
        $pdo->prepare('INSERT INTO cms_users (username, password_hash, role) VALUES (?, ?, ?)')->execute([$username, password_hash($password, PASSWORD_DEFAULT), 'administrator']);
        seed_content_types($pdo);
        seed_roles($pdo);
        seed_starter_site($pdo);
        $pdo->exec('INSERT INTO cms_schema_migrations (version) VALUES (1), (2), (3), (4), (5), (6), (7), (8), (9), (10), (11), (12), (13), (14), (15), (16), (17), (18), (19), (20), (21), (22)');
        $pdo->commit();

        $data = "<?php\ndeclare(strict_types=1);\nreturn " . var_export(['database' => $db], true) . ";\n";
        $temporary = CMS_CONFIG . '.' . bin2hex(random_bytes(8)) . '.tmp';
        if (file_put_contents($temporary, $data, LOCK_EX) !== strlen($data)) {
            throw new RuntimeException('Не удалось записать локальную конфигурацию.');
        }
        @chmod($temporary, 0600);
        if (!rename($temporary, CMS_CONFIG)) {
            throw new RuntimeException('Не удалось сохранить локальную конфигурацию.');
        }
        $temporary = null;
        if ($installKey !== null && !@unlink(install_key_path())) {
            error_log('CMS install: remove unused install.key via file manager');
        }
    } catch (Throwable $error) {
        if ($pdo) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            foreach (array_reverse($created) as $table) {
                try {
                    $pdo->exec('DROP TABLE `' . $table . '`');
                } catch (Throwable $cleanupError) {
                    error_log('CMS installation cleanup: ' . get_class($cleanupError));
                }
            }
        }
        throw $error;
    } finally {
        if ($temporary !== null && is_file($temporary)) {
            @unlink($temporary);
        }
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
