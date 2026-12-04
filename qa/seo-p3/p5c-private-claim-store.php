<?php
defined('ABSPATH') || exit;
/** P5C QA-only private archive reader. Linux/POSIX layout, no writes or path discovery.
 * Root and webroot are trusted server configuration, never request values.
 * Canonical paths and restrictive modes are necessary, not proof against web server aliases.
 */
final class AISEOS_SEO_P5_Private_Claim_Store {
    private const LIMIT=65536;
    private static function result(string $status,string $reason): array {
        return ['status'=>$status,'reason'=>$reason,'archive'=>null,'read_only'=>true,
            'execution_allowed'=>false,'facts_verified'=>false,'decision'=>'NO_OP'];
    }
    private static function inside(string $a,string $b): bool {
        return $a===$b||strpos($a,rtrim($b,'/').'/')===0;
    }
    private static function same_file(array $a,array $b): bool {
        foreach(['dev','ino','uid','mode','size','mtime','ctime'] as $k)
            if(!isset($a[$k],$b[$k])||$a[$k]!==$b[$k])return false;
        return true;
    }
    public static function load(int $now,array $article,string $root,string $webroot): array {
        if(func_num_args()!==4||DIRECTORY_SEPARATOR!=='/'||!class_exists('AISEOS_SEO_P5_Claim_Source',false))
            return self::result('blocked','configuration');
        if($root===''||$webroot===''||strpos($root,"\0")!==false||strpos($webroot,"\0")!==false)
            return self::result('blocked','configuration');
        clearstatcache(true);
        $r=realpath($root);$w=realpath($webroot);$wp=realpath(ABSPATH);
        if($r===false||$w===false||$wp===false||$r!==$root||!is_dir($r)||!is_dir($w)||
            self::inside($r,$w)||self::inside($w,$r)||self::inside($r,$wp)||self::inside($wp,$r))
            return self::result('blocked','private_location');
        $dir=@lstat($r);
        if(!is_array($dir)||($dir['mode']&0170000)!==0040000||($dir['mode']&0777)!==0700)
            return self::result('blocked','private_directory_mode');
        $path=$r.'/claim-observed.json';
        if(!file_exists($path)&&!is_link($path))return self::result('missing','archive_unavailable');
        if(is_link($path)||realpath($path)!==$path)return self::result('blocked','archive_path');
        $before=@lstat($path);
        if(!is_array($before)||($before['mode']&0170000)!==0100000||($before['mode']&0777)!==0600||
            $before['uid']!==$dir['uid']||$before['nlink']!==1||$before['size']>self::LIMIT)
            return self::result('blocked','archive_metadata');
        $fp=@fopen($path,'rb');
        if($fp===false)return self::result('blocked','archive_open');
        try{
            $opened=fstat($fp);
            if(!is_array($opened)||!self::same_file($before,$opened))return self::result('blocked','archive_changed');
            $bytes=stream_get_contents($fp,self::LIMIT+1);
            $after=fstat($fp);
            clearstatcache(true,$path);
            $current=@lstat($path);
            if(!is_string($bytes)||!is_array($after)||!is_array($current)||!self::same_file($before,$after)||
                !self::same_file($after,$current)||strlen($bytes)!==$before['size'])
                return self::result('blocked','archive_changed');
            return AISEOS_SEO_P5_Claim_Source::validate_bytes($now,$article,$bytes);
        }finally{fclose($fp);}
    }
}
