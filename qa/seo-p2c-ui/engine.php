<?php
/**
 * View for AISEOS_SEO_Admin::render_engine(). Included inside the method, so $this, self:: and
 * method arguments keep working. Moved verbatim from admin/admin.php in 1.4.111.
 */
defined('ABSPATH') || exit;
        $bg = new AISEOS_SEO_Background_Processor();
        $state = $bg->get_state();
        $readiness = AISEOS_SEO_Search_Readiness::get_site_status();
        $state_labels = ['good' => 'Tốt', 'warn' => 'Cần kiểm tra', 'bad' => 'Lỗi', 'na' => 'N/A'];
        ?>
        <div class="wrap aiseos-seo-wrap aiseos-search-ai-page">
            <header class="aiseos-dashboard-header aiseos-search-ai-header">
                <div>
                    <p class="aiseos-eyebrow">SẴN SÀNG TÌM KIẾM & AI</p>
                    <h1>Tìm kiếm & AI</h1>
                    <p class="aiseos-dashboard-subtitle">Google, Bing/IndexNow, ChatGPT Search, Content Readiness, News SEO và WooCommerce — kiểm tra gọn, không chạy crawler nặng.</p>
                </div>
                <div><a href="<?php echo esc_url(admin_url('admin.php?page=aiseos-seo')); ?>" class="button">Tổng quan</a></div>
            </header>

            <?php if (isset($_GET['saved'])): ?>
                <div class="notice notice-success inline"><p>Đã lưu cài đặt Search & AI.</p></div>
            <?php endif; ?>

            <?php AISEOS_SEO_Topic_Map_Admin::render(); ?>
            <?php include __DIR__ . '/internal-link-preview.php'; ?>

            <h2 class="screen-reader-text">Mức sẵn sàng tìm kiếm</h2>
            <div class="aiseos-readiness-grid">
                <?php foreach ($readiness['cards'] as $card): ?>
                    <article class="aiseos-readiness-card is-<?php echo esc_attr($card['state']); ?>">
                        <div class="aiseos-readiness-card-top">
                            <h3><?php echo esc_html($card['title']); ?></h3>
                            <span class="aiseos-readiness-pill"><?php echo esc_html($card['label']); ?></span>
                        </div>
                        <p><?php echo esc_html($card['detail']); ?></p>
                        <small><?php echo esc_html($state_labels[$card['state']] ?? 'Kiểm tra'); ?></small>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if (!empty($readiness['issues'])): ?>
            <section class="aiseos-common-issues aiseos-readiness-issues">
                <h2>Cần ưu tiên</h2>
                <ul>
                    <?php foreach (array_slice($readiness['issues'], 0, 8) as $issue): ?>
                        <li><?php echo esc_html($issue); ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php else: ?>
                <div class="notice notice-success inline"><p>Không phát hiện lỗi chặn Search/AI trong kiểm tra nhanh hiện tại.</p></div>
            <?php endif; ?>

            <?php $content = isset($readiness['content']) && is_array($readiness['content']) ? $readiness['content'] : []; ?>
            <?php if ($content): ?>
            <section class="aiseos-settings-section aiseos-settings-section-wide aiseos-content-opportunities">
                <div class="aiseos-section-heading">
                    <div>
                        <h2>Cơ hội Nội dung & AI Search</h2>
                        <p class="description">Phân tích tối đa 20 bài gần nhất bằng dữ liệu nội bộ WordPress. Không gọi AI, không crawl từ xa và không tự viết lại bài.</p>
                    </div>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="aiseos_safe_fix">
                        <?php wp_nonce_field('aiseos_safe_fix'); ?>
                        <button type="submit" class="button button-primary">Tự sửa an toàn</button>
                    </form>
                </div>

                <?php $counts = isset($content['counts']) && is_array($content['counts']) ? $content['counts'] : []; ?>
                <div class="aiseos-stats-grid">
                    <div class="aiseos-stat-card"><h3>Content Ready</h3><div class="stat-value"><?php echo esc_html((int) ($content['score'] ?? 0)); ?>%</div></div>
                    <div class="aiseos-stat-card"><h3>Thiếu H2/H3</h3><div class="stat-value"><?php echo esc_html((int) ($counts['weak_headings'] ?? 0)); ?></div></div>
                    <div class="aiseos-stat-card"><h3>Thiếu internal link</h3><div class="stat-value"><?php echo esc_html((int) ($counts['no_internal_links'] ?? 0)); ?></div></div>
                    <div class="aiseos-stat-card"><h3>Nguy cơ trùng chủ đề</h3><div class="stat-value"><?php echo esc_html(count($content['duplicates'] ?? [])); ?></div></div>
                </div>

                <?php if (!empty($content['opportunities'])): ?>
                <h3>Bài cần ưu tiên</h3>
                <div class="table-responsive">
                <table class="widefat striped">
                    <thead><tr><th>Bài viết</th><th>Điểm</th><th>Vấn đề chính</th><th>Gợi ý internal link</th></tr></thead>
                    <tbody>
                    <?php foreach ($content['opportunities'] as $row): ?>
                        <tr>
                            <td><a href="<?php echo esc_url($row['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($row['title']); ?></a></td>
                            <td><strong><?php echo esc_html((int) $row['score']); ?>%</strong></td>
                            <td><?php echo esc_html(implode(' · ', array_slice((array) $row['issues'], 0, 2))); ?></td>
                            <td>
                                <?php if (!empty($row['link_candidates'])): ?>
                                    <?php foreach ($row['link_candidates'] as $candidate): ?>
                                        <div><a href="<?php echo esc_url($candidate['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($candidate['title']); ?></a></div>
                                    <?php endforeach; ?>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php endif; ?>

                <?php if (!empty($content['duplicates'])): ?>
                <h3>Nguy cơ trùng chủ đề / cannibalization</h3>
                <p class="description">Chỉ là cảnh báo dựa trên tiêu đề gần giống. Không tự merge, redirect hoặc canonical chéo.</p>
                <ul class="ul-disc">
                    <?php foreach ($content['duplicates'] as $pair): ?>
                        <li>
                            <a href="<?php echo esc_url($pair['a']['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($pair['a']['title']); ?></a>
                            ↔
                            <a href="<?php echo esc_url($pair['b']['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($pair['b']['title']); ?></a>
                            <strong><?php echo esc_html((int) $pair['similarity']); ?>%</strong>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <div class="aiseos-settings-section aiseos-settings-section-wide">
                <h2>Cài đặt Search & AI</h2>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="aiseos_save_engine_settings">
                    <?php wp_nonce_field('aiseos_engine_settings'); ?>
                    <table class="form-table aiseos-form-table">
                        <tr>
                            <th scope="row">IndexNow</th>
                            <td>
                                <select name="indexnow_enabled">
                                    <option value="yes" <?php selected(get_option('aiseos_indexnow_enabled', 'yes'), 'yes'); ?>>Bật</option>
                                    <option value="no" <?php selected(get_option('aiseos_indexnow_enabled', 'yes'), 'no'); ?>>Tắt</option>
                                </select>
                                <p class="description">Báo URL bài viết/sản phẩm mới hoặc thay đổi bằng hàng đợi WP-Cron; không chặn thao tác lưu bài.</p>
                                <?php if (!empty($readiness['indexnow_key_url'])): ?><p class="description">Key URL: <code><?php echo esc_html($readiness['indexnow_key_url']); ?></code></p><?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Internal Link Engine</th>
                            <td>
                                <select name="internal_link_auto">
                                    <option value="yes" <?php selected(get_option('aiseos_internal_link_auto', 'yes'), 'yes'); ?>>Bật</option>
                                    <option value="no" <?php selected(get_option('aiseos_internal_link_auto', 'yes'), 'no'); ?>>Tắt</option>
                                </select>
                                <p class="description">Chỉ tự chèn tối đa 1 liên kết có độ tin cậy cao khi Chế độ vận hành = Tự động. Không bulk sửa nội dung chỉ vì nâng phiên bản.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Crawl Waste Guard</th>
                            <td>
                                <select name="crawl_waste_guard">
                                    <option value="yes" <?php selected(get_option('aiseos_crawl_waste_guard', 'yes'), 'yes'); ?>>Bật</option>
                                    <option value="no" <?php selected(get_option('aiseos_crawl_waste_guard', 'yes'), 'no'); ?>>Tắt</option>
                                </select>
                                <p class="description">Noindex các URL search/filter/sort WooCommerce và quy chuẩn canonical về URL đại diện; vẫn để crawler theo liên kết.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">OAI-SearchBot</th>
                            <td>
                                <select name="oai_searchbot">
                                    <option value="inherit" <?php selected(get_option('aiseos_oai_searchbot', 'inherit'), 'inherit'); ?>>Theo robots.txt hiện tại</option>
                                    <option value="allow" <?php selected(get_option('aiseos_oai_searchbot', 'inherit'), 'allow'); ?>>Cho phép như crawler chung</option>
                                    <option value="block" <?php selected(get_option('aiseos_oai_searchbot', 'inherit'), 'block'); ?>>Chặn</option>
                                </select>
                                <p class="description">OAI-SearchBot phục vụ ChatGPT Search. Chế độ Cho phép vẫn kế thừa các đường dẫn Disallow chung.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">GPTBot</th>
                            <td>
                                <select name="gptbot">
                                    <option value="inherit" <?php selected(get_option('aiseos_gptbot', 'inherit'), 'inherit'); ?>>Theo robots.txt hiện tại</option>
                                    <option value="allow" <?php selected(get_option('aiseos_gptbot', 'inherit'), 'allow'); ?>>Cho phép như crawler chung</option>
                                    <option value="block" <?php selected(get_option('aiseos_gptbot', 'inherit'), 'block'); ?>>Chặn</option>
                                </select>
                                <p class="description">Tách riêng khỏi OAI-SearchBot để bạn có thể cho phép Search nhưng vẫn tự chọn chính sách GPTBot.</p>
                            </td>
                        </tr>
                    </table>

                    <hr>
                    <h2>Tự động hóa nâng cao <small>(tùy chọn)</small></h2>
                    <p class="description">Không ảnh hưởng khả năng sẵn sàng tìm kiếm. Viết lại sâu có thể thay đổi nội dung; chỉ dùng khi bạn chủ động chạy.</p>
                    <table class="form-table aiseos-form-table">
                        <tr>
                            <th scope="row">Tự động chạy hàng ngày</th>
                            <td>
                                <select name="bg_auto_enabled">
                                    <option value="yes" <?php selected(get_option('aiseos_bg_auto_enabled', 'no'), 'yes'); ?>>Bật</option>
                                    <option value="no" <?php selected(get_option('aiseos_bg_auto_enabled', 'no'), 'no'); ?>>Tắt</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Chế độ tự động</th>
                            <td>
                                <select name="bg_auto_mode">
                                    <option value="standard" <?php selected(get_option('aiseos_bg_auto_mode', 'standard'), 'standard'); ?>>Sửa tiêu chuẩn (meta + schema + alt)</option>
                                    <option value="deep_rewrite" <?php selected(get_option('aiseos_bg_auto_mode', 'standard'), 'deep_rewrite'); ?>>Viết lại sâu (nội dung)</option>
                                </select>
                            </td>
                        </tr>
                    </table>
                    <?php submit_button('Lưu cài đặt'); ?>
                </form>
            </div>

            <div class="aiseos-settings-section aiseos-settings-section-wide">
                <h2>Tiến trình sửa tự động nền</h2>
                <?php $last_safe = get_transient('aiseos_safe_content_last_run'); ?>
                <?php if (is_array($last_safe)): ?>
                    <div class="notice notice-info inline"><p>Sửa nội dung an toàn gần nhất: <?php echo esc_html((int) ($last_safe['succeeded'] ?? 0)); ?> thành công · <?php echo esc_html((int) ($last_safe['changed'] ?? 0)); ?> có thay đổi · <?php echo esc_html((int) ($last_safe['unchanged'] ?? 0)); ?> không cần đổi · <?php echo esc_html((int) ($last_safe['failed'] ?? 0)); ?> lỗi.</p></div>
                <?php endif; ?>
                <?php if (isset($_GET['repair_started'])): ?>
                    <div class="notice notice-success inline"><p>Đã bắt đầu sửa nội dung an toàn cho tối đa <?php echo esc_html((int) ($_GET['repair_total'] ?? 0)); ?> bài gần nhất: chuẩn hóa ALT, bổ sung internal link liên quan và gỡ placeholder Link gốc bị hỏng. Không gọi AI, không tự tạo nguồn ngoài và không viết lại nội dung.</p></div>
                <?php endif; ?>
                <div id="aiseos-engine-status" class="notice aiseos-notice"></div>
                <div class="aiseos-stats-grid" id="aiseos-engine-stats">
                    <div class="aiseos-stat-card"><h3>Trạng thái</h3><div class="stat-value" id="engine-status"><?php echo esc_html($state['status']); ?></div></div>
                    <div class="aiseos-stat-card"><h3>Tiến độ</h3><div class="stat-value" id="engine-progress"><?php echo esc_html(AISEOS_SEO_Background_Processor::get_progress_percent($state)); ?>%</div></div>
                    <div class="aiseos-stat-card"><h3>Đã thử</h3><div class="stat-value" id="engine-processed"><?php echo esc_html($state['processed']); ?> / <?php echo esc_html($state['total']); ?></div></div>
                    <div class="aiseos-stat-card"><h3>Thời gian còn lại</h3><div class="stat-value" id="engine-eta"><?php echo esc_html(AISEOS_SEO_Background_Processor::get_estimated_time($state)); ?></div></div>
                </div>
                <div class="aiseos-progress-bar"><div class="aiseos-progress-fill" id="engine-bar" style="width:<?php echo esc_attr(AISEOS_SEO_Background_Processor::get_progress_percent($state)); ?>%"><?php echo esc_html(AISEOS_SEO_Background_Processor::get_progress_percent($state)); ?>%</div></div>
                <div class="aiseos-quick-actions">
                    <button id="aiseos-engine-start-safe-content" class="button button-primary" data-mode="safe_content"><span class="dashicons dashicons-yes-alt"></span> Sửa nội dung an toàn</button>
                    <button id="aiseos-engine-start-fast" class="button" data-mode="standard"><span class="dashicons dashicons-controls-play"></span> Sửa tiêu chuẩn toàn site (nâng cao)</button>
                    <button id="aiseos-engine-start" class="button" data-mode="deep_rewrite"><span class="dashicons dashicons-edit"></span> Viết lại sâu</button>
                    <button id="aiseos-engine-pause" class="button aiseos-hidden">Tạm dừng</button>
                    <button id="aiseos-engine-resume" class="button aiseos-hidden">Tiếp tục</button>
                    <button id="aiseos-engine-stop" class="button button-secondary aiseos-hidden">Dừng</button>
                </div>
                <div id="aiseos-engine-log" class="aiseos-log-console aiseos-engine-log"><div id="aiseos-engine-log-content"></div></div>
            </div>
        </div>
        <?php
    