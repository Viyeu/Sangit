<?php
defined('ABSPATH') || exit;
/** P4E offline review queue. Internal trusted observations only, never HTTP input.
 * Priority is editorial triage, not SEO benefit or authority to edit.
 * No I/O, API, AI, persistence, hooks, merge, link or draft execution.
 */
final class AISEOS_SEO_P4_Review_Queue {
    private const STATUSES=['publish','draft','pending','future','private'];
    private static function blocked(string $why): array {
        return ['status'=>'blocked','reason'=>$why,'read_only'=>true,'execution_allowed'=>false,
            'decision'=>'NO_OP','facts_verified'=>false,'need_verified'=>false,'duplicate_intent_verified'=>false];
    }
    private static function sha($v): bool {return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
    private static function safe(array $r): bool {
        return ($r['read_only']??null)===true&&($r['execution_allowed']??null)===false&&($r['decision']??null)==='NO_OP'
            &&($r['duplicate_intent_verified']??null)===false;
    }
    private static function title_counts(int $now,array $a,?array $envelope): ?array {
        if($envelope===null)return ['status'=>'missing','public'=>null,'restricted'=>null];
        $r=$envelope['observation']??null;
        if(!is_array($r)||!self::safe($r)||($r['status']??null)!=='observed'||
            ($r['scope']??null)!=='post_five_explicit_statuses_title_metadata_only'||
            ($r['target_id']??null)!==$a['id']||!self::sha($a['title_sha']??null)||
            ($r['target_title_sha']??null)!==$a['title_sha']||!self::sha($r['inventory_sha']??null)||
            !is_int($envelope['observed_at']??null)||$envelope['observed_at']<=0||$envelope['observed_at']>$now||
            $now-$envelope['observed_at']>900||($r['repeated_equal']??null)!==true||
            ($r['not_transactional']??null)!==true||($r['semantic_scan_complete']??null)!==false||
            ($r['body_coverage']??null)!==false||!is_array($r['inventory_counts']??null)||
            array_keys($r['inventory_counts'])!==self::STATUSES)return null;
        foreach($r['inventory_counts'] as $v)if(!is_int($v)||$v<0||$v>5000)return null;
        $total=array_sum($r['inventory_counts']);
        $public=$r['public_candidate_count']??null;$restricted=$r['restricted_candidate_count']??null;
        if($total<1||$total>5000||$r['inventory_counts']['publish']<1||
            !is_int($public)||$public<0||$public>($r['inventory_counts']['publish']-1)||
            !is_int($restricted)||$restricted<0||$public+$restricted>$total-1||
            !is_array($r['public_candidates']??null)||count($r['public_candidates'])!==min($public,20))return null;
        $ids=[];
        foreach($r['public_candidates'] as $v){
            if(!is_array($v)||!is_int($v['id']??null)||$v['id']<1||$v['id']===$a['id']||isset($ids[$v['id']])||
                !is_int($v['score']??null)||$v['score']<70||$v['score']>100||
                !in_array($v['signal']??null,['normalized_title_equal','token_overlap'],true)||
                (($v['signal']==='normalized_title_equal')&&$v['score']!==100))return null;
            $ids[$v['id']]=true;
        }
        return ['status'=>'observed_title_only','public'=>$public,'restricted'=>$restricted];
    }
    public static function review(int $now,array $article,array $inventory,?array $title=null,?array $gsc=null,?array $claims=null): array {
        foreach(['AISEOS_SEO_P4_Evidence_Review','AISEOS_SEO_P4_GSC_Observation','AISEOS_SEO_P4_Claim_Observation'] as $c)
            if(!class_exists($c,false))return self::blocked('dependency_missing');
        try {
            $a=AISEOS_SEO_P4_Evidence_Review::review($now,$article,$inventory);
            if(($a['status']??null)!=='review'||!self::safe($a))return self::blocked('base_evidence');
            $b=self::title_counts($now,$article,$title);
            if($b===null)return self::blocked('title_evidence');
            $c=AISEOS_SEO_P4_GSC_Observation::inspect($now,$article,$gsc);
            $d=AISEOS_SEO_P4_Claim_Observation::inspect($now,$article,$claims);
            foreach([$c,$d] as $r)if(!self::safe($r)||!in_array($r['status']??null,['observed','missing'],true)
                ||($r['facts_verified']??null)!==false||($r['need_verified']??null)!==false)return self::blocked('observation_contract');
            $reasons=[];
            $rank=50;
            foreach($d['claims']??[] as $r){
                $p=$r['priority']??null;
                if($p==='safety_review'){$reasons['safety_review']=true;$rank=min($rank,10);}
                elseif($p==='conflict_review'){$reasons['conflict_review']=true;$rank=min($rank,20);}
                elseif($p==='dynamic_recheck'){$reasons['dynamic_recheck']=true;$rank=min($rank,30);}
            }
            if(($b['public']??0)+($b['restricted']??0)>0){$reasons['title_candidates_review']=true;$rank=min($rank,40);}
            if($b['status']==='missing')$reasons['title_observation_missing']=true;
            if(($a['inventory']['duplicate_occurrences']??0)>0)$reasons['historical_inventory_duplicates']=true;
            if($d['status']==='missing')$reasons['claim_archive_missing']=true;
            else $reasons['selected_claims_only']=true;
            if($c['status']==='missing')$reasons['gsc_observation_missing']=true;
            elseif($c['reason']==='positive_observation')$reasons['gsc_positive_observation_only']=true;
            else $reasons['gsc_no_positive_row_not_absence']=true;
            $reasons['semantic_review_incomplete']=true;
            $reasons['facts_review_incomplete']=true;
            $reasons['need_review_incomplete']=true;
            return ['status'=>'review','article_id'=>$article['id'],'content_sha'=>$article['content_sha'],
                'priority_rank'=>$rank,'priority_kind'=>[10=>'safety_review',20=>'conflict_review',30=>'dynamic_recheck',40=>'title_review',50=>'evidence_needed'][$rank],
                'reasons'=>array_keys($reasons),'title'=>$b,'claim_count'=>$d['claim_count']??null,
                'gsc_status'=>$c['reason'],'gsc_positive_rows'=>$c['positive_rows']??null,
                'read_only'=>true,'execution_allowed'=>false,'decision'=>'NO_OP','facts_verified'=>false,'need_verified'=>false,'duplicate_intent_verified'=>false];
        }catch(Throwable $e){return self::blocked('review_failed');}
    }
    public static function batch(int $now,array $inventory,array $items): array {
        if(!$items||count($items)>12)return self::blocked('batch_scope');
        $rows=[];$seen=[];
        foreach($items as $item){
            if(!is_array($item)||!is_array($item['article']??null)||!is_int($item['article']['id']??null)||isset($seen[$item['article']['id']]))return self::blocked('batch_identity');
            foreach(['title','gsc','claims'] as $k)if(isset($item[$k])&&!is_array($item[$k]))return self::blocked('batch_contract');
            $seen[$item['article']['id']]=true;
            $r=self::review($now,$item['article'],$inventory,$item['title']??null,$item['gsc']??null,$item['claims']??null);
            if(($r['status']??null)!=='review')return self::blocked('batch_observation_blocked');
            $rows[]=$r;
        }
        usort($rows,static function($a,$b){return $a['priority_rank']<=>$b['priority_rank']?:$a['article_id']<=>$b['article_id'];});
        return ['status'=>'review','scope'=>'bounded_editorial_triage_only','count'=>count($rows),'rows'=>$rows,
            'read_only'=>true,'execution_allowed'=>false,'decision'=>'NO_OP','facts_verified'=>false,'need_verified'=>false,'duplicate_intent_verified'=>false];
    }
}
