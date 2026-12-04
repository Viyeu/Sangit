<?php
defined('ABSPATH') || exit;
/** P10A paired synthetic page-total comparison, not query/page sums or causal attribution.
 * No provider, schedule, persistence, content or rollback calls.
 */
final class AISEOS_SEO_P10A_Feedback {
    private const URL='https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html';
    private static function base(string $status,string $reason): array {
        return ['status'=>$status,'reason'=>$reason,'synthetic'=>true,'live_eligible'=>false,'read_only'=>true,
            'decision'=>'NO_OP','execution_allowed'=>false,'causality_verified'=>false,'benefit_verified'=>false,
            'producer_authenticated'=>false,'recommend_rollback'=>false,'coverage_complete'=>false];
    }
    private static function keys(array $a,array $expected): bool {
        $keys=array_keys($a);sort($keys);sort($expected);return $keys===$expected;
    }
    private static function day($v): ?DateTimeImmutable {
        if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v))return null;
        $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v,new DateTimeZone('America/Los_Angeles'));
        return $d&&$d->format('Y-m-d')===$v?$d:null;
    }
    private static function sha($v): bool {return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
    private static function metric(array $r): bool {
        return self::keys($r,['schema','synthetic','property','page','start','end','type','data_state','aggregation','content_sha','collected_at','clicks','impressions'])&&
            $r['schema']==='sangit-qa-page-total/1'&&$r['synthetic']===true&&$r['property']==='https://sangit.vn/'&&$r['page']===self::URL&&
            $r['type']==='web'&&$r['data_state']==='final'&&$r['aggregation']==='byPage'&&self::sha($r['content_sha'])&&
            is_int($r['collected_at'])&&$r['collected_at']>0&&is_int($r['clicks'])&&is_int($r['impressions'])&&
            $r['clicks']>=0&&$r['impressions']>=0&&$r['clicks']<=$r['impressions']&&$r['impressions']<=1000000000;
    }
    public static function compare(int $now,array $change,int $days,?array $before,?array $after): array {
        if(func_num_args()!==5||!defined('AISEOS_P10_SYNTHETIC_QA')||AISEOS_P10_SYNTHETIC_QA!==true)return self::base('blocked','qa_only');
        if($now<=0||!in_array($days,[7,14,28],true)||!self::keys($change,['synthetic','article_id','url','changed_at','before_sha','after_sha'])||
            $change['synthetic']!==true||$change['article_id']!==71152||$change['url']!==self::URL||
            !is_int($change['changed_at'])||$change['changed_at']<=0||$change['changed_at']>$now||
            !self::sha($change['before_sha'])||!self::sha($change['after_sha'])||$change['before_sha']===$change['after_sha'])
            return self::base('blocked','change_contract');
        $tz=new DateTimeZone('America/Los_Angeles');
        $day=(new DateTimeImmutable('@'.$change['changed_at']))->setTimezone($tz)->setTime(0,0);
        $b0=$day->modify('-'.$days.' days')->format('Y-m-d');$b1=$day->modify('-1 day')->format('Y-m-d');
        $a0=$day->modify('+1 day')->format('Y-m-d');$a1=$day->modify('+'.$days.' days')->format('Y-m-d');
        $windows=['before'=>[$b0,$b1],'after'=>[$a0,$a1]];
        $latest=(new DateTimeImmutable('@'.$now))->setTimezone($tz)->setTime(0,0)->modify('-3 days')->format('Y-m-d');
        if($a1>$latest)return array_merge(self::base('pending','final_window_not_ready'),['windows'=>$windows]);
        if($before===null||$after===null)return array_merge(self::base('pending','missing_observation_not_zero'),['windows'=>$windows]);
        foreach([[$before,$b0,$b1,$change['before_sha']],[$after,$a0,$a1,$change['after_sha']]] as [$r,$start,$end,$sha]){
            if(!self::metric($r)||$r['start']!==$start||$r['end']!==$end||$r['content_sha']!==$sha||
                $r['collected_at']>$now||$now-$r['collected_at']>86400)return self::base('blocked','observation_contract');
            $final=(new DateTimeImmutable('@'.$r['collected_at']))->setTimezone($tz)->setTime(0,0)->modify('-3 days')->format('Y-m-d');
            if($end>$final||self::day($r['start'])===null||self::day($r['end'])===null)return self::base('blocked','observation_window');
        }
        // Same-duration, page-filtered synthetic observations only. Equal windows do not control seasonality.
        $deltaClicks=$after['clicks']-$before['clicks'];$deltaImpressions=$after['impressions']-$before['impressions'];
        $ctrBefore=$before['impressions']>0?$before['clicks']/$before['impressions']:null;
        $ctrAfter=$after['impressions']>0?$after['clicks']/$after['impressions']:null;
        return array_merge(self::base('observed','descriptive_comparison_only'),['windows'=>$windows,'days'=>$days,
            'clicks_before'=>$before['clicks'],'clicks_after'=>$after['clicks'],'clicks_delta'=>$deltaClicks,
            'impressions_before'=>$before['impressions'],'impressions_after'=>$after['impressions'],'impressions_delta'=>$deltaImpressions,
            'clicks_change_pct'=>$before['clicks']>0?round(100*$deltaClicks/$before['clicks'],2):null,
            'impressions_change_pct'=>$before['impressions']>0?round(100*$deltaImpressions/$before['impressions'],2):null,
            'ctr_before_pct'=>$ctrBefore===null?null:round(100*$ctrBefore,4),
            'ctr_after_pct'=>$ctrAfter===null?null:round(100*$ctrAfter,4),
            'ctr_delta_pp'=>$ctrBefore===null||$ctrAfter===null?null:round(100*($ctrAfter-$ctrBefore),4),
            'confounders'=>'not_controlled_seasonality_ranking_indexing_other_changes']);
    }
}
