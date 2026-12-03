<?php
defined('ABSPATH') || exit;
/** P2C positive-only presentation boundary. Trusted server input, no hooks or I/O. */
final class AISEOS_SEO_Internal_Link_Presentation {
    private const LABELS=['EXISTING'=>'Đã quan sát link','EXISTING_ALIAS'=>'Đã quan sát alias','REVIEW_CONTEXT'=>'Cần rà soát','BLOCKED_EVIDENCE'=>'Thiếu bằng chứng','SKIP'=>'Không phù hợp'];
    private const REASONS=[
        'EXISTING'=>['observed_body_href'],
        'EXISTING_ALIAS'=>['observed_body_href'],
        'REVIEW_CONTEXT'=>['cross_topic_existing','existing_model_not_verified','existing_policy_review','no_verified_paragraph','candidate_limit'],
        'BLOCKED_EVIDENCE'=>['metadata_or_route','incomplete_body_observation'],
        'SKIP'=>['self_link','topic_or_policy'],
    ];
    private static function blocked($reason) {return ['status'=>'blocked','reason'=>$reason,'read_only'=>true,'candidate_count'=>0];}
    private static function identity($v) {return is_string($v)&&preg_match('/^(?:post|page|product|category):[1-9][0-9]{0,18}$/D',$v);}
    public static function preview(string $snapshot,int $now,array $p,array $pairs,array $aliases=[]): array {
        if(($p['status']??null)!=='prepared'||($p['snapshot']??null)!==$snapshot||($p['policy']['read_only']??null)!==true
            ||($p['policy']['absence_verified']??null)!==false||($p['policy']['collector_scope']??null)!=='positive_only_no_global_clearance'
            ||!is_array($p['sources']??null)||!is_array($p['targets']??null)||count($p['sources'])>50||count($p['targets'])>200
            ||!$pairs||count($pairs)>400||count($aliases)>200||!class_exists('AISEOS_SEO_Internal_Link_Preview'))return self::blocked('invalid_preparation');
        foreach(['sources','targets'] as $kind)foreach($p[$kind] as $r){
            if(!is_array($r)||($r['snapshot']??null)!==$snapshot||($r['duplicate_group']??null)===false||($r['local_noindex']??null)===false
                ||($r['pillar_verified']??null)===true||isset($r['model']))return self::blocked('unexpected_clearance');
            foreach(['stored','rendered','navigation'] as $scope)if(array_key_exists($scope,$r)&&(!is_array($r[$scope])||($r[$scope]['complete']??null)!==false))return self::blocked('unexpected_clearance');
        }
        foreach($pairs as $r)if(!is_array($r)||count($r)!==2||!self::identity($r['source']??null)||!self::identity($r['target']??null))return self::blocked('invalid_pair');
        try{$plan=AISEOS_SEO_Internal_Link_Preview::plan('sangit.vn',$snapshot,$now,$p['sources'],$p['targets'],$pairs,$aliases);}
        catch(Throwable $e){return self::blocked('planner_failed');}
        if(($plan['status']??null)!=='preview'||($plan['candidate_count']??null)!==0||!is_array($plan['pairs']??null)||count($plan['pairs'])!==count($pairs))return self::blocked('planner_rejected_or_clearance');
        $rows=[];$counts=array_fill_keys(array_keys(self::LABELS),0);
        foreach($plan['pairs'] as $r){
            $d=$r['decision']??null;
            if(!is_string($d)||!isset(self::LABELS[$d])||!self::identity($r['source']??null)||!self::identity($r['target']??null)
                ||($r['stored_complete']??null)!==false||($r['rendered_complete']??null)!==false)return self::blocked('unexpected_planner_output');
            $scopes=['stored'=>0,'rendered'=>0,'navigation'=>0];$alias=false;
            foreach($r['edges']??[] as $e){$scope=$e['scope']??'';if(!isset($scopes[$scope]))return self::blocked('unexpected_scope');$scopes[$scope]++;$alias=$alias||($e['alias']??false)===true;}
            $reason=$r['reason']??null;
            if(!in_array($reason,self::REASONS[$d],true))return self::blocked('unexpected_reason');
            $rows[]=['source'=>$r['source'],'target'=>$r['target'],'decision'=>$d,'reason'=>$reason,'observed_scopes'=>$scopes,'alias_observed'=>$alias];$counts[$d]++;
        }
        return ['status'=>'preview','read_only'=>true,'candidate_count'=>0,'absence_verified'=>false,'rendered_graph_verified'=>false,
            'orphan_status_available'=>false,'sources'=>$plan['sources'],'pair_count'=>count($rows),'decisions'=>$counts,'rows'=>$rows];
    }
    public static function render(array $v): string {
        if(($v['status']??null)!=='preview'||($v['read_only']??null)!==true||($v['candidate_count']??null)!==0||($v['absence_verified']??null)!==false
            ||!is_array($v['rows']??null)||count($v['rows'])>400||($v['pair_count']??null)!==count($v['rows']))return '<p role="status">Chưa đủ bằng chứng để hiển thị.</p>';
        $out='<section aria-label="Internal Link Preview"><p role="status">Chỉ đọc. Không xác nhận thiếu link. Đề xuất mới: 0.</p><table class="widefat striped"><thead><tr><th scope="col">Nguồn</th><th scope="col">Đích</th><th scope="col">Kết quả</th></tr></thead><tbody>';
        foreach($v['rows'] as $r){
            if(!is_array($r)||!self::identity($r['source']??null)||!self::identity($r['target']??null)||!is_string($r['decision']??null)||!isset(self::LABELS[$r['decision']]))return '<p role="status">Dữ liệu không hợp lệ.</p>';
            $out.='<tr><td>'.htmlspecialchars($r['source'],ENT_QUOTES,'UTF-8').'</td><td>'.htmlspecialchars($r['target'],ENT_QUOTES,'UTF-8').'</td><td>'.self::LABELS[$r['decision']].'</td></tr>';
        }
        return $out.'</tbody></table></section>';
    }
}
