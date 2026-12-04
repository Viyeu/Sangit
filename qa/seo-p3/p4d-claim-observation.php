<?php
defined('ABSPATH') || exit;
/** P4D: review the existing selected-claim archive, not a truth-verification service.
 * Trusted offline inputs only. No HTTP, AI, writes, hooks or execution clearance.
 * Date-only historical evidence cannot establish current price or safety clearance.
 */
final class AISEOS_SEO_P4_Claim_Observation {
    private const STATUS=['supported','supported_at_observation','supported_general','first_party_only','partial','pending','unverified','unsupported','conflict'];
    private const HOSTS=['manufacturer'=>['www.daikin.com.vn','www.daikin.com'],
        'manufacturer_portal'=>['digital-manual.daikin.com.vn'],'woocommerce'=>['sangit.vn'],'site_service'=>['sangit.vn']];
    private static function result(string $status,string $reason,array $extra=[]): array {
        return array_merge(['status'=>$status,'reason'=>$reason,'read_only'=>true,'execution_allowed'=>false,
            'decision'=>'NO_OP','facts_verified'=>false,'required_claims_covered'=>false,'safety_review_pass'=>false,
            'need_verified'=>false,'duplicate_intent_verified'=>false,'source_retrieved_now'=>false],$extra);
    }
    private static function sha($s): bool {return is_string($s)&&preg_match('/^[a-f0-9]{64}$/D',$s)===1;}
    private static function text($s,int $max): bool {return is_string($s)&&trim($s)!==''&&strlen($s)<=$max&&preg_match('//u',$s)===1;}
    private static function source($kind,$url,$status): bool {
        if($kind==='none')return $url===null&&in_array($status,['pending','unverified'],true);
        if(!is_string($kind)||!isset(self::HOSTS[$kind])||!self::text($url,2048)||preg_match('/[\x00-\x20\\\\]/',$url))return false;
        $u=parse_url($url);
        return is_array($u)&&($u['scheme']??null)==='https'&&in_array($u['host']??null,self::HOSTS[$kind],true)
            &&!isset($u['user'])&&!isset($u['pass'])&&!isset($u['port'])&&!isset($u['query'])&&!isset($u['fragment'])
            &&isset($u['path'])&&strpos($u['path'],'/')===0;
    }
    public static function inspect(int $now,array $article,?array $archive): array {
        if(!class_exists('AISEOS_SEO_P4_Evidence_Review',false))return self::result('blocked','dependency_missing');
        $b=AISEOS_SEO_P4_Evidence_Review::review($now,$article,['page_ids'=>[],'reported_total'=>0,'page_size'=>100]);
        if(($b['status']??null)!=='review')return self::result('blocked','article_binding');
        if($archive===null)return self::result('missing','no_claim_archive');
        $date=$archive['observed_date']??null;
        if(($archive['schema']??null)!=='sangit-p3-claim-observations/1'||($archive['scope']??null)!=='selected_claims_manual_review_only'||
            ($archive['all_claims_covered']??null)!==false||($archive['execution_allowed']??null)!==false||
            ($archive['duplicate_scope_complete']??null)!==false||!is_string($date)||!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$date,$m)||
            !checkdate((int)$m[2],(int)$m[3],(int)$m[1])||$date>(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Y-m-d')||
            !is_array($archive['articles']??null)||count($archive['articles'])>12)return self::result('blocked','archive_contract');
        $seen=[];$selected=null;
        foreach($archive['articles'] as $a){
            if(!is_array($a)||!is_int($a['id']??null)||$a['id']<1||isset($seen[$a['id']])||!self::sha($a['content_sha']??null)||
                !is_array($a['claims']??null)||count($a['claims'])>100)return self::result('blocked','archive_article_contract');
            $seen[$a['id']]=true;
            if($a['id']===$article['id'])$selected=$a;
        }
        if($selected===null)return self::result('missing','article_not_reviewed');
        if(!hash_equals($article['content_sha'],$selected['content_sha']))return self::result('blocked','content_drift');
        $ids=[];$counts=array_fill_keys(self::STATUS,0);$items=[];
        foreach($selected['claims'] as $r){
            if(!is_array($r)||array_keys($r)!==range(0,5)||!is_string($r[0])||!preg_match('/^[a-z0-9_-]{1,80}$/D',$r[0])||
                isset($ids[$r[0]])||!self::text($r[1],2048)||!in_array($r[2],self::STATUS,true)||!self::text($r[5],4096)||
                !self::source($r[3],$r[4],$r[2]))return self::result('blocked','claim_contract');
            $ids[$r[0]]=true;$counts[$r[2]]++;
            $priority=$r[0]==='electrical_safety'?'safety_review':($r[2]==='supported_at_observation'||$r[3]==='woocommerce'?'dynamic_recheck':($r[2]==='conflict'||$r[2]==='unsupported'?'conflict_review':'editorial_review'));
            $items[]=['claim_id'=>$r[0],'archived_status'=>$r[2],'source_kind'=>$r[3],
                'source_url_sha'=>$r[4]===null?null:hash('sha256',$r[4]),'priority'=>$priority,
                'current_fact_verified'=>false];
        }
        return self::result('observed','selected_claim_archive_only',[
            'article_id'=>$article['id'],'content_sha'=>$article['content_sha'],'observed_date'=>$date,
            'timestamp_precision'=>'date_only','claim_count'=>count($items),'status_counts'=>$counts,'claims'=>$items,
            'all_claims_covered'=>false,'source_content_hash_verified'=>false,'dynamic_price_current'=>false]);
    }
}
