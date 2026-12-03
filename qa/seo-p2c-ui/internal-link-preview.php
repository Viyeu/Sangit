<?php
defined('ABSPATH') || exit;
if (!is_user_logged_in() || !current_user_can('manage_options') || !class_exists('AISEOS_SEO_Internal_Link_Admin')) return;
?>
<section class="aiseos-settings-section aiseos-settings-section-wide" id="aiseos-internal-link-preview" data-endpoint="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce(AISEOS_SEO_Internal_Link_Admin::ACTION)); ?>">
    <h2>Liên kết nội bộ (Preview)</h2>
    <p>Chỉ đọc nội dung lưu của 12 bài pilot, đối chiếu 14 đích / 23 cặp. Không kiểm chứng render, redirect, Google index hoặc thiếu liên kết. Không sửa nội dung.</p>
    <div class="ailp-controls">
        <button type="button" class="button" data-ailp-start>Phân tích liên kết</button>
        <button type="button" class="button" data-ailp-stop disabled>Dừng chờ</button>
    </div>
    <p role="status" aria-live="polite" data-ailp-status>Chưa chạy.</p>
    <div data-ailp-result></div>
</section>
