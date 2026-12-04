<?php
define('ABSPATH',__DIR__.'/');
require __DIR__.'/inventory-evidence.php';
require __DIR__.'/p4a-evidence-review.php';
$n=0;
function ck($ok,$label){global $n;if(!$ok)throw new RuntimeException($label);$n++;echo "PASS $label\n";}
$now=strtotime('2026-12-04 02:00:00 UTC');
$inventory=json_decode(file_get_contents(__DIR__.'/inventory-observed.json'),true);
$ledger=json_decode(file_get_contents(__DIR__.'/claim-observed.json'),true);
$claim=$ledger['articles'][0];
$a=['id'=>71152,'url'=>'https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html','content_sha'=>$claim['content_sha'],'observed_at'=>$now];
function review($a,$i,$c=null,$g=null){global $now;return AISEOS_SEO_P4_Evidence_Review::review($now,$a,$i,$c,$g);}
$r=review($a,$inventory);
ck($r['status']==='review','historical observed inventory accepted as observation only');
ck($r['inventory']['rows']===2207&&$r['inventory']['unique_ids']===2170&&$r['inventory']['duplicate_occurrences']===37,'actual historical inventory counts');
ck($r['inventory']['scope_complete']===false&&$r['duplicate_intent_verified']===false,'incomplete inventory cannot clear duplicates');
ck($r['claims']['status']==='missing'&&$r['demand']['status']==='missing','missing is not zero');
ck($r['execution_allowed']===false&&$r['decision']==='NO_OP','never execute');
$bad=$a;$bad['observed_at']=$now-901;ck(review($bad,$inventory)['reason']==='article_binding','stale article');
$bad=$a;$bad['id']=1;ck(review($bad,$inventory)['reason']==='article_binding','foreign article ID');
$bad=$a;$bad['url']='https://other.example/a.html';ck(review($bad,$inventory)['reason']==='article_binding','foreign host');
$bad=$a;$bad['url']='https://sangit.vn/other.html';ck(review($bad,$inventory)['reason']==='article_binding','same-host wrong pilot route');
$bad=$inventory;array_pop($bad['page_ids']);ck(review($a,$bad)['reason']==='inventory_invalid','missing page');
$r=review($a,$inventory,$claim);ck($r['status']==='review'&&$r['claims']['count']===count($claim['claims']),'archive selected claims counted');
ck($r['facts_verified']===false&&$r['claims']['partial_or_unresolved']>0,'selected claims not factual clearance');
$bad=$claim;$bad['content_sha']=str_repeat('a',64);ck(review($a,$inventory,$bad)['reason']==='claim_binding','claim hash drift');
$bad=$claim;$bad['claims'][]=$bad['claims'][0];ck(review($a,$inventory,$bad)['reason']==='claim_contract','duplicate claim');
$g=['source'=>'gsc_query_page_observation','property'=>'https://sangit.vn/','page'=>$a['url'],'content_sha'=>$a['content_sha'],'query'=>'fixture only','start'=>'2026-11-01','end'=>'2026-11-28','collected_at'=>$now,'data_state'=>'final','search_type'=>'web','impressions'=>100,'clicks'=>5];
$r=review($a,$inventory,$claim,$g);
ck($r['demand']['status']==='positive_observation'&&$r['demand']['days']===28&&$r['demand']['impressions']===100,'synthetic exact query page signal');
ck($r['need_verified']===false&&$r['decision']==='NO_OP','impressions not demand clearance');
foreach(['property'=>'https://other.example/','page'=>'https://sangit.vn/other.html','data_state'=>'all','search_type'=>'image','content_sha'=>str_repeat('b',64),'query'=>'','start'=>'2026-02-30','end'=>'2026-12-05','collected_at'=>$now-86401,'clicks'=>101,'impressions'=>-1] as $key=>$value){
 $bad=$g;$bad[$key]=$value;ck(review($a,$inventory,$claim,$bad)['reason']==='gsc_contract','reject GSC '.$key);
}
$bad=$g;$bad['start']='2026-11-27';ck(review($a,$inventory,$claim,$bad)['reason']==='gsc_window','short window');
$g['impressions']=0;$g['clicks']=0;$r=review($a,$inventory,$claim,$g);
ck($r['demand']['status']==='zero_observation_not_absence'&&$r['need_verified']===false,'zero is not no demand');
ck($r['read_only']===true&&$r['execution_allowed']===false&&$r['decision']==='NO_OP','all flags stay fail closed');
echo "P4A EVIDENCE QA $n/$n\n";
