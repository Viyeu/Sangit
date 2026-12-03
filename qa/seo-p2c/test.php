<?php
define('ABSPATH',__DIR__.'/');
$root=$argv[1]??'';
require $root.'/seo-p2a/class-internal-link-preview.php';
require $root.'/seo-p2b/class-internal-link-observations.php';
require __DIR__.'/class-internal-link-presentation.php';
$n=0;function ck($v,$s){global $n;if(!$v){fwrite(STDERR,"FAIL $s\n");exit(1);}echo "PASS $s\n";$n++;}
$now=1796330000;$snap=hash('sha256','p2c');
function env($id,$topic,$html=null){global $now,$snap;$u='https://sangit.vn/p'.$id.'.html';$b=['type'=>'post','id'=>$id,'url'=>$u,'snapshot'=>$snap,'observed_at'=>$now];$e=['item'=>$b+['topic'=>$topic,'role'=>'member','intent'=>'informational'],'metadata'=>$b+['source'=>'local_metadata','status'=>'publish','local_noindex'=>null,'duplicate_group'=>null],'audit'=>$b+['source'=>'live_audit','httpStatus'=>200,'canonical'=>$u,'indexableSignal'=>true,'redirectChain'=>[['url'=>$u,'status'=>200,'location'=>'']]]];if($html!==null)$e['content']=$b+['source'=>'raw_content','raw_html'=>$html,'sha256'=>hash('sha256',$html)];return $e;}
$p=AISEOS_SEO_Internal_Link_Observations::prepare($snap,$now,[env(1,'ac','<p><a href="/p2.html">target</a> <a href="/old.html">alias</a></p>')],[env(2,'ac'),env(3,'ac'),env(4,'water'),env(5,'ac')]);
$p['policy']['collector_scope']='positive_only_no_global_clearance';
$pairs=[];foreach([2,3,4,5] as $i)$pairs[]=['source'=>'post:1','target'=>'post:'.$i];
$a=[['snapshot'=>$snap,'url'=>'https://sangit.vn/old.html','canonical'=>'https://sangit.vn/p3.html','http'=>200,'audit_source'=>'live_audit','observed_at'=>$now,'chain'=>[['url'=>'https://sangit.vn/old.html','status'=>301,'location'=>'https://sangit.vn/p3.html'],['url'=>'https://sangit.vn/p3.html','status'=>200,'location'=>'']]]];
function go($p,$pairs,$a){global $snap,$now;return AISEOS_SEO_Internal_Link_Presentation::preview($snap,$now,$p,$pairs,$a);}
$r=go($p,$pairs,$a);ck($r['status']==='preview','actual adapter/planner');ck($r['pair_count']===4,'accounting');ck($r['candidate_count']===0,'zero clearance');
foreach(['EXISTING','EXISTING_ALIAS','SKIP','BLOCKED_EVIDENCE'] as $d)ck($r['decisions'][$d]===1,$d);
ck($r['rows'][0]['observed_scopes']['stored']===1,'stored scope');ck($r['rows'][1]['alias_observed']===true,'alias evidence');
ck($r['absence_verified']===false&&$r['orphan_status_available']===false,'no negative inference');ck($r===go($p,array_reverse($pairs),$a),'stable order');ck(strpos(json_encode($r),'https://')===false,'redacted href');
foreach(['stored','rendered','navigation'] as $k){$q=$p;$q['sources'][0][$k]=['complete'=>true];ck(go($q,$pairs,$a)['status']==='blocked','reject '.$k);}
foreach(['duplicate_group'=>false,'local_noindex'=>false,'pillar_verified'=>true,'model'=>'FAKE1234'] as $k=>$v){$q=$p;$q['targets'][0][$k]=$v;ck(go($q,$pairs,$a)['status']==='blocked','reject '.$k);}
$q=$p;$q['policy']['collector_scope']='fake';ck(go($q,$pairs,$a)['status']==='blocked','wrong collector');
$q=$p;$q['snapshot']=str_repeat('0',64);ck(go($q,$pairs,$a)['status']==='blocked','wrong snapshot');
$q=$pairs;$q[0]['context']=[];ck(go($p,$q,$a)['status']==='blocked','context rejected');
ck(go($p,[],$a)['status']==='blocked','empty pairs');ck(go($p,array_fill(0,401,$pairs[0]),$a)['status']==='blocked','cap');ck(go($p,[$pairs[0],$pairs[0]],$a)['status']==='blocked','duplicate pair');
$q=$p;$q['sources'][0]['raw_html'].='x';ck(go($q,$pairs,$a)['candidate_count']===0,'hash mismatch no clearance');
$html=AISEOS_SEO_Internal_Link_Presentation::render($r);ck(strpos($html,'<table')!==false,'render');ck(strpos($html,'Đề xuất mới: 0')!==false,'disclaimer');ck(strpos($html,'<form')===false&&strpos($html,'<button')===false,'no actions');
$q=$r;$q['rows'][0]['source']='<script>alert(1)</script>';ck(strpos(AISEOS_SEO_Internal_Link_Presentation::render($q),'<script')===false,'reject injection');
$q=$r;$q['rows'][0]['decision']='CANDIDATE_PREVIEW';ck(strpos(AISEOS_SEO_Internal_Link_Presentation::render($q),'<table')===false,'reject candidate');
$q=$r;$q['pair_count']=9;ck(strpos(AISEOS_SEO_Internal_Link_Presentation::render($q),'<table')===false,'reject count');
echo "P2C PRESENTATION $n/$n\n";
