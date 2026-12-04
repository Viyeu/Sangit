<?php
defined('ABSPATH') || exit;
/** Offline GSC evidence adapter. Trusted server envelope, not HTTP request input.
 * No API, cache, persistence, registration, credentials or decision clearance.
 * Historical query/page metrics do not prove demand, intent, or historical body identity.
 */
final class AISEOS_SEO_P4_GSC_Observation {
    const CAP=5000;
    private static function result(string $status,string $reason,array $extra=[]): array {
        return array_merge(['status'=>$status,'reason'=>$reason,'read_only'=>true,'execution_allowed'=>false,
            'need_verified'=>false,'duplicate_intent_verified'=>false,'facts_verified'=>false,'decision'=>'NO_OP',
            'coverage_complete'=>false,'historical_body_verified'=>false],$extra);
    }
    private static function date($v): bool {
        return is_string($v)&&preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$v,$m)===1&&checkdate((int)$m[2],(int)$m[3],(int)$m[1]);
    }
    private static function count_value($v): ?int {
        if(is_int($v)&&$v>=0&&$v<=1000000000000)return $v;
        if(is_float($v)&&is_finite($v)&&$v>=0&&$v<=1000000000000&&floor($v)===$v)return (int)$v;
        return null;
    }
    public static function inspect(int $now,array $article,?array $snapshot): array {
        if(!class_exists('AISEOS_SEO_P4_Evidence_Review',false))return self::result('blocked','dependency_missing');
        if($now<=0||!is_int($article['id']??null)||$article['id']<1||
            !is_string($article['content_sha']??null)||!preg_match('/^[a-f0-9]{64}$/D',$article['content_sha'])||
            !is_string($article['url']??null)||!preg_match('~^https://sangit\.vn/[a-z0-9-]+\.html$~D',$article['url'])||
            !is_int($article['observed_at']??null)||$article['observed_at']<=0||$article['observed_at']>$now||
            $now-$article['observed_at']>900)return self::result('blocked','article_binding');
        // Reuse P4A exact ID/route guard via a minimal empty observation, never invent inventory membership.
        $bound=AISEOS_SEO_P4_Evidence_Review::review($now,$article,['page_ids'=>[],'reported_total'=>0,'page_size'=>100]);
        if(($bound['status']??null)!=='review')return self::result('blocked','pilot_binding');
        if($snapshot===null)return self::result('missing','no_query_page_snapshot');
        if(($snapshot['schema']??null)!=='sangit-gsc-query-page-observation/1'||
            ($snapshot['source']??null)!=='gsc_search_analytics'||
            ($snapshot['property']??null)!=='https://sangit.vn/'||
            ($snapshot['dimensions']??null)!==['query','page']||
            ($snapshot['search_type']??null)!=='web'||($snapshot['data_state']??null)!=='final'||
            ($snapshot['aggregation_type']??null)!=='byPage'||
            !self::date($snapshot['start']??null)||!self::date($snapshot['end']??null)||$snapshot['start']>$snapshot['end']||
            !is_int($snapshot['collected_at']??null)||$snapshot['collected_at']<=0||$snapshot['collected_at']>$now||
            $now-$snapshot['collected_at']>86400||!is_int($snapshot['row_limit']??null)||$snapshot['row_limit']<1||$snapshot['row_limit']>self::CAP||
            !is_array($snapshot['rows']??null)||count($snapshot['rows'])>$snapshot['row_limit'])
            return self::result('blocked','snapshot_contract');
        // GSC dates are Pacific calendar dates. Require at least three calendar days of lag.
        $pt=new DateTimeZone('America/Los_Angeles');
        $day=(new DateTimeImmutable('@'.$snapshot['collected_at']))->setTimezone($pt)->setTime(0,0);
        if($snapshot['end']>$day->modify('-3 days')->format('Y-m-d'))return self::result('blocked','reporting_lag');
        $start=new DateTimeImmutable($snapshot['start'].'T00:00:00Z');
        $end=new DateTimeImmutable($snapshot['end'].'T00:00:00Z');
        $days=(int)$start->diff($end)->days+1;
        if($days<7||$days>90)return self::result('blocked','window');
        $rows=[];$seen=[];$positive=0;$zero=0;$foreign=0;
        foreach($snapshot['rows'] as $r){
            if(!is_array($r)||!is_array($r['keys']??null)||array_keys($r['keys'])!==[0,1]||
                !is_string($r['keys'][0])||trim($r['keys'][0])===''||strlen($r['keys'][0])>512||!preg_match('//u',$r['keys'][0])||
                !is_string($r['keys'][1])||strlen($r['keys'][1])>2048||!preg_match('//u',$r['keys'][1]))return self::result('blocked','row_contract');
            $q=$r['keys'][0];$page=$r['keys'][1];
            $impr=self::count_value($r['impressions']??null);$clicks=self::count_value($r['clicks']??null);
            if($impr===null||$clicks===null||$clicks>$impr)return self::result('blocked','row_metrics');
            $key=hash('sha256',serialize([$q,$page]));
            if(isset($seen[$key]))return self::result('blocked','duplicate_pair');
            $seen[$key]=true;
            if($page!==$article['url']){$foreign++;continue;}
            if($impr>0)$positive++;else $zero++;
            // Do not expose raw queries to preview consumers or sum privacy-filtered top rows.
            $rows[]=['query_sha'=>hash('sha256',$q),'impressions'=>$impr,'clicks'=>$clicks];
        }
        usort($rows,static function($a,$b){return $b['impressions']<=>$a['impressions']?:strcmp($a['query_sha'],$b['query_sha']);});
        return self::result('observed',$positive?'positive_observation':($zero?'zero_observation_not_absence':'no_matching_rows_not_absence'),[
            'article_id'=>$article['id'],'article_content_sha'=>$article['content_sha'],'days'=>$days,'start'=>$snapshot['start'],'end'=>$snapshot['end'],
            'collected_at'=>$snapshot['collected_at'],'matched_rows'=>count($rows),'positive_rows'=>$positive,'zero_rows'=>$zero,
            'other_page_rows'=>$foreign,'row_limit_reached'=>count($snapshot['rows'])===$snapshot['row_limit'],
            'sample'=>array_slice($rows,0,20),'aggregation'=>'query_page_only_no_total','provenance'=>'trusted_supplied_observation_only']);
    }
}
