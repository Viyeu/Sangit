<?php
define('ABSPATH',__DIR__);
require __DIR__.'/p3d-controller-candidate.php';
$n=0;
function ck($ok,$label){global $n;if(!$ok)throw new RuntimeException($label);++$n;echo 'PASS '.$label."\n";}
$rows=[];foreach([70380,70383,70426,70869,71080,71152,71211,71249,71294,71561,71604,71801] as $i=>$id){$rows[]=['id'=>$id,'readiness_score'=>[95,100,100,95,100,85,100,100,100,100,100,100][$i],'action'=>'NO_OP'];}
$d=['status'=>'preview','read_only'=>true,'execution_allowed'=>false,'rows'=>$rows];
$h=AISEOS_SEO_Content_Preview_Presentation::render($d);
ck(strpos($h,'97,9/100')!==false,'mean exact Android example');
ck(substr_count($h,'data-action="NO_OP"')===12&&substr_count($h,'>Chưa thực hiện</span>')===12,'localized action rows');
ck(strpos($h,'12/12 bài có điểm')!==false,'score coverage');
ck(strpos($h,'Điểm số không phải phê duyệt')!==false,'not execution clearance');
$d['rows'][0]['readiness_score']=null;
$h=AISEOS_SEO_Content_Preview_Presentation::render($d);
ck(strpos($h,'11/12 bài có điểm')!==false&&strpos($h,'98,2/100')!==false,'unknown excluded from mean');
foreach($d['rows'] as &$row)$row['readiness_score']=null;unset($row);
$h=AISEOS_SEO_Content_Preview_Presentation::render($d);
ck(strpos($h,'0/12 bài có điểm')!==false&&strpos($h,'<strong>Chưa rõ</strong>')!==false,'all unknown no fabricated mean');
$d['rows'][0]['readiness_score']='<script>BAD</script>';
ck(strpos(AISEOS_SEO_Content_Preview_Presentation::render($d),'BAD')===false,'invalid score redacted');
$d['rows'][0]['action']='WRITE';
ck(strpos(AISEOS_SEO_Content_Preview_Presentation::render($d),'Dữ liệu xem trước không hợp lệ')!==false,'unexpected action blocked');
$d['execution_allowed']=true;
ck(strpos(AISEOS_SEO_Content_Preview_Presentation::render($d),'Chưa đủ bằng chứng')!==false,'execution flag blocked');
$old=file_get_contents(__DIR__.'/content-preview-controller.php');
$new=file_get_contents(__DIR__.'/p3d-controller-candidate.php');
$marker='final class AISEOS_SEO_Content_Preview_Presentation {';
ck(substr($old,0,strpos($old,$marker))===substr($new,0,strpos($new,$marker)),'controller dispatch byte-identical');
echo "P3D PRESENTATION QA $n/$n\n";
