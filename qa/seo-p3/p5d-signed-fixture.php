<?php
defined('ABSPATH') || exit;
/** P5D synthetic-only signature verification. No key generation, network, persistence or live trust root.
 * Trusted registry is server-owned test configuration; never accept registry from HTTP or artifact.
 */
final class AISEOS_SEO_P5_Signed_Fixture {
    private static function blocked(string $why): array {
        return ['status'=>'blocked','reason'=>$why,'synthetic'=>true,'live_eligible'=>false,'producer_authenticated'=>false,
            'read_only'=>true,'execution_allowed'=>false,'facts_verified'=>false,'need_verified'=>false,'duplicate_intent_verified'=>false,'decision'=>'NO_OP'];
    }
    public static function inspect(int $now,array $article,array $registry,string $manifest,string $signature,string $request,string $response): array {
        if(func_num_args()!==7||!function_exists('sodium_crypto_sign_verify_detached')||!class_exists('AISEOS_SEO_P5_GSC_Fixture',false))
            return self::blocked('dependency_missing');
        if(strlen($manifest)>8192||strlen($request)>8192||strlen($response)>1048576||strlen($signature)!==SODIUM_CRYPTO_SIGN_BYTES||count($registry)>8)
            return self::blocked('size_or_registry');
        $m=json_decode($manifest,true,16);
        if(!is_array($m)||json_last_error()!==JSON_ERROR_NONE)return self::blocked('manifest_json');
        $keys=array_keys($m);sort($keys);
        if($keys!==['algorithm','environment','key_id','pilot_id','pilot_url','schema','snapshot']||
            ($m['schema']??null)!=='sangit-signed-gsc-fixture/1'||($m['environment']??null)!=='qa'||
            ($m['algorithm']??null)!=='Ed25519'||($m['pilot_id']??null)!==71152||
            ($m['pilot_id']??null)!==($article['id']??null)||($m['pilot_url']??null)!==($article['url']??null)||
            !is_string($m['key_id']??null)||!preg_match('/^qa-[a-z0-9-]{1,48}$/D',$m['key_id'])||
            !is_array($m['snapshot']??null))return self::blocked('manifest_contract');
        // Require canonical compact JSON bytes to reject duplicate members and ambiguous serialization.
        if(json_encode($m,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)!==$manifest)return self::blocked('manifest_encoding');
        $key=$registry[$m['key_id']]??null;
        if(!is_array($key)||($key['environment']??null)!=='qa'||($key['revoked']??null)!==false||
            !is_string($key['public_key']??null)||strlen($key['public_key'])!==SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES||
            !is_int($key['not_before']??null)||!is_int($key['not_after']??null)||$key['not_before']>=$key['not_after']||
            !is_int($m['snapshot']['collected_at']??null)||$m['snapshot']['collected_at']<$key['not_before']||
            $m['snapshot']['collected_at']>$key['not_after']||$now<$key['not_before']||$now>$key['not_after'])
            return self::blocked('key_untrusted');
        try {
            if(!sodium_crypto_sign_verify_detached($signature,"SangIT/P5D/QA/v1\n".$manifest,$key['public_key']))return self::blocked('signature_invalid');
            $r=AISEOS_SEO_P5_GSC_Fixture::inspect($now,$article,$m['snapshot'],$request,$response);
            if(($r['status']??null)!=='observed'||($r['synthetic']??null)!==true||($r['live_eligible']??null)!==false||
                ($r['decision']??null)!=='NO_OP'||($r['execution_allowed']??null)!==false)return self::blocked('fixture_invalid');
            $r['qa_signature_verified']=true;
            $r['provenance']='qa_test_key_signature_only';
            return $r;
        }catch(Throwable $e){return self::blocked('verification_failed');}
    }
}
