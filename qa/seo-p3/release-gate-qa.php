<?php
defined('ABSPATH') || exit;
/** QA security checkpoint comparison. A separately trusted, non-restored anchor is REQUIRED.
 * This does not provision a trusted anchor or authorize real storage/import.
 */
final class AISEOS_SEO_Release_Gate_QA {
    private const GATES=['server_alias_independent','private_storage_live','transport_wire_tls','token_boundary_live',
        'producer_registry_live','replay_restore_anchor_live','signed_evidence_live','semantic_fact_need_live',
        'native_concurrency_live','owner_release_approval'];
    public static function inspect(array $evidence): array {
        $out=['status'=>'blocked','synthetic'=>true,'live_eligible'=>false,'release_allowed'=>false,
            'execution_allowed'=>false,'decision'=>'NO_OP','missing'=>self::GATES];
        if(!defined('AISEOS_RELEASE_SYNTHETIC_QA')||AISEOS_RELEASE_SYNTHETIC_QA!==true)return $out;
        $keys=array_keys($evidence);sort($keys);$required=self::GATES;sort($required);
        if($keys!==$required)return $out;
        $missing=[];
        foreach(self::GATES as $k){if($evidence[$k]!==true)$missing[]=$k;}
        $out['missing']=$missing;
        // Caller booleans cannot attest live facts; even all synthetic PASS does not authorize.
        $out['status']=$missing?'blocked':'qa_checklist_complete';
        return $out;
    }
    public static function checkpoint(string $trustedDigest,string $observedDigest): array {
        $ok=defined('AISEOS_RELEASE_SYNTHETIC_QA')&&AISEOS_RELEASE_SYNTHETIC_QA===true&&
            preg_match('/^[a-f0-9]{64}$/D',$trustedDigest)===1&&preg_match('/^[a-f0-9]{64}$/D',$observedDigest)===1&&
            hash_equals($trustedDigest,$observedDigest);
        return ['status'=>$ok?'qa_checkpoint_match':'blocked','synthetic'=>true,'live_eligible'=>false,
            'release_allowed'=>false,'persistent_anchor_verified'=>false,'execution_allowed'=>false,'decision'=>'NO_OP'];
    }
}
