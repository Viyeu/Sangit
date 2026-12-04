<?php
define('ABSPATH',__DIR__.'/');
require __DIR__.'/wire-transport-qa.php';
$n=0;function ckw($v,$l){global $n;if(!$v)throw new RuntimeException($l);$n++;echo "PASS $l\n";}
ckw(AISEOS_SEO_Wire_QA::probe('ok')['reason']==='qa_scope','default OFF');
define('AISEOS_WIRE_SYNTHETIC_QA',true);
define('AISEOS_WIRE_QA_ROOT',$argv[1]);
$r=AISEOS_SEO_Wire_QA::probe('ok');
ckw($r['status']==='observed'&&$r['bytes']===strlen('{"synthetic":true,"rows":[]}'),'actual TLS success');
ckw($r['request_sha']===hash('sha256','{"synthetic":true}')&&$r['response_sha']===hash('sha256','{"synthetic":true,"rows":[]}'),'exact wire bytes');
ckw($r['synthetic']===true&&$r['provider_authenticated']===false&&$r['live_eligible']===false&&$r['execution_allowed']===false,'no live promotion');
ckw(AISEOS_SEO_Wire_QA::probe('ok',true)['reason']==='wire_failed','untrusted CA rejected');
$r=AISEOS_SEO_Wire_QA::probe('redirect');ckw($r['reason']==='http_status'&&$r['http_status']===302,'no redirect followed');
ckw(AISEOS_SEO_Wire_QA::probe('oversize')['reason']==='body_cap','stream cap');
ckw(AISEOS_SEO_Wire_QA::probe('truncated')['reason']==='wire_failed','truncated wire rejected');
ckw(AISEOS_SEO_Wire_QA::probe('gzip')['reason']==='unsupported_headers','unexpected compression rejected');
ckw(AISEOS_SEO_Wire_QA::probe('missing_length')['reason']==='length_or_mime','missing length rejected');
$r=AISEOS_SEO_Wire_QA::probe('unauthorized');ckw($r['reason']==='http_status'&&$r['http_status']===401,'HTTP401 rejected');
$r=AISEOS_SEO_Wire_QA::probe('slow');ckw($r['reason']==='wire_failed'&&$r['curl_errno']===28,'actual timeout');
ckw(AISEOS_SEO_Wire_QA::probe('https://example.invalid')['reason']==='qa_scope','no arbitrary URL');
echo "WIRE TLS QA $n/$n\n";
