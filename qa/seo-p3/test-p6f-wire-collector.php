<?php
define('ABSPATH',__DIR__.'/');
foreach(['inventory-evidence.php','p4a-evidence-review.php','p4c-gsc-observation.php','p6b-strict-json.php','p6b-response.php','p6f-wire-collector.php'] as $f)require_once __DIR__.'/'.$f;
$n=0;function ck6f($ok,$name){global $n;if(!$ok)throw new RuntimeException($name);$n++;echo "PASS $name\n";}
$a=['id'=>71152,'url'=>'https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html','content_sha'=>str_repeat('a',64),'observed_at'=>time()];
$cfg=['site_url'=>'https://sangit.vn/','oauth_scope'=>'webmasters.readonly','auth_state'=>'ok','expires_at'=>time()+3600,'access_token'=>'qa-wire-synthetic-only'];
function c6f($a,$cfg,$mode='ok',$wrong=false){return AISEOS_SEO_P6F_Wire_Collector::collect($a,$cfg,$mode,$wrong);}
ck6f(c6f($a,$cfg)['reason']==='qa_scope','default OFF');
define('AISEOS_P6_SYNTHETIC_QA',true);define('AISEOS_WIRE_SYNTHETIC_QA',true);define('AISEOS_WIRE_QA_ROOT',$argv[1]);
foreach(['site_url'=>'https://other.example/','oauth_scope'=>'other','auth_state'=>'reconnect','expires_at'=>time()+10,'access_token'=>'not-a-fixture-token','refresh_token'=>'not-permitted'] as $k=>$v){
    $bad=$cfg;$bad[$k]=$v;ck6f(c6f($a,$bad)['reason']==='fixture_credential_boundary','deny config '.$k);
}
$bad=$a;$bad['observed_at']=time()-901;ck6f(c6f($bad,$cfg)['reason']==='article_binding','stale observation');
$bad=$a;$bad['id']=1;ck6f(c6f($bad,$cfg)['reason']==='article_binding','wrong pilot');
$r=c6f($a,$cfg);
ck6f($r['status']==='observed'&&$r['matched_rows']===1&&$r['positive_rows']===1&&$r['days']===28,'actual TLS plus P6B parser');
ck6f($r['provenance']==='local_tls_synthetic_receipt_only'&&$r['synthetic']===true&&$r['live_eligible']===false&&$r['producer_authenticated']===false&&$r['execution_allowed']===false&&$r['decision']==='NO_OP','no promotion');
ck6f(preg_match('/^[a-f0-9]{64}$/D',$r['request_sha'])&&preg_match('/^[a-f0-9]{64}$/D',$r['response_sha']),'exact wire receipt digests');
ck6f(strpos(json_encode($r),'QA-PRIVATE-QUERY')===false&&strpos(json_encode($r),'qa-wire-synthetic-only')===false&&!isset($r['body']),'redacted');
foreach(['redirect'=>'http_status','oversize'=>'body_cap','truncated'=>'wire_failed','gzip'=>'unsupported_headers','missing_length'=>'length_or_mime','unauthorized'=>'http_status','slow'=>'wire_failed','foreign'=>'response_unverified','duplicate'=>'response_unverified'] as $mode=>$reason)
    ck6f(c6f($a,$cfg,$mode)['reason']===$reason,'deny '.$mode);
$r=c6f($a,$cfg,'empty');ck6f($r['status']==='observed'&&$r['matched_rows']===0&&$r['need_verified']===false&&$r['coverage_complete']===false,'empty not absence');
ck6f(c6f($a,$cfg,'ok',true)['reason']==='wire_failed','wrong CA');
ck6f(c6f($a,$cfg,'https://example.invalid')['reason']==='qa_scope','no arbitrary URL');
echo "P6F WIRE COLLECTOR QA $n/$n\n";
