<?php
define('ABSPATH',__DIR__.'/');
foreach(['inventory-evidence.php','p4a-evidence-review.php','p4c-gsc-observation.php','p6b-strict-json.php','p6b-response.php','p6d-producer.php','p6e-fixture.php','p6h-boundary.php','p6h-wire-admission.php'] as $f)require_once __DIR__.'/'.$f;
$n=0;function ck6h($ok,$l){global $n;if(!$ok)throw new RuntimeException($l);$n++;echo "PASS $l\n";}
$a=['id'=>71152,'url'=>'https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html','content_sha'=>str_repeat('a',64),'observed_at'=>time()];
$cfg=['site_url'=>'https://sangit.vn/','oauth_scope'=>'webmasters.readonly','auth_state'=>'ok','expires_at'=>time()+3600,'access_token'=>'qa-wire-synthetic-only'];
if(($argv[4]??'')!=='child')ck6h(AISEOS_SEO_P6H_Boundary::readiness()['reason']==='qa_only','default OFF');
define('AISEOS_P6_SYNTHETIC_QA',true);define('AISEOS_WIRE_SYNTHETIC_QA',true);define('AISEOS_P6H_BOUNDARY_QA',true);
define('AISEOS_WIRE_QA_ROOT',$argv[1]);define('AISEOS_P6H_LEDGER_ROOT',$argv[2]);define('AISEOS_P6H_ANCHOR_ROOT',$argv[3]);
if(($argv[4]??'')==='child'){echo json_encode(AISEOS_SEO_P6H_Boundary::preview(time(),$a));exit;}
$root=AISEOS_P6H_ANCHOR_ROOT;$ledger=AISEOS_P6H_LEDGER_ROOT;
foreach([[$root,'anchor'],[$ledger,'ledger']] as [$dir,$kind]){
    if(!preg_match('~^/tmp/p6h-'.$kind.'-[A-Za-z0-9]{8}$~D',$dir)||realpath($dir)!==$dir||
        (fileperms($dir)&07777)!==0700||fileowner($dir)!==posix_geteuid()||count(scandir($dir))!==2)
        throw new RuntimeException('fixture root');
}
$old=umask(0077);$db=$ledger.'/replay.sqlite';$anchor=$root.'/checkpoint.sha256';$snapshot=$root.'/verified-snapshot.sqlite';
$d=new SQLite3($db);$d->enableExceptions(true);
$d->exec('PRAGMA journal_mode=DELETE');$d->exec('PRAGMA synchronous=FULL');
$d->exec('CREATE TABLE qa_receipts(collection_id TEXT PRIMARY KEY NOT NULL,digest TEXT UNIQUE NOT NULL,article_sha TEXT NOT NULL,collected_at INTEGER NOT NULL,expires_at INTEGER NOT NULL,matched INTEGER NOT NULL,positive INTEGER NOT NULL,zero_rows INTEGER NOT NULL)');
$d->close();chmod($db,0600);file_put_contents($root.'/checkpoint.lock','');
$initial=file_get_contents($db);$initialSha=hash('sha256',$initial);file_put_contents($anchor,$initialSha);
ck6h(!class_exists('AISEOS_SEO_P6E_Store',false)&&!class_exists('AISEOS_SEO_P6G_Checkpoint',false),'legacy store and coordinator not loaded');
$rc=new ReflectionClass('AISEOS_SEO_P6H_Boundary');
ck6h($rc->getMethod('storeAdmit')->isPrivate()&&$rc->getMethod('storePreview')->isPrivate()&&$rc->getMethod('open')->isPrivate(),'private SQLite entrypoints');
ck6h(AISEOS_SEO_P6H_Boundary::readiness()['status']==='qa_ready','initial checkpoint');
ck6h(AISEOS_SEO_P6H_Boundary::preview(time(),$a)['reason']==='missing','empty projection');
$r=AISEOS_SEO_P6H_Wire_Admission::collect($a,$cfg);
ck6h($r['status']==='admitted'&&$r['qa_signature_verified']===true&&$r['qa_checkpoint_verified']===true,'actual wire signed admission');
$sha=hash_file('sha256',$db);$current=file_get_contents($db);
ck6h($sha!==$initialSha&&file_get_contents($anchor)===$sha&&!file_exists($anchor.'.pending'),'intent cleared after verified commit');
$r=AISEOS_SEO_P6H_Boundary::preview(time(),$a);
ck6h($r['status']==='observed'&&$r['matched_rows']===1&&$r['positive_rows']===1&&$r['live_eligible']===false,'redacted read');
function child6h(): array {
    global $argv;
    $p=proc_open([PHP_BINARY,__FILE__,$argv[1],$argv[2],$argv[3],'child'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($p))throw new RuntimeException('child');
    fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    if(proc_close($p)!==0||$err!=='')throw new RuntimeException('child failed');
    return json_decode($out,true,16,JSON_THROW_ON_ERROR);
}
ck6h(child6h()===$r&&hash_file('sha256',$db)===$sha,'fresh process reads anchored state without mutation');
$lock=fopen($root.'/checkpoint.lock','r+b');flock($lock,LOCK_EX);
ck6h(child6h()['reason']==='busy','independent process lock denial');
flock($lock,LOCK_UN);fclose($lock);
$now=time();$b=p6e_qa_bundle($now,$a,'qa-'.str_repeat('2',32),[['keys'=>['QA-SECOND',$a['url']],'clicks'=>0,'impressions'=>2,'ctr'=>0,'position'=>1]]);
function admit6h($b){global $a;return AISEOS_SEO_P6H_Boundary::admit(time(),$a,...$b);}
$bad=$b;$bad[2]=str_repeat("\0",64);
ck6h(admit6h($bad)['reason']==='signature_or_receipt'&&!file_exists($anchor.'.pending')&&hash_file('sha256',$db)===$sha,'invalid receipt clears verified unchanged intent');
ck6h(admit6h($b)['status']==='admitted','second fixture admitted');
$sha=hash_file('sha256',$db);$current=file_get_contents($db);
ck6h(admit6h($b)['reason']==='ledger_rejected'&&!file_exists($anchor.'.pending')&&file_get_contents($anchor)===$sha,'duplicate rejected without checkpoint advance');
file_put_contents($db,$initial);
ck6h(child6h()['reason']==='checkpoint_mismatch'&&admit6h($b)['reason']==='checkpoint_mismatch','old backup blocks independent reader and writer');
ck6h(AISEOS_SEO_P6H_Boundary::restore($initialSha,$sha)['reason']==='recovery_off','recovery default OFF');
define('AISEOS_P6H_RECOVERY_QA',true);
ck6h(AISEOS_SEO_P6H_Boundary::restore($initialSha,$sha)['reason']==='snapshot_missing','no verified snapshot');
file_put_contents($snapshot,$initial);
ck6h(AISEOS_SEO_P6H_Boundary::restore($initialSha,$sha)['reason']==='snapshot_mismatch','stale recovery snapshot refused');
file_put_contents($snapshot,$current);
ck6h(AISEOS_SEO_P6H_Boundary::restore(str_repeat('0',64),$sha)['reason']==='recovery_precondition','current SHA guard');
ck6h(AISEOS_SEO_P6H_Boundary::restore($initialSha,$initialSha)['reason']==='recovery_precondition','anchor SHA guard');
file_put_contents($anchor.'.pending',$sha);
ck6h(AISEOS_SEO_P6H_Boundary::restore($initialSha,$sha)['reason']==='pending_admission_review','ambiguous commit forbids restore');
ck6h(child6h()['reason']==='pending_admission_review','pending marker blocks fresh process');
unlink($anchor.'.pending'); // fixture simulates separately resolved incident, not a recovery API
$r=AISEOS_SEO_P6H_Boundary::restore($initialSha,$sha);
ck6h($r['status']==='qa_restored'&&$r['live_eligible']===false&&hash_file('sha256',$db)===$sha&&file_get_contents($anchor)===$sha,'exact anchored snapshot restored, anchor unchanged');
ck6h(child6h()['status']==='observed'&&admit6h($b)['reason']==='ledger_rejected','restored snapshot retains replay denial');
ck6h(AISEOS_SEO_P6H_Boundary::restore($sha,$sha)['reason']==='recovery_precondition','repeat recovery denied');
file_put_contents($anchor.'.pending',$sha);
ck6h(AISEOS_SEO_P6H_Boundary::readiness()['reason']==='pending_admission_review'&&admit6h($b)['reason']==='pending_admission_review','even matching hashes cannot clear pending intent');
ck6h(AISEOS_SEO_P6H_Wire_Admission::collect($a,$cfg)['reason']==='checkpoint_not_ready','pending intent blocks wire');
unlink($anchor.'.pending');
file_put_contents($db.'-journal','QA pending');
ck6h(AISEOS_SEO_P6H_Boundary::readiness()['reason']==='pending_store_recovery','pending SQLite recovery blocks boundary');
unlink($db.'-journal');
ck6h(strpos(file_get_contents($db),'QA-PRIVATE-QUERY')===false&&strpos(file_get_contents($db),'qa-wire-synthetic-only')===false,'no raw query or token persisted');
umask($old);
echo "P6H UNIFIED BOUNDARY QA $n/$n\n";
