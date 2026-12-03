<?php
defined('ABSPATH') || exit;
/** QA-only, current stored content observations. Trusted server manifest only, not request body.
 * No hooks, writes, outbound HTTP, AI or clearance. Existing WP read helpers may touch object cache.
 */
final class AISEOS_SEO_Content_Evidence_Preview {
    const MAX_POSTS=12;
    const MAX_HTML=262144;
    const MAX_BATCH=3145728;
    const MAX_AGE=900;
    private static function blocked($reason){return ['status'=>'blocked','reason'=>$reason,'read_only'=>true,'execution_allowed'=>false];}
    private static function sha($s){return is_string($s)&&preg_match('/^[a-f0-9]{64}$/D',$s);}
    private static function url($s){
        return is_string($s)&&strlen($s)<=2048&&preg_match('~^https://sangit\.vn/[a-z0-9-]+\.html$~D',$s);
    }
    private static function match_post($p,$m){
        return is_object($p)&&(int)($p->ID??0)===$m['id']&&($p->post_type??null)==='post'&&($p->post_status??null)==='publish'
            &&empty($p->post_password)&&is_string($p->post_title??null)&&strlen($p->post_title)<=512&&preg_match('//u',$p->post_title)
            &&hash_equals($m['title_sha'],hash('sha256',$p->post_title))&&get_permalink($p)===$m['url']
            &&is_string($p->post_content??null)&&strlen($p->post_content)<=self::MAX_HTML&&preg_match('//u',$p->post_content)
            &&hash_equals($m['content_sha'],hash('sha256',$p->post_content));
    }
    private static function sources($html){
        if(!class_exists('DOMDocument')||!function_exists('libxml_use_internal_errors')||preg_match('/<!\s*(?:DOCTYPE|ENTITY)|<\?xml/i',$html))return null;
        $prev=libxml_use_internal_errors(true);
        try{
            $dom=new DOMDocument('1.0','UTF-8');$dom->resolveExternals=false;$dom->substituteEntities=false;$dom->validateOnParse=false;
            if(!$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING))return null;
            $count=0;$external=0;$query=0;$domains=[];
            foreach($dom->getElementsByTagName('a') as $a){
                if(!$a->hasAttribute('href'))continue;
                for($p=$a->parentNode;$p!==null;$p=$p->parentNode)if(in_array(strtolower($p->nodeName),['script','style','template','noscript','head','svg','math'],true))continue 2;
                $href=$a->getAttribute('href');
                if(++$count>200||strlen($href)>2048||!preg_match('//u',$href))return null;
                $u=parse_url($href);
                if(!is_array($u)||!in_array(strtolower($u['scheme']??''),['http','https'],true)||isset($u['user'])||isset($u['pass'])||isset($u['port']))continue;
                $host=strtolower($u['host']??'');
                if(!$host||$host==='sangit.vn'||!preg_match('/^[a-z0-9.-]+$/D',$host))continue;
                $external++;if(isset($u['query']))$query++;$domains[$host]=true;
            }
            ksort($domains,SORT_STRING);
            return ['external_href_count'=>$external,'query_href_count'=>$query,'hosts'=>array_keys($domains),'complete'=>false,'claims_verified'=>false];
        }catch(Throwable $e){return null;}
        finally{libxml_clear_errors();libxml_use_internal_errors($prev);}
    }
    /** Manifest timestamps and hashes are observations, not cryptographic authentication. No public endpoint. */
    public static function collect(int $now,array $manifest): array {
        if($now<=0||!$manifest||count($manifest)>self::MAX_POSTS||home_url('/')!=='https://sangit.vn/'
            ||!class_exists('AISEOS_SEO_Content_Intent')||!class_exists('AISEOS_SEO_Content_Readiness')
            ||!class_exists('AISEOS_SEO_Topic_Map_Preview')||!class_exists('AISEOS_SEO_Site_Config')
            ||!function_exists('mb_strtolower')||!class_exists('SangIT_P3_QA_Decision'))return self::blocked('scope_or_dependency');
        $seen=[];$urls=[];$bytes=0;$rows=[];$posts=[];
        foreach($manifest as $m){
            if(!is_array($m)||!is_int($m['id']??null)||$m['id']<=0||isset($seen[$m['id']])||!self::url($m['url']??null)
                ||isset($urls[$m['url']])||!self::sha($m['title_sha']??null)||!self::sha($m['content_sha']??null)
                ||!is_int($m['observed_at']??null)||$m['observed_at']<=0||$m['observed_at']>$now||$now-$m['observed_at']>self::MAX_AGE)return self::blocked('invalid_manifest');
            $seen[$m['id']]=['id'=>$m['id'],'url'=>$m['url'],'title_sha'=>$m['title_sha'],'content_sha'=>$m['content_sha'],'observed_at'=>$m['observed_at']];
            $urls[$m['url']]=true;
        }
        ksort($seen,SORT_NUMERIC);
        try{
            $public=(string)get_option('blog_public','0')==='1';$noindex=array_fill_keys(AISEOS_SEO_Site_Config::noindex_ids(),true);
            foreach($seen as $id=>$m){
                $p=get_post($id);
                if(!self::match_post($p,$m))return self::blocked('identity_or_content_drift');
                $bytes+=strlen($p->post_content);if($bytes>self::MAX_BATCH)return self::blocked('batch_limit');
                $tax=wp_get_object_terms($id,'category',['fields'=>'names','number'=>11,'orderby'=>'term_id','order'=>'ASC']);
                if(!is_array($tax)||count($tax)>10)return self::blocked('taxonomy_incomplete');
                foreach($tax as $t)if(!is_string($t)||strlen($t)>128||!preg_match('//u',$t))return self::blocked('invalid_taxonomy');
                $robots=get_post_meta($id,'_aiseos_robots',true);
                $excluded=!$public||isset($noindex[$id])||(is_array($robots)&&!empty($robots['noindex']));
                $intent=AISEOS_SEO_Content_Intent::detect($p);
                $rows[]=['id'=>$id,'type'=>'post','status'=>'publish','url'=>$m['url'],'title'=>$p->post_title,'taxonomy'=>$tax,'indexable'=>$excluded?false:null,'editorial_intent'=>$intent['type']];
                $posts[$id]=['intent'=>$intent['type'],'claim_signal'=>AISEOS_SEO_Content_Intent::needs_primary_source($p,$intent),'sources'=>self::sources($p->post_content),'excluded'=>$excluded];
            }
            $map=AISEOS_SEO_Topic_Map_Preview::preview($rows,'sangit.vn');
            if(($map['status']??null)!=='preview'||($map['accepted_count']??null)!==count($seen)||!empty($map['rejected']))return self::blocked('classification_rejected');
            $out=[];
            foreach($map['clusters'] as $cluster)foreach($cluster as $item){
                $id=$item['id'];$m=$seen[$id];$o=$posts[$id];
                // Existing readiness reads the post again; before/after guards are observational, not transactional.
                if(!self::match_post(get_post($id),$m))return self::blocked('identity_or_content_drift');
                $ready=AISEOS_SEO_Content_Readiness::audit_post($id);
                if(!self::match_post(get_post($id),$m))return self::blocked('identity_or_content_drift');
                $role=$item['evidence']==='taxonomy_candidate'?'review':$item['role'];
                if($o['excluded'])$role='excluded_noindex';
                $decision=SangIT_P3_QA_Decision::decide(['scope'=>'server_owned_preview','identity_bound'=>true,'fresh'=>true,'source_hash_matches'=>true,
                    'eligible'=>!$o['excluded'],'topic_role'=>$role,'duplicate_scan_complete'=>false]);
                $out[$id]=['id'=>$id,'content_sha'=>$m['content_sha'],'topic'=>$item['topic'],'role'=>$role,'editorial_intent'=>$o['intent'],
                    'readiness_score'=>$ready['score']??null,'headings'=>$ready['headings']??null,'claim_signal'=>$o['claim_signal'],
                    'source_observation'=>$o['sources'],'facts_verified'=>false,'duplicate_intent_verified'=>false,'need_verified'=>false,'decision'=>$decision];
            }
            ksort($out,SORT_NUMERIC);
            return ['status'=>'preview','read_only'=>true,'execution_allowed'=>false,'snapshot'=>hash('sha256',serialize($seen)),
                'attempted'=>count($seen),'observed'=>count($out),'duplicate_scope_complete'=>false,'facts_verified'=>false,'rows'=>array_values($out)];
        }catch(Throwable $e){return self::blocked('observation_failed');}
    }
}
