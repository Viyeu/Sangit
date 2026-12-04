<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('GITHUB_ACTIONS') !== 'true' || getenv('RUNNER_ENVIRONMENT') !== 'github-hosted') exit(77);
$root=getenv('QA_WP_ROOT');
$candidate=getenv('QA_CANDIDATE');
if (!$root || !$candidate || !is_file($root.'/wp-config.php')) exit(77);
$case=$argv[1]??'';
if ($case==='install') define('WP_INSTALLING',true);
require $root.'/wp-load.php';
if (DB_NAME!=='sangit_price_qa' || DB_HOST!=='localhost:/var/run/mysqld/mysqld.sock') exit(77);
function qa_require($condition,$label){if(!$condition)throw new RuntimeException($label);}
add_filter('pre_wp_mail', '__return_true');
if ($case==='install') {
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    wp_install('Price QA','qa_admin','qa@example.invalid',false,'','qa-local-only-011');
    wp_installing(false);
    $id=wp_insert_post(['import_id'=>47191,'post_title'=>'Price QA','post_type'=>'page','post_status'=>'publish','post_content'=>'Fixture'],true);
    qa_require($id===47191,'fixture page ID');
    echo 'WordPress '.get_bloginfo('version').' isolated installation PASS'.PHP_EOL;
    exit;
}
define('SANGIT_QD_SERVICE_PAGE_ID',47191);
$GLOBALS['calls']=0;
if ($case!=='absent') {
    class AIChatbotServices {
        public function get_services($fresh) {
            if (!$fresh) throw new RuntimeException('not fresh');
            ++$GLOBALS['calls'];
            return [
                ['id'=>103,'name'=>'Ống đồng 6/10','description'=>$GLOBALS['case']==='unit'?'Đơn vị: bộ':'Đơn vị: m','price'=>210000.0],
                ['id'=>104,'name'=>'Ống đồng 6/12','description'=>'Đơn vị: m','price'=>240000.0],
            ];
        }
    }
}
require $root.'/price-fixture.php';
update_post_meta(47191,'_sangit_qd_document',wp_slash(wp_json_encode($doc,JSON_UNESCAPED_UNICODE)));
$GLOBALS['wp_query']=new WP_Query(['page_id'=>$case==='other-route'?999999:47191]);
$GLOBALS['wp_the_query']=$GLOBALS['wp_query'];
if ($case!=='other-route') {
    qa_require($GLOBALS['wp_query']->have_posts(),'main query');
    $GLOBALS['wp_query']->the_post();
    qa_require(is_page(47191)&&in_the_loop()&&is_main_query()&&get_the_ID()===47191,'real WP query context');
}
require $candidate.'/after/service-price-render.php';
$out=apply_filters('the_content',$html);
if($case==='other-route'){
    qa_require($GLOBALS['calls']===0&&!did_action('litespeed_control_set_nocache')&&!defined('DONOTCACHEPAGE'),'other route unaffected');
}else{
    qa_require(substr_count($out,'<tr>')===42,'real filtered 42 rows');
    qa_require(defined('DONOTCACHEPAGE')&&DONOTCACHEPAGE&&did_action('litespeed_control_set_nocache')===1,'scoped cache signal');
    if($case==='normal')qa_require(str_contains($out,'200.000đ/m')&&str_contains($out,'230.000đ/m')&&$GLOBALS['calls']===0,'preactivation unchanged');
    elseif($case==='dynamic')qa_require(str_contains($out,'210.000đ/m')&&str_contains($out,'240.000đ/m')&&$GLOBALS['calls']===1,'fresh catalog');
    else qa_require(substr_count($out,'Liên hệ báo giá')===2&&!str_contains($out,'200.000đ/m')&&!str_contains($out,'230.000đ/m'),'fail closed');
}
echo 'PASS native WP '.$case.PHP_EOL;
