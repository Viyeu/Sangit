<?php
/**
 * Plugin Name: SangIT VietQR Payment
 * Description: Cổng thanh toán VietQR gọn nhẹ cho WooCommerce, tạo QR động theo số tiền và mã đơn hàng.
 * Version: 1.0.3
 * Author: SangIT
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 * Update URI: https://sangit.vn/sangit-vietqr-payment
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WC_Payment_Gateway' ) || class_exists( 'SangIT_VietQR_Gateway' ) ) {
			return;
		}

		final class SangIT_VietQR_Gateway extends WC_Payment_Gateway {
			public function __construct() {
				$this->id                 = 'sangit_vietqr';
				$this->method_title       = 'SangIT VietQR';
				$this->method_description = 'Thanh toán chuyển khoản bằng mã VietQR động theo đơn hàng.';
				$this->has_fields         = false;
				$this->supports           = array( 'products' );

				$this->init_form_fields();
				$this->init_settings();

				$this->title        = $this->get_option( 'title', 'VietQR – Quét mã chuyển khoản' );
				$this->description  = $this->get_option( 'description', 'Quét mã VietQR sau khi đặt hàng. Số tiền và nội dung chuyển khoản được điền sẵn.' );
				$this->enabled      = $this->get_option( 'enabled', 'yes' );
				$this->bank_id      = $this->sanitize_bank_id( $this->get_option( 'bank_id', '' ) );
				$this->account_no   = $this->sanitize_account_no( $this->get_option( 'account_no', '' ) );
				$this->account_name = sanitize_text_field( $this->get_option( 'account_name', '' ) );
				$this->template     = $this->sanitize_template( $this->get_option( 'template', 'compact2' ) );
				$this->note_prefix  = $this->sanitize_note( $this->get_option( 'note_prefix', 'DH' ) );

				add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
				add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page' ) );
				add_action( 'woocommerce_email_before_order_table', array( $this, 'email_instructions' ), 20, 4 );
			}

			public function init_form_fields() {
				$this->form_fields = array(
					'enabled' => array(
						'title'   => 'Bật/Tắt',
						'type'    => 'checkbox',
						'label'   => 'Bật thanh toán VietQR',
						'default' => 'yes',
					),
					'title' => array(
						'title'       => 'Tên hiển thị',
						'type'        => 'text',
						'default'     => 'VietQR – Quét mã chuyển khoản',
						'desc_tip'    => true,
						'description' => 'Tên phương thức thanh toán khách nhìn thấy ở checkout.',
					),
					'description' => array(
						'title'   => 'Mô tả',
						'type'    => 'textarea',
						'default' => 'Quét mã VietQR sau khi đặt hàng. Số tiền và nội dung chuyển khoản được điền sẵn.',
					),
					'bank_id' => array(
						'title'       => 'Ngân hàng / BANK_ID',
						'type'        => 'text',
						'description' => 'Nhập mã BIN 6 số hoặc mã ngân hàng VietQR, ví dụ: 970436 hoặc VCB.',
						'default'     => '',
					),
					'account_no' => array(
						'title'       => 'Số tài khoản',
						'type'        => 'text',
						'description' => 'Số tài khoản nhận tiền, tối đa 19 ký tự chữ/số.',
						'default'     => '',
					),
					'account_name' => array(
						'title'       => 'Tên chủ tài khoản',
						'type'        => 'text',
						'description' => 'Tên hiển thị dưới mã QR.',
						'default'     => '',
					),
					'template' => array(
						'title'   => 'Mẫu QR',
						'type'    => 'select',
						'default' => 'compact2',
						'options' => array(
							'compact2' => 'Compact 2 – QR + thông tin chuyển khoản',
							'compact'  => 'Compact – QR + logo',
							'qr_only'  => 'QR Only – chỉ mã QR',
						),
					),
					'note_prefix' => array(
						'title'       => 'Tiền tố nội dung',
						'type'        => 'text',
						'default'     => 'DH',
						'description' => 'Ví dụ DH tạo nội dung chuyển khoản dạng DH1234.',
					),
				);
			}

			public function is_available() {
				if ( ! parent::is_available() ) {
					return false;
				}
				if ( 'VND' !== get_woocommerce_currency() ) {
					return false;
				}
				return '' !== $this->bank_id && '' !== $this->account_no;
			}

			public function payment_fields() {
				if ( $this->description ) {
					echo wp_kses_post( wpautop( $this->description ) );
				}
				echo '<p style="margin:6px 0 0;font-size:14px;color:#64748b">Sau khi bấm Đặt hàng, mã QR sẽ tự có đúng số tiền và mã đơn.</p>';
			}

			public function process_payment( $order_id ) {
				$order = wc_get_order( $order_id );
				if ( ! $order ) {
					wc_add_notice( 'Không thể tạo đơn VietQR. Vui lòng thử lại.', 'error' );
					return array( 'result' => 'failure' );
				}

				$order->update_status( 'on-hold', 'Chờ xác nhận chuyển khoản VietQR.' );
				wc_maybe_reduce_stock_levels( $order_id );

				if ( WC()->cart ) {
					WC()->cart->empty_cart();
				}

				return array(
					'result'   => 'success',
					'redirect' => $this->get_return_url( $order ),
				);
			}

			public function thankyou_page( $order_id ) {
				$order = wc_get_order( $order_id );
				if ( ! $order || $this->id !== $order->get_payment_method() ) {
					return;
				}

				$qr_url = $this->get_qr_url( $order );
				$note   = $this->get_payment_note( $order );
				if ( ! $qr_url ) {
					return;
				}
				?>
				<section class="sangit-vietqr-card" style="max-width:560px;margin:18px auto;padding:16px;border:1px solid #e5e7eb;border-radius:16px;background:#fff;text-align:center;box-shadow:0 1px 2px rgba(15,23,42,.04)">
					<h2 style="margin:0 0 8px;font-size:20px">Thanh toán VietQR</h2>
					<p style="margin:0 0 12px;color:#64748b;font-size:14px">Quét mã bằng ứng dụng ngân hàng.</p>
					<img class="sangit-vietqr-qr" src="<?php echo esc_url( $qr_url ); ?>" alt="Mã VietQR đơn hàng <?php echo esc_attr( $order->get_order_number() ); ?>" loading="eager" style="display:block;width:min(100%,360px);height:auto;margin:0 auto 12px;border-radius:12px">
					<a class="sangit-vietqr-open" href="<?php echo esc_url( $qr_url ); ?>" target="_blank" rel="noopener noreferrer">Mở / lưu mã QR</a>
					<script>(function(){if(window.sangitVietqrCopy)return;window.sangitVietqrCopy=1;document.addEventListener("click",function(e){var b=e.target.closest&&e.target.closest(".sangit-vietqr-copy");if(!b)return;var v=b.getAttribute("data-copy")||"";function done(ok){var s=b.querySelector(".sangit-copy-status");if(s)s.textContent=ok?"Đã sao chép":"Chưa sao chép được";b.classList.toggle("is-copied",ok);b.classList.toggle("is-copy-error",!ok);clearTimeout(b._copyTimer);b._copyTimer=setTimeout(function(){if(s)s.textContent="";b.classList.remove("is-copied","is-copy-error")},1600)}function fallback(){var ta=document.createElement("textarea");ta.value=v;ta.setAttribute("readonly","");ta.style.position="fixed";ta.style.opacity="0";document.body.appendChild(ta);ta.select();var ok=false;try{ok=document.execCommand("copy")}catch(x){}document.body.removeChild(ta);done(ok)}if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(v).then(function(){done(true)},fallback)}else{fallback()}})})();</script>
					<?php $raw_amount = (string) max( 1, (int) round( (float) $order->get_total() ) ); ?>
					<div class="sangit-vietqr-info" style="display:grid;gap:6px;text-align:left;padding:12px;border-radius:12px;background:#f8fafc;font-size:14px">
						<div><strong><?php echo esc_html( $this->get_bank_label() ); ?></strong><?php if ( $this->account_name ) { echo esc_html( $this->account_name ); } ?></div>
						<div class="has-copy"><strong>Số tài khoản:</strong> <?php echo esc_html( $this->account_no ); ?> <?php $this->copy_button( $this->account_no, 'Số tài khoản' ); ?></div>
						<div class="has-copy"><strong>Số tiền:</strong> <?php echo wp_kses_post( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ); ?> <?php $this->copy_button( $raw_amount, 'Số tiền' ); ?></div>
						<div class="has-copy"><strong>Nội dung:</strong> <?php echo esc_html( $note ); ?> <?php $this->copy_button( $note, 'Nội dung chuyển khoản' ); ?></div>
					</div>
					<p style="margin:10px 0 0;font-size:13px;color:#64748b">Đơn hàng sẽ được xác nhận sau khi nhận được chuyển khoản.</p>
				</section>
				<?php
			}

			public function email_instructions( $order, $sent_to_admin, $plain_text, $email ) {
				if ( $sent_to_admin || ! $order instanceof WC_Order || $this->id !== $order->get_payment_method() ) {
					return;
				}
				$note   = $this->get_payment_note( $order );
				$qr_url = $this->get_qr_url( $order );
				$amount = wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) );
				if ( $plain_text ) {
					echo "\nVIETQR / CHUYEN KHOAN\n";
					echo 'Ngan hang: ' . remove_accents( $this->get_bank_label() ) . "\n";
					echo 'So tai khoan: ' . $this->account_no . "\n";
					if ( $this->account_name ) {
						echo 'Chu tai khoan: ' . $this->account_name . "\n";
					}
					echo 'So tien: ' . $amount . "\n";
					echo 'Noi dung: ' . $note . "\n";
					echo "Don hang se duoc xac nhan sau khi nhan duoc chuyen khoan.\n\n";
					return;
				}
				?>
				<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:20px 0;border:1px solid #bbf7d0;border-radius:14px;background:#f7fff9;border-collapse:separate;overflow:hidden">
					<tr><td style="padding:18px;text-align:center">
						<h2 style="margin:0 0 6px;padding:0;border:0;color:#14532d;font-size:20px;line-height:1.3">Thanh toán VietQR</h2>
						<p style="margin:0 0 14px;color:#64748b;font-size:14px;line-height:1.5">Mở ứng dụng ngân hàng và quét mã dưới đây. Số tiền và nội dung chuyển khoản đã được điền sẵn.</p>
						<?php if ( $qr_url ) : ?><img src="<?php echo esc_url( $qr_url ); ?>" width="280" alt="Mã VietQR đơn hàng <?php echo esc_attr( $order->get_order_number() ); ?>" style="display:block;width:280px;max-width:100%;height:auto;margin:0 auto 14px;padding:6px;border:1px solid #dcfce7;border-radius:12px;background:#fff"><?php endif; ?>
						<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:separate;border-spacing:0 6px;text-align:left">
							<tr><td style="width:38%;padding:8px 10px;border-radius:8px 0 0 8px;background:#f8fafc;color:#64748b;font-size:12px;font-weight:700">Ngân hàng</td><td style="padding:8px 10px;border-radius:0 8px 8px 0;background:#f8fafc;color:#172033;font-size:14px;font-weight:700"><?php echo esc_html( $this->get_bank_label() ); ?></td></tr>
							<tr><td style="padding:8px 10px;border-radius:8px 0 0 8px;background:#f8fafc;color:#64748b;font-size:12px;font-weight:700">Số tài khoản</td><td style="padding:8px 10px;border-radius:0 8px 8px 0;background:#f8fafc;color:#172033;font-size:14px;font-weight:700"><?php echo esc_html( $this->account_no ); ?></td></tr>
							<?php if ( $this->account_name ) : ?><tr><td style="padding:8px 10px;border-radius:8px 0 0 8px;background:#f8fafc;color:#64748b;font-size:12px;font-weight:700">Chủ tài khoản</td><td style="padding:8px 10px;border-radius:0 8px 8px 0;background:#f8fafc;color:#172033;font-size:14px;font-weight:700"><?php echo esc_html( $this->account_name ); ?></td></tr><?php endif; ?>
							<tr><td style="padding:9px 10px;border-radius:8px 0 0 8px;background:#eff6ff;color:#1d4ed8;font-size:12px;font-weight:700">Số tiền</td><td style="padding:9px 10px;border-radius:0 8px 8px 0;background:#eff6ff;color:#1d4ed8;font-size:17px;font-weight:800"><?php echo wp_kses_post( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ); ?></td></tr>
							<tr><td style="padding:9px 10px;border-radius:8px 0 0 8px;background:#eff6ff;color:#1d4ed8;font-size:12px;font-weight:700">Nội dung</td><td style="padding:9px 10px;border-radius:0 8px 8px 0;background:#eff6ff;color:#172033;font-size:15px;font-weight:800"><?php echo esc_html( $note ); ?></td></tr>
						</table>
						<p style="margin:12px 0 0;padding:10px 12px;border-radius:10px;background:#fff7ed;color:#9a3412;font-size:13px;line-height:1.45">Đơn hàng đang chờ xác nhận chuyển khoản. Bạn không cần gửi lại đơn sau khi thanh toán.</p>
					</td></tr>
				</table>
				<?php
			}

			private function get_qr_url( WC_Order $order ) {
				if ( '' === $this->bank_id || '' === $this->account_no || 'VND' !== $order->get_currency() ) {
					return '';
				}
				$amount = (string) max( 1, (int) round( (float) $order->get_total() ) );
				$path   = rawurlencode( $this->bank_id ) . '-' . rawurlencode( $this->account_no ) . '-' . rawurlencode( $this->template ) . '.svg';
				$args   = array(
					'amount'  => $amount,
					'addInfo' => $this->get_payment_note( $order ),
				);
				if ( $this->account_name ) {
					$args['accountName'] = $this->account_name;
				}
				return add_query_arg( $args, 'https://img.vietqr.io/image/' . $path );
			}

			private function get_payment_note( WC_Order $order ) {
				$prefix = $this->note_prefix ? $this->note_prefix : 'DH';
				return substr( $this->sanitize_note( $prefix . $order->get_order_number() ), 0, 50 );
			}

			/** Human-readable bank name for a VietQR BIN or short code; falls back to the stored value. */
			private function get_bank_label() {
				$banks = array(
					'970422' => 'MB Bank', 'MB' => 'MB Bank', 'MBBANK' => 'MB Bank',
					'970436' => 'Vietcombank', 'VCB' => 'Vietcombank',
					'970415' => 'VietinBank', 'ICB' => 'VietinBank',
					'970418' => 'BIDV', 'BIDV' => 'BIDV',
					'970405' => 'Agribank', 'VBA' => 'Agribank',
					'970407' => 'Techcombank', 'TCB' => 'Techcombank',
					'970416' => 'ACB', 'ACB' => 'ACB',
					'970432' => 'VPBank', 'VPB' => 'VPBank',
					'970423' => 'TPBank', 'TPB' => 'TPBank',
					'970403' => 'Sacombank', 'STB' => 'Sacombank',
					'970441' => 'VIB', 'VIB' => 'VIB',
					'970443' => 'SHB', 'SHB' => 'SHB',
					'970437' => 'HDBank', 'HDB' => 'HDBank',
					'970448' => 'OCB', 'OCB' => 'OCB',
					'970426' => 'MSB', 'MSB' => 'MSB',
					'970431' => 'Eximbank', 'EIB' => 'Eximbank',
					'970440' => 'SeABank', 'SEAB' => 'SeABank',
					'970449' => 'LPBank', 'LPB' => 'LPBank',
				);
				$label = isset( $banks[ $this->bank_id ] ) ? $banks[ $this->bank_id ] : $this->bank_id;
				return (string) apply_filters( 'sangit_vietqr_bank_label', $label, $this->bank_id );
			}

			private function copy_button( $value, $label ) {
				echo '<button type="button" class="sangit-vietqr-copy" data-copy="' . esc_attr( $value ) . '" aria-label="' . esc_attr( 'Sao chép ' . $label ) . '"><svg class="sangit-copy-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/></svg><svg class="sangit-copy-check" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" style="display:none"><path d="m5 12 4 4 10-10"/></svg><span class="screen-reader-text sangit-copy-status" aria-live="polite"></span></button>';
			}

			private function sanitize_bank_id( $value ) {
				$value = strtoupper( sanitize_text_field( (string) $value ) );
				return substr( preg_replace( '/[^A-Z0-9-]/', '', $value ), 0, 32 );
			}

			private function sanitize_account_no( $value ) {
				$value = strtoupper( sanitize_text_field( (string) $value ) );
				return substr( preg_replace( '/[^A-Z0-9]/', '', $value ), 0, 19 );
			}

			private function sanitize_template( $value ) {
				return in_array( $value, array( 'compact2', 'compact', 'qr_only' ), true ) ? $value : 'compact2';
			}

			private function sanitize_note( $value ) {
				$value = remove_accents( sanitize_text_field( (string) $value ) );
				$value = preg_replace( '/[^A-Za-z0-9 ]/', '', $value );
				return trim( preg_replace( '/\s+/', ' ', $value ) );
			}
		}

		add_filter(
			'woocommerce_payment_gateways',
			static function ( $gateways ) {
				$gateways[] = 'SangIT_VietQR_Gateway';
				return $gateways;
			}
		);
	}
);

/**
 * 1.0.2: auto-cancel unpaid VietQR orders so on-hold orders do not lock stock forever.
 * Only orders created after this feature was enabled are touched; older on-hold orders are left for manual review.
 * Cancelling restores stock through WooCommerce's own wc_maybe_increase_stock_levels hook.
 */
function sangit_vietqr_unpaid_hold_seconds() {
	return max( 0, (int) apply_filters( 'sangit_vietqr_unpaid_hold_seconds', DAY_IN_SECONDS ) );
}

function sangit_vietqr_autocancel_since() {
	$since = (int) get_option( 'sangit_vietqr_autocancel_since', 0 );
	if ( $since < 1 ) {
		$since = time();
		add_option( 'sangit_vietqr_autocancel_since', $since, '', false );
	}
	return $since;
}

function sangit_vietqr_cancel_unpaid_orders() {
	$hold = sangit_vietqr_unpaid_hold_seconds();
	if ( $hold < 1 || ! function_exists( 'wc_get_orders' ) ) {
		return 0;
	}
	$since  = sangit_vietqr_autocancel_since();
	$cutoff = time() - $hold;
	if ( $cutoff <= $since ) {
		return 0;
	}
	$orders = wc_get_orders(
		array(
			'payment_method' => 'sangit_vietqr',
			'status'         => array( 'on-hold' ),
			'date_created'   => $since . '...' . $cutoff,
			'limit'          => 50,
			'orderby'        => 'date',
			'order'          => 'ASC',
			'return'         => 'objects',
		)
	);
	$cancelled = 0;
	foreach ( (array) $orders as $order ) {
		if ( ! $order instanceof WC_Order || 'sangit_vietqr' !== $order->get_payment_method() || ! $order->has_status( 'on-hold' ) ) {
			continue;
		}
		if ( $order->is_paid() || $order->get_date_paid() ) {
			continue;
		}
		$created = $order->get_date_created();
		if ( ! $created || $created->getTimestamp() > $cutoff || $created->getTimestamp() < $since ) {
			continue;
		}
		$order->update_status( 'cancelled', sprintf( 'Tự hủy: chưa nhận chuyển khoản VietQR sau %d giờ.', (int) round( $hold / HOUR_IN_SECONDS ) ) );
		$cancelled++;
	}
	return $cancelled;
}
add_action( 'sangit_vietqr_cancel_unpaid', 'sangit_vietqr_cancel_unpaid_orders' );

add_action(
	'init',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		sangit_vietqr_autocancel_since();
		if ( ! wp_next_scheduled( 'sangit_vietqr_cancel_unpaid' ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', 'sangit_vietqr_cancel_unpaid' );
		}
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'sangit_vietqr_cancel_unpaid' );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=sangit_vietqr' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">Cấu hình</a>' );
		return $links;
	}
);
