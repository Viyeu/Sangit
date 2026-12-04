<?php
define('ABSPATH',__DIR__.'/');
require __DIR__.'/p9a-rehearsal.php';
$n=0;function ck9($v,$l){global $n;if(!$v)throw new RuntimeException($l);$n++;echo "PASS $l\n";}
$off=new AISEOS_SEO_P9A_Rehearsal();
ck9($off->snapshot()['reason']==='qa_only'&&$off->apply(str_repeat('a',64))['reason']==='qa_only','default OFF');
define('AISEOS_P9_SYNTHETIC_QA',true);
$qa=new AISEOS_SEO_P9A_Rehearsal();$base=$qa->snapshot();
ck9($base['status']==='observed'&&$base['journal_count']===0,'isolated initial fixture');
ck9($qa->rollback(str_repeat('a',64))['reason']==='state_or_sha'&&$qa->snapshot()===$base,'rollback before apply blocked');
ck9($qa->apply(str_repeat('a',64))['reason']==='state_or_sha'&&$qa->snapshot()===$base,'wrong SHA no change');
ck9($qa->apply($base['body_sha'],true)['reason']==='transaction_failed'&&$qa->snapshot()===$base,'failure after write rolls back backup and body');
$r=$qa->apply($base['body_sha']);$applied=$qa->snapshot();
ck9($r['status']==='rehearsed'&&$r['before_sha']===$base['body_sha']&&$r['after_sha']===$applied['body_sha']&&$r['after_sha']!==$r['before_sha'],'apply exact readback');
ck9($applied['journal_count']===1&&$applied['journal_state']==='applied','one backup journal');
ck9($qa->apply($base['body_sha'])['reason']==='state_or_sha'&&$qa->snapshot()===$applied,'duplicate apply denied');
ck9($qa->rollback($base['body_sha'])['reason']==='state_or_sha'&&$qa->snapshot()===$applied,'wrong rollback SHA denied');
$r=$qa->rollback($applied['body_sha']);$restored=$qa->snapshot();
ck9($r['status']==='rehearsed'&&$r['restored_sha']===$base['body_sha']&&$restored['body_sha']===$base['body_sha'],'exact restore');
ck9($restored['journal_count']===1&&$restored['journal_state']==='rolled_back','journal retained');
ck9($qa->rollback($applied['body_sha'])['reason']==='state_or_sha'&&$qa->snapshot()===$restored,'duplicate rollback denied');
ck9($qa->apply($base['body_sha'])['reason']==='state_or_sha','cannot replay rolled back operation');
ck9($r['execution_allowed']===false&&$r['live_eligible']===false&&$r['production_write']===false&&$r['decision']==='NO_OP','QA receipt never live clearance');
ck9((new AISEOS_SEO_P9A_Rehearsal())->snapshot()===$base,'independent in-memory store');
echo "P9A TRANSACTION QA $n/$n\n";
