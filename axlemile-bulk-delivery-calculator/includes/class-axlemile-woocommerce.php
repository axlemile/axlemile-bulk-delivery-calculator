<?php
/**
 * Optional WooCommerce single-product and product-editor integration.
 *
 * @package AxleMile_Bulk_Delivery_Calculator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Integrates the bulk delivery calculator with WooCommerce when active.
 */
class AxleMile_BDC_WooCommerce {

	/**
	 * Per-product show calculator meta key.
	 *
	 * @var string
	 */
	const META_SHOW_CALC = '_axlemile_show_calc';

	/**
	 * Per-product optional pre-selected material SKU meta key.
	 *
	 * @var string
	 */
	const META_MATERIAL_ID = '_axlemile_material_id';

	/**
	 * Per-product WooCommerce checkout unit override meta key.
	 *
	 * @var string
	 */
	const META_WC_UNIT = '_axlemile_wc_unit';

	/**
	 * Per-product WooCommerce checkout bulk quantity per cart item meta key.
	 *
	 * @var string
	 */
	const META_WC_QTY_PER_ITEM = '_axlemile_wc_qty_per_item';

	/**
	 * Register WooCommerce product admin, shipping method, and single product frontend hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_product_options_shipping', array( __CLASS__, 'render_product_meta_fields' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save_product_meta_fields' ) );
		add_action( 'woocommerce_shipping_init', array( __CLASS__, 'load_shipping_method' ) );
		add_filter( 'woocommerce_shipping_methods', array( __CLASS__, 'register_shipping_method' ) );

		$settings = AxleMile_BDC_Settings::get_settings();
		$hook     = ( isset( $settings['wc_hook'] ) && 'woocommerce_after_single_product_summary' === $settings['wc_hook'] )
			? 'woocommerce_after_single_product_summary'
			: 'woocommerce_after_add_to_cart_form';

		$priority = ( 'woocommerce_after_single_product_summary' === $hook ) ? 15 : 25;

		add_action( $hook, array( __CLASS__, 'maybe_render_on_product_page' ), $priority );
	}

	/**
	 * Load the WooCommerce multi-truck shipping method class once WC_Shipping_Method is available.
	 */
	public static function load_shipping_method() {
		if ( ! class_exists( 'AxleMile_BDC_WC_Shipping_Method' ) ) {
			require_once AXLEMILE_BDC_PLUGIN_DIR . 'includes/class-axlemile-wc-shipping.php';
		}
	}

	/**
	 * Register the AxleMile bulk dump-truck shipping method with WooCommerce Shipping Zones.
	 *
	 * @param array $methods Existing WooCommerce shipping methods.
	 * @return array
	 */
	public static function register_shipping_method( $methods ) {
		$settings = AxleMile_BDC_Settings::get_settings();
		if ( isset( $settings['wc_shipping_enabled'] ) && ! $settings['wc_shipping_enabled'] ) {
			return $methods;
		}
		self::load_shipping_method();
		if ( class_exists( 'AxleMile_BDC_WC_Shipping_Method' ) ) {
			$methods['axlemile_bulk_delivery'] = 'AxleMile_BDC_WC_Shipping_Method';
		}
		return $methods;
	}

	/**
	 * Render per-product checkbox and material override inside Product Data > Shipping tab.
	 */
	public static function render_product_meta_fields() {
		global $post;

		if ( ! $post || ! isset( $post->ID ) ) {
			return;
		}

		$show_calc    = get_post_meta( $post->ID, self::META_SHOW_CALC, true );
		$material_id  = get_post_meta( $post->ID, self::META_MATERIAL_ID, true );
		$wc_unit      = get_post_meta( $post->ID, self::META_WC_UNIT, true );
		$qty_per_item = get_post_meta( $post->ID, self::META_WC_QTY_PER_ITEM, true );
		$settings     = AxleMile_BDC_Settings::get_settings();

		$material_options = array(
			'' => __( 'Use default calculator material', 'axlemile-bulk-delivery-calculator' ),
		);

		foreach ( $settings['materials'] as $mat ) {
			$material_options[ $mat['id'] ] = $mat['name'];
		}

		$unit_options = array(
			'use_sku' => __( 'Use linked material SKU unit', 'axlemile-bulk-delivery-calculator' ),
			'ton'     => __( 'Tons (per cart qty)', 'axlemile-bulk-delivery-calculator' ),
			'cu_yd'   => __( 'Cubic Yards (per cart qty)', 'axlemile-bulk-delivery-calculator' ),
			'cord'    => __( 'Firewood Cords (per cart qty)', 'axlemile-bulk-delivery-calculator' ),
		);

		echo '<div class="options_group">';
		wp_nonce_field( 'axlemile_wc_product_meta', 'axlemile_wc_product_nonce' );

		if ( function_exists( 'woocommerce_wp_checkbox' ) ) {
			woocommerce_wp_checkbox(
				array(
					'id'          => self::META_SHOW_CALC,
					'label'       => __( 'AxleMile Delivery Calculator', 'axlemile-bulk-delivery-calculator' ),
					'description' => __( 'Always show the bulk delivery calculator on this product page.', 'axlemile-bulk-delivery-calculator' ),
					'value'       => ( 'yes' === $show_calc ) ? 'yes' : 'no',
				)
			);
		}

		if ( function_exists( 'woocommerce_wp_select' ) ) {
			woocommerce_wp_select(
				array(
					'id'          => self::META_MATERIAL_ID,
					'label'       => __( 'AxleMile Material SKU', 'axlemile-bulk-delivery-calculator' ),
					'description' => __( 'Links this WooCommerce product to a material SKU for both the product calculator and live checkout dump-truck shipping rates.', 'axlemile-bulk-delivery-calculator' ),
					'desc_tip'    => true,
					'value'       => (string) $material_id,
					'options'     => $material_options,
				)
			);

			woocommerce_wp_select(
				array(
					'id'          => self::META_WC_UNIT,
					'label'       => __( 'Checkout Bulk Unit', 'axlemile-bulk-delivery-calculator' ),
					'description' => __( 'Unit represented by 1 item in the WooCommerce cart when calculating checkout dump-truck rates.', 'axlemile-bulk-delivery-calculator' ),
					'desc_tip'    => true,
					'value'       => '' !== (string) $wc_unit ? (string) $wc_unit : 'use_sku',
					'options'     => $unit_options,
				)
			);
		}

		if ( function_exists( 'woocommerce_wp_text_input' ) ) {
			woocommerce_wp_text_input(
				array(
					'id'                => self::META_WC_QTY_PER_ITEM,
					'label'             => __( 'Bulk Quantity per Cart Item', 'axlemile-bulk-delivery-calculator' ),
					'description'       => __( 'Amount of bulk material (tons, cubic yards, or cords) per 1 WooCommerce cart quantity. Default is 1 (use 0.5 for half-yard bags/scoops).', 'axlemile-bulk-delivery-calculator' ),
					'desc_tip'          => true,
					'type'              => 'number',
					'placeholder'       => '1',
					'value'             => ( is_numeric( $qty_per_item ) && (float) $qty_per_item > 0 ) ? (string) $qty_per_item : '',
					'custom_attributes' => array(
						'min'  => '0.01',
						'max'  => '500',
						'step' => '0.01',
					),
				)
			);
		}

		echo '</div>';
	}

	/**
	 * Save per-product checkbox and optional material override with nonce and capability verification.
	 *
	 * @param int $post_id Product post ID.
	 */
	public static function save_product_meta_fields( $post_id ) {
		if ( ! isset( $_POST['axlemile_wc_product_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['axlemile_wc_product_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'axlemile_wc_product_meta' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$show_calc = isset( $_POST[ self::META_SHOW_CALC ] ) ? 'yes' : 'no';
		update_post_meta( $post_id, self::META_SHOW_CALC, $show_calc );

		$material_id = isset( $_POST[ self::META_MATERIAL_ID ] ) ? sanitize_title( wp_unslash( $_POST[ self::META_MATERIAL_ID ] ) ) : '';
		if ( '' !== $material_id ) {
			update_post_meta( $post_id, self::META_MATERIAL_ID, $material_id );
		} else {
			delete_post_meta( $post_id, self::META_MATERIAL_ID );
		}

		$allowed_units = array( 'use_sku', 'ton', 'cu_yd', 'cord' );
		$wc_unit       = isset( $_POST[ self::META_WC_UNIT ] ) ? sanitize_key( wp_unslash( $_POST[ self::META_WC_UNIT ] ) ) : 'use_sku';
		if ( in_array( $wc_unit, $allowed_units, true ) && 'use_sku' !== $wc_unit ) {
			update_post_meta( $post_id, self::META_WC_UNIT, $wc_unit );
		} else {
			delete_post_meta( $post_id, self::META_WC_UNIT );
		}

		$raw_qty = isset( $_POST[ self::META_WC_QTY_PER_ITEM ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::META_WC_QTY_PER_ITEM ] ) ) : '';
		if ( '' !== $raw_qty && is_numeric( $raw_qty ) && (float) $raw_qty > 0.0 ) {
			$clean_qty = max( 0.01, min( 500.0, round( (float) $raw_qty, 4 ) ) );
			update_post_meta( $post_id, self::META_WC_QTY_PER_ITEM, (string) $clean_qty );
		} else {
			delete_post_meta( $post_id, self::META_WC_QTY_PER_ITEM );
		}
	}

	/**
	 * Determine whether the calculator should appear for a specific WooCommerce product ID.
	 *
	 * @param int   $product_id Product post ID.
	 * @param array $settings   Plugin settings array.
	 * @return bool
	 */
	public static function should_show_for_product( $product_id, $settings ) {
		$per_product = get_post_meta( $product_id, self::META_SHOW_CALC, true );
		if ( 'yes' === $per_product ) {
			return true;
		}

		if ( empty( $settings['wc_enabled'] ) ) {
			return false;
		}

		$raw_categories = isset( $settings['wc_categories'] ) ? trim( (string) $settings['wc_categories'] ) : '';
		if ( '' === $raw_categories ) {
			return true;
		}

		$slugs = array_filter(
			array_map(
				'trim',
				explode( ',', $raw_categories )
			)
		);

		if ( empty( $slugs ) ) {
			return true;
		}

		return has_term( $slugs, 'product_cat', $product_id );
	}

	/**
	 * Render calculator on qualifying WooCommerce single product pages.
	 */
	public static function maybe_render_on_product_page() {
		global $product;

		if ( ! $product || ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return;
		}

		$product_id = (int) $product->get_id();
		$settings   = AxleMile_BDC_Settings::get_settings();

		if ( ! self::should_show_for_product( $product_id, $settings ) ) {
			return;
		}

		$material_id = (string) get_post_meta( $product_id, self::META_MATERIAL_ID, true );

		$rendered_calculator = AxleMile_BDC_Calculator::render_shortcode(
			array(
				'material' => $material_id,
			)
		);

		echo '<div class="axlemile-wc-wrap">';
		// Output of render_shortcode is fully escaped internally.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $rendered_calculator;
		echo '</div>';
	}
}
