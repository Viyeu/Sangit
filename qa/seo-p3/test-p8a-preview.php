<?php
require __DIR__.'/test-p7a-decision.php';
require __DIR__.'/p8a-preview.php';
$base=$n;
$item=['article'=>$a[71152],'claims'=>$l];
function p8($item){global $now,$i;return AISEOS_SEO_P8A_Preview::inspect($now,$i,$item);}
ck(p8($item)['reason']==='qa_only','default off');
define('AISEOS_P8_SYNTHETIC_QA',true);
$r=p8($item);
ck($r['status']==='rehearsal'&&$r['example_kind']==='fixed_formatting_fixture_not_article','fixed synthetic rehearsal');
ck($r['article_id']===71152&&$r['article_sha']===$a[71152]['content_sha'],'article binding');
ck($r['before']!==$r['after']&&$r['before_sha']===hash('sha256',$r['before'])&&$r['after_sha']===hash('sha256',$r['after']),'exact example bytes');
ck($r['synthetic']===true&&$r['live_eligible']===false&&$r['real_preview_allowed']===false&&$r['decision']==='NO_OP','no live preview clearance');
ck($r['execution_allowed']===false&&$r['content_generation_allowed']===false&&$r['facts_verified']===false&&$r['need_verified']===false&&$r['duplicate_intent_verified']===false,'all review gates');
ck(in_array('RECHECK_TIME_SENSITIVE_CLAIMS',$r['review_tasks'],true)&&in_array('VERIFY_SEARCH_NEED',$r['review_tasks'],true),'review tasks retained');
ck(p8($item)===$r,'deterministic');
$bad=$item;$bad['article']=$a[71604];ck(p8($bad)['reason']==='pilot_scope','wrong pilot');
$bad=$item;$bad['article']['observed_at']=$now-901;ck(p8($bad)['reason']==='review_unavailable','stale article');
$bad=$item;$bad['article']['content_sha']=str_repeat('b',64);ck(p8($bad)['reason']==='review_unavailable','claim body drift');
$bad=$item;$bad['after']='<script>bad</script>';ck(p8($bad)['reason']==='review_unavailable','arbitrary proposal refused');
$bad=$item;$bad['decision']='OPTIMIZE_EXISTING_PREVIEW';ck(p8($bad)['reason']==='review_unavailable','client decision refused');
$missing=p8(['article'=>$a[71152]]);
ck($missing['status']==='rehearsal'&&$missing['real_preview_allowed']===false&&in_array('COLLECT_AUTHENTIC_GSC',$missing['review_tasks'],true),'missing evidence remains blocked');
ck($missing['before']===$r['before']&&$missing['after']===$r['after'],'never uses actual article body');
echo 'P8A PREVIEW QA '.($n-$base).'/'.($n-$base)."\n";
