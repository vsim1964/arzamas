<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../modules/types/model.php';
require __DIR__.'/../modules/types/exchange.php';
require __DIR__.'/../modules/materials/model.php';
require __DIR__.'/../modules/references/model.php';
require __DIR__.'/../modules/materials/images.php';
require __DIR__.'/../modules/materials/rich.php';
function check(bool $ok,string $label): void {if(!$ok){throw new RuntimeException('FAIL: '.$label);}echo "PASS: $label\n";}
function rejects(callable $fn,string $label):void{try{$fn();}catch(InvalidArgumentException $e){check(true,$label);return;}check(false,$label);}
if(!in_array('sqlite',PDO::getAvailableDrivers(),true)){echo "SKIP: SQLite unavailable\n";exit;}
class EditorPDO extends PDO{
    public function prepare(string $query,array $options=[]): PDOStatement|false{return parent::prepare(preg_replace('/ FOR UPDATE$/','',$query),$options);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{
        $query=preg_replace('/ FOR UPDATE$/','',$query);
        return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args);
    }
}
$pdo=new EditorPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function database():PDO{return $GLOBALS['pdo'];}
function site_settings():array{return database()->query('SELECT name,value FROM cms_settings')->fetchAll(PDO::FETCH_KEY_PAIR);}
function theme_setting_set(PDO $pdo,string $name,string $value):void{$pdo->prepare('INSERT INTO cms_settings VALUES(?,?) ON CONFLICT(name) DO UPDATE SET value=excluded.value')->execute([$name,$value]);}
function current_user():array{return ['id'=>1];}
function material_permission(...$args):bool{return true;}
function has_permission(...$args):bool{return true;}
function material_ensure_alias(...$args):string{return 'test';}
function is_superadmin(...$args):bool{return true;}
$pdo->exec("CREATE TABLE cms_settings(name TEXT PRIMARY KEY,value TEXT);
CREATE TABLE cms_content_types(id INTEGER PRIMARY KEY,machine_name TEXT,label TEXT,description TEXT);
INSERT INTO cms_content_types VALUES(1,'concept','Понятие',''),(2,'article','Статья','');
CREATE TABLE cms_content_fields(id INTEGER PRIMARY KEY AUTOINCREMENT,type_id INTEGER,machine_name TEXT,label TEXT,field_type TEXT,required_flag INTEGER,public_flag INTEGER,weight INTEGER,options_json TEXT,help_text TEXT);
INSERT INTO cms_content_fields VALUES(11,1,'shared','Shared','text',0,1,10,'[]',''),(12,1,'ref','Related','entity_reference',0,1,20,'[]',''),(13,1,'required','Required','text',1,0,30,'[]',''),(21,2,'shared','Shared','text',0,1,10,'[]',''),(14,1,'extra','Extra','text',0,1,40,'[]','');
CREATE TABLE cms_materials(id INTEGER PRIMARY KEY AUTOINCREMENT,title TEXT,body TEXT,summary TEXT,material_date TEXT,status TEXT,image_name TEXT,author_id INTEGER);
INSERT INTO cms_materials VALUES(1,'Original','Original body','Original summary','2026-12-31','draft','original.png',1),(2,'Related','','','2026-12-31','published',NULL,1);
CREATE TABLE cms_material_type_map(material_id INTEGER PRIMARY KEY,type_id INTEGER);
INSERT INTO cms_material_type_map VALUES(1,1),(2,2);
CREATE TABLE cms_material_sidebar(material_id INTEGER PRIMARY KEY,image_name TEXT);
INSERT INTO cms_material_sidebar VALUES(1,'sidebar.png');
CREATE TABLE cms_rich_materials(material_id INTEGER PRIMARY KEY,html TEXT);
INSERT INTO cms_rich_materials VALUES(1,'<p>Original body</p>');
CREATE TABLE cms_field_values(material_id INTEGER,field_id INTEGER,field_value TEXT);
INSERT INTO cms_field_values VALUES(1,11,'Shared value'),(1,13,'Required old'),(1,14,'Extra value');
CREATE TABLE cms_reference_fields(field_id INTEGER PRIMARY KEY,target_type_id INTEGER,multiple_flag INTEGER);
INSERT INTO cms_reference_fields VALUES(12,2,0);
CREATE TABLE cms_material_references(source_id INTEGER,field_id INTEGER,target_id INTEGER,position INTEGER);
INSERT INTO cms_material_references VALUES(1,12,2,0);
CREATE TABLE cms_vocabularies(id INTEGER,machine_name TEXT);
CREATE TABLE cms_type_vocabularies(type_id INTEGER,vocabulary_id INTEGER);
INSERT INTO cms_settings VALUES('type_taxonomy_editor_hidden_1','1'),('field_shared_11','aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'),('field_shared_21','aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa');");
$longread=['mode'=>'embedded','source'=>'<p>Original interactive source</p>'];
$pdo->prepare('UPDATE cms_rich_materials SET html=? WHERE material_id=1')->execute([longread_pack('<p>Original body</p>',$longread)]);
$defs=content_fields(1);
$legacy=editor_form_revision($defs,site_settings(),1);
check($legacy===field_form_revision($defs)&&editor_visible_fields($defs,site_settings())===$defs,'legacy types show all fields');
$selection=editor_settings_selection($defs,['image_name','sidebar_image','body','f_14']);
check($selection===['summary','f_11','f_12'],'settings selection hides only unchecked optional fields');
rejects(fn()=>editor_settings_selection($defs,['f_13']),'required fields cannot be toggled');
rejects(fn()=>editor_settings_selection($defs,['f_21']),'another type field rejected');
rejects(fn()=>type_editor_standard_normalize(['title']),'protected standard field rejected');
type_editor_standard_save($pdo,1,['summary','body','image_name','sidebar_image']);
foreach([11,12,14] as $fid){field_editor_save($pdo,$fid,false);}
$settings=site_settings();$rev=editor_form_revision($defs,$settings,1);
check($rev!==$legacy&&array_column(editor_visible_fields($defs,$settings),'id')===[13],'revision changes; mandatory stays visible');
check(type_editor_hidden_standard($settings,2)===[]&&field_editor_visible($settings,content_fields(2)[0]),'shared counterpart and standard fields in other type unaffected');
check(type_group_standard_options($settings,1)['summary']&&field_group_included($settings,11)&&count(public_field_values(1))===3,'public group and public scalar/reference values unaffected');
$data=['title'=>'Edited','body'=>'Malicious body','summary'=>'Malicious summary','material_date'=>'2026-12-31','status'=>'draft','field_revision'=>$legacy,'rich_html'=>'<p>Bad</p>','longread'=>null,'sidebar_image'=>null];
rejects(fn()=>save_typed_material(1,$data,null,1,1,[13=>'Required new'],[]),'stale material form rejected under transaction');
$data['field_revision']=$rev;
save_typed_material(1,$data,null,1,1,[11=>'Bad',12=>[],13=>'Required new',14=>'Bad'],[]);
$row=material_find(1);
check($row['title']==='Edited'&&$row['summary']==='Original summary'&&$row['body']==='Original body'&&$row['image_name']==='original.png','real save preserves hidden standard values and accepts title');
check(rich_record(1)===['html'=>'<p>Original body</p>','longread'=>$longread]&&material_sidebar_image(1)==='sidebar.png','rich HTML, exact longread and sidebar preserved');
$stored=field_values(1);ksort($stored);
check($stored===[11=>'Shared value',12=>[2],13=>'Required new',14=>'Extra value'],'hidden shared, individual and reference values preserved, required updated');
$new=save_typed_material(0,$data,'unexpected.png',1,1,[11=>'Bad',13=>'New required'],[]);
check(material_find($new)['body']===''&&material_find($new)['summary']===null&&material_find($new)['image_name']===null&&field_values($new)===[13=>'New required'],'new record hidden fields default empty');
rejects(fn()=>save_typed_material(1,$data,null,1,1,[],[]),'mandatory field validation remains active');
$export=type_json_decode(type_json_export($pdo));
check($export['concept']['display']['editor_hidden_standard']===['summary','body','image_name','sidebar_image']&&!$export['concept']['fields']['shared']['editor_visible']&&$export['article']['fields']['shared']['editor_visible'],'type JSON roundtrip preserves per-type editor settings');
type_editor_standard_save($pdo,1,[]);
foreach([11,12,14] as $fid){field_editor_save($pdo,$fid,true);}
check(editor_form_revision($defs,site_settings(),1)===$legacy&&field_values(1)[11]==='Shared value','re-enable restores controls with original values');
