<?php
defined('ABSPATH') || exit;

/** P2C bounded admin pilot. No hook registration, network, persistence or write operations. */
final class AISEOS_SEO_Internal_Link_Admin {
    const ACTION = 'aiseos_internal_link_preview';
    private const ROUTES = [
        71561=>['post','/may-lanh-khong-nhan-remote-kiem-tra.html'],
        71211=>['post','/dieu-hoa-bat-lai-khong-chay-ngay.html'],
        71249=>['post','/che-do-dry-dieu-hoa-khi-nao-dung.html'],
        71294=>['post','/dieu-hoa-co-mui-hoi-kiem-tra.html'],
        71080=>['post','/dieu-hoa-nho-nuoc-trong-phong.html'],
        70869=>['post','/dieu-hoa-chay-nhung-phong-lau-mat.html'],
        70383=>['post','/ma-loi-dieu-hoa-cac-hang.html'],
        70380=>['post','/huong-dan-su-dung-dieu-hoa-panasonic.html'],
        70426=>['post','/so-sanh-dieu-hoa-daikin-panasonic-lg.html'],
        71152=>['post','/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html'],
        71801=>['post','/may-say-tu-tang-thoi-gian.html'],
        71604=>['post','/tds-thap-co-chac-nuoc-sach.html'],
        47191=>['page','/dich-vu-dien-lanh.html'],
        70527=>['product','/cua-hang/may-lanh-daikin-inverter-1-hp-ftkb25zvmv.html'],
    ];
    private const PAIRS = [
        [71561,71211],[71561,47191],[71211,70383],[71211,70527],[71211,71561],
        [71249,70380],[71249,47191],[71294,71080],[71294,47191],
        [71080,70869],[71080,70527],[71080,47191],[70869,70383],[70869,47191],
        [70383,70380],[70383,70426],[70380,70383],[70426,70383],[71152,70527],
        [71801,47191],[71801,71211],[71604,47191],[71604,71211],
    ];

    private static function reject($code,$reason) {
        return ['http'=>$code,'data'=>['status'=>'blocked','reason'=>$reason,'read_only'=>true,'candidate_count'=>0]];
    }
    public static function authorized($method,array $body): bool {
        if($method!=='POST'||!is_user_logged_in()||!current_user_can('manage_options'))return false;
        if(count($body)!==2||($body['action']??null)!==self::ACTION||!is_string($body['_wpnonce']??null)
            ||strlen($body['_wpnonce'])>128||$body['_wpnonce']==='')return false;
        $verified=wp_verify_nonce($body['_wpnonce'],self::ACTION);
        return $verified===1||$verified===2;
    }
    private static function dependencies(): bool {
        if(!defined('AISEOS_SEO_PATH'))return false;
        foreach(['includes/class-topic-map-preview.php','includes/class-internal-link-preview.php',
            'includes/class-internal-link-observations.php','includes/class-internal-link-collector.php',
            'admin/class-internal-link-presentation.php'] as $file){
            $path=AISEOS_SEO_PATH.$file;
            if(!is_file($path)||!is_readable($path))return false;
            require_once $path;
        }
        return class_exists('AISEOS_SEO_Topic_Map_Preview')&&class_exists('AISEOS_SEO_Internal_Link_Collector')
            &&class_exists('AISEOS_SEO_Internal_Link_Presentation')&&class_exists('AISEOS_SEO_Site_Config');
    }
    private static function inventory(int $now) {
        if(home_url('/')!=='https://sangit.vn/')return null;
        $rows=[];$public=(string)get_option('blog_public','0')==='1';
        $noindex=array_fill_keys(AISEOS_SEO_Site_Config::noindex_ids(),true);
        foreach(self::ROUTES as $id=>$route){
            [$type,$path]=$route;$p=get_post($id);
            if(!is_object($p)||(int)$p->ID!==$id||$p->post_type!==$type||$p->post_status!=='publish'||!empty($p->post_password)
                ||!is_string($p->post_title)||get_permalink($p)!=='https://sangit.vn'.$path)return null;
            $tax=$type==='product'?'product_cat':($type==='post'?'category':'');
            $names=$tax?wp_get_object_terms($id,$tax,['fields'=>'names','number'=>10,'orderby'=>'term_id','order'=>'ASC']):[];
            if(!is_array($names)||count($names)>10)return null;
            $robots=get_post_meta($id,'_aiseos_robots',true);
            $excluded=!$public||isset($noindex[$id])||(is_array($robots)&&!empty($robots['noindex']));
            $rows[]=['id'=>$id,'type'=>$type,'status'=>'publish','url'=>'https://sangit.vn'.$path,
                'title'=>$p->post_title,'taxonomy'=>$names,'indexable'=>$excluded?false:null];
        }
        $classified=AISEOS_SEO_Topic_Map_Preview::preview($rows,'sangit.vn');
        if(($classified['status']??null)!=='preview'||($classified['accepted_count']??null)!==count(self::ROUTES)||!empty($classified['rejected']))return null;
        $items=[];
        foreach($classified['clusters'] as $group)foreach($group as $item){
            $id=$item['id'];if(!isset(self::ROUTES[$id])||isset($items[$id]))return null;
            $items[$id]=$item;
        }
        if(count($items)!==count(self::ROUTES))return null;
        ksort($items,SORT_NUMERIC);
        $snapshot=hash('sha256',serialize(['p2c-pilot-v1',$items]));
        foreach($items as &$item){$item['snapshot']=$snapshot;$item['observed_at']=$now;}unset($item);
        return [$snapshot,$items];
    }
    public static function dispatch($method,array $body,int $now): array {
        if(!self::authorized($method,$body))return self::reject(403,'forbidden');
        if($now<=0)return self::reject(400,'invalid_time');
        try{
            if(!self::dependencies())return self::reject(503,'dependency_unavailable');
            $inventory=self::inventory($now);
            if($inventory===null)return self::reject(409,'pilot_inventory_changed');
            [$snapshot,$items]=$inventory;$sources=[];$pairs=[];
            foreach($items as $item)if($item['type']==='post')$sources[]=$item;
            foreach(self::PAIRS as [$s,$t])$pairs[]=['source'=>$items[$s]['type'].':'.$s,'target'=>$items[$t]['type'].':'.$t];
            // No browser observations, historical CI data, audit replay or redirect assumptions.
            $prepared=AISEOS_SEO_Internal_Link_Collector::collect($snapshot,$now,$sources,array_values($items),[]);
            $view=AISEOS_SEO_Internal_Link_Presentation::preview($snapshot,$now,$prepared,$pairs,[]);
            if(($view['status']??null)!=='preview')return self::reject(409,'pilot_evidence_unavailable');
            // Additive display metadata, using the same validated server inventory.
            $view['titles']=[];
            foreach($items as $item){
                $title=$item['title']??null;
                if(!is_string($title)||$title===''||strlen($title)>512||!preg_match('//u',$title))return self::reject(409,'pilot_title_unavailable');
                $view['titles'][$item['type'].':'.$item['id']]=$title;
            }
            $view['scope']='fixed_pilot_current_stored_only';$view['live_audit_verified']=false;
            $view['alias_verified']=false;$view['source_count']=count($sources);$view['target_count']=count($items);
            $view['native_dom_available']=class_exists('DOMDocument');
            return ['http'=>200,'data'=>$view];
        }catch(Throwable $e){return self::reject(500,'preview_failed');}
    }
    /** Unregistered endpoint candidate: activation requires separate approval. */
    public static function handle() {
        $body=is_array($_POST)?$_POST:[];
        // Do not decode arbitrary nested request data. Only the nonce/action scalar fields are accepted.
        if(isset($body['_wpnonce'])&&is_string($body['_wpnonce']))$body['_wpnonce']=wp_unslash($body['_wpnonce']);
        $r=self::dispatch($_SERVER['REQUEST_METHOD']??'',$body,time());
        nocache_headers();
        if($r['http']===200)wp_send_json_success($r['data'],200);
        else wp_send_json_error($r['data'],$r['http']);
    }
}
