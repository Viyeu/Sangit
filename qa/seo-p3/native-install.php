<?php
define('WP_INSTALLING',true);
require $argv[1].'/wp-load.php';
require_once ABSPATH.'wp-admin/includes/upgrade.php';
add_filter('pre_http_request',static function(){return new WP_Error('qa_offline','Synthetic QA; external HTTP blocked');});
add_filter('pre_wp_mail',static function(){return false;});
wp_install('Synthetic P3 QA','qa-admin','qa@example.invalid',true,'','synthetic-password-only-ci');
update_option('permalink_structure','/%postname%.html');
update_option('blog_public','1');
echo "Synthetic WordPress installed\n";
