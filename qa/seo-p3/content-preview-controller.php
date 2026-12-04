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
        $html='<section class="aiseos-p3c-preview" aria-label="Xem trước nội dung"><h2>Xem trước nội dung</h2><p>Chỉ đọc – không thực thi.</p>';
        if (($data['status']??null)!=='preview' || ($data['execution_allowed']??null)!==false ||
            ($data['read_only']??null)!==true || !is_array($data['rows']??null) || count($data['rows'])!==12)
            return $html.'<p role="status">Chưa đủ bằng chứng.</p></section>';
        $html.='<p role="status">12 bài mẫu · Chưa xác minh trùng ý định, sự thật và nhu cầu.</p><ul>';
        foreach ($data['rows'] as $row) {
            if (!is_array($row)||!is_int($row['id']??null)||($row['action']??null)!=='NO_OP') return '<p role="status">Dữ liệu xem trước không hợp lệ.</p>';
            $score=$row['readiness_score']??null;
            $html.='<li><strong>Bài #'.(int)$row['id'].'</strong> · Điểm: '.(is_int($score)&&$score>=0&&$score<=100?(string)$score:'Chưa rõ').' · NO_OP</li>';
        }
        return $html.'</ul></section>';
    }
}
