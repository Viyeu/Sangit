<?php
defined('ABSPATH') || exit;
/** P4F static server-side presentation, trusted P4E result only. No loader or endpoint. */
final class AISEOS_SEO_P4_Review_Presentation {
    private const IDS=[70380,70383,70426,70869,71080,71152,71211,71249,71294,71561,71604,71801];
    private const PRIORITIES=[10=>['safety_review','An toàn kỹ thuật'],20=>['conflict_review','Thông tin mâu thuẫn'],30=>['dynamic_recheck','Thông tin biến động'],40=>['title_review','Tiêu đề tương đồng'],50=>['evidence_needed','Thiếu bằng chứng']];
    private const REASONS=['safety_review'=>'Cần rà soát an toàn','conflict_review'=>'Cần đối chiếu mâu thuẫn','dynamic_recheck'=>'Cần kiểm tra dữ liệu biến động','title_candidates_review'=>'Có tín hiệu tương đồng tiêu đề','title_observation_missing'=>'Chưa có quan sát tiêu đề','historical_inventory_duplicates'=>'Inventory lịch sử có ID trùng','claim_archive_missing'=>'Chưa có hồ sơ claim','selected_claims_only'=>'Mới rà soát claim chọn lọc','gsc_observation_missing'=>'Chưa có dữ liệu GSC','gsc_positive_observation_only'=>'Có tín hiệu GSC, chưa xác minh nhu cầu','gsc_no_positive_row_not_absence'=>'Không có tín hiệu dương, chưa kết luận nhu cầu','semantic_review_incomplete'=>'Chưa xác minh trùng ý định','facts_review_incomplete'=>'Chưa xác minh đầy đủ thông tin','need_review_incomplete'=>'Chưa xác minh nhu cầu'];
    private const GSC=['no_query_page_snapshot'=>'Chưa có dữ liệu','positive_observation'=>'Có tín hiệu quan sát','zero_observation_not_absence'=>'Có dòng bằng 0','no_matching_rows_not_absence'=>'Không có dòng phù hợp'];
    private static function safe(array $r): bool {
        return ($r['status']??null)==='review'&&($r['read_only']??null)===true&&($r['execution_allowed']??null)===false&&($r['decision']??null)==='NO_OP'
            &&($r['facts_verified']??null)===false&&($r['need_verified']??null)===false&&($r['duplicate_intent_verified']??null)===false;
    }
    private static function count_ok($v,int $cap): bool {return $v===null||(is_int($v)&&$v>=0&&$v<=$cap);}
    private static function number($v): string {return $v===null?'Chưa có':(string)$v;}
    private static function invalid(): string {return '<section class="aiseos-p4f-review" aria-label="Rà soát bằng chứng"><h2>Rà soát bằng chứng SEO</h2><p role="status">Dữ liệu chưa đủ hoặc không hợp lệ. Chỉ đọc, không thực thi.</p></section>';}
    public static function render(array $data): string {
        if(!self::safe($data)||($data['scope']??null)!=='bounded_editorial_triage_only'||!is_array($data['rows']??null)||
            count($data['rows'])<1||count($data['rows'])>12||($data['count']??null)!==count($data['rows']))return self::invalid();
        $seen=[];$rows=[];$prevRank=0;$prevId=0;
        foreach($data['rows'] as $r){
            if(!is_array($r)||!self::safe($r)||!is_int($r['article_id']??null)||!in_array($r['article_id'],self::IDS,true)||isset($seen[$r['article_id']])||
                !is_string($r['content_sha']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['content_sha'])||
                !is_int($r['priority_rank']??null)||!isset(self::PRIORITIES[$r['priority_rank']])||
                ($r['priority_kind']??null)!==self::PRIORITIES[$r['priority_rank']][0]||
                !is_array($r['reasons']??null)||!$r['reasons']||count($r['reasons'])>count(self::REASONS)||
                !is_array($r['title']??null)||!is_string($r['gsc_status']??null)||!isset(self::GSC[$r['gsc_status']])||
                !array_key_exists('claim_count',$r)||!self::count_ok($r['claim_count'],100)||
                !array_key_exists('gsc_positive_rows',$r)||!self::count_ok($r['gsc_positive_rows'],5000))return self::invalid();
            $id=$r['article_id'];$rank=$r['priority_rank'];$b=$r['title'];
            if($rank<$prevRank||($rank===$prevRank&&$id<=$prevId))return self::invalid();
            if(!in_array($b['status']??null,['missing','observed_title_only'],true)||!array_key_exists('public',$b)||!array_key_exists('restricted',$b)||
                !self::count_ok($b['public'],4999)||!self::count_ok($b['restricted'],4999)||
                ($b['status']==='missing'&&($b['public']!==null||$b['restricted']!==null))||
                ($b['status']==='observed_title_only'&&($b['public']===null||$b['restricted']===null||$b['public']+$b['restricted']>4999)))return self::invalid();
            if(($r['gsc_status']==='no_query_page_snapshot'&&$r['gsc_positive_rows']!==null)||
                ($r['gsc_status']==='positive_observation'&&(!is_int($r['gsc_positive_rows'])||$r['gsc_positive_rows']<1))||
                (in_array($r['gsc_status'],['zero_observation_not_absence','no_matching_rows_not_absence'],true)&&$r['gsc_positive_rows']!==0))return self::invalid();
            $why=[];foreach($r['reasons'] as $reason){if(!is_string($reason)||!isset(self::REASONS[$reason])||isset($why[$reason]))return self::invalid();$why[$reason]=self::REASONS[$reason];}
            foreach(['semantic_review_incomplete','facts_review_incomplete','need_review_incomplete'] as $required)if(!isset($why[$required]))return self::invalid();
            $seen[$id]=true;$prevId=$id;$prevRank=$rank;
            $rows[]=['id'=>$id,'rank'=>$rank,'priority'=>self::PRIORITIES[$rank][1],'why'=>array_values($why),'claims'=>$r['claim_count'],'public'=>$b['public'],'restricted'=>$b['restricted'],'gsc'=>self::GSC[$r['gsc_status']],'positive'=>$r['gsc_positive_rows']];
        }
        $html='<style>.aiseos-p4f-review{box-sizing:border-box;max-width:100%;min-width:0;overflow-wrap:anywhere}.aiseos-p4f-review .p4f-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:12px;list-style:none;margin:0;padding:0}.aiseos-p4f-review .p4f-card{box-sizing:border-box;min-width:0;border:1px solid #dcdcde;border-radius:8px;background:#fff;color:#1d2327;padding:12px;margin:0}.aiseos-p4f-review h3{margin:0 0 8px;font-size:16px;line-height:1.5}.aiseos-p4f-review p{margin:6px 0;line-height:1.5}.aiseos-p4f-review dl{display:grid;grid-template-columns:minmax(0,1fr);gap:4px;margin:8px 0}.aiseos-p4f-review dt{font-weight:600}.aiseos-p4f-review dd{margin:0 0 5px}.aiseos-p4f-review .p4f-reasons{list-style:disc;padding-inline-start:18px;margin:8px 0}.aiseos-p4f-review .p4f-note{padding:10px;border:1px solid #dcdcde;border-radius:6px}@media(min-width:1000px){.aiseos-p4f-review .p4f-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}</style>';
        $html.='<section class="aiseos-p4f-review" aria-label="Rà soát bằng chứng"><h2>Rà soát bằng chứng SEO</h2><p role="status">'.count($rows).' bài mẫu · '.count($rows).' chưa thực hiện</p><p class="p4f-note">Chỉ đọc. Thứ tự rà soát không phải điểm SEO. Chưa xác minh đầy đủ trùng ý định, thông tin và nhu cầu tìm kiếm. Không có quyền thực thi.</p><ol class="p4f-grid">';
        foreach($rows as $r){
            $html.='<li class="p4f-card" data-article="'.(int)$r['id'].'" data-action="NO_OP"><h3>Bài #'.(int)$r['id'].' — '.$r['priority'].'</h3><p>Chưa thực hiện</p><dl><dt>Tiêu đề tương đồng công khai</dt><dd>'.self::number($r['public']).'</dd><dt>Tín hiệu giới hạn truy cập</dt><dd>'.self::number($r['restricted']).'</dd><dt>Claim đã ghi nhận</dt><dd>'.self::number($r['claims']).'</dd><dt>GSC</dt><dd>'.$r['gsc'].' · Dòng dương: '.self::number($r['positive']).'</dd></dl><ul class="p4f-reasons">';
            foreach($r['why'] as $label)$html.='<li>'.$label.'</li>';
            $html.='</ul></li>';
        }
        return $html.'</ol></section>';
    }
}
