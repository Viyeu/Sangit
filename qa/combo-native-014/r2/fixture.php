<?php
/** Disposable GitHub QA fixture ONLY. Never copy to production. */
if (!defined('ABSPATH') || !defined('DB_NAME') || DB_NAME !== 'sangit_combo_qa'
    || !defined('WP_HOME') || WP_HOME !== 'http://combo-qa.invalid'
    || wp_get_environment_type() !== 'local' || getenv('GITHUB_ACTIONS') !== 'true'
    || getenv('RUNNER_ENVIRONMENT') !== 'github-hosted') { return; }
if (!defined('SANGIT_COMBO_QA_ENABLE')) define('SANGIT_COMBO_QA_ENABLE', true);
require_once __DIR__.'/combo-http/qa-endpoint.php';
require_once __DIR__.'/combo-http/quick-order-preview.php';
require_once __DIR__.'/combo-http/render-only-quick-order.php';
// Fail closed: actual order/quote handlers must never be loaded.
foreach (['sangit_qo_ajax_place','sangit_qo_ajax_quote'] as $fn) {
    if (function_exists($fn)) wp_die('Unexpected legacy handler loaded', '', ['response'=>500]);
}
foreach (['wp_ajax_sangit_qo_place','wp_ajax_nopriv_sangit_qo_place','wp_ajax_sangit_qo_quote','wp_ajax_nopriv_sangit_qo_quote'] as $hook) {
    if (has_action($hook)) wp_die('Unexpected legacy hook', '', ['response'=>500]);
}
add_action('wp_ajax_sangit_qo_place', static function(){
    nocache_headers();
    if (!current_user_can('manage_options')) wp_send_json_error(['message'=>'Forbidden'],403);
    wp_send_json_error(['message'=>'QA trap: no order'],409);
});
add_action('wp_ajax_sangit_qo_quote', static function(){
    nocache_headers();
    if (!current_user_can('manage_options')) wp_send_json_error(['message'=>'Forbidden'],403);
    wp_send_json_success(['subtotal'=>'legacy subtotal','shipping'=>'legacy shipping','total'=>'legacy total']);
});
class AIChatbotServices {
    public function get_services($fresh=false) {
        if ($fresh!==true) throw new RuntimeException('stale');
        return array_map(static fn($v)=>['id'=>$v[0],'name'=>$v[1],'price'=>$v[2],'description'=>$v[3]], [
            [16,'Dây điện máy lạnh',12000.0,'Đơn vị: m'], [18,'E-ke dàn nóng',120000.0,'Đơn vị: bộ'],
            [20,'Lắp máy lạnh',400000.0,''],[99,'Vật tư phụ',50000.0,''],
            [103,'Ống đồng 6/10',200000.0,'Đơn vị: m'],[104,'Ống đồng 6/12',230000.0,'Đơn vị: m'],
        ]);
    }
}
SangIT\Combo\QA\Endpoint::register();
add_filter('pre_wp_mail','__return_true');
add_filter('woocommerce_states', static function($states){$states['VN']=['DLK'=>'Đắk Lắk (QA)','OTHER'=>'Ngoài phạm vi (QA)'];return $states;});
function sangit_combo_qa_fixture_can_render(): bool {
    return is_admin() && is_user_logged_in() && current_user_can('manage_options')
        && ($_GET['page']??'')==='combo-qo-native-qa'
        && SangIT\Combo\QA\Endpoint::enabled();
}
function sangit_combo_qa_fixture_host(): string {
    if (!sangit_combo_qa_fixture_can_render() || ($_GET['pilot']??'')!=='1') return '';
    $config=SangIT\Combo\QA\Endpoint::config();
    if (!$config) return '';
    $host=SangIT\Combo\QuickOrder\render_host(SangIT\Combo\Pilot\policy(true,true));
    if ($host==='') return '';
    $assets=content_url('mu-plugins/combo-http/');
    $cfg=['enabled'=>true,'moduleUrl'=>$assets.'quick-order-preview.js','transportUrl'=>$assets.'qa-transport.js','endpoint'=>$config];
    if (($_GET['module']??'')==='missing') $cfg['moduleUrl']=$assets.'missing/quick-order-preview.js';
    return '<link rel="stylesheet" href="'.esc_url($assets.'panel.css').'"><link rel="stylesheet" href="'.esc_url($assets.'quick-order-preview.css').'">'.$host.'<script type="application/json" id="sangit-qo-combo-qa-config">'.wp_json_encode($cfg,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).'</script>';
}
add_action('admin_menu',static function(){add_menu_page('Combo Native QA','Combo Native QA','manage_options','combo-qo-native-qa',static function(){});});
add_action('admin_init',static function(){
    if (($_GET['page']??'')!=='combo-qo-native-qa') return;
    if (!sangit_combo_qa_fixture_can_render()) wp_die('Forbidden','',['response'=>403]);
    nocache_headers();
    global $wp_filter;
    $matches=[];
    foreach (($wp_filter['wp_footer']->callbacks[40]??[]) as $c) {
        $fn=$c['function']??null;
        if ($fn instanceof Closure && realpath((new ReflectionFunction($fn))->getFileName())===realpath(__DIR__.'/combo-http/render-only-quick-order.php')) $matches[]=$fn;
    }
    if (count($matches)!==1) wp_die('QA source callback drift','',['response'=>500]);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="vi"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><body>';
    foreach ([70538,70540] as $id) {
        $product=wc_get_product($id);
        if (!$product || !sangit_qo_eligible($product)) wp_die('Missing eligible QA product','',['response'=>500]);
        printf('<button id="qa-%d" type="button" data-sqd-buy="%d" data-name="%s" data-price="%s" data-install="1" data-max="5" data-img="data:image/gif;base64,R0lGODlhAQABAAAAACw=">%s</button>', $id,$id,esc_attr($product->get_name()),esc_attr((string)$product->get_price()),esc_html($product->get_name()));
    }
    // Call exactly the actual Quick Order footer callback, not the entire wp_footer stack.
    $matches[0]();
    echo '</body></html>';exit;
},99);
