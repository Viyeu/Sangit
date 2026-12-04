<?php
defined('ABSPATH') || exit;
/** P6A: synthetic collector contract only. No live transport, token access, storage,
 * hooks, HTTP endpoints or execution. A mock receipt is not provider authenticity.
 */
final class AISEOS_SEO_P6A_Collector {
    private const URL='https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html';
    private const PROPERTY='https://sangit.vn/';
    private const ENDPOINT='https://searchconsole.googleapis.com/webmasters/v3/sites/https%3A%2F%2Fsangit.vn%2F/searchAnalytics/query';
    private const ROW_LIMIT=1000;
    private const CAP=1048576;
    private static function result(string $status,string $reason,array $more=[]): array {
        return array_merge(['status'=>$status,'reason'=>$reason,'synthetic'=>true,'live_eligible'=>false,
            'producer_authenticated'=>false,'read_only'=>true,'execution_allowed'=>false,'decision'=>'NO_OP',
            'coverage_complete'=>false,'need_verified'=>false,'facts_verified'=>false,'duplicate_intent_verified'=>false,
            'historical_body_verified'=>false],$more);
    }
    private static function keys(array $a,array $expected): bool {
        $keys=array_keys($a);sort($keys);sort($expected);return $keys===$expected;
    }
    public static function collect(int $now,array $article,callable $fixtureTransport): array {
        if(func_num_args()!==3||!defined('AISEOS_P6_SYNTHETIC_QA')||AISEOS_P6_SYNTHETIC_QA!==true)
            return self::result('blocked','qa_only');
        if(!class_exists('AISEOS_SEO_P4_GSC_Observation',false)||!class_exists('AISEOS_SEO_P4_Evidence_Review',false))
            return self::result('blocked','dependency_missing');
        if($now<=0||($article['id']??null)!==71152||($article['url']??null)!==self::URL)
            return self::result('blocked','pilot_scope');
        $binding=AISEOS_SEO_P4_GSC_Observation::inspect($now,$article,null);
        if(($binding['status']??null)!=='missing')return self::result('blocked','article_binding');
        try {
            $end=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('America/Los_Angeles'))->setTime(0,0)->modify('-3 days');
            $request=['startDate'=>$end->modify('-27 days')->format('Y-m-d'),'endDate'=>$end->format('Y-m-d'),
                'dimensions'=>['query','page'],'type'=>'web','dataState'=>'final','aggregationType'=>'auto',
                'rowLimit'=>self::ROW_LIMIT,'startRow'=>0,'dimensionFilterGroups'=>[['groupType'=>'and','filters'=>[
                ['dimension'=>'page','operator'=>'equals','expression'=>self::URL]]]]];
            $bytes=json_encode($request,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            $digest=hash('sha256',$bytes);
            // A trusted fixture adapter is invoked exactly once. Not a live HTTP implementation.
            $reply=$fixtureTransport(['method'=>'POST','url'=>self::ENDPOINT,'body'=>$bytes,'request_sha'=>$digest,
                'max_response_bytes'=>self::CAP,'timeout_seconds'=>15,'redirects'=>0,'synthetic'=>true]);
            if(!is_array($reply)||!self::keys($reply,['synthetic','request_sha','http_status','content_type','redirect_count','body'])||
                ($reply['synthetic']??null)!==true||($reply['request_sha']??null)!==$digest||
                ($reply['redirect_count']??null)!==0||!is_int($reply['http_status']??null))
                return self::result('blocked','fixture_receipt');
            $code=$reply['http_status'];
            if($code!==200){
                $why=in_array($code,[401,403],true)?'auth_denied':($code===429?'rate_limited':($code>=500&&$code<=599?'provider_unavailable':'http_rejected'));
                return self::result('blocked',$why);
            }
            if(($reply['content_type']??null)!=='application/json'||!is_string($reply['body']??null)||
                strlen($reply['body'])>self::CAP||$reply['body']==='')return self::result('blocked','response_bound');
            $raw=$reply['body'];
            $obj=json_decode($raw,false,16,JSON_THROW_ON_ERROR);
            if(!is_object($obj)||json_encode($obj,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)!==$raw)
                return self::result('blocked','fixture_encoding');
            // Compact exact encoding is the QA fixture contract only; real Google JSON needs a separate parser.
            $r=get_object_vars($obj);
            if((!self::keys($r,['responseAggregationType','rows'])&&!self::keys($r,['responseAggregationType']))||
                ($r['responseAggregationType']??null)!=='byPage'||(array_key_exists('rows',$r)&&!is_array($r['rows'])))
                return self::result('blocked','response_contract');
            $rows=[];
            foreach($r['rows']??[] as $row){
                if(!is_object($row)||!is_array($row->keys??null)||($row->keys[1]??null)!==self::URL)
                    return self::result('blocked','foreign_or_invalid_row');
                $values=get_object_vars($row);
                if(array_diff(array_keys($values),['keys','clicks','impressions','ctr','position'])||
                    !array_key_exists('clicks',$values)||!array_key_exists('impressions',$values))
                    return self::result('blocked','row_contract');
                foreach(['ctr','position'] as $k){
                    if(array_key_exists($k,$values)&&(!(is_int($values[$k])||is_float($values[$k]))||
                        !is_finite((float)$values[$k])||$values[$k]<0||($k==='ctr'&&$values[$k]>1)))
                        return self::result('blocked','row_metric_shape');
                }
                $rows[]=['keys'=>$values['keys'],'clicks'=>$values['clicks'],'impressions'=>$values['impressions']];
            }
            $snapshot=['schema'=>'sangit-gsc-query-page-observation/1','source'=>'gsc_search_analytics',
                'property'=>self::PROPERTY,'dimensions'=>$request['dimensions'],'search_type'=>$request['type'],
                'data_state'=>$request['dataState'],'aggregation_type'=>$r['responseAggregationType'],
                'start'=>$request['startDate'],'end'=>$request['endDate'],'collected_at'=>$now,
                'row_limit'=>self::ROW_LIMIT,'rows'=>$rows];
            $obs=AISEOS_SEO_P4_GSC_Observation::inspect($now,$article,$snapshot);
            if(($obs['status']??null)!=='observed')return self::result('blocked','observation_contract');
            return self::result('observed',$obs['reason'],['article_id'=>71152,'article_content_sha'=>$article['content_sha'],
                'start'=>$snapshot['start'],'end'=>$snapshot['end'],'collected_at'=>$now,'days'=>$obs['days'],
                'matched_rows'=>$obs['matched_rows'],'positive_rows'=>$obs['positive_rows'],'zero_rows'=>$obs['zero_rows'],
                'row_limit_reached'=>$obs['row_limit_reached'],'request_sha'=>$digest,'response_sha'=>hash('sha256',$raw),
                'provenance'=>'synthetic_transport_digest_only','aggregation'=>'query_page_only_no_total']);
        }catch(Throwable $e){return self::result('blocked','fixture_failed');}
    }
}
