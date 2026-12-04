<?php
defined('ABSPATH') || exit;
/** Local wire rehearsal only: fixed loopback TLS fixture, synthetic bearer, bounded response.
 * Never accepts a URL or real credential. No production transport is implemented here.
 */
final class AISEOS_SEO_P6F_Wire_Collector {
    private const CAP=1048576;
    private const BASE='https://localhost:18765';
    private const MODES=['ok','redirect','oversize','truncated','gzip','missing_length','unauthorized','slow','foreign','duplicate','empty'];
    private const PAGE='https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html';
    private const PROPERTY='https://sangit.vn/';
    private const ENDPOINT='https://searchconsole.googleapis.com/webmasters/v3/sites/https%3A%2F%2Fsangit.vn%2F/searchAnalytics/query';
    private static function result(string $status,string $reason,array $extra=[]): array {
        return array_merge(['status'=>$status,'reason'=>$reason,'synthetic'=>true,'live_eligible'=>false,
            'execution_allowed'=>false,'decision'=>'NO_OP','provider_authenticated'=>false],$extra);
    }
    public static function collect(array $article,array $cfg,string $mode='ok',bool $wrongCa=false): array {
        if(PHP_SAPI!=='cli'||!defined('AISEOS_WIRE_SYNTHETIC_QA')||AISEOS_WIRE_SYNTHETIC_QA!==true||
            !defined('AISEOS_P6_SYNTHETIC_QA')||AISEOS_P6_SYNTHETIC_QA!==true||!defined('AISEOS_WIRE_QA_ROOT')||!function_exists('curl_init')||!in_array($mode,self::MODES,true))
            return self::result('blocked','qa_scope');
        $root=AISEOS_WIRE_QA_ROOT;
        if(!is_string($root)||!preg_match('~^/tmp/seo-wire-[A-Za-z0-9]{8}$~D',$root)||realpath($root)!==$root||
            !is_dir($root)||(fileperms($root)&07777)!==0700)return self::result('blocked','qa_root');
        $ca=$root.($wrongCa?'/wrong-ca.pem':'/ca.pem');
        if(realpath($ca)!==$ca||!is_file($ca))return self::result('blocked','qa_ca');
        if(!class_exists('AISEOS_SEO_P6B_Response',false)||!class_exists('AISEOS_SEO_P6B_JSON',false)||!class_exists('AISEOS_SEO_P4_GSC_Observation',false))
            return self::result('blocked','dependency_missing');
        $start=time();
        if(($article['id']??null)!==71152||($article['url']??null)!==self::PAGE||
            (AISEOS_SEO_P4_GSC_Observation::inspect($start,$article,null)['status']??null)!=='missing')
            return self::result('blocked','article_binding');
        // Caller supplies only a disposable QA configuration; no option or secret reads.
        $keys=array_keys($cfg);sort($keys);
        if($keys!==['access_token','auth_state','expires_at','oauth_scope','site_url']||
            ($cfg['site_url']??null)!==self::PROPERTY||($cfg['auth_state']??null)!=='ok'||
            !in_array($cfg['oauth_scope']??null,['webmasters','webmasters.readonly'],true)||
            !is_int($cfg['expires_at']??null)||$cfg['expires_at']<=$start+60||
            ($cfg['access_token']??null)!=='qa-wire-synthetic-only')
            return self::result('blocked','fixture_credential_boundary');
        unset($cfg);
        $day=(new DateTimeImmutable('@'.$start))->setTimezone(new DateTimeZone('America/Los_Angeles'))->setTime(0,0)->modify('-3 days');
        $request=json_encode(['startDate'=>$day->modify('-27 days')->format('Y-m-d'),'endDate'=>$day->format('Y-m-d'),
            'dimensions'=>['query','page'],'type'=>'web','dataState'=>'final','aggregationType'=>'auto','rowLimit'=>1000,'startRow'=>0,
            'dimensionFilterGroups'=>[['groupType'=>'and','filters'=>[['dimension'=>'page','operator'=>'equals','expression'=>self::PAGE]]]]],
            JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $body='';$headers=[];$headBytes=0;$overflow=false;$badHeader=false;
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
            $end=time();
            // Logical GSC endpoint is the fixture contract; actual socket is localhost only.
            $receipt=['schema'=>'sangit-gsc-qa-receipt/1','synthetic'=>true,'transport'=>'fixture_only','property'=>self::PROPERTY,
                'endpoint'=>self::ENDPOINT,'method'=>'POST','article_id'=>71152,'article_content_sha'=>$article['content_sha'],
                'started_at'=>$start,'collected_at'=>$end,'http_status'=>200,'content_type'=>$headers['content-type'],
                'redirect_count'=>0,'complete'=>true,'request_bytes'=>strlen($request),'response_bytes'=>strlen($body),
                'request_sha'=>hash('sha256',$request),'response_sha'=>hash('sha256',$body)];
            $r=AISEOS_SEO_P6B_Response::inspect($end,$article,$receipt,$request,$body);
            if(($r['status']??null)!=='observed'||($r['synthetic']??null)!==true||($r['live_eligible']??null)!==false||
                ($r['producer_authenticated']??null)!==false||($r['decision']??null)!=='NO_OP'||($r['execution_allowed']??null)!==false)
                return self::result('blocked','response_unverified');
            $r['provenance']='local_tls_synthetic_receipt_only';
            return $r;
        }catch(Throwable $e){return self::result('blocked','wire_exception');}
        finally{curl_close($ch);}
    }
}
