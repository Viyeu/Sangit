<?php
require __DIR__.'/test-p4e-review.php';
require __DIR__.'/p7a-decision.php';
$base=$n;
$items=[['article'=>$a[71604],'title'=>$b,'gsc'=>$g],['article'=>$a[71152],'claims'=>$l],['article'=>$a[71211],'claims'=>$l],['article'=>$a[71080],'claims'=>$l]];
function p7($items){global $now,$i;return AISEOS_SEO_P7A_Decision::plan($now,$i,$items);}
ck(p7($items)['reason']==='qa_only','default off');
define('AISEOS_P7_SYNTHETIC_QA',true);
$r=p7($items);
ck($r['status']==='review'&&$r['count']===4,'bounded worklist');
ck(array_column($r['rows'],'article_id')===[71080,71211,71152,71604],'safety before dynamic before title');
ck(array_column($r['rows'],'next_review')===['REVIEW_SAFETY_CLAIMS','REVIEW_SAFETY_CLAIMS','RECHECK_TIME_SENSITIVE_CLAIMS','COMPARE_SEARCH_INTENT'],'actionable review steps');
ck(p7(array_reverse($items))===$r,'deterministic ordering');
foreach($r['rows'] as $row){
    ck($row['execution_allowed']===false&&$row['content_generation_allowed']===false&&$row['live_eligible']===false&&$row['decision']==='NO_OP','no clearance '.$row['article_id']);
    ck($row['facts_verified']===false&&$row['need_verified']===false&&$row['duplicate_intent_verified']===false&&$row['coverage_complete']===false,'no evidence promotion '.$row['article_id']);
    ck($row['opportunity_score']===null&&$row['expected_uplift']===null,'no fabricated uplift '.$row['article_id']);
    $tasks=array_column($row['review_tasks'],'kind');
    ck(in_array('COMPLETE_SEMANTIC_REVIEW',$tasks,true)&&in_array('COMPLETE_FACTUAL_REVIEW',$tasks,true)&&in_array('VERIFY_SEARCH_NEED',$tasks,true),'mandatory review gates '.$row['article_id']);
}
ck($r['rows'][3]['gsc_positive_rows']===1&&$r['rows'][3]['gsc_trust']==='untrusted_observation_only','positive observation not authentic demand');
ck(strpos(json_encode($r),'QA-PRIVATE-QUERY')===false,'redacted query');
$missing=p7([['article'=>$a[71604]]])['rows'][0];
ck($missing['claim_count']===null&&$missing['gsc_positive_rows']===null&&$missing['gsc_trust']==='missing','missing is not zero');
ck(in_array('COLLECT_AUTHENTIC_GSC',array_column($missing['review_tasks'],'kind'),true),'missing GSC task');
$zero=$g;$zero['rows']=[];
$z=p7([['article'=>$a[71604],'gsc'=>$zero]])['rows'][0];
ck($z['gsc_positive_rows']===0&&$z['need_verified']===false&&$z['gsc_trust']==='untrusted_observation_only','zero rows not absence');
ck(p7([])['reason']==='batch_scope','empty scope');
ck(p7(array_fill(0,13,$items[0]))['reason']==='batch_scope','cap');
ck(p7([$items[0],$items[0]])['reason']==='observation_blocked','duplicate IDs');
ck(p7([['article'=>$a[71604],'decision'=>'OPTIMIZE']])['reason']==='input_contract','client decision rejected');
ck(p7([['article'=>$a[71604],'gsc'=>true]])['reason']==='observation_blocked','malformed GSC');
$bad=$a[71604];$bad['observed_at']=$now-901;ck(p7([['article'=>$bad]])['reason']==='observation_blocked','stale article');
$bad=$a[71604];$bad['url']='https://sangit.vn/other.html';ck(p7([['article'=>$bad]])['reason']==='observation_blocked','wrong URL');
echo 'P7A DECISION QA '.($n-$base).'/'.($n-$base)."\n";
