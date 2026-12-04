<?php
if (!defined('ABSPATH') || DB_NAME!=='sangit_combo_qa' || WP_HOME!=='http://combo-qa.invalid' || wp_get_environment_type()!=='local') return;
define('SANGIT_COMBO_QA_ENABLE',true);
require_once __DIR__.'/combo-http/qa-endpoint.php';
require_once __DIR__.'/combo-http/panel.php';
function sangit_qo_eligible($p){return $p instanceof WC_Product && $p->is_type('simple') && $p->is_purchasable() && $p->is_in_stock();}
class AIChatbotServices {public function get_services($fresh=false){if($fresh!==true)throw new RuntimeException('stale');return array_map(static fn($v)=>['id'=>$v[0],'name'=>$v[1],'price'=>$v[2],'description'=>$v[3]],[[16,'Dây điện máy lạnh',12000.0,'Đơn vị: m'],[18,'E-ke dàn nóng',120000.0,'Đơn vị: bộ'],[20,'Lắp máy lạnh',400000.0,''],[99,'Vật tư phụ',50000.0,''],[103,'Ống đồng 6/10',200000.0,'Đơn vị: m'],[104,'Ống đồng 6/12',230000.0,'Đơn vị: m']]);}}
SangIT\Combo\QA\Endpoint::register();
add_filter('pre_wp_mail','__return_true');
add_action('admin_menu',static function(){add_menu_page('Combo HTTP QA','Combo HTTP QA','manage_options','combo-http-qa',static function(){});});
add_action('admin_init',static function(){
 if(($_GET['page']??'')!=='combo-http-qa')return;
 $config=SangIT\Combo\QA\Endpoint::config();if(!$config)wp_die('Forbidden','', ['response'=>403]);
 $policy=SangIT\Combo\Pilot\policy(true,true);
 header('Content-Type: text/html; charset=UTF-8');
 $assets=content_url('mu-plugins/combo-http/');
 echo '<!doctype html><html lang="vi"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="'.esc_url($assets.'panel.css').'"><style>body{margin:12px;font:16px Arial,sans-serif}main{max-width:680px;margin:auto}</style><main><form id="legacy"><input name="qty" value="1"><button type="submit">Legacy fixture</button></form><button id="switch" type="button">Đổi máy</button><button id="close" type="button">Đóng / mở</button>';
 echo SangIT\Combo\Panel\render(70538,$policy),'<div id="second" hidden>',SangIT\Combo\Panel\render(70540,$policy),'</div></main><script type="module">import {attachQaPreview} from '.wp_json_encode($assets.'qa-transport.js').';const config='.wp_json_encode($config,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';const panels=[...document.querySelectorAll("[data-combo-panel]")];const instances=panels.map(p=>attachQaPreview(p,config));let active=0;document.querySelector("#switch").onclick=()=>{instances[active].reset();active=1-active;panels[0].hidden=active===1;document.querySelector("#second").hidden=active===0;panels[active].hidden=false;instances[active].reset()};document.querySelector("#close").onclick=()=>{instances[active].reset();panels[active].hidden=!panels[active].hidden};window.qaReady=true;window.qaConfig=config;window.submits=0;document.querySelector("#legacy").onsubmit=e=>{e.preventDefault();window.submits++};</script></html>';
 exit;
});
