<?php
defined('ABSPATH') || exit;
/** Disposable native QA adapter; one fixed published fixture, no real proposal. */
final class AISEOS_SEO_P8C_Admin {
    private static function enabled(): bool {
        return defined('P3_SYNTHETIC_QA')&&P3_SYNTHETIC_QA===true&&
            defined('AISEOS_P7_SYNTHETIC_QA')&&AISEOS_P7_SYNTHETIC_QA===true&&
            defined('AISEOS_P8_SYNTHETIC_QA')&&AISEOS_P8_SYNTHETIC_QA===true&&
            defined('DB_NAME')&&DB_NAME==='p3qa'&&defined('DB_HOST')&&DB_HOST==='127.0.0.1:3306'&&
            is_user_logged_in()&&current_user_can('manage_options');
    }
    public static function card(): string {
        if(func_num_args()!==0||!self::enabled())return '';
        $blocked='<section class="p2-card aiseos-p8c"><h2>Content Preview — QA</h2><p role="status">QA BLOCKED — chưa đủ bằng chứng.</p><p>Không được sửa nội dung.</p></section>';
        try{
            $p=get_post(71152);$url='https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html';
            if(!$p||$p->post_type!=='post'||$p->post_status!=='publish'||$p->post_password!==''||
                get_permalink($p)!==$url||strlen($p->post_content)>262144||strlen($p->post_title)>512)
                return $blocked;
            if(!class_exists('AISEOS_SEO_P8B_Presentation',false))return $blocked;
            $now=time();$a=['id'=>71152,'url'=>$url,'content_sha'=>hash('sha256',$p->post_content),
                'title_sha'=>hash('sha256',$p->post_title),'observed_at'=>$now];
            // This is deliberately one synthetic membership observation, not a scan of the WP inventory.
            $inventory=['page_ids'=>[[71152]],'reported_total'=>1,'page_size'=>1];
            $html=AISEOS_SEO_P8B_Presentation::render($now,$inventory,['article'=>$a]);
            if($html==='')return $blocked;
            return '<div class="p2-card aiseos-p8c"><p>Phạm vi: một bài mẫu QA; không sử dụng nội dung thật trong phần so sánh.</p>'.$html.'</div>';
        }catch(Throwable $e){return $blocked;}
    }
}
