<?php
defined('ABSPATH') || exit;
/** QA-only independent checkpoint coordinator. All participating callers use the same lock.
 * Single QA boundary with private SQLite operations. Same-user local anchor is not production trust.
 * Commit-before-anchor crash fails closed; no automatic reseal or recovery.
 */
final class AISEOS_SEO_P6H_Boundary {
    private const URL='https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html';
    private static function blocked(string $why): array {
        return ['status'=>'blocked','reason'=>$why,'synthetic'=>true,'live_eligible'=>false,
            'execution_allowed'=>false,'decision'=>'NO_OP','persistent_anchor_verified'=>false];
    }
    private static function enabled(): bool {
        return PHP_SAPI==='cli'&&defined('AISEOS_P6_SYNTHETIC_QA')&&AISEOS_P6_SYNTHETIC_QA===true&&
            defined('AISEOS_P6H_BOUNDARY_QA')&&AISEOS_P6H_BOUNDARY_QA===true&&
            defined('AISEOS_P6H_ANCHOR_ROOT')&&defined('AISEOS_P6H_LEDGER_ROOT')&&function_exists('posix_geteuid');
    }
    private static function root($root,string $pattern): bool {
        return is_string($root)&&preg_match($pattern,$root)===1&&realpath($root)===$root&&
            is_dir($root)&&(fileperms($root)&07777)===0700&&fileowner($root)===posix_geteuid();
    }
    private static function regular(string $path,int $cap): bool {
        clearstatcache(true,$path);$s=@lstat($path);
        return is_array($s)&&realpath($path)===$path&&($s['mode']&0170000)===0100000&&
            ($s['mode']&07777)===0600&&$s['uid']===posix_geteuid()&&$s['nlink']===1&&$s['size']<=$cap;
    }
    private static function guarded(callable $work,bool $recovery=false): array {
        if(!self::enabled())return self::blocked('qa_only');
        $root=AISEOS_P6H_ANCHOR_ROOT;$ledger=AISEOS_P6H_LEDGER_ROOT;
        if(!self::root($root,'~^/tmp/p6h-anchor-[A-Za-z0-9]{8}$~D')||
            !self::root($ledger,'~^/tmp/p6h-ledger-[A-Za-z0-9]{8}$~D'))return self::blocked('root');
        $lockPath=$root.'/checkpoint.lock';$anchor=$root.'/checkpoint.sha256';$db=$ledger.'/replay.sqlite';
        if(!self::regular($lockPath,0))return self::blocked('lock_missing');
        $lock=@fopen($lockPath,'r+b');
        if(!$lock)return self::blocked('lock_open');
        try{
            if(!flock($lock,LOCK_EX|LOCK_NB))return self::blocked('busy');
            if(!self::regular($anchor,64)||!self::regular($db,1048576))return self::blocked('checkpoint_missing');
            foreach(['-journal','-wal','-shm','.restore'] as $suffix){
                clearstatcache(true,$db.$suffix);
                if(file_exists($db.$suffix)||is_link($db.$suffix))return self::blocked('pending_store_recovery');
            }
            if(file_exists($anchor.'.pending')||is_link($anchor.'.pending')||file_exists($anchor.'.next')||is_link($anchor.'.next'))return self::blocked('pending_admission_review');
            $expected=file_get_contents($anchor);$observed=hash_file('sha256',$db);
            if(!is_string($expected)||!preg_match('/^[a-f0-9]{64}$/D',$expected)||
                !is_string($observed))return self::blocked('checkpoint_invalid');
            if(!$recovery&&!hash_equals($expected,$observed))return self::blocked('checkpoint_mismatch');
            return $work($anchor,$db,$expected);
        }catch(Throwable $e){return self::blocked('checkpoint_failed');}
        finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    public static function readiness(): array {
        return self::guarded(static function(){
            return ['status'=>'qa_ready','synthetic'=>true,'live_eligible'=>false,'execution_allowed'=>false,'decision'=>'NO_OP'];
        });
    }
    public static function admit(int $now,array $article,array $registry,string $manifest,string $sig,string $request,string $response): array {
        return self::guarded(static function($anchor,$db,$expected)use($now,$article,$registry,$manifest,$sig,$request,$response){
            // Persist intent BEFORE attempting any DB write; ambiguous interruption stays blocked.
            $pending=$anchor.'.pending';
            if(!self::writeNew($pending,$expected))return self::blocked('pending_write_failed');
            $r=self::storeAdmit($now,$article,$registry,$manifest,$sig,$request,$response);
            foreach(['-journal','-wal','-shm'] as $suffix){
                clearstatcache(true,$db.$suffix);
                if(file_exists($db.$suffix)||is_link($db.$suffix))return self::blocked('pending_store_recovery');
            }
            $next=hash_file('sha256',$db);
            if(($r['status']??null)!=='admitted'){
                if($next!==$expected)return self::blocked('unexpected_store_change');
                if(!unlink($pending))return self::blocked('pending_clear_failed');
                return $r;
            }
            if(!is_string($next)||$next===$expected)return self::blocked('checkpoint_after_commit');
            // Only replace the checkpoint after a successful store commit. Failure leaves old digest, blocks all reads/writes.
            $tmp=$anchor.'.next';
            $old=umask(0077);$fp=@fopen($tmp,'x+b');umask($old);
            if(!$fp)return self::blocked('checkpoint_after_commit');
            try{$ok=fwrite($fp,$next)===64&&fflush($fp);if($ok&&function_exists('fsync'))$ok=fsync($fp);}
            finally{fclose($fp);}
            if(!$ok||!self::regular($tmp,64)||!rename($tmp,$anchor))return self::blocked('checkpoint_after_commit');
            if(file_get_contents($anchor)!==$next||hash_file('sha256',$db)!==$next)return self::blocked('checkpoint_after_commit');
            if(!unlink($pending))return self::blocked('pending_clear_failed');
            $r['qa_checkpoint_verified']=true;$r['persistent_anchor_verified']=false;return $r;
        });
    }
    public static function preview(int $now,array $article): array {
        return self::guarded(static function($anchor,$db,$expected)use($now,$article){
            $r=self::storePreview($now,$article);
            if(hash_file('sha256',$db)!==$expected||file_get_contents($anchor)!==$expected)return self::blocked('unexpected_store_change');
            return $r;
        });
    }
    private static function writeNew(string $path,string $bytes): bool {
        $old=umask(0077);$fp=@fopen($path,'x+b');umask($old);
        if(!$fp)return false;
        try{
            $ok=fwrite($fp,$bytes)===strlen($bytes)&&fflush($fp);
            if($ok&&function_exists('fsync'))$ok=fsync($fp);
            return $ok;
        }finally{fclose($fp);}
    }
    /** Recovery only to an exact already-anchored snapshot. Never advance/reseal anchor.
     * Caller is the isolated authorized QA harness. Pending admission/sidecars forbid restore.
     */
    public static function restore(string $expectedCurrent,string $expectedAnchor): array {
        if(!self::enabled())return self::blocked('qa_only');
        if(!defined('AISEOS_P6H_RECOVERY_QA')||AISEOS_P6H_RECOVERY_QA!==true)return self::blocked('recovery_off');
        return self::guarded(static function($anchor,$db,$expected)use($expectedCurrent,$expectedAnchor){
            $current=hash_file('sha256',$db);
            if(!preg_match('/^[a-f0-9]{64}$/D',$expectedCurrent)||!hash_equals($expected,$expectedAnchor)||
                !is_string($current)||!hash_equals($current,$expectedCurrent)||hash_equals($current,$expected))
                return self::blocked('recovery_precondition');
            $snapshot=dirname($anchor).'/verified-snapshot.sqlite';
            if(!self::regular($snapshot,1048576))return self::blocked('snapshot_missing');
            $bytes=file_get_contents($snapshot);
            if(!is_string($bytes)||!hash_equals($expected,hash('sha256',$bytes)))return self::blocked('snapshot_mismatch');
            $tmp=$db.'.restore';
            if(!self::writeNew($tmp,$bytes)||!self::regular($tmp,1048576)||hash_file('sha256',$tmp)!==$expected)
                return self::blocked('restore_prepare_failed');
            if(hash_file('sha256',$db)!==$current||file_get_contents($anchor)!==$expected||!rename($tmp,$db))
                return self::blocked('restore_conflict');
            if(hash_file('sha256',$db)!==$expected||file_get_contents($anchor)!==$expected)return self::blocked('restore_verify_failed');
            return ['status'=>'qa_restored','synthetic'=>true,'live_eligible'=>false,'execution_allowed'=>false,
                'decision'=>'NO_OP','persistent_anchor_verified'=>false];
        },true);
    }
    private static function open(bool $write): SQLite3 {
        if(!self::enabled()||!class_exists('SQLite3')||!defined('AISEOS_P6H_LEDGER_ROOT')||
            !function_exists('posix_geteuid'))throw new RuntimeException('qa_scope');
        $root=AISEOS_P6H_LEDGER_ROOT;
        if(!is_string($root)||!preg_match('~^/tmp/p6h-ledger-[A-Za-z0-9]{8}$~D',$root)||realpath($root)!==$root||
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
    private static function storeAdmit(int $now,array $article,array $registry,string $manifest,string $sig,string $request,string $response): array {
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
    private static function storePreview(int $now,array $article): array {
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
