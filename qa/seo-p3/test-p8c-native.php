<?php
require $argv[1].'/wp-load.php';
if(PHP_SAPI!=='cli'||!defined('P3_SYNTHETIC_QA')||P3_SYNTHETIC_QA!==true||DB_NAME!=='p3qa'||DB_HOST!=='127.0.0.1:3306')throw new RuntimeException('fixture only');
foreach(['inventory-evidence.php','p4a-evidence-review.php','p4c-gsc-observation.php','p4d-claim-observation.php','p4e-review-queue.php','p7a-decision.php','p7b-presentation.php','p8a-preview.php','p8b-presentation.php','p8c-admin.php'] as $f)require_once __DIR__.'/'.$f;
$n=0;function ck8c($v,$l){global $n;if(!$v)throw new RuntimeException($l);$n++;echo "PASS $l\n";}
wp_set_current_user(1);ck8c(AISEOS_SEO_P8C_Admin::card()==='','default off');
define('AISEOS_P7_SYNTHETIC_QA',true);define('AISEOS_P8_SYNTHETIC_QA',true);
wp_set_current_user(0);ck8c(AISEOS_SEO_P8C_Admin::card()==='','anonymous denied');
wp_set_current_user(1);
$writes=0;$net=0;$mail=0;
add_filter('query',static function($sql)use(&$writes){if(!preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i',$sql)){$writes++;throw new RuntimeException('QA write');}return $sql;},PHP_INT_MAX);
add_filter('pre_http_request',static function()use(&$net){$net++;return new WP_Error('qa_offline');});
add_filter('pre_wp_mail',static function()use(&$mail){$mail++;return false;});
$html=AISEOS_SEO_P8C_Admin::card();
ck8c(strpos($html,'Trước (mẫu QA)')!==false&&strpos($html,'Bài mẫu #71152')!==false,'one fixed pilot');
ck8c(strpos($html,'không phải nội dung bài viết')!==false&&strpos($html,'không sử dụng nội dung thật')!==false,'scope visible');
ck8c(strpos($html,'Sau (mẫu QA)')!==false&&strpos($html,'Chưa đủ bằng chứng')!==false,'blocked real preview');
ck8c(strpos($html,'áp dụng thay đổi')!==false&&strpos($html,'<form')===false&&strpos($html,'<button')===false,'no controls');
$bad=static function($url,$post){return $post->ID===71152?'https://sangit.vn/other.html':$url;};
add_filter('post_link',$bad,10,2);ck8c(strpos(AISEOS_SEO_P8C_Admin::card(),'QA BLOCKED')!==false,'route drift');remove_filter('post_link',$bad,10);
ck8c(AISEOS_SEO_P8C_Admin::card()===$html,'stable read');
ck8c($writes===0&&$net===0&&$mail===0,'zero candidate writes network mail');
echo "P8C NATIVE ADMIN QA $n/$n\n";
