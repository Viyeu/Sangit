<?php
defined('ABSPATH') || exit;
/** P7A bounded QA review planner. Consumes P4 observations directly, not client-supplied decisions.
 * Editorial review urgency is not an estimate of SEO uplift. No content, links, AI, storage or provider calls.
 */
final class AISEOS_SEO_P7A_Decision {
    private const RULES=[
        'safety_review'=>[10,'REVIEW_SAFETY_CLAIMS'],
        'conflict_review'=>[20,'RESOLVE_SOURCE_CONFLICT'],
        'dynamic_recheck'=>[30,'RECHECK_TIME_SENSITIVE_CLAIMS'],
        'title_candidates_review'=>[40,'COMPARE_SEARCH_INTENT'],
        'historical_inventory_duplicates'=>[45,'RECONCILE_INVENTORY'],
        'title_observation_missing'=>[50,'COLLECT_TITLE_OBSERVATION'],
        'claim_archive_missing'=>[51,'COLLECT_CLAIM_OBSERVATIONS'],
        'selected_claims_only'=>[52,'COMPLETE_CLAIM_REVIEW'],
        'gsc_observation_missing'=>[53,'COLLECT_AUTHENTIC_GSC'],
        'gsc_positive_observation_only'=>[53,'VERIFY_GSC_PROVENANCE_AND_NEED'],
        'gsc_no_positive_row_not_absence'=>[53,'VERIFY_GSC_PROVENANCE_AND_NEED'],
        'semantic_review_incomplete'=>[60,'COMPLETE_SEMANTIC_REVIEW'],
        'facts_review_incomplete'=>[61,'COMPLETE_FACTUAL_REVIEW'],
        'need_review_incomplete'=>[62,'VERIFY_SEARCH_NEED']
    ];
    private static function base(string $status,string $reason): array {
        return ['status'=>$status,'reason'=>$reason,'synthetic'=>true,'live_eligible'=>false,
            'read_only'=>true,'decision'=>'NO_OP','execution_allowed'=>false,'content_generation_allowed'=>false,
            'facts_verified'=>false,'need_verified'=>false,'duplicate_intent_verified'=>false,
            'coverage_complete'=>false,'producer_authenticated'=>false];
    }
    private static function safe(array $r): bool {
        foreach(['execution_allowed','facts_verified','need_verified','duplicate_intent_verified'] as $k)
            if(($r[$k]??null)!==false)return false;
        return ($r['read_only']??null)===true&&($r['decision']??null)==='NO_OP';
    }
    public static function plan(int $now,array $inventory,array $items): array {
        if(func_num_args()!==3||!defined('AISEOS_P7_SYNTHETIC_QA')||AISEOS_P7_SYNTHETIC_QA!==true)
            return self::base('blocked','qa_only');
        if(!class_exists('AISEOS_SEO_P4_Review_Queue',false))return self::base('blocked','dependency_missing');
        if($now<=0||!$items||count($items)>12)return self::base('blocked','batch_scope');
        try{
            foreach($items as $v){
                if(!is_array($v)||array_diff(array_keys($v),['article','title','gsc','claims'])||
                    !is_array($v['article']??null))return self::base('blocked','input_contract');
            }
            $batch=AISEOS_SEO_P4_Review_Queue::batch($now,$inventory,$items);
            if(($batch['status']??null)!=='review'||!self::safe($batch)||($batch['count']??null)!==count($items))
                return self::base('blocked','observation_blocked');
            $out=[];$seen=[];
            foreach($batch['rows'] as $r){
                if(!self::safe($r)||!is_int($r['article_id']??null)||isset($seen[$r['article_id']])||
                    !is_string($r['content_sha']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['content_sha'])||
                    !is_array($r['reasons']??null)||!$r['reasons']||count($r['reasons'])>count(self::RULES))
                    return self::base('blocked','review_contract');
                $tasks=[];
                foreach($r['reasons'] as $reason){
                    if(!is_string($reason)||!isset(self::RULES[$reason]))return self::base('blocked','unknown_reason');
                    [$rank,$task]=self::RULES[$reason];$tasks[$task]=['rank'=>$rank,'kind'=>$task];
                }
                // Even a positive GSC observation never supplies authenticity, complete coverage or verified need.
                foreach(['COMPLETE_SEMANTIC_REVIEW','COMPLETE_FACTUAL_REVIEW','VERIFY_SEARCH_NEED'] as $required)
                    if(!isset($tasks[$required]))return self::base('blocked','missing_review_gate');
                $tasks=array_values($tasks);
                usort($tasks,static function($a,$b){return $a['rank']<=>$b['rank']?:strcmp($a['kind'],$b['kind']);});
                $seen[$r['article_id']]=true;
                $out[]=array_merge(self::base('review','evidence_review_required'),[
                    'article_id'=>$r['article_id'],'content_sha'=>$r['content_sha'],
                    'priority_rank'=>$r['priority_rank'],'priority_kind'=>$r['priority_kind'],
                    'next_review'=>$tasks[0]['kind'],'review_tasks'=>$tasks,
                    'claim_count'=>$r['claim_count'],'gsc_positive_rows'=>$r['gsc_positive_rows'],
                    'gsc_trust'=>$r['gsc_positive_rows']===null?'missing':'untrusted_observation_only',
                    'opportunity_score'=>null,'expected_uplift'=>null]);
            }
            usort($out,static function($a,$b){return $a['priority_rank']<=>$b['priority_rank']?:$a['article_id']<=>$b['article_id'];});
            return array_merge(self::base('review','bounded_editorial_worklist'),['count'=>count($out),'rows'=>$out]);
        }catch(Throwable $e){return self::base('blocked','planner_failed');}
    }
}
