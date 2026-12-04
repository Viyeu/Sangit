<?php
defined('ABSPATH') || exit;
/** P10B fixed synthetic feedback dashboard. No actual performance or change receipt. */
final class AISEOS_SEO_P10B_Admin {
    public static function card(): string {
        if(func_num_args()!==0||!defined('P3_SYNTHETIC_QA')||P3_SYNTHETIC_QA!==true||
            !defined('AISEOS_P10_SYNTHETIC_QA')||AISEOS_P10_SYNTHETIC_QA!==true||
            !defined('DB_NAME')||DB_NAME!=='p3qa'||!defined('DB_HOST')||DB_HOST!=='127.0.0.1:3306'||
            !is_user_logged_in()||!current_user_can('manage_options'))return '';
        $open='<section class="p2-card aiseos-p10b" aria-label="Theo dõi hiệu quả SEO QA"><h2>Theo dõi hiệu quả SEO — QA</h2>';
        $close='<p>Số liệu minh họa, không phải GSC thật. Chưa xác minh hiệu quả do thay đổi nội dung; không tự rollback hoặc đặt lịch.</p></section>';
        if(!class_exists('AISEOS_SEO_P10A_Feedback',false))return $open.'<p role="status">QA BLOCKED</p>'.$close;
        try{
            $tz=new DateTimeZone('America/Los_Angeles');
            $day=new DateTimeImmutable('2026-10-10 12:00:00',$tz);
            $now=(new DateTimeImmutable('2026-11-12 12:00:00',$tz))->getTimestamp();
            $url='https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html';
            $change=['synthetic'=>true,'article_id'=>71152,'url'=>$url,'changed_at'=>$day->getTimestamp(),
                'before_sha'=>hash('sha256','QA before'),'after_sha'=>hash('sha256','QA after')];
            $html=$open.'<p role="status">Minh họa so sánh 7, 14 và 28 ngày</p><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));gap:12px">';
            foreach([7,14,28] as $days){
                $metric=static function(bool $after)use($day,$now,$url,$change,$days): array {
                    return ['schema'=>'sangit-qa-page-total/1','synthetic'=>true,'property'=>'https://sangit.vn/','page'=>$url,
                        'start'=>$day->modify($after?'+1 day':'-'.$days.' days')->format('Y-m-d'),
                        'end'=>$day->modify($after?'+'.$days.' days':'-1 day')->format('Y-m-d'),
                        'type'=>'web','data_state'=>'final','aggregation'=>'byPage','content_sha'=>$change[$after?'after_sha':'before_sha'],
                        'collected_at'=>$now,'clicks'=>($after?3:2)*$days,'impressions'=>($after?24:20)*$days];
                };
                $r=AISEOS_SEO_P10A_Feedback::compare($now,$change,$days,$metric(false),$days===28?null:$metric(true));
                if(($r['synthetic']??null)!==true||($r['execution_allowed']??null)!==false||
                    ($r['recommend_rollback']??null)!==false||($r['causality_verified']??null)!==false||
                    ($r['decision']??null)!=='NO_OP')return $open.'<p role="status">QA BLOCKED</p>'.$close;
                $html.='<section class="aiseos-p10-window"><h3>'.$days.' ngày</h3>';
                if($r['status']==='pending')$html.='<p>Chưa đủ dữ liệu sau thay đổi</p>';
                elseif($r['status']==='observed'){
                    $html.='<dl><dt>Clicks trước → sau</dt><dd>'.(int)$r['clicks_before'].' → '.(int)$r['clicks_after'].
                        '</dd><dt>Hiển thị trước → sau</dt><dd>'.(int)$r['impressions_before'].' → '.(int)$r['impressions_after'].
                        '</dd><dt>CTR trước → sau</dt><dd>'.number_format($r['ctr_before_pct'],2,'.','').'% → '.number_format($r['ctr_after_pct'],2,'.','').'%</dd></dl>';
                }else return $open.'<p role="status">QA BLOCKED</p>'.$close;
                $html.='</section>';
            }
            return $html.'</div>'.$close;
        }catch(Throwable $e){return $open.'<p role="status">QA BLOCKED</p>'.$close;}
    }
}
