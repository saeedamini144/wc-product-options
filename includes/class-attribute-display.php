<?php
namespace WCPO;
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Global attribute preference; the widget can override this for custom attributes too. */
class Attribute_Display {
	public static function init() {
		add_action( 'woocommerce_after_add_attribute_fields', array( __CLASS__, 'add_field' ) );
		add_action( 'woocommerce_after_edit_attribute_fields', array( __CLASS__, 'edit_field' ) );
		add_action( 'woocommerce_attribute_added', array( __CLASS__, 'save' ) );
		add_action( 'woocommerce_attribute_updated', array( __CLASS__, 'save' ) );
		add_action( 'woocommerce_attribute_deleted', array( __CLASS__, 'delete' ) );
	}
	public static function types() {
		return array( 'auto' => __( 'Auto', 'wcpo' ), 'color' => __( 'Color', 'wcpo' ), 'image' => __( 'Image', 'wcpo' ), 'svg' => 'SVG', 'icon' => __( 'Icon', 'wcpo' ), 'text' => __( 'Text button', 'wcpo' ), 'number' => __( 'Number button', 'wcpo' ), 'select' => __( 'Dropdown', 'wcpo' ) );
	}
	private static function field( $id = 0 ) {
		wp_nonce_field( 'wcpo_attribute_display', 'wcpo_display_nonce' );
		$value = get_option( 'wcpo_attribute_display_' . $id, 'auto' );
		echo '<select name="wcpo_display_type" id="wcpo_display_type">';
		foreach ( self::types() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $value, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'How this attribute is displayed in the Product Options widget; the widget setting takes priority over this value.', 'wcpo' ) . '</p>';
	}
	public static function add_field() {
		echo '<div class="form-field"><label for="wcpo_display_type">' . esc_html__( 'Display in Product Options widget', 'wcpo' ) . '</label>';
		self::field();
		echo '</div>';
	}
	public static function edit_field() {
		$id = isset( $_GET['edit'] ) && is_scalar( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		echo '<tr class="form-field"><th><label for="wcpo_display_type">' . esc_html__( 'Display in Product Options widget', 'wcpo' ) . '</label></th><td>';
		self::field( $id );
		echo '</td></tr>';
	}
	public static function save( $id ) {
		if ( ! current_user_can( 'manage_product_terms' ) || ! isset( $_POST['wcpo_display_nonce'], $_POST['wcpo_display_type'] ) || ! is_string( $_POST['wcpo_display_nonce'] ) || ! is_string( $_POST['wcpo_display_type'] ) ) { return; }
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wcpo_display_nonce'] ) ), 'wcpo_attribute_display' ) ) { return; }
		$type = sanitize_key( wp_unslash( $_POST['wcpo_display_type'] ) );
		if ( isset( self::types()[ $type ] ) ) { update_option( 'wcpo_attribute_display_' . absint( $id ), $type, false ); }
	}
	public static function delete( $id ) { delete_option( 'wcpo_attribute_display_' . absint( $id ) ); }
	public static function resolve( $name, $taxonomy, array $settings ) {
		foreach ( ( $settings['attribute_displays'] ?? array() ) as $override ) {
			if ( ! is_array( $override ) || empty( $override['attribute_name'] ) ) { continue; }
			$key = preg_replace( '/^attribute_/', '', trim( $override['attribute_name'] ) );
			if ( sanitize_title( $key ) === sanitize_title( $name ) && isset( self::types()[ $override['display_type'] ?? '' ] ) ) { return $override['display_type']; }
		}
		$id = $taxonomy ? wc_attribute_taxonomy_id_by_name( $taxonomy ) : 0;
		$type = $id ? get_option( 'wcpo_attribute_display_' . $id, 'auto' ) : 'auto';
		return isset( self::types()[ $type ] ) ? $type : 'auto';
	}
}
