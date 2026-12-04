<?php
defined('ABSPATH') || exit;
/** QA-only read-only Studio card; no new endpoint, form, import or provider call. */
final class AISEOS_SEO_P6E_Admin {
    public static function card(): string {
        if(func_num_args()!==0||!defined('P3_SYNTHETIC_QA')||P3_SYNTHETIC_QA!==true||
            !defined('AISEOS_P6_SYNTHETIC_QA')||AISEOS_P6_SYNTHETIC_QA!==true||
            !defined('AISEOS_P6E_STORAGE_QA')||AISEOS_P6E_STORAGE_QA!==true||
            !defined('DB_NAME')||DB_NAME!=='p3qa'||!defined('DB_HOST')||DB_HOST!=='127.0.0.1:3306'||
            !is_user_logged_in()||!current_user_can('manage_options'))return '';
        $open='<section class="p2-card aiseos-p6e-qa" aria-label="GSC giả lập"><h2>GSC — bằng chứng giả lập QA</h2>';
        $close='<p>Chưa có dữ liệu GSC thật. Không đủ bằng chứng về nhu cầu, sự thật hoặc trùng ý định. Không được sửa nội dung.</p></section>';
        try{
            $p=get_post(71152);
            if(!$p||$p->post_type!=='post'||$p->post_status!=='publish'||$p->post_password!==''||
                get_permalink($p)!=='https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html'||
                strlen($p->post_content)>262144)return $open.'<p role="status">QA BLOCKED</p>'.$close;
            if(!class_exists('AISEOS_SEO_P6E_Store',false))return $open.'<p role="status">QA BLOCKED</p>'.$close;
            $r=AISEOS_SEO_P6E_Store::preview(time(),['id'=>71152,'url'=>get_permalink($p),'content_sha'=>hash('sha256',$p->post_content)]);
            if(($r['status']??null)!=='observed'||($r['synthetic']??null)!==true||($r['live_eligible']??null)!==false||
                ($r['execution_allowed']??null)!==false||($r['decision']??null)!=='NO_OP')return $open.'<p role="status">QA BLOCKED</p>'.$close;
            return $open.'<p role="status">Hồ sơ giả lập đã được ghi nhận</p><dl><dt>Cặp truy vấn/trang</dt><dd>'.(int)$r['matched_rows'].
                '</dd><dt>Có lượt hiển thị</dt><dd>'.(int)$r['positive_rows'].'</dd><dt>Không có lượt hiển thị</dt><dd>'.(int)$r['zero_rows'].
                '</dd></dl>'.$close;
        }catch(Throwable $e){return $open.'<p role="status">QA BLOCKED</p>'.$close;}
    }
}
