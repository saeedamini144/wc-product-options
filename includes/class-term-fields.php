<?php
namespace WCPO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds color, image, SVG and icon fields to every product attribute term.
 */
class Term_Fields {

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register_hooks' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function register_hooks() {
		if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
			return;
		}

		foreach ( wc_get_attribute_taxonomies() as $attribute ) {
			$taxonomy = wc_attribute_taxonomy_name( $attribute->attribute_name );

			add_action( $taxonomy . '_add_form_fields', array( __CLASS__, 'add_fields' ) );
			add_action( $taxonomy . '_edit_form_fields', array( __CLASS__, 'edit_fields' ), 10, 2 );
			add_action( 'created_' . $taxonomy, array( __CLASS__, 'save' ) );
			add_action( 'edited_' . $taxonomy, array( __CLASS__, 'save' ) );
		}
	}

	public static function enqueue() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || empty( $screen->taxonomy ) || 0 !== strpos( $screen->taxonomy, 'pa_' ) ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
		wp_enqueue_style( 'wcpo-admin', WCPO_URL . 'assets/css/admin.css', array( 'wp-color-picker' ), WCPO_VERSION );
		wp_enqueue_script( 'wcpo-admin', WCPO_URL . 'assets/js/admin.js', array( 'jquery', 'wp-color-picker' ), WCPO_VERSION, true );
		wp_localize_script(
			'wcpo-admin',
			'wcpoAdminI18n',
			array(
				'title'  => __( 'Select file', 'wcpo' ),
				'button' => __( 'Use this file', 'wcpo' ),
			)
		);
	}

	/** Escaped help text for the icon class field. */
	private static function icon_help() {
		/* translators: %s: example icon class wrapped in a code tag. */
		return sprintf( esc_html__( 'Icon class (e.g. %s); used by the "Icon" display type.', 'wcpo' ), '<code>fas fa-star</code>' );
	}

	public static function add_fields() {
		wp_nonce_field( 'wcpo_term_meta', 'wcpo_term_meta_nonce' );

		echo '<div class="form-field wcpo-term-field"><label for="wcpo_color">' . esc_html__( 'Color', 'wcpo' ) . '</label>';
		self::color_input( '' );
		echo '<p>' . esc_html__( 'Color code for this term; used by the "Color" display type.', 'wcpo' ) . '</p></div>';

		echo '<div class="form-field wcpo-term-field"><label>' . esc_html__( 'Image', 'wcpo' ) . '</label>';
		self::media_input( 'wcpo_image', 0, 'image' );
		echo '<p>' . esc_html__( 'Thumbnail for this term; used by the "Image" display type.', 'wcpo' ) . '</p></div>';

		echo '<div class="form-field wcpo-term-field"><label>' . esc_html__( 'SVG file', 'wcpo' ) . '</label>';
		self::media_input( 'wcpo_svg', 0, 'svg' );
		echo '<p>' . esc_html__( 'SVG file for this term; used by the "SVG file" display type.', 'wcpo' ) . '</p></div>';

		echo '<div class="form-field wcpo-term-field"><label for="wcpo_icon">' . esc_html__( 'Icon', 'wcpo' ) . '</label>';
		echo '<input type="text" name="wcpo_icon" id="wcpo_icon" value="" placeholder="fas fa-star">';
		echo '<p>' . self::icon_help() . '</p></div>';
	}

	public static function edit_fields( $term ) {
		$color = (string) get_term_meta( $term->term_id, 'wcpo_color', true );
		$image = (int) get_term_meta( $term->term_id, 'wcpo_image', true );
		$svg   = (int) get_term_meta( $term->term_id, 'wcpo_svg', true );
		$icon  = (string) get_term_meta( $term->term_id, 'wcpo_icon', true );

		wp_nonce_field( 'wcpo_term_meta', 'wcpo_term_meta_nonce' );
		?>
		<tr class="form-field wcpo-term-field">
			<th scope="row"><label for="wcpo_color"><?php esc_html_e( 'Color', 'wcpo' ); ?></label></th>
			<td>
				<?php self::color_input( $color ); ?>
				<p class="description"><?php esc_html_e( 'Color code for this term; used by the "Color" display type.', 'wcpo' ); ?></p>
			</td>
		</tr>
		<tr class="form-field wcpo-term-field">
			<th scope="row"><label><?php esc_html_e( 'Image', 'wcpo' ); ?></label></th>
			<td>
				<?php self::media_input( 'wcpo_image', $image, 'image' ); ?>
				<p class="description"><?php esc_html_e( 'Thumbnail for this term; used by the "Image" display type.', 'wcpo' ); ?></p>
			</td>
		</tr>
		<tr class="form-field wcpo-term-field">
			<th scope="row"><label><?php esc_html_e( 'SVG file', 'wcpo' ); ?></label></th>
			<td>
				<?php self::media_input( 'wcpo_svg', $svg, 'svg' ); ?>
				<p class="description"><?php esc_html_e( 'SVG file for this term; used by the "SVG file" display type.', 'wcpo' ); ?></p>
			</td>
		</tr>
		<tr class="form-field wcpo-term-field">
			<th scope="row"><label for="wcpo_icon"><?php esc_html_e( 'Icon', 'wcpo' ); ?></label></th>
			<td>
				<input type="text" name="wcpo_icon" id="wcpo_icon" value="<?php echo esc_attr( $icon ); ?>" placeholder="fas fa-star">
				<p class="description"><?php echo self::icon_help(); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
			</td>
		</tr>
		<?php
	}

	private static function color_input( $value ) {
		echo '<input type="text" class="wcpo-color-field" name="wcpo_color" id="wcpo_color" value="' . esc_attr( $value ) . '" data-default-color="">';
	}

	private static function media_input( $name, $value, $type ) {
		$value = absint( $value );
		$url   = '';

		if ( $value ) {
			$url = 'svg' === $type ? wp_get_attachment_url( $value ) : wp_get_attachment_image_url( $value, 'thumbnail' );
		}
		?>
		<div class="wcpo-media-field" data-type="<?php echo esc_attr( $type ); ?>">
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ? $value : '' ); ?>">
			<div class="wcpo-media-preview">
				<?php if ( $url ) : ?>
					<img src="<?php echo esc_url( $url ); ?>" alt="">
				<?php endif; ?>
			</div>
			<button type="button" class="button wcpo-media-select"><?php esc_html_e( 'Select file', 'wcpo' ); ?></button>
			<button type="button" class="button-link wcpo-media-remove"<?php echo $url ? '' : ' style="display:none"'; ?>><?php esc_html_e( 'Remove', 'wcpo' ); ?></button>
		</div>
		<?php
	}

	public static function save( $term_id ) {
		if ( ! isset( $_POST['wcpo_term_meta_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['wcpo_term_meta_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'wcpo_term_meta' ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_product_terms' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$color = isset( $_POST['wcpo_color'] ) ? sanitize_hex_color( wp_unslash( $_POST['wcpo_color'] ) ) : '';
		update_term_meta( $term_id, 'wcpo_color', $color ? $color : '' );

		$icon = isset( $_POST['wcpo_icon'] ) ? sanitize_text_field( wp_unslash( $_POST['wcpo_icon'] ) ) : '';
		update_term_meta( $term_id, 'wcpo_icon', $icon );

		foreach ( array( 'wcpo_image', 'wcpo_svg' ) as $key ) {
			$attachment_id = isset( $_POST[ $key ] ) ? absint( $_POST[ $key ] ) : 0;

			if ( $attachment_id ) {
				update_term_meta( $term_id, $key, $attachment_id );
			} else {
				delete_term_meta( $term_id, $key );
			}
		}
	}
}
