<?php
defined('ABSPATH') or exit;

/**
 * Lightweight content opportunity audit for news/search/AI readiness.
 * Runs only in admin/readiness flows, uses bounded local WordPress data and caches results.
 */
class AISEOS_SEO_Content_Readiness {
    const CACHE_KEY = 'aiseos_content_readiness_v1';

    public static function bootstrap() {
        add_action('save_post', [__CLASS__, 'invalidate_cache'], 60, 1);
        add_action('deleted_post', [__CLASS__, 'invalidate_cache'], 10, 1);
    }

    public static function invalidate_cache($unused = 0) {
        delete_transient(self::CACHE_KEY);
    }

    public static function get_summary($limit = 20, $refresh = false) {
        $limit = max(1, min(20, (int) $limit));
        if (!$refresh && $limit === 20) {
            $cached = get_transient(self::CACHE_KEY);
            if (is_array($cached)) return $cached;
        }

        $ids = get_posts([
            'post_type' => 'post',
            'post_status' => 'publish',
            'posts_per_page' => $limit,
            'orderby' => 'date',
            'order' => 'DESC',
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);

        if (!$ids) {
            return [
                'state' => 'na', 'label' => 'N/A', 'detail' => 'Chưa có bài viết để kiểm tra.',
                'score' => 0, 'issues' => [], 'counts' => [], 'opportunities' => [], 'duplicates' => [], 'sample_size' => 0,
            ];
        }

        $total = 0;
        $counts = [
            'weak_headings' => 0,
            'no_structure' => 0,
            'no_internal_links' => 0,
            'weak_intro' => 0,
            'no_sources' => 0,
            'missing_image_alt' => 0,
        ];
        $audits = [];

        foreach ($ids as $post_id) {
            $audit = self::audit_post($post_id);
            $total += (int) $audit['score'];
            foreach ($counts as $key => $unused) {
                if (!empty($audit['flags'][$key])) $counts[$key]++;
            }
            $audits[] = [
                'post_id' => (int) $post_id,
                'title' => get_the_title($post_id),
                'url' => get_permalink($post_id),
                'score' => (int) $audit['score'],
                'issues' => $audit['issues'],
            ];
        }

        usort($audits, static function ($a, $b) {
            if ($a['score'] === $b['score']) return $b['post_id'] <=> $a['post_id'];
            return $a['score'] <=> $b['score'];
        });

        $opportunities = [];
        foreach (array_slice($audits, 0, 5) as $audit) {
            $audit['link_candidates'] = self::find_internal_link_candidates($audit['post_id'], 3);
            $opportunities[] = $audit;
        }

        $duplicates = self::find_title_overlaps(60, 8);
        $avg = (int) round($total / count($ids));
        $issues = [];
        if ($counts['weak_headings']) $issues[] = $counts['weak_headings'] . '/' . count($ids) . ' bài cần H2/H3 rõ hơn.';
        if ($counts['no_internal_links']) $issues[] = $counts['no_internal_links'] . '/' . count($ids) . ' bài chưa có internal link trong nội dung.';
        if ($counts['no_structure']) $issues[] = $counts['no_structure'] . '/' . count($ids) . ' bài chưa có list/table/FAQ phù hợp.';
        if ($counts['weak_intro']) $issues[] = $counts['weak_intro'] . '/' . count($ids) . ' bài cần đoạn mở đầu trả lời trực tiếp hơn.';
        if ($counts['no_sources']) $issues[] = $counts['no_sources'] . '/' . count($ids) . ' bài chưa có liên kết nguồn ngoài.';
        if ($counts['missing_image_alt']) $issues[] = $counts['missing_image_alt'] . '/' . count($ids) . ' ảnh đại diện thiếu ALT.';
        if ($duplicates) $issues[] = count($duplicates) . ' cặp tiêu đề có nguy cơ trùng chủ đề/cannibalization cần xem lại.';

        $result = [
            'state' => $avg >= 80 ? 'good' : ($avg >= 60 ? 'warn' : 'bad'),
            'label' => $avg . '%',
            'detail' => 'Mẫu ' . count($ids) . ' bài gần nhất: ' . $avg . '% Content Ready.',
            'score' => $avg,
            'issues' => $issues,
            'counts' => $counts,
            'opportunities' => $opportunities,
            'duplicates' => $duplicates,
            'sample_size' => count($ids),
        ];

        if ($limit === 20) set_transient(self::CACHE_KEY, $result, 10 * MINUTE_IN_SECONDS);
        return $result;
    }

    public static function audit_post($post_id) {
        $post = get_post($post_id);
        if (!$post || $post->post_type !== 'post') {
            return ['score' => 0, 'issues' => ['Không phải bài viết.'], 'flags' => []];
        }

        $html = (string) $post->post_content;
        $text = trim(wp_strip_all_tags(strip_shortcodes($html)));
        $words = self::count_words($text);
        $h2 = preg_match_all('/<h2\b[^>]*>.*?<\/h2>/is', $html, $dummy_h2);
        $h3 = preg_match_all('/<h3\b[^>]*>.*?<\/h3>/is', $html, $dummy_h3);
        $headings = (int) $h2 + (int) $h3;
        $has_structure = (bool) preg_match('/<(ul|ol|table)\b/i', $html) || self::has_faq_pattern($html);

        $home_host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        $internal = 0;
        $external = 0;
        if (preg_match_all('/<a[^>]+href=["\']([^"\']+)["\']/i', $html, $links)) {
            foreach ($links[1] as $url) {
                $url = trim((string) $url);
                if ($url === '' || strpos($url, '#') === 0 || stripos($url, 'mailto:') === 0 || stripos($url, 'tel:') === 0) continue;
                $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
                if (!$host || $host === $home_host) $internal++;
                else $external++;
            }
        }

        $intro = '';
        if (preg_match('/<p\b[^>]*>(.*?)<\/p>/is', $html, $m)) $intro = trim(wp_strip_all_tags($m[1]));
        if ($intro === '') $intro = self::substr($text, 0, 700);
        $intro_words = self::count_words($intro);
        $intro_overlap = self::token_overlap_count($post->post_title, $intro);
        $intro_ready = $intro_words >= 25 && $intro_words <= 120 && $intro_overlap >= 1;

        $has_excerpt = trim((string) $post->post_excerpt) !== '';
        $thumb_id = (int) get_post_thumbnail_id($post_id);
        $has_image = $thumb_id > 0;
        $image_alt = $thumb_id ? trim((string) get_post_meta($thumb_id, '_wp_attachment_image_alt', true)) : '';
        $modified = (string) get_post_modified_time('c', false, $post_id);

        $score = 0;
        $issues = [];
        $flags = [];

        if ($words >= 300) $score += 10;
        elseif ($words >= 150) { $score += 5; $issues[] = 'Nội dung còn ngắn; nên bổ sung dữ kiện hữu ích nếu chủ đề cần.'; }
        else $issues[] = 'Bài quá ngắn để tạo ngữ cảnh tìm kiếm/AI đáng tin cậy.';

        if ($headings >= 2) $score += 20;
        elseif ($headings === 1) { $score += 10; $issues[] = 'Nên có thêm H2/H3 để chia ý rõ hơn.'; $flags['weak_headings'] = true; }
        else { $issues[] = 'Thiếu H2/H3; nội dung đang quá phẳng.'; $flags['weak_headings'] = true; }

        if ($has_structure) $score += 10;
        else { $issues[] = 'Thiếu list/table/FAQ khi nội dung phù hợp.'; $flags['no_structure'] = true; }

        if ($intro_ready) $score += 15;
        else { $issues[] = 'Đoạn mở đầu nên trả lời trực tiếp chủ đề trong 25–120 từ.'; $flags['weak_intro'] = true; }

        if ($internal >= 2) $score += 15;
        elseif ($internal === 1) { $score += 10; $issues[] = 'Nên bổ sung thêm một internal link liên quan.'; }
        else { $issues[] = 'Chưa có internal link trong thân bài.'; $flags['no_internal_links'] = true; }

        if ($external > 0) $score += 10;
        else { $issues[] = 'Chưa có liên kết nguồn ngoài để đối chiếu dữ kiện.'; $flags['no_sources'] = true; }

        if ($has_excerpt) $score += 5; else $issues[] = 'Thiếu excerpt/tóm tắt ngắn.';
        if ($has_image) $score += 5; else $issues[] = 'Thiếu ảnh đại diện.';
        if ($image_alt !== '') $score += 5;
        elseif ($has_image) { $issues[] = 'Ảnh đại diện thiếu ALT.'; $flags['missing_image_alt'] = true; }
        if ($modified !== '') $score += 5;

        return [
            'score' => min(100, $score),
            'word_count' => $words,
            'headings' => $headings,
            'has_structured_content' => $has_structure,
            'intro_words' => $intro_words,
            'intro_ready' => $intro_ready,
            'internal_links' => $internal,
            'source_links' => $external,
            'has_excerpt' => $has_excerpt,
            'has_image' => $has_image,
            'image_alt' => $image_alt,
            'issues' => $issues,
            'flags' => $flags,
        ];
    }

    public static function find_internal_link_candidates($post_id, $limit = 3) {
        $post = get_post($post_id);
        if (!$post || $post->post_type !== 'post') return [];
        $limit = max(1, min(5, (int) $limit));
        $target_tokens = self::title_tokens($post->post_title);
        if (!$target_tokens) return [];

        $target_categories = wp_get_post_categories($post_id, ['fields' => 'ids']);
        $target_categories = is_array($target_categories) ? array_map('intval', $target_categories) : [];
        $target_tags = wp_get_post_tags($post_id, ['fields' => 'ids']);
        $target_tags = is_array($target_tags) ? array_map('intval', $target_tags) : [];
        $existing_links = self::existing_internal_urls($post->post_content);

        $pool = get_posts([
            'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 50,
            'orderby' => 'date', 'order' => 'DESC', 'post__not_in' => [(int) $post_id],
            'no_found_rows' => true,
        ]);
        $scored = [];
        foreach ($pool as $candidate) {
            if (!$candidate instanceof WP_Post) continue;
            $candidate_url = get_permalink($candidate->ID);
            if (in_array(self::normalize_url($candidate_url), $existing_links, true)) continue;
            $candidate_tokens = self::title_tokens($candidate->post_title);
            if (!$candidate_tokens) continue;
            $similarity = self::jaccard($target_tokens, $candidate_tokens);
            $candidate_categories = wp_get_post_categories($candidate->ID, ['fields' => 'ids']);
            $candidate_tags = wp_get_post_tags($candidate->ID, ['fields' => 'ids']);
            $category_match = $target_categories && is_array($candidate_categories) && array_intersect($target_categories, array_map('intval', $candidate_categories)) ? 1 : 0;
            $tag_match = $target_tags && is_array($candidate_tags) && array_intersect($target_tags, array_map('intval', $candidate_tags)) ? 1 : 0;
            if ($similarity <= 0 && !$category_match && !$tag_match) continue;
            $score = ($similarity * 0.65) + ($category_match * 0.25) + ($tag_match * 0.10);
            if ($score < 0.12) continue;
            $scored[] = [
                'post_id' => (int) $candidate->ID,
                'title' => $candidate->post_title,
                'url' => $candidate_url,
                'score' => round($score * 100),
            ];
        }
        usort($scored, static function ($a, $b) { return $b['score'] <=> $a['score']; });
        return array_slice($scored, 0, $limit);
    }

    public static function find_title_overlaps($pool_limit = 60, $max_results = 8) {
        $pool_limit = max(10, min(100, (int) $pool_limit));
        $max_results = max(1, min(12, (int) $max_results));
        $posts = get_posts([
            'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => $pool_limit,
            'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true,
        ]);
        $prepared = [];
        foreach ($posts as $post) {
            if (!$post instanceof WP_Post) continue;
            $tokens = self::title_tokens($post->post_title);
            if (count($tokens) < 2) continue;
            $prepared[] = [
                'post_id' => (int) $post->ID,
                'title' => $post->post_title,
                'url' => get_permalink($post->ID),
                'tokens' => $tokens,
                'normalized' => implode(' ', $tokens),
            ];
        }

        $results = [];
        $count = count($prepared);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $a = $prepared[$i];
                $b = $prepared[$j];
                $common = count(array_intersect($a['tokens'], $b['tokens']));
                $similarity = self::jaccard($a['tokens'], $b['tokens']);
                $exact = $a['normalized'] !== '' && $a['normalized'] === $b['normalized'];
                if (!$exact && !($similarity >= 0.72 && $common >= 3)) continue;
                $results[] = [
                    'a' => ['post_id' => $a['post_id'], 'title' => $a['title'], 'url' => $a['url']],
                    'b' => ['post_id' => $b['post_id'], 'title' => $b['title'], 'url' => $b['url']],
                    'similarity' => (int) round($similarity * 100),
                    'exact' => $exact,
                ];
            }
        }
        usort($results, static function ($a, $b) {
            if ($a['exact'] !== $b['exact']) return $a['exact'] ? -1 : 1;
            return $b['similarity'] <=> $a['similarity'];
        });
        return array_slice($results, 0, $max_results);
    }

    public static function safe_fix_post($post_id) {
        $post = get_post($post_id);
        if (!$post || !in_array($post->post_type, ['post', 'product'], true)) return ['fixed' => []];
        $fixed = [];
        $thumb_id = (int) get_post_thumbnail_id($post_id);
        if ($thumb_id && trim((string) get_post_meta($thumb_id, '_wp_attachment_image_alt', true)) === '') {
            $alt = trim(wp_strip_all_tags((string) $post->post_title));
            if ($alt !== '') {
                update_post_meta($thumb_id, '_wp_attachment_image_alt', $alt);
                $fixed[] = 'featured_image_alt';
            }
        }
        if ($fixed) {
            self::invalidate_cache();
            if (class_exists('AISEOS_SEO_Search_Readiness')) AISEOS_SEO_Search_Readiness::invalidate_cache();
        }
        return ['fixed' => $fixed];
    }

    private static function existing_internal_urls($html) {
        $urls = [];
        $home_host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        if (preg_match_all('/<a[^>]+href=["\']([^"\']+)["\']/i', (string) $html, $matches)) {
            foreach ($matches[1] as $url) {
                $url = trim((string) $url);
                if ($url === '' || strpos($url, '#') === 0 || stripos($url, 'mailto:') === 0 || stripos($url, 'tel:') === 0) continue;
                $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
                if ($host && $host !== $home_host) continue;
                if (!$host && strpos($url, '/') === 0) $url = home_url($url);
                elseif (!$host && !preg_match('#^https?://#i', $url)) continue;
                $urls[] = self::normalize_url($url);
            }
        }
        return array_values(array_unique(array_filter($urls)));
    }

    private static function normalize_url($url) {
        $url = preg_replace('/[?#].*$/', '', trim((string) $url));
        return rtrim((string) $url, '/');
    }

    private static function has_faq_pattern($html) {
        if (preg_match('/<(h2|h3)[^>]*>[^<]*(câu hỏi|cau hoi|faq|hỏi đáp|hoi dap)[^<]*<\/\1>/iu', (string) $html)) return true;
        return (bool) preg_match('/<details\b/i', (string) $html);
    }

    private static function title_tokens($text) {
        $text = remove_accents(wp_strip_all_tags((string) $text));
        $text = strtolower($text);
        $text = preg_replace('/[^a-z0-9]+/u', ' ', $text);
        $parts = preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($parts)) return [];
        $stop = array_flip([
            'va','voi','cua','cho','trong','tren','tu','den','mot','nhung','cac','la','co','duoc','sau','khi','the','nay','moi','hon','khoang',
            'ra','mat','chinh','thuc','tai','viet','nam','gia','chi','dung','dung','nhat','theo','nhieu','it','day','vao','ve','phat','trien','gioi','thieu'
        ]);
        $tokens = [];
        foreach ($parts as $token) {
            if (strlen($token) < 3 || isset($stop[$token])) continue;
            $tokens[$token] = true;
        }
        return array_keys($tokens);
    }

    private static function jaccard($a, $b) {
        $a = array_values(array_unique((array) $a));
        $b = array_values(array_unique((array) $b));
        if (!$a || !$b) return 0.0;
        $intersection = count(array_intersect($a, $b));
        $union = count(array_unique(array_merge($a, $b)));
        return $union ? $intersection / $union : 0.0;
    }

    private static function token_overlap_count($a, $b) {
        return count(array_intersect(self::title_tokens($a), self::title_tokens($b)));
    }

    private static function count_words($text) {
        $parts = preg_split('/\s+/u', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY);
        return is_array($parts) ? count($parts) : 0;
    }

    private static function substr($text, $start, $length) {
        return function_exists('mb_substr') ? mb_substr((string) $text, $start, $length) : substr((string) $text, $start, $length);
    }
}
