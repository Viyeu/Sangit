<?php
/**
 * Plugin Name: SangIT WP Bridge - Keyword Research
 * Description: Read-only keyword research for SangIT posts, WooCommerce products and product categories using Search Console and first-party site context.
 * Version: 0.3.0
 * Requires PHP: 7.4
 */
if (!defined('ABSPATH')) { exit; }
if (!class_exists('SangIT_WPB_Keyword_Research')) {
final class SangIT_WPB_Keyword_Research {
 const VERSION = '0.3.0';
 const GSC_CACHE_TTL = 3600;
 public static function init() { add_action('sangit_wpb_register_extensions', [__CLASS__, 'register'], 20); }
 public static function register() {
  if (!function_exists('sangit_wpb_register_provider')) return;
  $definition = [
   'name' => 'seo.keyword.research',
   'title' => 'SEO Keyword Research',
   'description' => 'Read-only keyword and niche research for a WordPress post, WooCommerce product or product category. Returns Search Console queries and page metrics, groups observed queries by inferred intent, provides clearly labeled unmeasured keyword hypotheses, relevant internal links, category context and source readiness. Never invents search volume or difficulty.',
   'inputSchema' => ['type'=>'object','properties'=>[
    'seed'=>['type'=>'string','maxLength'=>160],
    'contentId'=>['type'=>'integer','minimum'=>1],
    'categoryId'=>['type'=>'integer','minimum'=>1],
    'targetType'=>['type'=>'string','enum'=>['post','product','category']],
    'marketRegion'=>['type'=>'string','maxLength'=>100],
    'days'=>['type'=>'integer','minimum'=>7,'maximum'=>90,'default'=>28],
    'limit'=>['type'=>'integer','minimum'=>5,'maximum'=>30,'default'=>20]
   ],'additionalProperties'=>false],
   'annotations'=>['title'=>'Research SEO keywords','readOnlyHint'=>true,'destructiveHint'=>false,'idempotentHint'=>true,'openWorldHint'=>false],
   'securitySchemes'=>[['type'=>'oauth2','scopes'=>['wordpress.read']]]
  ];
  sangit_wpb_register_provider(['id'=>'sangit.seo-keyword-research','namespace'=>'seo','toolPrefix'=>'seo.keyword.research','ownershipMode'=>'exact','version'=>self::VERSION,'sdkVersion'=>1,'minimumBridge'=>'0.7.8','pluginFile'=>__FILE__,'capability'=>'manage_options','tools'=>[['definition'=>$definition,'handler'=>[__CLASS__,'call'],'mutationPolicy'=>'read-only','requiredScopes'=>['wordpress.read'],'capability'=>'manage_options']]]);
 }
 /** 0.3.0: Search Console rows are cached for one hour per site/window to save API quota. */
 private static function gsc_report($days) {
  if (!class_exists('AISEOS_GSC_Client')) return new WP_Error('keyword_research_gsc','SangiT SEO GSC Client chưa khả dụng.');
  $cfg=AISEOS_GSC_Client::config(); $cfg=is_array($cfg)?$cfg:[];
  if (empty($cfg['refresh_token'])||empty($cfg['client_id'])||empty($cfg['client_secret'])) return new WP_Error('keyword_research_gsc','Search Console chưa kết nối đầy đủ.');
  $site=trim((string)($cfg['site_url']??home_url('/')));
  $end=AISEOS_GSC_Client::pt_date('-3 days'); $start=AISEOS_GSC_Client::shift_date($end,-($days-1));
  $cacheKey='sangit_kw_gsc_'.md5($site.'|'.$start.'|'.$end);
  $cached=get_transient($cacheKey);
  if (is_array($cached) && isset($cached['queries'],$cached['pages'])) { $cached['cached']=true; return $cached; }
  $token=AISEOS_GSC_Client::access_token($cfg); if(is_wp_error($token))return $token;
  $queries=AISEOS_GSC_Client::query($site,$start,$end,['query'],5000,$token); if(is_wp_error($queries))return $queries;
  $pages=AISEOS_GSC_Client::query($site,$start,$end,['page'],5000,$token); if(is_wp_error($pages))return $pages;
  $report=['site'=>$site,'start_date'=>$start,'end_date'=>$end,'queries'=>(array)$queries,'pages'=>(array)$pages,'row_cap'=>5000];
  set_transient($cacheKey,$report,self::GSC_CACHE_TTL);
  $report['cached']=false;
  return $report;
 }
 /** Lowercase, accent-free, single-spaced form so "dien lanh dak lak" matches "điện lạnh Đắk Lắk". */
 public static function normalize($text) {
  $t=mb_strtolower((string)$text,'UTF-8');
  $t=str_replace(['đ','Đ'],'d',$t);
  if (function_exists('remove_accents')) $t=remove_accents($t);
  $t=preg_replace('/[^a-z0-9]+/u',' ',$t);
  return trim(preg_replace('/\s+/',' ',(string)$t));
 }
 private static function has_term($normalized,$term) {
  return (bool)preg_match('/(?:^| )'.preg_quote($term,'/').'(?: |$)/',$normalized);
 }
 /** Order matters: local place > explicit how-to > hire/buy > compare > other informational. */
 public static function intent($query) {
  $q=str_replace(['gia dinh','gia tri'],['giadinh','giatri'],self::normalize($query));
  $groups=[
   'local'=>['buon ma thuot','bmt','dak lak','daklak','dac lac','daclac','buon ho','cu bao','tan an','krong pac','krong buk','ea kar','cu mgar','ea hleo','gan day','gan nha','gan toi','quanh day'],
   'informational'=>['cach','la gi','vi sao','tai sao','nguyen nhan','huong dan','meo','ma loi','bang ma loi','co nen','tu sua','tu ve sinh'],
   'transactional'=>['mua','gia','bao nhieu','bao nhieu tien','dat hang','dat mua','chinh hang','khuyen mai','tra gop','o dau','sua','thay','nap gas','bom gas','lap dat','thao lap','di doi','ve sinh','bao duong','bao tri','tho','dich vu','tai nha','uy tin','goi tho'],
   'commercial'=>['nen mua','loai nao','tot nhat','so sanh','danh gia','review','top','tu van'],
   'informational_weak'=>['loi','hong','khong lanh','chay nuoc','keu to','bi']
  ];
  foreach($groups as $intent=>$terms){foreach($terms as $term){if(self::has_term($q,$term))return $intent==='informational_weak'?'informational':$intent;}}
  return 'unclear';
 }
 public static function match_score($query,$seed) {
  $q=' '.self::normalize($query).' '; $s=self::normalize($seed);
  $entities=['may giat'=>['may giat'],'may loc nuoc'=>['may loc nuoc','loc nuoc'],'may lanh'=>['may lanh','dieu hoa','dien lanh'],'tu lanh'=>['tu lanh'],'dieu hoa'=>['dieu hoa','may lanh','dien lanh'],'dien lanh'=>['dien lanh','may lanh','dieu hoa','tu lanh','may giat']];
  foreach($entities as $seedEntity=>$queryEntities){
   if(!self::has_term($s,$seedEntity))continue;
   $found=false;foreach($queryEntities as $queryEntity){if(self::has_term(trim($q),$queryEntity)){$found=true;break;}}
   if(!$found)return 0;
  }
  // Cooling-fault queries need both an AC entity and the symptom, not just "lanh".
  if((self::has_term($s,'may lanh')||self::has_term($s,'dieu hoa'))&&preg_match('/\bkhong (?:lanh|mat)\b/',$s)){
   if(!preg_match('/\b(?:may lanh|dieu hoa)\b/',$q)||!preg_match('/\bkhong (?:lanh|mat)\b/',$q))return 0;
   $s=preg_replace('/\bdieu hoa\b/','may lanh',$s);
   $q=preg_replace('/\bdieu hoa\b/','may lanh',$q);
   $s=preg_replace('/\bkhong mat\b/','khong lanh',$s);
   $q=preg_replace('/\bkhong mat\b/','khong lanh',$q);
  }
  $stop=['may','dien','thiet','san','pham','cua','cho','va','khong','co','khi','nao','can','goi','tho','tai','nha','la','gi','sao','nhu','the','an','toan','kiem','tra','bao','nhieu'];
  $tokens=array_values(array_filter(preg_split('/\s+/',$s,-1,PREG_SPLIT_NO_EMPTY),static function($token)use($stop){return strlen($token)>2&&!in_array($token,$stop,true);}));
  $tokens=array_values(array_unique($tokens));
  $score=0; foreach($tokens as $token){if(false!==strpos($q,' '.$token.' '))$score++;}
  if(count($tokens)>1&&$score<2)return 0;
  if($s!==''&&false!==strpos($q,' '.$s.' '))$score+=2;
  return $score;
 }
 private static function clean_metrics($row) {
  return ['clicks'=>max(0,(int)($row['clicks']??0)),'impressions'=>max(0,(int)($row['impressions']??0)),'ctr'=>max(0.0,(float)($row['ctr']??0)),'position'=>max(0.0,(float)($row['position']??0))];
 }
 public static function is_service_seed($seed) {
  return (bool)preg_match('/^(dich vu|sua|ve sinh|bao duong|bao tri|lap dat|thao lap|nap gas|bom gas|thay|di doi|kiem tra)( |$)/',self::normalize($seed));
 }
 public static function ideas($seed,$type,$region) {
  if($type==='product'){
   $templates=[
    ['pattern'=>'{seed} giá bao nhiêu','intent'=>'transactional'],
    ['pattern'=>'mua {seed} chính hãng','intent'=>'transactional'],
    ['pattern'=>'{seed} loại nào tốt','intent'=>'commercial'],
    ['pattern'=>'so sánh {seed} theo công suất và tính năng','intent'=>'commercial'],
    ['pattern'=>'{seed} có phù hợp nhu cầu sử dụng không','intent'=>'commercial']
   ];
  } elseif(preg_match('/^dich vu( |$)/',self::normalize($seed))){
   // A named service is not a fault symptom. Avoid duplicate service prefixes.
   $templates=[
    ['pattern'=>'{seed} tại nhà','intent'=>'transactional'],
    ['pattern'=>'bảng giá {seed}','intent'=>'transactional'],
    ['pattern'=>'{seed} uy tín','intent'=>'commercial'],
    ['pattern'=>'đặt lịch {seed}','intent'=>'transactional']
   ];
  } elseif(self::is_service_seed($seed)){
   $templates=[
    ['pattern'=>'{seed} tại nhà','intent'=>'transactional'],
    ['pattern'=>'giá {seed}','intent'=>'transactional'],
    ['pattern'=>'{seed} hết bao nhiêu tiền','intent'=>'transactional'],
    ['pattern'=>'thợ {seed} uy tín','intent'=>'transactional'],
    ['pattern'=>'dịch vụ {seed} gần đây','intent'=>'local'],
    ['pattern'=>'cách {seed} đơn giản','intent'=>'informational'],
    ['pattern'=>'khi nào cần {seed}','intent'=>'informational']
   ];
  } else {
   $templates=[
    ['pattern'=>'{seed} là do đâu','intent'=>'informational'],
    ['pattern'=>'nguyên nhân {seed}','intent'=>'informational'],
    ['pattern'=>'cách khắc phục {seed}','intent'=>'informational'],
    ['pattern'=>'kiểm tra {seed} an toàn','intent'=>'informational'],
    ['pattern'=>'{seed} khi nào cần gọi thợ','intent'=>'transactional']
   ];
  }
  if($region!==''&&!self::has_term(self::normalize($seed),self::normalize($region))){
   $templates[]=['pattern'=>'{seed} tại '.$region,'intent'=>'local'];
   if($type==='product'){
    $templates[]=['pattern'=>'mua {seed} tại '.$region,'intent'=>'transactional'];
    $templates[]=['pattern'=>'giá {seed} tại '.$region,'intent'=>'transactional'];
   }
   if(preg_match('/^dak lak$|dak lak/',self::normalize($region))){
    foreach(['Buôn Ma Thuột','Buôn Hồ','Cư Bao','Tân An'] as $locality)$templates[]=['pattern'=>'{seed} tại '.$locality,'intent'=>'local'];
   }
  }
  $out=[];$seen=[];
  foreach($templates as $item){$kw=trim(preg_replace('/\s+/u',' ',str_replace('{seed}',$seed,$item['pattern'])));$k=self::normalize($kw);if(isset($seen[$k]))continue;$seen[$k]=true;$out[]=['keyword'=>$kw,'intent'=>$item['intent'],'evidence'=>'hypothesis_unmeasured','metrics'=>null];}
  return $out;
 }
 /** A primary keyword needs real evidence; one stray impression is not a target. */
 public static function pick_primary($queries) {
  $min=max(1,(int)apply_filters('sangit_wpb_keyword_min_impressions',5));
  foreach((array)$queries as $row){ if((int)$row['impressions']>=$min && $row['intent']!=='unclear') return ['query'=>$row['query'],'confidence'=>'observed','minImpressions'=>$min]; }
  foreach((array)$queries as $row){ if((int)$row['impressions']>=$min) return ['query'=>$row['query'],'confidence'=>'observed_unclear_intent','minImpressions'=>$min]; }
  return ['query'=>null,'confidence'=>'insufficient_data','minImpressions'=>$min];
 }
 /** Public Google Trends Trending Now RSS for Vietnam. Not the restricted Trends keyword-history API. */
 private static function trends_now($seed) {
  $cache='sangit_kw_trends_rss_vn_v2'; $cached=get_transient($cache);
  if(is_array($cached)&&isset($cached['status']))$result=$cached;
  else {
   $url='https://trends.google.com/trending/rss?geo=VN';
   $response=wp_safe_remote_get($url,['timeout'=>4,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>131072,'headers'=>['Accept'=>'application/rss+xml, application/xml, text/xml']]);
   $result=['status'=>'unavailable','trends'=>'unavailable','source'=>'google_trends_trending_now_rss','geo'=>'VN','scope'=>'Vietnam_country_only','topTrending'=>[]];
   if(is_wp_error($response))$result['reason']='network_error';
   elseif((int)wp_remote_retrieve_response_code($response)!==200)$result['reason']='http_'.(int)wp_remote_retrieve_response_code($response);
   elseif(!function_exists('simplexml_load_string'))$result['reason']='xml_parser_unavailable';
   else {
    $body=(string)wp_remote_retrieve_body($response);
    if($body===''||strlen($body)>131072)$result['reason']='empty_or_oversized';
    else {
     $old=libxml_use_internal_errors(true);
     $xml=simplexml_load_string($body,'SimpleXMLElement',LIBXML_NONET);
     libxml_clear_errors(); libxml_use_internal_errors($old);
     if(!$xml||!isset($xml->channel->item))$result['reason']='invalid_rss';
     else {
      $items=[];
      foreach($xml->channel->item as $item){
       if(count($items)>=10)break;
       $title=sanitize_text_field((string)$item->title);
       if($title==='')continue;
       $traffic='';$namespaces=$item->getNamespaces(true);
       if(!empty($namespaces['ht'])){
        $ht=$item->children($namespaces['ht']);
        if(isset($ht->approx_traffic))$traffic=sanitize_text_field((string)$ht->approx_traffic);
       }
       $items[]=['query'=>$title,'trafficBucket'=>$traffic,'publishedAt'=>sanitize_text_field((string)$item->pubDate)];
      }
      if($items){$result=['status'=>'connected_rss','trends'=>'keyword_interest_history_unavailable','source'=>'google_trends_trending_now_rss','geo'=>'VN','scope'=>'Vietnam_country_only','topTrending'=>$items,'dataMeaning'=>'Recent trending search topics, not historical interest for the supplied seed; traffic buckets are approximate.'];}
      else $result['reason']='no_items';
     }
    }
   }
   set_transient($cache,$result,$result['status']==='connected_rss'?30*MINUTE_IN_SECONDS:5*MINUTE_IN_SECONDS);
  }
  $result['relatedToSeed']=[];
  foreach((array)($result['topTrending']??[]) as $item){
   if(self::match_score($item['query'],$seed)>0)$result['relatedToSeed'][]=$item;
  }
  $result['matching']='lexical_only_not_search_demand';
  $result['officialApiAccess']='alpha_required_for_keyword_interest_and_subregion_data';
  return $result;
 }
 public static function call($name,$args) {
  if ('seo.keyword.research' !== $name) return new WP_Error('keyword_research_tool','Unknown keyword research tool.');
  $args=is_array($args)?$args:[]; $seed=sanitize_text_field((string)($args['seed']??''));
  $id=max(0,(int)($args['contentId']??0)); $categoryId=max(0,(int)($args['categoryId']??0));
  $type=sanitize_key((string)($args['targetType']??'')); $region=sanitize_text_field((string)($args['marketRegion']??''));
  $days=max(7,min(90,(int)($args['days']??28))); $limit=max(5,min(30,(int)($args['limit']??20)));
  $content=null; $category=null;
  if($id){
   $p=get_post($id); if(!$p)return new WP_Error('keyword_research_content','Không tìm thấy bài viết/sản phẩm.');
   if(!in_array($p->post_type,['post','page','product'],true))return new WP_Error('keyword_research_type','Chỉ hỗ trợ bài viết, trang hoặc sản phẩm.');
   if($type==='product'&&$p->post_type!=='product')return new WP_Error('keyword_research_type','contentId không phải sản phẩm.');
   if($type==='post'&&!in_array($p->post_type,['post','page'],true))return new WP_Error('keyword_research_type','contentId không phải bài viết/trang.');
   $content=['id'=>$id,'type'=>$p->post_type,'status'=>$p->post_status,'title'=>sanitize_text_field(get_the_title($p)),'url'=>esc_url_raw(get_permalink($p)),'excerpt'=>sanitize_text_field(wp_trim_words(wp_strip_all_tags($p->post_excerpt?:$p->post_content),35,''))];
   if($seed==='')$seed=trim(preg_split('/\s*[:：]\s*/u',$content['title'],2)[0]); if($type==='')$type=$p->post_type==='product'?'product':'post';
  }
  if($categoryId){
   $term=get_term($categoryId,'product_cat'); if(!$term||is_wp_error($term))return new WP_Error('keyword_research_category','Không tìm thấy danh mục sản phẩm.');
   $termUrl=get_term_link($term); if(is_wp_error($termUrl))$termUrl='';
   $category=['id'=>(int)$term->term_id,'name'=>sanitize_text_field($term->name),'slug'=>sanitize_title($term->slug),'description'=>sanitize_text_field(wp_trim_words(wp_strip_all_tags($term->description),40,'')),'productCount'=>max(0,(int)$term->count),'url'=>esc_url_raw($termUrl)];
   if($seed==='')$seed=$term->name; if($type==='')$type='category';
  }
  if($seed==='')return new WP_Error('keyword_research_seed','Cần seed, contentId hoặc categoryId.');
  if($type==='')$type='post';
  if(!in_array($type,['post','product','category'],true))return new WP_Error('keyword_research_type','targetType không hợp lệ.');
  $gsc=self::gsc_report($days); if(is_wp_error($gsc))return $gsc;
  $queries=[]; $pages=[]; $needle=self::normalize($seed);
  foreach($gsc['queries'] as $row){if(!is_array($row))continue;$q=sanitize_text_field((string)(($row['keys'][0]??'')));if($q==='')continue;$score=self::match_score($q,$seed);if($score<1)continue;$m=self::clean_metrics($row);$queries[]=['query'=>$q]+$m+['matchTokens'=>$score,'intent'=>self::intent($q),'evidence'=>'observed_gsc'];}
  usort($queries,static function($a,$b){$opA=(($a['position']>=4&&$a['position']<=20)?1:0);$opB=(($b['position']>=4&&$b['position']<=20)?1:0);if($opA!==$opB)return $opB<=>$opA;$c=$b['impressions']<=>$a['impressions'];return $c?:($b['matchTokens']<=>$a['matchTokens']);});
  $slug=sanitize_title($seed);
  foreach($gsc['pages'] as $row){if(!is_array($row))continue;$url=esc_url_raw((string)(($row['keys'][0]??'')));if($url==='')continue;$match=($content&&untrailingslashit($url)===untrailingslashit($content['url']))||($category&&untrailingslashit($url)===untrailingslashit($category['url']))||($slug!==''&&stripos($url,$slug)!==false);if(!$match)continue;$pages[]=['url'=>$url]+self::clean_metrics($row)+['evidence'=>'observed_gsc'];}
  $clusters=['informational'=>[],'commercial'=>[],'transactional'=>[],'local'=>[],'unclear'=>[]];foreach($queries as $row)$clusters[$row['intent']][]=$row;
  $related=[];
  if(function_exists('get_posts')){
   $queryArgs=['post_type'=>$type==='product'||$type==='category'?'product':['post','page'],'post_status'=>'publish','posts_per_page'=>40,'s'=>$seed,'fields'=>'ids','no_found_rows'=>true];
   if($categoryId)$queryArgs['tax_query']=[['taxonomy'=>'product_cat','field'=>'term_id','terms'=>[$categoryId]]];
   $ids=get_posts($queryArgs);
   foreach((array)$ids as $other){$other=(int)$other;if($other===$id)continue;$title=self::normalize(wp_strip_all_tags(get_the_title($other)));if(self::match_score($title,$seed)<1)continue;if(($type==='product'||$type==='category')&&self::has_term($needle,'may lanh')&&false===strpos(' '.$title.' ',' may lanh '))continue;$related[]=['id'=>$other,'title'=>sanitize_text_field(get_the_title($other)),'url'=>esc_url_raw(get_permalink($other))];if(count($related)>=8)break;}
  }
  $adsResearch=class_exists('SangIT_WPB_Google_Ads_Keywords')?SangIT_WPB_Google_Ads_Keywords::research($seed,$region,$limit):['status'=>'not_connected','searchVolumeAndCompetition'=>'unavailable','region'=>$region,'geoTarget'=>null,'keywordIdeas'=>[],'requires'=>'Google Ads API connector is unavailable.'];
  $trendsResearch=self::trends_now($seed);
  $primary=self::pick_primary($queries);
  return [
   'schema'=>'sangit-wpb-keyword-research/v3',
   'target'=>['type'=>$type,'seed'=>$seed,'content'=>$content,'category'=>$category,'marketRegion'=>$region],
   'period'=>['days'=>$days,'start_date'=>$gsc['start_date'],'end_date'=>$gsc['end_date']],
   'sources'=>[
    'searchConsole'=>['status'=>'connected','cached'=>!empty($gsc['cached']),'rowsScanned'=>count($gsc['queries']),'rowCap'=>$gsc['row_cap'],'queryRowsMatched'=>count($queries),'pageRowsMatched'=>count($pages),'metrics'=>'clicks, impressions, CTR, average position','matching'=>'accent-insensitive'],
    'googleAdsKeywordPlanner'=>$adsResearch,
    'googleTrends'=>$trendsResearch
   ],
   'observed'=>['gscQueries'=>array_slice($queries,0,$limit),'matchingPages'=>array_slice($pages,0,$limit),'intentClusters'=>$clusters],
   'hypotheses'=>['keywordIdeas'=>self::ideas($seed,$type==='post'?'post':'product',$region),'seedKind'=>self::is_service_seed($seed)?'service':($type==='post'?'topic':'product'),'evidence'=>'Generated from seed modifiers; not measured search demand. Validate before use.'],
   'recommendations'=>['primaryKeyword'=>$primary['query'],'primaryConfidence'=>$primary['confidence'],'primaryMinImpressions'=>$primary['minImpressions'],'seedCandidate'=>$primary['query']===null?$seed:null,'title'=>'Write the title around the primary observed query when one meets the evidence threshold; otherwise treat the seed as an unvalidated topic and verify product/content facts first.','outline'=>'Group supporting observed queries by intent; use hypothesis ideas only when they fit the page.','internalLinks'=>$related,'antiStuffing'=>'Use one primary topic, relevant variants naturally, and do not repeat exact-match phrases unnaturally.'],
   'dataLimits'=>['searchVolume'=>($adsResearch['status']==='connected'?'google_ads_historical_metrics':'unavailable_without_Google_Ads_API_authorization'),'keywordDifficulty'=>'not_provided_by_GSC_or_Google_Ads','paidCompetitionIsNotSeoDifficulty'=>true,'gscTopRowsOnly'=>true,'noImpressionsDoNotMeanNoDemand'=>true,'readOnly'=>true,'credentialsExposed'=>false]
  ];
 }
}
SangIT_WPB_Keyword_Research::init();
}
