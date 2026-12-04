<?php
/** Native HTTP QA ONLY. No deployment or production configuration. */
if (!defined('ABSPATH') || !defined('DB_NAME') || DB_NAME!=='sangit_combo_qa' || !defined('WP_HOME') || WP_HOME!=='http://combo-qa.invalid' || wp_get_environment_type()!=='local' || getenv('GITHUB_ACTIONS')!=='true' || getenv('RUNNER_ENVIRONMENT')!=='github-hosted') return;
$mode=getenv('QA_P3B_MODE');
if (!in_array($mode,['off','nocache','on'],true)) return;
define('SANGIT_P3B_QA_MODE',$mode);
require_once __DIR__.'/combo-p3b-http/'.($mode==='off'?'production.php':'production-on.php');
require_once __DIR__.'/combo-p3b-http/admin-preview.php';
require_once __DIR__.'/combo-p3b-http/render-only.php';
use SangIT\Combo\Production\AdminPreview;
if (function_exists('sangit_qo_ajax_place') || function_exists('sangit_qo_ajax_quote')) exit(77);
foreach (['wp_ajax_sangit_qo_place','wp_ajax_nopriv_sangit_qo_place','wp_ajax_sangit_qo_quote','wp_ajax_nopriv_sangit_qo_quote'] as $h) if(has_action($h)) exit(77);
// Actual WP wp_cache_add dispatch to an isolated, atomic file-lock backend for THIS group only.
// Not a production drop-in, and not evidence of production cache implementation.
if ($mode==='on') {
    final class SangitP3bQaCache extends WP_Object_Cache {
        public function add($key,$data,$group='default',$expire=0) {
            if($group!=='sangit_combo_admin_preview') return parent::add($key,$data,$group,$expire);
            $root=realpath((string)getenv('QA_P3B_CACHE'));
            if($root===false || !is_dir($root) || !preg_match('/\Auser_[0-9a-f]{64}\z/D',(string)$key) || $expire!==2) return false;
            $f=fopen($root.'/'.hash('sha256',$key),'c+');
            if(!$f) return false;
            try {
                if(!flock($f,LOCK_EX)) return false;
                $until=(float)stream_get_contents($f);
                if($until>microtime(true)) return false;
                rewind($f);
                if(!ftruncate($f,0) || fwrite($f,(string)(microtime(true)+2))===false || !fflush($f)) return false;
                return true;
            } finally { flock($f,LOCK_UN);fclose($f); }
        }
    }
    $GLOBALS['wp_object_cache']=new SangitP3bQaCache();
    wp_using_ext_object_cache(true);
} else wp_using_ext_object_cache(false);
class AIChatbotServices {
    public function get_services($fresh=false) {
        if ($fresh!==true) throw new RuntimeException('stale');
        return array_map(static fn($v)=>['id'=>$v[0],'name'=>$v[1],'price'=>$v[2],'description'=>$v[3]], [
          [16,'Dây điện máy lạnh',12000.0,'Đơn vị: m'],[18,'E-ke dàn nóng',120000.0,'Đơn vị: bộ'],[20,'Lắp máy lạnh',400000.0,''],[99,'Vật tư phụ',50000.0,''],[103,'Ống đồng 6/10',200000.0,'Đơn vị: m'],[104,'Ống đồng 6/12',230000.0,'Đơn vị: m']]);
    }
}
AdminPreview::register();
if (has_action('wp_ajax_nopriv_'.AdminPreview::ACTION)) exit(77);
add_action('wp_ajax_sangit_qo_quote',static function(){if(!current_user_can('manage_options'))wp_send_json_error([],403);wp_send_json_success(['subtotal'=>'legacy subtotal','shipping'=>'legacy shipping','total'=>'legacy total']);});
add_action('wp_ajax_sangit_qo_place',static function(){if(!current_user_can('manage_options'))wp_send_json_error([],403);wp_send_json_error(['message'=>'QA trap: no order'],409);});
add_filter('woocommerce_states',static function($s){$s['VN']=['DLK'=>'Đắk Lắk (QA)','OTHER'=>'Ngoài phạm vi (QA)'];return $s;});
function sangit_p3b_qa_can_render(): bool {return is_admin()&&is_user_logged_in()&&current_user_can('manage_options')&&($_GET['page']??'')==='combo-p3b-http-qa';}
function sangit_p3b_qa_host(): string {
    $bundle=$GLOBALS['sangit_p3b_qa_bundle']??null;
    if(!sangit_p3b_qa_can_render() || !$bundle) return '';
    $assets=content_url('mu-plugins/combo-p3b-http/');
    $cfg=['moduleUrl'=>$assets.'admin-lifecycle.js','endpoint'=>$bundle['config'],'area'=>'DLK'];
    return '<link rel="stylesheet" href="'.esc_url($assets.'panel.css').'"><link rel="stylesheet" href="'.esc_url($assets.'quick-order-preview.css').'">'.$bundle['host'].'<script type="application/json" id="sangit-p3b-config">'.wp_json_encode($cfg,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).'</script>';
}
add_action('admin_menu',static function(){add_menu_page('Combo P3B QA','Combo P3B QA','manage_options','combo-p3b-http-qa',static function(){});});
add_action('admin_init',static function(){
    if(($_GET['page']??'')!=='combo-p3b-http-qa')return;
    if(!sangit_p3b_qa_can_render())wp_die('Forbidden','',['response'=>403]);
    nocache_headers();
    $GLOBALS['sangit_p3b_qa_bundle']=AdminPreview::bundle();
    // Only this disposable, authenticated QA page exposes a nonce for negative no-cache tests.
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="vi"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><body>';
    if(SANGIT_P3B_QA_MODE==='nocache')echo '<script type="application/json" id="qa-nonce">'.wp_json_encode(wp_create_nonce(AdminPreview::NONCE)).'</script>';
    foreach([70538,70540] as $id){
        $p=wc_get_product($id);
        if(!$p||!sangit_qo_eligible($p))wp_die('Missing synthetic product','',['response'=>500]);
        printf('<button id="qa-%d" type="button" data-sqd-buy="%d" data-name="%s" data-price="%s" data-install="1" data-max="5" data-img="data:image/gif;base64,R0lGODlhAQABAAAAACw=">%s</button>',$id,$id,esc_attr($p->get_name()),esc_attr((string)$p->get_price()),esc_html($p->get_name()));
    }
    global $wp_filter;$matches=[];
    foreach(($wp_filter['wp_footer']->callbacks[40]??[]) as $c){
        $fn=$c['function']??null;
        if($fn instanceof Closure&&realpath((new ReflectionFunction($fn))->getFileName())===realpath(__DIR__.'/combo-p3b-http/render-only.php'))$matches[]=$fn;
    }
    if(count($matches)!==1)wp_die('Render-only drift','',['response'=>500]);
    $matches[0]();echo '</body></html>';exit;
},99);
