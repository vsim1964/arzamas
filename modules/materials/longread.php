<?php
declare(strict_types=1);

// A separately typed, inert attachment in the existing MEDIUMTEXT rich record.
// Only controlled save/import/restore paths can write it. Ordinary rich HTML
// cannot create an attachment: the normal sanitizer discards all comments.
const LONGREAD_MARKER='<!--arzamas-longread-v1:';
const LONGREAD_LIMIT=4194304;

function longread_validate(mixed $document): array
{
    if(!is_array($document)||array_diff(array_keys($document),['mode','source'])||
       !in_array($document['mode']??null,['embedded','standalone'],true)||
       !is_string($source=$document['source']??null)||strlen($source)>LONGREAD_LIMIT||
       trim($source)===''||str_contains($source,"\0")||preg_match('//u',$source)!==1){
        throw new InvalidArgumentException('Лонгрид должен содержать непустой HTML-код UTF-8 до 4 МиБ и допустимый режим показа.');
    }
    return ['mode'=>$document['mode'],'source'=>$source];
}
function longread_pack(string $html,?array $document): string
{
    if($document===null){return $html;}
    $document=longread_validate($document);
    return $html.LONGREAD_MARKER.$document['mode'].':'.base64_encode($document['source']).'-->';
}
function longread_unpack(string $raw): array
{
    $pos=strrpos($raw,LONGREAD_MARKER);
    if($pos===false){return ['html'=>$raw,'longread'=>null];}
    $tail=substr($raw,$pos+strlen(LONGREAD_MARKER));
    $sep=strpos($tail,':');
    if($sep===false||!str_ends_with($tail,'-->')||strlen($tail)>5592450){
        throw new InvalidArgumentException('Повреждённое вложение лонгрида.');
    }
    $encoded=substr($tail,$sep+1,-3);$source=base64_decode($encoded,true);
    if($source===false||base64_encode($source)!==$encoded){throw new InvalidArgumentException('Повреждённое вложение лонгрида.');}
    return ['html'=>substr($raw,0,$pos),'longread'=>longread_validate(['mode'=>substr($tail,0,$sep),'source'=>$source])];
}
function longread_version(?array $document): string
{
    return hash('sha256',$document===null?'':$document['mode']."\0".$document['source']);
}

// Search only static document text. Scripts, style rules and inert templates
// are never indexed, and DOM parsing does not load external resources.
function longread_plain(array $document): string
{
    $doc=new DOMDocument('1.0','UTF-8');
    $previous=libxml_use_internal_errors(true);
    try{
        $ok=$doc->loadHTML('<?xml encoding="UTF-8">'.longread_validate($document)['source'],LIBXML_NONET|LIBXML_COMPACT);
        if(!$ok){return '';}
    }finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
    foreach(['head','script','style','template','noscript','svg','iframe','object','embed'] as $tag){
        $nodes=$doc->getElementsByTagName($tag);
        while($nodes->length){$node=$nodes->item(0);$node->parentNode->removeChild($node);}
    }
    $body=$doc->getElementsByTagName('body')->item(0);
    return $body?trim(str_replace("\u{00a0}",' ',rich_text_node($body))):'';
}
function longread_index_text(string $ordinary,?array $document): string
{
    if($document===null){return $ordinary;}
    $plain=trim($ordinary."\n\n".longread_plain($document));
    if(strlen($plain)<=1000000){return $plain;}
    $plain=substr($plain,0,1000000);
    while(preg_match('//u',$plain)!==1){$plain=substr($plain,0,-1);}
    return $plain;
}
function longread_submission(array $post,?array $previous): ?array
{
    if(($post['longread_remove']??'')==='1'){return null;}
    if(!is_string($source=$post['longread_source']??null)||!is_string($mode=$post['longread_mode']??null)){
        throw new InvalidArgumentException('Форма лонгрида передана не полностью.');
    }
    if($source===''){
        if($previous!==null){throw new InvalidArgumentException('Чтобы удалить лонгрид, отметьте «Удалить при сохранении».');}
        return null;
    }
    // Textarea form submission uses CRLF. Preserve exact stored bytes when
    // its browser-normalized representation is unchanged.
    $source=str_replace(["\r\n","\r"],"\n",$source);
    if($previous!==null&&$source===str_replace(["\r\n","\r"],"\n",$previous['source'])){$source=$previous['source'];}
    return longread_validate(['mode'=>$mode,'source'=>$source]);
}
function longread_frame_policy(): string
{
    return "sandbox allow-scripts; default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data: blob:; font-src data:; media-src data: blob:; connect-src 'none'; object-src 'none'; frame-src 'none'; worker-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'";
}
function longread_frame_output(array $document): never
{
    $source=longread_validate($document)['source'];
    // HTTP sandbox remains in force even if the URL is opened directly.
    header('Content-Type: text/html; charset=UTF-8',true);
    header('Content-Security-Policy: '.longread_frame_policy(),true);
    header('X-Frame-Options: SAMEORIGIN',true);
    header('X-Content-Type-Options: nosniff',true);
    header('X-Robots-Tag: noindex, nofollow',true);
    header('Cache-Control: no-store',true);
    header('Referrer-Policy: no-referrer',true);
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()',true);
    if(session_status()===PHP_SESSION_ACTIVE){session_write_close();}
    echo $source;
    exit;
}
function longread_frame_src(array $row,bool $draft=false): string
{
    // Use the actual entry point, not a rewritten alias, for the sandbox.
    return base_path().($draft?'admin/material-preview.php':'material.php').'?id='.(int)$row['id'].'&longread_frame=1';
}
function longread_iframe(array $row,bool $draft=false): void
{
    echo '<iframe class="longread-frame" title="'.e('Лонгрид: '.$row['title']).'" src="'.e(longread_frame_src($row,$draft)).'" sandbox="allow-scripts" referrerpolicy="no-referrer"></iframe>';
}
function render_longread_embed(array $row): void
{
    $draft=$row['status']!=='published'||!empty($GLOBALS['cms_longread_admin_preview']);
    $full=$draft?url('admin/material-preview.php?id='.(int)$row['id'].'&longread_full=1'):url('material.php?id='.(int)$row['id'].'&longread_full=1');
    echo '<section class="longread-embed"><p class="longread-open"><a href="'.e($full).'">Открыть лонгрид на весь экран</a></p>';
    longread_iframe($row,$draft);echo '</section>';
}
function render_longread_full(array $row,array $meta,bool $draft=false,?array $user=null): never
{
    $analytics=analytics_prepare(!$draft&&($meta['public']??false));
    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    seo_head($meta);
    echo analytics_head($analytics);
    echo '<link rel="stylesheet" href="'.e(url('assets/css/longread.css?v='.CMS_VERSION)).'"></head><body class="longread-full"><nav class="longread-nav"><a href="'.e(url($draft?'admin/material-preview.php?id='.(int)$row['id']:'')).'">'.($draft?'К предпросмотру':'На сайт').'</a>';
    echo '<span>'.e($row['title']).'</span>';
    if(!$draft&&($_GET['longread_full']??'')==='1'){echo '<a href="'.e(url('material.php?id='.(int)$row['id'])).'">К материалу</a>';}
    if(is_superadmin($user)){echo '<a href="'.e(url('admin/material-edit.php?id='.(int)$row['id'])).'">Редактировать</a>';}
    echo '</nav>';longread_iframe($row,$draft);echo '</body></html>';exit;
}
