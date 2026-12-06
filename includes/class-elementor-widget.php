<?php
namespace WCPO\Elementor;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use WCPO\Renderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Widget_Product_Options extends Widget_Base {

	public function get_name() {
		return 'wcpo-product-options';
	}

	public function get_title() {
		return esc_html__( 'Product Options (WooCommerce)', 'wcpo' );
	}

	public function get_icon() {
		return 'eicon-product-add-to-cart';
	}

	public function get_categories() {
		return array( 'wcpo-elements' );
	}

	public function get_keywords() {
		// Search keywords, not displayed: Persian aliases stay so the widget is found in either language.
		return array( 'woocommerce', 'product', 'variation', 'attribute', 'color', 'size', 'cart', "ویژگی", "رنگ", "سایز", "سبد خرید" );
	}

	public function get_style_depends() {
		return array( 'wcpo-frontend' );
	}

	public function get_script_depends() {
		return array( 'wcpo-frontend' );
	}

	private static function product_options() {
		return array( '' => esc_html__( 'Search by product name or ID', 'wcpo' ) );
	}

	protected function register_controls() {
		$this->content_controls();
		$this->style_controls();
	}

	private function content_controls() {
		$this->start_controls_section(
			'section_product',
			array( 'label' => esc_html__( 'Product', 'wcpo' ) )
		);

		$this->add_control(
			'product_source',
			array(
				'label'   => esc_html__( 'Product source', 'wcpo' ),
				'description' => esc_html__( 'Grouped and external products are shown with the standard WooCommerce form; the component settings of this widget apply to simple and variable products.', 'wcpo' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'current',
				'options' => array(
					'current' => esc_html__( 'Current product (product template)', 'wcpo' ),
					'custom'  => esc_html__( 'Select product', 'wcpo' ),
				),
			)
		);

		$this->add_control(
			'product_id',
			array(
				'label'     => esc_html__( 'Product', 'wcpo' ),
				'type'      => 'wcpo-product-search',
				'options'   => self::product_options(),
				'label_block' => true,
				'condition' => array( 'product_source' => 'custom' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_attributes',
			array( 'label' => esc_html__( 'Attributes', 'wcpo' ) )
		);

		$this->add_control(
			'show_attributes',
			array(
				'label'        => esc_html__( 'Show attributes', 'wcpo' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'wcpo' ),
				'label_off'    => esc_html__( 'No', 'wcpo' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_labels',
			array(
				'label'        => esc_html__( 'Show attribute title', 'wcpo' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'wcpo' ),
				'label_off'    => esc_html__( 'No', 'wcpo' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'show_attributes' => 'yes' ),
			)
		);

		$this->add_control(
			'show_option_text',
			array(
				'label'        => esc_html__( 'Show text on options', 'wcpo' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'wcpo' ),
				'label_off'    => esc_html__( 'No', 'wcpo' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'show_attributes' => 'yes' ),
			)
		);

		$display = new \Elementor\Repeater();
		$display->add_control( 'attribute_name', array( 'label' => esc_html__( 'Attribute name', 'wcpo' ), 'type' => Controls_Manager::TEXT, 'placeholder' => 'pa_color', 'description' => esc_html__( 'A global attribute slug such as pa_color, or a custom product attribute name such as size.', 'wcpo' ) ) );
		$display->add_control( 'display_type', array( 'label' => esc_html__( 'Display type', 'wcpo' ), 'type' => Controls_Manager::SELECT, 'options' => \WCPO\Attribute_Display::types(), 'default' => 'auto' ) );
		$this->add_control( 'attribute_displays', array( 'label' => esc_html__( 'Custom attribute display', 'wcpo' ), 'type' => Controls_Manager::REPEATER, 'fields' => $display->get_controls(), 'title_field' => '{{{ attribute_name }}}', 'condition' => array( 'show_attributes' => 'yes' ) ) );
		$this->add_control( 'options_threshold', array( 'label' => esc_html__( 'Options shown before "Show more"', 'wcpo' ), 'type' => Controls_Manager::NUMBER, 'default' => 8, 'min' => 3, 'max' => 50, 'condition' => array( 'show_attributes' => 'yes' ) ) );

		$this->end_controls_section();

		$this->start_controls_section(
			'section_quantity',
			array( 'label' => esc_html__( 'Quantity selector', 'wcpo' ) )
		);

		$this->add_control(
			'show_quantity',
			array(
				'label'        => esc_html__( 'Show quantity selector', 'wcpo' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'wcpo' ),
				'label_off'    => esc_html__( 'No', 'wcpo' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'qty_default',
			array(
				'label'     => esc_html__( 'Default quantity', 'wcpo' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 1,
				'min'       => 1,
				'condition' => array( 'show_quantity' => 'yes' ),
			)
		);

		$this->add_control(
			'qty_min',
			array(
				'label'     => esc_html__( 'Minimum', 'wcpo' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 1,
				'min'       => 1,
				'condition' => array( 'show_quantity' => 'yes' ),
			)
		);

		$this->add_control(
			'qty_max',
			array(
				'label'       => esc_html__( 'Maximum (0 = unlimited)', 'wcpo' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => 0,
				'min'         => 0,
				'condition'   => array( 'show_quantity' => 'yes' ),
			)
		);

		$this->add_control(
			'qty_step',
			array(
				'label'     => esc_html__( 'Step', 'wcpo' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 1,
				'min'       => 1,
				'condition' => array( 'show_quantity' => 'yes' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_cart',
			array( 'label' => esc_html__( 'Add to cart button', 'wcpo' ) )
		);

		$this->add_control(
			'show_cart',
			array(
				'label'        => esc_html__( 'Show add to cart button', 'wcpo' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'wcpo' ),
				'label_off'    => esc_html__( 'No', 'wcpo' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'cart_text',
			array(
				'label'       => esc_html__( 'Button text', 'wcpo' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Add to cart', 'wcpo' ),
				'label_block' => true,
				'condition'   => array( 'show_cart' => 'yes' ),
			)
		);

		$this->add_control(
			'cart_icon',
			array(
				'label'     => esc_html__( 'Button icon', 'wcpo' ),
				'type'      => Controls_Manager::ICONS,
				'default'   => array(
					'value'   => 'fas fa-shopping-bag',
					'library' => 'fa-solid',
				),
				'condition' => array( 'show_cart' => 'yes' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_quick_buy',
			array( 'label' => esc_html__( 'Quick buy', 'wcpo' ) )
		);

		$this->add_control(
			'show_quick_buy',
			array(
				'label'        => esc_html__( 'Show quick buy button', 'wcpo' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'wcpo' ),
				'label_off'    => esc_html__( 'No', 'wcpo' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'quick_buy_text',
			array(
				'label'     => esc_html__( 'Button text', 'wcpo' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Quick buy', 'wcpo' ),
				'condition' => array( 'show_quick_buy' => 'yes' ),
			)
		);

		$this->add_control(
			'quick_buy_link',
			array(
				'label'       => esc_html__( 'Redirect after quick buy', 'wcpo' ),
				'description' => esc_html__( 'After the product and selected quantity are added to the cart, the customer is sent to this allowed on-site URL. Empty = checkout.', 'wcpo' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => 'https://example.com/checkout',
				'label_block' => true,
				'condition'   => array( 'show_quick_buy' => 'yes' ),
			)
		);

		$this->add_control(
			'quick_buy_new_tab',
			array(
				'label'        => esc_html__( 'Open in new tab', 'wcpo' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'wcpo' ),
				'label_off'    => esc_html__( 'No', 'wcpo' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'show_quick_buy' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	private function style_controls() {
		$this->start_controls_section( 'section_buying_experience', array( 'label' => esc_html__( 'Summary and purchase bar', 'wcpo' ), 'tab' => Controls_Manager::TAB_CONTENT ) );
		$this->add_control( 'show_summary', array( 'label' => esc_html__( 'Show live purchase summary', 'wcpo' ), 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->add_control( 'mobile_sticky', array( 'label' => esc_html__( 'Sticky purchase bar on mobile', 'wcpo' ), 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->add_control( 'sticky_bottom', array( 'label' => esc_html__( 'Bar offset from bottom (px)', 'wcpo' ), 'description' => esc_html__( 'Prevents overlap with a sticky bar from the theme.', 'wcpo' ), 'type' => Controls_Manager::NUMBER, 'min' => 0, 'max' => 200, 'default' => 0, 'selectors' => array( '{{WRAPPER}} .wcpo-sticky' => '--wcpo-sticky-offset: {{VALUE}}px;' ), 'condition' => array( 'mobile_sticky' => 'yes' ) ) );
		$this->end_controls_section();
		$this->start_controls_section( 'style_summary', array( 'label' => esc_html__( 'Purchase summary', 'wcpo' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'summary_bg', array( 'label' => esc_html__( 'Background', 'wcpo' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wcpo-summary' => 'background-color: {{VALUE}};' ) ) );
		$this->add_control( 'summary_color', array( 'label' => esc_html__( 'Text color', 'wcpo' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wcpo-summary' => 'color: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'summary_typography', 'selector' => '{{WRAPPER}} .wcpo-summary' ) );
		$this->add_control( 'sticky_bg', array( 'label' => esc_html__( 'Mobile bar background', 'wcpo' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wcpo-sticky' => 'background-color: {{VALUE}};' ) ) );
		$this->end_controls_section();
		$this->start_controls_section(
			'style_wrapper',
			array(
				'label' => esc_html__( 'Widget container', 'wcpo' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'wrapper_bg',
			array(
				'label'     => esc_html__( 'Background', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-widget' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'wrapper_padding',
			array(
				'label'      => esc_html__( 'Padding', 'wcpo' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem', '%' ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-widget' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'wrapper_border',
				'selector' => '{{WRAPPER}} .wcpo-widget',
			)
		);

		$this->add_responsive_control(
			'wrapper_radius',
			array(
				'label'      => esc_html__( 'Border radius', 'wcpo' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-widget' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'style_labels',
			array(
				'label' => esc_html__( 'Attribute titles', 'wcpo' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'label_typography',
				'selector' => '{{WRAPPER}} .wcpo-label',
			)
		);

		$this->add_control(
			'label_color',
			array(
				'label'     => esc_html__( 'Color', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-label' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'attribute_gap',
			array(
				'label'     => esc_html__( 'Title to options spacing', 'wcpo' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 60 ) ),
				'selectors' => array( '{{WRAPPER}} .wcpo-attribute' => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'attributes_gap',
			array(
				'label'     => esc_html__( 'Spacing between attributes', 'wcpo' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 80 ) ),
				'selectors' => array( '{{WRAPPER}} .wcpo-attributes' => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'style_options',
			array(
				'label' => esc_html__( 'Options', 'wcpo' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'option_typography',
				'selector' => '{{WRAPPER}} .wcpo-option',
			)
		);

		$this->add_responsive_control(
			'options_gap',
			array(
				'label'     => esc_html__( 'Options spacing', 'wcpo' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors' => array( '{{WRAPPER}} .wcpo-options' => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'option_min_width',
			array(
				'label'      => esc_html__( 'Minimum width', 'wcpo' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 200 ) ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-option' => 'min-width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'option_height',
			array(
				'label'      => esc_html__( 'Height', 'wcpo' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 20, 'max' => 100 ) ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-option' => 'min-height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'option_padding',
			array(
				'label'      => esc_html__( 'Padding', 'wcpo' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-option' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'option_radius',
			array(
				'label'      => esc_html__( 'Border radius', 'wcpo' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-option' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->start_controls_tabs( 'option_state_tabs' );

		$this->start_controls_tab( 'option_normal_tab', array( 'label' => esc_html__( 'Normal', 'wcpo' ) ) );

		$this->add_control(
			'option_color',
			array(
				'label'     => esc_html__( 'Text color', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-option' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'option_bg',
			array(
				'label'     => esc_html__( 'Background', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-option' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'option_border',
				'selector' => '{{WRAPPER}} .wcpo-option',
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab( 'option_active_tab', array( 'label' => esc_html__( 'Selected', 'wcpo' ) ) );

		$this->add_control(
			'option_active_color',
			array(
				'label'     => esc_html__( 'Text color', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-option.is-active' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'option_active_bg',
			array(
				'label'     => esc_html__( 'Background', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-option.is-active' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'option_active_border_color',
			array(
				'label'     => esc_html__( 'Border color', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-option.is-active' => 'border-color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'option_active_shadow',
				'selector' => '{{WRAPPER}} .wcpo-option.is-active',
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab( 'option_hover_tab', array( 'label' => esc_html__( 'Hover', 'wcpo' ) ) );

		$this->add_control(
			'option_hover_color',
			array(
				'label'     => esc_html__( 'Text color', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-option:hover' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'option_hover_bg',
			array(
				'label'     => esc_html__( 'Background', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-option:hover' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'option_hover_border_color',
			array(
				'label'     => esc_html__( 'Border color', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-option:hover' => 'border-color: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->end_controls_section();

		$this->start_controls_section(
			'style_swatch',
			array(
				'label' => esc_html__( 'Color swatch', 'wcpo' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'swatch_size',
			array(
				'label'      => esc_html__( 'Swatch size', 'wcpo' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 8, 'max' => 48 ) ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-dot' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'swatch_border',
				'selector' => '{{WRAPPER}} .wcpo-dot',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'style_media',
			array(
				'label' => esc_html__( 'Image and icon', 'wcpo' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'media_size',
			array(
				'label'      => esc_html__( 'Image / SVG size', 'wcpo' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 12, 'max' => 80 ) ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-option-media' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'media_radius',
			array(
				'label'      => esc_html__( 'Image border radius', 'wcpo' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-option-media' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'icon_size',
			array(
				'label'      => esc_html__( 'Icon size', 'wcpo' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 10, 'max' => 60 ) ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-option-icon' => 'font-size: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'style_quantity',
			array(
				'label'     => esc_html__( 'Quantity selector', 'wcpo' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_quantity' => 'yes' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'qty_typography',
				'selector' => '{{WRAPPER}} .wcpo-qty-input',
			)
		);

		$this->add_control(
			'qty_bg',
			array(
				'label'     => esc_html__( 'Background', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-qty' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'qty_color',
			array(
				'label'     => esc_html__( 'Text color', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-qty-input, {{WRAPPER}} .wcpo-qty-btn' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'qty_border',
				'selector' => '{{WRAPPER}} .wcpo-qty',
			)
		);

		$this->add_responsive_control(
			'qty_radius',
			array(
				'label'      => esc_html__( 'Border radius', 'wcpo' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-qty' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'qty_height',
			array(
				'label'      => esc_html__( 'Height', 'wcpo' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 30, 'max' => 90 ) ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-qty' => 'height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'qty_min_width',
			array(
				'label'      => esc_html__( 'Minimum width', 'wcpo' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 80, 'max' => 260 ) ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-qty' => 'min-width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'qty_input_width',
			array(
				'label'      => esc_html__( 'Number width', 'wcpo' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 20, 'max' => 100 ) ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-qty-input' => 'width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'qty_button_color',
			array(
				'label'     => esc_html__( '+ and − icon color', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-qty-btn' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'qty_button_hover_bg',
			array(
				'label'     => esc_html__( 'Button hover background', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-qty-btn:hover' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'qty_button_size',
			array(
				'label'      => esc_html__( 'Symbol size', 'wcpo' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 10, 'max' => 40 ) ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-qty-btn' => 'font-size: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'style_cart',
			array(
				'label'     => esc_html__( 'Cart button', 'wcpo' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_cart' => 'yes' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'cart_typography',
				'selector' => '{{WRAPPER}} .wcpo-cart-btn',
			)
		);

		$this->add_responsive_control(
			'cart_padding',
			array(
				'label'      => esc_html__( 'Padding', 'wcpo' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-cart-btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'cart_radius',
			array(
				'label'      => esc_html__( 'Border radius', 'wcpo' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-cart-btn' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'cart_min_height',
			array(
				'label'      => esc_html__( 'Height', 'wcpo' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 30, 'max' => 100 ) ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-cart-btn' => 'min-height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'cart_gap',
			array(
				'label'     => esc_html__( 'Icon spacing', 'wcpo' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors' => array( '{{WRAPPER}} .wcpo-cart-btn' => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'cart_icon_size',
			array(
				'label'      => esc_html__( 'Icon size', 'wcpo' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 10, 'max' => 48 ) ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-cart-icon' => 'font-size: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->start_controls_tabs( 'cart_state_tabs' );

		$this->start_controls_tab( 'cart_normal_tab', array( 'label' => esc_html__( 'Normal', 'wcpo' ) ) );

		$this->add_control(
			'cart_color',
			array(
				'label'     => esc_html__( 'Text color', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-cart-btn' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'cart_bg',
			array(
				'label'     => esc_html__( 'Background', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-cart-btn' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'cart_border',
				'selector' => '{{WRAPPER}} .wcpo-cart-btn',
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'cart_shadow',
				'selector' => '{{WRAPPER}} .wcpo-cart-btn',
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab( 'cart_hover_tab', array( 'label' => esc_html__( 'Hover', 'wcpo' ) ) );

		$this->add_control(
			'cart_hover_color',
			array(
				'label'     => esc_html__( 'Text color', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-cart-btn:hover' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'cart_hover_bg',
			array(
				'label'     => esc_html__( 'Background', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-cart-btn:hover' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'cart_hover_border_color',
			array(
				'label'     => esc_html__( 'Border color', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-cart-btn:hover' => 'border-color: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->end_controls_section();

		$this->start_controls_section(
			'style_quick_buy',
			array(
				'label'     => esc_html__( 'Quick buy button', 'wcpo' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_quick_buy' => 'yes' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'quick_typography',
				'selector' => '{{WRAPPER}} .wcpo-quick-buy',
			)
		);

		$this->add_control(
			'quick_color',
			array(
				'label'     => esc_html__( 'Text color', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-quick-buy' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'quick_bg',
			array(
				'label'     => esc_html__( 'Background', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-quick-buy' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'quick_hover_color',
			array(
				'label'     => esc_html__( 'Hover text color', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-quick-buy:hover' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'quick_hover_bg',
			array(
				'label'     => esc_html__( 'Hover background', 'wcpo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .wcpo-quick-buy:hover' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'quick_border',
				'selector' => '{{WRAPPER}} .wcpo-quick-buy',
			)
		);

		$this->add_responsive_control(
			'quick_radius',
			array(
				'label'      => esc_html__( 'Border radius', 'wcpo' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-quick-buy' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'quick_padding',
			array(
				'label'      => esc_html__( 'Padding', 'wcpo' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-quick-buy' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'quick_height',
			array(
				'label'      => esc_html__( 'Height', 'wcpo' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 30, 'max' => 100 ) ),
				'selectors'  => array( '{{WRAPPER}} .wcpo-quick-buy' => 'min-height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'style_actions',
			array(
				'label' => esc_html__( 'Button layout', 'wcpo' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'actions_gap',
			array(
				'label'     => esc_html__( 'Spacing between elements', 'wcpo' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors' => array( '{{WRAPPER}} .wcpo-actions' => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'actions_justify',
			array(
				'label'     => esc_html__( 'Horizontal alignment', 'wcpo' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'flex-start',
				'options'   => array(
					'flex-start'    => esc_html__( 'Start', 'wcpo' ),
					'center'        => esc_html__( 'Center', 'wcpo' ),
					'flex-end'      => esc_html__( 'End', 'wcpo' ),
					'space-between' => esc_html__( 'Space between', 'wcpo' ),
				),
				'selectors' => array( '{{WRAPPER}} .wcpo-actions' => 'justify-content: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'actions_margin_top',
			array(
				'label'     => esc_html__( 'Top spacing', 'wcpo' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 80 ) ),
				'selectors' => array( '{{WRAPPER}} .wcpo-actions-wrap' => 'margin-top: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();
	}

	protected function render() {
		$settings   = $this->get_settings_for_display();
		$product_id = 0;

		if ( isset( $settings['product_source'] ) && 'custom' === $settings['product_source'] && ! empty( $settings['product_id'] ) ) {
			$product_id = absint( $settings['product_id'] );
		}

		echo Renderer::render( $product_id, $settings );
	}
}
