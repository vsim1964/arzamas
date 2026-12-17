<?php
declare(strict_types=1);

function is_superadmin(?array $user): bool{return ($user['role']??'')==='administrator';}
function has_permission(?array $user,string $permission,int $typeId=0): bool
{
    if(!$user){return false;}
    if(is_superadmin($user)){return true;}
    return in_array($permission,$user['grants']['global']??[],true)||($typeId>0&&in_array($permission,$user['grants']['types'][$typeId]??[],true));
}
function any_content_permission(?array $user,string $permission=''): bool
{
    if(is_superadmin($user)){return true;}
    $keys=$permission!==''?[$permission]:array_keys(content_permissions());
    foreach($keys as $p){
        if(has_permission($user,$p)){return true;}
        foreach($user['grants']['types']??[] as $typeId=>$perms){if(in_array($p,$perms,true)){return true;}}
    }
    return false;
}
function material_permission(?array $user,string $action,array $row,int $typeId): bool
{
    if(!$user){return false;}
    $own=(int)$row['author_id']===(int)$user['id'];
    $allowed=has_permission($user,$action.'_any',$typeId)||($own&&has_permission($user,$action.'_own',$typeId));
    if(in_array($action,['edit','delete'],true)&&$row['status']==='published'){return $allowed&&has_permission($user,'publish',$typeId);}
    return $allowed;
}
function material_can_read(?array $user,array $row,int $typeId): bool
{
    return $row['status']==='published'||material_permission($user,'view',$row,$typeId)||material_permission($user,'edit',$row,$typeId)||material_permission($user,'delete',$row,$typeId);
}
function material_access_sql(array $user,string $alias='m',string $typeAlias='t'): array
{
    if(is_superadmin($user)){return ['1=1',[]];}
    // For the management list show materials with view/edit/delete rights.
    // Published rows are public, but the management list still requires a matching grant.
    $clauses=[];$params=[];
    $global=$user['grants']['global']??[];
    $typeGrants=$user['grants']['types']??[];
    foreach(['view','edit','delete'] as $action){
        foreach(['any','own'] as $scope){
            $p=$action.'_'.$scope;$part=[];$values=[];
            if(in_array($p,$global,true)){$part[]='1=1';}
            else{
                $ids=[];foreach($typeGrants as $id=>$grants){if(in_array($p,$grants,true)){$ids[]=(int)$id;}}
                if($ids){$part[]=$typeAlias.'.id IN ('.implode(',',array_fill(0,count($ids),'?')).')';$values=$ids;}
            }
            if(!$part){continue;}
            if($scope==='own'){$part[]=$alias.'.author_id=?';$values[]=(int)$user['id'];}
            $clauses[]='('.implode(' AND ',$part).')';$params=array_merge($params,$values);
        }
    }
    return [$clauses?'('.implode(' OR ',$clauses).')':'1=0',$params];
}
