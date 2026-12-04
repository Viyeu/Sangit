<?php
require $argv[1].'/wp-load.php';
if(PHP_SAPI!=='cli'||!defined('P3_SYNTHETIC_QA')||P3_SYNTHETIC_QA!==true||DB_NAME!=='p3qa'||DB_HOST!=='127.0.0.1:3306')throw new RuntimeException('fixture only');
define('AISEOS_P6_SYNTHETIC_QA',true);define('AISEOS_P6E_STORAGE_QA',true);define('AISEOS_P6E_QA_ROOT',$argv[2]);
foreach(['inventory-evidence.php','p4a-evidence-review.php','p4c-gsc-observation.php','p6b-strict-json.php','p6b-response.php','p6d-producer.php','p6e-store.php','p6e-fixture.php','p6e-admin.php'] as $f)require_once __DIR__.'/'.$f;
$n=0;function ck6e($v,$l){global $n;if(!$v)throw new RuntimeException($l);$n++;echo "PASS $l\n";}
p6e_qa_init(AISEOS_P6E_QA_ROOT);
$p=get_post(71152);$now=time();$a=['id'=>71152,'url'=>get_permalink($p),'content_sha'=>hash('sha256',$p->post_content),'observed_at'=>$now];
ck6e($a['url']==='https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html','fixture article route');
wp_set_current_user(0);ck6e(AISEOS_SEO_P6E_Admin::card()==='','anonymous denied');
wp_set_current_user(1);ck6e(strpos(AISEOS_SEO_P6E_Admin::card(),'QA BLOCKED')!==false,'empty store blocked');
$bundle=p6e_qa_bundle($now,$a,'qa-'.str_repeat('1',32),[['keys'=>['QA-PRIVATE-QUERY',$a['url']],'clicks'=>1,'impressions'=>10,'ctr'=>0.1,'position'=>3]]);
ck6e(AISEOS_SEO_P6E_Store::admit($now,$a,...$bundle)['status']==='admitted','signed projection seeded in isolated SQLite');
$sha=hash_file('sha256',AISEOS_P6E_QA_ROOT.'/replay.sqlite');$writes=0;$net=0;$mail=0;
add_filter('query',static function($sql)use(&$writes){if(!preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i',$sql)){$writes++;throw new RuntimeException('QA write');}return $sql;},PHP_INT_MAX);
add_filter('pre_http_request',static function()use(&$net){$net++;return new WP_Error('qa_offline');});
add_filter('pre_wp_mail',static function()use(&$mail){$mail++;return false;});
$html=AISEOS_SEO_P6E_Admin::card();
ck6e(strpos($html,'Hồ sơ giả lập đã được ghi nhận')!==false&&strpos($html,'<dd>1</dd>')!==false,'native admin projection');
ck6e(strpos($html,'Chưa có dữ liệu GSC thật')!==false&&strpos($html,'Không được sửa nội dung')!==false,'no live clearance');
ck6e(strpos($html,'QA-PRIVATE-QUERY')===false&&strpos($html,'<form')===false&&strpos($html,'<button')===false&&strpos($html,AISEOS_P6E_QA_ROOT)===false,'redacted no controls');
ck6e($writes===0&&$net===0&&$mail===0&&hash_file('sha256',AISEOS_P6E_QA_ROOT.'/replay.sqlite')===$sha,'preview read-only');
echo "P6E NATIVE ADMIN QA $n/$n\n";
