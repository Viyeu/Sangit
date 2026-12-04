<?php
defined('ABSPATH') || exit;
/** QA-only independent checkpoint coordinator. All participating callers use the same lock.
 * Local independent directory is not a production trust anchor; co-restoring it is undetectable.
 * Commit-before-anchor crash fails closed; no automatic reseal or recovery.
 */
final class AISEOS_SEO_P6G_Checkpoint {
    private static function blocked(string $why): array {
        return ['status'=>'blocked','reason'=>$why,'synthetic'=>true,'live_eligible'=>false,
            'execution_allowed'=>false,'decision'=>'NO_OP','persistent_anchor_verified'=>false];
    }
    private static function enabled(): bool {
        return PHP_SAPI==='cli'&&defined('AISEOS_P6_SYNTHETIC_QA')&&AISEOS_P6_SYNTHETIC_QA===true&&
            defined('AISEOS_P6E_STORAGE_QA')&&AISEOS_P6E_STORAGE_QA===true&&
            defined('AISEOS_P6G_ANCHOR_QA')&&AISEOS_P6G_ANCHOR_QA===true&&
            defined('AISEOS_P6G_ANCHOR_ROOT')&&defined('AISEOS_P6E_QA_ROOT')&&function_exists('posix_geteuid');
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
    private static function guarded(callable $work): array {
        if(!self::enabled())return self::blocked('qa_only');
        $root=AISEOS_P6G_ANCHOR_ROOT;$ledger=AISEOS_P6E_QA_ROOT;
        if(!self::root($root,'~^/tmp/p6g-anchor-[A-Za-z0-9]{8}$~D')||
            !self::root($ledger,'~^/tmp/p6e-ledger-[A-Za-z0-9]{8}$~D'))return self::blocked('root');
        $lockPath=$root.'/checkpoint.lock';$anchor=$root.'/checkpoint.sha256';$db=$ledger.'/replay.sqlite';
        if(!self::regular($lockPath,0))return self::blocked('lock_missing');
        $lock=@fopen($lockPath,'r+b');
        if(!$lock)return self::blocked('lock_open');
        try{
            if(!flock($lock,LOCK_EX|LOCK_NB))return self::blocked('busy');
            if(!self::regular($anchor,64)||!self::regular($db,1048576))return self::blocked('checkpoint_missing');
            foreach(['-journal','-wal','-shm'] as $suffix){
                clearstatcache(true,$db.$suffix);
                if(file_exists($db.$suffix)||is_link($db.$suffix))return self::blocked('pending_store_recovery');
            }
            $expected=file_get_contents($anchor);$observed=hash_file('sha256',$db);
            if(!is_string($expected)||!preg_match('/^[a-f0-9]{64}$/D',$expected)||
                !is_string($observed)||!hash_equals($expected,$observed))return self::blocked('checkpoint_mismatch');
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
            $r=AISEOS_SEO_P6E_Store::admit($now,$article,$registry,$manifest,$sig,$request,$response);
            $next=hash_file('sha256',$db);
            if(($r['status']??null)!=='admitted'){
                if($next!==$expected)return self::blocked('unexpected_store_change');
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
            $r['qa_checkpoint_verified']=true;$r['persistent_anchor_verified']=false;return $r;
        });
    }
    public static function preview(int $now,array $article): array {
        return self::guarded(static function($anchor,$db,$expected)use($now,$article){
            $r=AISEOS_SEO_P6E_Store::preview($now,$article);
            if(hash_file('sha256',$db)!==$expected||file_get_contents($anchor)!==$expected)return self::blocked('unexpected_store_change');
            return $r;
        });
    }
}
