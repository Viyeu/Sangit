<?php
defined('ABSPATH') || exit;
/** Fixed HTTP observer metadata snapshot, not a transport authorization. */
final class AISEOS_SEO_P6I_HTTP_Observer_Admin {
    const ACTION='aiseos_http_observer_preview';
    const PAGE='aiseos-seo-studio';
    private const HOOKS=['all','http_request_args','pre_http_request','http_api_debug','http_api_curl','http_response','http_request_host_is_external','https_ssl_verify','https_local_ssl_verify','requests-requests.before_request','requests-requests.before_redirect','requests-requests.before_parse','requests-requests.after_request'];
    private static function allowed(): bool {
        return is_user_logged_in()&&current_user_can('manage_options');
    }
    private static function denied(int $http): array {
        return ['http'=>$http,'html'=>'<p role="status">Không thể kiểm tra HTTP observer.</p>'];
    }
    public static function card(): string {
        if(!self::allowed())return '';
        return '<section class="p2-card aiseos-p6i-observer"><h2>Kiểm tra HTTP observer</h2><p>Chỉ đọc metadata hook trong request quản trị này. Không đọc token hoặc gọi API.</p>'
            .'<form method="post" action="'.esc_url(admin_url('admin.php?page='.self::PAGE)).'"><input type="hidden" name="action" value="'.self::ACTION.'">'
            .wp_nonce_field(self::ACTION,'_wpnonce',false,false)
            .'<button type="submit" class="button button-secondary" style="min-height:44px;max-width:100%;white-space:normal">Kiểm tra HTTP observer</button></form></section>';
    }
    private static function origin($fn): array {
        $row=['origin'=>'unverified','line'=>0];
        try {
            $ref=null;
            if($fn instanceof Closure||(is_string($fn)&&function_exists($fn)))$ref=new ReflectionFunction($fn);
            elseif(is_array($fn)&&count($fn)===2&&isset($fn[0],$fn[1])&&is_string($fn[1])&&(is_object($fn[0])||(is_string($fn[0])&&class_exists($fn[0],false))))$ref=new ReflectionMethod($fn[0],$fn[1]);
            elseif(is_object($fn)&&method_exists($fn,'__invoke'))$ref=new ReflectionMethod($fn,'__invoke');
            elseif(is_string($fn)&&strpos($fn,'::')!==false){$parts=explode('::',$fn,2);if(class_exists($parts[0],false))$ref=new ReflectionMethod($parts[0],$parts[1]);}
            if(!$ref instanceof ReflectionFunctionAbstract)return $row;
            $file=$ref->getFileName();
            if($file===false)return ['origin'=>'internal','line'=>0];
            $root=rtrim(wp_normalize_path(ABSPATH),'/').'/';
            $file=wp_normalize_path($file);
            if(strpos($file,$root)!==0)return $row;
            $relative=substr($file,strlen($root));
            if(strlen($relative)>200||strpos($relative,'..')!==false||!preg_match('~^(?:wp-content/(?:plugins|mu-plugins|themes)/|wp-includes/|wp-admin/)[A-Za-z0-9_./-]+[.]php$~D',$relative))return $row;
            return ['origin'=>$relative,'line'=>max(0,(int)$ref->getStartLine())];
        }catch(Throwable $e){return $row;}
    }
    private static function snapshot(): array {
        global $wp_filter;
        $out=[];
        foreach(self::HOOKS as $name){
            $entry=['hook'=>$name,'callbacks'=>[],'truncated'=>false,'unknown'=>false];
            $hook=$wp_filter[$name]??null;
            if($hook===null){$out[]=$entry;continue;}
            if(!$hook instanceof WP_Hook||!is_array($hook->callbacks)){$entry['unknown']=true;$out[]=$entry;continue;}
            $visited=0;$groups=0;
            foreach($hook->callbacks as $priority=>$group){
                if(++$groups>20){$entry['truncated']=true;break;}
                if(!is_array($group)||!is_int($priority)){$entry['unknown']=true;break;}
                foreach($group as $item){
                    if(++$visited>20){$entry['truncated']=true;break 2;}
                    if(!is_array($item)||!array_key_exists('function',$item)){$entry['unknown']=true;continue;}
                    $entry['callbacks'][]=['priority'=>(int)$priority]+self::origin($item['function']);
                }
            }
            $out[]=$entry;
        }
        return $out;
    }
    public static function submit($method,array $raw): array {
        if($method!=='POST')return self::denied(405);
        if(!self::allowed())return self::denied(403);
        if(count($raw)!==2||($raw['action']??null)!==self::ACTION||!is_string($raw['_wpnonce']??null)||$raw['_wpnonce']===''||strlen($raw['_wpnonce'])>128)return self::denied(400);
        $nonce=wp_verify_nonce(wp_unslash($raw['_wpnonce']),self::ACTION);
        if($nonce!==1&&$nonce!==2)return self::denied(403);
        try {
            $rows=self::snapshot();
            $html='<p role="status">Đã đọc metadata HTTP observer.</p><p>Chỉ phản ánh request quản trị hiện tại. Không chứng minh an toàn token; GSC vẫn BLOCKED.</p>';
            foreach($rows as $row){
                $html.='<section class="p2-card" style="overflow-wrap:anywhere"><h2>'.esc_html($row['hook']).'</h2><p>Callback đã quan sát: '.count($row['callbacks']).($row['truncated']?' (giới hạn 20)': '').($row['unknown']?' (metadata không đầy đủ)':'').'</p>';
                if($row['callbacks']){
                    $html.='<ul>';
                    foreach($row['callbacks'] as $cb)$html.='<li>'.esc_html($cb['origin']).' · '.(int)$cb['line'].' · priority '.(int)$cb['priority'].'</li>';
                    $html.='</ul>';
                }
                $html.='</section>';
            }
            return ['http'=>200,'html'=>$html];
        }catch(Throwable $e){return self::denied(500);}
    }
    public static function result_page($method,array $raw): void {
        $r=self::submit($method,$raw);
        if(!headers_sent())status_header($r['http']);
        echo '<div class="wrap aiseos-p2-studio"><h1>HTTP observer</h1>'.$r['html'].'<p><a class="button" href="'.esc_url(admin_url('admin.php?page='.self::PAGE)).'">Quay lại AI Content Studio</a></p></div>';
    }
}
