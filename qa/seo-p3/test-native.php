<?php
require $argv[1].'/wp-load.php';
global $wpdb;
if(DB_NAME!=='p3qa'||DB_HOST!=='127.0.0.1:3306'||home_url('/')!=='https://sangit.vn/'||!defined('P3_SYNTHETIC_QA')||P3_SYNTHETIC_QA!==true)throw new RuntimeException('isolated fixture required');
wp_set_current_user(1);
require __DIR__.'/native-extracted.php';
foreach(['class-content-intent.php','class-content-readiness.php','class-topic-map-preview.php','decision-preview.php','evidence-preview.php','inventory-evidence.php'] as $f)require __DIR__.'/'.$f;
$n=0;$writes=0;$net=0;$mail=0;
function ck($v,$s){global $n;if(!$v){fwrite(STDERR,"FAIL $s\n");exit(1);}echo "PASS $s\n";$n++;}
function seed($id,$title,$slug,$body,$status='publish',$password=''){
 global $wpdb;
 $ok=$wpdb->insert($wpdb->posts,['ID'=>$id,'post_author'=>1,'post_date'=>'2026-07-14 03:27:57','post_date_gmt'=>'2026-07-14 03:27:57','post_modified'=>'2026-07-14 03:27:57','post_modified_gmt'=>'2026-07-14 03:27:57','post_title'=>$title,'post_name'=>$slug,'post_content'=>$body,'post_excerpt'=>'','post_status'=>$status,'post_password'=>$password,'post_type'=>'post','comment_status'=>'closed','ping_status'=>'closed','to_ping'=>'','pinged'=>'','post_content_filtered'=>'','guid'=>'https://qa.invalid/'.$id]);
 if($ok!==1)throw new RuntimeException('synthetic insert failed: '.$wpdb->last_error);
}
$wpdb->query("DELETE FROM ".$wpdb->posts);
$fixtures=json_decode(file_get_contents(__DIR__.'/pilot-observed.json'),true);$pilot=[];
foreach($fixtures as $f){
 $id=$f['id'];$slug=basename($f['url'],'.html');
 $body='<p>Synthetic fixture only.</p><h2>Kiểm tra</h2><a href="https://example.invalid/manual?serial=QA-REDACT-ME">source</a><a href="/local.html">local</a>';
 seed($id,$f['title'],$slug,$body);$pilot[]=$id;
}
for($i=0;$i<2195;$i++)seed(100000+$i,'Synthetic post '.$i,'qa-post-'.$i,'<p>Fixture only.</p>','publish',$i===0?'qa-protected':'');
foreach(['draft'=>11,'pending'=>2,'future'=>1,'private'=>1] as $status=>$count)for($i=0;$i<$count;$i++){seed(200000+count($GLOBALS['qa_seeded']??[]),'Synthetic unpublished '.$status.' '.$i,'qa-'.$status.'-'.$i,'<p>Private fixture.</p>',$status);$GLOBALS['qa_seeded'][]=true;}

wp_cache_flush();
$now=time();$manifest=[];
foreach($pilot as $id){$p=get_post($id);$manifest[]=['id'=>$id,'url'=>get_permalink($p),'title_sha'=>hash('sha256',$p->post_title),'content_sha'=>hash('sha256',$p->post_content),'observed_at'=>$now];}
$expected=$wpdb->get_col("SELECT ID FROM ".$wpdb->posts." WHERE post_type='post' AND post_status='publish' ORDER BY ID ASC");$expected=array_map('intval',$expected);
ck(count($expected)===2207&&count(array_unique($expected))===2207,'native fixture 2207 published');
$versions=$wpdb->get_var('SELECT VERSION()');echo 'ENV WP '.get_bloginfo('version').' PHP '.PHP_VERSION.' DB '.$versions."\n";
$subscriber=wp_insert_user(['user_login'=>'qa-subscriber','user_pass'=>'synthetic-only','role'=>'subscriber','user_email'=>'subscriber@example.invalid']);
if(is_wp_error($subscriber))throw new RuntimeException('subscriber fixture failed');
$guard=static function($sql){global $writes;if(!preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i',$sql)){$writes++;throw new RuntimeException('nonread SQL blocked');}return $sql;};
add_filter('query',$guard,PHP_INT_MAX);
add_filter('pre_http_request',static function(){global $net;$net++;throw new RuntimeException('network blocked');},PHP_INT_MAX);
add_filter('pre_wp_mail',static function(){global $mail;$mail++;throw new RuntimeException('mail blocked');},PHP_INT_MAX);
$pages=[];$oldSql=[];
foreach(range(1,23) as $page){$v=QA_Bridge_List::read($page);ck($v['total']===2207&&$v['pages']===23&&count($v['items'])===($page===23?7:100),'legacy page '.$page);$pages[]=array_column($v['items'],'id');}
$legacy=AISEOS_SEO_Content_Inventory_Evidence::reconcile_pages($pages,2207);
echo 'NATIVE LEGACY '.$legacy['rows'].' rows '.$legacy['unique_ids'].' unique '.$legacy['duplicate_ids']." duplicate IDs\n";
ck($legacy['duplicate_scope_complete']===false,'legacy never grants semantic clearance');
$stable=[];
for($i=1;$i<=23;$i++){
 $ids=get_posts(['post_type'=>'post','post_status'=>'publish','fields'=>'ids','posts_per_page'=>100,'paged'=>$i,'orderby'=>'ID','order'=>'ASC','cache_results'=>false,'ignore_sticky_posts'=>true,'suppress_filters'=>true,'no_found_rows'=>true]);
 $stable=array_merge($stable,array_map('intval',$ids));
}
ck($stable===$expected,'native stable ID pages equal SQL ground truth');
$captured=[];
$track=static function($q)use(&$captured){if($q->get('post_type')==='post'&&$q->get('fields')==='ids'&&$q->get('orderby')==='ID'&&$q->get('cache_results')===false)$captured[]=$q->get('post_status');};
add_action('pre_get_posts',$track);
$r=AISEOS_SEO_Content_Inventory_Evidence::observe($now,$manifest);
if(($r['status']??null)!=='preview')echo 'NATIVE BLOCK '.json_encode($r)."\n";
ck($r['status']==='preview','native exact P3B integration');
ck($captured===array_merge(AISEOS_SEO_Content_Inventory_Evidence::STATUSES,AISEOS_SEO_Content_Inventory_Evidence::STATUSES),'two native ordered status reads');
ck($r['inventory']['counts']===['publish'=>2207,'draft'=>11,'pending'=>2,'future'=>1,'private'=>1],'native all five status counts');
ck($r['observed']===12&&$r['attempted']===12,'native 12/12 synthetic pilot');
ck($r['inventory']['membership_repeated_equal']===true&&$r['inventory']['not_transactional']===true,'native repeat membership only');
foreach($r['rows'] as $row)ck($row['decision']['action']==='NO_OP'&&$row['decision']['execution_allowed']===false&&$row['facts_verified']===false,'no clearance '.$row['id']);
ck(strpos(json_encode($r),'QA-REDACT-ME')===false&&strpos(json_encode($r),'Synthetic unpublished')===false,'private data redacted');
ck($r['duplicate_scope_complete']===false&&$r['inventory']['semantic_duplicate_verified']===false,'no semantic clearance');
$bad=$manifest;$bad[0]['content_sha']=str_repeat('0',64);
ck(AISEOS_SEO_Content_Inventory_Evidence::observe($now,$bad)['status']==='blocked','native stale body SHA');
$bad=$manifest;$bad[0]['id']=200000;
ck(AISEOS_SEO_Content_Inventory_Evidence::observe($now,$bad)['reason']==='pilot_outside_published_inventory','native reject draft pilot');
// Deliberate fixture-only mutation through a second localhost connection between snapshots.
// The candidate query guard stays active and no candidate SQL writes are allowed.
$driftCount=0;$changed=false;
$inject=static function($q)use(&$driftCount,&$changed,$wpdb){
 if($q->get('post_type')!=='post'||$q->get('fields')!=='ids'||$q->get('orderby')!=='ID'||$q->get('cache_results')!==false)return;
 if(++$driftCount!==6)return;
 $db=new mysqli('127.0.0.1','p3qa','p3qa-test-only','p3qa',3306);
 if(!$db->query("UPDATE ".$wpdb->posts." SET post_status='pending' WHERE ID=200000 AND post_status='draft'")||$db->affected_rows!==1)throw new RuntimeException('fixture drift injection failed');
 $db->close();$changed=true;
};
add_action('pre_get_posts',$inject,20);
$d=AISEOS_SEO_Content_Inventory_Evidence::observe($now,$manifest);
remove_action('pre_get_posts',$inject,20);
ck($changed&&$d['reason']==='inventory_membership_drift','native real status drift rejected');
require __DIR__.'/pilot-entry.php';
$captured=[];wp_set_current_user(0);
ck(AISEOS_SEO_Content_Pilot_Preview::observe()['reason']==='capability'&&count($captured)===0,'native anonymous rejected before inventory');
wp_set_current_user($subscriber);
ck(AISEOS_SEO_Content_Pilot_Preview::observe()['reason']==='capability'&&count($captured)===0,'native subscriber rejected before inventory');
wp_set_current_user(1);
ck(AISEOS_SEO_Content_Pilot_Preview::observe(['id'=>123])['reason']==='client_input_not_allowed'&&count($captured)===0,'native client manifest rejected');
$entry=AISEOS_SEO_Content_Pilot_Preview::observe();
if(($entry['status']??null)!=='preview')echo 'ENTRY BLOCK '.json_encode($entry)."\n";
ck($entry['status']==='preview'&&$entry['scope']==='server_fixed_pilot_observation_only'&&$entry['observed']===12,'native server-owned pilot entry');
ck($entry['inventory']['counts']===['publish'=>2207,'draft'=>10,'pending'=>3,'future'=>1,'private'=>1],'native membership after induced drift');
ck($entry['execution_allowed']===false&&$entry['facts_verified']===false&&$entry['duplicate_scope_complete']===false,'native server entry no clearance');
$badRoute=static function($url,$post){return $post->ID===71561?'https://sangit.vn/qa-wrong-route.html':$url;};
add_filter('post_link',$badRoute,10,2);
ck(AISEOS_SEO_Content_Pilot_Preview::observe()['reason']==='pilot_identity_or_content','native route drift rejected');
remove_filter('post_link',$badRoute,10);
ck(AISEOS_SEO_Content_Pilot_Preview::observe()['status']==='preview','native server entry recovery');
ck($writes===0&&$net===0&&$mail===0,'candidate zero SQL writes HTTP mail');
remove_filter('query',$guard,PHP_INT_MAX);
echo "P3 NATIVE QA $n/$n\n";
