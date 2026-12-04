<?php
defined('ABSPATH') || exit;
/** P5H QA candidate: administrator-only, read-only, fixed storage canary.
 * No new endpoint, hook, filesystem write, or provider call.
 */
final class AISEOS_SEO_P5H_Storage_Admin {
    const ACTION='aiseos_storage_canary_preview';
    const PAGE='aiseos-seo-studio';
    private static function allowed(): bool {
        return is_user_logged_in()&&current_user_can('manage_options');
    }
    private static function blocked(int $http): array {
        return ['http'=>$http,'html'=>'<p role="status">Chưa xác minh được kho lưu trữ riêng. Không nhập dữ liệu thật.</p>'];
    }
    public static function card(): string {
        if(!self::allowed())return '';
        return '<section class="p2-card aiseos-p5h-storage" aria-label="Kiểm tra kho bằng chứng"><h2>Kho bằng chứng riêng</h2>'
            .'<p>Kiểm tra duy nhất file mẫu vô hại. Chỉ đọc, không nhập dữ liệu SEO thật.</p>'
            .'<form method="post" action="'.esc_url(admin_url('admin.php?page='.self::PAGE)).'"><input type="hidden" name="action" value="'.self::ACTION.'">'
            .wp_nonce_field(self::ACTION,'_wpnonce',false,false)
            .'<button type="submit" class="button button-secondary" style="min-height:44px;max-width:100%;white-space:normal">Kiểm tra kho riêng</button></form></section>';
    }
    public static function submit($method,array $raw): array {
        if($method!=='POST')return self::blocked(405);
        if(!self::allowed())return self::blocked(403);
        if(count($raw)!==2||($raw['action']??null)!==self::ACTION||!is_string($raw['_wpnonce']??null)||
            $raw['_wpnonce']===''||strlen($raw['_wpnonce'])>128)return self::blocked(400);
        $nonce=wp_verify_nonce(wp_unslash($raw['_wpnonce']),self::ACTION);
        if($nonce!==1&&$nonce!==2)return self::blocked(403);
        try {
            if(!class_exists('AISEOS_SEO_P5G_Storage_Probe',false)){
                $path=__DIR__.'/class-p5g-storage-probe.php';
                if(!is_file($path)||!is_readable($path))return self::blocked(503);
                require_once $path;
            }
            if(!class_exists('AISEOS_SEO_P5G_Storage_Probe',false))return self::blocked(503);
            $r=AISEOS_SEO_P5G_Storage_Probe::observe();
            if(($r['read_only']??null)!==true||($r['decision']??null)!=='NO_OP'||
                ($r['execution_allowed']??null)!==false||($r['real_evidence_eligible']??null)!==false||
                ($r['http_isolation_verified']??null)!==false)return self::blocked(409);
            if(($r['status']??null)==='observed'&&($r['reason']??null)==='fixed_canary_read_verified')
                return ['http'=>200,'html'=>'<p role="status">PHP đọc file mẫu: PASS. Quyền, chủ sở hữu và SHA khớp.</p><p>Chưa xác minh cách ly toàn bộ vhost. Chưa được nhập dữ liệu thật.</p>'];
            if(($r['status']??null)!=='blocked')return self::blocked(409);
            $messages=['site_scope'=>'Phạm vi website không khớp.','canonical_location'=>'Chưa xác minh đường dẫn riêng.',
                'directory_mode'=>'Quyền thư mục chưa đúng.','directory_owner'=>'Chủ sở hữu thư mục chưa khớp.',
                'canary_path'=>'Chưa xác minh file mẫu.','canary_metadata'=>'Metadata file mẫu chưa đạt.',
                'runtime_read'=>'PHP chưa đọc được file mẫu.','canary_changed'=>'File mẫu thay đổi trong lúc đọc.',
                'canary_digest'=>'SHA file mẫu chưa khớp.','probe_failed'=>'Kiểm tra không thành công.'];
            $message=$messages[$r['reason']??'']??'Kiểm tra chưa đạt.';
            return ['http'=>409,'html'=>'<p role="status">PHP đọc file mẫu: BLOCKED. '.$message.'</p><p>Chưa được nhập dữ liệu thật.</p>'];
        }catch(Throwable $e){return self::blocked(500);}
    }
    public static function result_page($method,array $raw): void {
        $r=self::submit($method,$raw);
        if(!headers_sent())status_header($r['http']);
        echo '<div class="wrap aiseos-p2-studio"><h1>Kiểm tra kho bằng chứng</h1>'.$r['html'].'<p><a class="button" href="'.esc_url(admin_url('admin.php?page='.self::PAGE)).'">Quay lại AI Content Studio</a></p></div>';
    }
}
