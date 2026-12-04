<?php
// Isolated fixture only. This test performs no fixture mutation.
require __DIR__.'/test-p4-integrated-native.php';
require __DIR__.'/p4h-read-only-entry.php';
$base=$n;
add_filter('query',$guard,PHP_INT_MAX);
$explicit=0;
$track=static function($sql)use(&$explicit){
 if(strpos($sql,"post_password <> '' AS protected")!==false||
    strpos($sql,'OCTET_LENGTH(post_title)<=512')!==false||
    strpos($sql,'ORDER BY ID ASC LIMIT 5001')!==false)$explicit++;
 return $sql;
};
add_filter('query',$track,5);
wp_set_current_user(0);
ck(AISEOS_SEO_P4_Read_Only_Entry::observe()['reason']==='capability'&&$explicit===0,'anonymous denied before explicit reads');
wp_set_current_user($subscriber);
ck(AISEOS_SEO_P4_Read_Only_Entry::observe()['reason']==='capability'&&$explicit===0,'subscriber denied before explicit reads');
wp_set_current_user(1);
ck(AISEOS_SEO_P4_Read_Only_Entry::observe(['id'=>1])['reason']==='client_input_not_allowed'&&$explicit===0,'client scope denied');
$r=AISEOS_SEO_P4_Read_Only_Entry::observe();
ck($r['status']==='review'&&$r['count']===1&&$r['rows'][0]['article_id']===71152,'one fixed pilot');
ck($explicit===14&&$r['explicit_sql_read_cap']===14,'14 explicit reads');
ck($r['rows'][0]['claim_count']===null&&$r['rows'][0]['gsc_positive_rows']===null,'provider evidence absent');
ck($r['execution_allowed']===false&&$r['decision']==='NO_OP'&&$r['provider_calls_allowed']===false,'no execution or provider clearance');
ck($r['nontransactional']===true,'observational scope only');
$html=AISEOS_SEO_P4_Review_Presentation::render($r);
ck(substr_count($html,'data-action="NO_OP"')===1,'one report card');
$badRoute=static function($url,$post){return $post->ID===71152?'https://sangit.vn/qa-wrong-route.html':$url;};
add_filter('post_link',$badRoute,10,2);
ck(AISEOS_SEO_P4_Read_Only_Entry::observe()['reason']==='pilot_or_inventory','route mismatch denied');
remove_filter('post_link',$badRoute,10);
$explicit=0;
$r=AISEOS_SEO_P4_Read_Only_Entry::observe();
ck($r['status']==='review'&&$explicit===14,'stable recovery and bounded reads');
ck($writes===0&&$net===0&&$mail===0,'zero candidate writes HTTP mail');
remove_filter('query',$track,5);
remove_filter('query',$guard,PHP_INT_MAX);
echo 'P4H ENTRY NATIVE QA '.($n-$base).'/'.($n-$base)."\n";
