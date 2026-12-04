<?php
require __DIR__.'/test-p4c-gsc.php';
require __DIR__.'/p5b-gsc-fixture.php';
$base=$n;
$q=['startDate'=>'2026-11-01','endDate'=>'2026-11-28','dimensions'=>['query','page'],'type'=>'web','dataState'=>'final','aggregationType'=>'auto','rowLimit'=>100,'startRow'=>0,'dimensionFilterGroups'=>[['groupType'=>'and','filters'=>[['dimension'=>'page','operator'=>'equals','expression'=>$a['url']]]]]];
$r=['responseAggregationType'=>'byPage','rows'=>[$s['rows'][0],$s['rows'][1]]];
function fixture($q,$r,$a,$overrides=[]){
 global $now;
 $qb=json_encode($q);$rb=json_encode($r);
 $m=array_replace(['schema'=>'sangit-gsc-fixture/1','producer'=>'qa_fixture_only','synthetic'=>true,'property'=>'https://sangit.vn/','collected_at'=>$now,'request_sha'=>hash('sha256',$qb),'response_sha'=>hash('sha256',$rb)],$overrides);
 return AISEOS_SEO_P5_GSC_Fixture::inspect($now,$a,$m,$qb,$rb);
}
$x=fixture($q,$r,$a);
ck($x['status']==='observed'&&$x['positive_rows']===1&&$x['matched_rows']===2,'synthetic positive observation');
ck($x['synthetic']===true&&$x['live_eligible']===false&&$x['producer_authenticated']===false&&$x['execution_allowed']===false&&$x['decision']==='NO_OP','no live eligibility or clearance');
ck(!isset($x['sample'])&&strpos(json_encode($x),'QA-PRIVATE-QUERY')===false,'no raw or hashed query sample');
foreach(['synthetic'=>false,'producer'=>'live','property'=>'https://other.example/','request_sha'=>str_repeat('0',64),'response_sha'=>str_repeat('0',64),'collected_at'=>$now-86401] as $key=>$value)
 ck(fixture($q,$r,$a,[$key=>$value])['status']==='blocked','manifest rejected '.$key);
foreach(['dimensions'=>['query'],'type'=>'image','dataState'=>'all','aggregationType'=>'byProperty','startRow'=>1,'rowLimit'=>5001,'dimensionFilterGroups'=>[],'endDate'=>'2026-12-03'] as $key=>$value){
 $bad=$q;$bad[$key]=$value;ck(fixture($bad,$r,$a)['status']==='blocked','request rejected '.$key);
}
$bad=$r;unset($bad['responseAggregationType']);ck(fixture($q,$bad,$a)['status']==='blocked','missing aggregation');
$bad=$r;$bad['responseAggregationType']='byProperty';ck(fixture($q,$bad,$a)['status']==='blocked','incorrect response aggregation');
$bad=$r;$bad['rows'][]=$s['rows'][2];ck(fixture($q,$bad,$a)['reason']==='foreign_page','foreign page blocked');
$bad=$r;$bad['rows'][]=$r['rows'][0];ck(fixture($q,$bad,$a)['status']==='blocked','duplicate pair blocked');
$bad=$r;$bad['rows'][0]['clicks']=101;ck(fixture($q,$bad,$a)['status']==='blocked','invalid metrics blocked');
$bad=$a;$bad['id']=71211;ck(fixture($q,$r,$bad)['reason']==='pilot_scope','fixed pilot scope');
$bad=$a;$bad['observed_at']=$now-901;ck(fixture($q,$r,$bad)['status']==='blocked','stale article');
$x=fixture($q,['responseAggregationType'=>'byPage'],$a);
ck($x['status']==='observed'&&$x['matched_rows']===0&&$x['need_verified']===false,'omitted rows not absence');
echo 'P5B GSC FIXTURE QA '.($n-$base).'/'.($n-$base)."\n";
