<?php
/**
 * Native WooCommerce Multi-Truck Road-Mile Bulk Delivery Shipping Method.
 *
 * Compatible with WooCommerce Shipping Zones, HPOS (Custom Order Tables),
 * Classic Checkout, and Cart/Checkout Blocks (Store API).
 *
 * @package AxleMile_Bulk_Delivery_Calculator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_Shipping_Method' ) ) {
	return;
}

/**
 * Calculates live multi-truck dump delivery shipping rates in WooCommerce checkout.
 */
class AxleMile_BDC_WC_Shipping_Method extends WC_Shipping_Method {

	/**
	 * Default method title.
	 *
	 * @var string
	 */
	const DEFAULT_TITLE = 'Bulk Dump-Truck Delivery';

	/**
	 * Show all eligible fleet trucks ('yes') or cheapest legal truck ('no').
	 *
	 * @var string
	 */
	public $show_all_trucks = 'no';

	/**
	 * Require at least one AxleMile-configured bulk product in cart ('yes'/'no').
	 *
	 * @var string
	 */
	public $require_bulk_product = 'no';

	/**
	 * Fallback density in lbs per cubic yard for products without a linked SKU.
	 *
	 * @var float
	 */
	public $fallback_lbs_per_yd = 2700.0;

	/**
	 * Constructor.
	 *
	 * @param int $instance_id Shipping zone instance ID.
	 */
	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'axlemile_bulk_delivery';
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = __( 'AxleMile Bulk Dump-Truck Delivery', 'axlemile-bulk-delivery-calculator' );
		$this->method_description = __( 'Calculates multi-truck dump delivery rates by road miles, material density, payload weight, bed volume, and multi-material splits.', 'axlemile-bulk-delivery-calculator' );
		$this->supports           = array(
			'shipping-zones',
			'instance-settings',
			'instance-settings-modal',
		);

		$this->init();
	}

	/**
	 * Initialize instance form fields and saved settings.
	 */
	public function init() {
		$this->init_form_fields();
		$this->init_settings();

		$this->title                = (string) $this->get_option( 'title', self::DEFAULT_TITLE );
		$this->show_all_trucks      = ( 'yes' === $this->get_option( 'show_all_trucks', 'no' ) ) ? 'yes' : 'no';
		$this->require_bulk_product = ( 'yes' === $this->get_option( 'require_bulk_product', 'no' ) ) ? 'yes' : 'no';
		$raw_density                = (float) $this->get_option( 'fallback_lbs_per_yd', 2700 );
		$this->fallback_lbs_per_yd  = max( 100.0, min( 20000.0, $raw_density > 0 ? $raw_density : 2700.0 ) );
		$this->tax_status           = ( 'none' === $this->get_option( 'tax_status', 'taxable' ) ) ? 'none' : 'taxable';

		add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Define WooCommerce Shipping Zone instance settings fields.
	 */
	public function init_form_fields() {
		$this->instance_form_fields = array(
			'title'                => array(
				'title'       => __( 'Method Title', 'axlemile-bulk-delivery-calculator' ),
				'type'        => 'text',
				'description' => __( 'Label shown to customers if customized (truck name, distance, and trip count are shown automatically).', 'axlemile-bulk-delivery-calculator' ),
				'default'     => __( 'Bulk Dump-Truck Delivery', 'axlemile-bulk-delivery-calculator' ),
				'desc_tip'    => true,
			),
			'show_all_trucks'      => array(
				'title'       => __( 'Fleet Rate Display', 'axlemile-bulk-delivery-calculator' ),
				'type'        => 'checkbox',
				'label'       => __( 'Show all eligible fleet trucks at checkout', 'axlemile-bulk-delivery-calculator' ),
				'description' => __( 'When unchecked, checkout displays the lowest-cost legal truck automatically. When checked, buyers can pick among all eligible fleet trucks (useful for narrow driveways).', 'axlemile-bulk-delivery-calculator' ),
				'default'     => 'no',
				'desc_tip'    => true,
			),
			'require_bulk_product' => array(
				'title'       => __( 'Bulk Product Filter', 'axlemile-bulk-delivery-calculator' ),
				'type'        => 'checkbox',
				'label'       => __( 'Only activate when cart contains an AxleMile-configured bulk product', 'axlemile-bulk-delivery-calculator' ),
				'description' => __( 'Leave unchecked to fall back to standard WooCommerce product weight and fallback density so you can test checkout immediately.', 'axlemile-bulk-delivery-calculator' ),
				'default'     => 'no',
				'desc_tip'    => true,
			),
			'fallback_lbs_per_yd'  => array(
				'title'             => __( 'Fallback Density (lbs/cu yd)', 'axlemile-bulk-delivery-calculator' ),
				'type'              => 'number',
				'description'       => __( 'Density in pounds per cubic yard used when a cart product is not linked to an AxleMile material SKU (default 2700 lb/cu yd for crushed stone/sand).', 'axlemile-bulk-delivery-calculator' ),
				'default'           => '2700',
				'desc_tip'          => true,
				'custom_attributes' => array(
					'min'  => '100',
					'max'  => '20000',
					'step' => '1',
				),
			),
			'tax_status'           => array(
				'title'   => __( 'Tax Status', 'axlemile-bulk-delivery-calculator' ),
				'type'    => 'select',
				'class'   => 'wc-enhanced-select',
				'default' => 'taxable',
				'options' => array(
					'taxable' => __( 'Taxable', 'axlemile-bulk-delivery-calculator' ),
					'none'    => __( 'None', 'axlemile-bulk-delivery-calculator' ),
				),
			),
		);
	}

	/**
	 * Convert a WooCommerce product weight value into US pounds (lbs).
	 *
	 * @param float $weight Raw product weight in store unit.
	 * @return float
	 */
	public static function weight_to_lbs( $weight ) {
		$val = max( 0.0, (float) $weight );
		if ( $val <= 0.0 ) {
			return 0.0;
		}
		if ( function_exists( 'wc_get_weight' ) ) {
			return max( 0.0, (float) wc_get_weight( $val, 'lbs' ) );
		}
		$unit = strtolower( (string) get_option( 'woocommerce_weight_unit', 'lbs' ) );
		switch ( $unit ) {
			case 'kg':
				return $val * 2.2046226218;
			case 'g':
				return $val * 0.0022046226;
			case 'oz':
				return $val / 16.0;
			default:
				return $val;
		}
	}

	/**
	 * Read product meta cleanly, falling back to parent product ID for variations.
	 *
	 * @param object $product WooCommerce product or variation object.
	 * @param string $key     Meta key.
	 * @return mixed
	 */
	private static function get_product_meta_with_parent_fallback( $product, $key ) {
		$product_id = method_exists( $product, 'get_id' ) ? (int) $product->get_id() : 0;
		$value      = $product_id > 0 ? get_post_meta( $product_id, $key, true ) : '';

		if ( '' === $value && method_exists( $product, 'get_parent_id' ) ) {
			$parent_id = (int) $product->get_parent_id();
			if ( $parent_id > 0 ) {
				$value = get_post_meta( $parent_id, $key, true );
			}
		}

		return $value;
	}

	/**
	 * Aggregate a WooCommerce shipping package into total weight (lbs), cubic yards,
	 * and distinct bulk material count.
	 *
	 * @param array $package              WooCommerce shipping package.
	 * @param array $settings             AxleMile plugin settings.
	 * @param float $fallback_lbs_per_yd  Fallback material density in lbs/cu yd.
	 * @param bool  $require_bulk_product Whether at least one AxleMile-configured product is required.
	 * @return array
	 */
	public static function aggregate_package_load( $package, $settings, $fallback_lbs_per_yd = 2700.0, $require_bulk_product = false ) {
		$contents         = ( isset( $package['contents'] ) && is_array( $package['contents'] ) ) ? $package['contents'] : array();
		$materials        = ( isset( $settings['materials'] ) && is_array( $settings['materials'] ) ) ? $settings['materials'] : array();
		$fallback_density = max( 100.0, min( 20000.0, (float) $fallback_lbs_per_yd ) );

		$total_weight_lbs  = 0.0;
		$total_cubic_yards = 0.0;
		$has_bulk_product  = false;
		$material_buckets  = array();
		$shippable_items   = 0;

		foreach ( $contents as $item ) {
			if ( ! is_array( $item ) || empty( $item['data'] ) || ! is_object( $item['data'] ) ) {
				continue;
			}

			$product = $item['data'];
			if ( method_exists( $product, 'needs_shipping' ) && ! $product->needs_shipping() ) {
				continue;
			}
			if ( method_exists( $product, 'is_virtual' ) && $product->is_virtual() ) {
				continue;
			}

			$qty = isset( $item['quantity'] ) ? max( 0.0, (float) $item['quantity'] ) : 0.0;
			if ( $qty <= 0.0 ) {
				continue;
			}

			++$shippable_items;

			$base_id = ( method_exists( $product, 'get_parent_id' ) && (int) $product->get_parent_id() > 0 )
				? (int) $product->get_parent_id()
				: ( method_exists( $product, 'get_id' ) ? (int) $product->get_id() : 0 );

			$material_id   = (string) self::get_product_meta_with_parent_fallback( $product, AxleMile_BDC_WooCommerce::META_MATERIAL_ID );
			$wc_unit       = (string) self::get_product_meta_with_parent_fallback( $product, AxleMile_BDC_WooCommerce::META_WC_UNIT );
			$qty_per_raw   = self::get_product_meta_with_parent_fallback( $product, AxleMile_BDC_WooCommerce::META_WC_QTY_PER_ITEM );
			$show_calc     = (string) self::get_product_meta_with_parent_fallback( $product, AxleMile_BDC_WooCommerce::META_SHOW_CALC );
			$qty_per_item  = ( is_numeric( $qty_per_raw ) && (float) $qty_per_raw > 0.0 ) ? (float) $qty_per_raw : 1.0;

			$linked_sku = ( '' !== $material_id ) ? AxleMile_BDC_Calculator::find_material( $materials, $material_id ) : null;
			$is_bulk    = (
				null !== $linked_sku
				|| in_array( $wc_unit, array( 'ton', 'cu_yd', 'cord' ), true )
				|| ( is_numeric( $qty_per_raw ) && (float) $qty_per_raw > 0.0 )
				|| 'yes' === $show_calc
			);

			if ( $is_bulk ) {
				$has_bulk_product = true;
			}

			if ( null !== $linked_sku ) {
				$effective_unit = in_array( $wc_unit, array( 'ton', 'cu_yd', 'cord' ), true )
					? $wc_unit
					: (string) $linked_sku['price_unit'];

				$conv = AxleMile_BDC_Calculator::convert_quantity( $linked_sku, $qty * $qty_per_item, $effective_unit );

				$total_weight_lbs  += ( $conv['weight_tons'] * 2000.0 );
				$total_cubic_yards += $conv['cubic_yards'];
				$material_buckets[ 'sku:' . strtolower( (string) $linked_sku['id'] ) ] = true;
				continue;
			}

			if ( in_array( $wc_unit, array( 'ton', 'cu_yd', 'cord' ), true ) ) {
				$synthetic_material = array(
					'lbs_per_cu_yd' => ( 'cord' === $wc_unit ) ? 3500.0 : $fallback_density,
					'price_unit'    => $wc_unit,
				);
				$conv = AxleMile_BDC_Calculator::convert_quantity( $synthetic_material, $qty * $qty_per_item, $wc_unit );

				$total_weight_lbs  += ( $conv['weight_tons'] * 2000.0 );
				$total_cubic_yards += $conv['cubic_yards'];
				$material_buckets[ 'product:' . $base_id ] = true;
				continue;
			}

			// Fallback mode: standard WooCommerce product weight + fallback density.
			$raw_weight = method_exists( $product, 'get_weight' ) ? $product->get_weight() : '';
			$unit_lbs   = self::weight_to_lbs( $raw_weight );

			if ( $unit_lbs > 0.0 ) {
				$line_lbs = $unit_lbs * $qty;
				$line_yd  = $line_lbs / $fallback_density;
			} else {
				// Allow stores to test checkout immediately even on weightless draft products (1 item = 1 cu yd fallback).
				$line_yd  = $qty * $qty_per_item;
				$line_lbs = $line_yd * $fallback_density;
			}

			$total_weight_lbs  += $line_lbs;
			$total_cubic_yards += $line_yd;
			$material_buckets[ 'product:' . ( $base_id > 0 ? $base_id : $shippable_items ) ] = true;
		}

		if ( 0 === $shippable_items || ( $require_bulk_product && ! $has_bulk_product ) ) {
			return array(
				'eligible'           => false,
				'has_bulk_product'   => $has_bulk_product,
				'weight_lbs'         => 0.0,
				'weight_tons'        => 0.0,
				'cubic_yards'        => 0.0,
				'distinct_materials' => 0,
			);
		}

		if ( $total_weight_lbs <= 0.0 && $total_cubic_yards <= 0.0 ) {
			return array(
				'eligible'           => false,
				'has_bulk_product'   => $has_bulk_product,
				'weight_lbs'         => 0.0,
				'weight_tons'        => 0.0,
				'cubic_yards'        => 0.0,
				'distinct_materials' => 0,
			);
		}

		return array(
			'eligible'           => true,
			'has_bulk_product'   => $has_bulk_product,
			'weight_lbs'         => round( $total_weight_lbs, 2 ),
			'weight_tons'        => round( $total_weight_lbs / 2000.0, 2 ),
			'cubic_yards'        => round( $total_cubic_yards, 2 ),
			'distinct_materials' => max( 1, count( $material_buckets ) ),
		);
	}

	/**
	 * Extract a 5-digit US ZIP code from a WooCommerce destination postcode string.
	 *
	 * @param string $postcode Raw destination postcode (e.g. "43017" or "43017-1234").
	 * @return string 5-digit ZIP or empty string if invalid.
	 */
	public static function extract_us_zip( $postcode ) {
		$trimmed = trim( (string) $postcode );
		if ( preg_match( '/^(\d{5})(?:[-\s]\d{4})?$/', $trimmed, $matches ) ) {
			return $matches[1];
		}
		return '';
	}

	/**
	 * Render Shipping Zone method settings with an entitlement status notice when
	 * the AxleMile Cloud Key is not connected or has expired, plus a non-intrusive
	 * Done-For-You Staging Install callout bar when not on an active paid plan.
	 */
	public function admin_options() {
		$settings   = AxleMile_BDC_Settings::get_settings();
		$entitled   = class_exists( 'AxleMile_BDC_Cloud' ) && AxleMile_BDC_Cloud::has_active_checkout_entitlement( $settings );
		$cloud_plan = isset( $settings['cloud_plan'] ) && class_exists( 'AxleMile_BDC_Cloud' )
			? AxleMile_BDC_Cloud::sanitize_cloud_plan( $settings['cloud_plan'] )
			: 'none';
		$is_paid    = $entitled && in_array( $cloud_plan, array( 'starter', 'pro', 'agency' ), true );

		if ( ! $entitled ) {
			$has_key      = ! empty( $settings['cloud_api_key'] );
			$settings_url = function_exists( 'admin_url' )
				? admin_url( 'options-general.php?page=' . AxleMile_BDC_Settings::PAGE_SLUG )
				: 'options-general.php?page=axlemile-delivery';
			$portal_url   = $has_key ? 'https://www.axlemile.com/app' : 'https://www.axlemile.com/start';
			$portal_label = $has_key
				? __( 'Upgrade in Yard Portal', 'axlemile-bulk-delivery-calculator' )
				: __( 'Get 7-Day Staging Test Key', 'axlemile-bulk-delivery-calculator' );
			?>
			<div class="notice notice-warning inline" style="margin: 12px 0; padding: 12px 14px;">
				<p style="margin: 0 0 8px;">
					<strong>
						<?php
						echo $has_key
							? esc_html__( 'AxleMile Staging Key Expired: WooCommerce Checkout Rates Paused', 'axlemile-bulk-delivery-calculator' )
							: esc_html__( 'AxleMile Cloud Key Required for WooCommerce Checkout Rates', 'axlemile-bulk-delivery-calculator' );
						?>
					</strong>
				</p>
				<p style="margin: 0 0 10px;">
					<?php
					esc_html_e(
						'Live WooCommerce checkout shipping rates, automatic multi-truck load splits, and driveway drop-pin maps require an active AxleMile Cloud Key. Start with a 7-day staging test key (no credit card required), then Starter Annual ($490/yr), Starter + 48-Hr Done-For-You Staging Install ($789 total: $299 setup + $490/yr), Pro Annual ($990/yr, or $1,489 Multi-Yard DFY), or Agency 5-Site Bundle ($990/yr), always with 0% per-order fees and a 30-day 100% money-back guarantee. Your standalone [axlemile_calculator] page calculator stays free forever.',
						'axlemile-bulk-delivery-calculator'
					);
					?>
				</p>
				<p style="margin: 0; display: flex; flex-wrap: wrap; gap: 6px; align-items: center;">
					<a class="button button-primary" href="<?php echo esc_url( $settings_url ); ?>">
						<?php esc_html_e( 'Open Settings > AxleMile Delivery', 'axlemile-bulk-delivery-calculator' ); ?>
					</a>
					<a class="button button-secondary" href="<?php echo esc_url( $portal_url ); ?>" target="_blank" rel="noopener noreferrer">
						<?php echo esc_html( $portal_label ); ?>
					</a>
				</p>
			</div>
			<?php
		}

		if ( ! $is_paid ) {
			?>
			<div class="axlemile-dfy-callout" style="margin: 12px 0; padding: 12px 14px; background: #F6F8FA; border: 1px solid #D8E0EA; border-left: 4px solid #1447E6; border-radius: 6px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; color: #0C1421;">
				<div style="flex: 1 1 320px;">
					<strong style="display: block; margin-bottom: 2px; font-size: 13px; color: #0C1421;">
						<?php esc_html_e( 'Want AxleMile configured on your WooCommerce staging site in 48 hours?', 'axlemile-bulk-delivery-calculator' ); ?>
					</strong>
					<span style="font-size: 12px; color: #475569;">
						<?php esc_html_e( '$789 total ($299 setup + $490/yr Starter) with 0% per-order fees and a 30-day 100% money-back guarantee.', 'axlemile-bulk-delivery-calculator' ); ?>
					</span>
				</div>
				<div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
					<a class="button button-primary" href="<?php echo esc_url( 'https://www.axlemile.com/setup?utm_source=plugin' ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Book $789 48-Hr Done-For-You Install (30-Day Full Refund)', 'axlemile-bulk-delivery-calculator' ); ?>
					</a>
					<a class="button button-secondary" href="<?php echo esc_url( 'https://buy.stripe.com/00wcN5f0K2cS7EjeT02sM0k' ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Start $789 DFY Checkout', 'axlemile-bulk-delivery-calculator' ); ?>
					</a>
				</div>
			</div>
			<?php
		}

		$parent_class = get_parent_class( $this );
		if ( $parent_class && method_exists( $parent_class, 'admin_options' ) ) {
			parent::admin_options();
		}
	}

	/**
	 * Convert a Cloud API splitReason enum into a human-readable label.
	 *
	 * @param string $raw_reason         Raw splitReason from /api/wp/rate.
	 * @param int    $trips              Trip count.
	 * @param int    $distinct_materials Distinct bulk material count in cart.
	 * @return string
	 */
	private static function format_split_reason( $raw_reason, $trips, $distinct_materials ) {
		$reason = strtolower( trim( (string) $raw_reason ) );

		if ( '' === $reason || 'none' === $reason ) {
			return ( (int) $trips <= 1 ) ? 'Single trip' : 'Capacity limit';
		}

		if ( 'material_separation' === $reason ) {
			return sprintf( '%d distinct materials (separate dump beds)', max( 2, (int) $distinct_materials ) );
		}

		if ( 'weight' === $reason ) {
			return 'Weight limit';
		}

		if ( 'volume' === $reason ) {
			return 'Volume limit';
		}

		if ( 'both' === $reason ) {
			return 'Weight & volume';
		}

		return sanitize_text_field( (string) $raw_reason );
	}

	/**
	 * Calculate live multi-truck dump delivery shipping rate(s) for WooCommerce Checkout
	 * via AxleMile Cloud (/api/wp/rate). Requires an active Cloud Key entitlement.
	 *
	 * @param array $package WooCommerce shipping package.
	 */
	public function calculate_shipping( $package = array() ) {
		$settings = AxleMile_BDC_Settings::get_settings();

		if ( isset( $settings['wc_shipping_enabled'] ) && ! $settings['wc_shipping_enabled'] ) {
			return;
		}

		// Gate WooCommerce checkout shipping rates strictly behind active AxleMile Cloud Key entitlement.
		if ( ! class_exists( 'AxleMile_BDC_Cloud' ) || ! AxleMile_BDC_Cloud::has_active_checkout_entitlement( $settings ) ) {
			return;
		}

		$country = isset( $package['destination']['country'] ) ? strtoupper( trim( (string) $package['destination']['country'] ) ) : 'US';
		if ( '' !== $country && 'US' !== $country ) {
			return;
		}

		$dest_postcode = isset( $package['destination']['postcode'] ) ? (string) $package['destination']['postcode'] : '';
		$dest_zip      = self::extract_us_zip( $dest_postcode );
		if ( '' === $dest_zip ) {
			return;
		}

		$load = self::aggregate_package_load(
			$package,
			$settings,
			$this->fallback_lbs_per_yd,
			'yes' === $this->require_bulk_product
		);

		if ( empty( $load['eligible'] ) ) {
			return;
		}

		$dest_address = isset( $package['destination']['address'] ) ? sanitize_text_field( (string) $package['destination']['address'] ) : '';
		if ( '' === $dest_address && isset( $package['destination']['address_1'] ) ) {
			$dest_address = sanitize_text_field( (string) $package['destination']['address_1'] );
		}
		$dest_city  = isset( $package['destination']['city'] ) ? sanitize_text_field( (string) $package['destination']['city'] ) : '';
		$dest_state = isset( $package['destination']['state'] ) ? sanitize_text_field( (string) $package['destination']['state'] ) : '';

		$rate_payload = array(
			'destinationZip'        => $dest_zip,
			'destinationAddress'    => $dest_address,
			'destinationCity'       => $dest_city,
			'destinationState'      => $dest_state,
			'weightLbs'             => (float) $load['weight_lbs'],
			'cubicYards'            => (float) $load['cubic_yards'],
			'distinctBulkMaterials' => (int) $load['distinct_materials'],
			'separateBulkMaterials' => true,
		);

		$cloud_rate = AxleMile_BDC_Cloud::calculate_cloud_rate( $rate_payload, $settings );
		if ( is_wp_error( $cloud_rate ) || ! is_array( $cloud_rate ) || empty( $cloud_rate['ok'] ) || empty( $cloud_rate['eligible'] ) ) {
			return;
		}

		if ( empty( $cloud_rate['selected'] ) || ! is_array( $cloud_rate['selected'] ) ) {
			return;
		}

		$selected       = $cloud_rate['selected'];
		$options_to_add = array( $selected );

		if ( 'yes' === $this->show_all_trucks && ! empty( $cloud_rate['alternatives'] ) && is_array( $cloud_rate['alternatives'] ) ) {
			$seen_ids = array();
			if ( isset( $selected['truckId'] ) && '' !== (string) $selected['truckId'] ) {
				$seen_ids[ (string) $selected['truckId'] ] = true;
			}
			foreach ( $cloud_rate['alternatives'] as $alt ) {
				if ( ! is_array( $alt ) ) {
					continue;
				}
				$alt_key = isset( $alt['truckId'] ) ? (string) $alt['truckId'] : '';
				if ( '' !== $alt_key && isset( $seen_ids[ $alt_key ] ) ) {
					continue;
				}
				if ( '' !== $alt_key ) {
					$seen_ids[ $alt_key ] = true;
				}
				$options_to_add[] = $alt;
			}
		}

		$custom_title     = trim( (string) $this->title );
		$use_custom_title = ( '' !== $custom_title && self::DEFAULT_TITLE !== $custom_title && 'no' === $this->show_all_trucks );
		$default_distance = isset( $cloud_rate['distanceMiles'] ) && is_numeric( $cloud_rate['distanceMiles'] ) ? max( 0.0, (float) $cloud_rate['distanceMiles'] ) : 0.0;
		$default_yard     = isset( $cloud_rate['originYardName'] ) ? sanitize_text_field( (string) $cloud_rate['originYardName'] ) : '';

		foreach ( $options_to_add as $idx => $opt ) {
			$truck_name = isset( $opt['truckName'] ) && '' !== trim( (string) $opt['truckName'] )
				? sanitize_text_field( (string) $opt['truckName'] )
				: __( 'Dump Truck', 'axlemile-bulk-delivery-calculator' );

			$raw_truck_id = isset( $opt['truckId'] ) && '' !== (string) $opt['truckId']
				? (string) $opt['truckId']
				: $truck_name . '-' . ( $idx + 1 );
			$truck_slug   = sanitize_title( $raw_truck_id );
			if ( '' === $truck_slug ) {
				$truck_slug = 'truck-' . ( $idx + 1 );
			}

			$trips          = isset( $opt['trips'] ) ? max( 1, (int) $opt['trips'] ) : 1;
			$distance_miles = isset( $opt['distanceMiles'] ) && is_numeric( $opt['distanceMiles'] )
				? max( 0.0, (float) $opt['distanceMiles'] )
				: $default_distance;
			$total_cents    = isset( $opt['totalCents'] ) && is_numeric( $opt['totalCents'] )
				? max( 0, (int) round( (float) $opt['totalCents'] ) )
				: 0;
			$cost           = round( $total_cents / 100.0, 2 );

			$raw_split    = isset( $opt['splitReason'] ) ? (string) $opt['splitReason'] : 'none';
			$split_label  = self::format_split_reason( $raw_split, $trips, (int) $load['distinct_materials'] );
			$origin_yard  = isset( $opt['originYardName'] ) && '' !== trim( (string) $opt['originYardName'] )
				? sanitize_text_field( (string) $opt['originYardName'] )
				: $default_yard;

			$trip_word = ( 1 === $trips )
				? __( 'trip', 'axlemile-bulk-delivery-calculator' )
				: __( 'trips', 'axlemile-bulk-delivery-calculator' );
			$miles_str = number_format( $distance_miles, 1 );

			if ( $use_custom_title ) {
				$label = sprintf(
					/* translators: 1: Custom shipping title, 2: Truck name, 3: Distance miles, 4: Trip count, 5: trip/trips */
					__( '%1$s: %2$s (%3$s mi, %4$d %5$s)', 'axlemile-bulk-delivery-calculator' ),
					$custom_title,
					$truck_name,
					$miles_str,
					$trips,
					$trip_word
				);
			} else {
				$label = sprintf(
					/* translators: 1: Truck name, 2: Distance miles, 3: Trip count, 4: trip/trips */
					__( '%1$s Delivery (%2$s mi, %3$d %4$s)', 'axlemile-bulk-delivery-calculator' ),
					$truck_name,
					$miles_str,
					$trips,
					$trip_word
				);
			}

			$meta_data = array(
				'Truck'                   => $truck_name,
				'Distance'                => $miles_str . ' mi',
				'Trips'                   => (string) $trips,
				'Split Reason'            => $split_label,
				'Estimated Weight'        => number_format( (float) $load['weight_tons'], 2 ) . ' tons (' . number_format( (float) $load['weight_lbs'], 0 ) . ' lbs)',
				'Estimated Volume'        => number_format( (float) $load['cubic_yards'], 2 ) . ' cu yd',
				'_axlemile_truck'         => $truck_name,
				'_axlemile_truck_id'      => $truck_slug,
				'_axlemile_trips'         => (string) $trips,
				'_axlemile_distance_miles'=> number_format( $distance_miles, 1, '.', '' ),
				'_axlemile_weight_lbs'    => number_format( (float) $load['weight_lbs'], 2, '.', '' ),
				'_axlemile_cubic_yards'   => number_format( (float) $load['cubic_yards'], 2, '.', '' ),
				'_axlemile_split_reason'  => $split_label,
			);

			if ( '' !== $origin_yard ) {
				$meta_data['Origin Yard']           = $origin_yard;
				$meta_data['_axlemile_origin_yard'] = $origin_yard;
			}

			$rate = array(
				'id'        => $this->get_rate_id( $truck_slug ),
				'label'     => $label,
				'cost'      => $cost,
				'taxes'     => ( 'none' === $this->tax_status ) ? false : '',
				'package'   => $package,
				'meta_data' => $meta_data,
			);

			$this->add_rate( $rate );
		}
	}
}
