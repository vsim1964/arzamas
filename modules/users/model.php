<?php
declare(strict_types=1);

function system_permissions(): array
{
    return ['manage_types'=>'Типы и поля','manage_taxonomy'=>'Словари и термины','manage_views'=>'Массивы данных','manage_blocks'=>'Блоки и регионы','manage_themes'=>'Оформление'];
}

function content_permissions(): array
{
    return ['create'=>'Создавать','view_own'=>'Просматривать свои черновики','view_any'=>'Просматривать чужие черновики','edit_own'=>'Редактировать свои','edit_any'=>'Редактировать чужие','delete_own'=>'Удалять свои','delete_any'=>'Удалять чужие','publish'=>'Публиковать, редактировать опубликованные и снимать с публикации'];
}

function seed_roles(PDO $pdo): void
{
    foreach(['author'=>['Автор',['create','view_own','edit_own','delete_own']], 'editor'=>['Редактор',array_keys(content_permissions())]] as $key=>[$label,$perms]){
        $stmt=$pdo->prepare('INSERT INTO cms_roles(machine_name,label,description) VALUES(?,?,?) ON DUPLICATE KEY UPDATE machine_name=VALUES(machine_name)');
        $stmt->execute([$key,$label,'Начальная настраиваемая роль.']);
        $q=$pdo->prepare('SELECT id FROM cms_roles WHERE machine_name=?');$q->execute([$key]);$id=(int)$q->fetchColumn();
        $insert=$pdo->prepare('INSERT IGNORE INTO cms_role_permissions(role_id,permission) VALUES(?,?)');
        foreach($perms as $perm){$insert->execute([$id,$perm]);}
    }
}

function role_list(): array{return database()->query('SELECT * FROM cms_roles ORDER BY label,id')->fetchAll();}
function role_find(int $id): ?array
{
    $stmt=database()->prepare('SELECT * FROM cms_roles WHERE id=?');$stmt->execute([$id]);return $stmt->fetch()?:null;
}
function role_grants(int $id): array
{
    $stmt=database()->prepare('SELECT permission FROM cms_role_permissions WHERE role_id=?');
    $stmt->execute([$id]);$global=$stmt->fetchAll(PDO::FETCH_COLUMN);
    $stmt=database()->prepare('SELECT type_id,permission FROM cms_role_type_permissions WHERE role_id=?');
    $stmt->execute([$id]);$types=[];
    foreach($stmt->fetchAll() as $r){$types[(int)$r['type_id']][]=$r['permission'];}
    return ['global'=>$global,'types'=>$types];
}
function normalize_grants(mixed $global,mixed $types,array $typeIds): array
{
    if(!is_array($global)||!is_array($types)){throw new InvalidArgumentException('Некорректные разрешения.');}
    $allowed=system_permissions()+content_permissions();
    $g=[];$t=[];
    foreach($global as $p){if(!is_string($p)||!isset($allowed[$p])){throw new InvalidArgumentException('Неизвестное разрешение.');}$g[$p]=$p;}
    foreach($types as $id=>$perms){
        $id=material_id($id);
        if(!$id||!in_array($id,$typeIds,true)||!is_array($perms)){throw new InvalidArgumentException('Неизвестный тип материала.');}
        foreach($perms as $p){if(!is_string($p)||!isset(content_permissions()[$p])){throw new InvalidArgumentException('Неизвестное разрешение типа.');}$t[$id][$p]=$p;}
    }
    return ['global'=>array_values($g),'types'=>array_map('array_values',$t)];
}
function role_save(int $id,string $key,string $label,string $description,array $grants): int
{
    if(!valid_machine_name($key)||!valid_label($label)||strlen($description)>10000||preg_match('//u',$description)!==1){throw new InvalidArgumentException('Проверьте название, системное имя и описание роли.');}
    $pdo=database();$pdo->beginTransaction();
    try{
        if($id){
            $q=$pdo->prepare('SELECT id FROM cms_roles WHERE id=? FOR UPDATE');$q->execute([$id]);if(!$q->fetchColumn()){throw new InvalidArgumentException('Роль удалена.');}
            $pdo->prepare('UPDATE cms_roles SET label=?,description=? WHERE id=?')->execute([$label,$description,$id]);
        }else{$pdo->prepare('INSERT INTO cms_roles(machine_name,label,description) VALUES(?,?,?)')->execute([$key,$label,$description]);$id=(int)$pdo->lastInsertId();}
        foreach(['cms_role_permissions','cms_role_type_permissions'] as $table){$pdo->prepare('DELETE FROM '.$table.' WHERE role_id=?')->execute([$id]);}
        $q=$pdo->prepare('INSERT INTO cms_role_permissions(role_id,permission) VALUES(?,?)');foreach($grants['global'] as $p){$q->execute([$id,$p]);}
        $q=$pdo->prepare('INSERT INTO cms_role_type_permissions(role_id,type_id,permission) VALUES(?,?,?)');foreach($grants['types'] as $type=>$perms){foreach($perms as $p){$q->execute([$id,$type,$p]);}}
        $pdo->commit();return $id;
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}

function user_list(): array
{
    return database()->query('SELECT u.id,u.username,u.role,u.created_at,COALESCE(s.blocked,0) AS blocked FROM cms_users u LEFT JOIN cms_user_state s ON s.user_id=u.id ORDER BY u.username,u.id')->fetchAll();
}
function user_find(int $id): ?array
{
    $q=database()->prepare('SELECT u.id,u.username,u.role,u.created_at,COALESCE(s.blocked,0) AS blocked FROM cms_users u LEFT JOIN cms_user_state s ON s.user_id=u.id WHERE u.id=?');$q->execute([$id]);return $q->fetch()?:null;
}
function user_role_ids(int $id): array
{
    $q=database()->prepare('SELECT role_id FROM cms_user_roles WHERE user_id=? ORDER BY role_id');$q->execute([$id]);return array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
}
function user_role_labels(int $id): array
{
    $q=database()->prepare('SELECT r.label FROM cms_roles r JOIN cms_user_roles ur ON ur.role_id=r.id WHERE ur.user_id=? ORDER BY r.label');$q->execute([$id]);return $q->fetchAll(PDO::FETCH_COLUMN);
}
function valid_user_password(string $password): bool
{
    return strlen($password)>=12&&strlen($password)<=72&&!str_contains($password,"\0");
}
function user_save(int $id,string $username,string $password,bool $blocked,array $roles): int
{
    if(!preg_match('/\A[A-Za-z0-9_.-]{3,64}\z/D',$username)||((!$id||$password!=='')&&!valid_user_password($password))){throw new InvalidArgumentException('Имя: 3–64 латинских символа, цифры, точки, дефисы или подчёркивания; пароль: 12–72 байта.');}
    $pdo=database();$pdo->beginTransaction();
    try{
        if($id){
            $q=$pdo->prepare('SELECT role FROM cms_users WHERE id=? FOR UPDATE');$q->execute([$id]);$role=$q->fetchColumn();
            if($role!=='member'){throw new InvalidArgumentException('Основная административная запись защищена.');}
            $pdo->prepare('UPDATE cms_users SET username=? WHERE id=?')->execute([$username,$id]);
            if($password!==''){$pdo->prepare('UPDATE cms_users SET password_hash=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$id]);}
        }else{
            $pdo->prepare('INSERT INTO cms_users(username,password_hash,role) VALUES(?,?,?)')->execute([$username,password_hash($password,PASSWORD_DEFAULT),'member']);$id=(int)$pdo->lastInsertId();
        }
        // Invalidate sessions on every administrative account change.
        $pdo->prepare('INSERT INTO cms_user_state(user_id,blocked,auth_version) VALUES(?,?,?) ON DUPLICATE KEY UPDATE blocked=VALUES(blocked),auth_version=VALUES(auth_version)')->execute([$id,(int)$blocked,bin2hex(random_bytes(16))]);
        $pdo->prepare('DELETE FROM cms_user_roles WHERE user_id=?')->execute([$id]);
        $q=$pdo->prepare('INSERT INTO cms_user_roles(user_id,role_id) VALUES(?,?)');foreach($roles as $r){$q->execute([$id,$r]);}
        $pdo->commit();return $id;
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}

function user_grants(int $id): array
{
    $q=database()->prepare('SELECT DISTINCT p.permission FROM cms_role_permissions p JOIN cms_user_roles r ON r.role_id=p.role_id WHERE r.user_id=?');$q->execute([$id]);$global=$q->fetchAll(PDO::FETCH_COLUMN);
    $q=database()->prepare('SELECT DISTINCT p.type_id,p.permission FROM cms_role_type_permissions p JOIN cms_user_roles r ON r.role_id=p.role_id WHERE r.user_id=?');$q->execute([$id]);$types=[];
    foreach($q->fetchAll() as $r){$types[(int)$r['type_id']][]=$r['permission'];}
    return ['global'=>$global,'types'=>$types];
}

function change_own_password(array $user,string $old,string $new): void
{
    if(!valid_user_password($new)){throw new InvalidArgumentException('Новый пароль: от 12 до 72 байт.');}
    $pdo=database();$pdo->beginTransaction();
    try{
        $q=$pdo->prepare('SELECT password_hash FROM cms_users WHERE id=? FOR UPDATE');$q->execute([$user['id']]);$hash=$q->fetchColumn();
        if(!$hash||strlen($old)>72||str_contains($old,"\0")||!password_verify($old,$hash)){throw new InvalidArgumentException('Неверный текущий пароль.');}
        $pdo->prepare('UPDATE cms_users SET password_hash=? WHERE id=?')->execute([password_hash($new,PASSWORD_DEFAULT),$user['id']]);
        $pdo->prepare('INSERT INTO cms_user_state(user_id,blocked,auth_version) VALUES(?,0,?) ON DUPLICATE KEY UPDATE auth_version=VALUES(auth_version)')->execute([$user['id'],bin2hex(random_bytes(16))]);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}
