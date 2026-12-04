<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('GITHUB_ACTIONS') !== 'true' || getenv('RUNNER_ENVIRONMENT') !== 'github-hosted') exit(77);
$root = getenv('QA_WP_ROOT');
if (!$root || !is_file($root.'/wp-config.php')) exit(77);
require $root.'/wp-load.php';
function check_env(string $name, bool $ok): void { if (!$ok) throw new RuntimeException($name); echo "PASS $name\n"; }
check_env('exact isolated DB and URL',DB_NAME==='sangit_qa_env' && home_url()==='http://127.0.0.1:8765' && wp_get_environment_type()==='local');
check_env('WordPress 7.1.5',get_bloginfo('version')==='7.1.5');
check_env('WooCommerce 11.3.1',defined('WC_VERSION') && WC_VERSION==='11.3.1');
check_env('synthetic admin',get_user_by('login','qa_admin') instanceof WP_User);
check_env('VND',get_woocommerce_currency()==='VND');
check_env('no orders',count(wc_get_orders(['limit'=>1,'return'=>'ids']))===0);
check_env('no legacy order handler',!has_action('wp_ajax_sangit_qo_place') && !has_action('wp_ajax_nopriv_sangit_qo_place'));
