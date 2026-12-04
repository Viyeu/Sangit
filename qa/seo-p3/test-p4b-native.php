<?php
require __DIR__.'/test-native.php';
require __DIR__.'/p4b-title-inventory.php';
$base=$n;
$target=71152;
$title=$wpdb->get_var($wpdb->prepare("SELECT post_title FROM {$wpdb->posts} WHERE ID=%d",$target));
seed(300000,$title,'qa-equal-public','<p>different body</p>');
seed(300001,$title,'qa-equal-private','<p>QA-HIDDEN</p>','private');
seed(300002,$title,'qa-equal-protected','<p>QA-HIDDEN</p>','publish','QA-PASSWORD');
$expectedCounts=[];foreach(['publish','draft','pending','future','private'] as $st)$expectedCounts[$st]=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='post' AND post_status=%s",$st));
add_filter('query',$guard,PHP_INT_MAX);
$reads=0;
$trackSql=static function($sql)use(&$reads){if(strpos($sql,"post_password <> '' AS protected")!==false)$reads++;return $sql;};
add_filter('query',$trackSql,5);
wp_set_current_user(0);
ck(AISEOS_SEO_P4_Title_Inventory::observe($target)['status']==='blocked'&&$reads===0,'anonymous no inventory reads');
wp_set_current_user($subscriber);
ck(AISEOS_SEO_P4_Title_Inventory::observe($target)['status']==='blocked'&&$reads===0,'subscriber no inventory reads');
wp_set_current_user(1);
ck(AISEOS_SEO_P4_Title_Inventory::observe(1)['reason']==='scope'&&$reads===0,'foreign target denied');
$r=AISEOS_SEO_P4_Title_Inventory::observe($target);
ck($r['status']==='observed'&&$r['inventory_counts']===$expectedCounts,'exact native counts vs SQL ground truth');
ck($reads===10&&$r['repeated_equal']===true&&$r['not_transactional']===true,'two five-status narrow snapshots');
ck($r['target_title_sha']===hash('sha256',$title),'target title hash bound');
$ids=array_column($r['public_candidates'],'id');
ck(in_array(300000,$ids,true),'equal normalized title candidate');
ck(!in_array(300001,$ids,true)&&!in_array(300002,$ids,true)&&$r['restricted_candidate_count']>=2,'restricted candidates counts only');
ck(strpos(json_encode($r),'QA-HIDDEN')===false&&strpos(json_encode($r),'QA-PASSWORD')===false,'no restricted bodies or passwords');
ck($r['semantic_scan_complete']===false&&$r['duplicate_intent_verified']===false&&$r['decision']==='NO_OP'&&$r['execution_allowed']===false,'title signal never semantic clearance');
$reads=0;
$drift=static function($sql)use(&$reads,$wpdb){
 if(strpos($sql,"post_password <> '' AS protected")!==false&&$reads===6){
  $db=new mysqli('127.0.0.1','p3qa','p3qa-test-only','p3qa',3306);
  if(!$db->query("UPDATE ".$wpdb->posts." SET post_title='Synthetic changed title' WHERE ID=300000")||$db->affected_rows!==1)throw new RuntimeException('fixture drift injection failed');
  $db->close();
 }
 return $sql;
};
add_filter('query',$drift,10);
ck(AISEOS_SEO_P4_Title_Inventory::observe($target)['reason']==='inventory_or_metadata_drift','native title drift rejected');
remove_filter('query',$drift,10);
ck(AISEOS_SEO_P4_Title_Inventory::observe($target)['status']==='observed','recovery after stable inventory');
ck($writes===0&&$net===0&&$mail===0,'zero candidate SQL writes HTTP mail');
remove_filter('query',$trackSql,5);remove_filter('query',$guard,PHP_INT_MAX);
echo 'P4B TITLE INVENTORY NATIVE QA '.($n-$base).'/'.($n-$base)."\n";
