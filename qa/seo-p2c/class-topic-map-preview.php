<?php
defined('ABSPATH') || exit;

/** P1A: bounded, pure topic-map preview. No hooks, I/O or persistent state. */
final class AISEOS_SEO_Topic_Map_Preview {
    const MAX_ROWS = 200;
    const TOPICS = [
        'ac' => 'máy lạnh|điều h[òo]a|điều hoà|air conditioner',
        'washer' => 'máy giặt',
        'dryer' => 'máy sấy(?: quần áo)?',
        'water' => 'máy lọc nước|lọc nước|lõi lọc|tds|nước ro',
        'fridge' => 'tủ lạnh|tủ đông',
    ];

    // P1D: additional, deliberately specific title/taxonomy signals. Legacy topics keep priority.
    const EXPANSION_TOPICS = [
        'mobile' => 'smartphone|điện thoại|iphone|galaxy\s+(?:[samjf](?:\d{1,3})?|z\s+(?:fold|flip)\d*|note\s*\d+)|redmi\s+(?:note|[ak]\d+|\d{1,2})|poco\s+[xfm]\d+|oppo\s+(?:find|reno|a\d+)|vivo\s+[vxy]\d+|iqoo\s+\d+|realme\s+(?:gt|c\d+|\d+\s*(?:pro|5g))|honor\s+(?:magic|[x]\d+|\d+\s*(?:pro|5g))|xiaomi\s+\d{2}(?:t\s*pro|\s*(?:ultra|pro|lite)|t)|xiaomi\s+mix\s+(?:flip|fold)',
        'tablet' => 'ipad|tablet|máy tính bảng|galaxy\s+tab|(?:xiaomi|redmi)\s+pad|lenovo\s+legion\s+y700',
        'mobile_accessories' => 'cáp sạc|sạc dự phòng|ốp lưng|kính cường lực điện thoại|củ sạc',
        'pc_hardware' => 'máy tính|laptop|pc|macbook|imac|mac mini|galaxy\s+book\d*|mainboard|bo mạch chủ|card màn hình|card đồ họa|rtx\s*\d{3,4}|gtx\s*\d{3,4}|radeon\s+rx|ssd|ddr[345]|bàn phím|chuột gaming|chuột máy tính|màn hình gaming|màn hình máy tính|ghế gaming',
        'software' => 'windows|ghost\s+win\s*\d+|microsoft office|office\s+20\d{2}|acronis true image|idm|phần mềm|font chữ',
        'web_dev' => 'wordpress|woocommerce|lập trình|thiết kế website|google search console|google index|seo website',
        'gaming' => 'pubg(?:\s+mobile)?|gta\s*[v5]|grand theft auto|game offline|game online|game mobile|game hành động|dino game|liên minh huyền thoại|lmht|palworld|spider-man\s*2|steam controller',
        'net_service' => 'bootrom|boot on lan|boot(?:\s+và cài windows)?\s+qua mạng lan|pxe|server\s+bootrom|(?:bảo trì|thi công|lắp đặt|quản lý|cài đặt|giải pháp)\s+(?:\p{L}+\s+){0,3}phòng\s+(?:net|game)',
        'network' => 'wi[-\s]?fi|router|modem|thiết bị mạng|mạng lan|mạng máy tính|tp-link|bộ phát sóng|switch mạng|access point',
        'security_camera' => 'camera\s+(?:giám sát|an ninh|quan sát|ip|wi[-\s]?fi)|cctv|đầu ghi hình|(?:lắp đặt|thi công|lắp)\s+camera',
        'electrical_supplies' => 'vật tư điện lạnh|ống đồng|bảo ôn|ống ruột gà|ống luồn|dây điện|aptomat|cầu dao|mcb|rcbo|rccb|linh kiện điện',
        'hot_water' => 'máy nước nóng|bình nóng lạnh|bình nước nóng|cây nước nóng lạnh',
        'home_appliances' => 'robot hút bụi|máy hút bụi|nồi chiên|nồi cơm|hộp cơm cắm điện|máy sấy tóc|quạt điện|bếp từ|lò vi sóng|máy rửa bát|máy rửa chén',
        'audio' => 'tai nghe|loa bluetooth|loa soundbar|soundbar|loa vi tính|âm thanh',
        'tv_display' => 'tivi|tv|máy chiếu',
        'wearables' => 'đồng hồ thông minh|smartwatch|apple watch|galaxy watch|realme watch',
        'photography' => 'máy ảnh|camera gimbal|máy quay phim',
    ];

    private static function market_headline($text) {
        // Price-news headlines often mention a phone as an unrelated comparison.
        return (bool)preg_match('/^(?:(?:cập nhật|bảng)\s+)?giá\s+(?:vàng|xăng(?:\s+dầu)?|dầu diesel)/iu', $text)
            || (preg_match('/^(?:(?:cập nhật|bảng)\s+)?giá\s+gas\b/iu', $text) && preg_match('/bình gas|gas\s*(?:12|45)\s*kg/iu', $text));
    }

    private static function expansion_topics($text) {
        $hits = [];
        foreach (self::EXPANSION_TOPICS as $key => $pattern) {
            if (preg_match('/(?<![\p{L}\p{N}])(?:' . $pattern . ')(?![\p{L}\p{N}])/iu', $text)) $hits[] = $key;
        }
        // Specific installation/bootrom evidence is stronger than its supporting technologies.
        if (in_array('net_service', $hits, true)) $hits = array_values(array_diff($hits, ['network','pc_hardware','software']));
        // A tablet's device form is primary; "máy tính bảng" is not a desktop PC.
        if (in_array('tablet', $hits, true) && !preg_match('/(?:laptop|\bpc\b|macbook|mainboard|ssd)/iu', $text)) {
            $hits = array_values(array_diff($hits, ['pc_hardware']));
        }
        // Explicit accessory title: compatible handset names do not make it a handset article.
        if (in_array('mobile_accessories', $hits, true) && preg_match('/^(?:cáp sạc|củ sạc|sạc dự phòng|ốp lưng|kính cường lực điện thoại)/iu', $text)) {
            $hits = array_values(array_diff($hits, ['mobile','tablet']));
        }
        // Wi-Fi camera is a camera subtype, but independent networking evidence remains mixed.
        if (in_array('security_camera', $hits, true) && in_array('network', $hits, true)) {
            $without = preg_replace('/camera\s+wi[-\s]?fi/iu', 'camera', $text) ?? $text;
            if (!preg_match('/(?<![\p{L}\p{N}])(?:' . self::EXPANSION_TOPICS['network'] . ')(?![\p{L}\p{N}])/iu', $without)) {
                $hits = array_values(array_diff($hits, ['network']));
            }
        }
        return $hits;
    }

    // P1E: reviewed SangIT service routes. Candidates only; live HTTP/canonical must
    // be revalidated by a downstream preview. Never infer a pillar from a title alone.
    private static function service_route($host, $id, $url, $title) {
        if ($host !== 'sangit.vn') return null;
        $routes = [
            47191 => ['/dich-vu-dien-lanh.html', 'dịch vụ điện lạnh', 'shared_service', 'pillar_candidate'],
            2059 => ['/ho-tro-phong-net.html', 'hỗ trợ phòng net', 'net_service', 'pillar_candidate'],
            67479 => ['/thi-cong-mang-wifi-dak-lak.html', 'thi công mạng wi[-\s\x{2010}\x{2011}]?fi', 'network', 'pillar_candidate'],
            67478 => ['/lap-dat-camera-dak-lak.html', 'lắp đặt camera', 'security_camera', 'pillar_candidate'],
            36784 => ['/sangit.html', 'server game phòng net', 'net_service', 'member'],
            60814 => ['/tho-dien-lanh.html', 'thợ điện lạnh', 'shared_service', 'review'],
            55515 => ['/dich-vu-dien-lanh-bao-tran.html', 'dịch vụ điện lạnh bảo trân', 'shared_service', 'review'],
        ];
        if (!isset($routes[$id])) return null;
        [$path,$pattern,$topic,$role] = $routes[$id];
        if ($url !== 'https://' . $host . $path || !preg_match('/^' . $pattern . '(?![\p{L}\p{N}])/iu', $title)) {
            return ['topic'=>'unknown','role'=>'review','evidence'=>'service_route_mismatch'];
        }
        return ['topic'=>$topic,'role'=>$role,'evidence'=>$role === 'review' ? 'service_alias_review' : 'service_route_candidate'];
    }

    private static function plain($value) {
        return trim(preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) ?? '');
    }

    private static function topics($text) {
        $hits = [];
        foreach (self::TOPICS as $key => $pattern) {
            if (preg_match('/(?<![\p{L}\p{N}])(?:' . $pattern . ')(?![\p{L}\p{N}])/iu', $text)) {
                $hits[] = $key;
            }
        }
        if (in_array('dryer', $hits, true) && preg_match('/máy sấy tóc/iu', $text)) {
            $hits = array_values(array_diff($hits, ['dryer']));
        }
        return $hits;
    }

    private static function valid_url($url, $host) {
        if (!is_string($url) || strlen($url) > 2048 || preg_match('/[\x00-\x20\\\\]/', $url)) return false;
        $p = parse_url($url);
        return is_array($p) && ($p['scheme'] ?? '') === 'https'
            && strtolower($p['host'] ?? '') === $host
            && !isset($p['user']) && !isset($p['pass']) && !isset($p['port'])
            && !isset($p['query']) && !isset($p['fragment']) && !empty($p['path'])
            && strpos($p['path'], '//') === false;
    }

    public static function preview(array $rows, string $host) {
        $host = strtolower($host);
        if (count($rows) > self::MAX_ROWS || !preg_match('/^[a-z0-9.-]+$/D', $host)) {
            return ['status' => 'rejected', 'reason' => 'input_limit_or_host'];
        }
        $accepted = []; $rejected = []; $identities = []; $urls = [];
        foreach ($rows as $row) {
            if (!is_array($row)) { $rejected[] = ['reason' => 'invalid_row']; continue; }
            $type = $row['type'] ?? ''; $id = $row['id'] ?? 0; $url = $row['url'] ?? '';
            $title = $row['title'] ?? ''; $canonical = $row['canonical'] ?? null;
            $tax = $row['taxonomy'] ?? []; $indexable = $row['indexable'] ?? null;
            if (!is_int($id) || $id <= 0 || !in_array($type, ['post','page','product','category'], true)
                || ($row['status'] ?? '') !== 'publish' || !self::valid_url($url, $host)
                || !is_string($title) || strlen($title) > 512 || !preg_match('//u', $title)
                || !is_array($tax) || count($tax) > 10 || !in_array($indexable, [true,false,null], true)
                || ($canonical !== null && $canonical !== $url)) {
                $rejected[] = ['reason' => 'invalid_or_noncanonical_row']; continue;
            }
            $title = self::plain($title);
            if ($title === '') { $rejected[] = ['reason' => 'empty_title']; continue; }
            $key = $type . ':' . $id;
            $hits = self::topics($title); $evidence = 'title';
            $taxText = [];
            foreach ($tax as $term) {
                if (is_string($term) && strlen($term) <= 128 && preg_match('//u', $term)) $taxText[] = self::plain($term);
            }
            $expanded = false; $crossReview = false;
            if (self::market_headline($title)) { $hits = []; $evidence = 'title'; }
            else {
                $extraHits = self::expansion_topics($title);
                if ($hits) {
                    // Preserve legacy grouping, but never treat cross-domain title evidence as high confidence.
                    $crossReview = (bool)$extraHits;
                } elseif ($extraHits) {
                    $hits = $extraHits; $expanded = true;
                    $crossReview = $taxText && (bool)self::topics(implode(' ', $taxText));
                } elseif ($taxText) {
                    $hits = self::topics(implode(' ', $taxText)); $evidence = 'taxonomy_candidate';
                    if (!$hits) { $hits = self::expansion_topics(implode(' ', $taxText)); $expanded = (bool)$hits; }
                }
            }
            $topic = count($hits) > 1 ? 'mixed' : ($hits[0] ?? 'unknown');
            $intent = 'informational'; $role = 'member';
            $service = $type === 'page' ? self::service_route($host, $id, $url, $title) : null;
            if ($service !== null) {
                $topic = $service['topic']; $intent = $topic === 'unknown' ? 'informational' : 'service';
                $role = $service['role']; $evidence = $service['evidence'];
            } elseif ($type === 'page' && preg_match('/dịch vụ điện lạnh/iu', $title)) {
                $topic = 'shared_service'; $intent = 'service'; $role = 'review'; $evidence = 'page_title';
            } elseif ($type === 'category') {
                $intent = 'commercial'; $role = 'pillar_candidate';
            } elseif ($type === 'product' || preg_match('/so sánh|đánh giá|nên chọn|chọn đúng công suất/iu', $title)
                || in_array(($row['editorial_intent'] ?? ''), ['comparison','review','product'], true)) {
                $intent = 'commercial';
            }
            // Do not promote taxonomy-only new topics, cross-domain or multi-item news evidence.
            if ($topic === 'unknown' || $topic === 'mixed' || $crossReview || ($expanded && ($evidence === 'taxonomy_candidate' || preg_match('/^tin công nghệ/iu', $title)))) $role = 'review';
            if ($indexable === false) $role = 'excluded_noindex';
            $item = ['id'=>$id,'type'=>$type,'url'=>$url,'title'=>$title,'topic'=>$topic,'intent'=>$intent,
                'role'=>$role,'evidence'=>$evidence,'indexable'=>$indexable,'canonical_evidence_supplied'=>$canonical !== null];
            $fingerprint = hash('sha256', serialize($item));
            $identities[$key][$fingerprint] = $item;
            $urls[$url][$key] = true;
        }
        ksort($identities, SORT_STRING);
        foreach ($identities as $key => $items) {
            $item = reset($items);
            if (count($items) !== 1 || count($urls[$item['url']]) !== 1) {
                $rejected[] = ['identity'=>$key,'reason'=>'identity_or_url_conflict']; continue;
            }
            $accepted[] = $item;
        }
        $clusters = []; $duplicate_candidates = []; $duplicate_count = 0;
        foreach ($accepted as $i => $item) {
            $clusters[$item['topic']][] = $item;
            if ($item['role'] === 'excluded_noindex' || in_array($item['topic'], ['unknown','mixed','shared_service'], true)) continue;
            for ($j = 0; $j < $i; $j++) {
                $other = $accepted[$j];
                if ($other['role'] === 'excluded_noindex' || $other['topic'] !== $item['topic'] || $other['intent'] !== $item['intent']) continue;
                if (preg_match('/^' . preg_quote($item['title'], '/') . '$/iuD', $other['title'])) {
                    $duplicate_count++;
                    if (count($duplicate_candidates) >= 100) continue;
                    $duplicate_candidates[] = ['a'=>$other['type'].':'.$other['id'],'b'=>$item['type'].':'.$item['id'],'evidence'=>'same_title_review_only'];
                }
            }
        }
        ksort($clusters, SORT_STRING);
        return ['status'=>'preview','scope'=>'bounded_input_only','input_count'=>count($rows),'accepted_count'=>count($accepted),
            'clusters'=>$clusters,'duplicate_candidates'=>$duplicate_candidates,'duplicate_count'=>$duplicate_count,'rejected'=>$rejected,
            'policy'=>['read_only'=>true,'complete_inventory'=>false,'search_demand_verified'=>false,'orphan_status_available'=>false]];
    }
}
