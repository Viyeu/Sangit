<?php
defined('ABSPATH') || exit;

/** P1C: explicit admin-only, read-only preview; no stored job or frontend hook. */
final class AISEOS_SEO_Topic_Map_Admin {
    const ACTION = 'aiseos_topic_map_preview';
    const TTL = 900;
    const MAX_TOKEN = 131072;

    public static function register() {
        add_action('admin_post_' . self::ACTION, [__CLASS__, 'handle']);
    }

    private static function key() {
        return hash_hmac('sha256', (string)get_current_user_id() . '|' . wp_get_session_token(), wp_salt('nonce'));
    }

    public static function seal(array $snapshot, int $offset, int $expires) {
        $payload = base64_encode(json_encode([$snapshot, $offset, $expires]));
        if (strlen($payload) > self::MAX_TOKEN) return '';
        return $payload . '.' . hash_hmac('sha256', $payload, self::key());
    }

    public static function unseal(string $token, int $now) {
        if (strlen($token) > self::MAX_TOKEN + 65 || substr_count($token, '.') !== 1) return null;
        [$payload, $signature] = explode('.', $token, 2);
        if (!hash_equals(hash_hmac('sha256', $payload, self::key()), $signature)) return null;
        $raw = base64_decode($payload, true);
        $data = $raw === false ? null : json_decode($raw, true, 16);
        if (!is_array($data) || count($data) !== 3 || !is_array($data[0] ?? null)
            || !is_int($data[1] ?? null) || !is_int($data[2] ?? null)
            || $data[2] <= $now || $data[2] > $now + self::TTL) return null;
        return $data;
    }

    public static function authorized($method, $nonce) {
        return $method === 'POST' && current_user_can('manage_options') && is_string($nonce)
            && wp_verify_nonce($nonce, self::ACTION);
    }

    private static function dependencies() {
        require_once AISEOS_SEO_PATH . 'includes/class-topic-map-preview.php';
        require_once AISEOS_SEO_PATH . 'includes/class-topic-map-inventory.php';
    }

    public static function step(string $mode, string $token, int $now) {
        self::dependencies();
        if ($mode === 'start' && $token === '') {
            $snapshot = AISEOS_SEO_Topic_Map_Inventory::capture();
            if (($snapshot['status'] ?? '') !== 'snapshot') return ['status'=>'blocked','reason'=>'snapshot_unavailable'];
            $offset = 0; $expires = $now + self::TTL;
        } elseif ($mode === 'page' && ($data = self::unseal($token, $now))) {
            [$snapshot,$offset,$expires] = $data;
        } else return ['status'=>'blocked','reason'=>'invalid_or_expired_request'];
        $page = AISEOS_SEO_Topic_Map_Inventory::page($snapshot, $offset);
        if (($page['status'] ?? '') !== 'preview_page' || ($page['preview']['status'] ?? '') !== 'preview') {
            return ['status'=>'blocked','reason'=>'page_unavailable'];
        }
        $next = $page['next_offset'];
        $page['token'] = $next === null ? '' : self::seal($snapshot, $next, $expires);
        if ($next !== null && $page['token'] === '') return ['status'=>'blocked','reason'=>'token_limit'];
        return $page;
    }

    public static function handle() {
        $nonce = isset($_POST['_wpnonce']) && is_string($_POST['_wpnonce']) ? wp_unslash($_POST['_wpnonce']) : '';
        if (!self::authorized($_SERVER['REQUEST_METHOD'] ?? '', $nonce)) wp_send_json_error(['reason'=>'forbidden'],403);
        $mode = isset($_POST['mode']) && is_string($_POST['mode']) ? wp_unslash($_POST['mode']) : '';
        $token = isset($_POST['token']) && is_string($_POST['token']) ? wp_unslash($_POST['token']) : '';
        if (strlen($token) > self::MAX_TOKEN+65) wp_send_json_error(['reason'=>'token_limit'],400);
        nocache_headers();
        try {
            $result = self::step($mode,$token,time());
            if (($result['status'] ?? '') !== 'preview_page') wp_send_json_error($result,400);
            wp_send_json_success($result);
        } catch (Throwable $e) {
            wp_send_json_error(['reason'=>'preview_failed'],500);
        }
    }

    public static function render() {
        if (!current_user_can('manage_options')) return;
        ?>
        <section class="aiseos-settings-section aiseos-settings-section-wide" id="aiseos-topic-map-preview" data-endpoint="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce(self::ACTION)); ?>">
            <h2>Bản đồ chủ đề (Preview)</h2>
            <p>Chỉ đọc metadata, tối đa 50 mục mỗi lượt. Kết quả nằm trong tab này, không sửa SEO hoặc lưu công việc. Chưa xác minh canonical/index Google hay bài mồ côi.</p>
            <button type="button" class="button" data-topic-start>Phân tích chủ đề</button>
            <button type="button" class="button" data-topic-stop disabled>Dừng</button>
            <p role="status" aria-live="polite" data-topic-status>Chưa chạy.</p>
            <div data-topic-result></div>
        </section>
        <?php
    }
}
