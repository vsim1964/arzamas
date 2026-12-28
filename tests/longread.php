<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/http.php';
require __DIR__.'/../modules/materials/model.php';
require __DIR__.'/../modules/materials/rich.php';
require __DIR__.'/../modules/types/model.php';
require __DIR__.'/../modules/materials/exchange.php';
function check(bool $ok,string $label): void {
    if(!$ok){throw new RuntimeException('FAIL: '.$label);}
    echo "PASS: $label\n";
}
function rejected(callable $fn,string $label): void {
    try{$fn();}catch(InvalidArgumentException $e){check(true,$label);return;}
    check(false,$label);
}
$src="<!DOCTYPE html>\r\n<html><head><style>.a{color:red}</style></head><body><h1>Текст лонгрида</h1><script>let secret='SCRIPT-ONLY';</script><p>Абзац</p><template>HIDDEN-TEMPLATE</template></body></html>";
$doc=['mode'=>'embedded','source'=>$src];$ordinary='<p>Вступление</p>';
$packed=longread_pack($ordinary,$doc);
check(longread_unpack($packed)===['html'=>$ordinary,'longread'=>$doc],'exact storage round trip including CRLF');
check(rich_clean($packed)===$ordinary&&!str_contains(rich_clean($packed),'arzamas-longread'),'normal rich cleaning cannot introduce an attachment');
check(longread_unpack($ordinary)===['html'=>$ordinary,'longread'=>null],'ordinary article unchanged');
check(longread_plain($doc)==="Текст лонгрида\nАбзац",'search extracts visible static text, not code or styles');
check(longread_index_text('Вступление',$doc)==="Вступление\n\nТекст лонгрида\nАбзац",'search index combines ordinary and longread text');
check(longread_submission(['longread_source'=>str_replace("\r\n","\n",$src),'longread_mode'=>'standalone'],$doc)===['mode'=>'standalone','source'=>$src],'mode change preserves original bytes');
check(longread_submission(['longread_remove'=>'1'],$doc)===null,'explicit removal');
check(longread_submission(['longread_source'=>'','longread_mode'=>'embedded'],null)===null,'new ordinary material');
rejected(fn()=>longread_submission(['longread_source'=>'','longread_mode'=>'embedded'],$doc),'implicit removal rejected');
rejected(fn()=>longread_validate(['mode'=>'untrusted','source'=>$src]),'invalid mode');
rejected(fn()=>longread_validate(['mode'=>'embedded','source'=>"a\0b"]),'NUL rejected');
rejected(fn()=>longread_validate(['mode'=>'embedded','source'=>"\xff"]),'invalid UTF-8 rejected');
rejected(fn()=>longread_validate(['mode'=>'embedded','source'=>str_repeat('x',LONGREAD_LIMIT+1)]),'4 MiB limit');
rejected(fn()=>longread_unpack($ordinary.LONGREAD_MARKER.'embedded:???-->'),'corrupt attachment rejected');
check(longread_unpack(longread_pack('', ['mode'=>'standalone','source'=>str_repeat('a',LONGREAD_LIMIT)]))['longread']['source']===str_repeat('a',LONGREAD_LIMIT),'maximum document fits storage');
$raw=json_encode(['format'=>'arzamas-materials','version'=>1,'materials'=>[['key'=>'demo','type'=>'page','title'=>'Example','body'=>$ordinary,'longread'=>$doc]]],JSON_THROW_ON_ERROR);
$row=material_json_decode($raw,'2026-12-28')['demo'];
check($row['longread']===$doc&&$row['html']===$ordinary&&str_contains($row['data']['body'],'Текст лонгрида'),'JSON preserves distinct original source and searchable body');
$policy=longread_frame_policy();
check(str_contains($policy,'sandbox allow-scripts;')&&!str_contains($policy,'allow-same-origin')&&str_contains($policy,"connect-src 'none'")&&str_contains($policy,"frame-ancestors 'self'"),'HTTP sandbox policy');
if(isset($argv[1])){
    $sample=['mode'=>'standalone','source'=>file_get_contents($argv[1])];
    check(longread_unpack(longread_pack('',$sample))['longread']===$sample&&strlen(longread_plain($sample))>1000,'supplied real longread source and search extraction');
}
