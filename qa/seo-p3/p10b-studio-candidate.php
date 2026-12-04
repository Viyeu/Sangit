<?php
defined('ABSPATH') || exit;

/**
 * P2 Content Studio: bounded, opt-in, WordPress-cron drafting queue.
 * No publication occurs in worker steps. Publishing/scheduling requires separate owner approval.
 */
final class AISEOS_SEO_P2_Studio {
    const HOOK = 'aiseos_p2_studio_tick';
    const ENABLED = 'aiseos_p2_enabled';
    const IDS = 'aiseos_p2_job_ids';
    const LOCK = 'aiseos_p2_tick_lock';

    public static function bootstrap_admin() {
        add_action('admin_menu', [__CLASS__, 'menu'], 40);
        add_action('admin_post_aiseos_p2_enable', [__CLASS__, 'enable']);
        add_action('admin_post_aiseos_p2_queue', [__CLASS__, 'enqueue']);
        add_action('admin_post_aiseos_p2_control', [__CLASS__, 'control']);
        add_action('admin_post_aiseos_p2_approve', [__CLASS__, 'approve']);
    }

    public static function menu() {
        add_submenu_page('aiseos-seo', 'AI Content Studio', 'AI Content Studio', 'manage_options', 'aiseos-seo-studio', [__CLASS__, 'render']);
    }

    private static function check($nonce_action) {
        if (!current_user_can('manage_options')) wp_die('Không đủ quyền quản trị AI Content Studio.', '', ['response'=>403]);
        check_admin_referer($nonce_action);
    }

    private static function location($notice) {
        wp_safe_redirect(add_query_arg(['page'=>'aiseos-seo-studio', 'p2_notice'=>sanitize_key($notice)], admin_url('admin.php')));
        exit;
    }

    private static function job_option($id) {
        return 'aiseos_p2_job_' . $id;
    }

    private static function load($id) {
        if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/', $id)) return false;
        $job = get_option(self::job_option($id), false);
        return is_array($job) && ($job['id'] ?? '') === $id ? $job : false;
    }

    private static function save($job) {
        update_option(self::job_option($job['id']), $job, false);
    }

    public static function enable() {
        self::check('aiseos_p2_enable');
        $enabled = isset($_POST['enabled']) && $_POST['enabled']==='yes';
        update_option(self::ENABLED, $enabled ? 'yes' : 'no', false);
        if ($enabled) self::schedule();
        self::location('settings');
    }

    private static function urls($text) {
        $out = [];
        foreach (preg_split('/[\r\n]+/', (string)$text) as $line) {
            if (count($out)>=3) break;
            $url = esc_url_raw(trim($line), ['https']);
            if (!$url || !wp_http_validate_url($url)) continue;
            $out[$url] = $url;
        }
        return array_values($out);
    }

    public static function enqueue() {
        self::check('aiseos_p2_queue');
        if (get_option(self::ENABLED, 'no') !== 'yes' || empty($_POST['billing_ack'])) self::location('disabled');
        $raw = isset($_POST['keywords']) ? (string)wp_unslash($_POST['keywords']) : '';
        $keywords = [];
        foreach (preg_split('/[\r\n]+/', $raw) as $line) {
            $topic = trim(sanitize_text_field($line));
            if ($topic !== '' && mb_strlen($topic)>=3 && mb_strlen($topic)<=120) $keywords[$topic] = $topic;
        }
        $keywords = array_slice(array_values($keywords),0,3);
        if (!$keywords) self::location('keywords');
        $ids = array_values(array_filter((array)get_option(self::IDS, []), static function($id) {return is_string($id) && preg_match('/^[a-f0-9]{32}$/',$id);}));
        $active = 0;
        foreach ($ids as $id) {
            $existing = self::load($id);
            if ($existing && in_array($existing['status'] ?? '', ['queued','processing'], true)) $active++;
        }
        if ($active>=3) self::location('busy');

        $provider_name = sanitize_key((string)get_option('aiseos_ai_provider','openai'));
        $model = sanitize_text_field((string)get_option('aiseos_ai_model',''));
        $provider = new AISEOS_SEO_AI_Provider($provider_name, '', $model);
        if (!$provider->is_configured()) self::location('key');
        $rates = [
            'input' => max(0, min(1000, (float)($_POST['input_rate'] ?? 0))),
            'output' => max(0, min(1000, (float)($_POST['output_rate'] ?? 0))),
        ];
        // Fail closed: no paid AI call without positive rates and an explicit per-job cap.
        $urls = self::urls(wp_unslash($_POST['source_urls'] ?? ''));
        $image=!empty($_POST['create_image']);
        $image_model=sanitize_text_field(wp_unslash($_POST['image_model'] ?? 'gpt-image-2'));
        $image_rate=max(0,min(100,(float)($_POST['image_rate'] ?? 0)));
        if ($image && (!in_array($image_model,['gpt-image-2','gpt-image-2.5-flare'],true)
            || $image_rate<=0 || !AISEOS_SEO_P2_Image::configured())) self::location('image_setup');
        $budget_raw = $_POST['max_budget_usd'] ?? '';
        if (!is_scalar($budget_raw)) self::location('budget_required');
        $budget_raw = trim((string)wp_unslash($budget_raw));
        $budget_check = AISEOS_SEO_P2_Budget::validate($budget_raw, $rates, $image_rate, $image ? count($keywords) : 0);
        if (is_wp_error($budget_check)) self::location('budget_required');
        $max_budget_usd = (float)$budget_raw;
        $items = [];
        foreach ($keywords as $keyword) {
            $items[] = ['keyword'=>$keyword, 'stage'=>'research', 'outline'=>'', 'html'=>'',
                'sources'=>[], 'changes'=>[], 'usage'=>['input_tokens'=>0,'output_tokens'=>0],
            'image_id'=>0,'image_cost_usd'=>null,
                'cost_usd'=>null, 'post_id'=>0, 'score'=>0, 'errors'=>[]];
        }
        $id = str_replace('-','',wp_generate_uuid4());
        $job = ['id'=>$id, 'status'=>'queued','created_at'=>time(), 'updated_at'=>time(),
            'image'=>$image,'image_model'=>$image_model,'image_rate'=>$image_rate,
            'author'=>(int)get_current_user_id(), 'provider'=>$provider_name, 'model'=>$provider->get_model(),
            'rates'=>$rates, 'max_budget_usd'=>$max_budget_usd,
            'source_urls'=>$urls, 'humanize'=>!empty($_POST['humanize']),
            'items'=>$items, 'cursor'=>0, 'last_error'=>''];
        if (!AISEOS_SEO_P2_Budget::initialize($id, $max_budget_usd)) self::location('budget_store');
        self::save($job);
        array_unshift($ids, $id);
        update_option(self::IDS, array_slice(array_values(array_unique($ids)),0,15), false);
        self::schedule();
        self::location('queued');
    }

    private static function schedule() {
        if (!wp_next_scheduled(self::HOOK)) wp_schedule_single_event(time()+60, self::HOOK);
    }

    public static function control() {
        self::check('aiseos_p2_control');
        $id = sanitize_text_field(wp_unslash($_POST['job_id'] ?? ''));
        $job = self::load($id);
        if (!$job) self::location('missing');
        $action = sanitize_key(wp_unslash($_POST['control'] ?? ''));
        if ($action === 'pause' && in_array($job['status'], ['queued','processing'], true)) {
            $job['status']='paused'; $job['last_error']='';
        } elseif ($action === 'resume' && in_array($job['status'], ['failed','paused','processing'], true)) {
            // Explicit resume only: previous timed-out API request may already have been billed.
            $job['status']='queued'; $job['last_error']='';
            self::schedule();
        } else self::location('invalid');
        $job['updated_at']=time(); self::save($job);
        self::location('control');
    }

    public static function approve() {
        self::check('aiseos_p2_approve');
        if (!current_user_can('publish_posts')) wp_die('Không có quyền đăng bài.', '', ['response'=>403]);
        $job=self::load(sanitize_text_field(wp_unslash($_POST['job_id'] ?? '')));
        if (!isset($_POST['item']) || !ctype_digit((string)$_POST['item'])) self::location('invalid');
        $index=(int)$_POST['item'];
        if (!$job || !isset($job['items'][$index])) self::location('missing');
        if (($job['items'][$index]['stage']??'')!=='done') self::location('pending');
        $id=(int)($job['items'][$index]['post_id'] ?? 0);
        $post=$id ? get_post($id) : null;
        if (!$post || $post->post_status!=='draft' || (string)get_post_meta($id,'_aiseos_p2_job',true)!==$job['id']) self::location('invalid');
        $mode=sanitize_key(wp_unslash($_POST['approval'] ?? ''));
        if ($mode==='publish') {
            $result=wp_update_post(['ID'=>$id,'post_status'=>'publish'],true);
        } elseif ($mode==='schedule') {
            $when=sanitize_text_field(wp_unslash($_POST['when'] ?? ''));
            $dt=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$when,wp_timezone());
            if (!$dt || $dt->getTimestamp()<=time()+600) self::location('date');
            $local=$dt->format('Y-m-d H:i:s');
            $result=wp_update_post(['ID'=>$id,'post_status'=>'future','post_date'=>$local,'post_date_gmt'=>get_gmt_from_date($local)],true);
        } else self::location('invalid');
        if (is_wp_error($result) || !$result) self::location('error');
        self::location('approved');
    }

    private static function acquire() {
        $now=time();$lock=(int)get_option(self::LOCK,0);
        if ($lock>0 && ($now-$lock)<300) return false;
        if ($lock>0) delete_option(self::LOCK);
        return add_option(self::LOCK,$now,'',false);
    }

    public static function tick() {
        if (get_option(self::ENABLED,'no')!=='yes' || !self::acquire()) return;
        try {
            foreach ((array)get_option(self::IDS,[]) as $id) {
                $job=self::load($id);
                if (!$job || ($job['status'] ?? '')!=='queued') continue;
                $idx=(int)$job['cursor'];
                if (!isset($job['items'][$idx])) { $job['status']='review'; self::save($job); continue; }
                $job['status']='processing';$job['updated_at']=time();self::save($job);
                try {
                    $row=$job['items'][$idx];
                    $result=self::step($job,$row);
                    if (is_wp_error($result)) {
                        $code=(string)$result->get_error_code();
                        $job['status']=strpos($code,'aiseos_p2_budget_')===0?'budget_blocked':'failed';
                        $job['last_error']=sanitize_text_field($result->get_error_message());
                    } else {
                        $job['items'][$idx]=$result;
                        if (($result['stage']??'')==='done') $job['cursor']++;
                        $latest=self::load($id);
                        $paused=$latest && ($latest['status'] ?? '')==='paused';
                        $job['status']=$paused?'paused':(($job['cursor']>=count($job['items']))?'review':'queued');
                        $job['last_error']='';
                    }
                } catch (Throwable $e) {
                    $job['status']='failed';
                    $job['last_error']='Bước AI lỗi. Kiểm tra log/credit trước khi thử lại.';
                }
                $job['updated_at']=time();self::save($job);
                break; // at most one bounded step per cron request
            }
            foreach ((array)get_option(self::IDS,[]) as $id) {
                $job=self::load($id);
                if ($job && ($job['status']??'')==='queued') {self::schedule();break;}
            }
        } finally {delete_option(self::LOCK);}
    }

    private static function research($keyword) {
        // Trusted Wikipedia query is a lead only, never automatically a factual citation.
        $url='https://vi.wikipedia.org/w/api.php?action=query&list=search&format=json&srlimit=3&srsearch='.rawurlencode($keyword);
        $response=wp_safe_remote_get($url,['timeout'=>8,'redirection'=>0,'limit_response_size'=>16384,'headers'=>['Accept'=>'application/json']]);
        if (is_wp_error($response) || (int)wp_remote_retrieve_response_code($response)!==200) return [];
        $data=json_decode(wp_remote_retrieve_body($response),true);
        $found=[];
        foreach ((array)($data['query']['search']??[]) as $entry) {
            $title=trim(sanitize_text_field($entry['title']??''));
            if ($title==='') continue;
            $found[]=['title'=>$title,'url'=>'https://vi.wikipedia.org/wiki/'.rawurlencode(str_replace(' ','_',$title)),'verified'=>false];
        }
        return array_slice($found,0,3);
    }

    private static function ai($job, $row, $system, $prompt, $max_tokens) {
        $messages=[['role'=>'system','content'=>$system],['role'=>'user','content'=>$prompt]];
        // Persist the worst-case estimated allowance before any billable HTTP call.
        // On timeout/error a possible charge cannot be ruled out, so do not refund.
        $reservation=AISEOS_SEO_P2_Budget::reserve_text($job,$messages,(int)$max_tokens);
        if (is_wp_error($reservation)) return $reservation;
        $p=new AISEOS_SEO_AI_Provider($job['provider'],'',$job['model']);
        $response=$p->chat($messages,0.6,$max_tokens);
        if (!empty($response['error']) || empty($response['text'])) return new WP_Error('aiseos_p2_api','API AI không trả nội dung hợp lệ. Kiểm tra provider/model và quota.');
        $usage=(array)($response['usage']??[]);
        $row['usage']['input_tokens']+=(int)($usage['input_tokens']??0);
        $row['usage']['output_tokens']+=(int)($usage['output_tokens']??0);
        $rates=$job['rates'];
        if ($rates['input']>0 && $rates['output']>0 && ($row['usage']['input_tokens']+$row['usage']['output_tokens']>0)) {
            $row['cost_usd']=round(($row['usage']['input_tokens']*$rates['input']+$row['usage']['output_tokens']*$rates['output'])/1000000,6);
        }
        return ['row'=>$row,'text'=>(string)$response['text']];
    }

    private static function step($job,$row) {
        $keyword=$row['keyword'];$stage=$row['stage'];
        if ($stage==='research') {
            $row['sources']=self::research($keyword);
            $row['stage']='outline';return $row;
        }
        $urls=implode("\n",array_map(static function($url){return '- '.$url;},$job['source_urls']));
        if ($stage==='outline') {
            $ask=self::ai($job,$row,'Bạn là biên tập viên kỹ thuật tiếng Việt. Không bịa số liệu hoặc nguồn. Không viết quảng cáo quá mức.','Lập dàn ý H2/H3 hữu ích cho bài: '.$keyword.". Danh sách URL do người dùng cung cấp (cần kiểm chứng):\n".$urls."\nChỉ trả dàn ý, không bịa nội dung từ URL chưa đọc.",1400);
            if (is_wp_error($ask)) return $ask;
            $row=$ask['row'];$row['outline']=mb_substr(wp_strip_all_tags($ask['text']),0,5000);$row['stage']='draft';return $row;
        }
        if ($stage==='draft') {
            $prompt="Chủ đề: ".$keyword."\nDàn ý:\n".$row['outline']."\nNguồn được người dùng cung cấp nhưng chưa kiểm chứng:\n".$urls."\nViết tiếng Việt khoảng 700–1100 từ, hữu ích và an toàn. Chỉ trả HTML với p,h2,h3,ul,li,strong. Không tạo H1, không script, không tự tạo URL/số liệu/giá/chứng chỉ. Nếu thiếu dữ liệu, ghi rõ cần kiểm chứng. Không gắn nguồn khi chưa thật sự xác minh.";
            $ask=self::ai($job,$row,'Viết bài kỹ thuật tiếng Việt tự nhiên, đúng chủ đề, không bịa thông tin, ưu tiên nội dung hướng dẫn an toàn.',$prompt,3000);
            if (is_wp_error($ask)) return $ask;
            $row=$ask['row'];
            // Strict article HTML allowlist: no hallucinated outbound links, H1, images or embeds.
            $allowed=['p'=>[], 'h2'=>[], 'h3'=>[], 'ul'=>[], 'ol'=>[], 'li'=>[], 'strong'=>[], 'em'=>[]];
            $html=wp_kses(trim($ask['text']), $allowed);
            if (mb_strlen(wp_strip_all_tags($html))<500) return new WP_Error('aiseos_p2_short','Nội dung AI quá ngắn; dừng để rà trước khi ghi.');
            $row['html']=$html;$row['stage']=!empty($job['humanize'])?'humanize':'finalize';return $row;
        }
        if ($stage==='humanize') {
            // One exact sentence edit, never rewrite the entire article.
            $cliches='không thể phủ nhận|trong thời đại ngày nay|đóng vai trò vô cùng quan trọng|một cách toàn diện|nói chung';
            if (preg_match_all('/<p\b[^>]*>([^<>]{35,400})<\/p>/iu',$row['html'],$pars,PREG_SET_ORDER)) {
                foreach ($pars as $p) {
                    if (!preg_match('/(?:^|(?<=[.!?])\s+)([^.!?]*(?:'.$cliches.')[^.!?]*[.!?]?)/iu',$p[1],$hit)) continue;
                    $before=trim($hit[1]);
                    if ($before===''||substr_count($row['html'],$before)!==1) continue;
                    $ask=self::ai($job,$row,'Bạn là biên tập viên. Chỉ trả về một câu thay thế, không giải thích.','Sửa đúng một câu sáo rỗng sau cho tự nhiên, giữ nguyên tất cả dữ kiện: '.$before,240);
                    if (is_wp_error($ask)) return $ask;
                    $row=$ask['row'];$after=trim(wp_strip_all_tags($ask['text']));
                    if (mb_strlen($after)>=15 && mb_strlen($after)<=420 && strpos($after,"\n")===false) {
                        $row['html']=str_replace($before,esc_html($after),$row['html']);
                        $row['changes'][]=['before'=>$before,'after'=>$after];
                    }
                    break;
                }
            }
            $row['stage']='finalize';return $row;
        }
        if ($stage==='finalize') {
            $title=wp_strip_all_tags($keyword);
            $html=wp_kses_post($row['html']);
            $score=0;
            if (mb_strlen(wp_strip_all_tags($html))>1800) $score+=30;
            if (stripos($html,'<h2')!==false) $score+=25;
            if (stripos(wp_strip_all_tags($html),$keyword)!==false) $score+=25;
            if (strpos($html,'<ul')!==false) $score+=20;
            $slug='sangit-p2-'.substr($job['id'],0,24).'-'.(int)$job['cursor'];
            $existing=get_posts(['name'=>$slug,'post_type'=>'post','post_status'=>['draft','pending','future','publish'],'posts_per_page'=>1,'fields'=>'ids']);
            if ($existing) {
                $id=(int)$existing[0];
            } else {
                $id=wp_insert_post(['post_type'=>'post','post_status'=>'draft','post_author'=>(int)$job['author'],
                    'post_name'=>$slug,'post_title'=>$title,'post_content'=>$html],true);
            }
            if (is_wp_error($id)||!$id) return new WP_Error('aiseos_p2_save','Không tạo được bản nháp WordPress.');
            $row['post_id']=(int)$id;$row['score']=$score;$row['stage']=!empty($job['image'])?'image':'done';
            update_post_meta($id,'_aiseos_p2_job',$job['id']);
            update_post_meta($id,'_aiseos_p2_usage',$row['usage']);
            update_post_meta($id,'_aiseos_p2_estimated_cost_usd',$row['cost_usd']);
            update_post_meta($id,'_aiseos_p2_source_suggestions',$row['sources']);
            update_post_meta($id,'_aiseos_p2_humanizer_changes',$row['changes']);
            return $row;
        }
        if ($stage==='image') {
            if (has_post_thumbnail((int)$row['post_id'])) {
                $row['errors'][]='Bản nháp đã có ảnh đại diện; giữ nguyên, không phát sinh thêm yêu cầu tạo ảnh.';
                $row['stage']='done'; return $row;
            }
            // Reserve estimated image allowance first; never run image API over budget.
            $reservation=AISEOS_SEO_P2_Budget::reserve_image($job);
            if (is_wp_error($reservation)) return $reservation;
            // Image failure never discards a valid draft; reservation remains charged.
            $result=AISEOS_SEO_P2_Image::generate_for_draft((int)$row['post_id'],$keyword,$job['image_model']);
            if (is_wp_error($result)) {
                $row['errors'][]=sanitize_text_field($result->get_error_message());
            } else {
                $row['image_id']=(int)$result['attachment_id'];
                $row['image_cost_usd']=(float)$job['image_rate'];
                update_post_meta((int)$row['post_id'],'_aiseos_p2_image_estimate_usd',$row['image_cost_usd']);
                update_post_meta((int)$row['post_id'],'_aiseos_p2_image_usage',$result['usage']);
            }
            $row['stage']='done';
            return $row;
        }
        return new WP_Error('aiseos_p2_stage','Trạng thái job không hợp lệ.');
    }

    public static function render() {
        if (!current_user_can('manage_options')) return;
        require_once __DIR__.'/class-p3c-admin-preview.php';
        require_once __DIR__.'/class-p4i-admin-preview.php';
        require_once __DIR__.'/class-p5h-storage-admin.php';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            if (($_POST['action'] ?? null) === AISEOS_SEO_P5H_Storage_Admin::ACTION) {
                AISEOS_SEO_P5H_Storage_Admin::result_page($_SERVER['REQUEST_METHOD'] ?? '', $_POST);
                return;
            }
            if (($_POST['action'] ?? null) === AISEOS_SEO_P4I_Admin_Preview::ACTION) {
                AISEOS_SEO_P4I_Admin_Preview::result_page($_SERVER['REQUEST_METHOD'] ?? '', $_POST);
                return;
            }
            AISEOS_SEO_P3C_Admin_Preview::result_page($_SERVER['REQUEST_METHOD'] ?? '', $_POST);
            return;
        }
        $enabled=get_option(self::ENABLED,'no')==='yes';
        echo '<div class="wrap aiseos-p2-studio"><h1>AI Content Studio</h1>';
        echo '<style>.aiseos-p2-studio .p2-card{background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:16px;margin:14px 0;max-width:920px}.aiseos-p2-studio input:not([type=checkbox]),.aiseos-p2-studio textarea,.aiseos-p2-studio select{max-width:100%;width:100%;min-height:44px}.aiseos-p2-studio .p2-actions{display:flex;flex-wrap:wrap;gap:8px}.aiseos-p2-studio .p2-actions .button{min-height:44px}.aiseos-p2-studio .p2-price-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:8px;align-items:end}.aiseos-p2-studio .p2-price-grid>div{min-width:0}.aiseos-p2-studio .p2-price-grid input,.aiseos-p2-studio .p2-price-grid select{box-sizing:border-box;width:100%;max-width:100%;margin-inline:0}@media(min-width:783px){.aiseos-p2-studio .p2-price-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}.aiseos-p2-studio .p2-note{color:#50575e;font-size:14px}.aiseos-p2-studio .p2-row{border-top:1px solid #eee;padding:12px 0}.aiseos-p2-studio label{display:block;margin:10px 0 5px;font-weight:600}.aiseos-p2-studio .p2-checkbox-label{display:flex;align-items:center;gap:10px;min-height:44px;line-height:1.45;cursor:pointer}.aiseos-p2-studio .p2-checkbox-label input[type=checkbox]{width:28px;height:28px;min-width:28px;min-height:28px;flex:0 0 28px;margin:0}</style>';
        if (!empty($_GET['p2_notice'])) echo '<div class="notice notice-info"><p>Trạng thái: '.esc_html(sanitize_key($_GET['p2_notice'])).'</p></div>';
        echo AISEOS_SEO_P3C_Admin_Preview::card();
        echo AISEOS_SEO_P4I_Admin_Preview::card();
        echo AISEOS_SEO_P5H_Storage_Admin::card();
        if (defined('P3_SYNTHETIC_QA') && P3_SYNTHETIC_QA === true &&
            defined('AISEOS_P6_SYNTHETIC_QA') && AISEOS_P6_SYNTHETIC_QA === true &&
            defined('AISEOS_P6E_STORAGE_QA') && AISEOS_P6E_STORAGE_QA === true &&
            defined('DB_NAME') && DB_NAME === 'p3qa' && defined('DB_HOST') && DB_HOST === '127.0.0.1:3306') {
            require_once __DIR__.'/class-p6e-store.php';
            require_once __DIR__.'/class-p6e-admin.php';
            echo AISEOS_SEO_P6E_Admin::card();
        }
        if (defined('P3_SYNTHETIC_QA') && P3_SYNTHETIC_QA === true &&
            defined('AISEOS_P7_SYNTHETIC_QA') && AISEOS_P7_SYNTHETIC_QA === true &&
            defined('DB_NAME') && DB_NAME === 'p3qa' && defined('DB_HOST') && DB_HOST === '127.0.0.1:3306') {
            require_once __DIR__.'/class-p4a-evidence-review.php';
            require_once __DIR__.'/class-p4c-gsc-observation.php';
            require_once __DIR__.'/class-p4d-claim-observation.php';
            require_once __DIR__.'/class-p4e-review-queue.php';
            require_once __DIR__.'/class-p3-inventory-evidence.php';
            require_once __DIR__.'/class-p7a-decision.php';
            require_once __DIR__.'/class-p7b-presentation.php';
            require_once __DIR__.'/class-p7c-admin.php';
            echo AISEOS_SEO_P7C_Admin::card();
        }
        if (defined('P3_SYNTHETIC_QA') && P3_SYNTHETIC_QA === true &&
            defined('AISEOS_P7_SYNTHETIC_QA') && AISEOS_P7_SYNTHETIC_QA === true &&
            defined('AISEOS_P8_SYNTHETIC_QA') && AISEOS_P8_SYNTHETIC_QA === true &&
            defined('DB_NAME') && DB_NAME === 'p3qa' && defined('DB_HOST') && DB_HOST === '127.0.0.1:3306') {
            require_once __DIR__.'/class-p8a-preview.php';
            require_once __DIR__.'/class-p8b-presentation.php';
            require_once __DIR__.'/class-p8c-admin.php';
            echo AISEOS_SEO_P8C_Admin::card();
        }
        if (defined('P3_SYNTHETIC_QA') && P3_SYNTHETIC_QA === true &&
            defined('AISEOS_P10_SYNTHETIC_QA') && AISEOS_P10_SYNTHETIC_QA === true &&
            defined('DB_NAME') && DB_NAME === 'p3qa' && defined('DB_HOST') && DB_HOST === '127.0.0.1:3306') {
            require_once __DIR__.'/class-p10a-feedback.php';
            require_once __DIR__.'/class-p10b-admin.php';
            echo AISEOS_SEO_P10B_Admin::card();
        }
        echo '<div class="p2-card"><h2>Kiểm soát vận hành</h2><p class="p2-note">Mặc định tắt. WP-Cron chạy từng bước dù đóng tab; mỗi bước có checkpoint. Mọi bài AI đều lưu nháp để duyệt thủ công trước khi xuất bản.</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('aiseos_p2_enable');
        echo '<input type="hidden" name="action" value="aiseos_p2_enable"><label for="p2-enabled">Trạng thái</label><select name="enabled" id="p2-enabled"><option value="no"'.selected(!$enabled,true,false).'>Tắt</option><option value="yes"'.selected($enabled,true,false).'>Bật</option></select><p><button class="button button-primary" type="submit">Lưu trạng thái</button></p></form></div>';
        echo '<div class="p2-card"><h2>Tạo bản nháp AI</h2>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('aiseos_p2_queue'); echo '<input type="hidden" name="action" value="aiseos_p2_queue">';
        echo '<label for="p2-keywords">Từ khóa (mỗi dòng một bài, tối đa 3 bài/lô)</label><textarea id="p2-keywords" name="keywords" rows="4" maxlength="600" required></textarea>';
        echo '<label for="p2-sources">URL nguồn do bạn cung cấp (tối đa 3, mỗi dòng một URL HTTPS)</label><textarea id="p2-sources" name="source_urls" rows="3"></textarea>';
        echo '<p class="p2-note">AI có thể đề xuất nguồn Wikipedia để rà lại, nhưng chưa được coi là nguồn đã xác minh. Bản nháp cần kiểm chứng số liệu và nguồn trước khi đăng.</p>';
        echo '<div class="p2-price-grid"><div><label for="p2-rate-input">USD / 1 triệu token đầu vào</label><input id="p2-rate-input" type="number" name="input_rate" min="0.0001" max="1000" step="0.0001" required placeholder="Đơn giá model đang chọn"></div><div><label for="p2-rate-output">USD / 1 triệu token đầu ra</label><input id="p2-rate-output" type="number" name="output_rate" min="0.0001" max="1000" step="0.0001" required placeholder="Đơn giá model đang chọn"></div></div>';
        echo '<label for="p2-max-budget">Hạn mức tối đa mỗi lô (USD)</label><input id="p2-max-budget" type="number" name="max_budget_usd" min="0.01" max="20" step="0.01" required placeholder="Ví dụ 0.25">';
        echo '<p class="p2-note">Đơn giá do quản trị viên xác minh; không tự nhận biết bảng giá/model. Mỗi request trừ trước mức dự phòng bảo thủ vào hạn mức. Timeout/Thử lại không hoàn dự phòng. Giới hạn này kiểm soát request theo giá bạn nhập, KHÔNG bảo đảm hóa đơn thực tế.</p>';
        echo '<p><label class="p2-checkbox-label"><input type="checkbox" name="humanize" value="1" checked> Chữ tự nhiên: tìm và sửa tối đa một câu sáo rỗng/bài</label></p>';
        echo '<p><label class="p2-checkbox-label"><input type="checkbox" name="create_image" value="1"> Tạo một ảnh AI cho mỗi bài nháp bằng OpenAI Image API (có tính phí)</label></p>';
        echo '<div class="p2-price-grid">';
        echo '<div><label for="p2-image-model">Model tạo ảnh</label><select id="p2-image-model" name="image_model"><option value="gpt-image-2">GPT Image 2</option><option value="gpt-image-2.5-flare">GPT Image 2.5 Flare</option></select></div>';
        echo '<div><label for="p2-image-rate">USD/ảnh dự kiến (phải nhập nếu bật tạo ảnh)</label><input id="p2-image-rate" name="image_rate" type="number" min="0" max="100" step="0.0001" placeholder="Theo giá API của bạn"></div>';
        echo '</div><p class="p2-note">Giá ảnh là ước tính tự nhập, không phải hóa đơn thực tế. Ảnh tạo sau khi đã lưu nháp; không tự xuất bản.</p>';
        echo '<p><label class="p2-checkbox-label"><input type="checkbox" name="billing_ack" value="1" required> Tôi đồng ý dùng API key của mình và chịu chi phí thực tế từ nhà cung cấp. Chi phí ước tính chỉ có khi nhập đơn giá.</label></p>';
        echo '<p><button class="button button-primary" type="submit"'.($enabled?'':' disabled').'>Đưa vào hàng đợi tạo nháp</button></p></form></div>';
        echo '<div class="p2-card"><h2>Hàng đợi &amp; chi phí</h2>';
        foreach (array_slice((array)get_option(self::IDS,[]),0,12) as $id) {
            $job=self::load($id);if (!$job) continue;
            echo '<section class="p2-row"><strong>'.esc_html($job['provider'].' · '.$job['model']).'</strong> — '.esc_html($job['status']).' ('.esc_html((string)$job['cursor']).'/'.count($job['items']).')';
            $budget=AISEOS_SEO_P2_Budget::snapshot($id);
            if ($budget) {
                echo '<p class="p2-note">Dự phòng: $'.esc_html(number_format($budget['reserved_micro']/1000000,6,'.','')).' / $'.esc_html(number_format($budget['limit_micro']/1000000,2,'.','')).' · còn $'.esc_html(number_format($budget['remaining_micro']/1000000,6,'.','')).' · '.(int)$budget['attempts'].'/18 lượt API. Đây không phải hóa đơn thực tế.</p>';
            } else {
                echo '<p class="p2-note">Sổ hạn mức chưa tồn tại/hợp lệ: không được gọi API; job cũ phải tạo lô mới.</p>';
            }
            if (($job['status']??'')==='budget_blocked') echo '<p class="p2-note"><strong>Đã khóa vì hạn mức dự phòng. Không cho phép thử lại job này.</strong></p>';
            if (!empty($job['last_error'])) echo '<p class="notice notice-warning">'.esc_html($job['last_error']).'</p>';
            foreach ($job['items'] as $i=>$item) {
                $usage=$item['usage'];$cost=$item['cost_usd'];
                echo '<p><strong>'.esc_html($item['keyword']).'</strong> · '.esc_html($item['stage']).' · input '.(int)$usage['input_tokens'].' / output '.(int)$usage['output_tokens'].' token · ';
                echo $cost===null?'Chưa tính được chi phí':('Ước tính $'.esc_html(number_format((float)$cost,6,'.','')));
                if (!empty($item['image_id'])) {
                    echo ' · Ảnh đã tạo: ước tính $'.esc_html(number_format((float)$item['image_cost_usd'],4,'.',''));
                } elseif (!empty($job['image'])) {
                    echo ' · Ảnh: chưa hoàn tất';
                }
                echo ' · Điểm sơ bộ '.(int)$item['score'].'/100</p>';
                foreach ((array)($item['errors']??[]) as $error) echo '<p class="p2-note">Cảnh báo ảnh: '.esc_html($error).'</p>';
                if (!empty($item['sources'])) {
                    echo '<details><summary>Nguồn AI tìm thấy — chưa xác minh</summary><ul>';
                    foreach (array_slice((array)$item['sources'],0,3) as $ref) {
                        $url=esc_url($ref['url']??'');
                        if ($url) echo '<li><a target="_blank" rel="noopener noreferrer" href="'.$url.'">'.esc_html($ref['title']??$url).'</a> · Cần biên tập viên kiểm tra</li>';
                    }
                    echo '</ul></details>';
                }
                if (!empty($item['changes'])) {
                    echo '<details><summary>Những câu đã được làm tự nhiên</summary>';
                    foreach ((array)$item['changes'] as $edit) {
                        echo '<p><strong>Trước:</strong> '.esc_html($edit['before']??'').'</p>';
                        echo '<p><strong>Sau:</strong> '.esc_html($edit['after']??'').'</p>';
                    }
                    echo '</details>';
                }
                if (!empty($item['post_id'])) {
                    echo '<p><a class="button" href="'.esc_url(get_edit_post_link((int)$item['post_id'])).'">Xem/sửa bản nháp</a></p>';
                    if (get_post_status((int)$item['post_id'])==='draft') {
                        echo '<form class="p2-actions" method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
                        wp_nonce_field('aiseos_p2_approve');
                        echo '<input type="hidden" name="action" value="aiseos_p2_approve"><input type="hidden" name="job_id" value="'.esc_attr($id).'"><input type="hidden" name="item" value="'.(int)$i.'">';
                        echo '<select name="approval"><option value="publish">Đăng sau khi đã duyệt</option><option value="schedule">Hẹn giờ</option></select>';
                        echo '<input type="datetime-local" name="when" aria-label="Ngày giờ hẹn đăng" style="max-width:230px">';
                        echo '<button class="button" type="submit">Xác nhận đăng / hẹn giờ</button></form>';
                    }
                }
            }
            if (in_array($job['status'],['queued','processing','paused','failed'],true)) {
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
                wp_nonce_field('aiseos_p2_control');
                echo '<input type="hidden" name="action" value="aiseos_p2_control"><input type="hidden" name="job_id" value="'.esc_attr($id).'">';
                if (in_array($job['status'],['queued','processing'],true)) echo '<button type="submit" class="button" name="control" value="pause">Tạm dừng</button>';
                else echo '<button type="submit" class="button" name="control" value="resume">Thử lại bước hiện tại (có thể tính phí)</button>';
                echo '</form>';
            }
            echo '</section>';
        }
        echo '</div></div>';
    }
}
