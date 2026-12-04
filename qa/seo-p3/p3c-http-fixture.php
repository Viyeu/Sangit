<?php
// MU plugin for the disposable CI server only. Never install on production.
if(!defined('P3_SYNTHETIC_QA')||P3_SYNTHETIC_QA!==true||DB_NAME!=='p3qa'||DB_HOST!=='127.0.0.1:3306')exit;
$qa_origin='http://127.0.0.1:8765';
force_ssl_admin(false);
$qa_local=static function($url)use($qa_origin){return preg_replace('#^https?://sangit\\.vn(?=/|$)#',$qa_origin,$url);};
foreach(['site_url','admin_url','includes_url','content_url','plugins_url','login_url'] as $filter)add_filter($filter,$qa_local,PHP_INT_MAX);
add_filter('pre_http_request',static function(){return new WP_Error('qa_offline','External HTTP blocked in fixture');},PHP_INT_MAX);
add_filter('pre_wp_mail',static function(){return false;},PHP_INT_MAX);
$pkg=__DIR__.'/p3c-fixture';
require $pkg.'/native-extracted.php';
require $pkg.'/class-content-intent.php';
require $pkg.'/class-content-readiness.php';
require $pkg.'/class-p2-studio.php';
add_action('admin_menu',static function(){
 add_menu_page('SEO QA','SEO QA','manage_options','aiseos-seo',static function(){echo '<h1>SEO QA</h1>';});
 AISEOS_SEO_P2_Studio::menu();
 // Guard only candidate render callback, not unrelated WordPress admin core.
 $hook=get_plugin_page_hookname('aiseos-seo-studio','aiseos-seo');
 $q=static function($sql){if(!preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i',$sql))throw new RuntimeException('QA candidate SQL write blocked');return $sql;};
 $h=static function(){throw new RuntimeException('QA candidate HTTP blocked');};
 $m=static function(){throw new RuntimeException('QA candidate mail blocked');};
 add_action($hook,static function()use($q,$h,$m){
  add_filter('query',$q,PHP_INT_MAX);add_filter('pre_http_request',$h,PHP_INT_MAX);add_filter('pre_wp_mail',$m,PHP_INT_MAX);
 },0);
 add_action($hook,static function()use($q,$h,$m){
  remove_filter('query',$q,PHP_INT_MAX);remove_filter('pre_http_request',$h,PHP_INT_MAX);remove_filter('pre_wp_mail',$m,PHP_INT_MAX);
 },PHP_INT_MAX);
},40);
