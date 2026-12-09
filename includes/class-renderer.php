<?php
namespace WCPO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the product options markup (variation pills, quantity and buttons).
 */
class Renderer {

	public static function render( $product_id = 0, array $settings = array() ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return '';
		}

		$product = $product_id ? wc_get_product( $product_id ) : self::current_product();

		if ( ! $product instanceof \WC_Product ) {
			$is_editor = class_exists( '\Elementor\Plugin' ) && ! empty( \Elementor\Plugin::$instance->editor ) && \Elementor\Plugin::$instance->editor->is_edit_mode();

			if ( $is_editor && current_user_can( 'edit_posts' ) ) {
				return '<div class="wcpo-widget"><div class="wcpo-notice">' . esc_html__( 'No product found to display. Select a product in the widget settings.', 'wcpo' ) . '</div></div>';
			}
			return '';
		}

		$settings = self::settings( $settings );

		$late_css = self::late_styles();
		wp_enqueue_style( 'wcpo-frontend' );
		wp_enqueue_script( 'wcpo-frontend' );
		// wc-add-to-cart applies the fragments our purchase response returns. wc-cart-fragments
		// is left to the theme: it costs every new visitor an extra request.
		wp_enqueue_script( 'wc-add-to-cart' );

		if ( $product->is_type( 'variable' ) ) {
			wp_enqueue_script( 'wc-add-to-cart-variation' );
			return $late_css . self::variable_form( $product, $settings );
		}

		if ( ! $product->is_type( 'simple' ) ) {
			return $late_css . self::native_form( $product );
		}
		if ( ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return $late_css . '<div class="wcpo-widget">' . wc_get_stock_html( $product ) . '</div>';
		}
		return $late_css . self::simple_form( $product, $settings );
	}

	/**
	 * The stylesheet, printed right before the first widget when the widget renders after
	 * <head> was sent (for example inside a nested template). Otherwise WordPress would print
	 * it in the footer and the widget would show unstyled, then jump (layout shift).
	 */
	private static function late_styles() {
		if ( ! did_action( 'wp_head' ) || did_action( 'wp_footer' ) || wp_doing_ajax() || wp_style_is( 'wcpo-frontend', 'done' ) ) {
			return '';
		}
		$css = is_readable( WCPO_PATH . 'assets/css/wcpo.css' ) ? file_get_contents( WCPO_PATH . 'assets/css/wcpo.css' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		if ( ! $css ) {
			return '';
		}
		wp_styles()->done[] = 'wcpo-frontend'; // Printed here, so the footer does not print it again.
		return '<style id="wcpo-frontend-css">' . $css . '</style>';
	}

	private static function native_form( $selected_product ) {
		global $product, $post;
		$previous_product = $product;
		$previous_post = $post;
		$product = $selected_product;
		ob_start();
		try {
			echo '<div class="wcpo-widget wcpo-native-product">';
			woocommerce_template_single_add_to_cart();
			echo '</div>';
			return ob_get_clean();
		} finally {
			$product = $previous_product;
			$post = $previous_post;
			if ( $previous_post instanceof \WP_Post ) {
				setup_postdata( $previous_post );
			}
		}
	}

	private static function settings( $settings ) {
		return wp_parse_args(
			$settings,
			array(
				'show_attributes'  => 'yes',
				'show_labels'      => 'yes',
				'show_option_text' => 'yes',
				'show_quantity'    => 'yes',
				'show_cart'        => 'yes',
				'cart_text'        => __( 'Add to cart', 'wcpo' ),
				'cart_icon'        => array(
					'value'   => 'fas fa-shopping-bag',
					'library' => 'fa-solid',
				),
				'show_quick_buy'   => 'yes',
				'quick_buy_text'   => __( 'Quick buy', 'wcpo' ),
				'quick_buy_link'   => '',
				'quick_buy_new_tab' => 'yes',
				'qty_default'      => 1,
				'qty_min'          => 1,
				'qty_max'          => 0,
				'qty_step'         => 1,
				'show_summary'     => 'yes',
				'mobile_sticky'    => 'yes',
				'options_threshold' => 8,
				'attribute_displays' => array(),
			)
		);
	}

	private static function current_product() {
		if ( function_exists( 'is_product' ) && is_product() ) {
			$product = wc_get_product( get_queried_object_id() );
			if ( $product ) {
				return $product;
			}
		}

		global $product;
		if ( $product instanceof \WC_Product ) {
			return $product;
		}

		$id = get_the_ID();
		return $id ? wc_get_product( $id ) : null;
	}

	private static function variable_form( $product, $settings ) {
		$groups = self::get_attribute_groups( $product, $settings );
		$inline = count( $product->get_children() ) <= apply_filters( 'woocommerce_ajax_variation_threshold', 30, $product );
		$variations = $inline ? $product->get_available_variations() : false;

		// Availability for the initial selection, rendered into the markup so buttons do not
		// change state (layout shift) after load and large products skip the first AJAX check.
		$chosen = array();
		foreach ( $groups as $group ) {
			$chosen[ $group['name'] ] = $group['selected'];
		}
		$initial = Variation_Availability::options( $product, $chosen, true, $inline ? Variation_Availability::rows( (array) $variations ) : null );
		$initial_attr = $inline ? '' : ' data-wcpo-initial-availability="' . esc_attr( wp_json_encode( array( 'selected' => (object) $chosen, 'available' => (object) $initial['available'], 'matching' => (object) $initial['matching'] ) ) ) . '"';

		ob_start();
		?>
		<div class="wcpo-widget wcpo-product-options" data-wcpo="1" data-product-id="<?php echo esc_attr( $product->get_id() ); ?>">
			<form class="variations_form cart wcpo-form" action="<?php echo esc_url( apply_filters( 'woocommerce_add_to_cart_form_action', $product->get_permalink() ) ); ?>" method="post" rel="noopener" enctype="multipart/form-data" data-product_id="<?php echo esc_attr( $product->get_id() ); ?>" data-product_variations="<?php echo esc_attr( wp_json_encode( $variations ) ); ?>" data-wcpo-availability-url="<?php echo $inline ? '' : esc_url( \WC_AJAX::get_endpoint( 'wcpo_available_options' ) ); ?>"<?php echo $initial_attr; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?> <?php echo self::form_data(); ?>>
				<?php echo self::common_fields( $product, $settings ); ?>

				<div class="wcpo-native-selects variations">
					<?php foreach ( $groups as $group ) : ?>
						<?php $buttons = 'yes' === $settings['show_attributes'] && 'select' !== $group['type']; ?>
						<label class="wcpo-select-field"<?php echo $buttons ? ' hidden' : ''; ?>><span<?php echo 'yes' !== $settings['show_labels'] ? ' class="screen-reader-text"' : ''; ?>><?php echo esc_html( $group['label'] ); ?></span>
						<select name="<?php echo esc_attr( $group['name'] ); ?>" class="wcpo-attribute-select" data-label="<?php echo esc_attr( $group['label'] ); ?>" data-attribute_name="<?php echo esc_attr( $group['name'] ); ?>"<?php echo $buttons ? ' aria-hidden="true" tabindex="-1"' : ''; ?>>
							<option value=""><?php echo esc_html( __( 'Choose an option', 'wcpo' ) ); ?></option>
							<?php foreach ( $group['items'] as $item ) : ?>
								<option value="<?php echo esc_attr( $item['value'] ); ?>" <?php selected( $group['selected'], $item['value'] ); ?>><?php echo esc_html( $item['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
						</label>
					<?php endforeach; ?>
				</div>

				<?php if ( 'yes' === $settings['show_attributes'] && $groups ) : ?>
					<div class="wcpo-attributes">
						<?php foreach ( $groups as $group ) : ?>
							<?php if ( 'select' === $group['type'] ) { continue; } $limit = max( 3, (int) $settings['options_threshold'] ); ?>
							<div class="wcpo-attribute" data-attribute-name="<?php echo esc_attr( $group['name'] ); ?>" data-wcpo-limit="<?php echo esc_attr( $limit ); ?>">
								<?php if ( 'yes' === $settings['show_labels'] ) : ?>
									<div class="wcpo-label"><?php echo esc_html( $group['label'] ); ?></div>
								<?php endif; ?>
								<?php if ( count( $group['items'] ) > $limit ) : ?><input type="search" class="wcpo-option-search" placeholder="<?php esc_attr_e( 'Search options…', 'wcpo' ); ?>" aria-label="<?php /* translators: %s: attribute name. */ echo esc_attr( sprintf( __( 'Search in %s', 'wcpo' ), $group['label'] ) ); ?>"><?php endif; ?>
								<div class="wcpo-options" role="group" aria-label="<?php echo esc_attr( $group['label'] ); ?>">
									<?php
									$position = 0;
									$collapse = count( $group['items'] ) > $limit;
									foreach ( $group['items'] as $item ) {
										$is_active = ( '' !== $group['selected'] && (string) $group['selected'] === (string) $item['value'] );
										$state     = self::option_state( $initial, $group['name'], $item['value'] );
										// Same rule as filterGroup() in wcpo.js: collapse options past the limit.
										$state['hidden'] = $collapse && ++$position > $limit && ! $is_active;
										echo self::option_button( $item, $group['type'], $is_active, $settings, $state );
									}
									?>
								</div>
								<?php if ( count( $group['items'] ) > $limit ) : ?><button type="button" class="wcpo-options-more" aria-expanded="false"><?php esc_html_e( 'Show more', 'wcpo' ); ?></button><span class="wcpo-filter-status" role="status"></span><?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<button type="button" class="reset_variations wcpo-reset"><?php esc_html_e( 'Clear selections', 'wcpo' ); ?></button>
				<span class="reset_variations_alert screen-reader-text" role="status"></span>
				<span class="wcpo-option-status" role="status"></span>
				<?php echo self::actions( $product, $settings, true ); ?>
			</form>
			<?php echo self::sticky( $settings, $product ); ?>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function simple_form( $product, $settings ) {
		ob_start();
		?>
		<div class="wcpo-widget wcpo-product-options" data-wcpo="1" data-product-id="<?php echo esc_attr( $product->get_id() ); ?>">
			<form class="cart wcpo-form wcpo-simple-form" action="<?php echo esc_url( apply_filters( 'woocommerce_add_to_cart_form_action', $product->get_permalink() ) ); ?>" method="post" rel="noopener" enctype="multipart/form-data" <?php echo self::form_data(); ?>>
				<?php echo self::common_fields( $product, $settings ); ?>
				<input type="hidden" name="product_id" value="<?php echo esc_attr( $product->get_id() ); ?>">
				<input type="hidden" name="add-to-cart" value="<?php echo esc_attr( $product->get_id() ); ?>">
				<?php echo self::summary( $product, $settings ); ?>
				<div class="wcpo-actions-wrap">
					<div class="wcpo-actions">
						<?php
						if ( 'yes' === $settings['show_quantity'] ) {
							echo self::quantity( $settings, $product );
						} else {
							echo self::hidden_quantity( $settings, $product );
						}
						if ( 'yes' === $settings['show_cart'] ) {
							echo self::cart_button( $product, $settings );
						}
						echo self::quick_buy( $settings, $product );
						?>
					</div>
				</div>
			</form>
			<?php echo self::sticky( $settings, $product ); ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Load terms, term meta, swatch attachments and display options in a few queries
	 * instead of several per attribute value.
	 */
	private static function prime_caches( $product ) {
		$term_ids = array();
		$options  = array();
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute->get_variation() || ! $attribute->is_taxonomy() ) {
				continue;
			}
			$term_ids = array_merge( $term_ids, array_map( 'intval', $attribute->get_options() ) );
			$id       = wc_attribute_taxonomy_id_by_name( $attribute->get_taxonomy() );
			if ( $id ) {
				$options[] = 'wcpo_attribute_display_' . $id;
			}
		}
		if ( $options && function_exists( 'wp_prime_option_caches' ) ) {
			wp_prime_option_caches( $options );
		}
		$term_ids = array_values( array_unique( array_filter( $term_ids ) ) );
		if ( ! $term_ids ) {
			return;
		}
		_prime_term_caches( $term_ids, true );
		$attachment_ids = array();
		foreach ( $term_ids as $term_id ) {
			foreach ( array( 'wcpo_image', 'wcpo_svg' ) as $key ) {
				$attachment_id = (int) get_term_meta( $term_id, $key, true );
				if ( $attachment_id ) {
					$attachment_ids[] = $attachment_id;
				}
			}
		}
		if ( $attachment_ids ) {
			_prime_post_caches( array_unique( $attachment_ids ), false, true );
		}
	}

	private static function get_attribute_groups( $product, $settings ) {
		$groups = array();
		self::prime_caches( $product );

		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute->get_variation() ) {
				continue;
			}

			$name     = $attribute->get_name();
			$label    = wc_attribute_label( $name, $product );
			$taxonomy = $attribute->is_taxonomy() ? $attribute->get_taxonomy() : '';
			$items    = array();

			foreach ( $attribute->get_options() as $option ) {
				if ( $taxonomy ) {
					$term = get_term( (int) $option, $taxonomy );
					if ( ! $term || is_wp_error( $term ) ) {
						continue;
					}
					$items[] = self::term_item( $term );
				} else {
					$value   = (string) $option;
					$items[] = array(
						'value' => $value,
						'label' => $value,
						'color' => '',
						'image' => '',
						'svg'   => '',
						'icon'  => '',
					);
				}
			}

			if ( empty( $items ) ) {
				continue;
			}

			$type     = self::resolve_type( $taxonomy, $items, $label );
			$preferred = Attribute_Display::resolve( $name, $taxonomy, $settings );
			if ( 'auto' !== $preferred ) { $type = $preferred; }
			$default  = method_exists( $product, 'get_variation_default_attribute' ) ? (string) $product->get_variation_default_attribute( $name ) : '';
			$selected = '';

			// WooCommerce expects the field name to be attribute_{sanitized attribute name}.
			$field_name = 'attribute_' . sanitize_title( $name );

			if ( '' !== $default ) {
				foreach ( $items as $item ) {
					if ( (string) $item['value'] === $default || sanitize_title( $item['value'] ) === $default ) {
						$selected = (string) $item['value'];
						break;
					}
				}
			}

			// When an attribute has only one value, preselect it so the variation is valid.
			if ( '' === $selected && 1 === count( $items ) ) {
				$selected = (string) $items[0]['value'];
			}

			$groups[] = array(
				'name'     => $field_name,
				'label'    => $label,
				'type'     => $type,
				'items'    => $items,
				'selected' => $selected,
			);
		}

		return $groups;
	}

	/**
	 * Detect how one attribute should be displayed from its name, label and values.
	 *
	 * @param string $taxonomy Attribute taxonomy (pa_color) or empty for custom attributes.
	 * @param array  $items    Prepared term items.
	 * @param string $label    Attribute label, used for detection.
	 * @return string
	 */
	private static function resolve_type( $taxonomy, $items, $label = '' ) {
		if ( $taxonomy && preg_match( '/(colou?r|rang|رنگ)/iu', $taxonomy ) ) {
			return 'color';
		}

		if ( $label && preg_match( '/(colou?r|رنگ)/iu', $label ) ) {
			return 'color';
		}

		$all_numeric = ! empty( $items );
		foreach ( $items as $item ) {
			if ( ! preg_match( '/^[0-9۰-۹.,\/\-]+$/u', trim( (string) $item['label'] ) ) ) {
				$all_numeric = false;
				break;
			}
		}
		if ( $all_numeric ) {
			return 'number';
		}

		foreach ( array( 'image', 'svg', 'icon', 'color' ) as $key ) {
			$all_have = ! empty( $items );
			foreach ( $items as $item ) {
				if ( empty( $item[ $key ] ) ) {
					$all_have = false;
					break;
				}
			}
			if ( $all_have ) {
				return $key;
			}
		}

		return 'text';
	}

	/** Whether an option can be chosen and why not, matching syncButtons() in wcpo.js. */
	private static function option_state( $initial, $name, $value ) {
		$value = (string) $value;
		if ( ! isset( $initial['available'][ $name ] ) ) {
			return array( 'allowed' => true, 'reason' => '' );
		}
		if ( in_array( $value, $initial['available'][ $name ], true ) ) {
			return array( 'allowed' => true, 'reason' => '' );
		}
		$matches = isset( $initial['matching'][ $name ] ) && in_array( $value, $initial['matching'][ $name ], true );
		return array( 'allowed' => false, 'reason' => $matches ? __( 'Out of stock', 'wcpo' ) : __( 'Not available with the current selection', 'wcpo' ) );
	}

	private static function option_button( $item, $type, $is_active, $settings, array $state = array() ) {
		$state = wp_parse_args( $state, array( 'allowed' => true, 'reason' => '', 'hidden' => false ) );
		$visual = '';

		switch ( $type ) {
			case 'color':
				$style  = $item['color'] ? 'background-color:' . $item['color'] . ';' : '';
				$visual = '<span class="wcpo-dot" style="' . esc_attr( $style ) . '" aria-hidden="true"></span>';
				break;
			case 'image':
				if ( $item['image'] ) {
					$visual = '<span class="wcpo-option-media"><img src="' . esc_url( $item['image'] ) . '" alt="' . esc_attr( $item['label'] ) . '" loading="lazy"></span>';
				}
				break;
			case 'svg':
				if ( $item['svg'] ) {
					$visual = '<span class="wcpo-option-media"><img src="' . esc_url( $item['svg'] ) . '" alt="' . esc_attr( $item['label'] ) . '" loading="lazy"></span>';
				}
				break;
			case 'icon':
				if ( $item['icon'] && preg_match( '/^[a-zA-Z0-9 _\-]+$/', $item['icon'] ) ) {
					self::enqueue_icon_style( $item['icon'] );
					$visual = '<span class="wcpo-option-icon"><i class="' . esc_attr( $item['icon'] ) . '" aria-hidden="true"></i></span>';
				}
				break;
		}

		$text = ( 'yes' === $settings['show_option_text'] || '' === $visual ) ? '<span class="wcpo-option-label">' . esc_html( $item['label'] ) . '</span>' : '';

		$reason  = (string) $state['reason'];
		$classes = 'wcpo-option wcpo-option--' . $type . ( $is_active ? ' is-active' : '' ) . ( $state['allowed'] ? '' : ' is-disabled' );
		$aria    = $item['label'] . ( '' !== $reason ? _x( '; ', 'option reason separator', 'wcpo' ) . $reason : '' );

		return '<button type="button" class="' . esc_attr( $classes ) . '" data-value="' . esc_attr( $item['value'] ) . '" data-label="' . esc_attr( $item['label'] ) . '" aria-pressed="' . ( $is_active ? 'true' : 'false' ) . '" aria-disabled="' . ( $state['allowed'] ? 'false' : 'true' ) . '" aria-label="' . esc_attr( $aria ) . '" title="' . esc_attr( '' !== $reason ? $reason : $item['label'] ) . '"' . ( $state['allowed'] ? '' : ' disabled' ) . ( $state['hidden'] ? ' hidden' : '' ) . '><span class="wcpo-option-content">' . $text . $visual . '</span><span class="wcpo-option-reason">' . esc_html( $reason ) . '</span></button>';
	}

	private static function actions( $product, $settings, $variable ) {
		ob_start();
		?>
		<div class="wcpo-actions-wrap single_variation_wrap">
			<div class="woocommerce-variation single_variation" aria-live="polite"></div>
			<?php echo self::summary( $product, $settings ); ?>
			<div class="woocommerce-variation-add-to-cart variations_button wcpo-actions">
				<?php
				if ( 'yes' === $settings['show_quantity'] ) {
					echo self::quantity( $settings, $product );
				} else {
					echo self::hidden_quantity( $settings, $product );
				}
				if ( 'yes' === $settings['show_cart'] ) {
					echo self::cart_button( $product, $settings );
				}
				echo self::quick_buy( $settings, $product );

				if ( $variable ) :
					?>
					<input type="hidden" name="add-to-cart" value="<?php echo esc_attr( $product->get_id() ); ?>">
					<input type="hidden" name="product_id" value="<?php echo esc_attr( $product->get_id() ); ?>">
					<input type="hidden" name="variation_id" class="variation_id" value="0">
					<?php
				endif;
				?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function quantity_limits( $settings, $product ) {
		list( $min, $max, $step ) = Purchase::limits( $product, Purchase::config( $settings ) );
		$value = max( $min, (int) $settings['qty_default'] );
		$value = $min + (int) floor( ( $value - $min ) / $step ) * $step;
		if ( $max >= $min ) {
			$value = min( $value, $min + (int) floor( ( $max - $min ) / $step ) * $step );
		}
		return array( $min, $max, $step, $value );
	}

	private static function hidden_quantity( $settings, $product ) {
		$limits = self::quantity_limits( $settings, $product );
		return '<div class="quantity wcpo-hidden-quantity" hidden><input type="hidden" class="qty" name="quantity" value="' . esc_attr( $limits[3] ) . '" min="' . esc_attr( $limits[0] ) . '" max="' . esc_attr( $limits[1] > 0 ? $limits[1] : '' ) . '" step="' . esc_attr( $limits[2] ) . '" data-wcpo-min="' . esc_attr( $limits[0] ) . '" data-wcpo-max="' . esc_attr( $limits[1] ) . '"></div>';
	}

	private static function quantity( $settings, $product ) {
		list( $min, $max, $step, $value ) = self::quantity_limits( $settings, $product );

		ob_start();
		?>
		<div class="wcpo-qty quantity">
			<button type="button" class="wcpo-qty-btn wcpo-qty-minus" aria-label="<?php esc_attr_e( 'Decrease quantity', 'wcpo' ); ?>">&minus;</button>
			<input type="number" class="input-text qty text wcpo-qty-input" name="quantity" value="<?php echo esc_attr( $value ); ?>" min="<?php echo esc_attr( $min ); ?>"<?php echo ( $max > 0 ? ' max="' . esc_attr( $max ) . '"' : '' ); ?> step="<?php echo esc_attr( $step ); ?>" data-wcpo-min="<?php echo esc_attr( $min ); ?>" data-wcpo-max="<?php echo esc_attr( $max ); ?>" inputmode="numeric" aria-label="<?php esc_attr_e( 'Quantity', 'wcpo' ); ?>">
			<button type="button" class="wcpo-qty-btn wcpo-qty-plus" aria-label="<?php esc_attr_e( 'Increase quantity', 'wcpo' ); ?>">+</button>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function cart_button( $product, $settings ) {
		$icon = '';

		// Elementor loads the font for its own icon controls (or renders inline SVG), so no extra styles here.
		if ( ! empty( $settings['cart_icon']['value'] ) && class_exists( '\Elementor\Icons_Manager' ) ) {
			ob_start();
			\Elementor\Icons_Manager::render_icon( $settings['cart_icon'], array( 'aria-hidden' => 'true' ) );
			$icon = '<span class="wcpo-cart-icon">' . ob_get_clean() . '</span>';
		}

		$text       = '' !== $settings['cart_text'] ? $settings['cart_text'] : $product->single_add_to_cart_text();
		return '<button type="submit" class="single_add_to_cart_button wcpo-cart-btn">' . $icon . '<span class="wcpo-cart-text">' . esc_html( $text ) . '</span></button>';
	}

	/** Load only the icon library an attribute term's icon class belongs to. */
	private static function enqueue_icon_style( $class ) {
		$classes = preg_split( '/\s+/', trim( $class ) );
		$map     = array(
			'fas'      => 'elementor-icons-fa-solid',
			'fa-solid' => 'elementor-icons-fa-solid',
			'far'      => 'elementor-icons-fa-regular',
			'fa-regular' => 'elementor-icons-fa-regular',
			'fab'      => 'elementor-icons-fa-brands',
			'fa-brands' => 'elementor-icons-fa-brands',
		);
		$handle = '';
		foreach ( $classes as $name ) {
			if ( isset( $map[ $name ] ) ) {
				$handle = $map[ $name ];
				break;
			}
			if ( 0 === strpos( $name, 'eicon-' ) ) {
				$handle = 'elementor-icons';
				break;
			}
		}
		if ( '' === $handle ) {
			$handle = 'font-awesome'; // Font Awesome 4 classes such as "fa fa-star".
		}
		if ( wp_style_is( $handle, 'registered' ) ) {
			wp_enqueue_style( $handle );
		}
	}

	private static function quick_buy( $settings, $product ) {
		if ( 'yes' !== $settings['show_quick_buy'] ) {
			return '';
		}

		$link = $settings['quick_buy_link'];
		if ( is_array( $link ) ) {
			$link = isset( $link['url'] ) ? $link['url'] : '';
		}

		$link = wp_validate_redirect( $link ? $link : wc_get_checkout_url(), wc_get_checkout_url() );
		$target = ( 'yes' === $settings['quick_buy_new_tab'] ) ? ' formtarget="_blank"' : '';
		return '<input type="hidden" name="wcpo_quick_buy_url" value="' . esc_url( $link ) . '"><button type="submit" class="single_add_to_cart_button wcpo-quick-buy" name="wcpo_quick_buy" value="' . esc_attr( $product->get_id() ) . '"' . $target . '><span class="wcpo-quick-text">' . esc_html( $settings['quick_buy_text'] ) . '</span></button>';
	}

	private static function form_data() {
		return 'data-wcpo-buy-url="' . esc_url( \WC_AJAX::get_endpoint( 'wcpo_add_to_cart' ) ) . '" data-wcpo-quote-url="' . esc_url( \WC_AJAX::get_endpoint( 'wcpo_quote' ) ) . '"';
	}
	private static function common_fields( $product, $settings ) {
		list( $rules, $signature ) = Purchase::signed_rules( $product->get_id(), $settings );
		return '<input type="hidden" name="wcpo_form" value="' . esc_attr( $product->get_id() ) . '"><input type="hidden" name="wcpo_rules" value="' . esc_attr( $rules ) . '"><input type="hidden" name="wcpo_rules_signature" value="' . esc_attr( $signature ) . '">' . wp_nonce_field( 'wcpo_purchase_' . $product->get_id(), 'wcpo_purchase_nonce', false, false ) . '<div class="wcpo-feedback" role="status" aria-live="polite"></div>';
	}
	private static function summary( $product, $settings ) {
		if ( 'yes' !== $settings['show_summary'] ) { return ''; }
		$price = array( 'unit_html' => '—', 'total_html' => '—' );
		if ( $product->is_type( 'simple' ) ) { $limits = self::quantity_limits( $settings, $product ); $price = Purchase::price( $product, $limits[3] ); }
		return '<div class="wcpo-summary" aria-label="' . esc_attr__( 'Purchase summary', 'wcpo' ) . '"><p class="wcpo-summary-selection" aria-live="polite">' . esc_html( $product->is_type( 'variable' ) ? __( 'Select the attributes', 'wcpo' ) : $product->get_name() ) . '</p><div class="wcpo-summary-prices"><span>' . esc_html__( 'Unit price', 'wcpo' ) . ' <strong class="wcpo-summary-unit">' . $price['unit_html'] . '</strong></span><span>' . esc_html__( 'Item total', 'wcpo' ) . ' <strong class="wcpo-summary-total" aria-live="polite">' . $price['total_html'] . '</strong></span></div><button type="button" class="wcpo-quote-retry" hidden>' . esc_html__( 'Retry price calculation', 'wcpo' ) . '</button><small>' . esc_html__( 'Shipping and cart discounts are calculated at checkout.', 'wcpo' ) . '</small></div>';
	}
	private static function sticky( $settings, $product ) {
		if ( 'yes' !== $settings['mobile_sticky'] || ( 'yes' !== $settings['show_cart'] && 'yes' !== $settings['show_quick_buy'] ) ) { return ''; }
		// Simple products get their price in the markup, so the page needs no price request on load.
		$total = '';
		if ( $product->is_type( 'simple' ) ) { $limits = self::quantity_limits( $settings, $product ); $total = Purchase::price( $product, $limits[3] )['total_html']; }
		return '<div class="wcpo-sticky" hidden aria-label="' . esc_attr__( 'Buy product', 'wcpo' ) . '"><div class="wcpo-sticky-info"><span class="wcpo-sticky-selection"></span><strong class="wcpo-sticky-total">' . $total . '</strong></div><button type="button" class="wcpo-sticky-submit">' . esc_html__( 'Buy product', 'wcpo' ) . '</button></div>';
	}

	private static function term_item( $term ) {
		$image_id = (int) get_term_meta( $term->term_id, 'wcpo_image', true );
		$svg_id   = (int) get_term_meta( $term->term_id, 'wcpo_svg', true );
		$color    = (string) get_term_meta( $term->term_id, 'wcpo_color', true );

		if ( ! $color ) {
			$color = self::guess_color( $term->slug, $term->name );
		}

		return array(
			'value' => $term->slug,
			'label' => $term->name,
			'color' => $color,
			'image' => $image_id ? (string) wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '',
			'svg'   => $svg_id ? (string) wp_get_attachment_url( $svg_id ) : '',
			'icon'  => (string) get_term_meta( $term->term_id, 'wcpo_icon', true ),
		);
	}

	private static function guess_color( $slug, $name ) {
		$colors = array(
			'white'      => '#f4f4f0',
			'سفید'       => '#f4f4f0',
			'black'      => '#1c1c1c',
			'مشکی'       => '#1c1c1c',
			'silver'     => '#d7d7d7',
			'نقره‌ای'    => '#d7d7d7',
			'نقره ای'    => '#d7d7d7',
			'gold'       => '#c8a24a',
			'طلایی'      => '#c8a24a',
			'رزگلد'      => '#c08a7b',
			'rose-gold'  => '#c08a7b',
			'red'        => '#c0392b',
			'قرمز'       => '#c0392b',
			'blue'       => '#2c5fa8',
			'آبی'        => '#2c5fa8',
			'green'      => '#3f6b4a',
			'سبز'        => '#3f6b4a',
			'gray'       => '#9aa0a6',
			'grey'       => '#9aa0a6',
			'خاکستری'    => '#9aa0a6',
			'brown'      => '#6b4a35',
			'قهوه‌ای'    => '#6b4a35',
			'pink'       => '#d98aa8',
			'صورتی'      => '#d98aa8',
			'purple'     => '#7b4a8f',
			'بنفش'       => '#7b4a8f',
			'orange'     => '#d9822b',
			'نارنجی'     => '#d9822b',
			'yellow'     => '#e0c341',
			'زرد'        => '#e0c341',
			'cream'      => '#efe5d2',
			'کرم'        => '#efe5d2',
		);

		$slug = strtolower( trim( (string) $slug ) );
		$name = trim( (string) $name );

		if ( isset( $colors[ $slug ] ) ) {
			return $colors[ $slug ];
		}
		if ( isset( $colors[ $name ] ) ) {
			return $colors[ $name ];
		}

		foreach ( $colors as $key => $hex ) {
			$name_match = function_exists( 'mb_stripos' ) ? mb_stripos( $name, $key ) : stripos( $name, $key );
			if ( false !== stripos( $slug, $key ) || false !== $name_match ) {
				return $hex;
			}
		}

		return '';
	}
}
