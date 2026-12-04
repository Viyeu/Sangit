<?php
require __DIR__.'/test-p4c-gsc.php';
require __DIR__.'/p6b-strict-json.php';
require __DIR__.'/p6b-response.php';
require __DIR__.'/p6d-producer.php';
$base=$n;
$req=json_encode(['startDate'=>'2026-11-03','endDate'=>'2026-11-30','dimensions'=>['query','page'],'type'=>'web','dataState'=>'final','aggregationType'=>'auto','rowLimit'=>1000,'startRow'=>0,'dimensionFilterGroups'=>[['groupType'=>'and','filters'=>[['dimension'=>'page','operator'=>'equals','expression'=>$a['url']]]]]],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
$raw=json_encode(['responseAggregationType'=>'byPage','rows'=>[['keys'=>['QA-PRIVATE-QUERY',$a['url']],'clicks'=>1,'impressions'=>10,'ctr'=>0.1,'position'=>4]]],JSON_PRETTY_PRINT);
$receipt=['schema'=>'sangit-gsc-qa-receipt/1','synthetic'=>true,'transport'=>'fixture_only','property'=>'https://sangit.vn/','endpoint'=>'https://searchconsole.googleapis.com/webmasters/v3/sites/https%3A%2F%2Fsangit.vn%2F/searchAnalytics/query','method'=>'POST','article_id'=>71152,'article_content_sha'=>$a['content_sha'],'started_at'=>$now,'collected_at'=>$now,'http_status'=>200,'content_type'=>'application/json','redirect_count'=>0,'complete'=>true,'request_bytes'=>strlen($req),'response_bytes'=>strlen($raw),'request_sha'=>hash('sha256',$req),'response_sha'=>hash('sha256',$raw)];
$pair=sodium_crypto_sign_keypair();$secret=sodium_crypto_sign_secretkey($pair);
$key=['environment'=>'qa','producer'=>'sangit-p6c-fixture','producer_version'=>'0.1.0','public_key'=>sodium_crypto_sign_publickey($pair),'revoked'=>false,'not_before'=>$now-3600,'not_after'=>$now+3600];
$registry=['qa-test'=>$key];
$m=['schema'=>'sangit-gsc-signed-qa/1','environment'=>'qa','algorithm'=>'Ed25519','producer'=>'sangit-p6c-fixture','producer_version'=>'0.1.0','key_id'=>'qa-test','collection_id'=>'qa-'.str_repeat('1',32),'issued_at'=>$now,'expires_at'=>$now+300,'article_id'=>71152,'article_url'=>$a['url'],'article_content_sha'=>$a['content_sha'],'article_observed_at'=>$a['observed_at'],'receipt'=>$receipt];
function signed6d($m,$ledger=null,$overrides=[]){
    global $now,$a,$registry,$secret,$req,$raw;
    $b=json_encode($m,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
    $sig=sodium_crypto_sign_detached("SangIT/P6D/QA/v1\n".$b,$secret);
    return AISEOS_SEO_P6D_Producer::inspect($overrides['now']??$now,$overrides['article']??$a,$overrides['registry']??$registry,$ledger??new AISEOS_SEO_P6D_Replay_Ledger(),$overrides['manifest']??$b,$overrides['signature']??$sig,$overrides['request']??$req,$overrides['response']??$raw);
}
ck(signed6d($m)['reason']==='qa_only','default OFF');
define('AISEOS_P6_SYNTHETIC_QA',true);
$ledger=new AISEOS_SEO_P6D_Replay_Ledger();
$r=signed6d($m,$ledger);
ck($r['status']==='observed'&&$r['qa_signature_verified']===true&&$r['positive_rows']===1,'valid signed fixture');
ck($r['synthetic']===true&&$r['producer_authenticated']===false&&$r['live_eligible']===false&&$r['persistent_replay_verified']===false&&$r['execution_allowed']===false&&$r['decision']==='NO_OP','no live or execution clearance');
ck(strpos(json_encode($r),'QA-PRIVATE-QUERY')===false&&!isset($r['sample'])&&!isset($r['receipt']),'redacted output');
ck(signed6d($m,$ledger)['reason']==='replay_or_capacity','same ID replay denied');
$b=$m;$b['collection_id']='qa-'.str_repeat('2',32);ck(signed6d($b,$ledger)['reason']==='replay_or_capacity','same receipt new ID denied');
ck(signed6d($m)['status']==='observed','fresh ledger not persistent replay protection');
foreach(['schema'=>'other','environment'=>'live','algorithm'=>'RSA','producer'=>'other','producer_version'=>'1.0.0','key_id'=>'live-key','collection_id'=>'wrong','article_id'=>1,'article_url'=>'https://other.example/','article_content_sha'=>str_repeat('b',64),'article_observed_at'=>$now-1,'extra'=>true] as $k=>$v){
    $b=$m;$b[$k]=$v;ck(signed6d($b)['reason']==='manifest_contract','manifest rejects '.$k);
}
foreach([['issued_at'=>$now+1],['issued_at'=>$now-1],['expires_at'=>$now],['expires_at'=>$now+901],['issued_at'=>(string)$now]] as $v)
    ck(signed6d(array_replace($m,$v))['reason']==='manifest_time','invalid manifest time');
ck(signed6d($m,null,['now'=>$now+300])['reason']==='manifest_time','expired at boundary');
foreach(['revoked'=>true,'environment'=>'live','producer'=>'other','producer_version'=>'9','public_key'=>'bad','not_before'=>$now+1,'not_after'=>$now+299] as $k=>$v)
    ck(signed6d($m,null,['registry'=>['qa-test'=>array_replace($key,[$k=>$v])]])['reason']==='key_untrusted','key rejects '.$k);
ck(signed6d($m,null,['registry'=>[]])['reason']==='key_untrusted','unknown key');
$b=$m;$b['key_id']='qa-next';$rot=$registry;$rot['qa-next']=$key;
$b['collection_id']='qa-'.str_repeat('3',32);
ck(signed6d($b,$ledger,['registry'=>$rot])['reason']==='replay_or_capacity','key ID rotation cannot replay receipt');
$bytes=json_encode($m,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
ck(signed6d($m,null,['signature'=>sodium_crypto_sign_detached("SangIT/P5D/QA/v1\n".$bytes,$secret)])['reason']==='signature_invalid','cross-domain signature rejected');
ck(signed6d($m,null,['signature'=>str_repeat("\0",64)])['reason']==='signature_invalid','wrong signature');
ck(signed6d($m,null,['signature'=>'short'])['reason']==='size_bound','signature size');
ck(signed6d($m,null,['manifest'=>$bytes."\n"])['reason']==='manifest_encoding','canonical manifest required');
ck(signed6d($m,null,['manifest'=>substr($bytes,0,-1).',"environment":"qa"}'])['reason']==='verification_failed','duplicate manifest key rejected');
ck(signed6d($m,null,['manifest'=>str_repeat('x',8193)])['reason']==='size_bound','manifest cap');
ck(signed6d($m,null,['response'=>$raw."\n"])['reason']==='receipt_invalid','response tamper rejected');
ck(signed6d($m,null,['request'=>$req.' '])['reason']==='receipt_invalid','request tamper rejected');
$b=$m;$b['receipt']['synthetic']=false;ck(signed6d($b)['reason']==='receipt_invalid','no live receipt promotion');
$b=$m;$b['receipt']['complete']=false;ck(signed6d($b)['reason']==='receipt_invalid','incomplete receipt rejected');
$retry=new AISEOS_SEO_P6D_Replay_Ledger();ck(signed6d($m,$retry,['response'=>'{}'])['reason']==='receipt_invalid'&&signed6d($m,$retry)['status']==='observed','invalid artifact does not consume valid ID');
$full=new AISEOS_SEO_P6D_Replay_Ledger();$all=true;
for($i=0;$i<64;$i++)$all=$full->admit('qa-'.str_pad(dechex($i),32,'0',STR_PAD_LEFT),hash('sha256',(string)$i))&&$all;
ck($all&&!$full->admit('qa-'.str_repeat('f',32),hash('sha256','overflow')),'capacity fails closed without eviction');
ck(!(new AISEOS_SEO_P6D_Replay_Ledger())->admit('wrong',hash('sha256','x')),'ledger ID guard');
sodium_memzero($secret);
echo 'P6D PRODUCER QA '.($n-$base).'/'.($n-$base)."\n";
