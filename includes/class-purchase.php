<?php
namespace WCPO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Use WooCommerce's normal validation/cart handler, then redirect only on success. */
class Purchase {
	public static function init() {
		add_filter( 'woocommerce_add_to_cart_redirect', array( __CLASS__, 'redirect' ), 20, 2 );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate' ), 20, 6 );
		add_action( 'wc_ajax_wcpo_quote', array( __CLASS__, 'quote' ) );
		add_action( 'wc_ajax_wcpo_add_to_cart', array( __CLASS__, 'add_to_cart' ) );
	}

	public static function config( array $settings ) {
		return array( 'min' => max( 1, (int) ( $settings['qty_min'] ?? 1 ) ), 'max' => max( 0, (int) ( $settings['qty_max'] ?? 0 ) ), 'step' => max( 1, (int) ( $settings['qty_step'] ?? 1 ) ) );
	}
	public static function signed_rules( $id, array $settings ) {
		$payload = base64_encode( wp_json_encode( array_merge( self::config( $settings ), array( 'product' => $id ) ) ) );
		return array( $payload, hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) ) );
	}
	public static function rules( $id ) {
		if ( ! isset( $_POST['wcpo_rules'], $_POST['wcpo_rules_signature'] ) || ! is_string( $_POST['wcpo_rules'] ) || ! is_string( $_POST['wcpo_rules_signature'] ) ) { return false; }
		$payload = wp_unslash( $_POST['wcpo_rules'] );
		if ( strlen( $payload ) > 1024 || ! hash_equals( hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) ), wp_unslash( $_POST['wcpo_rules_signature'] ) ) ) { return false; }
		$data = json_decode( base64_decode( $payload, true ), true );
		return is_array( $data ) && isset( $data['product'], $data['min'], $data['max'], $data['step'] ) && (int) $data['product'] === (int) $id ? $data : false;
	}
	public static function limits( $product, array $rules ) {
		$min = max( (int) $rules['min'], method_exists( $product, 'get_min_purchase_quantity' ) ? (int) $product->get_min_purchase_quantity() : 1 );
		$max = (int) $rules['max'];
		$stock_max = (int) $product->get_max_purchase_quantity();
		if ( $stock_max >= 0 ) { $max = $max > 0 ? min( $max, $stock_max ) : $stock_max; }
		if ( $product->is_sold_individually() ) { return array( 1, 1, 1 ); }
		return array( $min, $max, max( 1, (int) $rules['step'] ) );
	}
	public static function quantity_error( $product, $quantity, array $rules ) {
		list( $min, $max, $step ) = self::limits( $product, $rules );
		if ( ! is_numeric( $quantity ) || ! is_finite( (float) $quantity ) || (float) $quantity !== (float) (int) $quantity || (int) $quantity < $min || ( $max > 0 && (int) $quantity > $max ) || ( (int) $quantity - $min ) % $step !== 0 || ( 0 === $max && 0 === (int) $product->get_max_purchase_quantity() ) ) {
			return __( 'The selected quantity does not match the allowed minimum, maximum or step.', 'wcpo' );
		}
		return '';
	}
	public static function validate( $passed, $id, $quantity, $variation_id = 0, $attributes = array(), $cart_data = array() ) {
		if ( ! isset( $_POST['wcpo_form'] ) && ! isset( $_POST['wcpo_rules'] ) ) { return $passed; }
		$rules = self::rules( $id );
		$product = wc_get_product( $variation_id ? $variation_id : $id );
		$error = ! $rules || ! $product ? __( 'The purchase form data is invalid. Please refresh the page.', 'wcpo' ) : self::quantity_error( $product, $quantity, $rules );
		if ( $error ) { wc_add_notice( $error, 'error' ); return false; }
		return $passed;
	}
	private static function posted_id( $name ) {
		return isset( $_POST[ $name ] ) && is_scalar( $_POST[ $name ] ) ? absint( $_POST[ $name ] ) : 0;
	}
	public static function public_product( $id ) {
		$product = wc_get_product( $id );
		return $product && 'publish' === $product->get_status() && ! post_password_required( $id ) && in_array( $product->get_type(), array( 'simple', 'variable' ), true ) ? $product : false;
	}
	/** Non-Latin term slugs are percent-encoded; wc_clean() would strip them to an empty string. */
	public static function clean_attribute( $key, $value ) {
		return taxonomy_exists( urldecode( preg_replace( '/^attribute_/', '', $key ) ) ) ? sanitize_title( wp_unslash( $value ) ) : wc_clean( wp_unslash( $value ) );
	}
	private static function attributes() {
		$attributes = array();
		foreach ( $_POST as $key => $value ) {
			if ( 0 === strpos( $key, 'attribute_' ) && is_string( $value ) ) { $attributes[ sanitize_title( $key ) ] = self::clean_attribute( $key, $value ); }
		}
		return $attributes;
	}
	public static function selected_product( $parent, $variation_id, array $attributes ) {
		if ( ! $parent->is_type( 'variable' ) ) { return $variation_id ? false : $parent; }
		$variation = wc_get_product( $variation_id );
		if ( ! $variation || ! $variation->is_type( 'variation' ) || $variation->get_parent_id() !== $parent->get_id() || 'publish' !== $variation->get_status() ) { return false; }
		foreach ( $parent->get_variation_attributes() as $name => $values ) {
			$key = 'attribute_' . sanitize_title( $name );
			$value = $attributes[ $key ] ?? '';
			if ( '' === $value || ! in_array( $value, array_map( 'strval', $values ), true ) ) { return false; }
			$actual = $variation->get_variation_attributes()[ $key ] ?? '';
			if ( '' !== $actual && $actual !== $value ) { return false; }
		}
		return $variation;
	}
	public static function price( $product, $quantity ) {
		return array( 'unit_html' => wp_kses_post( wc_price( wc_get_price_to_display( $product ) ) . $product->get_price_suffix() ), 'total_html' => wp_kses_post( wc_price( wc_get_price_to_display( $product, array( 'qty' => $quantity ) ) ) ) );
	}
	public static function quote() {
		$parent = self::public_product( self::posted_id( 'product_id' ) );
		$product = $parent ? self::selected_product( $parent, self::posted_id( 'variation_id' ), self::attributes() ) : false;
		$quantity = isset( $_POST['quantity'] ) && is_scalar( $_POST['quantity'] ) ? $_POST['quantity'] : 0;
		$rules = self::rules( $parent ? $parent->get_id() : 0 );
		if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() || ! $rules || self::quantity_error( $product, $quantity, $rules ) ) { wp_send_json_error( array( 'message' => __( 'Please select valid attributes and quantity first.', 'wcpo' ) ), 400 ); return; }
		wp_send_json_success( self::price( $product, (int) $quantity ) );
	}
	private static function fragments() {
		ob_start();
		woocommerce_mini_cart();
		$html = ob_get_clean();
		return apply_filters( 'woocommerce_add_to_cart_fragments', array( 'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $html . '</div>' ) );
	}
	public static function add_to_cart() {
		$id = self::posted_id( 'product_id' );
		$parent = self::public_product( $id );
		$nonce = isset( $_POST['wcpo_purchase_nonce'] ) && is_string( $_POST['wcpo_purchase_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['wcpo_purchase_nonce'] ) ) : '';
		if ( ! $parent || ! wp_verify_nonce( $nonce, 'wcpo_purchase_' . $id ) || ! WC()->cart || ! self::rules( $id ) ) { wp_send_json_error( array( 'message' => __( 'The purchase form has expired or is invalid. Please refresh the page.', 'wcpo' ) ), 403 ); return; }
		$request_id = isset( $_POST['wcpo_request_id'] ) && is_string( $_POST['wcpo_request_id'] ) ? wp_unslash( $_POST['wcpo_request_id'] ) : '';
		if ( ! preg_match( '/^[a-zA-Z0-9-]{16,80}$/D', $request_id ) ) { wp_send_json_error( array( 'message' => __( 'Invalid request ID.', 'wcpo' ) ), 400 ); return; }
		WC()->session->set_customer_session_cookie( true );
		$key = 'wcpo_buy_' . hash( 'sha256', WC()->session->get_customer_id() . ':' . $request_id );
		$completed = get_transient( $key );
		if ( is_array( $completed ) ) { $completed['fragments'] = self::fragments(); $completed['cart_hash'] = WC()->cart->get_cart_hash(); wp_send_json_success( $completed ); return; }
		$lock = $key . '_lock';
		if ( ! add_option( $lock, time() + 120, '', false ) ) {
			if ( (int) get_option( $lock ) < time() ) { delete_option( $lock ); }
			if ( ! add_option( $lock, time() + 120, '', false ) ) { wp_send_json_error( array( 'message' => __( 'A previous request is still being processed.', 'wcpo' ) ), 409 ); return; }
		}
		$response = null;
		try {
			$variation_id = self::posted_id( 'variation_id' );
			$attributes = self::attributes();
			$product = self::selected_product( $parent, $variation_id, $attributes );
			$quantity = isset( $_POST['quantity'] ) && is_scalar( $_POST['quantity'] ) ? $_POST['quantity'] : 0;
			if ( ! $product || ! self::validate( true, $id, $quantity, $variation_id ) ) { throw new \Exception( __( 'The selected attributes or quantity are invalid.', 'wcpo' ) ); }
			$quantity = (int) $quantity;
			$valid = $variation_id ? apply_filters( 'woocommerce_add_to_cart_validation', true, $id, $quantity, $variation_id, $attributes ) : apply_filters( 'woocommerce_add_to_cart_validation', true, $id, $quantity );
			if ( ! $valid || ! WC()->cart->add_to_cart( $id, $quantity, $variation_id, $attributes ) ) { throw new \Exception( __( 'The product could not be added to the cart.', 'wcpo' ) ); }
			do_action( 'woocommerce_ajax_added_to_cart', $id );
			$redirect = self::redirect( '', $parent );
			if ( ! $redirect && 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ) ) { $redirect = wc_get_cart_url(); }
			$response = array( 'message' => __( 'Product added to cart.', 'wcpo' ), 'redirect' => $redirect, 'cart_hash' => WC()->cart->get_cart_hash(), 'fragments' => self::fragments() );
			set_transient( $key, $response, 600 );
		} catch ( \Exception $exception ) {
			wc_add_notice( $exception->getMessage(), 'error' );
			$response = array( 'message' => __( 'The purchase failed; please review the items below.', 'wcpo' ), 'notices' => wp_kses_post( wc_print_notices( true ) ) );
		} finally { delete_option( $lock ); }
		if ( isset( $response['cart_hash'] ) ) { wp_send_json_success( $response ); } else { wp_send_json_error( $response, 400 ); }
	}

	public static function redirect( $url, $product = null ) {
		if ( ! $product instanceof \WC_Product || ! isset( $_POST['wcpo_quick_buy'], $_POST['wcpo_purchase_nonce'] ) ) {
			return $url;
		}
		if ( ! is_scalar( $_POST['wcpo_quick_buy'] ) || ! is_string( $_POST['wcpo_purchase_nonce'] ) || absint( $_POST['wcpo_quick_buy'] ) !== $product->get_id() ) {
			return $url;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wcpo_purchase_nonce'] ) ), 'wcpo_purchase_' . $product->get_id() ) ) {
			return $url;
		}
		$destination = isset( $_POST['wcpo_quick_buy_url'] ) && is_string( $_POST['wcpo_quick_buy_url'] ) ? esc_url_raw( wp_unslash( $_POST['wcpo_quick_buy_url'] ) ) : '';
		return wp_validate_redirect( $destination ? $destination : wc_get_checkout_url(), wc_get_checkout_url() );
	}
}
