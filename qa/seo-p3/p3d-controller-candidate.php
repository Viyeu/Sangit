<?php
defined('ABSPATH') || exit;
/** QA-only candidate. No registration, dependency loader, persistence or external I/O. */
final class AISEOS_SEO_Content_Preview_Controller {
    const ACTION = 'aiseos_content_preview';
    private const IDS = [70380,70383,70426,70869,71080,71152,71211,71249,71294,71561,71604,71801];
    private static function blocked(int $http, string $reason): array {
        return ['http'=>$http,'data'=>['status'=>'blocked','reason'=>$reason,'read_only'=>true,'execution_allowed'=>false]];
    }
    public static function dispatch($method, array $body): array {
        if ($method !== 'POST') return self::blocked(405,'method');
        if (!is_user_logged_in() || !current_user_can('manage_options')) return self::blocked(403,'forbidden');
        if (count($body)!==2 || ($body['action']??null)!==self::ACTION ||
            !is_string($body['_wpnonce']??null) || $body['_wpnonce']==='' || strlen($body['_wpnonce'])>128)
            return self::blocked(400,'request');
        $nonce=wp_verify_nonce($body['_wpnonce'],self::ACTION);
        if ($nonce!==1 && $nonce!==2) return self::blocked(403,'nonce');
        if (!class_exists('AISEOS_SEO_Content_Pilot_Preview',false)) return self::blocked(503,'dependency');
        try {
            $r=AISEOS_SEO_Content_Pilot_Preview::observe();
            if (($r['status']??null)!=='preview') return self::blocked(409,'observation_blocked');
            if (($r['scope']??null)!=='server_fixed_pilot_observation_only' ||
                ($r['read_only']??null)!==true || ($r['execution_allowed']??null)!==false ||
                ($r['duplicate_scope_complete']??null)!==false || ($r['facts_verified']??null)!==false ||
                ($r['attempted']??null)!==12 || ($r['observed']??null)!==12 ||
                !is_array($r['rows']??null) || count($r['rows'])!==12)
                return self::blocked(409,'contract');
            $rows=[];
            foreach ($r['rows'] as $row) {
                if (!is_array($row) || !is_int($row['id']??null) || !in_array($row['id'],self::IDS,true) ||
                    isset($rows[$row['id']]) || ($row['facts_verified']??null)!==false ||
                    ($row['duplicate_intent_verified']??null)!==false || ($row['need_verified']??null)!==false ||
                    ($row['decision']['action']??null)!=='NO_OP' || ($row['decision']['execution_allowed']??null)!==false)
                    return self::blocked(409,'row_contract');
                $score=$row['readiness_score']??null;
                $rows[$row['id']]=['id'=>$row['id'],'readiness_score'=>is_int($score)&&$score>=0&&$score<=100?$score:null,
                    'action'=>'NO_OP','facts_verified'=>false,'duplicate_intent_verified'=>false,'need_verified'=>false];
            }
            ksort($rows,SORT_NUMERIC);
            if (array_keys($rows)!==self::IDS) return self::blocked(409,'scope');
            return ['http'=>200,'data'=>['status'=>'preview','read_only'=>true,'execution_allowed'=>false,
                'observed'=>12,'duplicate_scope_complete'=>false,'facts_verified'=>false,'rows'=>array_values($rows)]];
        } catch (Throwable $e) { return self::blocked(500,'preview_failed'); }
    }
}
/** Server-rendered summary only; no button, form, script, hook or raw source. */
final class AISEOS_SEO_Content_Preview_Presentation {
    public static function render(array $data): string {
        $html='<style>.aiseos-p3c-preview{box-sizing:border-box;background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:16px;margin:16px 0;max-width:920px;color:#1d2327;overflow-wrap:anywhere}.aiseos-p3c-preview h2{margin:0 0 8px;font-size:20px}.aiseos-p3c-preview p{margin:8px 0;line-height:1.5}.aiseos-p3c-preview .p3d-metrics{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin:14px 0}.aiseos-p3c-preview .p3d-metric{background:#f6f7f7;border:1px solid #dcdcde;border-radius:8px;padding:12px;min-width:0}.aiseos-p3c-preview .p3d-metric strong{display:block;font-size:22px;line-height:1.3;font-variant-numeric:tabular-nums}.aiseos-p3c-preview ul{list-style:none;margin:12px 0 0;padding:0}.aiseos-p3c-preview li{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:4px 12px;align-items:center;border-top:1px solid #dcdcde;padding:10px 0;margin:0;line-height:1.5}.aiseos-p3c-preview .p3d-state{color:#50575e;font-size:13px;grid-column:1/-1}.aiseos-p3c-preview .p3d-score{font-variant-numeric:tabular-nums}@media(min-width:600px){.aiseos-p3c-preview li{grid-template-columns:minmax(0,1fr) auto minmax(0,1fr)}.aiseos-p3c-preview .p3d-state{grid-column:auto;text-align:right}}</style><section class="aiseos-p3c-preview" aria-label="Xem trước nội dung"><h2>Kết quả 12 bài mẫu</h2><p>Chỉ đọc – không thực thi.</p>';
        if (($data['status']??null)!=='preview' || ($data['execution_allowed']??null)!==false ||
            ($data['read_only']??null)!==true || !is_array($data['rows']??null) || count($data['rows'])!==12)
            return $html.'<p role="status">Chưa đủ bằng chứng.</p></section>';
        $rows='';$sum=0;$scored=0;
        foreach ($data['rows'] as $row) {
            if (!is_array($row)||!is_int($row['id']??null)||($row['action']??null)!=='NO_OP') return '<p role="status">Dữ liệu xem trước không hợp lệ.</p>';
            $score=$row['readiness_score']??null;
            $known=is_int($score)&&$score>=0&&$score<=100;
            if($known){$sum+=$score;$scored++;}
            $rows.='<li><strong>Bài #'.(int)$row['id'].'</strong><span class="p3d-score">Điểm: '.($known?(string)$score.'/100':'Chưa rõ').'</span><span class="p3d-state" data-action="NO_OP">Chưa thực hiện</span></li>';
        }
        $mean=$scored?number_format($sum/$scored,1,',','') . '/100':'Chưa rõ';
        $html.='<div class="p3d-metrics"><div class="p3d-metric">Điểm sẵn sàng trung bình<strong>'.$mean.'</strong><span>'.$scored.'/12 bài có điểm</span></div><div class="p3d-metric">Chưa thực hiện<strong>12/12</strong><span>Không sửa bài</span></div></div>';
        return $html.'<p role="status">Chưa xác minh trùng ý định, sự thật và nhu cầu. Điểm số không phải phê duyệt sửa nội dung.</p><ul>'.$rows.'</ul></section>';
    }
}
