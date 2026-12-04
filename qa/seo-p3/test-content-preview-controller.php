<?php
define('ABSPATH',__DIR__);
$GLOBALS['logged']=true;$GLOBALS['cap']=true;$GLOBALS['nonce']=1;$GLOBALS['calls']=0;
function is_user_logged_in(){return $GLOBALS['logged'];}
function current_user_can($cap){return $cap==='manage_options'&&$GLOBALS['cap'];}
function wp_verify_nonce($nonce,$action){return $nonce==='valid'&&$action==='aiseos_content_preview'?$GLOBALS['nonce']:false;}
require __DIR__.'/content-preview-controller.php';
function check($ok,$name){if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
function run($method='POST',$body=null){return AISEOS_SEO_Content_Preview_Controller::dispatch($method,$body??['action'=>'aiseos_content_preview','_wpnonce'=>'valid']);}
check(run()['http']===503,'missing dependency');
if (true) { class AISEOS_SEO_Content_Pilot_Preview {
    public static $mode='ok';
    public static function observe(): array {
        ++$GLOBALS['calls'];
        if(self::$mode==='throw')throw new RuntimeException('secret');
        if(self::$mode==='blocked')return ['status'=>'blocked','reason'=>'secret'];
        $rows=[];
        foreach([70380,70383,70426,70869,71080,71152,71211,71249,71294,71561,71604,71801] as $id)
            $rows[]=['id'=>$id,'readiness_score'=>77,'facts_verified'=>false,'duplicate_intent_verified'=>false,'need_verified'=>false,'decision'=>['action'=>'NO_OP','execution_allowed'=>false],'raw'=>'<script>secret</script>'];
        $r=['status'=>'preview','scope'=>'server_fixed_pilot_observation_only','read_only'=>true,'execution_allowed'=>false,'duplicate_scope_complete'=>false,'facts_verified'=>false,'attempted'=>12,'observed'=>12,'rows'=>$rows,'private_ids'=>[999]];
        if(self::$mode==='clearance')$r['execution_allowed']=true;
        if(self::$mode==='duplicate')$r['rows'][1]=$r['rows'][0];
        if(self::$mode==='action')$r['rows'][0]['decision']['action']='NEW_DRAFT_PREVIEW';
        if(self::$mode==='foreign')$r['rows'][0]['id']=999;
        if(self::$mode==='facts')$r['rows'][0]['facts_verified']=true;
        return $r;
    }
} }
check(run('GET')['http']===405,'GET denied');
$GLOBALS['logged']=false;check(run()['http']===403,'anonymous denied');$GLOBALS['logged']=true;
$GLOBALS['cap']=false;check(run()['http']===403,'capability denied');$GLOBALS['cap']=true;
check(run('POST',['action'=>'aiseos_content_preview','_wpnonce'=>['valid']])['http']===400,'array nonce denied');
check(run('POST',['action'=>'aiseos_content_preview','_wpnonce'=>'valid','manifest'=>[]])['http']===400,'client manifest denied');
check(run('POST',['action'=>'aiseos_content_preview','_wpnonce'=>'bad'])['http']===403,'wrong nonce denied');
check($GLOBALS['calls']===0,'no observation before auth');
$r=run();check($r['http']===200&&count($r['data']['rows'])===12,'valid fixed preview');
check(strpos(json_encode($r),'secret')===false&&!isset($r['data']['private_ids']),'strict data redaction');
$GLOBALS['nonce']=2;check(run()['http']===200,'previous nonce tick accepted');
foreach(['blocked','clearance','duplicate','action','foreign','facts','throw'] as $mode){
    AISEOS_SEO_Content_Pilot_Preview::$mode=$mode;$bad=run();check($bad['http']>=400&&$bad['data']['execution_allowed']===false&&strpos(json_encode($bad),'secret')===false,'fail closed '.$mode);
}
$html=AISEOS_SEO_Content_Preview_Presentation::render($r['data']);
check(substr_count($html,'<li>')===12&&strpos($html,'<script')===false&&strpos($html,'<button')===false,'safe single column summary');
echo "P3C synthetic QA complete\n";
