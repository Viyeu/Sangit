<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('GITHUB_ACTIONS') !== 'true' || getenv('RUNNER_ENVIRONMENT') !== 'github-hosted') exit(77);
$root = getenv('QA_WP_ROOT');
if (!$root || !is_file($root.'/wp-config.php')) exit(77);
define('WP_INSTALLING',true);
require $root.'/wp-load.php';
if (DB_NAME !== 'sangit_qa_env' || WP_HOME !== 'http://127.0.0.1:8765' || wp_get_environment_type() !== 'local' || get_bloginfo('version') !== '7.1.5') exit(77);
if (is_blog_installed()) throw new RuntimeException('Unexpected existing site');
require_once ABSPATH.'wp-admin/includes/upgrade.php';
wp_install('SangIT isolated QA','qa_admin','qa@example.invalid',false,'','qa-disposable-password');
wp_installing(false);
update_option('woocommerce_currency','VND');
update_option('woocommerce_calc_taxes','no');
update_option('woocommerce_manage_stock','yes');
require_once ABSPATH.'wp-admin/includes/plugin.php';
$error = activate_plugin('woocommerce/woocommerce.php');
if (is_wp_error($error)) throw new RuntimeException($error->get_error_message());
echo "PASS disposable WordPress bootstrap\n";
