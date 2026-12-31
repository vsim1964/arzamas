<?php
declare(strict_types=1);

function page_start(string $title,bool $admin=false,array $context=[]): void
{
    // Installation, administration and error pages retain the base interface.
    $themed=!$admin&&$context!==[]&&installed();
    $state=$themed?theme_public_state():['key'=>'','site_name'=>CMS_NAME,'logo'=>'','config'=>theme_defaults()];
    $GLOBALS['cms_render_theme']=$themed?$state['key']:'';
    if($themed&&site_maintenance_active()){http_response_code(503);header('Retry-After: 300');$themed=false;$GLOBALS['cms_render_theme']='';$state=['key'=>'','site_name'=>CMS_NAME,'logo'=>'','config'=>theme_defaults()];$regions=[];$columns='';$GLOBALS['cms_page_layout']=['regions'=>[],'state'=>$state,'themed'=>false];$navUser=null;$seo=seo_metadata('Техническое обслуживание',CMS_NAME,[],[],false);header('X-Robots-Tag: noindex');require theme_template('page-start');echo '<section class="panel"><h1>Техническое обслуживание</h1><p>Сайт временно закрыт.</p><a href="'.e(url('admin/')).'">Управление</a></section>';page_end();exit;}
    $seoPublic=$themed&&!page_presentation_is_preview()&&(!http_response_code()||http_response_code()===200);
    $seoSettings=$themed?seo_settings():[];
    $seo=seo_metadata($title,$state['site_name'],$context,$seoSettings,$seoPublic);
    if($seo['noindex']){header('X-Robots-Tag: noindex, follow');}
    if($seoPublic){seo_redirect_duplicate($context,$seoSettings);}
    $analytics=analytics_prepare($seoPublic);
    if($themed&&($context['scope']??'')==='material'){$context['material_field_overrides']=layout_field_context_config(site_settings(),$context);}
    $candidates=$themed?page_presentation_public_candidates($context):[];
    foreach($candidates as $layout){
        $context['layout_mode']=$layout['mode'];
        $context['layout_direct_fields']=!empty($layout['direct_fields']);
        $context['layout_appearance']=$layout['appearance'];
        $context['layout_has_material_parts']=false;foreach($layout['rows'] as $r){if($r['kind']==='material_title'&&$r['enabled']&&$r['block_enabled']){$context['layout_has_material_parts']=true;break;}}
        $context['layout_has_alphabet']=false;foreach($layout['rows'] as $r){if($r['kind']==='alphabet'&&$r['enabled']&&$r['block_enabled']){$context['layout_has_alphabet']=true;break;}}
        $renderedKinds=[];$regionParts=[];$placedFieldIds=[];
        $regions=prepare_public_regions($context,$layout['rows'],$renderedKinds,$regionParts,$placedFieldIds);
        // Never replace the native content if a mandatory renderer produced no output.
        if($layout['mode']==='blocks'&&!layout_render_complete($context['scope'],$renderedKinds)){
            if(page_presentation_is_preview()){page_presentation_preview_error('Обязательный блок не вывел содержимое. Проверьте компоновку.');}
            error_log('CMS layout fallback: mandatory content unavailable');
            unset($context['layout_direct_fields'],$context['layout_mode'],$context['layout_appearance'],$context['layout_has_alphabet'],$context['layout_has_material_parts']);
            continue;
        }
        $columns=region_columns($regions);
        $GLOBALS['cms_page_layout']=['regions'=>$regions,'state'=>$state,'themed'=>true,'context'=>$context,'layout_mode'=>$layout['mode'],'layout_level'=>$layout['level'],'layout_id'=>$layout['id'],'region_parts'=>$regionParts,'rendered_kinds'=>$renderedKinds,'material_explicit_field_ids'=>$placedFieldIds];
        if($analytics){ob_start();}
        require CMS_ROOT.'/themes/base/templates/layout-start.php';
        if($analytics){echo analytics_insert_head(ob_get_clean(),$analytics);}
        image_report_render();return;
    }
    $renderedKinds=[];$placedFieldIds=[];$regionParts=[];
    $regions=$themed?prepare_site_menus(prepare_public_regions($context,null,$renderedKinds,$regionParts,$placedFieldIds)):[];
    $columns=region_columns($regions);
    $GLOBALS['cms_page_layout']=['regions'=>$regions,'state'=>$state,'themed'=>$themed,'context'=>$context,'region_parts'=>$regionParts,'rendered_kinds'=>$renderedKinds,'material_explicit_field_ids'=>$placedFieldIds];
    $navUser=null;
    if($admin&&installed()){try{$navUser=current_user();}catch(Throwable $error){error_log('CMS navigation: '.get_class($error));}}
    if($analytics){ob_start();}
    require theme_template('page-start');
    if($analytics){echo analytics_insert_head(ob_get_clean(),$analytics);}
    image_report_render();
}

function page_end(?callable $afterContent=null,?callable $afterPage=null): void
{
    $layout=$GLOBALS['cms_page_layout']??[];
    $regions=$layout['regions']??[];$state=$layout['state']??['site_name'=>CMS_NAME];$themed=$layout['themed']??false;
    if(isset($layout['layout_mode'])){
        $context=$layout['context']??[];$regionParts=$layout['region_parts']??[];$columns=region_columns($regions);
        require CMS_ROOT.'/themes/base/templates/layout-end.php';return;
    }
    if($afterContent!==null){$afterContent();}
    require theme_template('page-end');
}
