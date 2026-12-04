<?php
require $argv[1].'/wp-load.php';
if(PHP_SAPI!=='cli'||!defined('P3_SYNTHETIC_QA')||P3_SYNTHETIC_QA!==true||DB_NAME!=='p3qa'||DB_HOST!=='127.0.0.1:3306'||WP_HTTP_BLOCK_EXTERNAL!==true)
    throw new RuntimeException('isolated fixture only');
require __DIR__.'/inventory-evidence.php';
require __DIR__.'/p4a-evidence-review.php';
require __DIR__.'/p4c-gsc-observation.php';
require __DIR__.'/p6b-strict-json.php';
require __DIR__.'/p6b-response.php';
require __DIR__.'/p6c-transport.php';
$n=0;$calls=0;$reads=0;$authReads=0;$writes=0;$mail=0;$last=[];
function ck6c($ok,$label){global $n;if(!$ok)throw new RuntimeException($label);$n++;echo "PASS $label\n";}
$a=['id'=>71152,'url'=>'https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html','content_sha'=>str_repeat('a',64),'observed_at'=>time()];
$cfg=['site_url'=>'https://sangit.vn/','oauth_scope'=>'webmasters','expires_at'=>time()+3600,'access_token'=>'qa-p6c-synthetic-token-123456','refresh_token'=>'QA-DO-NOT-REFRESH','client_secret'=>'QA-DO-NOT-READ'];
$auth=[];
$raw=json_encode(['responseAggregationType'=>'byPage','rows'=>[['keys'=>['QA-PRIVATE-QUERY',$a['url']],'clicks'=>2,'impressions'=>20,'ctr'=>0.1,'position'=>5]]],JSON_PRETTY_PRINT);
$reply=['headers'=>['content-type'=>'application/json; charset=UTF-8','content-length'=>(string)strlen($raw)],'body'=>$raw,'response'=>['code'=>200,'message'=>'OK'],'cookies'=>[],'filename'=>null];
$original=$reply;$originalCfg=$cfg;
wp_set_current_user(1);
add_filter('pre_option_aiseos_gsc_connection',static function()use(&$cfg,&$reads){$reads++;return $cfg;});
add_filter('pre_option_aiseos_gsc_auth_status',static function()use(&$auth,&$authReads){$authReads++;return $auth;});
add_filter('query',static function($sql)use(&$writes){if(!preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i',$sql)){$writes++;throw new RuntimeException('QA write denied');}return $sql;},PHP_INT_MAX);
add_filter('pre_wp_mail',static function()use(&$mail){$mail++;return false;});
add_filter('pre_http_request',static function($pre,$args,$url)use(&$calls,&$last,&$reply){
    $calls++;$last=['url'=>$url,'args'=>$args];
    if($url!=='https://searchconsole.googleapis.com/webmasters/v3/sites/https%3A%2F%2Fsangit.vn%2F/searchAnalytics/query')return new WP_Error('qa_wrong_url');
    return $reply;
},PHP_INT_MAX,3);
function c6c($a){return AISEOS_SEO_P6C_Transport::collect($a);}
ck6c(c6c($a)['reason']==='qa_only'&&$calls===0&&$reads===0,'default OFF before token access');
define('AISEOS_P6_SYNTHETIC_QA',true);define('AISEOS_P6C_TRANSPORT_QA',true);
wp_set_current_user(0);
ck6c(c6c($a)['reason']==='capability'&&$calls===0&&$reads===0,'anonymous denied');
wp_set_current_user(1);
$bad=$a;$bad['id']=1;ck6c(c6c($bad)['reason']==='pilot_scope'&&$reads===0,'pilot guard before option');
$bad=$a;$bad['observed_at']=time()-901;ck6c(c6c($bad)['reason']==='article_binding'&&$reads===0,'stale guard before option');
foreach([['site_url','https://other.example/'],['oauth_scope','other'],['expires_at',time()+10],['access_token','not-a-synthetic-token'],['expires_at',0],['expires_at',(string)(time()+3600)]] as [$k,$v]){
    $cfg=$originalCfg;$cfg[$k]=$v;$before=$calls;ck6c(c6c($a)['status']==='blocked'&&$calls===$before,'invalid config '.$k);
}
$cfg=$originalCfg;$auth=['state'=>'reconnect'];ck6c(c6c($a)['reason']==='auth_status'&&$calls===0,'revoked status blocked');
$auth=['state'=>'retry'];ck6c(c6c($a)['reason']==='auth_status'&&$calls===0,'retry status blocked');$auth=[];
$r=c6c($a);
ck6c($r['status']==='observed'&&$r['positive_rows']===1&&$calls===1,'native WP filtered request and parser');
$args=$last['args'];
ck6c($args['method']==='POST'&&$args['timeout']===15&&$args['redirection']===0&&$args['sslverify']===true&&$args['reject_unsafe_urls']===true,'effective HTTP args');
ck6c($args['blocking']===true&&$args['limit_response_size']===1048577&&$args['decompress']===false&&$args['stream']===false&&$args['cookies']===[],'body and storage bounds');
ck6c($args['headers']['Authorization']==='Bearer '.$cfg['access_token']&&$args['headers']['Accept-Encoding']==='identity'&&$args['headers']['Content-Type']==='application/json','fixed bearer and MIME');
ck6c($r['request_sha']===hash('sha256',$args['body'])&&$r['response_sha']===hash('sha256',$raw),'exact intercepted bytes');
ck6c($r['synthetic']===true&&$r['live_eligible']===false&&$r['producer_authenticated']===false&&$r['decision']==='NO_OP'&&$r['execution_allowed']===false,'no release clearance');
ck6c(strpos(json_encode($r),'QA-PRIVATE-QUERY')===false&&strpos(json_encode($r),'qa-p6c-')===false,'no secrets or query returned');
foreach([401=>'auth_denied',403=>'auth_denied',429=>'rate_limited',503=>'provider_unavailable',302=>'http_rejected'] as $code=>$reason){
    $reply=$original;$reply['response']['code']=$code;$before=$calls;
    ck6c(c6c($a)['reason']===$reason&&$calls===$before+1,'no retry '.$code);
}
$reply=new WP_Error('synthetic','QA-PRIVATE-ERROR');$r=c6c($a);ck6c($r['reason']==='transport_error'&&strpos(json_encode($r),'QA-PRIVATE-ERROR')===false,'redacted WP_Error');
foreach(['location'=>'https://other.example/','content-encoding'=>'gzip','content-length'=>'1','content-type'=>'text/html'] as $key=>$value){
    $reply=$original;$reply['headers'][$key]=$value;ck6c(c6c($a)['status']==='blocked','reject header '.$key);
}
$reply=$original;unset($reply['headers']['content-length']);ck6c(c6c($a)['reason']==='length_unverified','no length fail closed');
$reply=$original;$reply['body']=str_repeat('x',1048577);ck6c(c6c($a)['reason']==='response_bound','cap plus one denied');
$reply=$original;$reply['body']='{"responseAggregationType":"byPage","rows":null}';$reply['headers']['content-length']=(string)strlen($reply['body']);ck6c(c6c($a)['reason']==='response_unverified','invalid response denied');
$reply=$original;$cfg=$originalCfg;$cfg['oauth_scope']='webmasters.readonly';ck6c(c6c($a)['status']==='observed','readonly scope supported');
ck6c($writes===0&&$mail===0&&$reads===$authReads,'zero SQL writes or mail and paired config observations');
echo "P6C NATIVE TRANSPORT QA $n/$n\n";
