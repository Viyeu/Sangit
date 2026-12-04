<?php
declare(strict_types=1);
$root = $argv[1] ?? (__DIR__.'/../candidate/themes/sangit-quick-design-theme/combo-preview');
if (!is_file($root.'/production.php')) exit(77);
$real = ($argv[2] ?? '') === 'native';
if ($real) {
    if (getenv('GITHUB_ACTIONS') !== 'true' || getenv('RUNNER_ENVIRONMENT') !== 'github-hosted' || !getenv('QA_WP_ROOT')) exit(77);
    require getenv('QA_WP_ROOT').'/wp-load.php';
    if (DB_NAME !== 'sangit_combo_qa' || home_url() !== 'http://combo-qa.invalid' || wp_get_environment_type() !== 'local') exit(77);
} else {
    define('ABSPATH','/synthetic/');
    function add_action(...$a){throw new RuntimeException('unexpected hook');}
    function add_filter(...$a){throw new RuntimeException('unexpected filter');}
    function get_option(...$a){throw new RuntimeException('unexpected option');}
    function wc_get_product(...$a){throw new RuntimeException('unexpected Woo lookup');}
    function wp_enqueue_script(...$a){throw new RuntimeException('unexpected enqueue');}
    function wp_enqueue_style(...$a){throw new RuntimeException('unexpected enqueue');}
    class AIChatbotServices { function __construct(){throw new RuntimeException('unexpected catalog read');} }
}
function snap(bool $real): array {
    if (!$real) return [];
    global $wp_filter;
    $scripts=wp_scripts()->queue; $styles=wp_styles()->queue;
    $hooks=[];foreach ($wp_filter as $name=>$hook) {$hooks[$name]=array_map('array_keys',$hook->callbacks);}
    return [$hooks,$scripts,$styles];
}
function check(string $name,bool $ok): void {global $n; if(!$ok)throw new RuntimeException($name); ++$n; echo "PASS $name\n";}
$n=0;$before=snap($real);$included=get_included_files();
ob_start();require $root.'/production.php';$output=ob_get_clean();
use SangIT\Combo\Production\Release;
check('entrypoint emits no bytes',$output==='');
check('no automatic dependencies',count(array_diff(get_included_files(),$included))===1);
check('release default off',Release::available()===false);
check('service area gate closed',Release::policy()['service_area_confirmed']===false);
check('two exact pilot models',array_keys(Release::policy()['profiles'])===[70538,70540]);
check('render suppressed',Release::renderHost()==='');
check('policy copy cannot enable',(function(){ $p=Release::policy();$p['enabled']=true;$p['service_area_confirmed']=true;return !Release::available();})());
foreach ([[],['enabled'=>true],['service_area_confirmed'=>true],['product_id'=>'70538','qty'=>'1'],['price'=>'1']] as $i=>$raw) {
    try { Release::quote($raw); $denied=false; } catch (RuntimeException $e) { $denied=$e->getMessage()==='preview_unavailable'; }
    check('quote denied '.$i,$denied);
}
check('provider remains unloaded',!class_exists('SangIT\\Combo\\WpPreview\\Provider',false));
check('panel remains unloaded',!function_exists('SangIT\\Combo\\QuickOrder\\render_host'));
check('no hooks/assets changed',snap($real)===$before);
check('no dependency loaded after calls',count(array_diff(get_included_files(),$included))===1);
if($real) check('no production preview actions',!has_action('wp_ajax_sangit_combo_preview')&&!has_action('wp_ajax_nopriv_sangit_combo_preview'));
echo "PRODUCTION OFF $n PASS / 0 FAIL ".($real?'(native WP)':'(local contract doubles)')."\n";
