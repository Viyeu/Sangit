<?php
// Build and verify a disposable, exact Studio candidate. No production writes.
require __DIR__.'/test-p3c-admin-adapter.php';
$base=$n;
$original=file_get_contents(__DIR__.'/studio-baseline.php');
ck(hash('sha256',$original)==='d086a77681644797381c1e2989341d9eaed0192f061e97a43fd5b1e47d534f26','exact Studio source baseline');
$anchor="    public static function render() {\n        if (!current_user_can('manage_options')) return;";
$insert=$anchor."\n        require_once __DIR__.'/class-p3c-admin-preview.php';\n        if ((\$_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {\n            AISEOS_SEO_P3C_Admin_Preview::result_page(\$_SERVER['REQUEST_METHOD'] ?? '', \$_POST);\n            return;\n        }";
$card="        echo '<div class=\"p2-card\"><h2>Kiểm soát vận hành</h2>";
$card_insert="        echo AISEOS_SEO_P3C_Admin_Preview::card();\n".$card;
ck(substr_count($original,$anchor)===1&&substr_count($original,$card)===1,'unique exact patch anchors');
$patched=str_replace([$anchor,$card],[$insert,$card_insert],$original);
ck(str_replace([$insert,$card_insert],[$anchor,$card],$patched)===$original,'only two intended insertions');
ck(hash('sha256',$patched)==='1f34449bb544a0be5615c5f0db88fa4d7beb356503c532b164559bd18443998c','P3C deployed Studio exact');
$patched=file_get_contents(__DIR__.'/p3d-studio-candidate.php');
ck(substr_count($patched,'class="p2-price-grid"')===2,'two pricing grids only');
$dir=sys_get_temp_dir().'/p3c-studio-'.bin2hex(random_bytes(6));
if(!mkdir($dir,0700))throw new RuntimeException('fixture directory failed');
file_put_contents($dir.'/class-p2-studio.php',$patched);
copy(__DIR__.'/admin-preview-integration.php',$dir.'/class-p3c-admin-preview.php');
// The adapter was loaded above in this CLI process; require_once path must resolve to the same file.
unlink($dir.'/class-p3c-admin-preview.php');
symlink(__DIR__.'/admin-preview-integration.php',$dir.'/class-p3c-admin-preview.php');
require $dir.'/class-p2-studio.php';
wp_set_current_user(1);
$valid=wp_create_nonce(AISEOS_SEO_P3C_Admin_Preview::ACTION);
$captured=[];
add_filter('query',$guard,PHP_INT_MAX);
function qa_studio_render($method,$body=[]){
 $_SERVER['REQUEST_METHOD']=$method;$_POST=$body;$_GET=[];
 ob_start();AISEOS_SEO_P2_Studio::render();return ob_get_clean();
}
$oldopts=[get_option(AISEOS_SEO_P2_Studio::ENABLED),get_option(AISEOS_SEO_P2_Studio::IDS)];
$get=qa_studio_render('GET');
ck(strpos($get,'AI Content Studio')!==false&&strpos($get,'Xem trước 12 bài mẫu')!==false,'exact Studio GET card');
ck(strpos($get,'aiseos_p2_enable')!==false&&strpos($get,'aiseos_p2_queue')!==false,'old P2 controls preserved');
ck(count($captured)===0,'Studio GET no P3 observation');
$body=['action'=>AISEOS_SEO_P3C_Admin_Preview::ACTION,'_wpnonce'=>$valid];
$post=qa_studio_render('POST',$body);
ck(substr_count($post,'<li>')===12&&strpos($post,'NO_OP')!==false,'Studio POST fixed preview');
ck(strpos($post,'aiseos_p2_enable')===false&&strpos($post,'aiseos_p2_queue')===false&&strpos($post,'<form')===false,'Studio POST no write controls');
ck(count($captured)===10,'Studio POST bounded observation');
$bad=qa_studio_render('POST',$body+['id'=>1]);
ck(strpos($bad,'Không thể xem trước')!==false&&strpos($bad,'NO_OP')===false,'Studio extra field denied');
$bad=qa_studio_render('POST',['action'=>'aiseos_p2_enable','_wpnonce'=>$valid]);
ck(strpos($bad,'Không thể xem trước')!==false,'Studio unrelated POST denied');
ck(count($captured)===10,'Studio rejected requests no observation');
wp_set_current_user($subscriber);
ck(qa_studio_render('GET')===''&&qa_studio_render('POST',$body)==='','Studio subscriber no render');
wp_set_current_user(1);
ck($oldopts===[get_option(AISEOS_SEO_P2_Studio::ENABLED),get_option(AISEOS_SEO_P2_Studio::IDS)]&&$writes===0&&$net===0&&$mail===0,'Studio old options unchanged and zero candidate side effects');
remove_filter('query',$guard,PHP_INT_MAX);
echo 'P3C STUDIO CALLBACK QA '.($n-$base).'/'.($n-$base)."\n";
// Build actual HTTP fixture under disposable WP root only. No copied production options or credentials.
$root=$argv[1];
if(DB_NAME!=='p3qa'||DB_HOST!=='127.0.0.1:3306'||!defined('P3_SYNTHETIC_QA')||!P3_SYNTHETIC_QA)throw new RuntimeException('fixture isolation guard');
$mu=$root.'/wp-content/mu-plugins';if(!is_dir($mu)&&!mkdir($mu,0700,true))throw new RuntimeException('mu dir failed');
$pkg=$mu.'/p3c-fixture';if(!mkdir($pkg,0700))throw new RuntimeException('pkg dir failed');
$map=['admin-preview-integration.php'=>'class-p3c-admin-preview.php','decision-preview.php'=>'class-p3-decision-preview.php','evidence-preview.php'=>'class-p3-evidence-preview.php','inventory-evidence.php'=>'class-p3-inventory-evidence.php','pilot-entry.php'=>'class-p3-pilot-preview.php','content-preview-controller.php'=>'class-p3-content-preview-controller.php','class-topic-map-preview.php'=>'class-topic-map-preview.php','class-content-intent.php'=>'class-content-intent.php','class-content-readiness.php'=>'class-content-readiness.php','native-extracted.php'=>'native-extracted.php'];
foreach($map as $src=>$dest)if(!copy(__DIR__.'/'.$src,$pkg.'/'.$dest))throw new RuntimeException('copy failed');
file_put_contents($pkg.'/class-p2-studio.php',$patched);
copy(__DIR__.'/p3c-http-fixture.php',$mu.'/p3c-http-fixture.php');
// Real WP authentication cookie, created only on fixture; never print cookie values.
$expiry=time()+3600;
$cookies=[];
foreach([1,$subscriber] as $uid){
 $token=WP_Session_Tokens::get_instance($uid)->create($expiry);
 $cookies[(string)$uid]=['auth'=>wp_generate_auth_cookie($uid,$expiry,'auth',$token),'logged'=>wp_generate_auth_cookie($uid,$expiry,'logged_in',$token)];
}
file_put_contents($argv[3],json_encode(['auth_name'=>AUTH_COOKIE,'logged_name'=>LOGGED_IN_COOKIE,'admin'=>$cookies['1'],'subscriber'=>$cookies[(string)$subscriber]]),LOCK_EX);
chmod($argv[3],0600);
