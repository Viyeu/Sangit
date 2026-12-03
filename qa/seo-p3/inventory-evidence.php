<?php
defined('ABSPATH') || exit;
/** QA-only inventory boundary. Stable ID membership is NOT semantic duplicate clearance.
 * No registration, writes, network, cache refresh or arbitrary query input.
 */
final class AISEOS_SEO_Content_Inventory_Evidence {
    const LIMIT=5000;
    const STATUSES=['publish','draft','pending','future','private'];
    private static function blocked($reason){return ['status'=>'blocked','reason'=>$reason,'read_only'=>true,'execution_allowed'=>false,'duplicate_scope_complete'=>false];}
    public static function reconcile_pages(array $pages,int $total,int $size=100): array {
        if($total<0||$total>self::LIMIT||$size<1||$size>100||count($pages)!==(int)ceil($total/$size))return self::blocked('page_accounting');
        $counts=[];$rows=0;
        foreach(array_values($pages) as $i=>$ids){
            if(!is_array($ids)||count($ids)!==min($size,$total-$i*$size))return self::blocked('page_accounting');
            foreach($ids as $id){
                if(!is_int($id)||$id<1)return self::blocked('invalid_id');
                $counts[$id]=($counts[$id]??0)+1;$rows++;
            }
        }
        $duplicates=count(array_filter($counts,static function($n){return $n>1;}));
        return ['status'=>$duplicates?'blocked':'observed','reason'=>$duplicates?'duplicate_inventory_ids':'membership_observed_only','rows'=>$rows,
            'unique_ids'=>count($counts),'duplicate_ids'=>$duplicates,'duplicate_occurrences'=>$rows-count($counts),
            'read_only'=>true,'execution_allowed'=>false,'duplicate_scope_complete'=>false];
    }
    private static function membership(){
        if(home_url('/')!=='https://sangit.vn/')return null;
        $out=[];$seen=[];$count=0;
        foreach(self::STATUSES as $status){
            $remaining=self::LIMIT-$count;
            $ids=get_posts(['post_type'=>'post','post_status'=>$status,'posts_per_page'=>$remaining+1,'fields'=>'ids',
                'orderby'=>'ID','order'=>'ASC','no_found_rows'=>true,'ignore_sticky_posts'=>true,'suppress_filters'=>true,
                'cache_results'=>false,'update_post_meta_cache'=>false,'update_post_term_cache'=>false]);
            if(!is_array($ids)||count($ids)>$remaining)return null;
            $out[$status]=[];$prev=0;
            foreach($ids as $raw){
                if(is_int($raw))$id=$raw;
                elseif(is_string($raw)&&preg_match('/^[1-9][0-9]*$/D',$raw)&&(string)(int)$raw===$raw)$id=(int)$raw;
                else return null;
                if($id<=$prev||isset($seen[$id]))return null;
                $out[$status][]=$id;$prev=$id;$seen[$id]=true;$count++;
            }
        }
        return $out;
    }
    public static function observe(int $now,array $manifest): array {
        if(!class_exists('AISEOS_SEO_Content_Evidence_Preview')||!$manifest||count($manifest)>12)return self::blocked('scope_or_dependency');
        try{
            $first=self::membership();if($first===null)return self::blocked('inventory_invalid_or_limit');
            $published=array_fill_keys($first['publish'],true);
            foreach($manifest as $m)if(!is_array($m)||!is_int($m['id']??null)||!isset($published[$m['id']]))return self::blocked('pilot_outside_published_inventory');
            $r=AISEOS_SEO_Content_Evidence_Preview::collect($now,$manifest);
            if(($r['status']??null)!=='preview')return $r;
            $second=self::membership();
            if($second===null||$first!==$second)return self::blocked('inventory_membership_drift');
            if(($r['duplicate_scope_complete']??null)!==false||($r['facts_verified']??null)!==false||($r['execution_allowed']??null)!==false)return self::blocked('unexpected_clearance');
            foreach($r['rows'] as $row)if(($row['decision']['action']??null)!=='NO_OP'||($row['decision']['execution_allowed']??null)!==false)return self::blocked('unexpected_decision');
            // Do not expose unpublished IDs or titles. Scope excludes page/product/custom post types.
            $r['inventory']=['counts'=>array_map('count',$first),'membership_sha'=>hash('sha256',serialize($first)),
                'scope'=>'post_five_explicit_statuses','membership_repeated_equal'=>true,'not_transactional'=>true,
                'semantic_duplicate_verified'=>false,'full_metadata_or_body_hash_coverage'=>false];
            return $r;
        }catch(Throwable $e){return self::blocked('inventory_observation_failed');}
    }
}
