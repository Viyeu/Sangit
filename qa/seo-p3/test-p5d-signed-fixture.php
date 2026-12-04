<?php
// Only synthetic fixture data and ephemeral test key material; no provider access.
require __DIR__.'/test-p5b-gsc-fixture.php';
require __DIR__.'/p5d-signed-fixture.php';
$base=$n;
if(!function_exists('sodium_crypto_sign_keypair'))throw new RuntimeException('sodium required');
$pair=sodium_crypto_sign_keypair();
$secret=sodium_crypto_sign_secretkey($pair);
$public=sodium_crypto_sign_publickey($pair);
$qb=json_encode($q,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
$rb=json_encode($r,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
$m=['schema'=>'sangit-signed-gsc-fixture/1','environment'=>'qa','algorithm'=>'Ed25519','key_id'=>'qa-test-1','pilot_id'=>71152,'pilot_url'=>$a['url'],
 'snapshot'=>['schema'=>'sangit-gsc-fixture/1','producer'=>'qa_fixture_only','synthetic'=>true,'property'=>'https://sangit.vn/','collected_at'=>$now,'request_sha'=>hash('sha256',$qb),'response_sha'=>hash('sha256',$rb)]];
$registry=['qa-test-1'=>['environment'=>'qa','revoked'=>false,'public_key'=>$public,'not_before'=>$now-3600,'not_after'=>$now+3600]];
function signed_fixture($m,$registry,$request,$response,$article,$domain="SangIT/P5D/QA/v1\n"){
 global $now,$secret;
 $bytes=json_encode($m,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
 $sig=sodium_crypto_sign_detached($domain.$bytes,$secret);
 return AISEOS_SEO_P5_Signed_Fixture::inspect($now,$article,$registry,$bytes,$sig,$request,$response);
}
$x=signed_fixture($m,$registry,$qb,$rb,$a);
ck($x['status']==='observed'&&$x['qa_signature_verified']===true,'valid QA signature');
ck($x['live_eligible']===false&&$x['synthetic']===true&&$x['producer_authenticated']===false&&$x['decision']==='NO_OP','QA signature never live trust');
ck(!isset($x['sample'])&&strpos(json_encode($x),'QA-PRIVATE-QUERY')===false,'query sample not exposed');
foreach(['environment'=>'production','algorithm'=>'unknown','key_id'=>'qa-unknown','pilot_id'=>71211,'pilot_url'=>'https://sangit.vn/other.html','schema'=>'unknown'] as $k=>$v){
 $bad=$m;$bad[$k]=$v;
 ck(signed_fixture($bad,$registry,$qb,$rb,$a)['status']==='blocked','manifest rejected '.$k);
}
foreach(['revoked'=>true,'environment'=>'live','not_before'=>$now+1,'not_after'=>$now-1,'public_key'=>str_repeat('x',31)] as $k=>$v){
 $bad=$registry;$bad['qa-test-1'][$k]=$v;
 ck(signed_fixture($m,$bad,$qb,$rb,$a)['status']==='blocked','registry rejected '.$k);
}
ck(signed_fixture($m,[],$qb,$rb,$a)['reason']==='key_untrusted','missing trust root');
ck(signed_fixture($m,$registry,$qb,$rb,$a,"Other/domain\n")['reason']==='signature_invalid','domain separation');
ck(signed_fixture($m,$registry,$qb." ",$rb,$a)['status']==='blocked','request digest mismatch');
ck(signed_fixture($m,$registry,$qb,$rb." ",$a)['status']==='blocked','response digest mismatch');
$bad=$m;$bad['snapshot']['synthetic']=false;
ck(signed_fixture($bad,$registry,$qb,$rb,$a)['status']==='blocked','signed fixture cannot become live');
$bad=$m;$bad['snapshot']['collected_at']=$now-86401;
ck(signed_fixture($bad,$registry,$qb,$rb,$a)['status']==='blocked','stale snapshot');
$bytes=json_encode($m,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
$sig=sodium_crypto_sign_detached("SangIT/P5D/QA/v1\n".$bytes,$secret);
ck(AISEOS_SEO_P5_Signed_Fixture::inspect($now,$a,$registry,$bytes,str_repeat('x',64),$qb,$rb)['reason']==='signature_invalid','invalid signature');
ck(AISEOS_SEO_P5_Signed_Fixture::inspect($now,$a,$registry,$bytes,substr($sig,0,63),$qb,$rb)['status']==='blocked','truncated signature');
$changed=str_replace('qa-test-1','qa-test-2',$bytes);
$bad=$registry;$bad['qa-test-2']=$registry['qa-test-1'];
ck(AISEOS_SEO_P5_Signed_Fixture::inspect($now,$a,$bad,$changed,$sig,$qb,$rb)['reason']==='signature_invalid','changed signed manifest');
$duplicate='{"environment":"qa",'.substr($bytes,1);
$dupSig=sodium_crypto_sign_detached("SangIT/P5D/QA/v1\n".$duplicate,$secret);
ck(AISEOS_SEO_P5_Signed_Fixture::inspect($now,$a,$registry,$duplicate,$dupSig,$qb,$rb)['reason']==='manifest_encoding','duplicate manifest member');
echo 'P5D SIGNED FIXTURE QA '.($n-$base).'/'.($n-$base)."\n";
