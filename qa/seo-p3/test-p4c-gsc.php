<?php
define('ABSPATH',__DIR__.'/');
require __DIR__.'/inventory-evidence.php';
require __DIR__.'/p4a-evidence-review.php';
require __DIR__.'/p4c-gsc-observation.php';
$n=0;
function ck($ok,$label){global $n;if(!$ok)throw new RuntimeException($label);$n++;echo "PASS $label\n";}
$now=strtotime('2026-12-04 02:00:00 UTC');
$a=['id'=>71152,'url'=>'https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html','content_sha'=>str_repeat('a',64),'observed_at'=>$now];
$s=['schema'=>'sangit-gsc-query-page-observation/1','source'=>'gsc_search_analytics','property'=>'https://sangit.vn/','dimensions'=>['query','page'],'search_type'=>'web','data_state'=>'final','aggregation_type'=>'byPage','start'=>'2026-11-01','end'=>'2026-11-28','collected_at'=>$now,'row_limit'=>3,'rows'=>[
 ['keys'=>['QA-PRIVATE-QUERY',$a['url']],'impressions'=>100.0,'clicks'=>5.0],
 ['keys'=>['zero',$a['url']],'impressions'=>0,'clicks'=>0],
 ['keys'=>['other','https://sangit.vn/other.html'],'impressions'=>900,'clicks'=>9]]];
function obs($a,$s){global $now;return AISEOS_SEO_P4_GSC_Observation::inspect($now,$a,$s);}
$r=obs($a,null);ck($r['status']==='missing'&&$r['need_verified']===false,'missing not zero');
$r=obs($a,$s);
ck($r['status']==='observed'&&$r['reason']==='positive_observation','valid positive pair');
ck($r['matched_rows']===2&&$r['positive_rows']===1&&$r['zero_rows']===1&&$r['other_page_rows']===1,'exact URL matches only');
ck($r['sample'][0]['impressions']===100&&$r['sample'][0]['clicks']===5,'integral Google double metrics');
ck($r['row_limit_reached']===true&&$r['coverage_complete']===false,'limit not complete coverage');
ck($r['days']===28&&$r['historical_body_verified']===false,'window and historic body distinction');
ck(strpos(json_encode($r),'QA-PRIVATE-QUERY')===false,'query text redacted');
ck($r['decision']==='NO_OP'&&$r['execution_allowed']===false&&$r['need_verified']===false,'no clearance');
foreach(['dimensions'=>['query'],'property'=>'https://other.example/','data_state'=>'all','search_type'=>'image','aggregation_type'=>'byProperty','collected_at'=>$now-86401,'row_limit'=>2,'start'=>'2026-02-30'] as $key=>$val){$bad=$s;$bad[$key]=$val;ck(obs($a,$bad)['reason']==='snapshot_contract','reject '.$key);}
$bad=$s;$bad['end']='2026-12-02';ck(obs($a,$bad)['reason']==='reporting_lag','Pacific reporting lag');
$bad=$s;$bad['start']='2026-11-27';ck(obs($a,$bad)['reason']==='window','short window');
$bad=$s;$bad['rows'][0]['impressions']=1.5;ck(obs($a,$bad)['reason']==='row_metrics','fractional counts rejected');
$bad=$s;$bad['rows'][0]['clicks']=101;ck(obs($a,$bad)['reason']==='row_metrics','invalid clicks');
$bad=$s;$bad['rows'][1]=$bad['rows'][0];ck(obs($a,$bad)['reason']==='duplicate_pair','duplicate pair rejected');
$bad=$s;$bad['rows'][0]['keys']=['query'];ck(obs($a,$bad)['reason']==='row_contract','missing page dimension');
$bad=$a;$bad['url']='https://sangit.vn/other.html';ck(obs($bad,$s)['reason']==='pilot_binding','exact route guard');
$bad=$a;$bad['observed_at']=$now-901;ck(obs($bad,$s)['reason']==='article_binding','stale article');
$bad=$s;$bad['rows']=[$s['rows'][1]];ck(obs($a,$bad)['reason']==='zero_observation_not_absence','zero row not absence');
$bad=$s;$bad['rows']=[$s['rows'][2]];ck(obs($a,$bad)['reason']==='no_matching_rows_not_absence','missing pair not absence');
$bad=$s;$bad['rows']=[];ck(obs($a,$bad)['reason']==='no_matching_rows_not_absence','empty result not absence');
echo "P4C GSC OBSERVATION QA $n/$n\n";
