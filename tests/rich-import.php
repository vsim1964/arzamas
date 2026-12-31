<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/http.php';
require __DIR__.'/../modules/materials/model.php';
require __DIR__.'/../modules/materials/svg.php';
require __DIR__.'/../modules/materials/rich.php';
require __DIR__.'/../modules/materials/rich-import.php';
require __DIR__.'/../modules/materials/optimization.php';
function check(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo "OK: $label\n";}
$html='<h1>Заголовок</h1><h6>Малый</h6><p align="center"><span style="font-weight:700;font-style:italic;text-decoration:underline line-through;vertical-align:super;color:#123456;background-color:yellow;font-family:Georgia;font-size:14pt;position:fixed" onclick="alert(1)">Текст</span></p><hr><blockquote>Цитата</blockquote><ol start="4"><li>А<ul><li>Б</li></ul></li></ol><table><tr><td colspan="2">Таблица</td></tr></table><del>Зачёркнуто</del><script>alert(1)</script><a href="javascript:alert(1)">Ссылка</a><img src="file:///private.png" alt="Фото"><input type="checkbox" checked>';
$r=rich_import_html($html);$clean=$r['html'];
foreach(['<h1>Заголовок</h1>','<h6>Малый</h6>','rich-center','<strong>','<em>','<u>','<s>','<sup>','color="#123456"','rich-highlight-ffff00','rich-font-georgia','rich-size-4','<hr>','<blockquote>','<ol start="4">','<ul>','colspan="2"','<s>Зачёркнуто</s>','[Изображение: Фото]','☑'] as $part){check(str_contains($clean,$part),'office HTML '.$part);}
check(!preg_match('/<script|onclick|javascript:|style=|file:\/\//i',$clean),'unsafe HTML removed');
check(count($r['warnings'])===1&&rich_clean($clean)===$clean,'warning and saved HTML round trip');
check(rich_clean('<ol start="2" type="A"><li>Letter</li></ol>')==='<ol start="2" type="A"><li>Letter</li></ol>','alphabetic list type persists');
check(str_contains(rich_plain($clean),"Заголовок\nМалый\n"),'all heading levels included in search text');
$office='<p style="mso-list:l0 level1 lfo1"><span style="mso-list:Ignore">3. </span>Первый</p><p style="mso-list:l0 level2 lfo1"><span style="mso-list:Ignore">• </span>Вложенный</p><p style="mso-list:l0 level1 lfo1"><span style="mso-list:Ignore">4. </span>Второй</p><p>После</p>';
$converted=rich_import_html($office)['html'];
check(str_contains($converted,'<ol start="3">')&&str_contains($converted,'<ul>')&&str_contains($converted,'Вложенный')&&str_contains($converted,'После')&&!str_contains($converted,'3. '),'Office list nesting and numbering');
$line=rich_import_html('<p style="border-bottom:solid 1px black">&nbsp;</p>')['html'];check($line==='<hr>','Word paragraph separator');
if(image_optimizer_available()){
    $im=imagecreatetruecolor(32,32);imagealphablending($im,false);imagesavealpha($im,true);imagefill($im,0,0,imagecolorallocatealpha($im,1,2,3,127));
    ob_start();imagepng($im);$png=ob_get_clean();
    $source='<img src="data:image/png;base64,'.base64_encode($png).'">';
    $result=rich_import_html($source,image_optimization_settings([]));
    check(str_contains($result['html'],'data:image/webp;base64,')&&!$result['warnings'],'HTML raster optimized by shared uploader');
    check(str_contains(rich_import_html($source,image_optimization_settings(['image_optimize'=>'0']))['html'],'data:image/png;base64,'),'HTML original settings respected');
}
$path=tempnam(sys_get_temp_dir(),'arz-docx-');
try{
    $zip=new ZipArchive();check($zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)===true,'create test DOCX');
    $w='http://schemas.openxmlformats.org/wordprocessingml/2006/main';$rel='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $zip->addFromString('word/styles.xml','<w:styles xmlns:w="'.$w.'"><w:style w:styleId="Heading1"><w:name w:val="heading 1"/><w:pPr><w:outlineLvl w:val="0"/></w:pPr></w:style><w:style w:styleId="Strong"><w:rPr><w:b/><w:color w:val="123456"/></w:rPr></w:style><w:style w:styleId="Derived"><w:basedOn w:val="Strong"/><w:rPr><w:i/></w:rPr></w:style></w:styles>');
    $zip->addFromString('word/numbering.xml','<w:numbering xmlns:w="'.$w.'"><w:abstractNum w:abstractNumId="1"><w:lvl w:ilvl="0"><w:start w:val="3"/><w:numFmt w:val="decimal"/></w:lvl><w:lvl w:ilvl="1"><w:numFmt w:val="bullet"/></w:lvl></w:abstractNum><w:num w:numId="9"><w:abstractNumId w:val="1"/></w:num></w:numbering>');
    $zip->addFromString('word/_rels/document.xml.rels','<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="r1" Type="'.$rel.'/hyperlink" Target="https://example.org/page" TargetMode="External"/><Relationship Id="r2" Type="'.$rel.'/image" Target="media/image.png"/></Relationships>');
    $zip->addFromString('word/media/image.png',base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+XWoQAAAAASUVORK5CYII='));
    $p=fn($level,$text)=>'<w:p><w:pPr><w:numPr><w:ilvl w:val="'.$level.'"/><w:numId w:val="9"/></w:numPr></w:pPr><w:r><w:t>'.$text.'</w:t></w:r></w:p>';
    $zip->addFromString('word/document.xml','<w:document xmlns:w="'.$w.'" xmlns:r="'.$rel.'" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><w:body><w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>Заголовок</w:t></w:r></w:p><w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:rStyle w:val="Derived"/><w:u w:val="single"/><w:highlight w:val="yellow"/><w:vertAlign w:val="superscript"/></w:rPr><w:t>Выделение</w:t></w:r><w:hyperlink r:id="r1"><w:r><w:t>Ссылка</w:t></w:r></w:hyperlink></w:p>'.$p(0,'Пункт').$p(1,'Вложенный').$p(0,'Следующий').'<w:p><w:pPr><w:pBdr><w:bottom w:val="single"/></w:pBdr></w:pPr></w:p><w:tbl><w:tr><w:tc><w:tcPr><w:gridSpan w:val="2"/><w:vMerge w:val="restart"/></w:tcPr><w:p><w:r><w:t>Таблица</w:t></w:r></w:p></w:tc></w:tr><w:tr><w:tc><w:tcPr><w:gridSpan w:val="2"/><w:vMerge/></w:tcPr><w:p/></w:tc></w:tr></w:tbl><w:p><w:r><w:drawing><a:blip r:embed="r2"/></w:drawing></w:r></w:p></w:body></w:document>');
    if(isset($png)){$zip->addFromString('word/media/image.png',$png);}
    $zip->close();
    $doc=(new RichDocxImport())->convert($path);$d=$doc['html'];
    foreach(['<h1>Заголовок</h1>','rich-center','<strong>','<em>','<u>','<sup>','color="#123456"','rich-highlight-ffff00','href="https://example.org/page"','<ol start="3">','<ul>','<hr>','colspan="2" rowspan="2"','Таблица','data:image/png;base64,'] as $part){check(str_contains($d,$part),'DOCX '.$part);}
    check(rich_clean($d)===$d&&!$doc['warnings'],'DOCX saved round trip');
    if(isset($png)){check(str_contains((new RichDocxImport(image_optimization_settings([])))->convert($path)['html'],'data:image/webp;base64,'),'DOCX raster optimized by shared uploader');}
    $zip=new ZipArchive();$zip->open($path);$zip->addFromString('word/document.xml','<!DOCTYPE doc [<!ENTITY x SYSTEM "file:///etc/passwd">]><doc>&x;</doc>');$zip->close();
    try{(new RichDocxImport())->convert($path);check(false,'XML DTD rejected');}catch(InvalidArgumentException $e){check(true,'XML DTD rejected');}
}finally{unlink($path);}
echo "PASS: rich text import\n";
