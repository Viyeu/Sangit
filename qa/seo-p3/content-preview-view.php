<?php
defined('ABSPATH') || exit;
if(!is_user_logged_in()||!current_user_can('manage_options')||!class_exists('AISEOS_SEO_Content_Preview_Admin'))return;
?>
<section class="aiseos-settings-section aiseos-settings-section-wide" id="aiseos-content-pilot-preview" data-endpoint="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce(AISEOS_SEO_Content_Preview_Admin::ACTION)); ?>">
    <h2>Nội dung (Preview)</h2>
    <p>12 bài pilot, chỉ quan sát nội dung lưu. Điểm cấu trúc và href nguồn ngoài không phải xác minh dữ kiện. Chưa đủ bằng chứng trùng intent; không tạo nháp, sửa bài hoặc gọi AI.</p>
    <div class="p3-controls"><button class="button" type="button" data-p3-start>Phân tích nội dung</button><button class="button" type="button" data-p3-stop disabled>Dừng chờ</button></div>
    <p role="status" aria-live="polite" data-p3-status>Chưa chạy.</p>
    <div data-p3-result></div>
</section>
