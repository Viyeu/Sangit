<?php
/** CLI-only seed, disposable QA database. Never install on a site. */
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('GITHUB_REF')!=='refs/heads/qa/combo-wp-preview-native-20261204')exit(77);
$root=realpath((string)getenv('QA_WP_ROOT'));
$tmp=realpath((string)getenv('RUNNER_TEMP'));
if(!$root||!$tmp||!str_starts_with($root,$tmp.'/')||!is_file($root.'/wp-load.php'))exit(77);
require $root.'/wp-load.php';
if(DB_NAME!=='sangit_combo_qa'||DB_HOST!=='localhost:/var/run/mysqld/mysqld.sock'||WP_HOME!=='http://combo-qa.invalid'||home_url()!==WP_HOME||wp_get_environment_type()!=='local'||!defined('WC_VERSION')||WC_VERSION!=='11.3.1')exit(77);
function qa_check($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS seed '.$label.PHP_EOL;}
qa_check(count(wc_get_orders(['limit'=>1,'return'=>'ids']))===0,'empty order baseline');
foreach([70538=>['QC-12IU36A',7490000],70540=>['GC-18IS33',11490000]] as $id=>[$sku,$price]){
    // Refuse collisions rather than modify any existing record.
    qa_check(!get_post($id)&&!wc_get_product_id_by_sku($sku),'absent '.$id);
    $insert=wp_insert_post(['import_id'=>$id,'post_type'=>'product','post_status'=>'publish','post_title'=>'QA '.$sku],true);
    qa_check(!is_wp_error($insert)&&$insert===$id,'exact ID '.$id);
    $p=new WC_Product_Simple($id);
    $p->set_name('QA '.$sku);$p->set_status('publish');$p->set_sku($sku);
    $p->set_regular_price((string)$price);$p->set_price((string)$price);
    $p->set_manage_stock(true);$p->set_stock_quantity(5);$p->set_stock_status('instock');$p->set_backorders('no');
    $p->set_virtual(false);$p->set_downloadable(false);
    qa_check($p->save()===$id,'saved '.$id);
}
$user=get_user_by('login','qa_combo_subscriber');
if(!$user){
    $u=wp_insert_user(['user_login'=>'qa_combo_subscriber','user_pass'=>'fixture-only-password','user_email'=>'qa-subscriber@example.invalid','role'=>'subscriber']);
    qa_check(!is_wp_error($u)&&$u>0,'subscriber created');
    $user=get_user_by('id',$u);
}
qa_check($user instanceof WP_User && $user->roles===['subscriber'] && !$user->has_cap('manage_options') && !$user->has_cap('edit_posts') && !$user->has_cap('manage_woocommerce') && wp_check_password('fixture-only-password',$user->user_pass,$user->ID),'subscriber exact role and credential verified; no changes to existing user');
echo "HTTP FIXTURE SEED PASS\n";
