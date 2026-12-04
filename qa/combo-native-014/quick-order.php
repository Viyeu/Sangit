<?php
/**
 * SangIT Quick Order (2026-11-25)
 * - Product loop buttons: icon "add to cart" (native Woo AJAX) + "Mua ngay".
 * - "Mua ngay" opens a bottom sheet: quantity, name, phone, province + address, "Cần lắp đặt",
 *   payment VietQR or cash when the technician arrives. Creates a real WooCommerce order
 *   (shipping priced by the province shipping zones) and redirects to the order-received page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SANGIT_QO_CASH_TITLE = 'Tiền mặt khi thợ đến giao/lắp';

/** Products that get the "Mua ngay" quick order. */
function sangit_qo_eligible( $product ) {
	return $product instanceof WC_Product
		&& $product->is_type( 'simple' )
		&& $product->is_purchasable()
		&& $product->is_in_stock()
		&& '' !== (string) $product->get_price();
}

/** Air conditioners default "Cần lắp đặt" to checked. */
function sangit_qo_default_install( $product ) {
	$terms = get_the_terms( $product->get_id(), 'product_cat' );
	if ( is_array( $terms ) ) {
		foreach ( $terms as $term ) {
			if ( false !== strpos( $term->slug, 'may-lanh' ) || false !== strpos( $term->slug, 'dieu-hoa' ) ) {
				return true;
			}
		}
	}
	$name = function_exists( 'mb_strtolower' ) ? mb_strtolower( $product->get_name() ) : strtolower( $product->get_name() );
	return false !== strpos( $name, 'máy lạnh' ) || false !== strpos( $name, 'điều hòa' );
}

function sangit_qo_vietqr_available() {
	if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
		return false;
	}
	$gateways = WC()->payment_gateways()->payment_gateways();
	return isset( $gateways['sangit_vietqr'] ) && $gateways['sangit_vietqr']->is_available();
}

/** Loop button: [icon add-to-cart][Mua ngay]. Runs after the theme's "Đặt Mua" rename (99). */
add_filter( 'woocommerce_loop_add_to_cart_link', static function ( $html, $product = null ) {
	if ( ! $product instanceof WC_Product ) {
		global $product;
	}
	if ( ! sangit_qo_eligible( $product ) || false === strpos( $html, 'add_to_cart_button' ) ) {
		return $html;
	}
	$icon = '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h2l2.2 10.2a2 2 0 0 0 2 1.6h7.9a2 2 0 0 0 1.9-1.4L21 8H6"/><circle cx="10" cy="20" r="1.3"/><circle cx="17" cy="20" r="1.3"/><path d="M14 3v5M11.5 5.5h5"/></svg>';
	$name = $product->get_name();
	// Turn the native link into an icon button: keep href, classes, data-* and Woo AJAX behaviour.
	$link = preg_replace( '/class="([^"]*)"/', 'class="$1 sqd-cart-icon"', $html, 1 );
	$link = preg_replace( '/aria-label="[^"]*"/', 'aria-label="' . esc_attr( 'Thêm vào giỏ: ' . $name ) . '" title="Thêm vào giỏ"', $link, 1 );
	$link = preg_replace( '/(<a\b[^>]*>)[^<]*(<\/a>)/u', '$1' . $icon . '<span class="screen-reader-text">Thêm vào giỏ</span>$2', $link, 1 );
	$image_id = $product->get_image_id();
	$image    = $image_id ? wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' ) : wc_placeholder_img_src( 'woocommerce_thumbnail' );
	$buy = sprintf(
		'<button type="button" class="sqd-buy-now" data-sqd-buy="%1$d" data-name="%2$s" data-price="%3$s" data-img="%4$s" data-install="%5$d" data-max="%6$d" aria-label="%7$s">Mua ngay</button>',
		$product->get_id(),
		esc_attr( $name ),
		esc_attr( (string) wc_get_price_to_display( $product ) ),
		esc_url( (string) $image ),
		sangit_qo_default_install( $product ) ? 1 : 0,
		$product->managing_stock() && null !== $product->get_stock_quantity() ? max( 1, (int) $product->get_stock_quantity() ) : 20,
		esc_attr( 'Mua ngay: ' . $name )
	);
	return '<div class="sqd-buy-row">' . $link . $buy . '</div>';
}, 100, 2 );

/** Build a one-product shipping package and return [cost, label, rate] for the cheapest rate. */
function sangit_qo_shipping( $product, $qty, $state, $address = '' ) {
	$line = (float) wc_get_price_excluding_tax( $product, array( 'qty' => $qty ) );
	$package = array(
		'contents'        => array(
			'sqd_qo' => array(
				'key'               => 'sqd_qo',
				'product_id'        => $product->get_id(),
				'variation_id'      => 0,
				'variation'         => array(),
				'quantity'          => $qty,
				'data'              => $product,
				'data_hash'         => '',
				'line_tax_data'     => array( 'subtotal' => array(), 'total' => array() ),
				'line_subtotal'     => $line,
				'line_subtotal_tax' => 0,
				'line_total'        => $line,
				'line_tax'          => 0,
			),
		),
		'contents_cost'   => $line,
		'applied_coupons' => array(),
		'user'            => array( 'ID' => get_current_user_id() ),
		'destination'     => array(
			'country'   => 'VN',
			'state'     => $state,
			'postcode'  => '',
			'city'      => '',
			'address'   => $address,
			'address_1' => $address,
			'address_2' => '',
		),
		'cart_subtotal'   => $line,
	);
	if ( ! $product->needs_shipping() ) {
		return array( 0.0, 'Miễn phí giao hàng', null );
	}
	$calc  = WC()->shipping()->calculate_shipping_for_package( $package, 'sqd_qo_' . md5( wp_json_encode( array( $product->get_id(), $qty, $state ) ) ) );
	$rates = isset( $calc['rates'] ) && is_array( $calc['rates'] ) ? $calc['rates'] : array();
	$best  = null;
	foreach ( $rates as $rate ) {
		if ( null === $best || (float) $rate->get_cost() < (float) $best->get_cost() ) {
			$best = $rate;
		}
	}
	if ( ! $best ) {
		return array( null, 'Báo phí khi xác nhận', null );
	}
	$cost = (float) $best->get_cost() + array_sum( array_map( 'floatval', (array) $best->get_taxes() ) );
	return array( $cost, $best->get_label(), $best );
}

function sangit_qo_read_request() {
	if ( function_exists( 'wc_load_cart' ) && null === WC()->cart ) {
		wc_load_cart();
	}
	$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
	$qty        = isset( $_POST['qty'] ) ? max( 1, min( 99, absint( $_POST['qty'] ) ) ) : 1;
	$state      = isset( $_POST['state'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['state'] ) ) ) : '';
	$states     = WC()->countries->get_states( 'VN' );
	if ( ! is_array( $states ) || ! isset( $states[ $state ] ) ) {
		$state = '';
	}
	$product = $product_id ? wc_get_product( $product_id ) : null;
	return array( $product, $qty, $state );
}

/** Price/shipping quote for the sheet. */
function sangit_qo_ajax_quote() {
	list( $product, $qty, $state ) = sangit_qo_read_request();
	if ( ! sangit_qo_eligible( $product ) ) {
		wp_send_json_error( array( 'message' => 'Sản phẩm hiện không đặt nhanh được.' ), 400 );
	}
	if ( ! $product->has_enough_stock( $qty ) ) {
		wp_send_json_error( array( 'message' => 'Số lượng vượt quá hàng còn trong kho.' ), 400 );
	}
	$subtotal = (float) wc_get_price_to_display( $product, array( 'qty' => $qty ) );
	$ship     = $state ? sangit_qo_shipping( $product, $qty, $state ) : array( null, 'Chọn tỉnh/thành để tính', null );
	$money = static function ( $amount ) {
		return trim( html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	};
	wp_send_json_success( array(
		'subtotal'      => $money( $subtotal ),
		'shipping'      => null === $ship[0] ? $ship[1] : ( $ship[0] > 0 ? $money( $ship[0] ) : 'Miễn phí' ),
		'total'         => $money( $subtotal + (float) $ship[0] ),
		'shippingKnown' => null !== $ship[0],
	) );
}
add_action( 'wp_ajax_sangit_qo_quote', 'sangit_qo_ajax_quote' );
add_action( 'wp_ajax_nopriv_sangit_qo_quote', 'sangit_qo_ajax_quote' );

/** Create the WooCommerce order. */
function sangit_qo_ajax_place() {
	// Bot trap + simple per-IP rate limit (pages are full-page cached, so a nonce would go stale).
	if ( ! empty( $_POST['website'] ) ) {
		wp_send_json_error( array( 'message' => 'Không gửi được đơn. Vui lòng gọi 0978 445 547.' ), 400 );
	}
	$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$limit = 'sqd_qo_rl_' . md5( $ip );
	$count = (int) get_transient( $limit );
	if ( $count >= 6 ) {
		wp_send_json_error( array( 'message' => 'Bạn đã đặt nhiều đơn liên tiếp. Vui lòng gọi 0978 445 547 để được hỗ trợ.' ), 429 );
	}

	list( $product, $qty, $state ) = sangit_qo_read_request();
	$name    = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
	$phone   = isset( $_POST['phone'] ) ? preg_replace( '/[^0-9+]/', '', wp_unslash( $_POST['phone'] ) ) : '';
	$address = isset( $_POST['address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['address'] ) ) : '';
	$install = ! empty( $_POST['install'] );
	$payment = isset( $_POST['payment'] ) && 'cash' === $_POST['payment'] ? 'cash' : 'vietqr';
	$phone   = preg_replace( '/^\+?84/', '0', $phone );

	$errors = array();
	if ( ! sangit_qo_eligible( $product ) ) { $errors[] = 'Sản phẩm hiện không đặt nhanh được.'; }
	if ( function_exists( 'mb_strlen' ) ? mb_strlen( $name ) < 2 : strlen( $name ) < 2 ) { $errors[] = 'Vui lòng nhập họ tên.'; }
	if ( ! preg_match( '/^0[0-9]{9}$/', $phone ) ) { $errors[] = 'Số điện thoại chưa đúng (10 số, bắt đầu bằng 0).'; }
	if ( '' === $state ) { $errors[] = 'Vui lòng chọn tỉnh/thành phố.'; }
	if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $address ) : strlen( $address ) ) < 5 ) { $errors[] = 'Vui lòng nhập địa chỉ cụ thể.'; }
	if ( 'vietqr' === $payment && ! sangit_qo_vietqr_available() ) { $payment = 'cash'; }
	if ( ! $errors && ! $product->has_enough_stock( $qty ) ) { $errors[] = 'Số lượng vượt quá hàng còn trong kho.'; }
	if ( $errors ) {
		wp_send_json_error( array( 'message' => implode( ' ', $errors ) ), 400 );
	}

	try {
		$order = wc_create_order( array( 'customer_id' => get_current_user_id(), 'created_via' => 'sangit-quick-order' ) );
		if ( is_wp_error( $order ) ) {
			throw new Exception( $order->get_error_message() );
		}
		$order->add_product( $product, $qty );
		$addr = array(
			'first_name' => $name,
			'last_name'  => '',
			'phone'      => $phone,
			'address_1'  => $address,
			'state'      => $state,
			'country'    => 'VN',
		);
		$order->set_address( $addr, 'billing' );
		$order->set_address( $addr, 'shipping' );
		$order->set_shipping_phone( $phone );

		$ship = sangit_qo_shipping( $product, $qty, $state, $address );
		if ( null !== $ship[0] ) {
			$item = new WC_Order_Item_Shipping();
			if ( $ship[2] instanceof WC_Shipping_Rate ) {
				$item->set_shipping_rate( $ship[2] );
			} else {
				$item->set_method_title( $ship[1] );
				$item->set_total( $ship[0] );
			}
			$order->add_item( $item );
		}

		if ( 'vietqr' === $payment ) {
			$gateways = WC()->payment_gateways()->payment_gateways();
			$order->set_payment_method( $gateways['sangit_vietqr'] );
		} else {
			$order->set_payment_method( 'cod' );
			$order->set_payment_method_title( SANGIT_QO_CASH_TITLE );
		}
		$order->update_meta_data( '_sangit_need_install', $install ? 'yes' : 'no' );
		$order->update_meta_data( '_sangit_quick_order', 'yes' );
		$ref = isset( $_POST['page'] ) ? esc_url_raw( wp_unslash( $_POST['page'] ) ) : '';
		if ( $ref ) { $order->update_meta_data( '_sangit_quick_order_page', $ref ); }
		$order->set_customer_note( $install ? 'Cần lắp đặt: Có' : 'Cần lắp đặt: Không' );
		$order->set_customer_ip_address( $ip );
		$order->set_customer_user_agent( isset( $_SERVER['HTTP_USER_AGENT'] ) ? wc_get_user_agent() : '' );
		$order->calculate_totals();
		$order->save();

		$note = 'Đơn đặt nhanh (nút Mua ngay)' . ( $ref ? ' từ ' . $ref : '' ) . '. Cần lắp đặt: ' . ( $install ? 'CÓ' : 'không' ) . '.' . ( null === $ship[0] ? ' Chưa có phí giao cho tỉnh này — báo khách khi gọi xác nhận.' : '' );
		$order->add_order_note( $note );
		if ( 'vietqr' === $payment ) {
			$order->update_status( 'on-hold', 'Chờ xác nhận chuyển khoản VietQR.' );
		} else {
			$order->update_status( 'processing', 'Thu tiền mặt khi thợ đến giao/lắp.' );
		}
		wc_maybe_reduce_stock_levels( $order->get_id() );
		set_transient( $limit, $count + 1, HOUR_IN_SECONDS );
	} catch ( Exception $e ) {
		wp_send_json_error( array( 'message' => 'Chưa tạo được đơn. Vui lòng thử lại hoặc gọi 0978 445 547.' ), 500 );
	}

	wp_send_json_success( array(
		'redirect' => $order->get_checkout_order_received_url(),
		'orderId'  => $order->get_id(),
	) );
}
add_action( 'wp_ajax_sangit_qo_place', 'sangit_qo_ajax_place' );
add_action( 'wp_ajax_nopriv_sangit_qo_place', 'sangit_qo_ajax_place' );

/** Show "Cần lắp đặt" in admin order screen. */
add_action( 'woocommerce_admin_order_data_after_shipping_address', static function ( $order ) {
	$install = $order->get_meta( '_sangit_need_install' );
	if ( '' === $install ) { return; }
	echo '<p><strong>Cần lắp đặt:</strong> ' . ( 'yes' === $install ? '<span style="color:#b94b0c;font-weight:700">Có</span>' : 'Không' ) . '</p>';
} );

/** Order-received page: friendly note for cash orders. */
add_action( 'woocommerce_thankyou_cod', static function ( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( ! $order || 'yes' !== $order->get_meta( '_sangit_quick_order' ) ) { return; }
	echo '<section style="max-width:560px;margin:18px auto;padding:16px;border:1px solid #fed7aa;border-radius:16px;background:#fff7ed;text-align:center"><h2 style="margin:0 0 6px;font-size:20px">SangIT đã nhận đơn</h2><p style="margin:0;color:#7c2d12">Thợ sẽ gọi số ' . esc_html( $order->get_billing_phone() ) . ' để xác nhận lịch giao' . ( 'yes' === $order->get_meta( '_sangit_need_install' ) ? '/lắp đặt' : '' ) . '. Thanh toán tiền mặt khi thợ đến.</p></section>';
}, 5 );

/** Bottom sheet + script + styles. */
add_action( 'wp_footer', static function () {
	if ( is_admin() || ! function_exists( 'WC' ) || ( function_exists( 'is_checkout' ) && is_checkout() ) || ( function_exists( 'is_cart' ) && is_cart() ) ) {
		return;
	}
	$states  = WC()->countries->get_states( 'VN' );
	$options = '';
	foreach ( (array) $states as $code => $label ) {
		$options .= '<option value="' . esc_attr( $code ) . '"' . selected( 'DLK', $code, false ) . '>' . esc_html( $label ) . '</option>';
	}
	$vietqr = sangit_qo_vietqr_available();
	?>
<style id="sangit-qo-style">
ul.products li.product .sqd-buy-row{display:flex!important;align-items:stretch!important;gap:4px!important;margin:6px 0 0!important;width:auto!important;box-sizing:border-box!important}
html body ul.products li.product .sqd-buy-row a.button.sqd-cart-icon{flex:0 0 44px!important;width:44px!important;min-width:44px!important;max-width:44px!important;min-height:44px!important;height:44px!important;margin:0!important;padding:0!important;display:grid!important;place-items:center!important;border:1px solid #b94b0c!important;border-radius:var(--sg-card-button-radius,8px)!important;background:#fff!important;color:#b94b0c!important;box-shadow:none!important;font-size:0!important;line-height:0!important}
html body ul.products li.product .sqd-buy-row a.button.sqd-cart-icon::before,html body ul.products li.product .sqd-buy-row a.button.sqd-cart-icon::after{display:none!important;content:none!important}
html body ul.products li.product .sqd-buy-row a.button.sqd-cart-icon svg{width:20px;height:20px;display:block}
html body ul.products li.product .sqd-buy-row a.button.sqd-cart-icon.loading{opacity:.6}
html body ul.products li.product .sqd-buy-row a.button.sqd-cart-icon.added{background:#ecfdf5!important;border-color:#86efac!important;color:#047857!important}
ul.products li.product .sqd-buy-row a.added_to_cart{display:none!important}
html body ul.products li.product .sqd-buy-row .sqd-buy-now{flex:1 1 auto;min-width:0;min-height:44px;margin:0;padding:0 4px;border:1px solid #b94b0c;border-radius:var(--sg-card-button-radius,8px);background:#b94b0c;color:#fff;font:inherit;font-size:14px;font-weight:650;line-height:1.2;cursor:pointer;white-space:normal;overflow-wrap:normal;box-shadow:none}
html body ul.products li.product .sqd-buy-row .sqd-buy-now:active{transform:scale(.98)}
html body ul.products li.product .sqd-buy-row .sqd-buy-now:focus-visible,html body ul.products li.product .sqd-buy-row a.sqd-cart-icon:focus-visible{outline:2px solid #b94b0c;outline-offset:-2px}
#sangit-qo[hidden],#sangit-qo-toast[hidden]{display:none!important}
#sangit-qo{position:fixed;inset:0;z-index:2147482300;display:flex;align-items:flex-end;justify-content:center;background:rgba(6,24,42,.55)}
#sangit-qo .qo-card{width:min(520px,100%);max-height:92vh;max-height:92dvh;max-height:min(92dvh,100%);min-height:0;display:flex;flex-direction:column;overflow:hidden;box-sizing:border-box;background:#fff;border-radius:16px 16px 0 0;padding:0;box-shadow:0 -10px 40px rgba(6,24,42,.25);color:#142236;font-size:15px}
@media(min-width:700px){#sangit-qo{align-items:center}#sangit-qo .qo-card{border-radius:16px}}
#sangit-qo .qo-bar{flex:0 0 auto;display:flex;align-items:center;justify-content:space-between;padding:2px 12px;border-bottom:1px solid #e5e7eb;font-size:16px;line-height:1.25;font-weight:750}
#sangit-qo .qo-body{flex:1 1 auto;min-height:0;overflow:auto;overscroll-behavior:contain;-webkit-overflow-scrolling:touch;padding:8px 12px}
#sangit-qo .qo-head{display:flex;gap:8px;align-items:flex-start;margin-bottom:4px;padding-bottom:4px;border-bottom:1px solid #e5e7eb}
#sangit-qo .qo-head img{width:52px;height:52px;object-fit:contain;border-radius:8px;background:#f5f7fa;flex:0 0 52px}
#sangit-qo .qo-product{flex:1;min-width:0}
#sangit-qo .qo-head h2{margin:0;font-size:15px;line-height:1.25;font-weight:650;overflow-wrap:anywhere}
#sangit-qo .qo-product-row{display:flex;align-items:center;justify-content:space-between;gap:2px 6px;flex-wrap:wrap}
#sangit-qo .qo-price{color:#b94b0c;font-size:15px;line-height:1.25;font-weight:750;white-space:nowrap;font-variant-numeric:tabular-nums}
#sangit-qo .qo-x{display:grid;place-items:center;box-sizing:border-box;width:44px;height:44px;min-width:44px;min-height:44px;flex:0 0 44px;margin:0;padding:0;border:1px solid #dbe3ee;border-radius:10px;background:#eef2f6;color:#142236;font:inherit;font-size:22px;line-height:1;box-shadow:none;cursor:pointer}
#sangit-qo .qo-section{margin:4px 0 0;font-weight:750;font-size:15px;line-height:1.3}
#sangit-qo .qo-f{position:relative;display:block;margin:8px 0 0;font-weight:400;font-size:14px}
#sangit-qo .qo-f .qo-label{position:absolute;top:5px;left:11px;right:30px;color:#475569;font-size:12px;font-weight:600;line-height:1.15;pointer-events:none}
#sangit-qo .qo-f:focus-within .qo-label{color:#9a400a}
#sangit-qo .qo-f span.req{color:#b42318}
#sangit-qo input[type=text],#sangit-qo input[type=tel],#sangit-qo select,#sangit-qo textarea{display:block;width:100%;box-sizing:border-box;margin-top:3px;min-height:44px;padding:8px 10px;border:1px solid #cfd8e3;border-radius:8px;background:#fff;color:#142236;font:inherit;font-size:16px;line-height:1.25}
#sangit-qo .qo-f input[type=text],#sangit-qo .qo-f input[type=tel],#sangit-qo .qo-f select,#sangit-qo .qo-f textarea{margin-top:0;min-height:48px;padding:21px 10px 5px}
#sangit-qo .qo-f select{padding-right:30px}
#sangit-qo .qo-f textarea{min-height:64px;resize:vertical}
#sangit-qo .qo-f input::placeholder,#sangit-qo .qo-f textarea::placeholder{color:#64748b;opacity:1}
#sangit-qo .qo-f input:focus,#sangit-qo select:focus,#sangit-qo textarea:focus,#sangit-qo .qo-check input:focus-visible,#sangit-qo .qo-pay input:focus-visible,#sangit-qo button:focus-visible,#sangit-qo a:focus-visible{outline:3px solid rgba(255,106,34,.35);outline-offset:1px;border-color:#b94b0c}
#sangit-qo .qo-x:focus:not(:focus-visible){outline:none;box-shadow:none}
#sangit-qo .qo-x:focus-visible{outline:2px solid #9a400a;outline-offset:-2px;box-shadow:none}
#sangit-qo .qo-qty{display:flex;flex:0 0 auto;align-items:center;gap:0;border:1px solid #cfd8e3;border-radius:9px;background:#fff}
#sangit-qo .qo-qty button{display:grid;place-items:center;box-sizing:border-box;width:44px;height:44px;min-width:44px;min-height:44px;margin:0;padding:0;border:0;border-radius:8px;background:#fff;font:inherit;font-size:20px;line-height:1;font-weight:700;color:#142236;box-shadow:none;cursor:pointer}
#sangit-qo .qo-qty button:first-child{border-right:1px solid #dbe3ee;border-radius:8px 0 0 8px}
#sangit-qo .qo-qty button:last-child{border-left:1px solid #dbe3ee;border-radius:0 8px 8px 0}
#sangit-qo .qo-qty button:focus-visible{outline-offset:-2px}
#sangit-qo .qo-qty output{min-width:24px;text-align:center;font-weight:750;font-size:15px;line-height:1.25;font-variant-numeric:tabular-nums}
#sangit-qo .qo-check,#sangit-qo .qo-pay label{display:flex;gap:8px;align-items:center;min-height:44px;box-sizing:border-box;cursor:pointer;line-height:1.3}
#sangit-qo .qo-check{margin:2px 0 0;padding:0 2px}
#sangit-qo .qo-pay label{padding:5px 8px;border:1px solid #dbe3ee;border-radius:8px;font-size:14px;min-width:0}
#sangit-qo .qo-check input,#sangit-qo .qo-pay input{width:20px;height:20px;margin:0;flex:0 0 20px;accent-color:#b94b0c}
#sangit-qo .qo-pay label:has(input:checked){border-color:#b94b0c;background:#fff7ed}
#sangit-qo .qo-pay-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(130px,100%),1fr));gap:6px}
#sangit-qo .qo-pay small,#sangit-qo .qo-check small{display:none}
#sangit-qo .qo-pay-hint{margin:3px 0 0;color:#5b6b7c;font-size:12px;line-height:1.3}
#sangit-qo .qo-pay-hint[hidden],#sangit-qo .qo-err[hidden]{display:none}
#sangit-qo fieldset{border:0;margin:4px 0 0;padding:0;min-width:0}
#sangit-qo legend{font-weight:700;font-size:14px;padding:0 0 4px}
#sangit-qo .qo-sum{margin-top:6px;padding:6px 8px;border-radius:8px;background:#f5f7fa;display:grid;gap:2px;font-size:14px;line-height:1.4;font-variant-numeric:tabular-nums}
#sangit-qo .qo-sum div{display:flex;justify-content:space-between;gap:8px}
#sangit-qo .qo-footer{flex:0 0 auto;background:#fff;border-top:1px solid #e5e7eb;padding:8px 12px calc(8px + env(safe-area-inset-bottom))}
#sangit-qo .qo-actions{display:flex;align-items:center;gap:8px}
#sangit-qo .qo-total{flex:1;min-width:0;display:grid;gap:2px;line-height:1.2}
#sangit-qo .qo-total span:first-child{color:#5b6b7c;font-size:12px}
#sangit-qo .qo-total span:last-child{color:#b94b0c;font-size:clamp(16px,4.5vw,20px);font-weight:800;overflow-wrap:anywhere}
#sangit-qo .qo-err{margin:0 0 6px;padding:6px 8px;border-radius:8px;background:#fef3f2;color:#b42318;font-size:13px;max-height:70px;overflow:auto}
#sangit-qo .qo-submit{flex:1;min-width:0;min-height:48px;padding:8px;border:0;border-radius:10px;background:linear-gradient(135deg,#c65312,#aa3c07);color:#fff;font:inherit;font-size:16px;font-weight:800;line-height:1.25;cursor:pointer}
#sangit-qo .qo-submit[disabled]{opacity:.65;cursor:wait}
#sangit-qo .qo-note{margin:4px 0 0;text-align:center;color:#5b6b7c;font-size:12px;line-height:1.3}
#sangit-qo .qo-trap{position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden}
#sangit-qo-toast{position:fixed;left:50%;bottom:calc(84px + env(safe-area-inset-bottom));transform:translateX(-50%);z-index:2147482301;padding:10px 16px;border-radius:999px;background:#142236;color:#fff;font-size:14px;font-weight:700;box-shadow:0 8px 24px rgba(6,24,42,.3);white-space:nowrap}
#sangit-qo-toast a{color:#ffb98a;margin-left:8px}
html.sqd-qo-open,html.sqd-qo-open body{overflow:hidden}
@media(max-width:640px){#sangit-pwa-push-toggle{display:none!important}}
</style>
<div id="sangit-qo" role="dialog" aria-modal="true" aria-labelledby="sangit-qo-title" hidden>
	<form class="qo-card" novalidate>
		<div class="qo-bar"><span>Đặt hàng</span><button type="button" class="qo-x" aria-label="Đóng">×</button></div>
		<div class="qo-body">
		<div class="qo-head"><img alt="" src="data:image/gif;base64,R0lGODlhAQABAAAAACw=" width="64" height="64"><div class="qo-product"><h2 id="sangit-qo-title">Đặt mua nhanh</h2><div class="qo-product-row"><div class="qo-price"></div><div class="qo-qty" aria-label="Số lượng"><button type="button" data-qo-step="-1" aria-label="Giảm số lượng">−</button><output aria-live="polite">1</output><button type="button" data-qo-step="1" aria-label="Tăng số lượng">+</button></div></div></div></div>
		<p class="qo-section">Thông tin nhận hàng</p>
		<label class="qo-f"><span class="qo-label">Họ và tên <span class="req">*</span></span><input type="text" name="name" autocomplete="name" required maxlength="80" placeholder="Nhập họ tên"></label>
		<label class="qo-f"><span class="qo-label">Số điện thoại <span class="req">*</span></span><input type="tel" name="phone" autocomplete="tel" inputmode="tel" required maxlength="14" placeholder="VD: 0978 445 547"></label>
		<label class="qo-f"><span class="qo-label">Tỉnh/Thành phố <span class="req">*</span></span><select name="state" required><?php echo $options; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></select></label>
		<label class="qo-f"><span class="qo-label">Địa chỉ cụ thể <span class="req">*</span></span><textarea name="address" autocomplete="street-address" required maxlength="250" rows="2" placeholder="Số nhà, đường, xã/phường"></textarea></label>
		<label class="qo-check"><input type="checkbox" name="install" value="1"><span><strong>Cần lắp đặt</strong><small>Thợ SangIT gọi xác nhận lịch lắp tại nhà.</small></span></label>
		<fieldset class="qo-pay"><legend>Thanh toán</legend><div class="qo-pay-grid">
			<?php if ( $vietqr ) : ?><label><input type="radio" name="payment" value="vietqr" checked><span><strong>VietQR</strong></span></label><?php endif; ?>
			<label><input type="radio" name="payment" value="cash"<?php echo $vietqr ? '' : ' checked'; ?>><span><strong>Tiền mặt</strong></span></label>
		</div><p class="qo-pay-hint" aria-live="polite"></p></fieldset>
		<div class="qo-trap" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
		<div class="qo-sum"><div><span>Tạm tính</span><span data-qo="subtotal">—</span></div><div><span>Phí giao hàng</span><span data-qo="shipping">—</span></div></div>
		<p class="qo-note">SangIT gọi xác nhận trước khi giao. Hỗ trợ: <a href="tel:0978445547">0978 445 547</a></p>
		</div>
		<div class="qo-footer">
		<div class="qo-err" role="alert" hidden></div>
		<div class="qo-actions"><div class="qo-total"><span>Tổng cộng</span><span data-qo="total">—</span></div><button type="submit" class="qo-submit">Đặt hàng</button></div>
		</div>
	</form>
</div>
<div id="sangit-qo-toast" role="status" aria-live="polite" hidden></div>
<script id="sangit-qo-js" data-no-optimize="1" data-no-defer="1" data-no-minify="1">
(function(){
var AJAX=<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>,CART=<?php echo wp_json_encode( wc_get_cart_url() ); ?>;
var sheet,form,cur=null,qty=1,max=20,timer=0,req=0;
var opener=null;
function payHint(){var p=F('payment'),h=$('.qo-pay-hint',sheet);h.textContent=p.value==='vietqr'?'Mã QR hiện sau khi đặt hàng.':'Trả tiền mặt khi thợ đến giao/lắp.'}
function fitSheet(){if(!sheet||sheet.hidden||!window.visualViewport)return;var v=window.visualViewport;if(v.scale!==1){sheet.style.height='';sheet.style.top='';return}sheet.style.height=v.height+'px';sheet.style.top=v.offsetTop+'px'}
if(window.visualViewport){window.visualViewport.addEventListener('resize',fitSheet);window.visualViewport.addEventListener('scroll',fitSheet)}
function $(s,r){return (r||document).querySelector(s)}
function F(n){return form.elements[n]}
function track(ev,data){try{if(window.fbq&&window.sqdConsentOK&&sqdConsentOK('m'))fbq('track',ev,data||{})}catch(e){}}
function post(action,extra){var fd=new FormData(form);fd.append('action',action);fd.append('product_id',cur.id);fd.append('qty',String(qty));if(extra)for(var k in extra)fd.set(k,extra[k]);return fetch(AJAX,{method:'POST',credentials:'same-origin',body:fd}).then(function(r){return r.json().catch(function(){return {success:false,data:{message:'Lỗi kết nối. Vui lòng thử lại.'}}})})}
function money(n){try{return Number(n).toLocaleString('vi-VN')+' ₫'}catch(e){return n+' ₫'}}
function quote(){var my=++req;$('[data-qo="subtotal"]',sheet).textContent=money(cur.price*qty);$('[data-qo="shipping"]',sheet).textContent='Đang tính…';post('sangit_qo_quote').then(function(r){if(my!==req)return;if(r&&r.success){$('[data-qo="subtotal"]',sheet).textContent=r.data.subtotal;$('[data-qo="shipping"]',sheet).textContent=r.data.shipping;$('[data-qo="total"]',sheet).textContent=r.data.total}else{$('[data-qo="shipping"]',sheet).textContent='—';showErr(r&&r.data&&r.data.message)}}).catch(function(){})}
function showErr(m){var e=$('.qo-err',sheet);if(!m){e.hidden=true;return}e.textContent=m;e.hidden=false}
function setQty(n){qty=Math.max(1,Math.min(max,n));$('output',sheet).textContent=qty;clearTimeout(timer);timer=setTimeout(quote,250)}
function open(btn){sheet=document.getElementById('sangit-qo');if(!sheet)return false;form=$('form',sheet);cur={id:btn.getAttribute('data-sqd-buy'),name:btn.getAttribute('data-name'),price:parseFloat(btn.getAttribute('data-price'))||0,img:btn.getAttribute('data-img')};max=parseInt(btn.getAttribute('data-max'),10)||20;qty=1;$('output',sheet).textContent='1';$('#sangit-qo-title').textContent=cur.name;$('.qo-price',sheet).textContent=money(cur.price);var im=$('.qo-head img',sheet);im.src=cur.img;im.alt='';F('install').checked=btn.getAttribute('data-install')==='1';showErr('');$('[data-qo="total"]',sheet).textContent=money(cur.price);opener=btn;sheet.hidden=false;document.documentElement.classList.add('sqd-qo-open');$('.qo-body',sheet).scrollTop=0;payHint();fitSheet();$('.qo-x',sheet).focus({preventScroll:true});quote();track('InitiateCheckout',{content_ids:[cur.id],content_type:'product',value:cur.price,currency:'VND'});return true}
function close(){if(!sheet||sheet.hidden)return;sheet.hidden=true;sheet.style.height='';sheet.style.top='';document.documentElement.classList.remove('sqd-qo-open');if(opener&&opener.isConnected)opener.focus({preventScroll:true})}
window.addEventListener('click',function(e){var b=e.target.closest&&e.target.closest('[data-sqd-buy]');if(b){e.preventDefault();e.stopImmediatePropagation();open(b);return}if(!sheet||sheet.hidden)return;if(e.target===sheet||e.target.closest('.qo-x')){close();return}var s=e.target.closest('[data-qo-step]');if(s){e.preventDefault();setQty(qty+parseInt(s.getAttribute('data-qo-step'),10))}},true);
document.addEventListener('keydown',function(e){
    if(e.key==='Escape'){close();return}
    if(e.key!=='Tab'||e.defaultPrevented||e.ctrlKey||e.altKey||e.metaKey||!sheet||sheet.hidden)return;
    var controls=Array.prototype.filter.call(form.querySelectorAll('a[href],button,input,select,textarea,[tabindex]'),function(el){
        return el.tabIndex>=0&&!el.matches(':disabled,input[type="hidden"]')&&!el.closest('[hidden],[inert],[aria-hidden="true"]')&&el.getClientRects().length>0&&window.getComputedStyle(el).visibility==='visible';
    });
    if(!controls.length)return;
    var first=controls[0],last=controls[controls.length-1],active=document.activeElement;
    if(controls.indexOf(active)===-1||(e.shiftKey&&active===first)||(!e.shiftKey&&active===last)){
        e.preventDefault();
        (e.shiftKey?last:first).focus();
    }
});
document.addEventListener('change',function(e){if(!sheet||sheet.hidden||!e.target||!form.contains(e.target))return;if(e.target.name==='state')quote();if(e.target.name==='payment')payHint()});
document.addEventListener('submit',function(e){if(!sheet||e.target!==form)return;e.preventDefault();var name=F('name').value.trim(),phone=F('phone').value.replace(/[^0-9+]/g,'').replace(/^\+?84/,'0'),addr=F('address').value.trim(),m=[];if(name.length<2)m.push('Vui lòng nhập họ tên.');if(!/^0[0-9]{9}$/.test(phone))m.push('Số điện thoại chưa đúng (10 số, bắt đầu bằng 0).');if(!F('state').value)m.push('Vui lòng chọn tỉnh/thành phố.');if(addr.length<5)m.push('Vui lòng nhập địa chỉ cụ thể.');if(m.length){showErr(m.join(' '));return}showErr('');var btn=$('.qo-submit',sheet);btn.disabled=true;btn.textContent='Đang đặt hàng…';post('sangit_qo_place',{phone:phone,page:location.href.split('#')[0],install:F('install').checked?'1':''}).then(function(r){if(r&&r.success&&r.data&&r.data.redirect){track('Lead',{content_ids:[cur.id],value:cur.price*qty,currency:'VND'});location.href=r.data.redirect;return}btn.disabled=false;btn.textContent='Đặt hàng';showErr((r&&r.data&&r.data.message)||'Chưa đặt được. Vui lòng thử lại.')}).catch(function(){btn.disabled=false;btn.textContent='Đặt hàng';showErr('Lỗi kết nối. Vui lòng thử lại hoặc gọi 0978 445 547.')})},true);
function toast(html){var t=document.getElementById('sangit-qo-toast');if(!t)return;t.innerHTML=html;t.hidden=false;clearTimeout(t._h);t._h=setTimeout(function(){t.hidden=true},3200)}
function bump(){var c=document.querySelector('.sangit-global-header-cart__count');if(c){c.textContent=String(Math.min(99,(parseInt(c.textContent,10)||0)+1))}else{var a=document.querySelector('.sangit-global-header-cart');if(a){var s=document.createElement('span');s.className='sangit-global-header-cart__count';s.textContent='1';a.appendChild(s)}}}
(function hook(n){if(window.jQuery){jQuery(document.body).on('added_to_cart',function(ev,frag,hash,$b){toast('Đã thêm vào giỏ <a href="'+CART+'">Xem giỏ</a>');bump();try{var b=$b&&$b[0];track('AddToCart',{content_ids:[b?b.getAttribute('data-product_id'):''],content_type:'product',currency:'VND'})}catch(e){}});return}if(n<120)setTimeout(function(){hook(n+1)},500)})(0);
})();
</script>
	<?php
}, 40 );
