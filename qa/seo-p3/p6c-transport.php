<?php
defined('ABSPATH') || exit;
/** P6C native WordPress transport rehearsal. Deliberately QA-only.
 * No public action, credential export, token refresh, persistence, or live provider call.
 * The actual live transport/trust boundary requires a separate reviewed release.
 */
final class AISEOS_SEO_P6C_Transport {
    private const URL='https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html';
    private const PROPERTY='https://sangit.vn/';
    private const ENDPOINT='https://searchconsole.googleapis.com/webmasters/v3/sites/https%3A%2F%2Fsangit.vn%2F/searchAnalytics/query';
    private const CAP=1048576;
    private static function blocked(string $reason): array {
        return ['status'=>'blocked','reason'=>$reason,'synthetic'=>true,'live_eligible'=>false,
            'producer_authenticated'=>false,'read_only'=>true,'execution_allowed'=>false,'decision'=>'NO_OP',
            'coverage_complete'=>false,'need_verified'=>false,'facts_verified'=>false,'duplicate_intent_verified'=>false];
    }
    private static function isolated(): bool {
        return PHP_SAPI==='cli'&&defined('P3_SYNTHETIC_QA')&&P3_SYNTHETIC_QA===true&&
            defined('AISEOS_P6_SYNTHETIC_QA')&&AISEOS_P6_SYNTHETIC_QA===true&&
            defined('AISEOS_P6C_TRANSPORT_QA')&&AISEOS_P6C_TRANSPORT_QA===true&&
            defined('DB_NAME')&&DB_NAME==='p3qa'&&defined('DB_HOST')&&DB_HOST==='127.0.0.1:3306'&&
            defined('WP_HTTP_BLOCK_EXTERNAL')&&WP_HTTP_BLOCK_EXTERNAL===true&&
            (!defined('WP_ACCESSIBLE_HOSTS')||WP_ACCESSIBLE_HOSTS==='');
    }
    public static function collect(array $article): array {
        if(func_num_args()!==1||!self::isolated())return self::blocked('qa_only');
        if(!is_user_logged_in()||!current_user_can('manage_options'))return self::blocked('capability');
        if(home_url('/')!==self::PROPERTY||($article['id']??null)!==71152||($article['url']??null)!==self::URL)
            return self::blocked('pilot_scope');
        if(!class_exists('AISEOS_SEO_P6B_Response',false)||!class_exists('AISEOS_SEO_P6B_JSON',false)||
            !class_exists('AISEOS_SEO_P4_GSC_Observation',false))return self::blocked('dependency_missing');
        try {
            $start=time();
            if((AISEOS_SEO_P4_GSC_Observation::inspect($start,$article,null)['status']??null)!=='missing')
                return self::blocked('article_binding');
            // Only the disposable fixture supplies these existing option names; no refresh helper.
            $cfg=get_option('aiseos_gsc_connection',[]);
            $auth=get_option('aiseos_gsc_auth_status',[]);
            if(!is_array($cfg)||($cfg['site_url']??null)!==self::PROPERTY)
                return self::blocked('property_binding');
            if(!is_array($auth)||(!empty($auth)&&($auth['state']??null)!=='ok'))
                return self::blocked('auth_status');
            if(!in_array($cfg['oauth_scope']??null,['webmasters','webmasters.readonly'],true))
                return self::blocked('scope');
            if(!is_int($cfg['expires_at']??null)||$cfg['expires_at']<=$start+60)
                return self::blocked('token_expired_or_short');
            $token=$cfg['access_token']??null;
            // Never accept a real token, even if a QA fixture was misconfigured.
            if(!is_string($token)||!preg_match('/^qa-p6c-[A-Za-z0-9_-]{16,80}$/D',$token))
                return self::blocked('fixture_token');
            unset($cfg,$auth);
            $day=(new DateTimeImmutable('@'.$start))->setTimezone(new DateTimeZone('America/Los_Angeles'))->setTime(0,0)->modify('-3 days');
            $q=['startDate'=>$day->modify('-27 days')->format('Y-m-d'),'endDate'=>$day->format('Y-m-d'),
                'dimensions'=>['query','page'],'type'=>'web','dataState'=>'final','aggregationType'=>'auto',
                'rowLimit'=>1000,'startRow'=>0,'dimensionFilterGroups'=>[['groupType'=>'and','filters'=>[
                    ['dimension'=>'page','operator'=>'equals','expression'=>self::URL]]]]];
            $request=json_encode($q,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            $tick=hrtime(true);
            // Native WP API, intercepted by the isolated test. WP_HTTP_BLOCK_EXTERNAL is a second guard.
            $reply=wp_safe_remote_post(self::ENDPOINT,[
                'method'=>'POST','timeout'=>15,'redirection'=>0,'httpversion'=>'1.1','blocking'=>true,
                'sslverify'=>true,'reject_unsafe_urls'=>true,'limit_response_size'=>self::CAP+1,
                'decompress'=>false,'stream'=>false,'cookies'=>[],
                'headers'=>['Authorization'=>'Bearer '.$token,'Content-Type'=>'application/json',
                    'Accept'=>'application/json','Accept-Encoding'=>'identity'],
                'body'=>$request]);
            unset($token);
            $end=time();
            if($end<$start||$end-$start>15||hrtime(true)-$tick>15000000000)
                return self::blocked('elapsed_bound');
            if(is_wp_error($reply)||!is_array($reply))return self::blocked('transport_error');
            $code=wp_remote_retrieve_response_code($reply);
            if(!is_int($code))return self::blocked('http_status_shape');
            if($code!==200)return self::blocked(in_array($code,[401,403],true)?'auth_denied':
                ($code===429?'rate_limited':($code>=500&&$code<=599?'provider_unavailable':'http_rejected')));
            if(wp_remote_retrieve_header($reply,'location')!=='')return self::blocked('unexpected_location');
            $encoding=wp_remote_retrieve_header($reply,'content-encoding');
            if($encoding!==''&&(!is_string($encoding)||strtolower($encoding)!=='identity'))
                return self::blocked('encoding');
            $mime=wp_remote_retrieve_header($reply,'content-type');
            $body=wp_remote_retrieve_body($reply);
            if(!is_string($body)||$body===''||strlen($body)>self::CAP)return self::blocked('response_bound');
            $length=wp_remote_retrieve_header($reply,'content-length');
            // Conservative rehearsal policy: require explicit matching length; live chunked handling is a separate gate.
            if(!is_string($length)||!preg_match('/^[1-9][0-9]{0,6}$/D',$length)||(int)$length!==strlen($body))
                return self::blocked('length_unverified');
            if(!is_string($mime))return self::blocked('mime');
            $receipt=['schema'=>'sangit-gsc-qa-receipt/1','synthetic'=>true,'transport'=>'fixture_only',
                'property'=>self::PROPERTY,'endpoint'=>self::ENDPOINT,'method'=>'POST','article_id'=>71152,
                'article_content_sha'=>$article['content_sha'],'started_at'=>$start,'collected_at'=>$end,
                'http_status'=>$code,'content_type'=>$mime,'redirect_count'=>0,'complete'=>true,
                'request_bytes'=>strlen($request),'response_bytes'=>strlen($body),'request_sha'=>hash('sha256',$request),
                'response_sha'=>hash('sha256',$body)];
            $r=AISEOS_SEO_P6B_Response::inspect($end,$article,$receipt,$request,$body);
            if(($r['status']??null)!=='observed'||($r['synthetic']??null)!==true||($r['live_eligible']??null)!==false||
                ($r['producer_authenticated']??null)!==false||($r['execution_allowed']??null)!==false||($r['decision']??null)!=='NO_OP')
                return self::blocked('response_unverified');
            return $r;
        }catch(Throwable $e){return self::blocked('transport_failed');}
    }
}
