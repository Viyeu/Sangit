<?php
define('ABSPATH',__DIR__.'/');define('AISEOS_SEO_URL','https://qa.invalid/plugin/');define('AISEOS_SEO_VERSION','1.4.112');
$root=$argv[1];$cap=true;$logged=true;$hooks=[];$assets=[];$n=0;
function add_action($n,$cb,$p=10,$a=1){global $hooks;$hooks[$n][]=$cb;}
function add_filter($n,$cb,$p=10,$a=1){}
function current_user_can($c){global $cap;return $cap;}
function is_user_logged_in(){global $logged;return $logged;}
function get_current_screen(){return null;}
function sanitize_key($s){return $s;}
function wp_unslash($v){return $v;}
function wp_enqueue_style($h,...$a){global $assets;$assets[]=$h;}
function wp_enqueue_script($h,...$a){global $assets;$assets[]=$h;}
function wp_localize_script(...$a){}
function admin_url($p){return 'https://qa.invalid/wp-admin/'.$p;}
function wp_create_nonce($a){return 'qa-nonce';}
function esc_url($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function esc_attr($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function ck($v,$s){global $n;if(!$v){fwrite(STDERR,"FAIL $s\n");exit(1);}echo "PASS $s\n";$n++;}
require $root.'/admin.php';
ck(count($hooks['admin_post_aiseos_internal_link_preview']??[])===1,'single admin hook');
ck(!isset($hooks['admin_post_nopriv_aiseos_internal_link_preview']),'no anonymous hook');
ck(count($hooks['admin_post_aiseos_topic_map_preview']??[])===1,'topic map preserved');
$o=new ReflectionClass('AISEOS_SEO_Admin');$admin=$o->newInstanceWithoutConstructor();
$_GET=['page'=>'aiseos-seo-engine'];$admin->enqueue_assets('test');
ck(count(array_filter($assets,fn($v)=>$v==='aiseos-internal-link-preview'))===2,'engine assets');
$assets=[];$cap=false;$admin->enqueue_assets('test');ck(!in_array('aiseos-internal-link-preview',$assets,true),'no unprivileged assets');
$cap=true;$assets=[];$_GET=['page'=>'aiseos-seo-bulk'];$admin->enqueue_assets('test');ck(!in_array('aiseos-internal-link-preview',$assets,true),'no bulk assets');
function view($root){ob_start();include $root.'/views/internal-link-preview.php';return ob_get_clean();}
$logged=false;ck(view($root)==='','anonymous view denied');$logged=true;$cap=false;ck(view($root)==='','cap view denied');$cap=true;
$html=view($root);ck(strpos($html,'id="aiseos-internal-link-preview"')!==false,'panel exists');
ck(strpos($html,'data-nonce="qa-nonce"')!==false,'nonce attr');
ck(strpos($html,'<form')===false&&strpos($html,'type="submit"')===false,'no submit controls');
ck(substr_count(file_get_contents($root.'/views/engine.php'),"include __DIR__ . '/internal-link-preview.php';")===1,'one view mount');
file_put_contents($argv[2],$html);
echo "P2C INTEGRATION $n/$n\n";
