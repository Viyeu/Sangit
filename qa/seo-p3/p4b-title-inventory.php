<?php
defined('ABSPATH') || exit;
/** QA-only narrow title inventory. No endpoint, persistence, network or semantic clearance. */
final class AISEOS_SEO_P4_Title_Inventory {
    private const IDS=[70380,70383,70426,70869,71080,71152,71211,71249,71294,71561,71604,71801];
    private const LIMIT=5000;
    private const STATUSES=['publish','draft','pending','future','private'];
    private static function blocked($why): array {
        return ['status'=>'blocked','reason'=>$why,'read_only'=>true,'execution_allowed'=>false,'duplicate_intent_verified'=>false,'decision'=>'NO_OP'];
    }
    private static function snapshot(): ?array {
        global $wpdb;
        $all=[];$counts=[];
        foreach(self::STATUSES as $status){
            $remaining=self::LIMIT-count($all);
            // Fixed projection only. No post body, credentials or caller-controlled SQL.
            $sql=$wpdb->prepare("SELECT ID,post_status,post_title,post_password <> '' AS protected,post_modified_gmt FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = %s ORDER BY ID ASC LIMIT %d",$status,$remaining+1);
            $rows=$wpdb->get_results($sql,ARRAY_A);
            if(!is_array($rows)||$wpdb->last_error!==''||count($rows)>$remaining)return null;
            $prev=0;$counts[$status]=count($rows);
            foreach($rows as $r){
                $id=(int)($r['ID']??0);
                if($id<=$prev||isset($all[$id])||($r['post_status']??null)!==$status||
                    !is_string($r['post_title']??null)||strlen($r['post_title'])>4096||!preg_match('//u',$r['post_title'])||
                    !in_array((string)($r['protected']??''),['0','1'],true)||!is_string($r['post_modified_gmt']??null))return null;
                $all[$id]=['status'=>$status,'title'=>$r['post_title'],'protected'=>(string)$r['protected']==='1','modified'=>$r['post_modified_gmt']];
                $prev=$id;
            }
        }
        ksort($all,SORT_NUMERIC);
        return ['counts'=>$counts,'rows'=>$all];
    }
    private static function normalized(string $title): string {
        $s=mb_strtolower(remove_accents($title),'UTF-8');
        return trim(preg_replace('/[^\p{L}\p{N}]+/u',' ',$s));
    }
    private static function tokens(string $s): array {
        return array_values(array_unique(array_filter(explode(' ',$s),static function($t){return $t!=='';})));
    }
    public static function observe(int $id): array {
        if(func_num_args()!==1||!is_user_logged_in()||!current_user_can('manage_options'))return self::blocked('capability_or_args');
        if(!in_array($id,self::IDS,true)||home_url('/')!=='https://sangit.vn/'||!function_exists('mb_strtolower'))return self::blocked('scope');
        try{
            $a=self::snapshot();
            if($a===null)return self::blocked('inventory_invalid_or_limit');
            $target=$a['rows'][$id]??null;
            if(!$target||$target['status']!=='publish'||$target['protected'])return self::blocked('target_ineligible');
            $base=self::normalized($target['title']);$tokens=self::tokens($base);
            if(!$tokens)return self::blocked('empty_title');
            $found=[];$hidden=0;
            foreach($a['rows'] as $other=>$r){
                if($other===$id)continue;
                $norm=self::normalized($r['title']);$t=self::tokens($norm);
                if(!$t)continue;
                $exact=$norm===$base;$union=count(array_unique(array_merge($tokens,$t)));
                $score=$union?intdiv(100*count(array_intersect($tokens,$t)),$union):0;
                if(!$exact&&($score<70||count($tokens)<3||count($t)<3))continue;
                if($r['status']!=='publish'||$r['protected']){$hidden++;continue;}
                $found[]=['id'=>$other,'score'=>$score,'signal'=>$exact?'normalized_title_equal':'token_overlap'];
            }
            usort($found,static function($x,$y){return $y['score']<=>$x['score']?:$x['id']<=>$y['id'];});
            $b=self::snapshot();
            if($b===null||$a!==$b)return self::blocked('inventory_or_metadata_drift');
            return ['status'=>'observed','scope'=>'post_five_explicit_statuses_title_metadata_only','read_only'=>true,'execution_allowed'=>false,
                'inventory_counts'=>$a['counts'],'inventory_sha'=>hash('sha256',serialize($a)),'repeated_equal'=>true,'not_transactional'=>true,
                'target_id'=>$id,'target_title_sha'=>hash('sha256',$target['title']),'public_candidate_count'=>count($found),'public_candidates'=>array_slice($found,0,20),
                'restricted_candidate_count'=>$hidden,'semantic_scan_complete'=>false,'duplicate_intent_verified'=>false,'body_coverage'=>false,'decision'=>'NO_OP'];
        }catch(Throwable $e){return self::blocked('observation_failed');}
    }
}
