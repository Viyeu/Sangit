<?php
defined('ABSPATH') || exit;
/**
 * P4A offline evidence boundary. Trusted server-side inputs only.
 * No registration, I/O, provider calls, cache refresh, persistence or execution.
 * An observation is not proof of semantic equivalence, factual truth or demand.
 */
final class AISEOS_SEO_P4_Evidence_Review {
    private const ROUTES=[
        71561=>'https://sangit.vn/may-lanh-khong-nhan-remote-kiem-tra.html',
        71294=>'https://sangit.vn/dieu-hoa-co-mui-hoi-kiem-tra.html',
        71249=>'https://sangit.vn/che-do-dry-dieu-hoa-khi-nao-dung.html',
        71211=>'https://sangit.vn/dieu-hoa-bat-lai-khong-chay-ngay.html',
        71080=>'https://sangit.vn/dieu-hoa-nho-nuoc-trong-phong.html',
        70869=>'https://sangit.vn/dieu-hoa-chay-nhung-phong-lau-mat.html',
        70426=>'https://sangit.vn/so-sanh-dieu-hoa-daikin-panasonic-lg.html',
        70383=>'https://sangit.vn/ma-loi-dieu-hoa-cac-hang.html',
        70380=>'https://sangit.vn/huong-dan-su-dung-dieu-hoa-panasonic.html',
        71152=>'https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html',
        71801=>'https://sangit.vn/may-say-tu-tang-thoi-gian.html',
        71604=>'https://sangit.vn/tds-thap-co-chac-nuoc-sach.html',
    ];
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
        if($now<=0||!is_int($article['id']??null)||!isset(self::ROUTES[$article['id']])||!self::sha($article['content_sha']??null)||
            ($article['url']??null)!==self::ROUTES[$article['id']]||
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
                    !in_array($r[2]??null,['supported','supported_at_observation','supported_general','first_party_only','partial','unverified','unsupported','conflict','pending'],true))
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
                'pilot_id_seen_in_supplied_inventory'=>$membership,'historical_or_supplied_observation_only'=>true,'scope_complete'=>false],
            'claims'=>$claim,'demand'=>$demand,'duplicate_intent_verified'=>false,'facts_verified'=>false,'need_verified'=>false];
    }
}
