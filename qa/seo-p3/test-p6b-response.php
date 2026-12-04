<?php
require __DIR__.'/test-p4c-gsc.php';
require __DIR__.'/p6b-strict-json.php';
require __DIR__.'/p6b-response.php';
$base=$n;
$q=['startDate'=>'2026-11-03','endDate'=>'2026-11-30','dimensions'=>['query','page'],'type'=>'web','dataState'=>'final','aggregationType'=>'auto',
    'rowLimit'=>1000,'startRow'=>0,'dimensionFilterGroups'=>[['groupType'=>'and','filters'=>[['dimension'=>'page','operator'=>'equals','expression'=>$a['url']]]]]];
$req=json_encode($q,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
$rows=[['keys'=>['QA-PRIVATE-QUERY tiếng Việt "quote" \\ test',$a['url']],'clicks'=>5.0,'impressions'=>100.0,'ctr'=>0.05,'position'=>4.2],
    ['keys'=>['zero',$a['url']],'clicks'=>0,'impressions'=>0,'ctr'=>0,'position'=>0]];
$reply=['responseAggregationType'=>'byPage','rows'=>$rows];
$raw=json_encode($reply,JSON_PRETTY_PRINT|JSON_PRESERVE_ZERO_FRACTION)."\n";
function p6b($request,$response,$article,$overrides=[]){
    global $now;
    $receipt=array_replace(['schema'=>'sangit-gsc-qa-receipt/1','synthetic'=>true,'transport'=>'fixture_only','property'=>'https://sangit.vn/',
        'endpoint'=>'https://searchconsole.googleapis.com/webmasters/v3/sites/https%3A%2F%2Fsangit.vn%2F/searchAnalytics/query','method'=>'POST',
        'article_id'=>71152,'article_content_sha'=>$article['content_sha'],'started_at'=>$now,'collected_at'=>$now,
        'http_status'=>200,'content_type'=>'application/json; charset=UTF-8','redirect_count'=>0,'complete'=>true,
        'request_bytes'=>strlen($request),'response_bytes'=>strlen($response),'request_sha'=>hash('sha256',$request),'response_sha'=>hash('sha256',$response)],$overrides);
    return AISEOS_SEO_P6B_Response::inspect($now,$article,$receipt,$request,$response);
}
ck(p6b($req,$raw,$a)['reason']==='qa_only','default OFF');
define('AISEOS_P6_SYNTHETIC_QA',true);
$r=p6b($req,$raw,$a);
ck($r['status']==='observed'&&$r['matched_rows']===2&&$r['positive_rows']===1&&$r['zero_rows']===1,'formatted escaped unicode JSON accepted');
ck($r['response_sha']===hash('sha256',$raw)&&$r['request_sha']===hash('sha256',$req),'original exact byte digests');
ck($r['start']==='2026-11-03'&&$r['end']==='2026-11-30'&&$r['days']===28,'Pacific dates');
ck($r['synthetic']===true&&$r['live_eligible']===false&&$r['producer_authenticated']===false&&$r['coverage_complete']===false&&$r['decision']==='NO_OP'&&$r['execution_allowed']===false,'no promotion or execution');
ck(strpos(json_encode($r),'QA-PRIVATE-QUERY')===false&&!isset($r['sample'])&&!isset($r['rows'])&&!isset($r['body']),'redacted output');
$compact=json_encode($reply,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
$x=p6b($req,$compact,$a);
ck($x['status']==='observed'&&$x['response_sha']!==$r['response_sha'],'format changes bytes but not observation');
foreach(['schema'=>'other','synthetic'=>false,'transport'=>'live','property'=>'https://other.example/','endpoint'=>'https://other.example/','method'=>'GET','article_id'=>1,'article_content_sha'=>str_repeat('b',64),'redirect_count'=>1,'complete'=>false,'request_bytes'=>0,'response_bytes'=>1,'request_sha'=>str_repeat('0',64),'response_sha'=>str_repeat('0',64),'http_status'=>'200','extra'=>true] as $k=>$v)
    ck(p6b($req,$raw,$a,[$k=>$v])['reason']==='receipt_contract','receipt rejects '.$k);
foreach([['started_at'=>$now+1],['collected_at'=>$now+1],['started_at'=>$now-16],['started_at'=>$now-86401,'collected_at'=>$now-86401],['started_at'=>(string)$now]] as $v)
    ck(p6b($req,$raw,$a,$v)['reason']==='receipt_time','invalid receipt timing '.json_encode($v));
foreach([401,403,429,500,302] as $code)ck(p6b($req,$raw,$a,['http_status'=>$code])['reason']==='http_rejected','reject HTTP '.$code);
foreach(['application/json','Application/JSON; charset="utf-8"'] as $mime)ck(p6b($req,$raw,$a,['content_type'=>$mime])['status']==='observed','valid MIME '.$mime);
foreach(['text/html','application/json; charset=latin1','application/json; extra=1',"application/json\n"] as $mime)ck(p6b($req,$raw,$a,['content_type'=>$mime])['reason']==='mime','invalid MIME');
ck(p6b($req.' ',$raw,$a)['reason']==='request_contract','request bytes fixed');
foreach(['dataState'=>'all','rowLimit'=>1001,'startRow'=>1,'type'=>'image','endDate'=>'2026-12-01'] as $k=>$v){
    $b=$q;$b[$k]=$v;ck(p6b(json_encode($b,JSON_UNESCAPED_SLASHES),$raw,$a)['reason']==='request_contract','request rejects '.$k);
}
ck(p6b($req,str_repeat('x',1048577),$a)['reason']==='byte_bound','response cap');
ck(p6b(str_repeat('x',8193),$raw,$a)['reason']==='byte_bound','request cap');
ck(p6b($req,'',$a)['reason']==='byte_bound','empty bytes');
foreach(['{"responseAggregationType":"byPage","rows":null}','{"responseAggregationType":"byPage","rows":{}}','{"responseAggregationType":"auto"}','{"error":{"code":403}}','{"responseAggregationType":"byPage","metadata":{"first_incomplete_date":"2026-11-30"}}','[]'] as $v)
    ck(p6b($req,$v,$a)['reason']==='response_contract','unsupported response '.substr($v,0,40));
foreach(['{"responseAggregationType":"byPage","responseAggregationType":"byPage"}','{"responseAggregationType":"byPage","\u0072ows":[],"rows":[]}',
    '{"responseAggregationType":"byPage","rows":[{"keys":[],"clicks":0,"\u0063licks":0}]}','{"responseAggregationType":"byPage"',"{\"x\":\"\xff\"}",'{"responseAggregationType":"byPage"} garbage'] as $v)
    ck(p6b($req,$v,$a)['reason']==='json_or_validation_failed','ambiguous or malformed JSON');
foreach(['{"responseAggregationType":"byPage"}','{"responseAggregationType":"byPage","rows":[]}'] as $v)
    ck(p6b($req,$v,$a)['reason']==='no_matching_rows_not_absence','empty data not absence');
foreach(['clicks'=>101,'impressions'=>1.5,'ctr'=>1.01,'position'=>-1,'keys'=>['x','https://other.example/']] as $k=>$v){
    $b=$reply;$b['rows'][0][$k]=$v;ck(p6b($req,json_encode($b),$a)['status']==='blocked','row rejects '.$k);
}
$b=$reply;unset($b['rows'][0]['ctr']);ck(p6b($req,json_encode($b),$a)['reason']==='row_contract','required metric');
$b=$reply;$b['rows'][]=$b['rows'][0];ck(p6b($req,json_encode($b),$a)['reason']==='observation_contract','duplicate query/page');
$b=$a;$b['id']=71211;ck(p6b($req,$raw,$b)['reason']==='pilot_scope','wrong pilot');
$b=$a;$b['observed_at']=$now-901;ck(p6b($req,$raw,$b)['reason']==='receipt_time','stale article before collection');
$b=['responseAggregationType'=>'byPage','rows'=>[]];
for($i=0;$i<1001;$i++)$b['rows'][]=['keys'=>['query'.$i,$a['url']],'clicks'=>0,'impressions'=>1,'ctr'=>0,'position'=>1];
ck(p6b($req,json_encode($b),$a)['reason']==='response_contract','row cap exceeded');
array_pop($b['rows']);$x=p6b($req,json_encode($b),$a);
ck($x['status']==='observed'&&$x['matched_rows']===1000&&$x['row_limit_reached']===true&&$x['coverage_complete']===false,'cap not complete');
function jsonReject6b($v){try{AISEOS_SEO_P6B_JSON::decode($v,1048576);return false;}catch(Throwable $e){return true;}}
ck(jsonReject6b('{"a":{"b":1,"\u0062":2}}'),'nested decoded duplicate');
ck(jsonReject6b('{"a":1,"a":2}'),'duplicate root key');
ck(!jsonReject6b('{"a":{"b":1},"c":{"b":2}}'),'same key separate objects');
ck(jsonReject6b(str_repeat('[',16).'0'.str_repeat(']',16)),'depth cap');
ck(jsonReject6b('['.str_repeat('0,',30000).'0]'),'node cap');
ck(!jsonReject6b('{"a":"braces } [ , : and escaped \\" string","b":-1.2e+3}'),'valid escaped string and exponent');
echo 'P6B RESPONSE QA '.($n-$base).'/'.($n-$base)."\n";
