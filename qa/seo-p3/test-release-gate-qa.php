<?php
define('ABSPATH',__DIR__.'/');
require __DIR__.'/release-gate-qa.php';
$n=0;function ckr($v,$l){global $n;if(!$v)throw new RuntimeException($l);$n++;echo "PASS $l\n";}
$r=AISEOS_SEO_Release_Gate_QA::inspect([]);
ckr($r['status']==='blocked'&&count($r['missing'])===10,'default OFF all gates missing');
define('AISEOS_RELEASE_SYNTHETIC_QA',true);
$all=array_fill_keys($r['missing'],true);
foreach($all as $k=>$v){$e=$all;$e[$k]=false;$r=AISEOS_SEO_Release_Gate_QA::inspect($e);ckr($r['status']==='blocked'&&$r['missing']===[$k]&&$r['release_allowed']===false,'gate '.$k);}
$r=AISEOS_SEO_Release_Gate_QA::inspect($all);
ckr($r['status']==='qa_checklist_complete'&&$r['release_allowed']===false&&$r['live_eligible']===false&&$r['decision']==='NO_OP','synthetic all true cannot release');
$e=$all;$e['token_boundary_live']='true';ckr(AISEOS_SEO_Release_Gate_QA::inspect($e)['status']==='blocked','strict boolean');
$e=$all;$e['approved']=true;ckr(AISEOS_SEO_Release_Gate_QA::inspect($e)['status']==='blocked','extra input blocked');
$root=$argv[1]??'';
if(!preg_match('~^/tmp/p6e-ledger-[A-Za-z0-9]{8}$~D',$root)||realpath($root)!==$root||(fileperms($root)&07777)!==0700||count(scandir($root))!==2)throw new RuntimeException('isolated fixture');
$old=umask(0077);
try{
    $path=$root.'/replay.sqlite';$backup=$root.'/old.sqlite';
    $db=new SQLite3($path);$db->enableExceptions(true);
    $db->exec('CREATE TABLE receipts(id TEXT PRIMARY KEY)');
    $db->close();
    if(!copy($path,$backup))throw new RuntimeException('backup');
    $db=new SQLite3($path);$db->exec("INSERT INTO receipts VALUES('qa-synthetic-receipt')");$db->close();
    $anchor=hash_file('sha256',$path); // independently retained in test process, not restored with database
    ckr(AISEOS_SEO_Release_Gate_QA::checkpoint($anchor,hash_file('sha256',$path))['status']==='qa_checkpoint_match','current checkpoint');
    ckr(copy($backup,$path),'restore older synthetic snapshot');
    $r=AISEOS_SEO_Release_Gate_QA::checkpoint($anchor,hash_file('sha256',$path));
    ckr($r['status']==='blocked'&&$r['persistent_anchor_verified']===false,'restored snapshot rejected against independent digest');
    ckr(AISEOS_SEO_Release_Gate_QA::checkpoint('',$anchor)['status']==='blocked','missing trusted anchor blocked');
    $r=AISEOS_SEO_Release_Gate_QA::checkpoint(hash_file('sha256',$path),hash_file('sha256',$path));
    ckr($r['status']==='qa_checkpoint_match'&&$r['persistent_anchor_verified']===false&&$r['release_allowed']===false,'co-restored anchor cannot prove durability');
}finally{umask($old);}
echo "RELEASE SECURITY QA $n/$n\n";
