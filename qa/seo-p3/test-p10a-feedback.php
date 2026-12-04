<?php
define('ABSPATH',__DIR__.'/');
require __DIR__.'/p10a-feedback.php';
$n=0;function ck10($v,$l){global $n;if(!$v)throw new RuntimeException($l);$n++;echo "PASS $l\n";}
$tz=new DateTimeZone('America/Los_Angeles');
$change=['synthetic'=>true,'article_id'=>71152,'url'=>'https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html','changed_at'=>(new DateTimeImmutable('2026-10-10 12:00:00',$tz))->getTimestamp(),'before_sha'=>str_repeat('a',64),'after_sha'=>str_repeat('b',64)];
$now=(new DateTimeImmutable('2026-11-12 12:00:00',$tz))->getTimestamp();
function obs10($start,$end,$sha,$clicks,$impressions){global $now,$change;return ['schema'=>'sangit-qa-page-total/1','synthetic'=>true,'property'=>'https://sangit.vn/','page'=>$change['url'],'start'=>$start,'end'=>$end,'type'=>'web','data_state'=>'final','aggregation'=>'byPage','content_sha'=>$sha,'collected_at'=>$now,'clicks'=>$clicks,'impressions'=>$impressions];}
function compare10($d,$b=null,$a=null,$c=null,$t=null){global $now,$change;return AISEOS_SEO_P10A_Feedback::compare($t??$now,$c??$change,$d,$b,$a);}
ck10(compare10(7)['reason']==='qa_only','default OFF');
define('AISEOS_P10_SYNTHETIC_QA',true);
$windows=[7=>['2026-10-03','2026-10-09','2026-10-11','2026-10-17'],14=>['2026-09-26','2026-10-09','2026-10-11','2026-10-24'],28=>['2026-09-12','2026-10-09','2026-10-11','2026-11-07']];
foreach($windows as $d=>$w){
    $b=obs10($w[0],$w[1],$change['before_sha'],10,100);
    $a=obs10($w[2],$w[3],$change['after_sha'],15,120);
    $r=compare10($d,$b,$a);
    ck10($r['status']==='observed'&&$r['windows']===['before'=>[$w[0],$w[1]],'after'=>[$w[2],$w[3]]],"equal PT windows $d");
    ck10($r['clicks_delta']===5&&$r['impressions_delta']===20&&$r['clicks_change_pct']===50.0&&$r['impressions_change_pct']===20.0&&$r['ctr_delta_pp']===2.5,"metrics $d");
    ck10($r['decision']==='NO_OP'&&$r['execution_allowed']===false&&$r['causality_verified']===false&&$r['recommend_rollback']===false&&$r['benefit_verified']===false,"no attribution or action $d");
}
$b=obs10('2026-10-03','2026-10-09',$change['before_sha'],0,0);
$a=obs10('2026-10-11','2026-10-17',$change['after_sha'],5,100);
$r=compare10(7,$b,$a);
ck10($r['clicks_change_pct']===null&&$r['impressions_change_pct']===null&&$r['ctr_before_pct']===null&&$r['ctr_delta_pp']===null,'zero denominator unknown percentage');
ck10(compare10(7,null,$a)['reason']==='missing_observation_not_zero','missing baseline not zero');
ck10(compare10(7,$b,null)['reason']==='missing_observation_not_zero','missing followup not zero');
$t=(new DateTimeImmutable('2026-11-09 12:00:00',$tz))->getTimestamp();
ck10(compare10(28,null,null,null,$t)['reason']==='final_window_not_ready','final window lag');
ck10(compare10(8)['reason']==='change_contract','unsupported duration');
$c=$change;$c['after_sha']=$c['before_sha'];ck10(compare10(7,$b,$a,$c)['reason']==='change_contract','unchanged SHA');
$c=$change;$c['article_id']=1;ck10(compare10(7,$b,$a,$c)['reason']==='change_contract','wrong pilot');
$c=$change;$c['synthetic']=false;ck10(compare10(7,$b,$a,$c)['reason']==='change_contract','no live promotion');
foreach(['aggregation'=>'byProperty','data_state'=>'all','type'=>'image','synthetic'=>false,'content_sha'=>$change['before_sha'],'start'=>'2026-10-10','clicks'=>101,'impressions'=>-1,'collected_at'=>$now+1,'page'=>'https://sangit.vn/other.html','query'=>'QA-PRIVATE-QUERY'] as $k=>$v){
    $bad=$a;$bad[$k]=$v;ck10(compare10(7,$b,$bad)['reason']==='observation_contract','reject '.$k);
}
$bad=$a;$bad['collected_at']=$now-86401;ck10(compare10(7,$b,$bad)['reason']==='observation_contract','stale observation');
$early=(new DateTimeImmutable('2026-10-19 12:00:00',$tz))->getTimestamp();
$bad=$a;$bad['collected_at']=$early;
$bEarly=$b;$bEarly['collected_at']=$early+86400;
ck10(compare10(7,$bEarly,$bad,null,$early+86400)['reason']==='observation_window','provider snapshot too early');
$b=obs10('2026-10-03','2026-10-09',$change['before_sha'],10,100);
$a=obs10('2026-10-11','2026-10-17',$change['after_sha'],2,40);
$r=compare10(7,$b,$a);
ck10($r['clicks_delta']===-8&&$r['clicks_change_pct']===-80.0&&$r['recommend_rollback']===false,'decline not automatic rollback');
echo "P10A FEEDBACK QA $n/$n\n";
