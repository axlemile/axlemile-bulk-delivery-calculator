<?php
/**
 * Core bulk material calculation engine, shortcode, and Gutenberg block renderer.
 *
 * @package AxleMile_Bulk_Delivery_Calculator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure PHP bulk density, multi-truck optimization, and widget rendering class.
 */
class AxleMile_BDC_Calculator {

	/**
	 * Exact cubic yards in one full firewood cord (128 cu ft / 27).
	 *
	 * @var float
	 */
	const CUBIC_YARDS_PER_CORD = 4.7407407407407405;

	/**
	 * Floating-point epsilon used for trip ceiling boundaries.
	 *
	 * @var float
	 */
	const FLOAT_EPSILON = 1e-9;

	/**
	 * Counter for multiple calculator instances on one page.
	 *
	 * @var int
	 */
	private static $instance_counter = 0;

	/**
	 * Register frontend assets, shortcode, and Gutenberg block.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_assets_shortcode_and_block' ) );
	}

	/**
	 * Register local CSS/JS assets, [axlemile_calculator] shortcode, and Gutenberg block.
	 */
	public static function register_assets_shortcode_and_block() {
		wp_register_style(
			'axlemile-calc',
			AXLEMILE_BDC_PLUGIN_URL . 'assets/axlemile-calc.css',
			array(),
			AXLEMILE_BDC_VERSION
		);

		wp_register_script(
			'axlemile-calc',
			AXLEMILE_BDC_PLUGIN_URL . 'assets/axlemile-calc.js',
			array(),
			AXLEMILE_BDC_VERSION,
			true
		);

		add_shortcode( 'axlemile_calculator', array( __CLASS__, 'render_shortcode' ) );

		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'axlemile-block-editor',
			AXLEMILE_BDC_PLUGIN_URL . 'assets/axlemile-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			AXLEMILE_BDC_VERSION,
			true
		);

		$settings      = AxleMile_BDC_Settings::get_settings();
		$material_opts = array(
			array(
				'label' => __( 'Default (first configured SKU)', 'axlemile-bulk-delivery-calculator' ),
				'value' => '',
			),
		);

		foreach ( $settings['materials'] as $mat ) {
			$material_opts[] = array(
				'label' => $mat['name'],
				'value' => $mat['id'],
			);
		}

		wp_localize_script(
			'axlemile-block-editor',
			'axlemileBlockData',
			array(
				'materials' => $material_opts,
			)
		);

		register_block_type(
			'axlemile/bulk-delivery-calculator',
			array(
				'api_version'     => 3,
				'editor_script'   => 'axlemile-block-editor',
				'style'           => 'axlemile-calc',
				'render_callback' => array( __CLASS__, 'render_block' ),
				'attributes'      => array(
					'title'     => array(
						'type'    => 'string',
						'default' => '',
					),
					'material'  => array(
						'type'    => 'string',
						'default' => '',
					),
					'accent'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'originZip' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Ceiling division safe against IEEE-754 floating-point boundary jitter.
	 *
	 * @param float $numerator   Load weight or volume.
	 * @param float $denominator Truck max weight or volume.
	 * @return int
	 */
	public static function ceil_safe( $numerator, $denominator ) {
		if ( $denominator <= 0 ) {
			return 1;
		}
		$ratio   = $numerator / $denominator;
		$nearest = round( $ratio );
		if ( abs( $ratio - $nearest ) < self::FLOAT_EPSILON ) {
			return max( 1, (int) $nearest );
		}
		return max( 1, (int) ceil( $ratio ) );
	}

	/**
	 * Locate a configured material by id or name.
	 *
	 * @param array  $materials Material list.
	 * @param string $needle    Slug or name.
	 * @return array|null
	 */
	public static function find_material( $materials, $needle ) {
		if ( empty( $materials ) || ! is_array( $materials ) ) {
			return null;
		}

		$needle_trimmed = trim( (string) $needle );
		if ( '' === $needle_trimmed ) {
			return $materials[0];
		}

		$needle_lower = strtolower( $needle_trimmed );

		foreach ( $materials as $mat ) {
			if ( isset( $mat['id'] ) && strtolower( (string) $mat['id'] ) === $needle_lower ) {
				return $mat;
			}
		}

		foreach ( $materials as $mat ) {
			if ( isset( $mat['name'] ) && strtolower( trim( (string) $mat['name'] ) ) === $needle_lower ) {
				return $mat;
			}
		}

		return null;
	}

	/**
	 * Convert quantity and input unit to weight (tons), volume (cu yd), and cords.
	 *
	 * @param array  $material   Material SKU array.
	 * @param float  $quantity   Positive load quantity.
	 * @param string $input_unit 'ton', 'cu_yd', or 'cord'.
	 * @return array
	 */
	public static function convert_quantity( $material, $quantity, $input_unit ) {
		$density    = max( 100.0, (float) $material['lbs_per_cu_yd'] );
		$price_unit = isset( $material['price_unit'] ) ? (string) $material['price_unit'] : 'ton';
		$qty        = max( 0.0, (float) $quantity );

		if ( 'cord' === $price_unit ) {
			$cords       = $qty;
			$weight_tons = ( $cords * $density ) / 2000.0;
			$cubic_yards = $cords * self::CUBIC_YARDS_PER_CORD;
			$unit_used   = 'cord';
		} elseif ( 'cu_yd' === $input_unit ) {
			$cords       = 0.0;
			$cubic_yards = $qty;
			$weight_tons = ( $cubic_yards * $density ) / 2000.0;
			$unit_used   = 'cu_yd';
		} else {
			$cords       = 0.0;
			$weight_tons = $qty;
			$cubic_yards = ( $weight_tons * 2000.0 ) / $density;
			$unit_used   = 'ton';
		}

		return array(
			'quantity'    => $qty,
			'input_unit'  => $unit_used,
			'weight_tons' => $weight_tons,
			'cubic_yards' => $cubic_yards,
			'cords'       => $cords,
		);
	}

	/**
	 * Calculate cubic yards and tons from rectangular L (ft) x W (ft) x Depth (in).
	 *
	 * @param float $length_ft     Length in feet.
	 * @param float $width_ft      Width in feet.
	 * @param float $depth_in      Depth in inches.
	 * @param float $lbs_per_cu_yd Material density in pounds per cubic yard.
	 * @return array
	 */
	public static function calculate_coverage( $length_ft, $width_ft, $depth_in, $lbs_per_cu_yd ) {
		$length      = max( 0.0, (float) $length_ft );
		$width       = max( 0.0, (float) $width_ft );
		$depth       = max( 0.0, (float) $depth_in );
		$density     = max( 100.0, (float) $lbs_per_cu_yd );
		$cubic_feet  = $length * $width * ( $depth / 12.0 );
		$cubic_yards = $cubic_feet / 27.0;
		$weight_tons = ( $cubic_yards * $density ) / 2000.0;

		return array(
			'cubic_feet'  => round( $cubic_feet, 2 ),
			'cubic_yards' => round( $cubic_yards, 2 ),
			'weight_tons' => round( $weight_tons, 2 ),
		);
	}

	/**
	 * Evaluate multi-truck dump delivery options for a raw bulk load (weight, volume, distance, distinct materials).
	 *
	 * Shared by both the standalone calculator and the WooCommerce Shipping Method.
	 *
	 * @param float  $weight_lbs         Total load weight in US pounds (>= 0).
	 * @param float  $cubic_yards        Total load volume in cubic yards (>= 0).
	 * @param float  $distance_miles     Road-mile driving distance (>= 0).
	 * @param array  $fleet              Configured dump truck fleet array.
	 * @param int    $distinct_materials Number of distinct bulk materials (minimum separate dump beds/trips).
	 * @param string $preferred_truck_id Optional truck ID selected by buyer.
	 * @param float  $material_cost      Optional material subtotal added to each truck's total_cost.
	 * @return array
	 */
	public static function calculate_quote_for_load( $weight_lbs, $cubic_yards, $distance_miles, $fleet, $distinct_materials = 1, $preferred_truck_id = '', $material_cost = 0.0 ) {
		$lbs   = (float) $weight_lbs;
		$yards = (float) $cubic_yards;
		$miles = (float) $distance_miles;

		if ( ! is_finite( $lbs ) || ! is_finite( $yards ) || $lbs < 0 || $yards < 0 || ( $lbs <= 0 && $yards <= 0 ) ) {
			return array(
				'ok'         => false,
				'error_code' => 'invalid_load',
				'message'    => 'Load weight or volume must be greater than zero.',
			);
		}

		if ( $miles < 0 || ! is_finite( $miles ) ) {
			return array(
				'ok'         => false,
				'error_code' => 'invalid_distance',
				'message'    => 'Delivery distance must be zero or greater.',
			);
		}

		if ( empty( $fleet ) || ! is_array( $fleet ) ) {
			return array(
				'ok'         => false,
				'error_code' => 'empty_fleet',
				'message'    => 'No dump trucks are configured for this yard.',
			);
		}

		$weight_tons        = $lbs / 2000.0;
		$min_material_trips = max( 1, (int) $distinct_materials );
		$mat_cost           = max( 0.0, round( (float) $material_cost, 2 ) );

		$eligible         = array();
		$ineligible       = array();
		$max_fleet_radius = 0.0;

		foreach ( $fleet as $truck ) {
			$max_tons   = max( 0.5, (float) $truck['max_tons'] );
			$max_yards  = max( 0.5, (float) $truck['max_yards'] );
			$base_fee   = max( 0.0, (float) $truck['base_fee'] );
			$per_mile   = max( 0.0, (float) $truck['per_mile'] );
			$free_miles = max( 0.0, (float) $truck['free_miles'] );
			$max_radius = max( 1.0, (float) $truck['max_radius'] );

			if ( $max_radius > $max_fleet_radius ) {
				$max_fleet_radius = $max_radius;
			}

			if ( $miles > $max_radius ) {
				$ineligible[] = array(
					'truck_id'          => (string) $truck['id'],
					'truck_name'        => (string) $truck['name'],
					'max_tons'          => $max_tons,
					'max_yards'         => $max_yards,
					'base_fee'          => $base_fee,
					'per_mile'          => $per_mile,
					'free_miles'        => $free_miles,
					'max_radius'        => $max_radius,
					'eligible'          => false,
					'ineligible_reason' => sprintf( 'Outside %s mi radius', self::format_clean_number( $max_radius ) ),
				);
				continue;
			}

			$trips_by_weight = ( $weight_tons > 0.0 ) ? self::ceil_safe( $weight_tons, $max_tons ) : 0;
			$trips_by_volume = ( $yards > 0.0 ) ? self::ceil_safe( $yards, $max_yards ) : 0;
			$capacity_trips  = max( 1, $trips_by_weight, $trips_by_volume );
			$trips           = max( $capacity_trips, $min_material_trips );

			if ( $min_material_trips > $capacity_trips ) {
				$binding_limit = 'materials';
			} elseif ( $trips_by_weight > $trips_by_volume ) {
				$binding_limit = 'weight';
			} elseif ( $trips_by_volume > $trips_by_weight ) {
				$binding_limit = 'volume';
			} else {
				$weight_ratio = $weight_tons / ( $trips * $max_tons );
				$volume_ratio = $yards / ( $trips * $max_yards );
				if ( $weight_ratio > $volume_ratio + 1e-6 ) {
					$binding_limit = 'weight';
				} elseif ( $volume_ratio > $weight_ratio + 1e-6 ) {
					$binding_limit = 'volume';
				} else {
					$binding_limit = 'both';
				}
			}

			if ( 1 === $trips ) {
				$split_reason = 'Single trip';
			} elseif ( 'materials' === $binding_limit ) {
				$split_reason = sprintf( '%d distinct materials require separate dump beds', $min_material_trips );
			} elseif ( 'weight' === $binding_limit ) {
				$split_reason = 'Split by legal payload weight';
			} elseif ( 'volume' === $binding_limit ) {
				$split_reason = 'Split by truck bed volume';
			} else {
				$split_reason = 'Split by payload weight and bed volume';
			}

			$billable_miles = max( 0.0, $miles - $free_miles );
			$raw_trip_cost  = $base_fee + ( $billable_miles * $per_mile );
			$cost_per_trip  = round( $raw_trip_cost, 2 );
			$delivery_cost  = round( $trips * $raw_trip_cost, 2 );
			$total_cost     = round( $mat_cost + $delivery_cost, 2 );

			$eligible[] = array(
				'truck_id'        => (string) $truck['id'],
				'truck_name'      => (string) $truck['name'],
				'max_tons'        => $max_tons,
				'max_yards'       => $max_yards,
				'base_fee'        => $base_fee,
				'per_mile'        => $per_mile,
				'free_miles'      => $free_miles,
				'max_radius'      => $max_radius,
				'eligible'        => true,
				'trips'           => $trips,
				'trips_by_weight' => max( 1, $trips_by_weight ),
				'trips_by_volume' => max( 1, $trips_by_volume ),
				'binding_limit'   => $binding_limit,
				'split_reason'    => $split_reason,
				'billable_miles'  => round( $billable_miles, 2 ),
				'cost_per_trip'   => $cost_per_trip,
				'delivery_cost'   => $delivery_cost,
				'total_cost'      => $total_cost,
			);
		}

		if ( empty( $eligible ) ) {
			return array(
				'ok'               => false,
				'error_code'       => 'out_of_radius',
				'message'          => sprintf(
					'Delivery distance (%s mi) exceeds our maximum service radius of %s miles.',
					self::format_clean_number( round( $miles, 1 ) ),
					self::format_clean_number( $max_fleet_radius )
				),
				'distance_miles'   => round( $miles, 1 ),
				'max_fleet_radius' => $max_fleet_radius,
				'fleet_options'    => $ineligible,
			);
		}

		usort(
			$eligible,
			function ( $a, $b ) {
				if ( abs( $a['delivery_cost'] - $b['delivery_cost'] ) > 0.0001 ) {
					return ( $a['delivery_cost'] < $b['delivery_cost'] ) ? -1 : 1;
				}
				if ( $a['trips'] !== $b['trips'] ) {
					return ( $a['trips'] < $b['trips'] ) ? -1 : 1;
				}
				if ( abs( $a['max_tons'] - $b['max_tons'] ) > 0.0001 ) {
					return ( $a['max_tons'] < $b['max_tons'] ) ? -1 : 1;
				}
				return 0;
			}
		);

		$recommended = $eligible[0];
		$selected    = $recommended;

		if ( '' !== trim( (string) $preferred_truck_id ) ) {
			$pref_lower = strtolower( trim( (string) $preferred_truck_id ) );
			foreach ( $eligible as $opt ) {
				if ( strtolower( $opt['truck_id'] ) === $pref_lower ) {
					$selected = $opt;
					break;
				}
			}
		}

		$savings_vs_next = 0.0;
		if ( count( $eligible ) > 1 ) {
			$savings_vs_next = round( $eligible[1]['delivery_cost'] - $recommended['delivery_cost'], 2 );
		}

		return array(
			'ok'                 => true,
			'distance_miles'     => round( $miles, 1 ),
			'distinct_materials' => $min_material_trips,
			'weight_lbs'         => round( $lbs, 2 ),
			'weight_tons'        => round( $weight_tons, 2 ),
			'cubic_yards'        => round( $yards, 2 ),
			'recommended'        => $recommended,
			'selected'           => $selected,
			'savings_vs_next'    => $savings_vs_next,
			'fleet_options'      => array_merge( $eligible, $ineligible ),
		);
	}

	/**
	 * Run the complete multi-truck optimization and pricing engine.
	 *
	 * @param array  $settings           Plugin settings array containing materials and fleet.
	 * @param string $material_id        Selected material SKU id or name.
	 * @param float  $quantity           Requested quantity (> 0).
	 * @param string $input_unit         Requested input unit ('ton', 'cu_yd', or 'cord').
	 * @param float  $distance_miles     Road-mile driving distance (>= 0).
	 * @param string $preferred_truck_id Optional truck id selected by buyer from fleet comparison.
	 * @return array
	 */
	public static function calculate_quote( $settings, $material_id, $quantity, $input_unit, $distance_miles, $preferred_truck_id = '' ) {
		$materials = isset( $settings['materials'] ) && is_array( $settings['materials'] ) ? $settings['materials'] : array();
		$fleet     = isset( $settings['fleet'] ) && is_array( $settings['fleet'] ) ? $settings['fleet'] : array();

		$material = self::find_material( $materials, $material_id );
		if ( null === $material ) {
			return array(
				'ok'         => false,
				'error_code' => 'invalid_material',
				'message'    => 'Selected material SKU was not found.',
			);
		}

		$qty = (float) $quantity;
		if ( $qty <= 0 || ! is_finite( $qty ) ) {
			return array(
				'ok'         => false,
				'error_code' => 'invalid_quantity',
				'message'    => 'Please enter a quantity greater than zero.',
			);
		}

		$miles = (float) $distance_miles;
		if ( $miles < 0 || ! is_finite( $miles ) ) {
			return array(
				'ok'         => false,
				'error_code' => 'invalid_distance',
				'message'    => 'Delivery distance must be zero or greater.',
			);
		}

		if ( empty( $fleet ) ) {
			return array(
				'ok'         => false,
				'error_code' => 'empty_fleet',
				'message'    => 'No dump trucks are configured for this yard.',
			);
		}

		$load        = self::convert_quantity( $material, $qty, $input_unit );
		$weight_tons = $load['weight_tons'];
		$cubic_yards = $load['cubic_yards'];
		$cords       = $load['cords'];

		$unit_price         = isset( $material['unit_price'] ) ? max( 0.0, (float) $material['unit_price'] ) : 0.0;
		$has_material_price = ( $unit_price > 0.0 );
		$material_cost      = 0.0;

		if ( $has_material_price ) {
			if ( 'cord' === $material['price_unit'] ) {
				$material_cost = round( $cords * $unit_price, 2 );
			} elseif ( 'cu_yd' === $material['price_unit'] ) {
				$material_cost = round( $cubic_yards * $unit_price, 2 );
			} else {
				$material_cost = round( $weight_tons * $unit_price, 2 );
			}
		}

		$load_quote = self::calculate_quote_for_load(
			$weight_tons * 2000.0,
			$cubic_yards,
			$miles,
			$fleet,
			1,
			$preferred_truck_id,
			$material_cost
		);

		if ( empty( $load_quote['ok'] ) ) {
			return $load_quote;
		}

		return array(
			'ok'                 => true,
			'material'           => $material,
			'load'               => array(
				'quantity'    => round( $load['quantity'], 2 ),
				'input_unit'  => $load['input_unit'],
				'weight_tons' => round( $weight_tons, 2 ),
				'cubic_yards' => round( $cubic_yards, 2 ),
				'cords'       => round( $cords, 2 ),
			),
			'distance_miles'     => $load_quote['distance_miles'],
			'material_cost'      => $material_cost,
			'has_material_price' => $has_material_price,
			'recommended'        => $load_quote['recommended'],
			'selected'           => $load_quote['selected'],
			'savings_vs_next'    => $load_quote['savings_vs_next'],
			'fleet_options'      => $load_quote['fleet_options'],
		);
	}

	/**
	 * Format a numeric value without unnecessary trailing zeroes.
	 *
	 * @param float $num Number to format.
	 * @return string
	 */
	public static function format_clean_number( $num ) {
		$formatted = number_format( (float) $num, 2, '.', '' );
		return rtrim( rtrim( $formatted, '0' ), '.' );
	}

	/**
	 * Sign an origin ZIP shortcode override so AJAX rejects arbitrary spoofed origins.
	 *
	 * @param string $origin_zip 5-digit US ZIP.
	 * @return string
	 */
	public static function sign_origin_zip( $origin_zip ) {
		if ( ! function_exists( 'wp_hash' ) ) {
			return hash( 'sha256', 'axlemile_origin_' . $origin_zip );
		}
		return wp_hash( 'axlemile_origin_' . $origin_zip );
	}

	/**
	 * Format phone digits into a safe tel: href string.
	 *
	 * @param string $phone Raw display phone.
	 * @return string
	 */
	public static function format_tel_href( $phone ) {
		$digits = preg_replace( '/[^0-9\+]/', '', (string) $phone );
		return '' !== $digits ? 'tel:' . $digits : '';
	}

	/**
	 * Gutenberg block render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		$atts = array(
			'title'      => isset( $attributes['title'] ) ? $attributes['title'] : '',
			'material'   => isset( $attributes['material'] ) ? $attributes['material'] : '',
			'accent'     => isset( $attributes['accent'] ) ? $attributes['accent'] : '',
			'origin_zip' => isset( $attributes['originZip'] ) ? $attributes['originZip'] : '',
		);
		return self::render_shortcode( $atts );
	}

	/**
	 * Shortcode [axlemile_calculator] renderer.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_shortcode( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'title'      => '',
				'material'   => '',
				'accent'     => '',
				'origin_zip' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'axlemile_calculator'
		);

		$settings        = AxleMile_BDC_Settings::get_settings();
		$droppin_enabled = class_exists( 'AxleMile_BDC_DropPin' )
			? AxleMile_BDC_DropPin::is_droppin_active( $settings )
			: false;

		wp_enqueue_style( 'axlemile-calc' );
		wp_enqueue_script( 'axlemile-calc' );

		if ( $droppin_enabled && class_exists( 'AxleMile_BDC_DropPin' ) ) {
			AxleMile_BDC_DropPin::enqueue_assets();
		}

		++self::$instance_counter;
		$instance_id = 'axlemile-calc-' . self::$instance_counter;

		$title = trim( sanitize_text_field( $atts['title'] ) );
		if ( '' === $title ) {
			$title = __( 'Bulk Delivery Quote Calculator', 'axlemile-bulk-delivery-calculator' );
		}

		$accent_override = sanitize_hex_color( trim( (string) $atts['accent'] ) );
		$saved_accent    = sanitize_hex_color( isset( $settings['accent_color'] ) ? (string) $settings['accent_color'] : '' );
		$accent_color    = $accent_override ? strtoupper( $accent_override ) : ( $saved_accent ? strtoupper( $saved_accent ) : '#1447E6' );

		$origin_override = preg_replace( '/[^0-9]/', '', (string) $atts['origin_zip'] );
		$origin_zip      = ( 5 === strlen( $origin_override ) ) ? $origin_override : $settings['origin_zip'];
		$origin_sig      = ( 5 === strlen( $origin_zip ) ) ? self::sign_origin_zip( $origin_zip ) : '';

		$materials        = $settings['materials'];
		$initial_material = self::find_material( $materials, $atts['material'] );
		if ( null === $initial_material ) {
			$initial_material = $materials[0];
		}

		$tel_href = self::format_tel_href( $settings['yard_phone'] );

		$client_config = array(
			'instanceId'        => $instance_id,
			'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
			'nonce'             => wp_create_nonce( 'axlemile_bdc_nonce' ),
			'yardName'          => $settings['yard_name'],
			'yardPhone'         => $settings['yard_phone'],
			'yardTelHref'       => $tel_href,
			'originZip'         => $origin_zip,
			'originSig'         => $origin_sig,
			'dropPinEnabled'    => $droppin_enabled,
			'initialMaterialId' => $initial_material['id'],
			'materials'         => array_values( $materials ),
			'fleet'             => array_values( $settings['fleet'] ),
			'i18n'              => array(
				'calculating'        => __( 'Calculating road miles...', 'axlemile-bulk-delivery-calculator' ),
				'calculateBtn'       => __( 'Calculate Delivery', 'axlemile-bulk-delivery-calculator' ),
				'submitting'         => __( 'Sending request...', 'axlemile-bulk-delivery-calculator' ),
				'submitBtn'          => __( 'Send Load Request to Dispatch', 'axlemile-bulk-delivery-calculator' ),
				'enterValidZip'      => __( 'Enter a valid 5-digit US delivery ZIP code.', 'axlemile-bulk-delivery-calculator' ),
				'enterValidQty'      => __( 'Enter a material quantity greater than zero.', 'axlemile-bulk-delivery-calculator' ),
				'distanceFailed'     => __( 'Unable to look up driving distance right now. Please try again or call the yard.', 'axlemile-bulk-delivery-calculator' ),
				'quoteFailed'        => __( 'Could not submit your quote request. Please check your details and try again.', 'axlemile-bulk-delivery-calculator' ),
				'deliveryOnlyNote'   => __( 'Delivery quote only (material priced separately)', 'axlemile-bulk-delivery-calculator' ),
				'recommendedBadge'   => __( 'Best Rate', 'axlemile-bulk-delivery-calculator' ),
				'selectedBadge'      => __( 'Selected', 'axlemile-bulk-delivery-calculator' ),
				'selectTruck'        => __( 'Use Truck', 'axlemile-bulk-delivery-calculator' ),
				'singleTrip'         => __( '1 trip', 'axlemile-bulk-delivery-calculator' ),
				'tripsSuffix'        => __( 'trips', 'axlemile-bulk-delivery-calculator' ),
				'weightLimit'        => __( 'Weight limit', 'axlemile-bulk-delivery-calculator' ),
				'volumeLimit'        => __( 'Volume limit', 'axlemile-bulk-delivery-calculator' ),
				'bothLimits'         => __( 'Weight & volume', 'axlemile-bulk-delivery-calculator' ),
				'multiTripWeight'    => __( 'Load exceeds single-truck weight capacity and splits into multiple trips.', 'axlemile-bulk-delivery-calculator' ),
				'multiTripVolume'    => __( 'Load exceeds single-truck bed volume and splits into multiple trips.', 'axlemile-bulk-delivery-calculator' ),
				'multiTripBoth'      => __( 'Load exceeds single-truck capacity and splits into multiple trips.', 'axlemile-bulk-delivery-calculator' ),
				'missingBuyerFields' => __( 'Please enter your name, a valid email address, and your phone number.', 'axlemile-bulk-delivery-calculator' ),
			),
		);

		$is_initial_cord     = ( 'cord' === $initial_material['price_unit'] );
		$show_coverage_init  = ( ! $is_initial_cord && ! empty( $initial_material['supports_coverage'] ) );
		$default_qty_display = $is_initial_cord ? '2' : '10';

		ob_start();
		?>
		<div
			id="<?php echo esc_attr( $instance_id ); ?>"
			class="axlemile-calc"
			style="--axlemile-accent: <?php echo esc_attr( $accent_color ); ?>;"
			data-config="<?php echo esc_attr( wp_json_encode( $client_config ) ); ?>"
		>
			<div class="axlemile-calc-header">
				<div class="axlemile-calc-title-wrap">
					<h3 class="axlemile-calc-title"><?php echo esc_html( $title ); ?></h3>
					<?php if ( 5 === strlen( $origin_zip ) ) : ?>
						<p class="axlemile-calc-meta">
							<?php
							printf(
								/* translators: 1: Yard name, 2: Origin 5-digit ZIP */
								esc_html__( 'Dispatched from %1$s (ZIP %2$s)', 'axlemile-bulk-delivery-calculator' ),
								esc_html( $settings['yard_name'] ),
								esc_html( $origin_zip )
							);
							?>
						</p>
					<?php endif; ?>
				</div>
				<?php if ( '' !== $settings['yard_phone'] && '' !== $tel_href ) : ?>
					<a class="axlemile-call-btn" href="<?php echo esc_url( $tel_href ); ?>">
						<?php
						printf(
							/* translators: %s: Yard phone number */
							esc_html__( 'Call %s', 'axlemile-bulk-delivery-calculator' ),
							esc_html( $settings['yard_phone'] )
						);
						?>
					</a>
				<?php endif; ?>
			</div>

			<?php if ( 5 !== strlen( $origin_zip ) ) : ?>
				<div class="axlemile-alert axlemile-alert-warn" role="alert">
					<?php esc_html_e( 'Yard origin ZIP code is not configured yet. Set a 5-digit US origin ZIP under Settings > AxleMile Delivery to enable road-mile quoting.', 'axlemile-bulk-delivery-calculator' ); ?>
				</div>
			<?php endif; ?>

			<div class="axlemile-calc-body">
				<div class="axlemile-section">
					<div class="axlemile-section-label"><?php esc_html_e( '1. Select Material', 'axlemile-bulk-delivery-calculator' ); ?></div>
					<div class="axlemile-material-grid" role="radiogroup" aria-label="<?php esc_attr_e( 'Bulk material selection', 'axlemile-bulk-delivery-calculator' ); ?>">
						<?php foreach ( $materials as $mat ) : ?>
							<?php
							$is_selected = ( $mat['id'] === $initial_material['id'] );
							$unit_label  = ( 'cord' === $mat['price_unit'] ) ? 'cord' : ( ( 'cu_yd' === $mat['price_unit'] ) ? 'cu yd' : 'ton' );
							$has_price   = ( (float) $mat['unit_price'] > 0 );
							?>
							<button
								type="button"
								class="axlemile-mat-card<?php echo $is_selected ? ' is-selected' : ''; ?>"
								data-material-id="<?php echo esc_attr( $mat['id'] ); ?>"
								role="radio"
								aria-checked="<?php echo $is_selected ? 'true' : 'false'; ?>"
							>
								<span class="axlemile-mat-name"><?php echo esc_html( $mat['name'] ); ?></span>
								<span class="axlemile-mat-price axlemile-mono">
									<?php
									if ( $has_price ) {
										echo esc_html( '$' . number_format( (float) $mat['unit_price'], 2 ) . ' / ' . $unit_label );
									} else {
										esc_html_e( 'Delivery quote', 'axlemile-bulk-delivery-calculator' );
									}
									?>
								</span>
							</button>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="axlemile-section axlemile-inputs-row">
					<div class="axlemile-field-group">
						<label class="axlemile-label" for="<?php echo esc_attr( $instance_id ); ?>-qty">
							<?php esc_html_e( '2. Load Quantity', 'axlemile-bulk-delivery-calculator' ); ?>
						</label>
						<div class="axlemile-qty-bar">
							<input
								type="number"
								id="<?php echo esc_attr( $instance_id ); ?>-qty"
								class="axlemile-input axlemile-mono axlemile-qty-input"
								value="<?php echo esc_attr( $default_qty_display ); ?>"
								min="0.25"
								max="10000"
								step="0.5"
								inputmode="decimal"
							>
							<div class="axlemile-unit-toggle" <?php echo $is_initial_cord ? 'hidden' : ''; ?> role="group" aria-label="<?php esc_attr_e( 'Quantity unit', 'axlemile-bulk-delivery-calculator' ); ?>">
								<button type="button" class="axlemile-unit-btn<?php echo ( 'ton' === $initial_material['price_unit'] ) ? ' is-active' : ''; ?>" data-unit="ton"><?php esc_html_e( 'Tons', 'axlemile-bulk-delivery-calculator' ); ?></button>
								<button type="button" class="axlemile-unit-btn<?php echo ( 'cu_yd' === $initial_material['price_unit'] ) ? ' is-active' : ''; ?>" data-unit="cu_yd"><?php esc_html_e( 'Cu Yd', 'axlemile-bulk-delivery-calculator' ); ?></button>
							</div>
							<span class="axlemile-cord-pill axlemile-mono" <?php echo $is_initial_cord ? '' : 'hidden'; ?>><?php esc_html_e( 'Cords', 'axlemile-bulk-delivery-calculator' ); ?></span>
						</div>
						<div class="axlemile-qty-equiv axlemile-mono" aria-live="polite"></div>
					</div>

					<div class="axlemile-field-group">
						<label class="axlemile-label" for="<?php echo esc_attr( $instance_id ); ?>-zip">
							<?php esc_html_e( '3. Delivery ZIP Code', 'axlemile-bulk-delivery-calculator' ); ?>
						</label>
						<div class="axlemile-zip-bar">
							<input
								type="text"
								id="<?php echo esc_attr( $instance_id ); ?>-zip"
								class="axlemile-input axlemile-mono axlemile-zip-input"
								placeholder="43017"
								maxlength="5"
								inputmode="numeric"
								autocomplete="postal-code"
							>
							<button
								type="button"
								class="axlemile-btn-primary axlemile-calc-btn"
								<?php disabled( 5 !== strlen( $origin_zip ) ); ?>
							>
								<?php esc_html_e( 'Calculate Delivery', 'axlemile-bulk-delivery-calculator' ); ?>
							</button>
						</div>
					</div>
				</div>

				<div class="axlemile-coverage-wrap" <?php echo $show_coverage_init ? '' : 'hidden'; ?>>
					<button type="button" class="axlemile-coverage-toggle" aria-expanded="false">
						<?php esc_html_e( 'Need to estimate volume? Calculate by L x W x Depth', 'axlemile-bulk-delivery-calculator' ); ?>
					</button>
					<div class="axlemile-coverage-panel" hidden>
						<div class="axlemile-coverage-grid">
							<label class="axlemile-sub-field">
								<span><?php esc_html_e( 'Length (ft)', 'axlemile-bulk-delivery-calculator' ); ?></span>
								<input type="number" class="axlemile-input axlemile-mono axlemile-cov-len" min="0" step="0.5" placeholder="40" inputmode="decimal">
							</label>
							<label class="axlemile-sub-field">
								<span><?php esc_html_e( 'Width (ft)', 'axlemile-bulk-delivery-calculator' ); ?></span>
								<input type="number" class="axlemile-input axlemile-mono axlemile-cov-wid" min="0" step="0.5" placeholder="12" inputmode="decimal">
							</label>
							<label class="axlemile-sub-field">
								<span><?php esc_html_e( 'Depth (in)', 'axlemile-bulk-delivery-calculator' ); ?></span>
								<input type="number" class="axlemile-input axlemile-mono axlemile-cov-dep" min="0" step="0.5" placeholder="4" inputmode="decimal">
							</label>
						</div>
						<div class="axlemile-coverage-foot">
							<span class="axlemile-cov-result axlemile-mono"></span>
							<button type="button" class="axlemile-btn-secondary axlemile-cov-apply" disabled>
								<?php esc_html_e( 'Apply to Quantity', 'axlemile-bulk-delivery-calculator' ); ?>
							</button>
						</div>
					</div>
				</div>

				<div class="axlemile-error-box axlemile-alert axlemile-alert-error" role="alert" hidden></div>

				<div class="axlemile-result-panel" hidden aria-live="polite">
					<div class="axlemile-ticket-head">
						<div class="axlemile-ticket-truck">
							<div class="axlemile-ticket-truck-name"></div>
							<div class="axlemile-ticket-route axlemile-mono"></div>
						</div>
						<div class="axlemile-trip-badge axlemile-mono"></div>
					</div>

					<div class="axlemile-split-banner" hidden></div>

					<div class="axlemile-ticket-rows">
						<div class="axlemile-ticket-row axlemile-row-load">
							<span><?php esc_html_e( 'Load', 'axlemile-bulk-delivery-calculator' ); ?></span>
							<span class="axlemile-mono axlemile-val-load"></span>
						</div>
						<div class="axlemile-ticket-row axlemile-row-material">
							<span class="axlemile-label-material"><?php esc_html_e( 'Material Estimate', 'axlemile-bulk-delivery-calculator' ); ?></span>
							<span class="axlemile-mono axlemile-val-material"></span>
						</div>
						<div class="axlemile-ticket-row axlemile-row-delivery">
							<span class="axlemile-label-delivery"><?php esc_html_e( 'Dump Truck Delivery', 'axlemile-bulk-delivery-calculator' ); ?></span>
							<span class="axlemile-mono axlemile-val-delivery"></span>
						</div>
						<div class="axlemile-ticket-row axlemile-row-total">
							<span class="axlemile-label-total"><?php esc_html_e( 'Estimated Total', 'axlemile-bulk-delivery-calculator' ); ?></span>
							<span class="axlemile-mono axlemile-val-total"></span>
						</div>
					</div>

					<div class="axlemile-compare-wrap">
						<button type="button" class="axlemile-compare-toggle" aria-expanded="false">
							<?php esc_html_e( 'Compare other trucks in fleet', 'axlemile-bulk-delivery-calculator' ); ?>
						</button>
						<div class="axlemile-compare-body" hidden>
							<div class="axlemile-table-wrap">
								<table class="axlemile-fleet-table">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Truck', 'axlemile-bulk-delivery-calculator' ); ?></th>
											<th><?php esc_html_e( 'Capacity', 'axlemile-bulk-delivery-calculator' ); ?></th>
											<th><?php esc_html_e( 'Trips', 'axlemile-bulk-delivery-calculator' ); ?></th>
											<th><?php esc_html_e( 'Delivery', 'axlemile-bulk-delivery-calculator' ); ?></th>
											<th></th>
										</tr>
									</thead>
									<tbody class="axlemile-fleet-tbody"></tbody>
								</table>
							</div>
						</div>
					</div>

					<div class="axlemile-quote-form-wrap">
						<h4 class="axlemile-form-heading"><?php esc_html_e( 'Request Delivery Schedule & Final Confirmation', 'axlemile-bulk-delivery-calculator' ); ?></h4>
						<form class="axlemile-quote-form" novalidate>
							<div class="axlemile-hp-field" aria-hidden="true">
								<label for="<?php echo esc_attr( $instance_id ); ?>-hp"><?php esc_html_e( 'Company Website', 'axlemile-bulk-delivery-calculator' ); ?></label>
								<input type="text" id="<?php echo esc_attr( $instance_id ); ?>-hp" name="company_website" tabindex="-1" autocomplete="off">
							</div>

							<div class="axlemile-form-grid">
								<label class="axlemile-sub-field">
									<span><?php esc_html_e( 'Full Name *', 'axlemile-bulk-delivery-calculator' ); ?></span>
									<input type="text" class="axlemile-input axlemile-buyer-name" name="buyer_name" required maxlength="120" autocomplete="name">
								</label>
								<label class="axlemile-sub-field">
									<span><?php esc_html_e( 'Phone *', 'axlemile-bulk-delivery-calculator' ); ?></span>
									<input type="tel" class="axlemile-input axlemile-buyer-phone" name="buyer_phone" required maxlength="32" autocomplete="tel">
								</label>
								<label class="axlemile-sub-field">
									<span><?php esc_html_e( 'Email *', 'axlemile-bulk-delivery-calculator' ); ?></span>
									<input type="email" class="axlemile-input axlemile-buyer-email" name="buyer_email" required maxlength="120" autocomplete="email">
								</label>
								<label class="axlemile-sub-field">
									<span><?php esc_html_e( 'Preferred Delivery Date', 'axlemile-bulk-delivery-calculator' ); ?></span>
									<input type="date" class="axlemile-input axlemile-preferred-date" name="preferred_date">
								</label>
							</div>

							<label class="axlemile-sub-field axlemile-full-field">
								<span><?php esc_html_e( 'Delivery Street Address', 'axlemile-bulk-delivery-calculator' ); ?></span>
								<input type="text" class="axlemile-input axlemile-delivery-address" name="delivery_address" maxlength="250" autocomplete="street-address" placeholder="<?php esc_attr_e( 'Street address and city', 'axlemile-bulk-delivery-calculator' ); ?>">
							</label>

							<?php if ( $droppin_enabled ) : ?>
								<div class="axlemile-calc-droppin-wrap axlemile-full-field">
									<button type="button" class="axlemile-droppin-toggle" aria-expanded="false">
										<?php esc_html_e( 'Pin Exact Dump Spot on Map (Optional)', 'axlemile-bulk-delivery-calculator' ); ?>
									</button>
									<div class="axlemile-calc-droppin-panel" hidden>
										<div class="axlemile-droppin-toolbar">
											<button type="button" class="axlemile-droppin-btn axlemile-droppin-center-btn">
												<?php esc_html_e( 'Center on Delivery ZIP', 'axlemile-bulk-delivery-calculator' ); ?>
											</button>
											<button type="button" class="axlemile-droppin-btn axlemile-droppin-clear-btn" disabled>
												<?php esc_html_e( 'Clear Pin', 'axlemile-bulk-delivery-calculator' ); ?>
											</button>
											<span class="axlemile-droppin-coords axlemile-mono" aria-live="polite">
												<?php esc_html_e( 'Click map to place dump pin', 'axlemile-bulk-delivery-calculator' ); ?>
											</span>
										</div>
										<div
											class="axlemile-droppin-map axlemile-calc-droppin-map"
											tabindex="0"
											role="application"
											aria-label="<?php esc_attr_e( 'Interactive dump location map. Click to place a pin, or use arrow keys to pan and Enter to place a pin at map center.', 'axlemile-bulk-delivery-calculator' ); ?>"
										></div>
										<input type="hidden" class="axlemile-drop-lat-input" name="drop_lat" value="">
										<input type="hidden" class="axlemile-drop-lng-input" name="drop_lng" value="">
									</div>
								</div>
							<?php endif; ?>

							<label class="axlemile-sub-field axlemile-full-field">
								<span><?php esc_html_e( 'Drop-Off Instructions (Optional)', 'axlemile-bulk-delivery-calculator' ); ?></span>
								<textarea class="axlemile-input axlemile-delivery-notes" name="delivery_notes" rows="2" maxlength="1000" placeholder="<?php esc_attr_e( 'Right side of driveway past mailbox, overhead wires, or gate code', 'axlemile-bulk-delivery-calculator' ); ?>"></textarea>
							</label>

							<div class="axlemile-form-error axlemile-alert axlemile-alert-error" role="alert" hidden></div>

							<div class="axlemile-form-actions">
								<button type="submit" class="axlemile-btn-primary axlemile-submit-btn">
									<?php esc_html_e( 'Send Load Request to Dispatch', 'axlemile-bulk-delivery-calculator' ); ?>
								</button>
							</div>
						</form>
					</div>
				</div>

				<div class="axlemile-confirm-panel" hidden aria-live="polite">
					<div class="axlemile-confirm-badge"><?php esc_html_e( 'Load Request Sent to Dispatch', 'axlemile-bulk-delivery-calculator' ); ?></div>
					<div class="axlemile-confirm-ticket axlemile-mono"></div>
					<p class="axlemile-confirm-copy"></p>
					<div class="axlemile-confirm-summary"></div>
					<div class="axlemile-confirm-actions">
						<?php if ( '' !== $settings['yard_phone'] && '' !== $tel_href ) : ?>
							<a class="axlemile-btn-primary axlemile-confirm-call" href="<?php echo esc_url( $tel_href ); ?>">
								<?php
								printf(
									/* translators: %s: Yard phone number */
									esc_html__( 'Call Dispatch: %s', 'axlemile-bulk-delivery-calculator' ),
									esc_html( $settings['yard_phone'] )
								);
								?>
							</a>
						<?php endif; ?>
						<button type="button" class="axlemile-btn-secondary axlemile-reset-btn">
							<?php esc_html_e( 'Calculate Another Load', 'axlemile-bulk-delivery-calculator' ); ?>
						</button>
					</div>
				</div>
			</div>

			<?php if ( ! empty( $settings['show_powered_by'] ) ) : ?>
				<div class="axlemile-powered-by">
					<a href="<?php echo esc_url( 'https://www.axlemile.com' ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Powered by AxleMile', 'axlemile-bulk-delivery-calculator' ); ?>
					</a>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
