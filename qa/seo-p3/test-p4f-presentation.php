<?php
require __DIR__.'/test-p4e-review.php';
require __DIR__.'/p4f-review-presentation.php';
$base=$n;$items=[];
foreach($a as $article)$items[]=['article'=>$article,'claims'=>$l];
$batch=AISEOS_SEO_P4_Review_Queue::batch($now,$i,$items);
ck($batch['status']==='review'&&$batch['count']===12,'P4F all pilot rows');
$html=AISEOS_SEO_P4_Review_Presentation::render($batch);
ck(substr_count($html,'data-action="NO_OP"')===12,'12 no-op cards');
ck(strpos($html,'12 bài mẫu · 12 chưa thực hiện')!==false,'honest scope count');
ck(strpos($html,'Chưa có dữ liệu')!==false&&strpos($html,'Chưa có</dd>')!==false,'missing not zero');
ck(strpos($html,'Bài #71080')<strpos($html,'Bài #71152'),'safety before dynamic');
ck(!preg_match('/<(?:form|script|input|button|select|textarea|a)(?:\s|>)/i',$html),'no execution controls');
ck(strpos($html,$a[71152]['content_sha'])===false,'hash not rendered');
ck(strpos($html,'!important')===false,'scoped CSS no important');
foreach(['execution_allowed'=>true,'facts_verified'=>true,'count'=>11,'scope'=>'unknown'] as $k=>$v){$bad=$batch;$bad[$k]=$v;ck(strpos(AISEOS_SEO_P4_Review_Presentation::render($bad),'data-action=')===false,'reject top '.$k);}
foreach(['decision'=>'EXECUTE','priority_kind'=>'<script>bad</script>','article_id'=>1,'claim_count'=>-1,'gsc_positive_rows'=>0] as $k=>$v){$bad=$batch;$bad['rows'][0][$k]=$v;ck(strpos(AISEOS_SEO_P4_Review_Presentation::render($bad),'data-action=')===false,'reject row '.$k);}
$bad=$batch;$bad['rows'][1]=$bad['rows'][0];ck(strpos(AISEOS_SEO_P4_Review_Presentation::render($bad),'data-action=')===false,'duplicate ID');
$bad=$batch;$bad['rows']=array_reverse($bad['rows']);ck(strpos(AISEOS_SEO_P4_Review_Presentation::render($bad),'data-action=')===false,'invalid ordering');
$bad=$batch;$bad['rows'][0]['reasons'][]='<img src=x onerror=alert(1)>';ck(strpos(AISEOS_SEO_P4_Review_Presentation::render($bad),'<img')===false,'untrusted reason rejected');
if(isset($argv[1]))file_put_contents($argv[1],'<!doctype html><html lang="vi"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><body style="margin:12px;font:14px Arial,sans-serif">'.$html.'</body></html>');
echo 'P4F PRESENTATION QA '.($n-$base).'/'.($n-$base)."\n";
