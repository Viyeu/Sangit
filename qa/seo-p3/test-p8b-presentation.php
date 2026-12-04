<?php
require __DIR__.'/test-p8a-preview.php';
require __DIR__.'/p8b-presentation.php';
$base=$n;
$html=AISEOS_SEO_P8B_Presentation::render($now,$i,$item);
ck(strpos($html,'Trước (mẫu QA)')!==false&&strpos($html,'Sau (mẫu QA)')!==false,'before after');
ck(strpos($html,'không phải nội dung bài viết')!==false&&strpos($html,'Chưa đủ bằng chứng')!==false,'explicit example and blocked');
ck(strpos($html,$a[71152]['content_sha'])===false&&strpos($html,'QA-PRIVATE-QUERY')===false,'no raw hashes or query');
$doc=new DOMDocument();@$doc->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($doc);
ck($xp->query('//div[@class="aiseos-p8-compare"]/section')->length===2,'two comparison panels');
ck($xp->query('//form|//input|//button|//a|//script|//iframe')->length===0,'no actions');
ck($xp->query('//*[@role="status"]')->length===1,'one status');
$bad=$item;$bad['after']='<script>bad</script>';
$blocked=AISEOS_SEO_P8B_Presentation::render($now,$i,$bad);
ck(strpos($blocked,'QA BLOCKED')!==false&&strpos($blocked,'<script>')===false&&strpos($blocked,'aiseos-p8-compare')===false,'blocked arbitrary proposal');
ck(AISEOS_SEO_P8B_Presentation::render($now,$i,$item)===$html,'stable markup');
echo 'P8B PRESENTATION QA '.($n-$base).'/'.($n-$base)."\n";
