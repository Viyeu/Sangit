<?php
require __DIR__.'/test-p4c-gsc.php';
require __DIR__.'/p6a-collector.php';
$base=$n;$calls=0;$last=null;
$body=json_encode(['responseAggregationType'=>'byPage','rows'=>[
    ['keys'=>['QA-PRIVATE-QUERY',$a['url']],'clicks'=>5,'impressions'=>100,'ctr'=>0.05,'position'=>4.2],
    ['keys'=>['zero',$a['url']],'clicks'=>0,'impressions'=>0]
]],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
function collect6($article,$body,$overrides=[]){
    global $now,$calls,$last;
    return AISEOS_SEO_P6A_Collector::collect($now,$article,static function($req)use($body,$overrides,&$calls,&$last){
        $calls++;$last=$req;
        return array_replace(['synthetic'=>true,'request_sha'=>$req['request_sha'],'http_status'=>200,
            'content_type'=>'application/json','redirect_count'=>0,'body'=>$body],$overrides);
    });
}
ck(collect6($a,$body)['reason']==='qa_only'&&$calls===0,'default disabled');
define('AISEOS_P6_SYNTHETIC_QA',true);
$r=collect6($a,$body);$q=json_decode($last['body'],true);
ck($r['status']==='observed'&&$r['matched_rows']===2&&$r['positive_rows']===1&&$r['zero_rows']===1,'valid fixture observation');
ck($calls===1&&$last['method']==='POST'&&$last['redirects']===0&&$last['timeout_seconds']===15&&$last['max_response_bytes']===1048576,'one bounded request contract');
ck($last['url']==='https://searchconsole.googleapis.com/webmasters/v3/sites/https%3A%2F%2Fsangit.vn%2F/searchAnalytics/query','fixed endpoint');
ck($q['startDate']==='2026-11-03'&&$q['endDate']==='2026-11-30'&&$r['days']===28,'Pacific date window');
ck($q['dimensions']===['query','page']&&$q['type']==='web'&&$q['dataState']==='final'&&$q['aggregationType']==='auto'&&$q['rowLimit']===1000&&$q['startRow']===0,'fixed query shape');
ck($q['dimensionFilterGroups']===[['groupType'=>'and','filters'=>[['dimension'=>'page','operator'=>'equals','expression'=>$a['url']]]]],'exact pilot URL filter');
ck($r['request_sha']===hash('sha256',$last['body'])&&$r['response_sha']===hash('sha256',$body),'byte digests');
ck($r['synthetic']===true&&$r['live_eligible']===false&&$r['producer_authenticated']===false&&$r['execution_allowed']===false&&$r['decision']==='NO_OP'&&$r['coverage_complete']===false,'no promotion or execution');
ck(strpos(json_encode($r),'QA-PRIVATE-QUERY')===false&&!isset($r['sample'],$r['rows'],$r['body']),'no raw query or response returned');
$bad=$a;$bad['id']=71211;$before=$calls;
ck(collect6($bad,$body)['reason']==='pilot_scope'&&$calls===$before,'scope rejection before transport');
$bad=$a;$bad['observed_at']=$now-901;
ck(collect6($bad,$body)['reason']==='article_binding'&&$calls===$before,'stale article rejected before transport');
foreach(['synthetic'=>false,'request_sha'=>str_repeat('0',64),'redirect_count'=>1,'http_status'=>'200','extra'=>'unexpected'] as $k=>$v)
    ck(collect6($a,$body,[$k=>$v])['reason']==='fixture_receipt','reject receipt '.$k);
foreach([401=>'auth_denied',403=>'auth_denied',429=>'rate_limited',503=>'provider_unavailable',302=>'http_rejected'] as $code=>$reason){
    $before=$calls;ck(collect6($a,$body,['http_status'=>$code])['reason']===$reason&&$calls===$before+1,'no retry '.$code);
}
ck(collect6($a,$body,['content_type'=>'text/html'])['reason']==='response_bound','wrong MIME');
ck(collect6($a,str_repeat('x',1048577))['reason']==='response_bound','oversized response');
ck(collect6($a,'')['reason']==='response_bound','empty bytes rejected');
ck(collect6($a,'{"responseAggregationType":"byPage","rows":null}')['reason']==='response_contract','null rows denied');
ck(collect6($a,'{"responseAggregationType":"byPage","rows":{}}')['reason']==='response_contract','object rows denied');
ck(collect6($a,'{"responseAggregationType":"byProperty","responseAggregationType":"byPage"}')['reason']==='fixture_encoding','duplicate JSON key denied');
ck(collect6($a,'{"responseAggregationType":"byProperty"}')['reason']==='response_contract','wrong aggregation');
ck(collect6($a,'{')['status']==='blocked','malformed JSON');
ck(collect6($a,'{"responseAggregationType":"byPage"}')['reason']==='no_matching_rows_not_absence','omitted rows not absence');
ck(collect6($a,'{"responseAggregationType":"byPage","rows":[]}')['reason']==='no_matching_rows_not_absence','empty rows not absence');
$d=json_decode($body,true);$d['rows'][0]['keys'][1]='https://sangit.vn/other.html';
function compact6($d){return json_encode($d,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);}
ck(collect6($a,compact6($d))['reason']==='foreign_or_invalid_row','foreign page');
$d=json_decode($body,true);$d['rows'][]=$d['rows'][0];
ck(collect6($a,compact6($d))['reason']==='observation_contract','duplicate query page');
$d=json_decode($body,true);$d['rows'][0]['clicks']=101;
ck(collect6($a,compact6($d))['reason']==='observation_contract','invalid click counts');
$d=json_decode($body,true);$d['rows'][0]['ctr']=1.1;
ck(collect6($a,compact6($d))['reason']==='row_metric_shape','invalid CTR');
$d=json_decode($body,true);$d['rows'][0]['unknown']=1;
ck(collect6($a,compact6($d))['reason']==='row_contract','unknown row field');
$d=['responseAggregationType'=>'byPage','rows'=>[]];
for($i=0;$i<1001;$i++)$d['rows'][]=['keys'=>['query'.$i,$a['url']],'impressions'=>1,'clicks'=>0];
ck(collect6($a,compact6($d))['reason']==='observation_contract','row cap exceeded');
array_pop($d['rows']);$r=collect6($a,compact6($d));
ck($r['status']==='observed'&&$r['matched_rows']===1000&&$r['row_limit_reached']===true&&$r['coverage_complete']===false,'cap is never full coverage');
$r=AISEOS_SEO_P6A_Collector::collect($now,$a,static function(){throw new RuntimeException('QA-PRIVATE-ERROR');});
ck($r['reason']==='fixture_failed'&&strpos(json_encode($r),'QA-PRIVATE-ERROR')===false,'exception sanitized');
echo 'P6A COLLECTOR QA '.($n-$base).'/'.($n-$base)."\n";
