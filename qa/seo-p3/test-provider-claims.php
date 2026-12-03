<?php
define('ABSPATH',__DIR__.'/');
require __DIR__.'/decision-preview.php';
$n=0;$hook=0;$writes=0;$network=0;$cache=[];$gscCalls=0;
function ck($v,$s){global $n;if(!$v){fwrite(STDERR,"FAIL $s\n");exit(1);}echo "PASS $s\n";$n++;}
function add_action(...$args){global $hook;$hook++;}
function apply_filters($n,$v){return $v;}
function remove_accents($v){return strtr($v,['á'=>'a','à'=>'a','ả'=>'a','ạ'=>'a','â'=>'a','ấ'=>'a','ầ'=>'a','ệ'=>'e','ê'=>'e','ồ'=>'o','ó'=>'o','ò'=>'o','ọ'=>'o','ư'=>'u','ợ'=>'o','ắ'=>'a','ă'=>'a','ị'=>'i']);}
function get_transient($k){global $cache;return $cache[$k]??false;}
function set_transient($k,$v,$ttl){global $cache,$writes;$cache[$k]=$v;$writes++;return true;}
function home_url($p){return 'https://sangit.vn'.$p;}
class WP_Error {}
function is_wp_error($v){return $v instanceof WP_Error;}
function wp_safe_remote_get(...$args){global $network;$network++;return new WP_Error();}
define('MINUTE_IN_SECONDS',60);
class AISEOS_GSC_Client {
 public static function config(){return ['refresh_token'=>'synthetic','client_id'=>'synthetic','client_secret'=>'synthetic','site_url'=>'https://sangit.vn/'];}
 public static function pt_date($d){return '2026-12-01';}
 public static function shift_date($d,$n){return gmdate('Y-m-d',strtotime($d)+86400*$n);}
 public static function access_token($cfg){global $network;$network++;return 'synthetic';}
 public static function query(...$args){global $gscCalls;$gscCalls++;return [];}
}
require __DIR__.'/keyword-provider-observed.php';
$c='SangIT_WPB_Keyword_Research';
ck($hook===1,'provider init captured in mock only');
ck($c::normalize('máy lạnh')==='may lanh','accent normalized fixture');
ck($c::intent('sua may lanh dak lak')==='local','local intent');
ck($c::intent('cach kiem tra may lanh')==='informational','howto intent');
ck($c::match_score('tu lanh khong lanh','may lanh khong lanh')===0,'exclude fridge');
ck($c::match_score('dieu hoa khong mat','may lanh khong lanh')>0,'AC cooling synonym');
ck($c::match_score('may lanh chay nuoc','may lanh khong lanh')===0,'symptom guard');
$ideas=$c::ideas('Daikin FTKB25ZVMV','product','Dak Lak');ck(count($ideas)>0,'provider ideas');
foreach($ideas as $i)ck($i['evidence']==='hypothesis_unmeasured'&&$i['metrics']===null,'idea stays unmeasured');
ck($c::pick_primary([['query'=>'fixture','impressions'=>1,'intent'=>'commercial']])['query']===null,'low impression no primary');
ck($c::pick_primary([['query'=>'fixture','impressions'=>5,'intent'=>'commercial']])['confidence']==='observed','threshold is observation not demand clearance');
ck($network===0&&$writes===0,'pure helper calls no mock network or cache writes');
$g=new ReflectionMethod($c,'gsc_report');$g->setAccessible(true);
$g->invoke(null,28);ck($network===1&&$gscCalls===2&&$writes===1,'cold GSC path reaches token, query and cache stubs');
$g->invoke(null,28);ck($network===1&&$gscCalls===2&&$writes===1,'warm GSC cache path');
$t=new ReflectionMethod($c,'trends_now');$t->setAccessible(true);
$t->invoke(null,'fixture');ck($network===2&&$writes===2,'cold trends reaches network and cache stubs even on error');
$t->invoke(null,'fixture');ck($network===2&&$writes===2,'warm trends cache path');
$l=json_decode(file_get_contents(__DIR__.'/claim-observed.json'),true);
$p=json_decode(file_get_contents(__DIR__.'/pilot-observed.json'),true);
$sha=[];foreach($p as $x)$sha[$x['id']]=$x['observed_content_sha'];
ck(count($l['articles'])===3,'three priority articles');
ck($l['execution_allowed']===false&&$l['all_claims_covered']===false&&$l['duplicate_scope_complete']===false,'ledger no clearance');
$claimCount=0;$pending=0;
foreach($l['articles'] as $article){
 ck(isset($sha[$article['id']])&&hash_equals($sha[$article['id']],$article['content_sha']),'ledger hash matches archived pilot '.$article['id']);
 $seen=[];
 foreach($article['claims'] as $claim){
  [$id,$text,$status,$kind,$url,$note]=$claim;
  ck(!isset($seen[$id])&&is_string($note)&&$note!==''&&in_array($status,['supported','supported_at_observation','supported_general','partial','pending','first_party_only'],true),'claim status '.$article['id'].' '.$id);
  $seen[$id]=true;$claimCount++;if(in_array($status,['partial','pending','first_party_only'],true))$pending++;
  ck($url===null||preg_match('~^https://(?:www\.daikin\.com(?:\.vn)?|digital-manual\.daikin\.com\.vn|sangit\.vn)/[^?#]*$~D',$url),'sanitized source URL '.$id);
 }
}
ck($claimCount===19&&$pending>0,'selected claims accounting');
ck($l['intent_observation']['semantic_duplicate_clearance']===false&&$l['intent_observation']['full_title_scan']===false,'search coverage not semantic clearance');
$d=SangIT_P3_QA_Decision::decide(['scope'=>'server_owned_preview','identity_bound'=>true,'fresh'=>true,'source_hash_matches'=>true,'eligible'=>true,'topic_role'=>'member','duplicate_scan_complete'=>false]);
ck($d['action']==='NO_OP'&&$d['execution_allowed']===false,'observations cannot authorize decision');
echo "P3 REVIEW QA $n/$n\n";
