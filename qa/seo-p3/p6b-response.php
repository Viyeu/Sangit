<?php
defined('ABSPATH') || exit;
/** P6B offline validation of realistic provider-shaped bytes and synthetic receipt.
 * The receipt is consistency evidence only, not authenticated Google provenance.
 */
final class AISEOS_SEO_P6B_Response {
    private const URL='https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html';
    private const PROPERTY='https://sangit.vn/';
    private const ENDPOINT='https://searchconsole.googleapis.com/webmasters/v3/sites/https%3A%2F%2Fsangit.vn%2F/searchAnalytics/query';
    private static function result(string $status,string $reason,array $more=[]): array {
        return array_merge(['status'=>$status,'reason'=>$reason,'synthetic'=>true,'live_eligible'=>false,
            'producer_authenticated'=>false,'read_only'=>true,'execution_allowed'=>false,'decision'=>'NO_OP',
            'coverage_complete'=>false,'need_verified'=>false,'facts_verified'=>false,
            'duplicate_intent_verified'=>false,'historical_body_verified'=>false],$more);
    }
    private static function keys(array $a,array $expected): bool {
        $keys=array_keys($a);sort($keys);sort($expected);return $keys===$expected;
    }
    public static function inspect(int $now,array $article,array $receipt,string $request,string $response): array {
        if(func_num_args()!==5||!defined('AISEOS_P6_SYNTHETIC_QA')||AISEOS_P6_SYNTHETIC_QA!==true)
            return self::result('blocked','qa_only');
        if(!class_exists('AISEOS_SEO_P6B_JSON',false)||!class_exists('AISEOS_SEO_P4_GSC_Observation',false))
            return self::result('blocked','dependency_missing');
        if($now<=0||($article['id']??null)!==71152||($article['url']??null)!==self::URL)
            return self::result('blocked','pilot_scope');
        if(strlen($request)>8192||strlen($response)>1048576||$request===''||$response==='')
            return self::result('blocked','byte_bound');
        if(!self::keys($receipt,['schema','synthetic','transport','property','endpoint','method','article_id',
            'article_content_sha','started_at','collected_at','http_status','content_type','redirect_count',
            'complete','request_bytes','response_bytes','request_sha','response_sha'])||
            ($receipt['schema']??null)!=='sangit-gsc-qa-receipt/1'||($receipt['synthetic']??null)!==true||
            ($receipt['transport']??null)!=='fixture_only'||($receipt['property']??null)!==self::PROPERTY||
            ($receipt['endpoint']??null)!==self::ENDPOINT||($receipt['method']??null)!=='POST'||
            ($receipt['article_id']??null)!==71152||($receipt['article_content_sha']??null)!==($article['content_sha']??null)||
            ($receipt['redirect_count']??null)!==0||($receipt['complete']??null)!==true||
            ($receipt['request_bytes']??null)!==strlen($request)||($receipt['response_bytes']??null)!==strlen($response)||
            ($receipt['request_sha']??null)!==hash('sha256',$request)||($receipt['response_sha']??null)!==hash('sha256',$response)||
            !is_int($receipt['http_status']??null))return self::result('blocked','receipt_contract');
        $start=$receipt['started_at']??null;$end=$receipt['collected_at']??null;
        if(!is_int($start)||!is_int($end)||$start<=0||$end<$start||$end>$now||
            $end-$start>15||$now-$end>86400||
            !is_int($article['observed_at']??null)||$article['observed_at']>$start||
            $start-$article['observed_at']>900)return self::result('blocked','receipt_time');
        if($receipt['http_status']!==200)return self::result('blocked','http_rejected');
        if(!is_string($receipt['content_type']??null)||
            !preg_match('/^application\/json(?:[ \t]*;[ \t]*charset[ \t]*=[ \t]*(?:utf-8|"utf-8"))?$/iD',$receipt['content_type']))
            return self::result('blocked','mime');
        try{
            $req=AISEOS_SEO_P6B_JSON::decode($request,8192);
            $day=(new DateTimeImmutable('@'.$start))->setTimezone(new DateTimeZone('America/Los_Angeles'))->setTime(0,0)->modify('-3 days');
            $expected=['startDate'=>$day->modify('-27 days')->format('Y-m-d'),'endDate'=>$day->format('Y-m-d'),
                'dimensions'=>['query','page'],'type'=>'web','dataState'=>'final','aggregationType'=>'auto',
                'rowLimit'=>1000,'startRow'=>0,'dimensionFilterGroups'=>[['groupType'=>'and','filters'=>[
                    ['dimension'=>'page','operator'=>'equals','expression'=>self::URL]]]]];
            // Exact fixed outgoing canonical request, not a reconstruction of the response.
            if(!is_object($req)||$request!==json_encode($expected,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))
                return self::result('blocked','request_contract');
            $raw=AISEOS_SEO_P6B_JSON::decode($response,1048576);
            if(!is_object($raw))return self::result('blocked','response_contract');
            $r=get_object_vars($raw);
            // Final-only query: unexpected metadata/error/aggregation is blocked pending review.
            if((!self::keys($r,['responseAggregationType','rows'])&&!self::keys($r,['responseAggregationType']))||
                ($r['responseAggregationType']??null)!=='byPage'||(array_key_exists('rows',$r)&&!is_array($r['rows']))||
                count($r['rows']??[])>1000)return self::result('blocked','response_contract');
            $rows=[];
            foreach($r['rows']??[] as $row){
                if(!is_object($row))return self::result('blocked','row_contract');
                $v=get_object_vars($row);
                if(!self::keys($v,['keys','clicks','impressions','ctr','position'])||
                    !is_array($v['keys'])||($v['keys'][1]??null)!==self::URL)return self::result('blocked','row_contract');
                foreach(['ctr','position'] as $key)
                    if(!(is_int($v[$key])||is_float($v[$key]))||!is_finite((float)$v[$key])||
                        $v[$key]<0||($key==='ctr'&&$v[$key]>1))return self::result('blocked','metric_shape');
                $rows[]=['keys'=>$v['keys'],'clicks'=>$v['clicks'],'impressions'=>$v['impressions']];
            }
            $snapshot=['schema'=>'sangit-gsc-query-page-observation/1','source'=>'gsc_search_analytics',
                'property'=>self::PROPERTY,'dimensions'=>['query','page'],'search_type'=>'web','data_state'=>'final',
                'aggregation_type'=>'byPage','start'=>$expected['startDate'],'end'=>$expected['endDate'],
                'collected_at'=>$end,'row_limit'=>1000,'rows'=>$rows];
            $obs=AISEOS_SEO_P4_GSC_Observation::inspect($now,$article,$snapshot);
            if(($obs['status']??null)!=='observed')return self::result('blocked','observation_contract');
            return self::result('observed',$obs['reason'],['article_id'=>71152,'article_content_sha'=>$article['content_sha'],
                'start'=>$snapshot['start'],'end'=>$snapshot['end'],'collected_at'=>$end,'days'=>$obs['days'],
                'matched_rows'=>$obs['matched_rows'],'positive_rows'=>$obs['positive_rows'],'zero_rows'=>$obs['zero_rows'],
                'row_limit_reached'=>$obs['row_limit_reached'],'request_sha'=>$receipt['request_sha'],
                'response_sha'=>$receipt['response_sha'],'provenance'=>'synthetic_receipt_consistency_only',
                'aggregation'=>'query_page_only_no_total']);
        }catch(Throwable $e){return self::result('blocked','json_or_validation_failed');}
    }
}
