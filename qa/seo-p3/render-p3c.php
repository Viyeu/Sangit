<?php
define('ABSPATH',__DIR__.'/');
function is_user_logged_in(){return true;}function current_user_can($x){return $x==='manage_options';}
function admin_url($x){return 'https://qa.invalid/wp-admin/'.$x;}
function wp_create_nonce($x){return 'qa-nonce';}
function esc_url($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function esc_attr($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
require __DIR__.'/content-preview-admin.php';
include __DIR__.'/content-preview-view.php';
