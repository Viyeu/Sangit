<?php
defined('ABSPATH') || exit;
/** P5A QA-only pinned historical archive reader. No client-selected path, API or persistence. */
final class AISEOS_SEO_P5_Claim_Source {
    private const SHA='2478d04e43fb730bb5a3226a8093d02f8c8a520b0158bf96e283f9c534a89ba2';
    private const LIMIT=65536;
    private static function result(string $status,string $reason,?array $archive=null): array {
        return ['status'=>$status,'reason'=>$reason,'archive'=>$archive,'read_only'=>true,'execution_allowed'=>false,
            'facts_verified'=>false,'source_retrieved_now'=>false,'source_content_hash_verified'=>false,'decision'=>'NO_OP'];
    }
    /** Internal validation of exact archived bytes; does not authenticate original source claims. */
    public static function validate_bytes(int $now,array $article,string $bytes): array {
        if(func_num_args()!==3||strlen($bytes)>self::LIMIT||!hash_equals(self::SHA,hash('sha256',$bytes)))
            return self::result('blocked','archive_integrity');
        if(!class_exists('AISEOS_SEO_P4_Claim_Observation',false))return self::result('blocked','dependency_missing');
        $archive=json_decode($bytes,true,32);
        if(!is_array($archive)||json_last_error()!==JSON_ERROR_NONE)return self::result('blocked','archive_json');
        $r=AISEOS_SEO_P4_Claim_Observation::inspect($now,$article,$archive);
        if(($r['status']??null)==='missing')return self::result('missing','article_not_reviewed');
        if(($r['status']??null)!=='observed'||($r['execution_allowed']??null)!==false||($r['facts_verified']??null)!==false||
            ($r['decision']??null)!=='NO_OP')return self::result('blocked','claim_binding_or_contract');
        // Archive returned for internal P4E use only; never echo this envelope to UI.
        return self::result('observed','pinned_historical_archive_only',$archive);
    }
    public static function load(int $now,array $article): array {
        if(func_num_args()!==2)return self::result('blocked','arguments');
        $path=__DIR__.'/claim-observed.json';
        if(!is_file($path)||is_link($path)||!is_readable($path))return self::result('missing','local_archive_unavailable');
        $bytes=@file_get_contents($path,false,null,0,self::LIMIT+1);
        if(!is_string($bytes))return self::result('blocked','archive_read');
        return self::validate_bytes($now,$article,$bytes);
    }
}
