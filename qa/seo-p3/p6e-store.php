<?php
defined('ABSPATH') || exit;
/** Disposable QA-only durable replay and redacted projection store.
 * Schema provisioned by test harness only. No production schema or filesystem access.
 */
final class AISEOS_SEO_P6E_Store {
    private const URL='https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html';
    private static function enabled(): bool {
        return defined('AISEOS_P6_SYNTHETIC_QA')&&AISEOS_P6_SYNTHETIC_QA===true&&
            defined('AISEOS_P6E_STORAGE_QA')&&AISEOS_P6E_STORAGE_QA===true&&
            in_array(PHP_SAPI,['cli','cli-server'],true);
    }
    private static function blocked(string $reason): array {
        return ['status'=>'blocked','reason'=>$reason,'synthetic'=>true,'live_eligible'=>false,
            'producer_authenticated'=>false,'execution_allowed'=>false,'decision'=>'NO_OP',
            'coverage_complete'=>false,'need_verified'=>false,'facts_verified'=>false,'duplicate_intent_verified'=>false];
    }
    private static function open(bool $write): SQLite3 {
        if(!self::enabled()||!class_exists('SQLite3')||!defined('AISEOS_P6E_QA_ROOT')||
            !function_exists('posix_geteuid'))throw new RuntimeException('qa_scope');
        $root=AISEOS_P6E_QA_ROOT;
        if(!is_string($root)||!preg_match('~^/tmp/p6e-ledger-[A-Za-z0-9]{8}$~D',$root)||realpath($root)!==$root||
            !is_dir($root)||(fileperms($root)&07777)!==0700||fileowner($root)!==posix_geteuid())
            throw new RuntimeException('qa_root');
        $file=$root.'/replay.sqlite';
        clearstatcache(true,$file);
        $s=@lstat($file);
        if(!is_array($s)||realpath($file)!==$file||($s['mode']&0170000)!==0100000||
            ($s['mode']&07777)!==0600||$s['uid']!==posix_geteuid()||$s['nlink']!==1||$s['size']>1048576)
            throw new RuntimeException('qa_file');
        $db=new SQLite3($file,$write?SQLITE3_OPEN_READWRITE:SQLITE3_OPEN_READONLY);
        $db->enableExceptions(true);
        $db->busyTimeout(2000);
        return $db;
    }
    public static function admit(int $now,array $article,array $registry,string $manifest,string $sig,string $request,string $response): array {
        if(!self::enabled()||PHP_SAPI!=='cli')return self::blocked('qa_only');
        if(!class_exists('AISEOS_SEO_P6D_Producer',false))return self::blocked('dependency');
        $r=AISEOS_SEO_P6D_Producer::inspect($now,$article,$registry,new AISEOS_SEO_P6D_Replay_Ledger(),$manifest,$sig,$request,$response);
        if(($r['status']??null)!=='observed'||($r['qa_signature_verified']??null)!==true||($r['live_eligible']??null)!==false)
            return self::blocked('signature_or_receipt');
        $db=null;$tx=false;
        try{
            $m=json_decode($manifest,true,16,JSON_THROW_ON_ERROR);$q=$m['receipt'];
            $digest=hash('sha256',json_encode([$q['property'],$q['article_id'],$q['article_content_sha'],$q['started_at'],
                $q['collected_at'],$q['request_sha'],$q['response_sha']],JSON_THROW_ON_ERROR));
            $db=self::open(true);
            $db->exec('BEGIN IMMEDIATE');$tx=true;
            if((int)$db->querySingle('SELECT COUNT(*) FROM qa_receipts')>=64){$db->exec('ROLLBACK');$tx=false;return self::blocked('capacity');}
            $stmt=$db->prepare('INSERT INTO qa_receipts(collection_id,digest,article_sha,collected_at,expires_at,matched,positive,zero_rows) VALUES(:id,:digest,:sha,:collected,:expiry,:matched,:positive,:zero)');
            foreach([':id'=>$m['collection_id'],':digest'=>$digest,':sha'=>$article['content_sha']] as $k=>$v)$stmt->bindValue($k,$v,SQLITE3_TEXT);
            foreach([':collected'=>$r['collected_at'],':expiry'=>$m['expires_at'],':matched'=>$r['matched_rows'],':positive'=>$r['positive_rows'],':zero'=>$r['zero_rows']] as $k=>$v)$stmt->bindValue($k,$v,SQLITE3_INTEGER);
            $result=$stmt->execute();$result->finalize();$stmt->close();
            $db->exec('COMMIT');$tx=false;
            return ['status'=>'admitted','synthetic'=>true,'live_eligible'=>false,'decision'=>'NO_OP','execution_allowed'=>false];
        }catch(Throwable $e){if($tx&&$db){try{$db->exec('ROLLBACK');}catch(Throwable $ignored){}}return self::blocked('ledger_rejected');}
        finally{if($db)$db->close();}
    }
    public static function preview(int $now,array $article): array {
        if(!self::enabled())return self::blocked('qa_only');
        if(($article['id']??null)!==71152||($article['url']??null)!==self::URL||
            !is_string($article['content_sha']??null)||!preg_match('/^[a-f0-9]{64}$/D',$article['content_sha']))
            return self::blocked('article_binding');
        $db=null;
        try{
            $db=self::open(false);
            $stmt=$db->prepare('SELECT collected_at,expires_at,matched,positive,zero_rows FROM qa_receipts WHERE article_sha=:sha ORDER BY collected_at DESC, collection_id DESC LIMIT 1');
            $stmt->bindValue(':sha',$article['content_sha'],SQLITE3_TEXT);
            $rs=$stmt->execute();$r=$rs->fetchArray(SQLITE3_ASSOC);$rs->finalize();$stmt->close();
            if(!is_array($r))return self::blocked('missing');
            foreach(['collected_at','expires_at','matched','positive','zero_rows'] as $k)if(!is_int($r[$k]??null)||$r[$k]<0)return self::blocked('stored_shape');
            if($r['collected_at']>$now||$now>=$r['expires_at']||$r['expires_at']-$r['collected_at']>960||
                $r['matched']>1000||$r['positive']+$r['zero_rows']!==$r['matched'])return self::blocked('stored_invalid');
            return ['status'=>'observed','synthetic'=>true,'live_eligible'=>false,'producer_authenticated'=>false,
                'decision'=>'NO_OP','execution_allowed'=>false,'coverage_complete'=>false,'need_verified'=>false,
                'facts_verified'=>false,'duplicate_intent_verified'=>false,'matched_rows'=>$r['matched'],
                'positive_rows'=>$r['positive'],'zero_rows'=>$r['zero_rows'],'provenance'=>'qa_local_projection_only'];
        }catch(Throwable $e){return self::blocked('ledger_unavailable');}
        finally{if($db)$db->close();}
    }
}
