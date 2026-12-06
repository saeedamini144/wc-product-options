<?php
namespace WCPO;
if ( ! defined( 'ABSPATH' ) ) { exit; }

class Product_Search {
	public static function init() { add_action( 'wp_ajax_wcpo_search_products', array( __CLASS__, 'respond' ) ); }
	public static function register_control( $manager ) {
		require_once WCPO_PATH . 'includes/class-product-search-control.php';
		$manager->register( new \WCPO\Elementor\Product_Search_Control() );
	}
	public static function enqueue() {
		wp_enqueue_script( 'wcpo-editor', WCPO_URL . 'assets/js/editor.js', array( 'jquery', 'elementor-editor' ), WCPO_VERSION, true );
		wp_localize_script( 'wcpo-editor', 'wcpoProductSearch', array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'wcpo_product_search' ), 'placeholder' => __( 'Search by product name or ID', 'wcpo' ) ) );
	}
	public static function respond() {
		if ( ! current_user_can( 'edit_products' ) && ! current_user_can( 'edit_posts' ) ) { wp_send_json_error( array(), 403 ); return; }
		check_ajax_referer( 'wcpo_product_search', 'nonce' );
		$id = isset( $_GET['id'] ) && is_scalar( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		if ( $id ) {
			$product = wc_get_product( $id );
			$rows = $product && 'publish' === $product->get_status() && in_array( $product->get_type(), array( 'simple', 'variable', 'grouped', 'external' ), true ) ? array( self::row( $product ) ) : array();
			wp_send_json( array( 'results' => $rows, 'pagination' => array( 'more' => false ) ) );
			return;
		}
		$term = isset( $_GET['q'] ) && is_string( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
		$page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? max( 1, absint( $_GET['page'] ) ) : 1;
		$query = new \WP_Query( array( 'post_type' => 'product', 'post_status' => 'publish', 's' => $term, 'posts_per_page' => 20, 'paged' => $page, 'orderby' => 'title', 'order' => 'ASC', 'fields' => 'ids', 'tax_query' => array( array( 'taxonomy' => 'product_type', 'field' => 'slug', 'terms' => array( 'simple', 'variable', 'grouped', 'external' ) ) ) ) );
		$rows = array();
		if ( 1 === $page && ctype_digit( $term ) ) {
			$exact = wc_get_product( absint( $term ) );
			if ( $exact && 'publish' === $exact->get_status() && in_array( $exact->get_type(), array( 'simple', 'variable', 'grouped', 'external' ), true ) ) { $rows[ $exact->get_id() ] = self::row( $exact ); }
		}
		foreach ( $query->posts as $product_id ) { $product = wc_get_product( $product_id ); if ( $product ) { $rows[ $product_id ] = self::row( $product ); } }
		wp_send_json( array( 'results' => array_values( $rows ), 'pagination' => array( 'more' => $page < $query->max_num_pages ) ) );
	}
	private static function row( $product ) { return array( 'id' => (string) $product->get_id(), 'text' => $product->get_name() . ' (#' . $product->get_id() . ')' ); }
}
