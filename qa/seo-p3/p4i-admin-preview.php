<?php
defined('ABSPATH') || exit;
/** P4I QA adapter. Existing Studio callback only; no hook registration. */
final class AISEOS_SEO_P4I_Admin_Preview {
    const ACTION='aiseos_evidence_preview';
    const PAGE='aiseos-seo-studio';
    private static function allowed(): bool {
        return is_user_logged_in()&&current_user_can('manage_options');
    }
    private static function blocked(int $http): array {
        return ['http'=>$http,'html'=>'<p role="status">Không thể rà soát bằng chứng. Chưa đủ quyền hoặc dữ liệu.</p>'];
    }
    public static function card(): string {
        if(!self::allowed())return '';
        return '<section class="p2-card aiseos-p4i-admin" aria-label="Rà soát bằng chứng SEO"><h2>Rà soát bằng chứng SEO</h2>'
            .'<p>Thử nghiệm một bài mẫu. Chỉ đọc dữ liệu tại website, không gọi GSC hay AI và không sửa nội dung.</p>'
            .'<form method="post" action="'.esc_url(admin_url('admin.php?page='.self::PAGE)).'"><input type="hidden" name="action" value="'.self::ACTION.'">'
            .wp_nonce_field(self::ACTION,'_wpnonce',false,false)
            .'<button type="submit" class="button button-secondary" style="min-height:44px;max-width:100%;white-space:normal">Rà soát 1 bài mẫu</button></form></section>';
    }
    public static function submit($method,array $raw): array {
        if($method!=='POST')return self::blocked(405);
        if(!self::allowed())return self::blocked(403);
        if(count($raw)!==2||($raw['action']??null)!==self::ACTION||!is_string($raw['_wpnonce']??null)||$raw['_wpnonce']===''||strlen($raw['_wpnonce'])>128)return self::blocked(400);
        $nonce=wp_verify_nonce(wp_unslash($raw['_wpnonce']),self::ACTION);
        if($nonce!==1&&$nonce!==2)return self::blocked(403);
        $files=[
            'class-p3-inventory-evidence.php'=>'AISEOS_SEO_Content_Inventory_Evidence',
            'class-p4a-evidence-review.php'=>'AISEOS_SEO_P4_Evidence_Review',
            'class-p4b-title-inventory.php'=>'AISEOS_SEO_P4_Title_Inventory',
            'class-p4c-gsc-observation.php'=>'AISEOS_SEO_P4_GSC_Observation',
            'class-p4d-claim-observation.php'=>'AISEOS_SEO_P4_Claim_Observation',
            'class-p4e-review-queue.php'=>'AISEOS_SEO_P4_Review_Queue',
            'class-p4f-review-presentation.php'=>'AISEOS_SEO_P4_Review_Presentation',
            'class-p4h-read-only-entry.php'=>'AISEOS_SEO_P4_Read_Only_Entry'
        ];
        try{
            foreach($files as $file=>$class){
                if(class_exists($class,false))continue;
                $path=__DIR__.'/'.$file;
                if(!is_file($path)||!is_readable($path))return self::blocked(503);
                require_once $path;
                if(!class_exists($class,false))return self::blocked(503);
            }
            $r=AISEOS_SEO_P4_Read_Only_Entry::observe();
            if(($r['status']??null)!=='review'||($r['entry_scope']??null)!=='one_fixed_pilot_local_observation'||
                ($r['count']??null)!==1||($r['rows'][0]['article_id']??null)!==71152||($r['explicit_sql_read_cap']??null)!==14||
                ($r['provider_calls_allowed']??null)!==false||($r['decision']??null)!=='NO_OP'||($r['execution_allowed']??null)!==false||
                ($r['read_only']??null)!==true||($r['facts_verified']??null)!==false||($r['need_verified']??null)!==false||($r['duplicate_intent_verified']??null)!==false)
                return self::blocked(409);
            return ['http'=>200,'html'=>AISEOS_SEO_P4_Review_Presentation::render($r)];
        }catch(Throwable $e){return self::blocked(500);}
    }
    public static function result_page($method,array $raw): void {
        $r=self::submit($method,$raw);
        if(!headers_sent())status_header($r['http']);
        echo '<div class="wrap aiseos-p2-studio"><h1>Báo cáo bằng chứng SEO</h1>'.$r['html'].'<p><a class="button" href="'.esc_url(admin_url('admin.php?page='.self::PAGE)).'">Quay lại AI Content Studio</a></p></div>';
    }
}
