<?php
define('ABSPATH',__DIR__.'/');
require __DIR__.'/class-content-intent.php';
require __DIR__.'/class-content-readiness.php';
require __DIR__.'/decision-preview.php';
$n=0;$writes=0;$posts=[];
function ck($v,$s){global $n;if(!$v){fwrite(STDERR,"FAIL $s\n");exit(1);}echo "PASS $s\n";$n++;}
function wp_strip_all_tags($v){return strip_tags($v);}
function strip_shortcodes($v){return $v;}
function remove_accents($v){return $v;} // intentionally limited mock; no accent-normalization acceptance
function wp_parse_url($v,$part){return parse_url($v,$part);}
function home_url($p){return 'https://sangit.vn'.$p;}
function get_post($id){global $posts;return $posts[$id]??null;}
function get_post_thumbnail_id($id){return 0;}
function get_post_meta(...$args){return '';}
function get_post_modified_time(...$args){return '2026-12-03T00:00:00+00:00';}
function forbidden(){global $writes;$writes++;throw new RuntimeException('forbidden side effect');}
function update_option(...$args){forbidden();}
function set_transient(...$args){forbidden();}
function update_post_meta(...$args){forbidden();}
function wp_insert_post(...$args){forbidden();}
function wp_update_post(...$args){forbidden();}
function wp_remote_get(...$args){forbidden();}
function wp_safe_remote_get(...$args){forbidden();}
function wp_remote_post(...$args){forbidden();}
function wp_schedule_event(...$args){forbidden();}
function add_action(...$args){forbidden();}
foreach([
 ['Hướng dẫn sử dụng điều hòa Panasonic','howto'],['So sánh điều hòa Daikin và LG','comparison'],
 ['Đánh giá máy lạnh','review'],['Samsung ra mắt thiết bị','news'],['Máy lạnh và bảo dưỡng','evergreen']
] as [$title,$expected]){
 $p=(object)['post_type'=>'post','post_title'=>$title,'post_content'=>'<p>Nội dung mẫu.</p>'];
 ck(AISEOS_SEO_Content_Intent::detect($p)['type']===$expected,'actual intent '.$expected);
}
ck(AISEOS_SEO_Content_Intent::detect((object)['post_type'=>'product'])['type']==='product','product intent');
ck(AISEOS_SEO_Content_Intent::expected_min_words('news')===300,'news minimum reused');
ck(AISEOS_SEO_Content_Intent::expected_min_words('howto')===700,'howto minimum reused');
ck(AISEOS_SEO_Content_Intent::supports_gap('news','headings',300)===false,'no forced news headings');
ck(AISEOS_SEO_Content_Intent::required_internal_links('news',200)===0,'no forced news links');
ck(AISEOS_SEO_Content_Intent::needs_primary_source((object)['post_title'=>'Máy lạnh','post_content'=>'<p>Giá 10 triệu đồng.</p>'],'evergreen')===true,'claim signal needs source');
$posts[1]=(object)['post_type'=>'post','post_title'=>'Hướng dẫn máy lạnh','post_content'=>'<p>Test.</p><h2>Hướng dẫn</h2><a href="https://example.org">source</a><a href="/p2.html">link</a>','post_excerpt'=>''];
$r=AISEOS_SEO_Content_Readiness::audit_post(1);
ck($r['headings']===1&&$r['internal_links']===1&&$r['source_links']===1,'actual readiness audit reused');
ck(isset($r['score'],$r['issues'],$r['flags']),'actual readiness contract');
ck(!isset($r['factual_review'],$r['duplicate_scan_complete']),'readiness not factual clearance');
ck(AISEOS_SEO_Content_Readiness::audit_post(999)['score']===0,'missing post');
$base=['scope'=>'server_owned_preview','identity_bound'=>true,'fresh'=>true,'source_hash_matches'=>true,'eligible'=>true,'topic_role'=>'member','duplicate_scan_complete'=>true,'same_intent_matches'=>1,'source_conflict'=>false,'factual_review'=>'verified','required_claims_covered'=>true,'safety_review_required'=>false,'need_verified'=>true,'existing_target_verified'=>true,'content_gap_verified'=>false,'p2_contextual_candidate_verified'=>false,'publish_and_draft_scope_complete'=>true,'new_topic_need_verified'=>true];
function checkDecision($e,$action,$reason,$blocked){$r=SangIT_P3_QA_Decision::decide($e);ck($r['action']===$action&&$r['reason']===$reason&&$r['blocked']===$blocked&&$r['read_only']===true&&$r['execution_allowed']===false,$reason);}
checkDecision($base,'NO_OP','no_verified_gap',false);
checkDecision(array_replace($base,['content_gap_verified'=>true]),'OPTIMIZE_EXISTING_PREVIEW','verified_existing_gap',false);
checkDecision(array_replace($base,['p2_contextual_candidate_verified'=>true]),'LINK_ONLY_PREVIEW','verified_p2_candidate',false);
checkDecision(array_replace($base,['same_intent_matches'=>0]),'NEW_DRAFT_PREVIEW','verified_unserved_intent',false);
foreach([
 ['scope','client','unbound_or_stale'],['identity_bound',false,'unbound_or_stale'],['fresh',false,'unbound_or_stale'],['source_hash_matches',false,'unbound_or_stale'],
 ['eligible',false,'scope_or_policy'],['topic_role','review','scope_or_policy'],['topic_role','excluded_noindex','scope_or_policy'],
 ['duplicate_scan_complete',false,'duplicate_scope_unknown'],['same_intent_matches',2,'duplicate_review'],['same_intent_matches','0','duplicate_review'],
 ['source_conflict',true,'source_conflict_or_unknown'],['source_conflict',null,'source_conflict_or_unknown'],
 ['factual_review','wikipedia_lead','facts_unverified'],['required_claims_covered',false,'facts_unverified'],
 ['safety_review_required',true,'safety_review'],['need_verified',false,'need_unverified'],
 ['existing_target_verified',false,'target_unverified'],['content_gap_verified',null,'gap_unknown'],
 ['p2_contextual_candidate_verified',null,'link_evidence_unknown']
] as [$k,$v,$reason])checkDecision(array_replace($base,[$k=>$v]),'NO_OP',$reason,true);
checkDecision(array_replace($base,['same_intent_matches'=>0,'publish_and_draft_scope_complete'=>false]),'NO_OP','draft_inventory_unknown',true);
checkDecision(array_replace($base,['same_intent_matches'=>0,'new_topic_need_verified'=>false]),'NO_OP','new_topic_need_unknown',true);
checkDecision([],'NO_OP','unbound_or_stale',true);
ck(SangIT_P3_QA_Decision::decide($base)===SangIT_P3_QA_Decision::decide(array_reverse($base,true)),'deterministic input order');
ck($writes===0,'zero forbidden side effects');
echo "P3 QA $n/$n\n";
