<?php
defined('ABSPATH') || exit;
/** P8A preview rehearsal only. Fixed harmless editorial example, never article text or generated claims.
 * No AI, HTTP, file writes, draft creation, HTML execution or production eligibility.
 */
final class AISEOS_SEO_P8A_Preview {
    private static function blocked(string $why): array {
        return ['status'=>'blocked','reason'=>$why,'synthetic'=>true,'live_eligible'=>false,'read_only'=>true,
            'decision'=>'NO_OP','execution_allowed'=>false,'content_generation_allowed'=>false,
            'facts_verified'=>false,'need_verified'=>false,'duplicate_intent_verified'=>false];
    }
    public static function inspect(int $now,array $inventory,array $item): array {
        if(func_num_args()!==3||!defined('AISEOS_P8_SYNTHETIC_QA')||AISEOS_P8_SYNTHETIC_QA!==true)
            return self::blocked('qa_only');
        if(!class_exists('AISEOS_SEO_P7A_Decision',false))return self::blocked('dependency');
        if(($item['article']['id']??null)!==71152)return self::blocked('pilot_scope');
        $r=AISEOS_SEO_P7A_Decision::plan($now,$inventory,[$item]);
        if(($r['status']??null)!=='review'||($r['count']??null)!==1||($r['synthetic']??null)!==true||
            ($r['decision']??null)!=='NO_OP'||($r['execution_allowed']??null)!==false||
            ($r['content_generation_allowed']??null)!==false||($r['live_eligible']??null)!==false)
            return self::blocked('review_unavailable');
        $row=$r['rows'][0]??[];
        if(($row['article_id']??null)!==71152||($row['content_sha']??null)!==($item['article']['content_sha']??null)||
            ($row['decision']??null)!=='NO_OP'||($row['facts_verified']??null)!==false||
            ($row['need_verified']??null)!==false||($row['duplicate_intent_verified']??null)!==false)
            return self::blocked('review_binding');
        // A deterministic sample is deliberately unrelated to real post content. No arbitrary text input.
        $before="MẪU QA — Nội dung minh họa.\nĐoạn thứ nhất.\nĐoạn thứ hai.";
        $after="MẪU QA — Nội dung minh họa.\nMục 1: Đoạn thứ nhất.\nMục 2: Đoạn thứ hai.";
        return array_merge(self::blocked('evidence_gates_not_met'),['status'=>'rehearsal','article_id'=>71152,
            'article_sha'=>$row['content_sha'],'example_kind'=>'fixed_formatting_fixture_not_article',
            'before'=>$before,'after'=>$after,'before_sha'=>hash('sha256',$before),'after_sha'=>hash('sha256',$after),
            'review_tasks'=>array_column($row['review_tasks'],'kind'),'real_preview_allowed'=>false]);
    }
}
