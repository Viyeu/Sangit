<?php
defined('ABSPATH') || exit;
/** P5G fixed-path read-only storage readiness candidate.
 * No hook, endpoint, write, provider call or client-controlled path.
 * This does not prove absence of aliases on every virtual host.
 */
final class AISEOS_SEO_P5G_Storage_Probe {
    private const ROOT='/home/smbhcom/.sangit-seo-evidence';
    private const WEB='/home/smbhcom/chonet.vn';
    private const FILE='sangit-seo-canary-20261204.txt';
    private const SHA='9600f1e9124015320e78cfe64af0b615b6a8425eeafff27316d5e0f9d6140840';
    private const BYTES=93;
    private static function result(string $status,string $reason): array {
        return ['status'=>$status,'reason'=>$reason,'read_only'=>true,
            'execution_allowed'=>false,'decision'=>'NO_OP','http_isolation_verified'=>false,
            'real_evidence_eligible'=>false];
    }
    private static function same(array $a,array $b): bool {
        foreach(['dev','ino','mode','uid','gid','nlink','size','mtime','ctime'] as $k)
            if(!isset($a[$k],$b[$k])||$a[$k]!==$b[$k])return false;
        return true;
    }
    private static function inside(string $p,string $r): bool {
        return $p===$r||strpos($p,rtrim($r,'/').'/')===0;
    }
    public static function observe(): array {
        if(func_num_args()!==0)return self::result('blocked','client_input');
        if(!is_user_logged_in()||!current_user_can('manage_options'))return self::result('blocked','capability');
        if(home_url('/')!=='https://sangit.vn/'||realpath(ABSPATH)!==self::WEB)
            return self::result('blocked','site_scope');
        try{return self::inspect(self::ROOT,self::WEB,1771);}
        catch(Throwable $e){return self::result('blocked','probe_failed');}
    }
    /** Private implementation; test harness can invoke using reflection on disposable fixtures only. */
    private static function inspect(string $root,string $web,int $expectedUid): array {
        clearstatcache(true);
        $r=realpath($root);$w=realpath($web);
        if($r!==$root||$w!==$web||!is_dir($w)||self::inside($r,$w)||self::inside($w,$r))
            return self::result('blocked','canonical_location');
        $d=@lstat($r);
        if(!is_array($d)||($d['mode']&0170000)!==0040000||($d['mode']&07777)!==0700)
            return self::result('blocked','directory_mode');
        if($d['uid']!==$expectedUid)return self::result('blocked','directory_owner');
        $path=$r.'/'.self::FILE;
        if(is_link($path)||realpath($path)!==$path)return self::result('blocked','canary_path');
        $f=@lstat($path);
        if(!is_array($f)||($f['mode']&0170000)!==0100000||($f['mode']&07777)!==0600||
            $f['uid']!==$expectedUid||$f['nlink']!==1||$f['size']!==self::BYTES)
            return self::result('blocked','canary_metadata');
        $fp=@fopen($path,'rb');
        if($fp===false)return self::result('blocked','runtime_read');
        try {
            $before=fstat($fp);
            if(!is_array($before)||!self::same($f,$before))return self::result('blocked','canary_changed');
            $bytes=stream_get_contents($fp,self::BYTES+1);
            $after=fstat($fp);
            clearstatcache(true);
            $current=@lstat($path);$dirNow=@lstat($r);
            if(!is_string($bytes)||!is_array($after)||!is_array($current)||!is_array($dirNow)||
                !self::same($before,$after)||!self::same($after,$current)||!self::same($d,$dirNow)||
                realpath($path)!==$path)return self::result('blocked','canary_changed');
            if(strlen($bytes)!==self::BYTES||!hash_equals(self::SHA,hash('sha256',$bytes)))
                return self::result('blocked','canary_digest');
            return self::result('observed','fixed_canary_read_verified');
        }finally{fclose($fp);}
    }
}
