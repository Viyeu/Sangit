<?php
defined('ABSPATH') || exit;
/** P5E QA-only composition. No live GSC, caller-selected path, or persistence.
 * The observation must originate from the server-owned P4H read-only entry.
 */
final class AISEOS_SEO_P5_Claim_Review {
    private static function blocked(string $reason): array {
        return ['status'=>'blocked','reason'=>$reason,'read_only'=>true,'execution_allowed'=>false,
            'decision'=>'NO_OP','facts_verified'=>false,'need_verified'=>false,'duplicate_intent_verified'=>false];
    }
    public static function review(int $now,array $article,array $inventory,?array $title=null): array {
        if(func_num_args()>4||!defined('AISEOS_P5_SYNTHETIC_QA')||AISEOS_P5_SYNTHETIC_QA!==true||
            ($article['id']??null)!==71152||($article['url']??null)!=='https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html')
            return self::blocked('qa_scope');
        foreach(['AISEOS_SEO_P5_Private_Claim_Store','AISEOS_SEO_P4_Review_Queue'] as $class)
            if(!class_exists($class,false))return self::blocked('dependency_missing');
        try{
            $archive=null;
            $hasRoot=defined('AISEOS_P5_QA_PRIVATE_ROOT');$hasWeb=defined('AISEOS_P5_QA_WEBROOT');
            if($hasRoot!==$hasWeb)return self::blocked('private_configuration');
            if($hasRoot){
                if(!is_string(AISEOS_P5_QA_PRIVATE_ROOT)||!is_string(AISEOS_P5_QA_WEBROOT))return self::blocked('private_configuration');
                $source=AISEOS_SEO_P5_Private_Claim_Store::load($now,$article,AISEOS_P5_QA_PRIVATE_ROOT,AISEOS_P5_QA_WEBROOT);
                if(($source['read_only']??null)!==true||($source['execution_allowed']??null)!==false||
                    ($source['decision']??null)!=='NO_OP'||($source['facts_verified']??null)!==false)
                    return self::blocked('claim_source_contract');
                if(($source['status']??null)==='observed'&&is_array($source['archive']??null))$archive=$source['archive'];
                elseif(($source['status']??null)!=='missing'||!array_key_exists('archive',$source)||$source['archive']!==null)
                    return self::blocked('claim_source_blocked');
            }
            // Deliberately no GSC parameter, even for signed synthetic fixtures.
            $r=AISEOS_SEO_P4_Review_Queue::batch($now,$inventory,[['article'=>$article,'title'=>$title,'claims'=>$archive]]);
            $row=$r['rows'][0]??null;
            if(($r['status']??null)!=='review'||($r['count']??null)!==1||!is_array($row)||
                ($row['article_id']??null)!==71152||($row['gsc_status']??null)!=='no_query_page_snapshot'||
                !array_key_exists('gsc_positive_rows',$row)||$row['gsc_positive_rows']!==null||
                !array_key_exists('claim_count',$row)||($archive===null?$row['claim_count']!==null:(!is_int($row['claim_count'])||$row['claim_count']<0||$row['claim_count']>100)))
                return self::blocked('review_contract');
            foreach([$r,$row] as $v)if(($v['read_only']??null)!==true||($v['execution_allowed']??null)!==false||
                ($v['decision']??null)!=='NO_OP'||($v['facts_verified']??null)!==false||($v['need_verified']??null)!==false||
                ($v['duplicate_intent_verified']??null)!==false)return self::blocked('review_clearance');
            return $r;
        }catch(Throwable $e){return self::blocked('review_failed');}
    }
}
