<?php
require $argv[1].'/wp-load.php';
if(PHP_SAPI!=='cli'||!defined('P3_SYNTHETIC_QA')||P3_SYNTHETIC_QA!==true||DB_NAME!=='p3qa'||DB_HOST!=='127.0.0.1:3306')throw new RuntimeException('fixture only');
require __DIR__.'/p10a-feedback.php';require __DIR__.'/p10b-admin.php';
$n=0;function ck10b($ok,$name){global $n;if(!$ok)throw new RuntimeException($name);$n++;echo "PASS $name\n";}
wp_set_current_user(1);ck10b(AISEOS_SEO_P10B_Admin::card()==='','default OFF');
define('AISEOS_P10_SYNTHETIC_QA',true);
wp_set_current_user(0);ck10b(AISEOS_SEO_P10B_Admin::card()==='','anonymous denied');
wp_set_current_user(1);
$writes=0;$net=0;$mail=0;
add_filter('query',static function($sql)use(&$writes){if(!preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i',$sql)){$writes++;throw new RuntimeException('QA write');}return $sql;},PHP_INT_MAX);
add_filter('pre_http_request',static function()use(&$net){$net++;return new WP_Error('qa_offline');});
add_filter('pre_wp_mail',static function()use(&$mail){$mail++;return false;});
$html=AISEOS_SEO_P10B_Admin::card();
ck10b(strpos($html,'14 → 21')!==false&&strpos($html,'140 → 168')!==false,'7-day counts');
ck10b(strpos($html,'28 → 42')!==false&&strpos($html,'280 → 336')!==false,'14-day counts');
ck10b(strpos($html,'10.00% → 12.50%')!==false,'correct CTR');
ck10b(strpos($html,'28 ngày')!==false&&strpos($html,'Chưa đủ dữ liệu sau thay đổi')!==false,'28-day missing not zero');
ck10b(strpos($html,'không phải GSC thật')!==false&&strpos($html,'không tự rollback')!==false,'no causal attribution or action');
ck10b(strpos($html,'<form')===false&&strpos($html,'<button')===false&&strpos($html,'<script')===false,'no controls');
ck10b(AISEOS_SEO_P10B_Admin::card()===$html,'stable read');
ck10b($writes===0&&$net===0&&$mail===0,'zero writes network mail');
echo "P10B NATIVE ADMIN QA $n/$n\n";
