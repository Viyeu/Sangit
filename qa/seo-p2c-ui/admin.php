<?php
defined('ABSPATH') or exit;

class AISEOS_SEO_Admin {
    public function __construct() {
        require_once __DIR__ . '/class-topic-map-admin.php';
        AISEOS_SEO_Topic_Map_Admin::register();
        require_once __DIR__ . '/class-internal-link-admin.php';
        add_action('admin_post_' . AISEOS_SEO_Internal_Link_Admin::ACTION, ['AISEOS_SEO_Internal_Link_Admin', 'handle']);
        add_action('show_user_profile', [$this, 'render_author_eeat_fields']);
        add_action('edit_user_profile', [$this, 'render_author_eeat_fields']);
        add_action('personal_options_update', [$this, 'save_author_eeat_fields']);
        add_action('edit_user_profile_update', [$this, 'save_author_eeat_fields']);
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_menu', [$this, 'organize_admin_menu'], 110);
        add_action('admin_notices', [$this, 'render_group_navigation']);
        add_filter('parent_file', ['AISEOS_SEO_Admin_Navigation', 'filter_parent_file']);
        add_filter('submenu_file', ['AISEOS_SEO_Admin_Navigation', 'filter_submenu_file']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_post_aiseos_fix_all', [$this, 'handle_fix_all']);
        add_action('admin_post_aiseos_rescan', [$this, 'handle_rescan']);
        add_action('admin_post_aiseos_safe_fix', [$this, 'handle_safe_fix']);
        add_filter('post_row_actions', [$this, 'add_post_row_actions'], 10, 2);
        add_filter('manage_posts_columns', [$this, 'add_post_columns']);
        add_action('manage_posts_custom_column', [$this, 'render_post_column'], 10, 2);
        add_action('add_meta_boxes', [$this, 'add_meta_box']);
    }

    public function add_admin_menu() {
        add_menu_page(
            'SangiT seo ai',
            'SangiT seo ai',
            'edit_posts',
            'aiseos-seo',
            [$this, 'render_dashboard'],
            'dashicons-chart-area',
            30
        );

        add_submenu_page(
            'aiseos-seo',
            'Vận hành SEO',
            'Vận hành',
            'manage_options',
            'aiseos-seo-operations',
            [$this, 'render_operations_dashboard']
        );

        add_submenu_page(
            'aiseos-seo',
            'SEO Audit',
            'Audit',
            'edit_posts',
            'aiseos-seo-audit',
            [$this, 'render_audit']
        );

        add_submenu_page(
            'aiseos-seo',
            'Cơ hội SEO danh mục',
            'Cơ hội danh mục',
            'edit_posts',
            'aiseos-seo-category-opportunities',
            [$this, 'render_category_opportunities']
        );

        add_submenu_page(
            'aiseos-seo',
            'SEO Settings',
            'Settings',
            'manage_options',
            'aiseos-seo-settings',
            [$this, 'render_settings']
        );

        add_submenu_page(
            'aiseos-seo',
            'Bulk Fix',
            'Bulk Fix',
            'manage_options',
            'aiseos-seo-bulk',
            [$this, 'render_bulk']
        );

        add_submenu_page(
            'aiseos-seo',
            'Reports',
            'Reports',
            'manage_options',
            'aiseos-seo-reports',
            [$this, 'render_reports']
        );

        add_submenu_page(
            'aiseos-seo',
            'Technical SEO',
            'Technical',
            'edit_posts',
            'aiseos-seo-technical',
            [$this, 'render_technical']
        );

        add_submenu_page(
            null,
            'E-E-A-T Analyzer',
            'E-E-A-T',
            'edit_posts',
            'aiseos-seo-eeat',
            [$this, 'render_eeat']
        );

        add_submenu_page(
            null,
            'Schema Manager',
            'Schema',
            'edit_posts',
            'aiseos-seo-schema',
            [$this, 'render_schema']
        );

        add_submenu_page(
            null,
            'Tìm kiếm & AI',
            'Tìm kiếm & AI',
            'manage_options',
            'aiseos-seo-engine',
            [$this, 'render_engine']
        );

        add_submenu_page(
            null,
            'About SangiT seo ai',
            'About',
            'edit_posts',
            'aiseos-seo-about',
            [$this, 'render_about']
        );

    }

    public function organize_admin_menu() {
        AISEOS_SEO_Admin_Navigation::organize_menu();
    }

    public function render_group_navigation() {
        AISEOS_SEO_Admin_Navigation::render_group_navigation();
    }

    /**
     * Dashboard-only categorization. This never changes audit scores or issue storage.
     */
    private static function dashboard_opportunity_category($issue) {
        $issue = (string) $issue;
        if (preg_match('/(nguồn|E-E-A-T|tác giả|chuyên môn|YMYL|tuyên bố)/iu', $issue)) return 'Độ tin cậy';
        if (preg_match('/(AI\/Search|H2\/H3|danh sách|bảng|FAQ|mở đầu|kết luận|Answer)/iu', $issue)) return 'AI Search';
        if (preg_match('/(Tiêu đề SEO|Meta description|slug|canonical|schema|robots)/iu', $issue)) return 'Kỹ thuật';
        return 'Nội dung';
    }

    /**
     * Prefer high-value opportunities over merely large counts on the compact dashboard.
     */
    private static function dashboard_opportunity_priority($issue) {
        $issue = (string) $issue;
        $category = self::dashboard_opportunity_category($issue);
        $category_base = [
            'Độ tin cậy' => 400,
            'Kỹ thuật' => 300,
            'AI Search' => 200,
            'Nội dung' => 100,
        ][$category] ?? 100;

        $detail = 0;
        if (stripos($issue, 'Nguồn chính thức') !== false || stripos($issue, 'nguồn sơ cấp') !== false) $detail = 90;
        elseif (stripos($issue, 'Tiêu đề SEO') !== false) $detail = 80;
        elseif (stripos($issue, 'Meta description') !== false) $detail = 70;
        elseif (preg_match('/(canonical|schema|robots|slug)/iu', $issue)) $detail = 60;
        elseif (stripos($issue, 'H2/H3') !== false) $detail = 80;
        elseif (stripos($issue, 'internal links') !== false || stripos($issue, 'liên kết nội bộ') !== false) $detail = 70;
        elseif (preg_match('/(danh sách|bảng|FAQ)/iu', $issue)) $detail = 60;
        elseif (preg_match('/(mở đầu|kết luận)/iu', $issue)) $detail = 50;

        return $category_base + $detail;
    }

    private static function dashboard_top_opportunities($items, $limit = 3) {
        if (!is_array($items) || !$items) return [];
        $rows = [];
        foreach ($items as $issue => $count) {
            $rows[] = [
                'issue' => (string) $issue,
                'count' => (int) $count,
                'priority' => self::dashboard_opportunity_priority($issue),
                'category' => self::dashboard_opportunity_category($issue),
            ];
        }
        usort($rows, function ($a, $b) {
            if ($a['priority'] === $b['priority']) return $b['count'] <=> $a['count'];
            return $b['priority'] <=> $a['priority'];
        });
        return array_slice($rows, 0, max(1, (int) $limit));
    }

    public function enqueue_assets($hook) {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $plugin_page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        $p19_pages = ['aiseos-redirects', 'aiseos-meta-coverage'];
        $is_plugin_page = strpos($plugin_page, 'aiseos-seo') === 0 || in_array($plugin_page, $p19_pages, true);
        $is_post_editor = in_array($hook, ['post.php', 'post-new.php'], true) && $screen && in_array($screen->post_type, ['post', 'product'], true);
        $is_post_list = $hook === 'edit.php' && $screen && $screen->post_type === 'post';
        if (!$is_plugin_page && !$is_post_editor && !$is_post_list) return;

        wp_enqueue_style(
            'aiseos-seo-admin',
            AISEOS_SEO_URL . 'admin/css/admin.css',
            [],
            AISEOS_SEO_VERSION
        );

        $script_pages = [
            'aiseos-seo', 'aiseos-seo-audit', 'aiseos-seo-settings', 'aiseos-seo-bulk', 'aiseos-seo-reports',
            'aiseos-seo-technical', 'aiseos-seo-eeat', 'aiseos-seo-schema', 'aiseos-seo-engine', 'aiseos-seo-category-opportunities',
        ];
        if (!$is_post_editor && !$is_post_list && !in_array($plugin_page, $script_pages, true)) return;

        wp_enqueue_script(
            'aiseos-seo-admin',
            AISEOS_SEO_URL . 'assets/js/admin.js',
            ['jquery'],
            AISEOS_SEO_VERSION,
            true
        );
        // 1.4.111: Bulk/Engine job polling only on the two screens that render it.
        if (in_array($plugin_page, ['aiseos-seo-bulk', 'aiseos-seo-engine'], true)) {
            wp_enqueue_script('aiseos-seo-admin-jobs', AISEOS_SEO_URL . 'assets/js/admin-jobs.js', ['aiseos-seo-admin'], AISEOS_SEO_VERSION . '-jobs.1', true);
        }

        if ($plugin_page === 'aiseos-seo-engine' && current_user_can('manage_options')) {
            wp_enqueue_script('aiseos-topic-map-preview', AISEOS_SEO_URL . 'assets/js/topic-map-admin.js', [], '0.1.1', true);
            wp_enqueue_style('aiseos-internal-link-preview', AISEOS_SEO_URL . 'admin/css/internal-link-preview.css', [], '0.1.0');
            wp_enqueue_script('aiseos-internal-link-preview', AISEOS_SEO_URL . 'assets/js/internal-link-admin.js', [], '0.1.0', true);
        }

        wp_localize_script('aiseos-seo-admin', 'aiseosSeo', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('aiseos_seo_nonce'),
            'strings' => [
                'auditing' => 'Đang kiểm tra...',
                'fixing'   => 'Đang sửa...',
                'done'     => 'Hoàn thành',
                'error'    => 'Lỗi',
                'aiOptimize' => 'AI Optimize',
                'aiDone'     => 'AI Done',
                'aiNA'       => 'AI N/A',
            ],
        ]);
    }

    public function handle_safe_fix() {
        if (!current_user_can('manage_options')) wp_die('Bạn không có quyền thực hiện thao tác này.');
        check_admin_referer('aiseos_safe_fix');
        $fixed = 0;
        $fixed_posts = 0;
        $posts = get_posts([
            'post_type' => ['post', 'product'],
            'post_status' => 'publish',
            'posts_per_page' => 200,
            'orderby' => 'modified',
            'order' => 'DESC',
            'fields' => 'ids',
        ]);
        foreach ($posts as $post_id) {
            if (!current_user_can('edit_post', $post_id)) continue;
            $optimizer = new AISEOS_SEO_Meta_Optimizer($post_id);
            $result = $optimizer->fill_missing_fields();
            $field_count = isset($result['filled']) && is_array($result['filled']) ? count($result['filled']) : 0;
            $readiness_fix = AISEOS_SEO_Search_Readiness::safe_fix_post($post_id);
            $schema_count = !empty($readiness_fix['fixed']) ? count($readiness_fix['fixed']) : 0;
            $fixed += $field_count + $schema_count;
            if (($field_count + $schema_count) > 0) $fixed_posts++;
        }
        $bg = new AISEOS_SEO_Background_Processor();
        $repair_state = $bg->start('safe_content');
        $repair_total = is_array($repair_state) ? (int) ($repair_state['total'] ?? 0) : 0;
        wp_safe_redirect(add_query_arg([
            'page' => 'aiseos-seo-settings',
            'safe_fixed' => $fixed_posts,
            'safe_fields' => $fixed,
            'repair_started' => $repair_total > 0 ? 1 : 0,
            'repair_total' => $repair_total,
        ], admin_url('admin.php')));
        exit;
    }

    /**
     * P20 unified SEO operations dashboard.
     */
    public function render_operations_dashboard() {
        AISEOS_SEO_Operations_Dashboard::render();
    }

    /**
     * Render Dashboard (SEO).
     */
    public function render_dashboard() {
        include __DIR__ . '/views/dashboard.php';
    }

    public function render_audit() {
        include __DIR__ . '/views/audit.php';
    }

    public function render_settings() {
        include __DIR__ . '/views/settings.php';
    }

    public function render_author_eeat_fields($user) {
        if (!current_user_can('edit_user', $user->ID)) return;
        $creds = get_user_meta($user->ID, '_aiseos_author_credentials', true);
        ?>
        <h3>SangiT seo ai · E-E-A-T Author Fields</h3>
        <table class="form-table">
            <tr>
                <th>Credentials / Chứng chỉ</th>
                <td><input type="text" name="aiseos_author_credentials" value="<?php echo esc_attr($creds ?: ''); ?>" class="regular-text" placeholder="VD: PhD, MSc, Certified Professional..."></td>
            </tr>
            <tr>
                <th>LinkedIn URL</th>
                <td><input type="url" name="aiseos_author_linkedin" value="<?php echo esc_attr(get_user_meta($user->ID, '_aiseos_author_linkedin', true)); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th>Twitter / X URL</th>
                <td><input type="url" name="aiseos_author_twitter" value="<?php echo esc_attr(get_user_meta($user->ID, '_aiseos_author_twitter', true)); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th>Facebook URL</th>
                <td><input type="url" name="aiseos_author_facebook" value="<?php echo esc_attr(get_user_meta($user->ID, '_aiseos_author_facebook', true)); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th>YouTube URL</th>
                <td><input type="url" name="aiseos_author_youtube" value="<?php echo esc_attr(get_user_meta($user->ID, '_aiseos_author_youtube', true)); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th>GitHub URL</th>
                <td><input type="url" name="aiseos_author_github" value="<?php echo esc_attr(get_user_meta($user->ID, '_aiseos_author_github', true)); ?>" class="regular-text"></td>
            </tr>
        </table>
        <?php
    }

    public function save_author_eeat_fields($user_id) {
        if (!current_user_can('edit_user', $user_id)) return;
        $fields = ['credentials', 'linkedin', 'twitter', 'facebook', 'youtube', 'github'];
        foreach ($fields as $f) {
            if (isset($_POST['aiseos_author_' . $f])) {
                update_user_meta($user_id, '_aiseos_author_' . $f, sanitize_text_field($_POST['aiseos_author_' . $f]));
            }
        }
    }

    public function render_bulk() {
        include __DIR__ . '/views/bulk.php';
    }

    public function render_category_opportunities() {
        include __DIR__ . '/views/category-opportunities.php';
    }

    public function render_reports() {
        include __DIR__ . '/views/reports.php';
    }

    public function render_technical() {
        include __DIR__ . '/views/technical.php';
    }

    public function render_eeat() {
        include __DIR__ . '/views/eeat.php';
    }

    public function render_schema() {
        include __DIR__ . '/views/schema.php';
    }

    public function render_engine() {
        include __DIR__ . '/views/engine.php';
    }

    public function handle_fix_all() {
        if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], 'aiseos_fix_all') || !current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        $results = AISEOS_SEO_Fixer::fix_all_posts();
        wp_redirect(admin_url('admin.php?page=aiseos-seo&fixed=' . count($results)));
        exit;
    }

    public function handle_rescan() {
        if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], 'aiseos_rescan') || !current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        $scanner = new AISEOS_SEO_Scanner();
        $scanner->scan_all();
        wp_redirect(admin_url('admin.php?page=aiseos-seo&rescanned=1'));
        exit;
    }

    public function add_post_row_actions($actions, $post) {
        if ($post->post_type === 'post') {
            $actions['aiseos_audit'] = '<a href="#" class="aiseos-inline-audit" data-post-id="' . esc_attr($post->ID) . '">Kiểm tra SEO</a>';
        }
        return $actions;
    }

    public function add_post_columns($columns) {
        $columns['aiseos_score'] = 'SEO';
        return $columns;
    }

    public function render_post_column($column, $post_id) {
        if ($column !== 'aiseos_score') return;
        $score = get_post_meta($post_id, '_aiseos_seo_score', true);
        $fixed = get_post_meta($post_id, '_aiseos_last_fixed', true);
        $class = $score >= 85 ? 'good' : ($score >= 60 ? 'ok' : ($score === false ? '' : 'bad'));
        echo '<span class="score-cell"><span class="score-badge ' . esc_attr($class) . '">';
        echo $score !== false ? esc_html($score) . '/100' : '—';
        echo '</span></span>';
        if ($fixed) {
            echo '<br><small style="color:#888;">Đã sửa: ' . esc_html(date_i18n('d/m/Y', strtotime($fixed))) . '</small>';
        }
    }

    public function add_meta_box() {
        add_meta_box(
            'aiseos-seo-metabox',
            'SangiT seo ai',
            [$this, 'render_meta_box'],
            'post',
            'side',
            'high'
        );
        add_meta_box(
            'aiseos-seo-product-metabox',
            'SangiT seo ai',
            [$this, 'render_meta_box'],
            'product',
            'side',
            'high'
        );
    }

    public function render_about() {
        include __DIR__ . '/views/about.php';
    }

    public function render_meta_box($post) {
        include __DIR__ . '/views/meta-box.php';
    }
}

new AISEOS_SEO_Admin();

add_action('save_post', function ($post_id, $post = null) {
    if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!isset($_POST['aiseos_metabox_nonce']) || !wp_verify_nonce($_POST['aiseos_metabox_nonce'], 'aiseos_metabox')) return;
    if (!current_user_can('edit_post', $post_id)) return;
    if (!$post || !in_array($post->post_type, ['post', 'product'], true)) return;

    $generated = get_post_meta($post_id, '_aiseos_auto_generated_fields', true);
    $generated = is_array($generated) ? $generated : [];
    $manual = get_post_meta($post_id, '_aiseos_manual_fields', true);
    $manual = is_array($manual) ? $manual : [];
    if (isset($_POST['aiseos_focus_keyword'])) {
        $value = sanitize_text_field(wp_unslash($_POST['aiseos_focus_keyword']));
        if ($value !== (string) get_post_meta($post_id, '_aiseos_focus_keyword', true)) {
            unset($generated['focus_keyword']);
            $manual['focus_keyword'] = true;
        }
        update_post_meta($post_id, '_aiseos_focus_keyword', $value);
    }
    if (isset($_POST['aiseos_seo_title'])) {
        $value = sanitize_text_field(wp_unslash($_POST['aiseos_seo_title']));
        if ($value !== (string) get_post_meta($post_id, '_aiseos_seo_title', true)) {
            unset($generated['seo_title']);
            $manual['seo_title'] = true;
        }
        update_post_meta($post_id, '_aiseos_seo_title', $value);
    }
    if (isset($_POST['aiseos_seo_description'])) {
        $value = sanitize_textarea_field(wp_unslash($_POST['aiseos_seo_description']));
        if ($value !== (string) get_post_meta($post_id, '_aiseos_seo_description', true)) {
            unset($generated['seo_description']);
            $manual['seo_description'] = true;
        }
        update_post_meta($post_id, '_aiseos_seo_description', $value);
    }
    update_post_meta($post_id, '_aiseos_auto_generated_fields', $generated);
    update_post_meta($post_id, '_aiseos_manual_fields', $manual);
}, 10, 2);

add_action('admin_post_aiseos_save_engine_settings', function () {
    if (!isset($_POST['_wpnonce']) || !wp_verify_nonce($_POST['_wpnonce'], 'aiseos_engine_settings') || !current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    $bg_enabled = sanitize_key($_POST['bg_auto_enabled'] ?? 'no');
    $bg_mode = sanitize_key($_POST['bg_auto_mode'] ?? 'standard');
    $indexnow = sanitize_key($_POST['indexnow_enabled'] ?? 'yes');
    $internal_link_auto = sanitize_key($_POST['internal_link_auto'] ?? 'yes');
    $crawl_waste_guard = sanitize_key($_POST['crawl_waste_guard'] ?? 'yes');
    $oai = sanitize_key($_POST['oai_searchbot'] ?? 'inherit');
    $gpt = sanitize_key($_POST['gptbot'] ?? 'inherit');

    update_option('aiseos_bg_auto_enabled', in_array($bg_enabled, ['yes', 'no'], true) ? $bg_enabled : 'no');
    update_option('aiseos_bg_auto_mode', in_array($bg_mode, ['standard', 'deep_rewrite'], true) ? $bg_mode : 'standard');
    update_option('aiseos_indexnow_enabled', in_array($indexnow, ['yes', 'no'], true) ? $indexnow : 'yes');
    update_option('aiseos_internal_link_auto', in_array($internal_link_auto, ['yes', 'no'], true) ? $internal_link_auto : 'yes');
    update_option('aiseos_crawl_waste_guard', in_array($crawl_waste_guard, ['yes', 'no'], true) ? $crawl_waste_guard : 'yes');
    update_option('aiseos_oai_searchbot', in_array($oai, ['inherit', 'allow', 'block'], true) ? $oai : 'inherit');
    update_option('aiseos_gptbot', in_array($gpt, ['inherit', 'allow', 'block'], true) ? $gpt : 'inherit');
    AISEOS_SEO_Search_Readiness::invalidate_cache();
    if (get_option('aiseos_indexnow_enabled', 'yes') === 'yes') AISEOS_SEO_IndexNow::maybe_initialize();
    else AISEOS_SEO_IndexNow::deactivate();
    wp_safe_redirect(admin_url('admin.php?page=aiseos-seo-engine&saved=1'));
    exit;
});

