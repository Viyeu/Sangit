<?php
define('ABSPATH',__DIR__.'/');
foreach(['inventory-evidence.php','p4a-evidence-review.php','p4c-gsc-observation.php','p4d-claim-observation.php','p4e-review-queue.php'] as $f)require __DIR__.'/'.$f;
$n=0;
function ck($ok,$label){global $n;if(!$ok)throw new RuntimeException($label);$n++;echo "PASS $label\n";}
$now=strtotime('2026-12-04 02:00:00 UTC');
$i=json_decode(file_get_contents(__DIR__.'/inventory-observed.json'),true);
$l=json_decode(file_get_contents(__DIR__.'/claim-observed.json'),true);
$p=json_decode(file_get_contents(__DIR__.'/pilot-observed.json'),true);
$a=[];foreach($p as $row)$a[$row['id']]=['id'=>$row['id'],'url'=>$row['url'],'content_sha'=>$row['observed_content_sha'],'title_sha'=>hash('sha256',$row['title']),'observed_at'=>$now];
function rev($a,$b=null,$g=null,$l=null){global $now,$i;return AISEOS_SEO_P4_Review_Queue::review($now,$a,$i,$b,$g,$l);}
$r=rev($a[71211],null,null,$l);
ck($r['status']==='review'&&$r['priority_kind']==='safety_review','safety review first');
ck($r['decision']==='NO_OP'&&$r['execution_allowed']===false&&$r['facts_verified']===false,'no edit clearance');
ck(in_array('historical_inventory_duplicates',$r['reasons'],true),'retain inventory blocker');
$r=rev($a[71152],null,null,$l);ck($r['priority_kind']==='dynamic_recheck'&&$r['claim_count']===7,'historical price review');
$r=rev($a[71604]);ck($r['priority_kind']==='evidence_needed'&&$r['claim_count']===null&&$r['gsc_positive_rows']===null,'missing not zero');
$b=['observed_at'=>$now,'observation'=>['status'=>'observed','scope'=>'post_five_explicit_statuses_title_metadata_only','read_only'=>true,'execution_allowed'=>false,'decision'=>'NO_OP','duplicate_intent_verified'=>false,'target_id'=>71604,'target_title_sha'=>$a[71604]['title_sha'],'inventory_sha'=>str_repeat('a',64),'repeated_equal'=>true,'not_transactional'=>true,'semantic_scan_complete'=>false,'body_coverage'=>false,'inventory_counts'=>['publish'=>2207,'draft'=>11,'pending'=>0,'future'=>0,'private'=>0],'public_candidate_count'=>1,'restricted_candidate_count'=>1,'public_candidates'=>[['id'=>99,'score'=>75,'signal'=>'token_overlap']]]];
$r=rev($a[71604],$b);ck($r['priority_kind']==='title_review'&&$r['title']['restricted']===1,'title signal review only');
ck(!isset($r['title']['public_candidates'])&&$r['duplicate_intent_verified']===false,'no raw candidate IDs or clearance');
$bad=$b;$bad['observed_at']=$now-901;ck(rev($a[71604],$bad)['reason']==='title_evidence','stale title');
$bad=$b;$bad['observation']['target_title_sha']=str_repeat('f',64);ck(rev($a[71604],$bad)['reason']==='title_evidence','title drift');
$bad=$b;$bad['observation']['execution_allowed']=true;ck(rev($a[71604],$bad)['reason']==='title_evidence','unexpected clearance');
$bad=$b;$bad['observation']['public_candidate_count']=2;ck(rev($a[71604],$bad)['reason']==='title_evidence','candidate count mismatch');
$bad=$b;$bad['observation']['public_candidates'][0]['id']=71604;ck(rev($a[71604],$bad)['reason']==='title_evidence','self candidate');
$bad=$a[71152];$bad['url']='https://sangit.vn/other.html';ck(rev($bad)['reason']==='base_evidence','wrong route');
$g=['schema'=>'sangit-gsc-query-page-observation/1','source'=>'gsc_search_analytics','property'=>'https://sangit.vn/','dimensions'=>['query','page'],'search_type'=>'web','data_state'=>'final','aggregation_type'=>'byPage','start'=>'2026-11-01','end'=>'2026-11-28','collected_at'=>$now,'row_limit'=>100,'rows'=>[['keys'=>['QA-PRIVATE-QUERY',$a[71604]['url']],'impressions'=>100,'clicks'=>1]]];
$r=rev($a[71604],$b,$g);ck($r['gsc_positive_rows']===1&&$r['need_verified']===false&&$r['priority_kind']==='title_review','GSC signal not need clearance');
ck(strpos(json_encode($r),'QA-PRIVATE-QUERY')===false,'redacted query');
$bad=$g;$bad['dimensions']=['query'];ck(rev($a[71604],null,$bad)['reason']==='observation_contract','malformed GSC blocks');
$bad=$l;$bad['articles'][0]['content_sha']=str_repeat('0',64);ck(rev($a[71152],null,null,$bad)['reason']==='observation_contract','claim drift blocks');
$items=[['article'=>$a[71604],'title'=>$b,'gsc'=>$g],['article'=>$a[71152],'claims'=>$l],['article'=>$a[71211],'claims'=>$l],['article'=>$a[71080],'claims'=>$l]];
$r=AISEOS_SEO_P4_Review_Queue::batch($now,$i,$items);
ck($r['status']==='review'&&array_column($r['rows'],'article_id')===[71080,71211,71152,71604],'deterministic safety then dynamic then title');
ck($r['execution_allowed']===false&&$r['decision']==='NO_OP','batch no clearance');
$items[]=$items[0];ck(AISEOS_SEO_P4_Review_Queue::batch($now,$i,$items)['reason']==='batch_identity','duplicate batch ID');
ck(AISEOS_SEO_P4_Review_Queue::batch($now,$i,[])['reason']==='batch_scope','empty batch');
$items=[['article'=>$a[71604],'gsc'=>true]];ck(AISEOS_SEO_P4_Review_Queue::batch($now,$i,$items)['reason']==='batch_contract','invalid batch type');
echo "P4E REVIEW QUEUE QA $n/$n\n";
