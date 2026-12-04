<?php
// Reuse exact existing native fixture and guard suite. Disposable runner only.
require __DIR__.'/test-native.php';
require __DIR__.'/content-preview-controller.php';
$base=$n;
wp_set_current_user(1);
$action=AISEOS_SEO_Content_Preview_Controller::ACTION;
// Initialize WP nonce salts before candidate SQL guard; no production credentials.
$valid=wp_create_nonce($action);
$wrong=wp_create_nonce('qa-unrelated-action');
$token=wp_get_session_token();
$expired=substr(wp_hash((wp_nonce_tick($action)-2).'|'.$action.'|1|'.$token,'nonce'),-12,10);
$body=['action'=>$action,'_wpnonce'=>$valid];
ck(wp_verify_nonce($valid,$action)===1,'P3C real WP nonce');
ck(wp_verify_nonce($wrong,$action)===false&&wp_verify_nonce($expired,$action)===false,'P3C real wrong and expired nonce');
add_filter('query',$guard,PHP_INT_MAX);
$captured=[];
function p3c_call($body,$method='POST'){return AISEOS_SEO_Content_Preview_Controller::dispatch($method,$body);}
ck(p3c_call($body,'GET')['http']===405,'P3C method');
wp_set_current_user(0);
ck(p3c_call($body)['http']===403,'P3C anonymous');
wp_set_current_user($subscriber);
ck(p3c_call($body)['http']===403,'P3C subscriber');
wp_set_current_user(1);
ck(p3c_call(['action'=>$action,'_wpnonce'=>$wrong])['http']===403,'P3C wrong nonce');
ck(p3c_call(['action'=>$action,'_wpnonce'=>$expired])['http']===403,'P3C expired nonce');
ck(p3c_call(['action'=>$action,'_wpnonce'=>[$valid]])['http']===400,'P3C array nonce');
ck(p3c_call($body+['manifest'=>[]])['http']===400,'P3C manifest');
ck(count($captured)===0,'P3C no inventory before auth');
$r=p3c_call($body);
if($r['http']!==200)echo 'P3C BLOCK '.json_encode($r)."\n";
ck($r['http']===200&&count($r['data']['rows'])===12,'P3C actual pilot 12/12');
ck(count($captured)===10,'P3C two ordered five-status reads');
ck($r['data']['read_only']===true&&$r['data']['execution_allowed']===false&&$r['data']['facts_verified']===false&&$r['data']['duplicate_scope_complete']===false,'P3C no clearance');
$ids=[];foreach($r['data']['rows'] as $row){$ids[]=$row['id'];ck($row['action']==='NO_OP'&&$row['facts_verified']===false&&$row['duplicate_intent_verified']===false&&$row['need_verified']===false,'P3C NO_OP '.$row['id']);}
ck($ids===[70380,70383,70426,70869,71080,71152,71211,71249,71294,71561,71604,71801],'P3C exact ID scope');
$json=json_encode($r);ck(strpos($json,'QA-REDACT-ME')===false&&strpos($json,'Synthetic unpublished')===false&&strpos($json,'content_sha')===false&&!isset($r['data']['inventory']),'P3C strict redaction');
add_filter('post_link',$badRoute,10,2);
ck(p3c_call($body)['http']===409,'P3C route drift fail closed');
remove_filter('post_link',$badRoute,10);
ck(p3c_call($body)['http']===200,'P3C recovery');
$html=AISEOS_SEO_Content_Preview_Presentation::render($r['data']);
ck(substr_count($html,'<li>')===12&&strpos($html,'<script')===false&&strpos($html,'<form')===false,'P3C actual markup');
ck($writes===0&&$net===0&&$mail===0,'P3C zero candidate SQL writes HTTP mail');
remove_filter('query',$guard,PHP_INT_MAX);
if(!empty($argv[2]))file_put_contents($argv[2],'<!doctype html><html lang="vi"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>P3C QA</title></head><body><main><h1>SEO QA</h1>'.$html.'</main></body></html>');
echo 'P3C NATIVE QA '.($n-$base).'/'.($n-$base)."\n";
