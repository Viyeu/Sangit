<?php
defined('ABSPATH') || exit;

/** QA prototype only. Input is a trusted server-side evidence bundle, never request data.
 * No I/O, hooks, AI, persistence, draft creation, link application or publication.
 * A preview recommendation is not permission to execute.
 */
final class SangIT_P3_QA_Decision {
    private static function result($action,$reason,$blocked=true) {
        return ['action'=>$action,'reason'=>$reason,'blocked'=>$blocked,'read_only'=>true,'execution_allowed'=>false];
    }
    public static function decide(array $e): array {
        $no=static function($r){return self::result('NO_OP',$r);};
        if(($e['scope']??null)!=='server_owned_preview'||($e['identity_bound']??null)!==true
            ||($e['fresh']??null)!==true||($e['source_hash_matches']??null)!==true)return $no('unbound_or_stale');
        if(($e['eligible']??null)!==true||!in_array($e['topic_role']??null,['member','pillar_candidate'],true))return $no('scope_or_policy');
        if(($e['duplicate_scan_complete']??null)!==true)return $no('duplicate_scope_unknown');
        $match=$e['same_intent_matches']??null;
        if(!is_int($match)||$match<0||$match>1)return $no('duplicate_review');
        if(($e['source_conflict']??null)!==false)return $no('source_conflict_or_unknown');
        if(($e['factual_review']??null)!=='verified'||($e['required_claims_covered']??null)!==true)return $no('facts_unverified');
        if(($e['safety_review_required']??null)!==false&&($e['safety_review_pass']??null)!==true)return $no('safety_review');
        if(($e['need_verified']??null)!==true)return $no('need_unverified');
        if($match===1){
            if(($e['existing_target_verified']??null)!==true)return $no('target_unverified');
            if(($e['content_gap_verified']??null)===true)return self::result('OPTIMIZE_EXISTING_PREVIEW','verified_existing_gap',false);
            if(($e['content_gap_verified']??null)!==false)return $no('gap_unknown');
            if(($e['p2_contextual_candidate_verified']??null)===true)return self::result('LINK_ONLY_PREVIEW','verified_p2_candidate',false);
            if(($e['p2_contextual_candidate_verified']??null)!==false)return $no('link_evidence_unknown');
            return self::result('NO_OP','no_verified_gap',false);
        }
        if(($e['publish_and_draft_scope_complete']??null)!==true)return $no('draft_inventory_unknown');
        if(($e['new_topic_need_verified']??null)!==true)return $no('new_topic_need_unknown');
        return self::result('NEW_DRAFT_PREVIEW','verified_unserved_intent',false);
    }
}
