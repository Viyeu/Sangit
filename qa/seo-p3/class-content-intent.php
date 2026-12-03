<?php
defined('ABSPATH') or exit;

/**
 * Lightweight, deterministic intent classifier used by the SEO audit.
 *
 * It intentionally avoids AI/network calls. The goal is not to infer a
 * perfect editorial taxonomy; it is to stop applying evergreen/review rules
 * blindly to short news posts and procedural content.
 */
class AISEOS_SEO_Content_Intent {
    const POLICY_VERSION = '1.4.10';

    public static function detect($post) {
        if (!$post) return ['type' => 'evergreen', 'label' => 'Evergreen'];
        $post_type = isset($post->post_type) ? (string) $post->post_type : 'post';
        if ($post_type === 'product') return ['type' => 'product', 'label' => 'Product'];

        $title = mb_strtolower(wp_strip_all_tags((string) ($post->post_title ?? '')));
        $plain = mb_strtolower(wp_strip_all_tags((string) ($post->post_content ?? '')));
        $sample = $title . ' ' . mb_substr($plain, 0, 3200);

        // Strong editorial formats take precedence over generic news words.
        if (preg_match('/so sánh|\bvs\.?\b|versus|đối đầu|khác biệt giữa|nên chọn.+(?:hay|hoặc)/iu', $title)) {
            return ['type' => 'comparison', 'label' => 'Comparison'];
        }
        $howto_title = '/(?:^|[:\-–—]\s*)(?:hướng dẫn|cách\s+(?:làm|dùng|sử dụng|cài|cài đặt|sửa|khắc phục|bật|tắt|thiết lập|cấu hình|ngăn|diệt)|cấu hình|thiết lập|khắc phục|sửa lỗi|ngăn\s+|vô hiệu hoá|vô hiệu hóa|kích hoạt|boot\s+on\s+lan|wake\s+on\s+lan)|thủ thuật|mẹo|how to|tutorial|step[- ]by[- ]step/iu';
        $download_howto = preg_match('/^(?:tải|download)\b/iu', $title)
            && preg_match('/\b(?:hướng dẫn|cách|cài đặt|sử dụng|thiết lập|khắc phục)\b/iu', $sample);
        if (preg_match($howto_title, $title) || $download_howto) {
            return ['type' => 'howto', 'label' => 'How-to'];
        }
        if (preg_match('/đánh giá|review|trên tay|(?:^|[:\-]\s*)trải nghiệm|trải nghiệm (?:nhanh|thực tế|sau)|dùng thử|test (?:nhanh|thực tế)?/iu', $title)) {
            return ['type' => 'review', 'label' => 'Review'];
        }

        // Vietnamese technology/news headlines often omit literal "tin tức".
        // Include event/result/release verbs that are strongly time-sensitive.
        $news_title = '/ra mắt|công bố|chính thức|rò rỉ|sắp ra mắt|dự kiến|mở bán|phát hành|trình làng|cập nhật|hôm nay|chiều nay|tối nay|giá vàng|giá xăng|tỷ giá|cktg|thắng|thua|loại\s|vừa\s|mới nhất|giảm giá|tăng giá|vô địch|giành\s+(?:mvp|hcv|hcb|hcđ|huy chương)|giới thiệu|vinh danh|bắt tay|về việt nam|tại việt nam.{0,45}(?:giá|ra mắt|mở bán)|giá từ|lên kệ|hé lộ|lộ diện|thách thức/iu';
        $news_body  = '/theo\s+.{2,100}(?:cho biết|công bố|báo cáo|xác nhận)|vừa\s+(?:công bố|ra mắt|giới thiệu|mở bán)|dự kiến\s+(?:ra mắt|mở bán|phát hành)|được\s+vinh\s+danh|chính thức\s+(?:ra mắt|mở bán|phát hành)/iu';
        if (preg_match($news_title, $title) || preg_match($news_body, $sample)) {
            return ['type' => 'news', 'label' => 'News'];
        }

        return ['type' => 'evergreen', 'label' => 'Evergreen'];
    }

    public static function required_internal_links($intent, $word_count) {
        $type = self::type($intent);
        $words = max(0, (int) $word_count);
        if ($type === 'news') {
            if ($words < 350) return 0;
            return $words < 900 ? 1 : 2;
        }
        if ($type === 'product') return $words < 120 ? 0 : 1;
        if ($words < 250) return 0;
        return $words < 600 ? 1 : 2;
    }

    public static function expected_min_words($intent, $configured = 1200) {
        $configured = max(100, (int) $configured);
        $targets = [
            'news' => 300,
            'product' => 250,
            'howto' => 700,
            'review' => 700,
            'comparison' => 700,
            'evergreen' => 600,
        ];
        $target = $targets[self::type($intent)] ?? 600;
        return min($configured, $target);
    }

    public static function supports_gap($intent, $gap, $word_count = 0) {
        $type = self::type($intent);
        $words = (int) $word_count;
        if ($gap === 'faq') return in_array($type, ['howto', 'review', 'comparison', 'product'], true) && $words >= 450;
        if ($gap === 'benefits') return in_array($type, ['howto', 'review', 'comparison', 'product'], true);
        if ($gap === 'comparison') return in_array($type, ['review', 'comparison', 'product'], true);
        if ($gap === 'howto') return $type === 'howto';
        if ($gap === 'structured') return $type === 'news' ? $words >= 700 : $words >= 350;
        if ($gap === 'headings') return $type === 'news' ? $words >= 450 : $words >= 350;
        return true;
    }

    public static function needs_primary_source($post, $intent, $eeat = []) {
        if (!empty($eeat['score_applies'])) return true;
        if (!$post) return false;

        $title = wp_strip_all_tags((string) ($post->post_title ?? ''));
        $plain = wp_strip_all_tags((string) ($post->post_content ?? ''));
        $sample = $title . ' ' . mb_substr($plain, 0, 8000);

        $claim_pattern = '/(?:\d+(?:[.,]\d+)?\s*(?:%|mp|mah|w|hz|khz|mhz|ghz|gb|tb|mb|inch|fps|nm|mm|cm|kg|triệu|tỷ|đồng|usd|eur|jpy|yên)|theo\s+[^,.]{2,80}|công bố|cho biết|báo cáo|nghiên cứu|khảo sát|thống kê|ra mắt|mở bán|phát hành|dự kiến|xác nhận|giá\s)/iu';
        return (bool) preg_match($claim_pattern, $sample);
    }

    /**
     * Issues whose meaning/count changed with the current audit policy.
     * Old cached counts are hidden until a fresh scan can recompute per-post
     * intent and de-duplicate issue families truthfully.
     */
    public static function is_intent_sensitive_issue($text) {
        $text = trim(wp_strip_all_tags((string) $text));
        if ($text === '') return false;
        $patterns = [
            'Thiếu internal links',
            'AI/Search: Thiếu liên kết nội bộ',
            'Thiếu phần lợi ích',
            'Thiếu FAQ section',
            'Thiếu phần hướng dẫn',
            'Thiếu phần so sánh',
            'Nguồn chính thức/nguồn sơ cấp còn thiếu',
            'Thiếu nguồn tham khảo ngoài bài',
            'AI/Search: Bài chưa có liên kết nguồn ngoài',
            '🧑‍⚖️ Khuyến nghị nguồn:',
            '🧑‍⚖️ Bài viết thuộc chủ đề YMYL',
            '⚠️ ',
            'Phát hiện thực thể người:',
            'Các chủ đề liên quan phát hiện:',
            'LSI keywords gợi ý:',
        ];
        foreach ($patterns as $prefix) if (stripos($text, $prefix) === 0) return true;
        return false;
    }

    private static function type($intent) {
        if (is_array($intent) && !empty($intent['type'])) return (string) $intent['type'];
        if (is_string($intent) && $intent !== '') return $intent;
        return 'evergreen';
    }
}
