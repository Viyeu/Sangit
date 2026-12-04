<?php
require __DIR__.'/test-p4d-claims.php';
require __DIR__.'/p5a-claim-source.php';
$base=$n;
$bytes=file_get_contents(__DIR__.'/claim-observed.json');
foreach([71152=>7,71211=>5,71080=>7] as $id=>$count){
 $r=AISEOS_SEO_P5_Claim_Source::load($now,$a[$id]);
 ck($r['status']==='observed'&&$r['reason']==='pinned_historical_archive_only','pinned source '.$id);
 ck(count($r['archive']['articles'])===3&&$r['facts_verified']===false&&$r['execution_allowed']===false&&$r['decision']==='NO_OP','no clearance '.$id);
 ck(AISEOS_SEO_P4_Claim_Observation::inspect($now,$a[$id],$r['archive'])['claim_count']===$count,'selected archive count '.$id);
}
$r=AISEOS_SEO_P5_Claim_Source::load($now,$a[71604]);
ck($r['status']==='missing'&&$r['archive']===null,'unreviewed article missing');
$drift=$a[71152];$drift['content_sha']=str_repeat('0',64);
ck(AISEOS_SEO_P5_Claim_Source::load($now,$drift)['status']==='blocked','content drift rejected');
foreach([$bytes."\n",substr($bytes,0,-1),str_repeat('x',65537),'{}'] as $bad){
 $r=AISEOS_SEO_P5_Claim_Source::validate_bytes($now,$a[71152],$bad);
 ck($r['status']==='blocked'&&$r['archive']===null,'untrusted bytes rejected');
}
ck(AISEOS_SEO_P5_Claim_Source::load($now,$a[71152],'other.json')['status']==='blocked','no caller path');
echo 'P5A CLAIM SOURCE QA '.($n-$base).'/'.($n-$base)."\n";
