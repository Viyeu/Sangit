<?php
defined('ABSPATH') || exit;
/** Fixed synthetic diff display. No raw post text or controls. */
final class AISEOS_SEO_P8B_Presentation {
    public static function render(int $now,array $inventory,array $item): string {
        if(func_num_args()!==3||!defined('AISEOS_P8_SYNTHETIC_QA')||AISEOS_P8_SYNTHETIC_QA!==true||
            !class_exists('AISEOS_SEO_P8A_Preview',false))return '';
        $open='<section class="aiseos-p8-preview" aria-label="Xem trước nội dung QA"><h2>Xem trước cải thiện nội dung — QA</h2>';
        $close='<p>Chỉ minh họa cách trình bày, không phải nội dung bài viết. Chưa đủ bằng chứng để tạo đề xuất thật hoặc áp dụng thay đổi.</p></section>';
        $r=AISEOS_SEO_P8A_Preview::inspect($now,$inventory,$item);
        if(($r['status']??null)!=='rehearsal'||($r['real_preview_allowed']??null)!==false||
            ($r['decision']??null)!=='NO_OP'||($r['execution_allowed']??null)!==false)
            return $open.'<p role="status">QA BLOCKED</p>'.$close;
        $escape=static function(string $s): string {return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
        return $open.'<p role="status">Bài mẫu #'.(int)$r['article_id'].' — minh họa giả lập</p>'
            .'<div class="aiseos-p8-compare" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));gap:12px">'
            .'<section><h3>Trước (mẫu QA)</h3><p style="white-space:pre-wrap;overflow-wrap:anywhere">'.$escape($r['before']).'</p></section>'
            .'<section><h3>Sau (mẫu QA)</h3><p style="white-space:pre-wrap;overflow-wrap:anywhere">'.$escape($r['after']).'</p></section></div>'
            .'<p>Việc kiểm chứng còn lại: '.count($r['review_tasks']).'. Xem danh sách rà soát P7.</p>'.$close;
    }
}
