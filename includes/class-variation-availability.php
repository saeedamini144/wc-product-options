<?php
namespace WCPO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Compact option availability for products above WooCommerce's AJAX threshold. */
class Variation_Availability {
	public static function init() {
		add_action( 'wc_ajax_wcpo_available_options', array( __CLASS__, 'respond' ) );
	}

	public static function respond() {
		// Public, read-only catalog data. No user/session state is changed.
		$id = isset( $_POST['product_id'] ) && is_scalar( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$product = wc_get_product( $id );
		if ( ! $product || ! $product->is_type( 'variable' ) || 'publish' !== $product->get_status() || post_password_required( $id ) ) {
			wp_send_json_error( array(), 404 );
			return;
		}
		$selected = array();
		foreach ( isset( $_POST['attributes'] ) && is_array( $_POST['attributes'] ) ? $_POST['attributes'] : array() as $key => $value ) {
			if ( is_string( $value ) ) { $selected[ $key ] = Purchase::clean_attribute( $key, $value ); }
		}
		wp_send_json_success( self::options( $product, $selected, true ) );
	}

	/**
	 * Purchasable variation rows from get_available_variations() array data, so the
	 * renderer can reuse what it already loaded instead of reading every variation again.
	 */
	public static function rows( array $variations ) {
		$rows = array();
		foreach ( $variations as $variation ) {
			if ( empty( $variation['variation_is_active'] ) || empty( $variation['variation_is_visible'] ) || empty( $variation['is_purchasable'] ) ) {
				continue;
			}
			$rows[] = array( 'attributes' => (array) $variation['attributes'], 'in_stock' => ! empty( $variation['is_in_stock'] ) );
		}
		return $rows;
	}

	public static function options( $product, array $selected, $details = false, $rows = null ) {
		$values = array();
		$chosen = array();
		foreach ( $product->get_variation_attributes() as $name => $options ) {
			$key = 'attribute_' . sanitize_title( $name );
			$values[ $key ] = array_map( 'strval', $options );
			$chosen[ $key ] = isset( $selected[ $key ] ) && is_string( $selected[ $key ] ) ? $selected[ $key ] : '';
		}
		$available = array_fill_keys( array_keys( $values ), array() );
		$matching = $available;
		if ( null === $rows ) {
			$rows = array();
			// Object mode avoids preparing images, prices and HTML for every variation.
			foreach ( $product->get_available_variations( 'objects' ) as $variation ) {
				if ( ! $variation->variation_is_active() || ! $variation->is_purchasable() || ! $variation->variation_is_visible() ) {
					continue;
				}
				$rows[] = array( 'attributes' => $variation->get_variation_attributes(), 'in_stock' => $variation->is_in_stock() );
			}
		}
		foreach ( $rows as $row ) {
			$attributes = $row['attributes'];
			foreach ( $values as $key => $options ) {
				foreach ( $chosen as $other => $value ) {
					if ( $other !== $key && '' !== $value && isset( $attributes[ $other ] ) && '' !== (string) $attributes[ $other ] && (string) $attributes[ $other ] !== $value ) {
						continue 2;
					}
				}
				$matches = isset( $attributes[ $key ] ) && '' !== $attributes[ $key ] ? array( (string) $attributes[ $key ] ) : $options;
				$matching[ $key ] = array_values( array_unique( array_merge( $matching[ $key ], $matches ) ) );
				if ( $row['in_stock'] ) { $available[ $key ] = array_values( array_unique( array_merge( $available[ $key ], $matches ) ) ); }
			}
		}
		return $details ? array( 'available' => $available, 'matching' => $matching ) : $available;
	}
}
