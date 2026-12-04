<?php
defined('ABSPATH') || exit;
/** P5B QA-only GSC fixture normalization. No live provider or credential access.
 * Digest comparisons check consistency with a supplied manifest, not producer authenticity.
 * Synthetic evidence cannot be promoted to production evidence by this class.
 */
final class AISEOS_SEO_P5_GSC_Fixture {
    private const URL='https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html';
    private const CAP=1048576;
    private static function blocked(string $reason): array {
        return ['status'=>'blocked','reason'=>$reason,'synthetic'=>true,'live_eligible'=>false,'producer_authenticated'=>false,
            'read_only'=>true,'execution_allowed'=>false,'need_verified'=>false,'facts_verified'=>false,'duplicate_intent_verified'=>false,'decision'=>'NO_OP'];
    }
    private static function keys(array $a,array $expected): bool {
        $keys=array_keys($a);sort($keys);sort($expected);return $keys===$expected;
    }
    public static function inspect(int $now,array $article,array $manifest,string $request,string $response): array {
        if(!class_exists('AISEOS_SEO_P4_GSC_Observation',false))return self::blocked('dependency_missing');
        if(($article['id']??null)!==71152||($article['url']??null)!==self::URL)return self::blocked('pilot_scope');
        if(strlen($request)>8192||strlen($response)>self::CAP||!self::keys($manifest,['schema','producer','synthetic','property','collected_at','request_sha','response_sha'])||
            ($manifest['schema']??null)!=='sangit-gsc-fixture/1'||($manifest['producer']??null)!=='qa_fixture_only'||
            ($manifest['synthetic']??null)!==true||($manifest['property']??null)!=='https://sangit.vn/'||
            !is_int($manifest['collected_at']??null))return self::blocked('fixture_contract');
        foreach(['request_sha'=>$request,'response_sha'=>$response] as $key=>$bytes)
            if(!is_string($manifest[$key]??null)||!hash_equals(hash('sha256',$bytes),$manifest[$key]))return self::blocked('digest_mismatch');
        $q=json_decode($request,true,16);$r=json_decode($response,true,16);
        if(!is_array($q)||!is_array($r)||!self::keys($q,['startDate','endDate','dimensions','type','dataState','aggregationType','rowLimit','startRow','dimensionFilterGroups'])||
            ($q['dimensions']??null)!==['query','page']||($q['type']??null)!=='web'||($q['dataState']??null)!=='final'||
            ($q['aggregationType']??null)!=='auto'||($q['startRow']??null)!==0||
            ($q['dimensionFilterGroups']??null)!==[['groupType'=>'and','filters'=>[['dimension'=>'page','operator'=>'equals','expression'=>self::URL]]]])
            return self::blocked('request_contract');
        if(!self::keys($r,['responseAggregationType','rows'])&&!self::keys($r,['responseAggregationType']))return self::blocked('response_contract');
        if(($r['responseAggregationType']??null)!=='byPage'||!is_array($r['rows']??[]))return self::blocked('response_aggregation');
        $rows=$r['rows']??[];
        foreach($rows as $row)if(!is_array($row)||($row['keys'][1]??null)!==self::URL)return self::blocked('foreign_page');
        $snapshot=['schema'=>'sangit-gsc-query-page-observation/1','source'=>'gsc_search_analytics','property'=>$manifest['property'],
            'dimensions'=>$q['dimensions'],'search_type'=>$q['type'],'data_state'=>$q['dataState'],'aggregation_type'=>$r['responseAggregationType'],
            'start'=>$q['startDate'],'end'=>$q['endDate'],'collected_at'=>$manifest['collected_at'],'row_limit'=>$q['rowLimit'],'rows'=>$rows];
        $out=AISEOS_SEO_P4_GSC_Observation::inspect($now,$article,$snapshot);
        if(($out['status']??null)!=='observed')return self::blocked('observation_contract');
        // No raw request/response, queries, or reusable live snapshot returned.
        unset($out['sample']);
        $out['synthetic']=true;$out['live_eligible']=false;$out['producer_authenticated']=false;
        $out['provenance']='synthetic_fixture_digest_consistency_only';
        return $out;
    }
}
