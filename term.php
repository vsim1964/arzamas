<?php
declare(strict_types=1);
require_once __DIR__.'/core/bootstrap.php';
require_installation();
try{
 $id=material_id($_GET['id']??'');$term=materials_ready()?taxonomy_term($id):null;if(!$term&&$id&&materials_ready()){
  $settings=site_settings();$seen=[];$target=$id;
  while(!isset($seen[$target])&&isset($settings['free_tag_redirect_'.$target])){
   $seen[$target]=true;$target=material_id($settings['free_tag_redirect_'.$target]);
   if($target&&taxonomy_term($target)){header('Location: '.url('term.php?id='.$target),true,301);exit;}
  }
 }
 if(!$term){not_found();}
 $page=max(1,min(100000,material_id($_GET['page']??'1')));
 $rows=published_term_materials($id,$page);
 if($page>1&&!$rows){not_found();}
 $children=array_filter(vocabulary_terms((int)$term['vocabulary_id']),fn($t)=>(int)($t['parent_id']??0)===$id);
 $parent=$term['parent_id']?taxonomy_term((int)$term['parent_id']):null;
}catch(Throwable $error){unavailable($error);}
page_start($term['label'],false,page_target_context('term',(int)$term['id'])+['seo_page'=>$page,'source'=>['kind'=>'term','row'=>$term,'children'=>$children,'parent'=>$parent,'materials'=>$rows,'page'=>$page]]);
if(!layout_replaces_content()){require theme_template('term');}
page_end();
