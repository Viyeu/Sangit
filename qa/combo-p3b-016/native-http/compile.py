"""Render-only compile for disposable P3B native HTTP QA. Never deploy output."""
from pathlib import Path
from hashlib import sha256
import sys
src,out=map(Path,sys.argv[1:])
raw=src.read_bytes()
assert sha256(raw).hexdigest()=="e0ded3cb220d25a9abb0f1d9db858c69153bb430b7e043f8e2a393d50b5b9a2d"
s=raw.decode()
def section(a,b):
    assert s.count(a)==s.count(b)==1 and s.index(a)<s.index(b)
    return s[s.index(a):s.index(b)]
footer="add_action( 'wp_footer', static function () {"
assert s.count(footer)==1 and s.endswith("}, 40 );\n")
guard="""<?php
if (!defined('ABSPATH') || !defined('DB_NAME') || DB_NAME !== 'sangit_combo_qa' || !defined('WP_HOME') || WP_HOME !== 'http://combo-qa.invalid' || wp_get_environment_type() !== 'local' || getenv('GITHUB_ACTIONS') !== 'true' || getenv('RUNNER_ENVIRONMENT') !== 'github-hosted') return;
"""
r=guard+section('function sangit_qo_eligible( $product ) {','/** Air conditioners default')+section('function sangit_qo_vietqr_available() {','/** Loop button:')+s[s.index(footer):]
def patch(a,b):
    global r
    assert r.count(a)==1,a
    r=r.replace(a,b)
patch("if ( is_admin() || ! function_exists( 'WC' )", "if ( ! sangit_p3b_qa_can_render() || ! function_exists( 'WC' )")
patch('<fieldset class="qo-pay">','<?php echo sangit_p3b_qa_host(); ?>\n\t\t<fieldset class="qo-pay">')
patch('var opener=null;', '''var opener=null;
var comboApi=null,comboLoading=null,comboRev=0;
function comboClose(){comboRev++;if(comboApi)comboApi.close()}
function comboSync(){if(comboApi)comboApi.sync(qty,F('install').checked)}
function comboOpen(){
  comboClose();
  var tag=document.getElementById('sangit-p3b-config'),host=sheet.querySelector('[data-combo-host]');
  if(!tag||!host)return;
  var cfg;try{cfg=JSON.parse(tag.textContent)}catch(e){return}
  var rev=comboRev;
  if(!comboLoading&&!comboApi){
    comboLoading=import(cfg.moduleUrl).then(function(m){
      comboApi=m.createAdminLifecycle({enabled:true,sheet:sheet,host:host,config:cfg.endpoint});
      return comboApi
    }).catch(function(){return null}).finally(function(){comboLoading=null})
  }
  Promise.resolve(comboApi||comboLoading).then(function(api){
    if(!api||rev!==comboRev||sheet.hidden)return;
    api.open(cur.id,qty,F('install').checked,F('state').value===cfg.area&&cfg.area==='DLK')
  }).catch(function(){comboClose()})
}''')
patch("timer=setTimeout(quote,250)}","timer=setTimeout(quote,250);comboSync()}")
patch("quote();track('InitiateCheckout'","quote();comboOpen();track('InitiateCheckout'")
patch("function close(){if(!sheet||sheet.hidden)return;sheet.hidden=true;","function close(){if(!sheet||sheet.hidden)return;comboClose();sheet.hidden=true;")
patch("if(e.target.name==='state')quote();if(e.target.name==='payment')payHint()","if(e.target.name==='state'){comboClose();quote()}if(e.target.name==='install')comboSync();if(e.target.name==='address')comboClose();if(e.target.name==='payment')payHint()")
patch("document.addEventListener('submit',function(e){if(!sheet||e.target!==form)return;e.preventDefault();","document.addEventListener('input',function(e){if(sheet&&!sheet.hidden&&form.contains(e.target)&&e.target.name==='address')comboClose()});\ndocument.addEventListener('submit',function(e){if(!sheet||e.target!==form)return;e.preventDefault();if(comboApi&&comboApi.blocksSubmit())return;")
for forbidden in ('wc_create_order','sangit_qo_ajax_place','sangit_qo_ajax_quote','wp_ajax_','->save(','->payment_complete(','update_post_meta','$wpdb','wc_reduce_stock_levels','require_once','include_once','eval('):
    assert forbidden not in r,forbidden
assert r.count('add_action(')==1
assert not out.exists()
out.write_bytes(r.encode())
print('PASS source SHA and render-only compile; no actual order handlers')
print('render SHA256',sha256(r.encode()).hexdigest())
