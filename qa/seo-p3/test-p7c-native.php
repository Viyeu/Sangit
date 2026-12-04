<?php
require $argv[1].'/wp-load.php';
if(PHP_SAPI!=='cli'||!defined('P3_SYNTHETIC_QA')||P3_SYNTHETIC_QA!==true||DB_NAME!=='p3qa'||DB_HOST!=='127.0.0.1:3306')throw new RuntimeException('fixture only');
foreach(['inventory-evidence.php','p4a-evidence-review.php','p4c-gsc-observation.php','p4d-claim-observation.php','p4e-review-queue.php','p7a-decision.php','p7b-presentation.php','p7c-admin.php'] as $f)require_once __DIR__.'/'.$f;
$n=0;function ck7c($v,$l){global $n;if(!$v)throw new RuntimeException($l);$n++;echo "PASS $l\n";}
wp_set_current_user(1);ck7c(AISEOS_SEO_P7C_Admin::card()==='','default off');
define('AISEOS_P7_SYNTHETIC_QA',true);
wp_set_current_user(0);ck7c(AISEOS_SEO_P7C_Admin::card()==='','anonymous denied');
wp_set_current_user(1);
$writes=0;$net=0;$mail=0;
add_filter('query',static function($sql)use(&$writes){if(!preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i',$sql)){$writes++;throw new RuntimeException('QA write');}return $sql;},PHP_INT_MAX);
add_filter('pre_http_request',static function()use(&$net){$net++;return new WP_Error('qa_offline');});
add_filter('pre_wp_mail',static function()use(&$mail){$mail++;return false;});
$html=AISEOS_SEO_P7C_Admin::card();
ck7c(strpos($html,'1 bài cần rà soát')!==false&&strpos($html,'Bài #71152')!==false,'one fixed pilot');
ck7c(strpos($html,'chưa kiểm tra toàn bộ kho bài')!==false&&strpos($html,'chưa có GSC thật')!==false,'scope visible');
ck7c(strpos($html,'Chưa có dữ liệu')!==false&&strpos($html,'Bổ sung dữ liệu GSC đáng tin cậy')!==false,'missing GSC task');
ck7c(strpos($html,'Chưa được sửa nội dung')!==false&&strpos($html,'<form')===false&&strpos($html,'<button')===false,'no controls');
$bad=static function($url,$post){return $post->ID===71152?'https://sangit.vn/other.html':$url;};
add_filter('post_link',$bad,10,2);ck7c(strpos(AISEOS_SEO_P7C_Admin::card(),'QA BLOCKED')!==false,'route drift');remove_filter('post_link',$bad,10);
ck7c(AISEOS_SEO_P7C_Admin::card()===$html,'stable read');
ck7c($writes===0&&$net===0&&$mail===0,'zero candidate writes network mail');
echo "P7C NATIVE ADMIN QA $n/$n\n";
