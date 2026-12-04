<?php
define('ABSPATH',__DIR__.'/');
require __DIR__.'/inventory-evidence.php';
require __DIR__.'/p4a-evidence-review.php';
require __DIR__.'/p4c-gsc-observation.php';
require __DIR__.'/p6b-strict-json.php';
require __DIR__.'/p6b-response.php';
require __DIR__.'/p6d-producer.php';
require __DIR__.'/p6e-store.php';
require __DIR__.'/p6e-fixture.php';
$now=1796349600;$a=['id'=>71152,'url'=>'https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html','content_sha'=>str_repeat('a',64),'observed_at'=>$now];
$n=0;
function ck6e($ok,$label){global $n;if(!$ok)throw new RuntimeException($label);$n++;echo "PASS $label\n";}
function bundle6e($id,$count=1,$time=null){global $now,$a;$t=$time??$now;return p6e_qa_bundle($t,$a,$id,[['keys'=>['QA-PRIVATE-QUERY',$a['url']],'clicks'=>0,'impressions'=>$count,'ctr'=>0,'position'=>1]]);}
function admit6e($bundle,$time=null){global $now,$a;return AISEOS_SEO_P6E_Store::admit($time??$now,$a,...$bundle);}
function id6e($i){return 'qa-'.str_pad(dechex($i),32,'0',STR_PAD_LEFT);}
$root=$argv[1]??'';
if(!preg_match('~^/tmp/p6e-ledger-[A-Za-z0-9]{8}$~D',$root)||realpath($root)!==$root)throw new RuntimeException('isolated root');
if(($argv[2]??'')!=='child')ck6e(AISEOS_SEO_P6E_Store::preview($now,$a)['reason']==='qa_only','default OFF');
define('AISEOS_P6_SYNTHETIC_QA',true);define('AISEOS_P6E_STORAGE_QA',true);define('AISEOS_P6E_QA_ROOT',$root);
if(($argv[2]??'')==='child'){echo admit6e(bundle6e(id6e(2),2))['status'];exit;}
p6e_qa_init($root);
ck6e(AISEOS_SEO_P6E_Store::preview($now,$a)['reason']==='missing','empty projection');
$b=bundle6e(id6e(1));$bad=$b;$bad[2]=str_repeat("\0",64);
ck6e(admit6e($bad)['reason']==='signature_or_receipt','invalid signature no admission');
ck6e(admit6e($b)['status']==='admitted','valid signed bundle admitted');
ck6e(admit6e($b)['reason']==='ledger_rejected','same ID across new DB connection');
ck6e(admit6e(bundle6e(id6e(3)))['reason']==='ledger_rejected','same receipt new ID and key rejected');
ck6e(admit6e(bundle6e(id6e(1),3))['reason']==='ledger_rejected','same ID different receipt rejected');
$before=hash_file('sha256',$root.'/replay.sqlite');
$r=AISEOS_SEO_P6E_Store::preview($now,$a);
ck6e($r['status']==='observed'&&$r['matched_rows']===1&&$r['positive_rows']===1&&$r['zero_rows']===0,'redacted projection');
ck6e($r['synthetic']===true&&$r['producer_authenticated']===false&&$r['live_eligible']===false&&$r['execution_allowed']===false&&$r['decision']==='NO_OP','no live clearance');
ck6e(strpos(json_encode($r),'QA-PRIVATE-QUERY')===false&&strpos(file_get_contents($root.'/replay.sqlite'),'QA-PRIVATE-QUERY')===false,'no raw queries persisted');
ck6e(AISEOS_SEO_P6E_Store::preview($now,$a)===$r&&hash_file('sha256',$root.'/replay.sqlite')===$before,'repeat read does not consume or mutate');
$drift=$a;$drift['content_sha']=str_repeat('b',64);ck6e(AISEOS_SEO_P6E_Store::preview($now,$drift)['reason']==='missing','article drift blocked');
ck6e(AISEOS_SEO_P6E_Store::preview($now+900,$a)['reason']==='stored_invalid','expired projection blocked');
$cmd=[PHP_BINARY,__FILE__,$root,'child'];$spec=[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']];
$p1=proc_open($cmd,$spec,$x);$p2=proc_open($cmd,$spec,$y);
if(!is_resource($p1)||!is_resource($p2))throw new RuntimeException('child process');
fclose($x[0]);fclose($y[0]);$out=[trim(stream_get_contents($x[1])),trim(stream_get_contents($y[1]))];
foreach([$x,$y] as $pipes){fclose($pipes[1]);fclose($pipes[2]);}
$codes=[proc_close($p1),proc_close($p2)];sort($out);
ck6e($codes===[0,0]&&$out===['admitted','blocked'],'two independent processes one winner');
$db=new SQLite3($root.'/replay.sqlite',SQLITE3_OPEN_READONLY);ck6e((int)$db->querySingle('SELECT COUNT(*) FROM qa_receipts')===2,'atomic uniqueness count');$db->close();
chmod($root.'/replay.sqlite',0644);ck6e(AISEOS_SEO_P6E_Store::preview($now,$a)['reason']==='ledger_unavailable','insecure file mode rejected');chmod($root.'/replay.sqlite',0600);
echo "P6E DURABLE STORE QA $n/$n\n";
