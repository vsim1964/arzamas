<?php
declare(strict_types=1);

// The same grants as the destination controllers. Never expose restricted
// management links merely because another item in the group is available.
function admin_navigation_groups(?array $user): array
{
    if(!$user){return [];}
    $admin=is_superadmin($user);
    $content=any_content_permission($user);
    $create=any_content_permission($user,'create');
    $types=has_permission($user,'manage_types');
    $taxonomy=has_permission($user,'manage_taxonomy');
    $views=has_permission($user,'manage_views');
    $blocks=has_permission($user,'manage_blocks');
    $themes=has_permission($user,'manage_themes');
    $groups=[
        'Управление материалами'=>[
            [$content,'Материалы','admin/materials.php'],
            [$create,'Создать материал','admin/material-create.php'],
            [$types,'Типы материалов','admin/types.php'],
            [$types,'Поля','admin/fields.php'],
            [$views,'Массивы данных (Arrays)','admin/views.php'],
            [$blocks,'Блоки','admin/blocks.php'],
            [$admin,'Компоновки страниц','admin/page-presentations.php'],
        ],
        'Таксономия'=>[
            [$taxonomy,'Словари и термины','admin/taxonomy.php'],
            [$taxonomy,'Создать словарь','admin/vocabulary-edit.php'],
            [$taxonomy,'Импорт JSON','admin/taxonomy-import.php'],
            [$taxonomy,'Экспорт JSON','admin/taxonomy-export.php'],
        ],
        'Сайт и оформление'=>[
            [$admin,'Страницы сайта','admin/pages.php'],
            [$admin,'Меню и навигация','admin/menus.php'],
            [$themes,'Оформление','admin/themes.php'],
            [$admin,'Настройки сайта','admin/site.php'],
            [$admin,'Веб-аналитика','admin/analytics.php'],
            [$admin,'SEO и индексация','admin/seo.php'],
            [$admin,'SEO и GEO — структурированные данные','admin/geo.php'],
        ],
        'Система'=>[
            [$admin,'Модули','admin/modules.php'],
            [$admin,'Пользователи','admin/users.php'],
            [$admin,'Роли','admin/roles.php'],
            [$admin,'Обслуживание','admin/maintenance.php'],
            [$admin,'Обновление ядра','admin/core-update.php'],
            [$admin,'Диагностика безопасности','admin/security.php'],
        ],
        'Учётная запись'=>[
            [true,'Изменить пароль','admin/profile.php'],
            [true,'Словарик','admin/glossary.php'],
        ],
    ];
    $out=[];
    foreach($groups as $label=>$items){
        foreach($items as [$allowed,$name,$path]){
            if($allowed){$out[$label][]=[$name,$path];}
        }
    }
    return $out;
}
