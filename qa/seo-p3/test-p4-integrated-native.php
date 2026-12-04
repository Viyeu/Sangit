<?php
// Reuse the exact disposable WP/MariaDB fixture and native P3/P4B tests.
require __DIR__.'/test-p4b-native.php';
foreach(['p4a-evidence-review.php','p4c-gsc-observation.php','p4d-claim-observation.php','p4e-review-queue.php','p4f-review-presentation.php'] as $f)require __DIR__.'/'.$f;
$base=$n;
add_filter('query',$guard,PHP_INT_MAX);
$now=time();
$published=array_map('intval',$wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type='post' AND post_status='publish' ORDER BY ID ASC"));
$inventory=['page_ids'=>array_chunk($published,100),'reported_total'=>count($published),'page_size'=>100];
$items=[];
foreach($pilot as $id){
 $p=get_post($id);
 $article=['id'=>$id,'url'=>get_permalink($p),'title_sha'=>hash('sha256',$p->post_title),'content_sha'=>hash('sha256',$p->post_content),'observed_at'=>$now];
 $obs=AISEOS_SEO_P4_Title_Inventory::observe($id);
 ck($obs['status']==='observed'&&$obs['target_title_sha']===$article['title_sha'],'native title binding '.$id);
 $items[]=['article'=>$article,'title'=>['observed_at'=>$now,'observation'=>$obs]];
}
ck(count($items)===12,'fixed native pilot');
$batch=AISEOS_SEO_P4_Review_Queue::batch($now,$inventory,$items);
ck($batch['status']==='review'&&$batch['count']===12,'all native observations reach queue');
foreach($batch['rows'] as $r)ck($r['execution_allowed']===false&&$r['decision']==='NO_OP'&&$r['claim_count']===null&&$r['gsc_positive_rows']===null,'native missing evidence remains unknown '.$r['article_id']);
$html=AISEOS_SEO_P4_Review_Presentation::render($batch);
ck(substr_count($html,'data-action="NO_OP"')===12,'native integrated report 12 rows');
ck(strpos($html,'QA-HIDDEN')===false&&strpos($html,'QA-PASSWORD')===false&&strpos($html,'300001')===false,'restricted content not projected');
$bad=$items;$bad[0]['title']['observation']['target_title_sha']=str_repeat('0',64);
ck(AISEOS_SEO_P4_Review_Queue::batch($now,$inventory,$bad)['status']==='blocked','cross-stage title drift blocked');
$archive=json_decode(file_get_contents(__DIR__.'/claim-observed.json'),true);
$bad=$items;foreach($bad as &$entry)if($entry['article']['id']===71152)$entry['claims']=$archive;unset($entry);
ck(AISEOS_SEO_P4_Review_Queue::batch($now,$inventory,$bad)['status']==='blocked','historical archive rejected against different native body');
ck($writes===0&&$net===0&&$mail===0,'candidate zero SQL writes HTTP mail');
remove_filter('query',$guard,PHP_INT_MAX);
echo 'P4 INTEGRATED NATIVE QA '.($n-$base).'/'.($n-$base)."\n";
