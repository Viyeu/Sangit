<?php
define('ABSPATH',__DIR__.'/');
foreach(['inventory-evidence.php','p4a-evidence-review.php','p4c-gsc-observation.php','p6b-strict-json.php','p6b-response.php','p6d-producer.php','p6e-store.php','p6e-fixture.php','p6g-checkpoint.php','p6g-wire-admission.php'] as $f)require_once __DIR__.'/'.$f;
$n=0;function ck6g($ok,$l){global $n;if(!$ok)throw new RuntimeException($l);$n++;echo "PASS $l\n";}
$a=['id'=>71152,'url'=>'https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html','content_sha'=>str_repeat('a',64),'observed_at'=>time()];
$cfg=['site_url'=>'https://sangit.vn/','oauth_scope'=>'webmasters.readonly','auth_state'=>'ok','expires_at'=>time()+3600,'access_token'=>'qa-wire-synthetic-only'];
ck6g(AISEOS_SEO_P6G_Checkpoint::readiness()['reason']==='qa_only','default OFF');
define('AISEOS_P6_SYNTHETIC_QA',true);define('AISEOS_WIRE_SYNTHETIC_QA',true);define('AISEOS_P6E_STORAGE_QA',true);define('AISEOS_P6G_ANCHOR_QA',true);
define('AISEOS_WIRE_QA_ROOT',$argv[1]);define('AISEOS_P6E_QA_ROOT',$argv[2]);define('AISEOS_P6G_ANCHOR_ROOT',$argv[3]);
$root=AISEOS_P6G_ANCHOR_ROOT;
if(!preg_match('~^/tmp/p6g-anchor-[A-Za-z0-9]{8}$~D',$root)||realpath($root)!==$root||
    (fileperms($root)&07777)!==0700||count(scandir($root))!==2)throw new RuntimeException('fixture anchor');
p6e_qa_init(AISEOS_P6E_QA_ROOT);$db=AISEOS_P6E_QA_ROOT.'/replay.sqlite';$anchor=$root.'/checkpoint.sha256';
$old=umask(0077);
file_put_contents($root.'/checkpoint.lock','');$initial=file_get_contents($db);$initialSha=hash('sha256',$initial);
ck6g(AISEOS_SEO_P6G_Wire_Admission::collect($a,$cfg)['reason']==='checkpoint_not_ready','missing anchor blocks collection');
file_put_contents($anchor,$initialSha);
ck6g(AISEOS_SEO_P6G_Checkpoint::readiness()['status']==='qa_ready','initial checkpoint');
ck6g(AISEOS_SEO_P6G_Checkpoint::preview(time(),$a)['reason']==='missing','empty store');
foreach(['foreign','duplicate','redirect','truncated'] as $mode){
    $r=AISEOS_SEO_P6G_Wire_Admission::collect($a,$cfg,$mode);
    ck6g($r['status']==='blocked'&&hash_file('sha256',$db)===$initialSha&&file_get_contents($anchor)===$initialSha,'invalid wire leaves ledger unchanged '.$mode);
}
$bad=$cfg;$bad['access_token']='not-a-qa-token';ck6g(AISEOS_SEO_P6G_Wire_Admission::collect($a,$bad)['reason']==='fixture_credential_boundary','real token refused');
$r=AISEOS_SEO_P6G_Wire_Admission::collect($a,$cfg);
ck6g($r['status']==='admitted'&&$r['qa_signature_verified']===true&&$r['qa_checkpoint_verified']===true,'actual TLS signed durable admission');
ck6g($r['synthetic']===true&&$r['live_eligible']===false&&$r['persistent_anchor_verified']===false&&$r['execution_allowed']===false&&$r['decision']==='NO_OP','no live clearance');
ck6g(strpos(json_encode($r),'QA-PRIVATE-QUERY')===false&&strpos(json_encode($r),'qa-wire-synthetic-only')===false&&!isset($r['body']),'no raw artifacts returned');
$afterWire=hash_file('sha256',$db);
ck6g($afterWire!==$initialSha&&file_get_contents($anchor)===$afterWire,'checkpoint advanced after commit');
$r=AISEOS_SEO_P6G_Checkpoint::preview(time(),$a);
ck6g($r['status']==='observed'&&$r['matched_rows']===1&&$r['positive_rows']===1,'redacted projection readback');
ck6g(AISEOS_SEO_P6G_Checkpoint::preview(time(),$a)===$r&&hash_file('sha256',$db)===$afterWire,'repeat preview does not mutate');
$now=time();$b=p6e_qa_bundle($now,$a,'qa-'.str_repeat('2',32),[['keys'=>['QA-SECOND',$a['url']],'clicks'=>0,'impressions'=>2,'ctr'=>0,'position'=>1]]);
function admit6g($b){global $a;return AISEOS_SEO_P6G_Checkpoint::admit(time(),$a,...$b);}
$bad=$b;$bad[2]=str_repeat("\0",64);
ck6g(admit6g($bad)['reason']==='signature_or_receipt'&&hash_file('sha256',$db)===$afterWire,'bad signature does not advance anchor');
ck6g(admit6g($b)['status']==='admitted','second signed fixture admitted');
$checkpoint=hash_file('sha256',$db);$current=file_get_contents($db);
ck6g(admit6g($b)['reason']==='ledger_rejected'&&hash_file('sha256',$db)===$checkpoint&&file_get_contents($anchor)===$checkpoint,'exact replay denied');
ck6g(file_put_contents($db,$initial)===strlen($initial),'restore old isolated snapshot');
ck6g(AISEOS_SEO_P6G_Checkpoint::preview(time(),$a)['reason']==='checkpoint_mismatch'&&admit6g($b)['reason']==='checkpoint_mismatch','restored backup blocks preview and replay');
ck6g(AISEOS_SEO_P6G_Wire_Admission::collect($a,$cfg)['reason']==='checkpoint_not_ready','restored backup blocks wire');
ck6g(file_get_contents($anchor)===$checkpoint,'no automatic reseal');
file_put_contents($db,$current);ck6g(AISEOS_SEO_P6G_Checkpoint::readiness()['status']==='qa_ready','test harness restores current snapshot');
$lock=fopen($root.'/checkpoint.lock','r+b');flock($lock,LOCK_EX);
ck6g(AISEOS_SEO_P6G_Checkpoint::readiness()['reason']==='busy','cooperating lock contention fail closed');
flock($lock,LOCK_UN);fclose($lock);
file_put_contents($db.'-journal','QA pending');ck6g(AISEOS_SEO_P6G_Checkpoint::readiness()['reason']==='pending_store_recovery','pending recovery denied');unlink($db.'-journal');
file_put_contents($anchor.'.next','QA injected checkpoint failure');
$now=time();$c=p6e_qa_bundle($now,$a,'qa-'.str_repeat('3',32),[['keys'=>['QA-THIRD',$a['url']],'clicks'=>0,'impressions'=>3,'ctr'=>0,'position'=>1]]);
ck6g(admit6g($c)['reason']==='checkpoint_after_commit','injected postcommit checkpoint failure');
ck6g(hash_file('sha256',$db)!==$checkpoint&&file_get_contents($anchor)===$checkpoint,'commit gap leaves old checkpoint');
ck6g(AISEOS_SEO_P6G_Checkpoint::preview(time(),$a)['reason']==='checkpoint_mismatch'&&admit6g($c)['reason']==='checkpoint_mismatch','commit gap locks preview and admission');
ck6g(strpos(file_get_contents($db),'QA-PRIVATE-QUERY')===false&&strpos(file_get_contents($db),'qa-wire-synthetic-only')===false,'no raw query or token persisted');
umask($old);
echo "P6G END TO END QA $n/$n\n";
