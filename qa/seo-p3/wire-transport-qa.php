<?php
defined('ABSPATH') || exit;
/** Local wire rehearsal only: fixed loopback TLS fixture, synthetic bearer, bounded response.
 * Never accepts a URL or real credential. No production transport is implemented here.
 */
final class AISEOS_SEO_Wire_QA {
    private const CAP=1048576;
    private const BASE='https://localhost:18765';
    private const MODES=['ok','redirect','oversize','truncated','gzip','missing_length','unauthorized','slow'];
    private static function result(string $status,string $reason,array $extra=[]): array {
        return array_merge(['status'=>$status,'reason'=>$reason,'synthetic'=>true,'live_eligible'=>false,
            'execution_allowed'=>false,'decision'=>'NO_OP','provider_authenticated'=>false],$extra);
    }
    public static function probe(string $mode,bool $wrongCa=false): array {
        if(PHP_SAPI!=='cli'||!defined('AISEOS_WIRE_SYNTHETIC_QA')||AISEOS_WIRE_SYNTHETIC_QA!==true||
            !defined('AISEOS_WIRE_QA_ROOT')||!function_exists('curl_init')||!in_array($mode,self::MODES,true))
            return self::result('blocked','qa_scope');
        $root=AISEOS_WIRE_QA_ROOT;
        if(!is_string($root)||!preg_match('~^/tmp/seo-wire-[A-Za-z0-9]{8}$~D',$root)||realpath($root)!==$root||
            !is_dir($root)||(fileperms($root)&07777)!==0700)return self::result('blocked','qa_root');
        $ca=$root.($wrongCa?'/wrong-ca.pem':'/ca.pem');
        if(realpath($ca)!==$ca||!is_file($ca))return self::result('blocked','qa_ca');
        $request='{"synthetic":true}';$body='';$headers=[];$headBytes=0;$overflow=false;$badHeader=false;
        $ch=curl_init(self::BASE.'/'.$mode);
        if(!$ch)return self::result('blocked','curl_init');
        try{
            $ok=curl_setopt_array($ch,[
                CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$request,CURLOPT_HTTPHEADER=>['Authorization: Bearer qa-wire-synthetic-only','Content-Type: application/json','Accept: application/json','Accept-Encoding: identity'],
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CAINFO=>$ca,
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_PROXY=>'',
                CURLOPT_RESOLVE=>['localhost:18765:127.0.0.1'],CURLOPT_CONNECTTIMEOUT_MS=>1500,CURLOPT_TIMEOUT_MS=>2500,
                CURLOPT_HTTP_VERSION=>CURL_HTTP_VERSION_1_1,CURLOPT_HTTP_CONTENT_DECODING=>false,
                CURLOPT_HEADERFUNCTION=>static function($ch,$line)use(&$headers,&$headBytes,&$badHeader){
                    $headBytes+=strlen($line);
                    if($headBytes>16384){$badHeader=true;return 0;}
                    if(strpos($line,'HTTP/')===0){$headers=[];return strlen($line);}
                    if(trim($line)==='')return strlen($line);
                    if(strpos($line,':')===false){$badHeader=true;return 0;}
                    [$key,$value]=explode(':',$line,2);$key=strtolower(trim($key));$value=trim($value);
                    if(in_array($key,['content-length','content-type','content-encoding','location','transfer-encoding'],true)){
                        if(isset($headers[$key])){$badHeader=true;return 0;}$headers[$key]=$value;
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$body,&$overflow){
                    if(strlen($body)+strlen($chunk)>self::CAP){$overflow=true;return 0;}
                    $body.=$chunk;return strlen($chunk);
                }
            ]);
            if(!$ok)return self::result('blocked','curl_config');
            $t=hrtime(true);$done=curl_exec($ch);$elapsed=(hrtime(true)-$t)/1e6;
            $code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
            if($overflow)return self::result('blocked','body_cap');
            if($badHeader)return self::result('blocked','header_contract');
            if($done===false)return self::result('blocked','wire_failed',['curl_errno'=>curl_errno($ch)]);
            if($elapsed>3000)return self::result('blocked','elapsed_bound');
            if($code!==200)return self::result('blocked','http_status',['http_status'=>$code]);
            if(isset($headers['location'])||isset($headers['transfer-encoding'])||
                (isset($headers['content-encoding'])&&strtolower($headers['content-encoding'])!=='identity'))
                return self::result('blocked','unsupported_headers');
            $length=$headers['content-length']??'';
            if(!preg_match('/^[1-9][0-9]{0,6}$/D',$length)||(int)$length!==strlen($body)||
                ($headers['content-type']??'')!=='application/json')
                return self::result('blocked','length_or_mime');
            return self::result('observed','local_tls_fixture',['request_sha'=>hash('sha256',$request),'response_sha'=>hash('sha256',$body),'bytes'=>strlen($body)]);
        }catch(Throwable $e){return self::result('blocked','wire_exception');}
        finally{curl_close($ch);}
    }
}
