<?php
defined('ABSPATH') || exit;

/** P3 internal pilot only; no endpoint, hook, AI, persistence or execution.
 * Admin caller must provide its own nonce gate if later exposed through HTTP.
 */
final class AISEOS_SEO_Content_Pilot_Preview {
    private const ROUTES=[
        71561=>'https://sangit.vn/may-lanh-khong-nhan-remote-kiem-tra.html',
        71294=>'https://sangit.vn/dieu-hoa-co-mui-hoi-kiem-tra.html',
        71249=>'https://sangit.vn/che-do-dry-dieu-hoa-khi-nao-dung.html',
        71211=>'https://sangit.vn/dieu-hoa-bat-lai-khong-chay-ngay.html',
        71080=>'https://sangit.vn/dieu-hoa-nho-nuoc-trong-phong.html',
        70869=>'https://sangit.vn/dieu-hoa-chay-nhung-phong-lau-mat.html',
        70426=>'https://sangit.vn/so-sanh-dieu-hoa-daikin-panasonic-lg.html',
        70383=>'https://sangit.vn/ma-loi-dieu-hoa-cac-hang.html',
        70380=>'https://sangit.vn/huong-dan-su-dung-dieu-hoa-panasonic.html',
        71152=>'https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html',
        71801=>'https://sangit.vn/may-say-tu-tang-thoi-gian.html',
        71604=>'https://sangit.vn/tds-thap-co-chac-nuoc-sach.html',
    ];
    private static function blocked($reason){
        return ['status'=>'blocked','reason'=>$reason,'read_only'=>true,'execution_allowed'=>false];
    }
    public static function observe(): array {
        if(func_num_args()!==0)return self::blocked('client_input_not_allowed');
        if(!is_user_logged_in()||!current_user_can('manage_options'))return self::blocked('capability');
        if(home_url('/')!=='https://sangit.vn/'||!class_exists('AISEOS_SEO_Content_Inventory_Evidence')||!class_exists('AISEOS_SEO_Content_Evidence_Preview'))return self::blocked('scope_or_dependency');
        $now=time();$manifest=[];
        try{
            foreach(self::ROUTES as $id=>$url){
                $p=get_post($id);
                if(!is_object($p)||(int)($p->ID??0)!==$id||($p->post_type??null)!=='post'||($p->post_status??null)!=='publish'||!empty($p->post_password)||get_permalink($p)!==$url||
                    !is_string($p->post_title??null)||$p->post_title===''||strlen($p->post_title)>512||!preg_match('//u',$p->post_title)||
                    !is_string($p->post_content??null)||strlen($p->post_content)>AISEOS_SEO_Content_Evidence_Preview::MAX_HTML||!preg_match('//u',$p->post_content))return self::blocked('pilot_identity_or_content');
                $manifest[]=['id'=>$id,'url'=>$url,'title_sha'=>hash('sha256',$p->post_title),'content_sha'=>hash('sha256',$p->post_content),'observed_at'=>$now];
            }
            $r=AISEOS_SEO_Content_Inventory_Evidence::observe($now,$manifest);
            if(($r['status']??null)!=='preview')return $r;
            if(($r['observed']??null)!==count(self::ROUTES)||($r['attempted']??null)!==count(self::ROUTES)||($r['execution_allowed']??null)!==false||($r['duplicate_scope_complete']??null)!==false||($r['facts_verified']??null)!==false)return self::blocked('unexpected_preview_contract');
            $r['scope']='server_fixed_pilot_observation_only';
            return $r;
        }catch(Throwable $e){return self::blocked('pilot_observation_failed');}
    }
}
