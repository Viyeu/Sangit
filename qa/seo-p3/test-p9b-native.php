<?php
/** Test harness ONLY: exercise native WordPress update/revision/cache/compensation
 * against a dedicated synthetic draft. Not a production executor or atomicity claim.
 */
require $argv[1].'/wp-load.php';
if(PHP_SAPI!=='cli'||!defined('P3_SYNTHETIC_QA')||P3_SYNTHETIC_QA!==true||
    DB_NAME!=='p3qa'||DB_HOST!=='127.0.0.1:3306'||WP_HTTP_BLOCK_EXTERNAL!==true||
    home_url('/')!=='https://sangit.vn/'||site_url('/')!=='http://127.0.0.1:8765/')
    throw new RuntimeException('isolated fixture only');
$n=0;function ck9b($ok,$name){global $n;if(!$ok)throw new RuntimeException($name);$n++;echo "PASS $name\n";}
wp_set_current_user(1);
$net=0;$mail=0;$events=0;
add_filter('pre_http_request',static function()use(&$net){$net++;return new WP_Error('qa_offline');},PHP_INT_MAX);
add_filter('pre_wp_mail',static function()use(&$mail){$mail++;return false;},PHP_INT_MAX);
$before='QA P9 native body';$after='QA P9 native body — revised layout';
$pilot=get_post(71152);$pilotHash=hash('sha256',serialize($pilot));
$id=wp_insert_post(['post_type'=>'post','post_status'=>'draft','post_title'=>'QA P9 disposable draft','post_name'=>'qa-p9-disposable-draft','post_content'=>$before,'post_author'=>1],true);
ck9b(is_int($id)&&$id>0&&$id!==71152,'dedicated draft created');
function snapshot9b(int $id): array {
    global $wpdb;
    $p=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->posts} WHERE ID=%d",$id),ARRAY_A);
    if(!$p||$p['post_status']!=='draft'||$p['post_type']!=='post'||$p['post_title']!=='QA P9 disposable draft'||$p['post_name']!=='qa-p9-disposable-draft')
        throw new RuntimeException('fixture scope');
    return $p;
}
function update9b(int $id,string $expected,string $replacement): bool {
    // QA harness checks SHA immediately before native API; not atomic with external writers.
    if(!current_user_can('manage_options')||!current_user_can('edit_post',$id))return false;
    $p=snapshot9b($id);
    if(!hash_equals(hash('sha256',$p['post_content']),$expected))return false;
    $r=wp_update_post(['ID'=>$id,'post_content'=>wp_slash($replacement)],true);
    return $r===$id&&snapshot9b($id)['post_content']===$replacement;
}
$initial=snapshot9b($id);$beforeSha=hash('sha256',$before);$afterSha=hash('sha256',$after);
add_post_meta($id,'qa_p9_marker','unchanged',true);
$meta=get_post_meta($id);
add_action('post_updated',static function($postId)use($id,&$events){if($postId===$id)$events++;},10,1);
get_post($id); // warm native cache
wp_set_current_user(0);
ck9b(!update9b($id,$beforeSha,$after)&&snapshot9b($id)===$initial,'anonymous denied');
wp_set_current_user(1);
ck9b(!update9b($id,str_repeat('0',64),$after)&&snapshot9b($id)===$initial,'stale SHA denied');
$backup=serialize($initial);$backupSha=hash('sha256',$backup);
ck9b(hash('sha256',$backup)===$backupSha,'in-process backup integrity');
ck9b(update9b($id,$beforeSha,$after),'native apply and SQL readback');
ck9b(get_post($id)->post_content===$after,'native cache invalidated');
ck9b(!update9b($id,$beforeSha,$after),'repeat apply denied');
ck9b(!update9b($id,$beforeSha,$before),'wrong rollback SHA denied');
ck9b(update9b($id,$afterSha,$before),'compensating rollback');
ck9b(hash('sha256',snapshot9b($id)['post_content'])===$beforeSha&&get_post($id)->post_content===$before,'restored exact body and cache');
$afterRollback=snapshot9b($id);
unset($initial['post_modified'],$initial['post_modified_gmt'],$afterRollback['post_modified'],$afterRollback['post_modified_gmt']);
ck9b($initial===$afterRollback,'other post fields unchanged excluding modified timestamps');
ck9b(get_post_meta($id)===$meta,'metadata unchanged');
ck9b($events===2,'native post_updated hooks observed');
$revs=wp_get_post_revisions($id);
ck9b(count($revs)>=1,'native revisions retained');
ck9b(update9b($id,$beforeSha,$after),'inject failure rehearsal apply');
try{throw new RuntimeException('synthetic post-write failure');}catch(RuntimeException $e){
    ck9b(update9b($id,$afterSha,$before),'compensation after injected failure');
}
ck9b(snapshot9b($id)['post_content']===$before&&$events===4,'final body restored, hooks not undone');
ck9b(hash('sha256',serialize(get_post(71152)))===$pilotHash,'pilot untouched');
ck9b($net===0&&$mail===0,'zero provider calls and mail');
ck9b(get_post_status($id)==='draft','never published');
echo "P9B WP NATIVE REHEARSAL QA $n/$n\n";
