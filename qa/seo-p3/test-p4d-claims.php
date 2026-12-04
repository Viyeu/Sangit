<?php
define('ABSPATH',__DIR__.'/');
require __DIR__.'/inventory-evidence.php';
require __DIR__.'/p4a-evidence-review.php';
require __DIR__.'/p4d-claim-observation.php';
$n=0;
function ck($ok,$label){global $n;if(!$ok)throw new RuntimeException($label);$n++;echo "PASS $label\n";}
$now=strtotime('2026-12-04 02:00:00 UTC');
$l=json_decode(file_get_contents(__DIR__.'/claim-observed.json'),true);
$p=json_decode(file_get_contents(__DIR__.'/pilot-observed.json'),true);
$a=[];foreach($p as $row)$a[$row['id']]=['id'=>$row['id'],'url'=>$row['url'],'content_sha'=>$row['observed_content_sha'],'observed_at'=>$now];
function obs($a,$l){global $now;return AISEOS_SEO_P4_Claim_Observation::inspect($now,$a,$l);}
foreach([71152=>7,71211=>5,71080=>7] as $id=>$count){
 $r=obs($a[$id],$l);
 ck($r['status']==='observed'&&$r['claim_count']===$count,'archive selected claims '.$id);
 ck($r['facts_verified']===false&&$r['required_claims_covered']===false&&$r['safety_review_pass']===false&&$r['execution_allowed']===false&&$r['decision']==='NO_OP','no clearance '.$id);
}
$r=obs($a[71152],$l);
ck($r['status_counts']['supported']===2&&$r['status_counts']['supported_at_observation']===1&&$r['status_counts']['first_party_only']===1,'separate archived statuses');
ck($r['claims'][1]['priority']==='dynamic_recheck'&&$r['dynamic_price_current']===false,'historic price not current');
ck($r['timestamp_precision']==='date_only'&&$r['source_retrieved_now']===false&&$r['source_content_hash_verified']===false,'no invented provenance');
ck(strpos(json_encode($r),'https://www.daikin')===false&&strpos(json_encode($r),'8740000')===false,'raw claims and source links not projected');
$r=obs($a[71211],$l);ck($r['claims'][2]['priority']==='safety_review','electrical safety remains review');
ck(obs($a[71604],$l)['reason']==='article_not_reviewed','unreviewed article not clearance');
ck(obs($a[71152],null)['reason']==='no_claim_archive','missing archive');
$bad=$a[71152];$bad['content_sha']=str_repeat('0',64);ck(obs($bad,$l)['reason']==='content_drift','content hash drift');
$bad=$a[71152];$bad['url']='https://sangit.vn/other.html';ck(obs($bad,$l)['reason']==='article_binding','wrong route');
foreach(['all_claims_covered'=>true,'execution_allowed'=>true,'observed_date'=>'2026-12-05','schema'=>'unknown'] as $k=>$v){$bad=$l;$bad[$k]=$v;ck(obs($a[71152],$bad)['reason']==='archive_contract','reject '.$k);}
$bad=$l;$bad['articles'][]=$bad['articles'][0];ck(obs($a[71152],$bad)['reason']==='archive_article_contract','duplicate article');
$bad=$l;$bad['articles'][0]['claims'][]=$bad['articles'][0]['claims'][0];ck(obs($a[71152],$bad)['reason']==='claim_contract','duplicate claim');
foreach(['https://www.daikin.com.vn.evil.test/a','http://www.daikin.com.vn/a','https://user@www.daikin.com.vn/a','https://www.daikin.com.vn/a?secret=x','https://www.daikin.com.vn:443/a'] as $url){$bad=$l;$bad['articles'][0]['claims'][0][4]=$url;ck(obs($a[71152],$bad)['reason']==='claim_contract','reject unsafe source URL');}
$bad=$l;$bad['articles'][0]['claims'][0][3]='none';$bad['articles'][0]['claims'][0][4]=null;ck(obs($a[71152],$bad)['reason']==='claim_contract','unsupported source assertion');
$bad=$l;$bad['articles'][0]['claims'][0][2]='verified';ck(obs($a[71152],$bad)['reason']==='claim_contract','unknown status');
echo "P4D CLAIM OBSERVATION QA $n/$n\n";
