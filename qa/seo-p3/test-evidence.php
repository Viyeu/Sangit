<?php
define('ABSPATH',__DIR__.'/');
require __DIR__.'/class-content-intent.php';
require __DIR__.'/class-content-readiness.php';
require __DIR__.'/class-topic-map-preview.php';
require __DIR__.'/decision-preview.php';
require __DIR__.'/evidence-preview.php';
$n=0;$writes=0;$posts=[];$noindex=[];$public=true;$badTax=false;$host='https://sangit.vn/';$reads=0;$drift=0;
function ck($ok,$label){global $n;if(!$ok){fwrite(STDERR,"FAIL $label\n");exit(1);}echo "PASS $label\n";$n++;}
class AISEOS_SEO_Site_Config {public static function noindex_ids(){global $noindex;return $noindex;}}
function home_url($p){global $host;return $host;}
function wp_strip_all_tags($v){return strip_tags($v);}
function strip_shortcodes($v){return $v;}
function remove_accents($v){return $v;}
function wp_parse_url($v,$p){return parse_url($v,$p);}
function get_post($id){global $posts,$reads,$drift;$reads++;if(!isset($posts[$id]))return null;$p=clone $posts[$id];if($drift&&$reads>=$drift)$p->post_content.='x';return $p;}
function get_permalink($p){return $p->url;}
function get_post_thumbnail_id($id){return 0;}
function get_post_meta(...$args){return [];}
function get_post_modified_time(...$args){return '2026-12-03T00:00:00+00:00';}
function get_option($k,$d){global $public;if($k!=='blog_public')throw new Exception('unexpected option');return $public?'1':'0';}
function wp_get_object_terms(...$args){global $badTax;return $badTax?array_fill(0,11,'Gia dụng'):['Gia dụng'];}
function forbidden(){global $writes;$writes++;throw new RuntimeException('forbidden');}
function update_option(...$a){forbidden();}function set_transient(...$a){forbidden();}
function update_post_meta(...$a){forbidden();}function wp_insert_post(...$a){forbidden();}function wp_update_post(...$a){forbidden();}
function wp_remote_get(...$a){forbidden();}function wp_safe_remote_get(...$a){forbidden();}function wp_remote_post(...$a){forbidden();}
function wp_schedule_event(...$a){forbidden();}function add_action(...$a){forbidden();}
$now=1796340000;
$fixture=json_decode(file_get_contents(__DIR__.'/pilot-observed.json'),true);
foreach($fixture as $x){
 $id=$x['id'];$posts[$id]=(object)['ID'=>$id,'post_type'=>'post','post_status'=>'publish','post_password'=>'','post_title'=>$x['title'],'post_content'=>'<p>Fixture synthetic.</p><h2>Kiểm tra</h2>','post_excerpt'=>'','url'=>$x['url']];
}
$posts[71561]->post_content.='<a href="https://example.org/manual?serial=SYNTHETIC-SECRET">source</a><a href="https://sangit.vn/p2.html">link</a><template><a href="https://hidden.invalid">hidden</a></template>';
function manifest($at){global $posts;$r=[];foreach($posts as $p)$r[]=['id'=>$p->ID,'url'=>$p->url,'title_sha'=>hash('sha256',$p->post_title),'content_sha'=>hash('sha256',$p->post_content),'observed_at'=>$at];return $r;}
function go($m=null,$t=null){global $now;return AISEOS_SEO_Content_Evidence_Preview::collect($t??$now,$m??manifest($now));}
function row($r,$id){foreach($r['rows'] as $x)if($x['id']===$id)return $x;return null;}
ck(count($fixture)===12,'12 actual public metadata observations');
$r=go();ck($r['status']==='preview','actual classes + mock collector');
ck($r['attempted']===12&&$r['observed']===12,'pilot accounting');
ck($r['duplicate_scope_complete']===false&&$r['facts_verified']===false,'no fabricated coverage');
foreach($r['rows'] as $x)ck($x['decision']['action']==='NO_OP'&&$x['decision']['blocked']===true&&$x['decision']['execution_allowed']===false,'fail closed '.$x['id']);
ck(row($r,71801)['topic']!=='ac'&&row($r,71604)['topic']!=='ac','negative topics');
$o=row($r,71561)['source_observation'];ck($o['external_href_count']===1&&$o['query_href_count']===1&&$o['hosts']===['example.org'],'DOM source scope');
ck(strpos(json_encode($r),'SYNTHETIC-SECRET')===false&&strpos(json_encode($r),'raw_html')===false,'query and content redacted');
ck($r===go(array_reverse(manifest($now))),'stable ordering');
$m=manifest($now);$m[]=$m[0];ck(go($m)['status']==='blocked','duplicate or cap');
$m=manifest($now);$m[1]['url']=$m[0]['url'];ck(go($m)['status']==='blocked','URL conflict');
$m=manifest($now);$m[0]['observed_at']=$now-901;ck(go($m)['status']==='blocked','stale');
$m=manifest($now);$m[0]['observed_at']=$now+1;ck(go($m)['status']==='blocked','future');
$m=manifest($now);$m[0]['content_sha']=str_repeat('0',64);ck(go($m)['status']==='blocked','SHA mismatch');
$m=manifest($now);$m[0]['url']='https://evil.invalid/p.html';ck(go($m)['status']==='blocked','foreign URL');
$old=clone $posts[71561];
foreach(['post_status'=>'draft','post_password'=>'secret','post_type'=>'page','post_content'=>str_repeat('x',262145)] as $k=>$v){$posts[71561]->$k=$v;ck(go()['status']==='blocked','invalid '.$k);$posts[71561]=clone $old;}
$badTax=true;ck(go()['status']==='blocked','taxonomy cap');$badTax=false;
$host='https://evil.invalid/';ck(go()['status']==='blocked','site guard');$host='https://sangit.vn/';
$noindex=[71561];ck(row(go(),71561)['role']==='excluded_noindex','local noindex');$noindex=[];
$public=false;ck(row(go(),71561)['role']==='excluded_noindex','private site');$public=true;
$posts[71561]->post_content='<!DOCTYPE html><a href="https://example.org">x</a>';ck(row(go(),71561)['source_observation']===null,'DTD fail closed');$posts[71561]=clone $old;
$posts[71561]->post_content=str_repeat('<a href="/x">x</a>',201);ck(row(go(),71561)['source_observation']===null,'href cap');$posts[71561]=clone $old;
$reads=0;$drift=13;ck(go()['status']==='blocked','mid-run drift');$drift=0;
ck(go()['status']==='preview','recovery');ck($writes===0,'zero forbidden calls');
echo "P3B QA $n/$n\n";

require __DIR__.'/inventory-evidence.php';
$n=0;$inventoryCalls=0;$inventoryMode='normal';$inventoryIds=['publish'=>array_keys($posts),'draft'=>[91001,91002],'pending'=>[],'future'=>[],'private'=>[91003]];
foreach($inventoryIds as &$ids)sort($ids,SORT_NUMERIC);unset($ids);
function get_posts($a){
 global $inventoryCalls,$inventoryMode,$inventoryIds;
 $inventoryCalls++;
 if($a['post_type']!=='post'||$a['fields']!=='ids'||$a['orderby']!=='ID'||$a['order']!=='ASC'||$a['cache_results']!==false||$a['update_post_meta_cache']!==false||$a['update_post_term_cache']!==false||$a['suppress_filters']!==true)throw new RuntimeException('query contract');
 $ids=$inventoryIds[$a['post_status']];
 if($inventoryMode==='duplicate'&&$a['post_status']==='publish')$ids[]=$ids[count($ids)-1];
 if($inventoryMode==='unsorted'&&$a['post_status']==='publish')$ids=array_reverse($ids);
 if($inventoryMode==='status_overlap'&&$a['post_status']==='draft')$ids=[$inventoryIds['publish'][0]];
 if($inventoryMode==='oversize'&&$a['post_status']==='publish')$ids=range(1,5001);
 if($inventoryMode==='invalid_id'&&$a['post_status']==='publish')$ids=['01'];
 if($inventoryMode==='overflow_id'&&$a['post_status']==='publish')$ids=['999999999999999999999999999'];
 if($inventoryMode==='strings')$ids=array_map('strval',$ids);
 if($inventoryMode==='drift'&&$inventoryCalls>5&&$a['post_status']==='draft')$ids[] = 91004;
 return array_slice($ids,0,$a['posts_per_page']);
}
function observe(){global $now,$inventoryCalls;$inventoryCalls=0;return AISEOS_SEO_Content_Inventory_Evidence::observe($now,manifest($now));}
$ledger=json_decode(file_get_contents(__DIR__.'/inventory-observed.json'),true);
$reconciled=AISEOS_SEO_Content_Inventory_Evidence::reconcile_pages($ledger['page_ids'],$ledger['reported_total']);
ck($reconciled['rows']===2207&&$reconciled['unique_ids']===2170&&$reconciled['duplicate_ids']===37&&$reconciled['duplicate_occurrences']===37,'actual observed inventory regression');
ck($reconciled['status']==='blocked'&&$reconciled['duplicate_scope_complete']===false,'duplicated inventory fails closed');
$r=AISEOS_SEO_Content_Inventory_Evidence::reconcile_pages([[1,2],[3]],3,2);
ck($r['status']==='observed'&&$r['duplicate_scope_complete']===false,'valid IDs not semantic clearance');
ck(AISEOS_SEO_Content_Inventory_Evidence::reconcile_pages([[1,2]],3,2)['reason']==='page_accounting','missing page');
ck(AISEOS_SEO_Content_Inventory_Evidence::reconcile_pages([[1],[2]],3,2)['reason']==='page_accounting','short page');
ck(AISEOS_SEO_Content_Inventory_Evidence::reconcile_pages([[1,'2']],2,2)['reason']==='invalid_id','invalid ID type');
ck(AISEOS_SEO_Content_Inventory_Evidence::reconcile_pages([],5001)['status']==='blocked','reconcile cap');
$r=observe();ck($r['status']==='preview','actual P3B integrated with membership boundary');
ck($inventoryCalls===10,'two bounded status snapshots');
ck($r['inventory']['counts']===['publish'=>12,'draft'=>2,'pending'=>0,'future'=>0,'private'=>1],'all five status counts');
ck($r['inventory']['membership_repeated_equal']===true&&$r['inventory']['not_transactional']===true,'observational consistency');
ck($r['inventory']['semantic_duplicate_verified']===false&&$r['duplicate_scope_complete']===false,'no semantic clearance');
ck(strpos(json_encode($r),'91001')===false&&strpos(json_encode($r),'91003')===false,'unpublished IDs redacted');
ck($r===observe(),'deterministic observation');
foreach(['duplicate','unsorted','status_overlap','oversize','invalid_id','overflow_id'] as $mode){
 $inventoryMode=$mode;ck(observe()['reason']==='inventory_invalid_or_limit','reject '.$mode);
}
$inventoryMode='strings';ck(observe()===$r,'canonical numeric strings normalized');
$inventoryMode='drift';ck(observe()['reason']==='inventory_membership_drift','detect status membership drift');
$inventoryMode='normal';
$oldIds=$inventoryIds['publish'];array_shift($inventoryIds['publish']);ck(observe()['reason']==='pilot_outside_published_inventory','missing pilot membership');$inventoryIds['publish']=$oldIds;
$host='https://other.invalid/';ck(observe()['status']==='blocked','inventory site boundary');$host='https://sangit.vn/';
$badTax=true;ck(observe()['status']==='blocked','adapter failure propagated');$badTax=false;
ck(observe()['status']==='preview','recovery');
ck($writes===0,'zero forbidden writes or outbound calls');
echo "P3 INVENTORY QA $n/$n\n";
