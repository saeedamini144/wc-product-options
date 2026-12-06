<?php
namespace WCPO\Elementor;
if ( ! defined( 'ABSPATH' ) ) { exit; }

class Product_Search_Control extends \Elementor\Control_Select2 {
	public function get_type() { return 'wcpo-product-search'; }
}
