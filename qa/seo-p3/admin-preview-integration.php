<?php
defined('ABSPATH') || exit;
/** QA candidate: only called by the existing Studio page callback; no registration. */
final class AISEOS_SEO_P3C_Admin_Preview {
    const ACTION = 'aiseos_content_preview';
    const PAGE = 'aiseos-seo-studio';
    private static function allowed(): bool {
        return is_user_logged_in() && current_user_can('manage_options');
    }
    private static function blocked(int $http): array {
        return ['http'=>$http,'html'=>'<p role="status">Không thể xem trước. Chưa đủ quyền hoặc bằng chứng.</p>'];
    }
    public static function card(): string {
        if (!self::allowed()) return '';
        $url=esc_url(admin_url('admin.php?page='.self::PAGE));
        return '<section class="p2-card aiseos-p3c-admin" aria-label="Xem trước SEO nội dung"><h2>Xem trước SEO nội dung</h2>'
            .'<p>Chỉ đọc 12 bài mẫu. Không sửa bài, không gọi AI và không chạy tác vụ SEO.</p>'
            .'<form method="post" action="'.$url.'"><input type="hidden" name="action" value="'.self::ACTION.'">'
            .wp_nonce_field(self::ACTION,'_wpnonce',false,false)
            .'<button type="submit" class="button button-secondary" style="min-height:44px;max-width:100%;white-space:normal">Xem trước 12 bài mẫu</button></form></section>';
    }
    public static function submit($method,array $raw): array {
        if ($method!=='POST') return self::blocked(405);
        if (!self::allowed()) return self::blocked(403);
        if (count($raw)!==2 || ($raw['action']??null)!==self::ACTION ||
            !is_string($raw['_wpnonce']??null) || $raw['_wpnonce']==='' || strlen($raw['_wpnonce'])>128)
            return self::blocked(400);
        $nonce=wp_unslash($raw['_wpnonce']);
        $verified=wp_verify_nonce($nonce,self::ACTION);
        if ($verified!==1 && $verified!==2) return self::blocked(403);
        // Exact local dependency paths, no client-selected files or automatic execution.
        $files=[
            'class-p3-decision-preview.php'=>'SangIT_P3_QA_Decision',
            'class-p3-evidence-preview.php'=>'AISEOS_SEO_Content_Evidence_Preview',
            'class-p3-inventory-evidence.php'=>'AISEOS_SEO_Content_Inventory_Evidence',
            'class-p3-pilot-preview.php'=>'AISEOS_SEO_Content_Pilot_Preview',
            'class-p3-content-preview-controller.php'=>'AISEOS_SEO_Content_Preview_Controller',
            'class-topic-map-preview.php'=>'AISEOS_SEO_Topic_Map_Preview',
        ];
        try {
            foreach($files as $file=>$class){
                if(class_exists($class,false))continue;
                $path=__DIR__.'/'.$file;
                if(!is_file($path)||!is_readable($path))return self::blocked(503);
                require_once $path;
                if(!class_exists($class,false))return self::blocked(503);
            }
            if(!class_exists('AISEOS_SEO_Content_Preview_Presentation',false))return self::blocked(503);
            $r=AISEOS_SEO_Content_Preview_Controller::dispatch('POST',['action'=>self::ACTION,'_wpnonce'=>$nonce]);
            if(($r['http']??null)!==200||($r['data']['status']??null)!=='preview')return self::blocked(is_int($r['http']??null)&&in_array($r['http'],[400,403,405,409,500,503],true)?$r['http']:500);
            return ['http'=>200,'html'=>AISEOS_SEO_Content_Preview_Presentation::render($r['data'])];
        }catch(Throwable $e){return self::blocked(500);}
    }
    public static function result_page($method,array $raw): void {
        $r=self::submit($method,$raw);
        // WP admin header may already have been emitted: response is a safe page state,
        // not a claim that an HTTP error status can still be sent.
        if(!headers_sent())status_header($r['http']);
        echo '<div class="wrap aiseos-p2-studio"><h1>Xem trước SEO nội dung</h1>'.$r['html']
            .'<p><a class="button" href="'.esc_url(admin_url('admin.php?page='.self::PAGE)).'">Quay lại AI Content Studio</a></p></div>';
    }
}
