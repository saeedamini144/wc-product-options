<?php
/**
 * Plugin Name:       WooCommerce Product Options (Elementor)
 * Plugin URI:        https://github.com/saeedamini144/-WooCommerce-Product-Options-Elementor-
 * Description:       Displays WooCommerce variable product attributes (color, number, icon, image and SVG) with a quantity selector, add to cart button, quick buy and a dedicated Elementor widget with full style controls.
 * Version:           1.2.2
 * Author: Saeed Amini
 * Author URI: https://github.com/saeedamini144
 * Text Domain:       wcpo
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   11.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WCPO_VERSION', '1.2.2' );
define( 'WCPO_PATH', plugin_dir_path( __FILE__ ) );
define( 'WCPO_URL', plugin_dir_url( __FILE__ ) );

/**
 * Whether WooCommerce is active on this site or network-wide.
 */
function wcpo_woocommerce_active() {
	if ( class_exists( 'WooCommerce' ) ) {
		return true;
	}
	$plugin = 'woocommerce/woocommerce.php';
	if ( in_array( $plugin, (array) get_option( 'active_plugins', array() ), true ) ) {
		return true;
	}
	return is_multisite() && isset( get_site_option( 'active_sitewide_plugins', array() )[ $plugin ] );
}

/**
 * Refuse activation without WooCommerce (WordPress below 6.5 ignores the Requires Plugins header).
 */
function wcpo_activate() {
	if ( wcpo_woocommerce_active() ) {
		return;
	}
	wcpo_load_textdomain();
	deactivate_plugins( plugin_basename( __FILE__ ) );
	wp_die(
		esc_html__( 'WooCommerce Product Options requires WooCommerce. Install and activate WooCommerce first, then activate this plugin.', 'wcpo' ),
		esc_html__( 'Plugin activation failed', 'wcpo' ),
		array( 'back_link' => true )
	);
}
register_activation_hook( __FILE__, 'wcpo_activate' );

/**
 * Declare compatibility with WooCommerce features. Without this, WooCommerce lists the
 * plugin as incompatible. The plugin never reads or writes orders (HPOS), adds items with
 * WC()->cart and fires added_to_cart (Cart & Checkout blocks, Mini-Cart block), and adds
 * no fields to the product edit screen (product block editor).
 */
function wcpo_declare_wc_compatibility() {
	if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		return;
	}
	foreach ( array( 'custom_order_tables', 'cart_checkout_blocks', 'product_block_editor' ) as $feature ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( $feature, __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'wcpo_declare_wc_compatibility' );

/**
 * Load translations. English is the source language; languages/ ships Persian (fa_IR),
 * so every other site language shows English.
 */
function wcpo_load_textdomain() {
	load_plugin_textdomain( 'wcpo', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'wcpo_load_textdomain', 0 );

require_once WCPO_PATH . 'includes/class-term-fields.php';
require_once WCPO_PATH . 'includes/class-renderer.php';
require_once WCPO_PATH . 'includes/class-purchase.php';
require_once WCPO_PATH . 'includes/class-variation-availability.php';
require_once WCPO_PATH . 'includes/class-svg-uploads.php';
require_once WCPO_PATH . 'includes/class-attribute-display.php';
require_once WCPO_PATH . 'includes/class-product-search.php';
\WCPO\SVG_Uploads::init();

/**
 * Register front-end assets early so Elementor can enqueue them from the widget.
 */
function wcpo_register_assets() {
	wp_register_style( 'wcpo-frontend', WCPO_URL . 'assets/css/wcpo.css', array(), WCPO_VERSION );
	// Lets WordPress print the small stylesheet inline (wp_maybe_inline_styles) instead of a
	// separate render-blocking request, within the site's styles_inline_size_limit.
	wp_style_add_data( 'wcpo-frontend', 'path', WCPO_PATH . 'assets/css/wcpo.css' );
	wp_register_script( 'wcpo-frontend', WCPO_URL . 'assets/js/wcpo.js', array( 'jquery' ), WCPO_VERSION, true );
	wp_localize_script( 'wcpo-frontend', 'wcpoI18n', wcpo_frontend_strings() );
}
add_action( 'init', 'wcpo_register_assets' );

/**
 * Strings used by assets/js/wcpo.js.
 */
function wcpo_frontend_strings() {
	return array(
		'showLess'            => __( 'Show less', 'wcpo' ),
		'showMore'            => __( 'Show more', 'wcpo' ),
		/* translators: %s: number of matching options. */
		'optionsFound'        => __( '%s options found', 'wcpo' ),
		'noOptions'           => __( 'No options found', 'wcpo' ),
		'outOfStock'          => __( 'Out of stock', 'wcpo' ),
		'incompatible'        => __( 'Not available with the current selection', 'wcpo' ),
		/* translators: separator between an option name and the reason it is unavailable. */
		'separator'           => _x( '; ', 'option reason separator', 'wcpo' ),
		'checking'            => __( 'Checking option availability…', 'wcpo' ),
		'checkFailed'         => __( 'Availability check failed. Select an option again.', 'wcpo' ),
		'adding'              => __( 'Adding…', 'wcpo' ),
		'selectAttributesQty' => __( 'Select attributes and quantity', 'wcpo' ),
		'viewProduct'         => __( 'View product', 'wcpo' ),
		'selectAttributes'    => __( 'Select the attributes', 'wcpo' ),
		'selectedProduct'     => __( 'Selected product', 'wcpo' ),
		/* translators: %s: selected quantity. */
		'quantity'            => __( '%s pcs', 'wcpo' ),
		'calculating'         => __( 'Calculating…', 'wcpo' ),
		'calcFailed'          => __( 'Calculation failed', 'wcpo' ),
		'genericError'        => __( 'An error occurred. Please try again.', 'wcpo' ),
		'noResponse'          => __( 'No purchase response was received. Try again to check the same request.', 'wcpo' ),
	);
}

/**
 * Register the Elementor category and widget.
 */
function wcpo_init_elementor() {
	add_action( 'elementor/elements/categories_registered', 'wcpo_register_elementor_category' );
	add_action( 'elementor/widgets/register', 'wcpo_register_elementor_widget' );
	add_action( 'elementor/controls/register', array( '\WCPO\Product_Search', 'register_control' ) );
	add_action( 'elementor/editor/after_enqueue_scripts', array( '\WCPO\Product_Search', 'enqueue' ) );
}

function wcpo_register_elementor_category( $elements_manager ) {
	$elements_manager->add_category(
		'wcpo-elements',
		array(
			'title' => esc_html__( 'Product Options', 'wcpo' ),
			'icon'  => 'eicon-woocommerce',
		)
	);
}

function wcpo_register_elementor_widget( $widgets_manager ) {
	/*
	 * Elementor 4 loads its widget base class with the widgets manager, so the
	 * widget class file can only be required once this hook runs.
	 */
	if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
		if ( defined( 'ELEMENTOR_PATH' ) && is_readable( ELEMENTOR_PATH . 'includes/base/widget-base.php' ) ) {
			require_once ELEMENTOR_PATH . 'includes/base/widget-base.php';
		}
	}

	if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
		return;
	}

	require_once WCPO_PATH . 'includes/class-elementor-widget.php';

	$widgets_manager->register( new \WCPO\Elementor\Widget_Product_Options() );
}

/**
 * Boot the plugin once WooCommerce has loaded.
 */
function wcpo_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		// WooCommerce was removed after activation: switch this plugin off too.
		add_action( 'admin_init', 'wcpo_deactivate_without_woocommerce' );
		add_action( 'admin_notices', 'wcpo_notice_woocommerce' );
		add_action( 'network_admin_notices', 'wcpo_notice_woocommerce' );
		return;
	}

	\WCPO\Term_Fields::init();
	\WCPO\Purchase::init();
	\WCPO\Variation_Availability::init();
	\WCPO\Attribute_Display::init();
	\WCPO\Product_Search::init();

	if ( did_action( 'elementor/loaded' ) ) {
		wcpo_init_elementor();
	} else {
		add_action( 'elementor/loaded', 'wcpo_init_elementor' );
		add_action( 'admin_notices', 'wcpo_notice_elementor' );
	}
}
add_action( 'plugins_loaded', 'wcpo_boot', 20 );

function wcpo_deactivate_without_woocommerce() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	deactivate_plugins( plugin_basename( __FILE__ ) );
	unset( $_GET['activate'] ); // phpcs:ignore WordPress.Security.NonceVerification -- hides the "Plugin activated" notice.
}

function wcpo_notice_woocommerce() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>' . esc_html__( 'WooCommerce Product Options requires WooCommerce and has been deactivated. Install and activate WooCommerce, then activate this plugin again.', 'wcpo' ) . '</p></div>';
}

function wcpo_notice_elementor() {
	if ( did_action( 'elementor/loaded' ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'To use the Product Options widget, install and activate Elementor.', 'wcpo' ) . '</p></div>';
}

/**
 * Allow SVG uploads for shop managers (used by the SVG display type).
 */
function wcpo_allow_svg_uploads( $mimes ) {
	if ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) {
		$mimes['svg'] = 'image/svg+xml';
	}
	return $mimes;
}
add_filter( 'upload_mimes', 'wcpo_allow_svg_uploads' );

function wcpo_fix_svg_filetype( $data, $file, $filename, $mimes ) {
	if ( preg_match( '/\.svg$/i', $filename ) && ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) && \WCPO\SVG_Uploads::is_safe_file( $file ) ) {
		$data['ext']  = 'svg';
		$data['type'] = 'image/svg+xml';
	}
	return $data;
}
add_filter( 'wp_check_filetype_and_ext', 'wcpo_fix_svg_filetype', 10, 4 );
