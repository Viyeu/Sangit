<?php
defined('ABSPATH') || exit;
/** P6D disposable QA trust boundary. Registry is supplied by trusted server-side test code.
 * Neither signatures nor this in-memory replay ledger authorize live imports.
 * No file, database, network, hooks, signing secrets or persistent state.
 */
final class AISEOS_SEO_P6D_Replay_Ledger {
    private $ids=[];
    private $receipts=[];
    public function admit(string $id,string $digest): bool {
        if(!preg_match('/^qa-[a-f0-9]{32}$/D',$id)||!preg_match('/^[a-f0-9]{64}$/D',$digest)||
            count($this->ids)>=64||isset($this->ids[$id])||isset($this->receipts[$digest]))return false;
        $this->ids[$id]=true;$this->receipts[$digest]=true;
        return true;
    }
}
final class AISEOS_SEO_P6D_Producer {
    private const DOMAIN="SangIT/P6D/QA/v1\n";
    private const URL='https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html';
    private static function blocked(string $reason): array {
        return ['status'=>'blocked','reason'=>$reason,'synthetic'=>true,'live_eligible'=>false,
            'producer_authenticated'=>false,'qa_signature_verified'=>false,'persistent_replay_verified'=>false,
            'read_only'=>true,'execution_allowed'=>false,'decision'=>'NO_OP','coverage_complete'=>false,
            'need_verified'=>false,'facts_verified'=>false,'duplicate_intent_verified'=>false];
    }
    private static function keys(array $a,array $expected): bool {
        $keys=array_keys($a);sort($keys);sort($expected);return $keys===$expected;
    }
    public static function inspect(int $now,array $article,array $registry,AISEOS_SEO_P6D_Replay_Ledger $ledger,
        string $manifest,string $signature,string $request,string $response): array {
        if(func_num_args()!==8||!defined('AISEOS_P6_SYNTHETIC_QA')||AISEOS_P6_SYNTHETIC_QA!==true)
            return self::blocked('qa_only');
        if(!function_exists('sodium_crypto_sign_verify_detached')||
            !class_exists('AISEOS_SEO_P6B_JSON',false)||!class_exists('AISEOS_SEO_P6B_Response',false))
            return self::blocked('dependency_missing');
        if($now<=0||($article['id']??null)!==71152||($article['url']??null)!==self::URL)
            return self::blocked('pilot_scope');
        if(count($registry)>8||strlen($manifest)>8192||strlen($manifest)===0||
            strlen($request)>8192||strlen($response)>1048576||strlen($signature)!==SODIUM_CRYPTO_SIGN_BYTES)
            return self::blocked('size_bound');
        try {
            $decoded=AISEOS_SEO_P6B_JSON::decode($manifest,8192);
            if(!is_object($decoded))return self::blocked('manifest_contract');
            $m=get_object_vars($decoded);
            if(!self::keys($m,['schema','environment','algorithm','producer','producer_version','key_id',
                'collection_id','issued_at','expires_at','article_id','article_url','article_content_sha','article_observed_at','receipt'])||
                ($m['schema']??null)!=='sangit-gsc-signed-qa/1'||($m['environment']??null)!=='qa'||
                ($m['algorithm']??null)!=='Ed25519'||($m['producer']??null)!=='sangit-p6c-fixture'||
                ($m['producer_version']??null)!=='0.1.0'||($m['article_id']??null)!==71152||
                ($m['article_url']??null)!==self::URL||($m['article_content_sha']??null)!==($article['content_sha']??null)||
                ($m['article_observed_at']??null)!==($article['observed_at']??null)||
                !is_string($m['key_id']??null)||!preg_match('/^qa-[a-z0-9-]{1,48}$/D',$m['key_id'])||
                !is_string($m['collection_id']??null)||!preg_match('/^qa-[a-f0-9]{32}$/D',$m['collection_id'])||
                !is_object($m['receipt']??null))return self::blocked('manifest_contract');
            if(json_encode($decoded,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)!==$manifest)
                return self::blocked('manifest_encoding');
            $receipt=get_object_vars($m['receipt']);
            $issued=$m['issued_at'];$expiry=$m['expires_at'];$collected=$receipt['collected_at']??null;
            if(!is_int($issued)||!is_int($expiry)||!is_int($collected)||$collected<=0||
                $issued<$collected||$issued-$collected>60||$issued>$now||$expiry<=$issued||
                $expiry-$issued>900||$now>=$expiry)return self::blocked('manifest_time');
            $key=$registry[$m['key_id']]??null;
            if(!is_array($key)||!self::keys($key,['environment','producer','producer_version','public_key','revoked','not_before','not_after'])||
                ($key['environment']??null)!=='qa'||($key['producer']??null)!==$m['producer']||
                ($key['producer_version']??null)!==$m['producer_version']||($key['revoked']??null)!==false||
                !is_string($key['public_key']??null)||strlen($key['public_key'])!==SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES||
                !is_int($key['not_before']??null)||!is_int($key['not_after']??null)||$key['not_before']>=$key['not_after']||
                $collected<$key['not_before']||$issued<$key['not_before']||$now<$key['not_before']||
                $expiry>$key['not_after']||$now>=$key['not_after'])return self::blocked('key_untrusted');
            if(!sodium_crypto_sign_verify_detached($signature,self::DOMAIN.$manifest,$key['public_key']))
                return self::blocked('signature_invalid');
            $r=AISEOS_SEO_P6B_Response::inspect($now,$article,$receipt,$request,$response);
            if(($r['status']??null)!=='observed'||($r['synthetic']??null)!==true||($r['live_eligible']??null)!==false||
                ($r['producer_authenticated']??null)!==false||($r['decision']??null)!=='NO_OP'||
                ($r['execution_allowed']??null)!==false)return self::blocked('receipt_invalid');
            // Semantic receipt fingerprint independent of key ordering and signature/key rotation.
            // Same collection ID or identical collection tuple is denied within this ledger instance.
            $digest=hash('sha256',json_encode([$receipt['property'],$receipt['article_id'],$receipt['article_content_sha'],
                $receipt['started_at'],$receipt['collected_at'],$receipt['request_sha'],$receipt['response_sha']],JSON_THROW_ON_ERROR));
            if(!$ledger->admit($m['collection_id'],$digest))return self::blocked('replay_or_capacity');
            $r['qa_signature_verified']=true;
            $r['qa_replay_scope']='single_in_memory_ledger';
            $r['persistent_replay_verified']=false;
            $r['provenance']='qa_signed_receipt_only';
            return $r;
        }catch(Throwable $e){return self::blocked('verification_failed');}
    }
}
