<?php
defined('ABSPATH') || exit;
/** P7B QA-only rendering of bounded P7 review plans. No I/O or execution controls. */
final class AISEOS_SEO_P7B_Presentation {
    private const LABELS=[
        'REVIEW_SAFETY_CLAIMS'=>'Rà soát thông tin an toàn',
        'RESOLVE_SOURCE_CONFLICT'=>'Đối chiếu nguồn mâu thuẫn',
        'RECHECK_TIME_SENSITIVE_CLAIMS'=>'Kiểm tra lại thông tin có thể thay đổi',
        'COMPARE_SEARCH_INTENT'=>'Đối chiếu ý định tìm kiếm',
        'RECONCILE_INVENTORY'=>'Đối soát danh sách bài viết',
        'COLLECT_TITLE_OBSERVATION'=>'Bổ sung quan sát tiêu đề',
        'COLLECT_CLAIM_OBSERVATIONS'=>'Bổ sung hồ sơ kiểm chứng',
        'COMPLETE_CLAIM_REVIEW'=>'Hoàn tất kiểm chứng các nhận định',
        'COLLECT_AUTHENTIC_GSC'=>'Bổ sung dữ liệu GSC đáng tin cậy',
        'VERIFY_GSC_PROVENANCE_AND_NEED'=>'Xác minh nguồn GSC và nhu cầu tìm kiếm',
        'COMPLETE_SEMANTIC_REVIEW'=>'Hoàn tất đối chiếu ngữ nghĩa',
        'COMPLETE_FACTUAL_REVIEW'=>'Hoàn tất kiểm chứng sự thật',
        'VERIFY_SEARCH_NEED'=>'Xác minh nhu cầu tìm kiếm'
    ];
    public static function render(int $now,array $inventory,array $items): string {
        if(func_num_args()!==3||!defined('AISEOS_P7_SYNTHETIC_QA')||AISEOS_P7_SYNTHETIC_QA!==true||
            !class_exists('AISEOS_SEO_P7A_Decision',false))return '';
        $open='<section class="aiseos-p7-review" aria-label="Danh sách rà soát SEO"><h2>Danh sách rà soát SEO — QA</h2>';
        $close='<p>Chỉ rà soát bằng chứng. Chưa được sửa nội dung, tạo bài, chèn liên kết hoặc gọi AI. Dữ liệu giả lập không xác nhận nhu cầu tìm kiếm.</p></section>';
        $r=AISEOS_SEO_P7A_Decision::plan($now,$inventory,$items);
        if(($r['status']??null)!=='review'||($r['decision']??null)!=='NO_OP'||($r['execution_allowed']??null)!==false)
            return $open.'<p role="status">QA BLOCKED — chưa đủ bằng chứng.</p>'.$close;
        $html=$open.'<p role="status">'.(int)$r['count'].' bài cần rà soát. Thứ tự theo mức khẩn cấp kiểm chứng, không phải tiềm năng tăng thứ hạng.</p>';
        $html.='<ol>';
        foreach($r['rows'] as $row){
            if(($row['execution_allowed']??null)!==false||($row['content_generation_allowed']??null)!==false||
                ($row['decision']??null)!=='NO_OP'||!isset(self::LABELS[$row['next_review']]))
                return $open.'<p role="status">QA BLOCKED — chưa đủ bằng chứng.</p>'.$close;
            $html.='<li><article><h3>Bài #'.(int)$row['article_id'].'</h3><p><strong>Việc tiếp theo: </strong>'.self::LABELS[$row['next_review']].'</p>';
            $html.='<p>Nhận định đã quan sát: '.($row['claim_count']===null?'Chưa có':(string)(int)$row['claim_count']).'</p>';
            $html.='<p>GSC: '.($row['gsc_positive_rows']===null?'Chưa có dữ liệu':(string)(int)$row['gsc_positive_rows'].' cặp có hiển thị (chưa xác minh nguồn)').'</p><ul>';
            foreach($row['review_tasks'] as $task){
                if(!isset(self::LABELS[$task['kind']]))return $open.'<p role="status">QA BLOCKED — chưa đủ bằng chứng.</p>'.$close;
                $html.='<li>'.self::LABELS[$task['kind']].'</li>';
            }
            $html.='</ul></article></li>';
        }
        return $html.'</ol>'.$close;
    }
}
