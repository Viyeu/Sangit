<?php
define('ABSPATH',__DIR__.'/');
function is_user_logged_in(){return $GLOBALS['qa_logged']??false;}
function current_user_can($cap){return $cap==='manage_options'&&($GLOBALS['qa_admin']??false);}
function home_url($path){return 'https://sangit.vn/';}
require __DIR__.'/p5g-storage-probe.php';
$n=0;
function ck($ok,$label){global $n;if(!$ok)throw new RuntimeException($label);$n++;echo "PASS $label\n";}
ck(AISEOS_SEO_P5G_Storage_Probe::observe()['reason']==='capability','anonymous denied');
$GLOBALS['qa_logged']=true;
ck(AISEOS_SEO_P5G_Storage_Probe::observe()['reason']==='capability','subscriber denied');
$GLOBALS['qa_admin']=true;
ck(AISEOS_SEO_P5G_Storage_Probe::observe('other')['reason']==='client_input','no path input');
ck(AISEOS_SEO_P5G_Storage_Probe::observe()['reason']==='site_scope','wrong deployment root denied');
$base=realpath($argv[1]??'');
if($base===false||strpos($base,realpath(sys_get_temp_dir()).'/p5g-')!==0||count(scandir($base))!==2)throw new RuntimeException('empty isolated fixture required');
$web=$base.'/web';$root=$base.'/private';
if(!mkdir($web,0700)||!mkdir($root,0700))throw new RuntimeException('fixture setup');
$method=new ReflectionMethod('AISEOS_SEO_P5G_Storage_Probe','inspect');$method->setAccessible(true);
$uid=fileowner($root);
function inspect($root,$web,$uid){global $method;return $method->invoke(null,$root,$web,$uid);}
$file=$root.'/sangit-seo-canary-20261204.txt';
$bytes="SANGIT SEO PRIVATE STORAGE CANARY 2026-12-04 v1\nSYNTHETIC TEST ONLY - NO SECRETS OR SEO DATA\n";
ck(inspect($root,$web,$uid)['reason']==='canary_path','missing canary denied');
file_put_contents($file,$bytes);chmod($file,0600);
$r=inspect($root,$web,$uid);
ck($r['status']==='observed'&&$r['reason']==='fixed_canary_read_verified','exact canary verified');
ck($r['read_only']===true&&$r['real_evidence_eligible']===false&&$r['http_isolation_verified']===false&&$r['decision']==='NO_OP','no release clearance');
ck(strpos(json_encode($r),'SANGIT SEO PRIVATE')===false&&strpos(json_encode($r),$root)===false,'no raw data or path returned');
ck(inspect($root,$web,$uid+1)['reason']==='directory_owner','unexpected owner denied');
ck(inspect($web,$web,$uid)['reason']==='canonical_location','webroot denied');
symlink($root,$base.'/alias');
ck(inspect($base.'/alias',$web,$uid)['reason']==='canonical_location','directory alias denied');
chmod($root,0755);
ck(inspect($root,$web,$uid)['reason']==='directory_mode','directory mode denied');
chmod($root,0700);chmod($file,0644);
ck(inspect($root,$web,$uid)['reason']==='canary_metadata','file mode denied');
chmod($file,0600);
link($file,$base.'/hardlink');
ck(inspect($root,$web,$uid)['reason']==='canary_metadata','hardlink denied');
unlink($base.'/hardlink');
file_put_contents($file,str_repeat('x',93));
ck(inspect($root,$web,$uid)['reason']==='canary_digest','same size altered bytes denied');
file_put_contents($file,$bytes."x");
ck(inspect($root,$web,$uid)['reason']==='canary_metadata','oversize denied');
file_put_contents($file,$bytes);
ck(inspect($root,$web,$uid)['status']==='observed','restored fixture observed');
echo "P5G STORAGE PROBE QA $n/$n\n";
