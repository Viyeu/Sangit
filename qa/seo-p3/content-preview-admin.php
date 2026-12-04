<?php
defined('ABSPATH') || exit;
/** Unregistered P3C admin preview. No loader, hook, persistence or AI. */
final class AISEOS_SEO_Content_Preview_Admin {
    const ACTION='aiseos_content_pilot_preview';
    private const IDS=[70380,70383,70426,70869,71080,71152,71211,71249,71294,71561,71604,71801];
    private static function reject($http,$reason){return ['http'=>$http,'data'=>['status'=>'blocked','reason'=>$reason,'read_only'=>true,'execution_allowed'=>false]];}
    public static function authorized($method,array $body): bool {
        if($method!=='POST'||!is_user_logged_in()||!current_user_can('manage_options')||count($body)!==2||
            ($body['action']??null)!==self::ACTION||!is_string($body['_wpnonce']??null)||$body['_wpnonce']===''||strlen($body['_wpnonce'])>128)return false;
        return in_array(wp_verify_nonce($body['_wpnonce'],self::ACTION),[1,2],true);
    }
    public static function present(array $r): ?array {
        if(($r['status']??null)!=='preview'||($r['scope']??null)!=='server_fixed_pilot_observation_only'||($r['read_only']??null)!==true||
            ($r['execution_allowed']??null)!==false||($r['facts_verified']??null)!==false||($r['duplicate_scope_complete']??null)!==false||
            ($r['observed']??null)!==12||($r['attempted']??null)!==12||!is_array($r['rows']??null)||count($r['rows'])!==12)return null;
        $i=$r['inventory']??null;
        if(!is_array($i)||($i['scope']??null)!=='post_five_explicit_statuses'||($i['membership_repeated_equal']??null)!==true||
            ($i['not_transactional']??null)!==true||($i['semantic_duplicate_verified']??null)!==false||
            ($i['full_metadata_or_body_hash_coverage']??null)!==false||!is_array($i['counts']??null))return null;
        $counts=[];foreach(['publish','draft','pending','future','private'] as $k){
            $n=$i['counts'][$k]??null;if(!is_int($n)||$n<0||$n>5000)return null;$counts[$k]=$n;
        }
        if(count($i['counts'])!==5||array_sum($counts)>5000||$counts['publish']<12)return null;
        $out=[];foreach($r['rows'] as $row){
            if(!is_array($row))return null;
            $id=$row['id']??null;$d=$row['decision']??null;$score=$row['readiness_score']??null;
            if(!is_int($id)||!in_array($id,self::IDS,true)||isset($out[$id])||!is_array($d)||($d['action']??null)!=='NO_OP'||
                ($d['blocked']??null)!==true||($d['execution_allowed']??null)!==false||($d['read_only']??null)!==true||
                !in_array($d['reason']??null,['scope_or_policy','duplicate_scope_unknown'],true)||
                ($row['facts_verified']??null)!==false||($row['duplicate_intent_verified']??null)!==false||($row['need_verified']??null)!==false||
                !is_int($score)||$score<0||$score>100||!is_bool($row['claim_signal']??null)||
                !in_array($row['editorial_intent']??null,['evergreen','howto','news','comparison','review'],true))return null;
            $o=$row['source_observation']??null;$external=null;$query=null;
            if($o!==null){
                if(!is_array($o)||($o['complete']??null)!==false||($o['claims_verified']??null)!==false||
                    !is_int($o['external_href_count']??null)||!is_int($o['query_href_count']??null))return null;
                $external=$o['external_href_count'];$query=$o['query_href_count'];
                if($external<0||$external>200||$query<0||$query>$external)return null;
            }
            $p=get_post($id);$sha=$row['content_sha']??null;
            if(!is_object($p)||(int)$p->ID!==$id||$p->post_type!=='post'||$p->post_status!=='publish'||!empty($p->post_password)||
                !is_string($p->post_title)||trim($p->post_title)===''||strlen($p->post_title)>512||!preg_match('//u',$p->post_title)||
                !is_string($sha)||!preg_match('/^[a-f0-9]{64}$/D',$sha)||!hash_equals($sha,hash('sha256',$p->post_content)))return null;
            $out[$id]=['id'=>$id,'title'=>$p->post_title,'intent'=>$row['editorial_intent'],'readiness'=>$score,
                'claim_signal'=>$row['claim_signal'],'external_hrefs'=>$external,'query_hrefs'=>$query,'reason'=>$d['reason']];
        }
        ksort($out,SORT_NUMERIC);if(array_keys($out)!==self::IDS)return null;
        return ['status'=>'preview','scope'=>'fixed_pilot_display_only','read_only'=>true,'execution_allowed'=>false,'facts_verified'=>false,
            'duplicate_scope_complete'=>false,'observed'=>12,'blocked'=>12,'inventory_counts'=>$counts,'rows'=>array_values($out)];
    }
    public static function dispatch($method,array $body): array {
        if(!self::authorized($method,$body))return self::reject(403,'forbidden');
        if(!class_exists('AISEOS_SEO_Content_Pilot_Preview'))return self::reject(503,'dependency_unavailable');
        try{
            $v=self::present(AISEOS_SEO_Content_Pilot_Preview::observe());
            return $v===null?self::reject(409,'evidence_unavailable'):['http'=>200,'data'=>$v];
        }catch(Throwable $e){return self::reject(500,'preview_failed');}
    }
    public static function handle(){
        $body=is_array($_POST)?$_POST:[];
        if(isset($body['_wpnonce'])&&is_string($body['_wpnonce']))$body['_wpnonce']=wp_unslash($body['_wpnonce']);
        $r=self::dispatch($_SERVER['REQUEST_METHOD']??'',$body);nocache_headers();
        if($r['http']===200)wp_send_json_success($r['data'],200);
        else wp_send_json_error($r['data'],$r['http']);
    }
}
