<?php
defined('ABSPATH') || exit;
/** P4H QA-only server-owned entry. One fixed pilot, no HTTP endpoint or hook.
 * Explicitly bounded SQL reads; WP permalink/capability helpers may perform additional reads.
 * P5E QA historical archive only; no provider input, cache refresh, AI, persistence or execution clearance.
 */
final class AISEOS_SEO_P4_Read_Only_Entry {
    private const ID=71152;
    private const URL='https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html';
    private const LIMIT=5000;
    private static function blocked(string $why): array {
        return ['status'=>'blocked','reason'=>$why,'read_only'=>true,'execution_allowed'=>false,
            'decision'=>'NO_OP','facts_verified'=>false,'need_verified'=>false,'duplicate_intent_verified'=>false];
    }
    private static function article(): ?array {
        global $wpdb;
        $sql=$wpdb->prepare("SELECT ID,post_title,post_content,post_modified_gmt FROM {$wpdb->posts} WHERE ID=%d AND post_type='post' AND post_status='publish' AND post_password='' AND OCTET_LENGTH(post_title)<=512 AND OCTET_LENGTH(post_content)<=262144",self::ID);
        $r=$wpdb->get_row($sql,ARRAY_A);
        if(!is_array($r)||$wpdb->last_error!==''||(string)($r['ID']??'')!==(string)self::ID||
            !is_string($r['post_title']??null)||trim($r['post_title'])===''||strlen($r['post_title'])>512||!preg_match('//u',$r['post_title'])||
            !is_string($r['post_content']??null)||strlen($r['post_content'])>262144||!preg_match('//u',$r['post_content'])||
            !is_string($r['post_modified_gmt']??null)||get_permalink(self::ID)!==self::URL)return null;
        return ['id'=>self::ID,'url'=>self::URL,'title_sha'=>hash('sha256',$r['post_title']),
            'content_sha'=>hash('sha256',$r['post_content']),'modified'=>$r['post_modified_gmt']];
    }
    private static function membership(): ?array {
        global $wpdb;
        $raw=$wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type='post' AND post_status='publish' ORDER BY ID ASC LIMIT %d",self::LIMIT+1));
        if(!is_array($raw)||$wpdb->last_error!==''||count($raw)>self::LIMIT)return null;
        $ids=[];$prev=0;
        foreach($raw as $v){
            if(!is_int($v)&&(!is_string($v)||!preg_match('/^[1-9][0-9]*$/D',$v)||(string)(int)$v!==$v))return null;
            $id=(int)$v;if($id<=$prev)return null;
            $ids[]=$id;$prev=$id;
        }
        return in_array(self::ID,$ids,true)?$ids:null;
    }
    public static function observe(): array {
        if(func_num_args()!==0)return self::blocked('client_input_not_allowed');
        if(!is_user_logged_in()||!current_user_can('manage_options'))return self::blocked('capability');
        if(home_url('/')!=='https://sangit.vn/')return self::blocked('scope');
        foreach(['AISEOS_SEO_Content_Inventory_Evidence','AISEOS_SEO_P4_Evidence_Review','AISEOS_SEO_P4_Title_Inventory','AISEOS_SEO_P4_GSC_Observation','AISEOS_SEO_P4_Claim_Observation','AISEOS_SEO_P4_Review_Queue'] as $c)
            if(!class_exists($c,false))return self::blocked('dependency_missing');
        try{
            $now=time();$a=self::article();$ids=self::membership();
            if($a===null||$ids===null)return self::blocked('pilot_or_inventory');
            $title=AISEOS_SEO_P4_Title_Inventory::observe(self::ID);
            if(($title['status']??null)!=='observed'||($title['inventory_counts']['publish']??null)!==count($ids)||
                ($title['target_title_sha']??null)!==$a['title_sha'])return self::blocked('title_observation');
            $b=self::article();$again=self::membership();
            if($a!==$b||$ids!==$again)return self::blocked('article_or_inventory_drift');
            if(time()-$now>15)return self::blocked('elapsed_budget');
            $a['observed_at']=$now;
            // P5E is isolated QA-only; dependencies loaded after authenticated stable observation.
            $files=['class-p5a-claim-source.php'=>'AISEOS_SEO_P5_Claim_Source',
                'class-p5c-private-claim-store.php'=>'AISEOS_SEO_P5_Private_Claim_Store',
                'class-p5e-claim-review.php'=>'AISEOS_SEO_P5_Claim_Review'];
            foreach($files as $file=>$class){
                if(class_exists($class,false))continue;
                $path=__DIR__.'/'.$file;
                if(!is_file($path)||!is_readable($path))return self::blocked('claim_dependency');
                require_once $path;
                if(!class_exists($class,false))return self::blocked('claim_dependency');
            }
            $r=AISEOS_SEO_P5_Claim_Review::review(time(),$a,['page_ids'=>array_chunk($ids,100),'reported_total'=>count($ids),'page_size'=>100],
                ['observed_at'=>$now,'observation'=>$title]);
            if(($r['status']??null)!=='review'||($r['count']??null)!==1||($r['execution_allowed']??null)!==false||
                ($r['decision']??null)!=='NO_OP'||($r['facts_verified']??null)!==false||($r['need_verified']??null)!==false||
                ($r['duplicate_intent_verified']??null)!==false||($r['rows'][0]['article_id']??null)!==self::ID )
                return self::blocked('review_contract');
            if(($r['rows'][0]['gsc_status']??null)!=='no_query_page_snapshot'||!array_key_exists('claim_count',$r['rows'][0])||
                ($r['rows'][0]['claim_count']!==null&&(!is_int($r['rows'][0]['claim_count'])||$r['rows'][0]['claim_count']<0||$r['rows'][0]['claim_count']>100))||
                !array_key_exists('gsc_positive_rows',$r['rows'][0])||$r['rows'][0]['gsc_positive_rows']!==null)
                return self::blocked('unexpected_provider_evidence');
            if(time()-$now>15)return self::blocked('elapsed_budget');
            $r['entry_scope']='one_fixed_pilot_local_observation';
            $r['explicit_sql_read_cap']=14;$r['nontransactional']=true;$r['provider_calls_allowed']=false;
            return $r;
        }catch(Throwable $e){return self::blocked('observation_failed');}
    }
}
