<?php
defined('ABSPATH') || exit;
function p6e_qa_init(string $root): void {
    if(PHP_SAPI!=='cli'||!defined('AISEOS_P6E_STORAGE_QA')||AISEOS_P6E_STORAGE_QA!==true||
        !preg_match('~^/tmp/p6e-ledger-[A-Za-z0-9]{8}$~D',$root)||realpath($root)!==$root||
        (fileperms($root)&07777)!==0700||count(scandir($root))!==2)throw new RuntimeException('fixture root');
    $old=umask(0077);
    try{
        $db=new SQLite3($root.'/replay.sqlite');
        $db->enableExceptions(true);
        $db->exec('PRAGMA journal_mode=DELETE');
        $db->exec('PRAGMA synchronous=FULL');
        $db->exec('CREATE TABLE qa_receipts(collection_id TEXT PRIMARY KEY NOT NULL,digest TEXT UNIQUE NOT NULL,article_sha TEXT NOT NULL,collected_at INTEGER NOT NULL,expires_at INTEGER NOT NULL,matched INTEGER NOT NULL,positive INTEGER NOT NULL,zero_rows INTEGER NOT NULL)');
        $db->close();
        chmod($root.'/replay.sqlite',0600);
    }finally{umask($old);}
}
function p6e_qa_bundle(int $now,array $a,string $id,array $rows): array {
    if(PHP_SAPI!=='cli'||!defined('AISEOS_P6_SYNTHETIC_QA')||AISEOS_P6_SYNTHETIC_QA!==true)throw new RuntimeException('qa only');
    $day=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('America/Los_Angeles'))->setTime(0,0)->modify('-3 days');
    $req=json_encode(['startDate'=>$day->modify('-27 days')->format('Y-m-d'),'endDate'=>$day->format('Y-m-d'),'dimensions'=>['query','page'],'type'=>'web','dataState'=>'final','aggregationType'=>'auto','rowLimit'=>1000,'startRow'=>0,'dimensionFilterGroups'=>[['groupType'=>'and','filters'=>[['dimension'=>'page','operator'=>'equals','expression'=>$a['url']]]]]],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
    $raw=json_encode(['responseAggregationType'=>'byPage','rows'=>$rows],JSON_PRETTY_PRINT);
    $receipt=['schema'=>'sangit-gsc-qa-receipt/1','synthetic'=>true,'transport'=>'fixture_only','property'=>'https://sangit.vn/','endpoint'=>'https://searchconsole.googleapis.com/webmasters/v3/sites/https%3A%2F%2Fsangit.vn%2F/searchAnalytics/query','method'=>'POST','article_id'=>71152,'article_content_sha'=>$a['content_sha'],'started_at'=>$now,'collected_at'=>$now,'http_status'=>200,'content_type'=>'application/json','redirect_count'=>0,'complete'=>true,'request_bytes'=>strlen($req),'response_bytes'=>strlen($raw),'request_sha'=>hash('sha256',$req),'response_sha'=>hash('sha256',$raw)];
    $pair=sodium_crypto_sign_keypair();$secret=sodium_crypto_sign_secretkey($pair);
    $registry=['qa-test'=>['environment'=>'qa','producer'=>'sangit-p6c-fixture','producer_version'=>'0.1.0','public_key'=>sodium_crypto_sign_publickey($pair),'revoked'=>false,'not_before'=>$now-3600,'not_after'=>$now+3600]];
    $manifest=json_encode(['schema'=>'sangit-gsc-signed-qa/1','environment'=>'qa','algorithm'=>'Ed25519','producer'=>'sangit-p6c-fixture','producer_version'=>'0.1.0','key_id'=>'qa-test','collection_id'=>$id,'issued_at'=>$now,'expires_at'=>$now+900,'article_id'=>71152,'article_url'=>$a['url'],'article_content_sha'=>$a['content_sha'],'article_observed_at'=>$a['observed_at'],'receipt'=>$receipt],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
    $sig=sodium_crypto_sign_detached("SangIT/P6D/QA/v1\n".$manifest,$secret);
    sodium_memzero($secret);sodium_memzero($pair);
    return [$registry,$manifest,$sig,$req,$raw];
}
