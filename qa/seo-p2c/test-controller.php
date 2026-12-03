<?php
define('ABSPATH',__DIR__.'/');
define('AISEOS_SEO_PATH',$argv[1].'/');
require __DIR__.'/class-internal-link-admin.php';
$n=0;$reads=0;$logged=true;$cap=true;$nonceResult=1;$public=true;$host='https://sangit.vn/';$noindex=[];$meta=[];$badTax=false;$posts=[];
class AISEOS_SEO_Site_Config {public static function noindex_ids(){global $noindex;return $noindex;}}
function is_user_logged_in(){global $logged;return $logged;}
function current_user_can($v){global $cap;return $v==='manage_options'&&$cap;}
function wp_verify_nonce($v,$a){global $nonceResult;return $v==='valid'&&$a===AISEOS_SEO_Internal_Link_Admin::ACTION?$nonceResult:false;}
function home_url($p){global $host;return $host;}
function get_option($k,$d){global $public,$reads;$reads++;if($k!=='blog_public')throw new Exception('unexpected option');return $public?'1':'0';}
function get_post($id){global $posts,$reads;$reads++;return isset($posts[$id])?clone $posts[$id]:null;}
function get_permalink($p){return $p->url;}
function get_post_meta($id,$key,$single){global $meta,$reads;$reads++;return $meta[$id]??[];}
function wp_get_object_terms($id,$tax,$args){global $badTax,$reads;$reads++;return $badTax?null:[];}
function ck($v,$s){global $n;if(!$v){fwrite(STDERR,"FAIL $s\n");exit(1);}echo "PASS $s\n";$n++;}
$fixtures=json_decode(file_get_contents(__DIR__.'/pilot-fixture.json'),true);
foreach($fixtures as [$id,$type,$path,$title])$posts[$id]=(object)['ID'=>$id,'post_type'=>$type,'post_status'=>'publish','post_password'=>'','post_title'=>$title,'url'=>'https://sangit.vn'.$path,'post_content'=>'<p>Fixture.</p>'];
$posts[71561]->post_content='<p><a href="/dieu-hoa-bat-lai-khong-chay-ngay.html">link</a></p>';
$posts[71080]->post_content='<p><a href="/dich-vu-dien-lanh">alias not audited</a></p>';
$posts[71152]->post_content='<p><a href="/cua-hang/may-lanh-daikin-inverter-1-hp-ftkb25zvmv.html">model</a></p>';
$now=1796330000;$body=['action'=>AISEOS_SEO_Internal_Link_Admin::ACTION,'_wpnonce'=>'valid'];
function run($b=null,$m='POST',$t=null){global $body,$now;return AISEOS_SEO_Internal_Link_Admin::dispatch($m,$b??$body,$t??$now);}
ck(run(null,'GET')['http']===403,'GET denied');$logged=false;ck(run()['http']===403,'anonymous denied');$logged=true;
$cap=false;ck(run()['http']===403,'capability denied');$cap=true;
foreach([[],['action'=>$body['action']],['action'=>$body['action'],'_wpnonce'=>[]],['action'=>$body['action'],'_wpnonce'=>'bad'],['action'=>'other','_wpnonce'=>'valid'],['action'=>$body['action'],'_wpnonce'=>str_repeat('x',129)],$body+['observations'=>[]],$body+['ids'=>[1]],$body+['alias'=>'fake'],$body+['context'=>'fake']] as $b)ck(run($b)['http']===403,'invalid request '.json_encode(array_keys($b)));
$nonceResult=0;ck(run()['http']===403,'expired nonce');$nonceResult=1;ck($reads===0,'denials before WP reads');
ck(run(null,'POST',0)['http']===400,'time guard');
$r=run();ck($r['http']===200,'authorized real pipeline');$v=$r['data'];
ck($v['source_count']===12&&$v['target_count']===14&&$v['pair_count']===23,'bounded pilot accounting');
ck($v['candidate_count']===0&&$v['absence_verified']===false,'no clearance');
ck($v['live_audit_verified']===false&&$v['alias_verified']===false&&$v['rendered_graph_verified']===false,'no fabricated audit');
ck($v['decisions']['EXISTING']>=1,'observed link');ck($v['decisions']['EXISTING_ALIAS']===0,'unaudited alias not normalized');
ck($v['decisions']['REVIEW_CONTEXT']>=1,'unverified model review');
ck($v['decisions']['SKIP']>=2,'cross topic negative controls');
ck(strpos(json_encode($v),'https://')===false&&strpos(json_encode($v),'raw_html')===false,'response redacted');
ck(count($v['titles'])===14,'14 server titles');
ck($v['titles']['post:71561']===$posts[71561]->post_title,'title from validated inventory');
foreach($v['rows'] as $row)ck(isset($v['titles'][$row['source']],$v['titles'][$row['target']])&&is_string($row['reason']),'bound titles and reason');
$review=array_values(array_filter($v['rows'],function($x){return $x['source']==='post:71152'&&$x['target']==='product:70527';}));
ck(count($review)===1&&$review[0]['reason']==='existing_model_not_verified','exact planner model reason');
ck($r===run(),'stable rerun');
$nonceResult=2;ck(run()['http']===200,'WP previous nonce tick accepted');$nonceResult=1;
$old=clone $posts[71561];$posts[71561]->post_status='draft';ck(run()['http']===409,'draft rejected');$posts[71561]=clone $old;
$posts[71561]->post_password='secret';ck(run()['http']===409,'password rejected');$posts[71561]=clone $old;
$posts[71561]->url='https://sangit.vn/changed.html';ck(run()['http']===409,'changed route rejected');$posts[71561]=clone $old;
$posts[71561]->post_type='page';ck(run()['http']===409,'changed type rejected');$posts[71561]=clone $old;
$posts[71561]->post_title='';ck(run()['http']===409,'empty title rejected');$posts[71561]=clone $old;
unset($posts[71561]);ck(run()['http']===409,'missing source rejected');$posts[71561]=clone $old;
$badTax=true;ck(run()['http']===409,'taxonomy error rejected');$badTax=false;
$host='https://other.example/';ck(run()['http']===409,'host rejected');$host='https://sangit.vn/';
$posts[71561]->post_content=str_repeat('x',262145);ck(run()['http']===409,'HTML cap rejected');$posts[71561]=clone $old;
$posts[71561]->post_content="\xff";ck(run()['http']===409,'bad UTF8 rejected');$posts[71561]=clone $old;
$noindex=[71561];ck(run()['data']['candidate_count']===0,'local noindex no clearance');$noindex=[];
$public=false;ck(run()['data']['candidate_count']===0,'private site no clearance');$public=true;
$meta=[71561=>['noindex'=>true]];ck(run()['data']['candidate_count']===0,'robots no clearance');$meta=[];
ck(run()['http']===200,'recovery after denied cases');
echo "P2C CONTROLLER $n/$n\n";
