<?php
defined('ABSPATH') || exit;
/**
 * P4A offline evidence boundary. Trusted server-side inputs only.
 * No registration, I/O, provider calls, cache refresh, persistence or execution.
 * An observation is not proof of semantic equivalence, factual truth or demand.
 */
final class AISEOS_SEO_P4_Evidence_Review {
    private const IDS=[70380,70383,70426,70869,71080,71152,71211,71249,71294,71561,71604,71801];
    private static function sha($v): bool {return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
    private static function blocked(string $reason): array {
        return ['status'=>'blocked','reason'=>$reason,'read_only'=>true,'execution_allowed'=>false,
            'duplicate_intent_verified'=>false,'facts_verified'=>false,'need_verified'=>false,'decision'=>'NO_OP'];
    }
    private static function day($v): bool {
        if(!is_string($v)||!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$v,$m))return false;
        return checkdate((int)$m[2],(int)$m[3],(int)$m[1]);
    }
    public static function review(int $now,array $article,array $inventory,?array $claims=null,?array $gsc=null): array {
        if($now<=0||!in_array($article['id']??null,self::IDS,true)||!self::sha($article['content_sha']??null)||
            !is_string($article['url']??null)||!preg_match('~^https://sangit\.vn/[a-z0-9-]+\.html$~D',$article['url'])||
            !is_int($article['observed_at']??null)||$article['observed_at']<=0||$article['observed_at']>$now||
            $now-$article['observed_at']>900)return self::blocked('article_binding');
        if(!class_exists('AISEOS_SEO_Content_Inventory_Evidence',false)||
            !is_array($inventory['page_ids']??null)||!is_int($inventory['reported_total']??null)||!is_int($inventory['page_size']??null))
            return self::blocked('inventory_contract');
        $i=AISEOS_SEO_Content_Inventory_Evidence::reconcile_pages($inventory['page_ids'],$inventory['reported_total'],$inventory['page_size']);
        if(!isset($i['rows'],$i['unique_ids'],$i['duplicate_occurrences']))return self::blocked('inventory_invalid');
        $membership=false;foreach($inventory['page_ids'] as $page)if(in_array($article['id'],$page,true))$membership=true;
        $claim=['status'=>'missing','count'=>0,'supported'=>0,'partial_or_unresolved'=>0,'observed_only'=>true];
        if($claims!==null){
            if(($claims['id']??null)!==$article['id']||!self::sha($claims['content_sha']??null)||
                !hash_equals($article['content_sha'],$claims['content_sha'])||!is_array($claims['claims']??null)||
                count($claims['claims'])>100)return self::blocked('claim_binding');
            $seen=[];$supported=0;
            foreach($claims['claims'] as $r){
                if(!is_array($r)||!is_string($r[0]??null)||!preg_match('/^[a-z0-9_-]{1,80}$/D',$r[0])||isset($seen[$r[0]])||
                    !in_array($r[2]??null,['supported','supported_at_observation','partial','unverified','unsupported','conflict','pending'],true))
                    return self::blocked('claim_contract');
                $seen[$r[0]]=true;
                if(in_array($r[2],['supported','supported_at_observation'],true))$supported++;
            }
            $claim=['status'=>count($seen)?'selected_claims_only':'missing','count'=>count($seen),'supported'=>$supported,
                'partial_or_unresolved'=>count($seen)-$supported,'observed_only'=>true];
        }
        $demand=['status'=>'missing','impressions'=>null,'clicks'=>null,'observed_only'=>true];
        if($gsc!==null){
            if(($gsc['source']??null)!=='gsc_query_page_observation'||($gsc['property']??null)!=='https://sangit.vn/'||
                ($gsc['page']??null)!==$article['url']||($gsc['content_sha']??null)!==$article['content_sha']||
                ($gsc['data_state']??null)!=='final'||($gsc['search_type']??null)!=='web'||
                !is_string($gsc['query']??null)||trim($gsc['query'])===''||strlen($gsc['query'])>512||!preg_match('//u',$gsc['query'])||
                !self::day($gsc['start']??null)||!self::day($gsc['end']??null)||$gsc['start']>$gsc['end']||
                !is_int($gsc['collected_at']??null)||$gsc['collected_at']<=0||$gsc['collected_at']>$now||$now-$gsc['collected_at']>86400||
                $gsc['end']>gmdate('Y-m-d',$gsc['collected_at'])||
                !is_int($gsc['impressions']??null)||$gsc['impressions']<0||!is_int($gsc['clicks']??null)||
                $gsc['clicks']<0||$gsc['clicks']>$gsc['impressions'])return self::blocked('gsc_contract');
            $days=(int)((strtotime($gsc['end'].' UTC')-strtotime($gsc['start'].' UTC'))/86400)+1;
            if($days<7||$days>90)return self::blocked('gsc_window');
            $demand=['status'=>$gsc['impressions']>0?'positive_observation':'zero_observation_not_absence',
                'impressions'=>$gsc['impressions'],'clicks'=>$gsc['clicks'],'days'=>$days,'observed_only'=>true];
        }
        return ['status'=>'review','read_only'=>true,'execution_allowed'=>false,'decision'=>'NO_OP',
            'inventory'=>['rows'=>$i['rows'],'unique_ids'=>$i['unique_ids'],'duplicate_occurrences'=>$i['duplicate_occurrences'],
                'pilot_id_seen'=>$membership,'scope_complete'=>false],
            'claims'=>$claim,'demand'=>$demand,'duplicate_intent_verified'=>false,'facts_verified'=>false,'need_verified'=>false];
    }
}
