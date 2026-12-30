<?php
/**
 * Admin settings registration, sanitization, and settings page UI.
 *
 * @package AxleMile_Bulk_Delivery_Calculator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles plugin configuration storage and the Settings -> AxleMile Delivery screen.
 */
class AxleMile_BDC_Settings {

	/**
	 * Admin page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'axlemile-bulk-delivery-calculator';

	/**
	 * Maximum allowed dump trucks in the fleet table.
	 *
	 * @var int
	 */
	const MAX_TRUCKS = 5;

	/**
	 * Maximum allowed material SKUs.
	 *
	 * @var int
	 */
	const MAX_MATERIALS = 50;

	/**
	 * Register WordPress hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
	}

	/**
	 * Return default material SKU rows.
	 *
	 * @return array
	 */
	public static function get_default_materials() {
		return array(
			array(
				'id'                => 'crushed-limestone-57',
				'name'              => '#57 Crushed Limestone',
				'lbs_per_cu_yd'     => 2700,
				'unit_price'        => 48.00,
				'price_unit'        => 'ton',
				'supports_coverage' => true,
			),
			array(
				'id'                => 'screened-topsoil',
				'name'              => 'Screened Topsoil',
				'lbs_per_cu_yd'     => 2200,
				'unit_price'        => 36.00,
				'price_unit'        => 'cu_yd',
				'supports_coverage' => true,
			),
			array(
				'id'                => 'hardwood-bark-mulch',
				'name'              => 'Hardwood Bark Mulch',
				'lbs_per_cu_yd'     => 800,
				'unit_price'        => 38.00,
				'price_unit'        => 'cu_yd',
				'supports_coverage' => true,
			),
			array(
				'id'                => 'washed-sand',
				'name'              => 'Washed Sand',
				'lbs_per_cu_yd'     => 2700,
				'unit_price'        => 44.00,
				'price_unit'        => 'ton',
				'supports_coverage' => true,
			),
			array(
				'id'                => 'bulk-rock-salt',
				'name'              => 'Bulk Rock Salt',
				'lbs_per_cu_yd'     => 2160,
				'unit_price'        => 135.00,
				'price_unit'        => 'ton',
				'supports_coverage' => false,
			),
			array(
				'id'                => 'seasoned-firewood',
				'name'              => 'Seasoned Firewood',
				'lbs_per_cu_yd'     => 3500,
				'unit_price'        => 280.00,
				'price_unit'        => 'cord',
				'supports_coverage' => false,
			),
		);
	}

	/**
	 * Return default dump truck fleet rows.
	 *
	 * @return array
	 */
	public static function get_default_fleet() {
		return array(
			array(
				'id'         => 'single-axle-dump',
				'name'       => 'Single-Axle Dump',
				'max_tons'   => 8.0,
				'max_yards'  => 6.0,
				'base_fee'   => 75.00,
				'per_mile'   => 4.00,
				'free_miles' => 0.0,
				'max_radius' => 45.0,
			),
			array(
				'id'         => 'tandem-dump',
				'name'       => 'Tandem Dump',
				'max_tons'   => 15.0,
				'max_yards'  => 14.0,
				'base_fee'   => 115.00,
				'per_mile'   => 4.50,
				'free_miles' => 0.0,
				'max_radius' => 60.0,
			),
			array(
				'id'         => 'tri-axle-dump',
				'name'       => 'Tri-Axle Dump',
				'max_tons'   => 22.0,
				'max_yards'  => 18.0,
				'base_fee'   => 155.00,
				'per_mile'   => 5.00,
				'free_miles' => 0.0,
				'max_radius' => 75.0,
			),
		);
	}

	/**
	 * Return complete default settings array.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		$site_name   = function_exists( 'get_bloginfo' ) ? get_bloginfo( 'name' ) : '';
		$admin_email = function_exists( 'get_option' ) ? get_option( 'admin_email', '' ) : '';

		return array(
			'yard_name'           => '' !== $site_name ? $site_name : 'Bulk Material Yard',
			'origin_zip'          => '',
			'yard_phone'          => '',
			'dispatch_email'      => $admin_email,
			'accent_color'        => '#1447E6',
			'show_powered_by'     => false,
			'droppin_enabled'     => true,
			'wc_shipping_enabled' => true,
			'wc_enabled'          => false,
			'wc_hook'             => 'woocommerce_after_add_to_cart_form',
			'wc_categories'       => '',
			'cloud_api_key'         => '',
			'cloud_yard_name'       => '',
			'cloud_store_slug'      => '',
			'cloud_hosted_url'      => '',
			'cloud_plan_tier'       => 'free',
			'cloud_plan_status'     => '',
			'cloud_entitled'        => false,
			'cloud_plan'            => 'none',
			'cloud_trial_ends_at'   => '',
			'cloud_trial_days_left' => 0,
			'cloud_last_sync'       => '',
			'cloud_push_tickets'    => false,
			'materials'           => self::get_default_materials(),
			'fleet'               => self::get_default_fleet(),
		);
	}

	/**
	 * Load merged plugin settings with guaranteed structure.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$defaults = self::get_defaults();
		$saved    = get_option( AXLEMILE_BDC_OPTION_KEY, array() );

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$settings = wp_parse_args( $saved, $defaults );

		if ( empty( $settings['materials'] ) || ! is_array( $settings['materials'] ) ) {
			$settings['materials'] = self::get_default_materials();
		}

		if ( empty( $settings['fleet'] ) || ! is_array( $settings['fleet'] ) ) {
			$settings['fleet'] = self::get_default_fleet();
		}

		$settings['show_powered_by']       = ! empty( $settings['show_powered_by'] );
		$settings['droppin_enabled']       = ! isset( $settings['droppin_enabled'] ) || ! empty( $settings['droppin_enabled'] );
		$settings['wc_shipping_enabled']   = ! isset( $settings['wc_shipping_enabled'] ) || ! empty( $settings['wc_shipping_enabled'] );
		$settings['wc_enabled']            = ! empty( $settings['wc_enabled'] );
		$settings['cloud_push_tickets']    = ! empty( $settings['cloud_push_tickets'] );
		$settings['cloud_entitled']        = ! empty( $settings['cloud_entitled'] );
		$settings['cloud_trial_ends_at']   = isset( $settings['cloud_trial_ends_at'] ) ? (string) $settings['cloud_trial_ends_at'] : '';
		$settings['cloud_trial_days_left'] = isset( $settings['cloud_trial_days_left'] ) ? max( 0, (int) $settings['cloud_trial_days_left'] ) : 0;
		$settings['cloud_plan_tier']       = class_exists( 'AxleMile_BDC_Cloud' )
			? AxleMile_BDC_Cloud::sanitize_plan_tier( isset( $settings['cloud_plan_tier'] ) ? $settings['cloud_plan_tier'] : 'free' )
			: 'free';
		$settings['cloud_plan']            = class_exists( 'AxleMile_BDC_Cloud' )
			? AxleMile_BDC_Cloud::sanitize_cloud_plan( isset( $settings['cloud_plan'] ) ? $settings['cloud_plan'] : 'none' )
			: 'none';

		return $settings;
	}

	/**
	 * Add Settings -> AxleMile Delivery menu entry.
	 */
	public static function register_menu() {
		add_options_page(
			__( 'AxleMile Bulk Delivery Calculator', 'axlemile-bulk-delivery-calculator' ),
			__( 'AxleMile Delivery', 'axlemile-bulk-delivery-calculator' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Register option with WordPress Settings API.
	 */
	public static function register_settings() {
		register_setting(
			'axlemile_bdc_settings_group',
			AXLEMILE_BDC_OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => self::get_defaults(),
			)
		);
	}

	/**
	 * Enqueue admin CSS and JS strictly on our own settings screen.
	 *
	 * @param string $hook_suffix Current WP admin page hook.
	 */
	public static function enqueue_admin_assets( $hook_suffix ) {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'axlemile-admin',
			AXLEMILE_BDC_PLUGIN_URL . 'assets/axlemile-admin.css',
			array(),
			AXLEMILE_BDC_VERSION
		);

		wp_enqueue_script(
			'axlemile-admin',
			AXLEMILE_BDC_PLUGIN_URL . 'assets/axlemile-admin.js',
			array(),
			AXLEMILE_BDC_VERSION,
			true
		);

		wp_localize_script(
			'axlemile-admin',
			'axlemileAdminConfig',
			array(
				'maxTrucks'    => self::MAX_TRUCKS,
				'maxMaterials' => self::MAX_MATERIALS,
				'optionKey'    => AXLEMILE_BDC_OPTION_KEY,
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'axlemile_admin_nonce' ),
				'i18n'         => array(
					'minOneMaterial'  => __( 'At least one material SKU is required.', 'axlemile-bulk-delivery-calculator' ),
					'minOneTruck'     => __( 'At least one dump truck is required.', 'axlemile-bulk-delivery-calculator' ),
					'maxTrucksMsg'    => __( 'You can configure up to 5 trucks in your fleet.', 'axlemile-bulk-delivery-calculator' ),
					'remove'          => __( 'Remove', 'axlemile-bulk-delivery-calculator' ),
					'lbsPerCord'      => __( 'lbs/cord', 'axlemile-bulk-delivery-calculator' ),
					'lbsPerYd'        => __( 'lbs/cu yd', 'axlemile-bulk-delivery-calculator' ),
					'syncing'         => __( 'Connecting to AxleMile Cloud...', 'axlemile-bulk-delivery-calculator' ),
					'syncSuccess'     => __( 'Connected and synced with AxleMile Cloud.', 'axlemile-bulk-delivery-calculator' ),
					'syncFailed'      => __( 'Could not connect to AxleMile Cloud.', 'axlemile-bulk-delivery-calculator' ),
					'disconnecting'   => __( 'Disconnecting...', 'axlemile-bulk-delivery-calculator' ),
					'disconnected'    => __( 'Disconnected from AxleMile Cloud. Standalone [axlemile_calculator] page calculator stays active in free mode.', 'axlemile-bulk-delivery-calculator' ),
					'copied'          => __( 'Copied', 'axlemile-bulk-delivery-calculator' ),
					'copyLink'        => __( 'Copy Link', 'axlemile-bulk-delivery-calculator' ),
					'connectedLabel'  => __( 'Connected', 'axlemile-bulk-delivery-calculator' ),
					'standaloneLabel' => __( 'Not Connected - Free Page Calculator Mode', 'axlemile-bulk-delivery-calculator' ),
					'keyActiveLabel'  => __( 'Cloud Key Active', 'axlemile-bulk-delivery-calculator' ),
					'keyRequiredLbl'  => __( 'Cloud Key Required', 'axlemile-bulk-delivery-calculator' ),
				),
			)
		);
	}

	/**
	 * Sanitize and validate all submitted settings.
	 *
	 * @param mixed $input Raw option submission.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$defaults = self::get_defaults();

		if ( ! is_array( $input ) ) {
			return $defaults;
		}

		$clean = array();

		$yard_name          = isset( $input['yard_name'] ) ? sanitize_text_field( $input['yard_name'] ) : '';
		$clean['yard_name'] = '' !== $yard_name ? substr( $yard_name, 0, 120 ) : $defaults['yard_name'];

		$raw_zip = isset( $input['origin_zip'] ) ? preg_replace( '/[^0-9]/', '', (string) $input['origin_zip'] ) : '';
		if ( '' !== $raw_zip && 5 !== strlen( $raw_zip ) ) {
			add_settings_error(
				AXLEMILE_BDC_OPTION_KEY,
				'axlemile_invalid_origin_zip',
				__( 'Origin ZIP must be a valid 5-digit US ZIP code.', 'axlemile-bulk-delivery-calculator' ),
				'error'
			);
			$existing            = get_option( AXLEMILE_BDC_OPTION_KEY, array() );
			$clean['origin_zip'] = isset( $existing['origin_zip'] ) ? (string) $existing['origin_zip'] : '';
		} else {
			$clean['origin_zip'] = $raw_zip;
		}

		$raw_phone           = isset( $input['yard_phone'] ) ? sanitize_text_field( $input['yard_phone'] ) : '';
		$clean['yard_phone'] = substr( preg_replace( '/[^0-9\+\-\(\)\.\s]/', '', $raw_phone ), 0, 32 );

		$raw_email = isset( $input['dispatch_email'] ) ? sanitize_email( $input['dispatch_email'] ) : '';
		if ( '' !== $raw_email && is_email( $raw_email ) ) {
			$clean['dispatch_email'] = $raw_email;
		} else {
			$clean['dispatch_email'] = $defaults['dispatch_email'];
			if ( '' !== $raw_email ) {
				add_settings_error(
					AXLEMILE_BDC_OPTION_KEY,
					'axlemile_invalid_email',
					__( 'Dispatch notification email was invalid and reverted to the WordPress admin email.', 'axlemile-bulk-delivery-calculator' ),
					'warning'
				);
			}
		}

		$raw_color             = isset( $input['accent_color'] ) ? sanitize_hex_color( trim( (string) $input['accent_color'] ) ) : '';
		$clean['accent_color'] = $raw_color ? strtoupper( $raw_color ) : '#1447E6';

		$existing = get_option( AXLEMILE_BDC_OPTION_KEY, array() );
		if ( ! is_array( $existing ) ) {
			$existing = array();
		}

		$clean['show_powered_by']     = ! empty( $input['show_powered_by'] );
		$clean['droppin_enabled']     = ! empty( $input['droppin_enabled'] );
		$clean['wc_shipping_enabled'] = ! empty( $input['wc_shipping_enabled'] );
		$clean['wc_enabled']          = ! empty( $input['wc_enabled'] );

		// Preserve AxleMile Cloud credentials & entitlement metadata managed via dedicated AJAX sync/disconnect endpoints.
		$clean['cloud_api_key']     = isset( $input['cloud_api_key'] )
			? ( class_exists( 'AxleMile_BDC_Cloud' ) ? AxleMile_BDC_Cloud::sanitize_api_key( $input['cloud_api_key'] ) : sanitize_text_field( (string) $input['cloud_api_key'] ) )
			: ( isset( $existing['cloud_api_key'] ) ? (string) $existing['cloud_api_key'] : '' );
		$clean['cloud_yard_name']   = isset( $input['cloud_yard_name'] )
			? substr( sanitize_text_field( (string) $input['cloud_yard_name'] ), 0, 120 )
			: ( isset( $existing['cloud_yard_name'] ) ? (string) $existing['cloud_yard_name'] : '' );
		$clean['cloud_store_slug']  = isset( $input['cloud_store_slug'] )
			? sanitize_title( (string) $input['cloud_store_slug'] )
			: ( isset( $existing['cloud_store_slug'] ) ? (string) $existing['cloud_store_slug'] : '' );
		$clean['cloud_hosted_url']  = isset( $input['cloud_hosted_url'] )
			? esc_url_raw( (string) $input['cloud_hosted_url'] )
			: ( isset( $existing['cloud_hosted_url'] ) ? (string) $existing['cloud_hosted_url'] : '' );
		$clean['cloud_plan_tier']   = isset( $input['cloud_plan_tier'] )
			? ( class_exists( 'AxleMile_BDC_Cloud' ) ? AxleMile_BDC_Cloud::sanitize_plan_tier( $input['cloud_plan_tier'] ) : 'free' )
			: ( isset( $existing['cloud_plan_tier'] ) ? (string) $existing['cloud_plan_tier'] : 'free' );
		$clean['cloud_plan_status'] = isset( $input['cloud_plan_status'] )
			? sanitize_key( (string) $input['cloud_plan_status'] )
			: ( isset( $existing['cloud_plan_status'] ) ? (string) $existing['cloud_plan_status'] : '' );
		$clean['cloud_last_sync']   = isset( $input['cloud_last_sync'] )
			? sanitize_text_field( (string) $input['cloud_last_sync'] )
			: ( isset( $existing['cloud_last_sync'] ) ? (string) $existing['cloud_last_sync'] : '' );

		if ( '' === $clean['cloud_api_key'] ) {
			$clean['cloud_entitled']        = false;
			$clean['cloud_plan']            = 'none';
			$clean['cloud_trial_ends_at']   = '';
			$clean['cloud_trial_days_left'] = 0;
		} else {
			$clean['cloud_entitled']        = array_key_exists( 'cloud_entitled', $input )
				? ! empty( $input['cloud_entitled'] )
				: ! empty( $existing['cloud_entitled'] );
			$raw_cloud_plan                 = isset( $input['cloud_plan'] )
				? $input['cloud_plan']
				: ( isset( $existing['cloud_plan'] ) ? $existing['cloud_plan'] : 'none' );
			$clean['cloud_plan']            = class_exists( 'AxleMile_BDC_Cloud' )
				? AxleMile_BDC_Cloud::sanitize_cloud_plan( $raw_cloud_plan )
				: 'none';
			$clean['cloud_trial_ends_at']   = isset( $input['cloud_trial_ends_at'] )
				? sanitize_text_field( (string) $input['cloud_trial_ends_at'] )
				: ( isset( $existing['cloud_trial_ends_at'] ) ? (string) $existing['cloud_trial_ends_at'] : '' );
			$clean['cloud_trial_days_left'] = isset( $input['cloud_trial_days_left'] )
				? max( 0, (int) $input['cloud_trial_days_left'] )
				: ( isset( $existing['cloud_trial_days_left'] ) ? max( 0, (int) $existing['cloud_trial_days_left'] ) : 0 );
		}

		$clean['cloud_push_tickets'] = ( '' !== $clean['cloud_api_key'] && ! empty( $input['cloud_push_tickets'] ) );

		$allowed_hooks    = array(
			'woocommerce_after_add_to_cart_form',
			'woocommerce_after_single_product_summary',
		);
		$raw_hook         = isset( $input['wc_hook'] ) ? sanitize_key( $input['wc_hook'] ) : 'woocommerce_after_add_to_cart_form';
		$clean['wc_hook'] = in_array( $raw_hook, $allowed_hooks, true ) ? $raw_hook : 'woocommerce_after_add_to_cart_form';

		$raw_cats = isset( $input['wc_categories'] ) ? sanitize_text_field( $input['wc_categories'] ) : '';
		if ( '' !== $raw_cats ) {
			$cat_parts = array_filter(
				array_map(
					'sanitize_title',
					explode( ',', $raw_cats )
				)
			);
			$clean['wc_categories'] = implode( ', ', array_unique( $cat_parts ) );
		} else {
			$clean['wc_categories'] = '';
		}

		$clean['materials'] = self::sanitize_materials( isset( $input['materials'] ) ? $input['materials'] : array() );
		$clean['fleet']     = self::sanitize_fleet( isset( $input['fleet'] ) ? $input['fleet'] : array() );

		return $clean;
	}

	/**
	 * Sanitize submitted material SKU rows.
	 *
	 * @param mixed $raw_materials Raw material array.
	 * @return array
	 */
	public static function sanitize_materials( $raw_materials ) {
		if ( ! is_array( $raw_materials ) ) {
			return self::get_default_materials();
		}

		$allowed_units = array( 'ton', 'cu_yd', 'cord' );
		$clean_rows    = array();
		$used_ids      = array();

		foreach ( $raw_materials as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( count( $clean_rows ) >= self::MAX_MATERIALS ) {
				break;
			}

			$name = isset( $row['name'] ) ? trim( sanitize_text_field( $row['name'] ) ) : '';
			if ( '' === $name ) {
				continue;
			}
			$name = substr( $name, 0, 100 );

			$price_unit = isset( $row['price_unit'] ) ? sanitize_key( $row['price_unit'] ) : 'ton';
			if ( ! in_array( $price_unit, $allowed_units, true ) ) {
				$price_unit = 'ton';
			}

			$density = isset( $row['lbs_per_cu_yd'] ) ? floatval( $row['lbs_per_cu_yd'] ) : 2700;
			if ( $density < 100 ) {
				$density = 100;
			} elseif ( $density > 20000 ) {
				$density = 20000;
			}
			$density = round( $density, 2 );

			$unit_price = isset( $row['unit_price'] ) && '' !== $row['unit_price'] ? floatval( $row['unit_price'] ) : 0.0;
			if ( $unit_price < 0 ) {
				$unit_price = 0.0;
			}
			$unit_price = round( $unit_price, 2 );

			$supports_coverage = ( 'cord' === $price_unit ) ? false : ! empty( $row['supports_coverage'] );

			$raw_id = isset( $row['id'] ) && '' !== trim( (string) $row['id'] ) ? sanitize_title( $row['id'] ) : sanitize_title( $name );
			if ( '' === $raw_id ) {
				$raw_id = 'material-' . ( count( $clean_rows ) + 1 );
			}
			$unique_id = $raw_id;
			$suffix    = 2;
			while ( in_array( $unique_id, $used_ids, true ) ) {
				$unique_id = $raw_id . '-' . $suffix;
				++$suffix;
			}
			$used_ids[] = $unique_id;

			$clean_rows[] = array(
				'id'                => $unique_id,
				'name'              => $name,
				'lbs_per_cu_yd'     => $density,
				'unit_price'        => $unit_price,
				'price_unit'        => $price_unit,
				'supports_coverage' => $supports_coverage,
			);
		}

		if ( empty( $clean_rows ) ) {
			add_settings_error(
				AXLEMILE_BDC_OPTION_KEY,
				'axlemile_empty_materials',
				__( 'At least one material SKU is required. Default materials were restored.', 'axlemile-bulk-delivery-calculator' ),
				'warning'
			);
			return self::get_default_materials();
		}

		return $clean_rows;
	}

	/**
	 * Sanitize submitted dump truck fleet rows (1 to 5 trucks).
	 *
	 * @param mixed $raw_fleet Raw fleet array.
	 * @return array
	 */
	public static function sanitize_fleet( $raw_fleet ) {
		if ( ! is_array( $raw_fleet ) ) {
			return self::get_default_fleet();
		}

		$clean_rows = array();
		$used_ids   = array();

		foreach ( $raw_fleet as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( count( $clean_rows ) >= self::MAX_TRUCKS ) {
				break;
			}

			$name = isset( $row['name'] ) ? trim( sanitize_text_field( $row['name'] ) ) : '';
			if ( '' === $name ) {
				continue;
			}
			$name = substr( $name, 0, 80 );

			$max_tons   = isset( $row['max_tons'] ) ? max( 0.5, min( 100.0, round( floatval( $row['max_tons'] ), 2 ) ) ) : 8.0;
			$max_yards  = isset( $row['max_yards'] ) ? max( 0.5, min( 150.0, round( floatval( $row['max_yards'] ), 2 ) ) ) : 6.0;
			$base_fee   = isset( $row['base_fee'] ) ? max( 0.0, round( floatval( $row['base_fee'] ), 2 ) ) : 75.0;
			$per_mile   = isset( $row['per_mile'] ) ? max( 0.0, round( floatval( $row['per_mile'] ), 2 ) ) : 4.0;
			$free_miles = isset( $row['free_miles'] ) ? max( 0.0, round( floatval( $row['free_miles'] ), 2 ) ) : 0.0;
			$max_radius = isset( $row['max_radius'] ) ? max( 1.0, min( 500.0, round( floatval( $row['max_radius'] ), 1 ) ) ) : 50.0;

			$raw_id = isset( $row['id'] ) && '' !== trim( (string) $row['id'] ) ? sanitize_title( $row['id'] ) : sanitize_title( $name );
			if ( '' === $raw_id ) {
				$raw_id = 'truck-' . ( count( $clean_rows ) + 1 );
			}
			$unique_id = $raw_id;
			$suffix    = 2;
			while ( in_array( $unique_id, $used_ids, true ) ) {
				$unique_id = $raw_id . '-' . $suffix;
				++$suffix;
			}
			$used_ids[] = $unique_id;

			$clean_rows[] = array(
				'id'         => $unique_id,
				'name'       => $name,
				'max_tons'   => $max_tons,
				'max_yards'  => $max_yards,
				'base_fee'   => $base_fee,
				'per_mile'   => $per_mile,
				'free_miles' => $free_miles,
				'max_radius' => $max_radius,
			);
		}

		if ( empty( $clean_rows ) ) {
			add_settings_error(
				AXLEMILE_BDC_OPTION_KEY,
				'axlemile_empty_fleet',
				__( 'At least one dump truck is required. Default fleet was restored.', 'axlemile-bulk-delivery-calculator' ),
				'warning'
			);
			return self::get_default_fleet();
		}

		return $clean_rows;
	}

	/**
	 * Render Settings -> AxleMile Delivery admin page.
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings        = self::get_settings();
		$option_key      = AXLEMILE_BDC_OPTION_KEY;
		$wc_active       = class_exists( 'WooCommerce' );
		$cloud_connected = ! empty( $settings['cloud_api_key'] );
		$cloud_entitled  = class_exists( 'AxleMile_BDC_Cloud' ) && AxleMile_BDC_Cloud::has_active_checkout_entitlement( $settings );
		$masked_key      = ( $cloud_connected && class_exists( 'AxleMile_BDC_Cloud' ) )
			? AxleMile_BDC_Cloud::mask_api_key( $settings['cloud_api_key'] )
			: '';
		$cloud_badge     = class_exists( 'AxleMile_BDC_Cloud' )
			? AxleMile_BDC_Cloud::get_entitlement_status_badge( $settings )
			: array(
				'label'       => __( 'Not Connected - Free Page Calculator Mode', 'axlemile-bulk-delivery-calculator' ),
				'state'       => 'disconnected',
				'entitled'    => false,
				'plan'        => 'none',
				'days_left'   => 0,
				'billing_url' => 'https://www.axlemile.com/start',
			);
		$badge_css_map   = array(
			'active'       => 'is-active',
			'trial'        => 'is-trial',
			'expired'      => 'is-expired',
			'disconnected' => 'is-inactive',
		);
		$badge_css_class = isset( $badge_css_map[ $cloud_badge['state'] ] ) ? $badge_css_map[ $cloud_badge['state'] ] : 'is-inactive';
		?>
		<div class="wrap axlemile-admin-wrap">
			<h1><?php esc_html_e( 'AxleMile Bulk Delivery Calculator', 'axlemile-bulk-delivery-calculator' ); ?></h1>
			<p class="axlemile-admin-lead">
				<?php esc_html_e( 'Configure your yard ZIP code, bulk material SKUs, and dump truck fleet rates. Embed the free page calculator anywhere with [axlemile_calculator] or the AxleMile block, and connect an AxleMile Cloud Key (7-day staging test key, no credit card) to enable live WooCommerce checkout rates and driveway drop-pin maps.', 'axlemile-bulk-delivery-calculator' ); ?>
			</p>

			<?php if ( ! in_array( $cloud_badge['plan'], array( 'starter', 'pro', 'agency' ), true ) ) : ?>
				<div class="axlemile-dfy-banner" role="region" aria-label="<?php esc_attr_e( 'Done-For-You Staging Install', 'axlemile-bulk-delivery-calculator' ); ?>">
					<div class="axlemile-dfy-banner-copy">
						<strong><?php esc_html_e( '48-Hour Done-For-You WooCommerce Staging Install: $789 Total ($299 setup + $490/yr Starter)', 'axlemile-bulk-delivery-calculator' ); ?></strong>
						<span><?php esc_html_e( 'We configure your dump trucks, material densities, road-mile rates, and verify a multi-truck + driveway drop-pin test order on staging. 0% per-order fees and 30-day 100% money-back guarantee.', 'axlemile-bulk-delivery-calculator' ); ?></span>
					</div>
					<div class="axlemile-dfy-banner-actions">
						<a href="<?php echo esc_url( 'https://www.axlemile.com/setup?utm_source=plugin' ); ?>" class="button button-primary" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Book $789 48-Hr Done-For-You Install (30-Day Full Refund)', 'axlemile-bulk-delivery-calculator' ); ?>
						</a>
						<a href="<?php echo esc_url( 'https://buy.stripe.com/00wcN5f0K2cS7EjeT02sM0k' ); ?>" class="button button-secondary" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Start $789 DFY Checkout', 'axlemile-bulk-delivery-calculator' ); ?>
						</a>
					</div>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php" id="axlemile-settings-form">
				<?php settings_fields( 'axlemile_bdc_settings_group' ); ?>

				<div class="axlemile-admin-card axlemile-cloud-connect-card" id="axlemile-cloud-connect">
					<div class="axlemile-card-head">
						<div>
							<h2>
								<?php esc_html_e( 'AxleMile Cloud Key & WooCommerce Checkout', 'axlemile-bulk-delivery-calculator' ); ?>
								<span id="axlemile-cloud-status-pill" class="axlemile-status-pill <?php echo esc_attr( $badge_css_class ); ?>">
									<?php echo esc_html( $cloud_badge['label'] ); ?>
								</span>
							</h2>
							<p class="description">
								<?php esc_html_e( 'The standalone [axlemile_calculator] page calculator, Gutenberg block, and single-product estimator stay free forever ($0/yr, zero API key needed). Live WooCommerce Checkout rates, automatic multi-truck load splits, and click-to-drop driveway pin maps require an active AxleMile Cloud Key: start with a 7-day staging test key (no credit card required), then Starter Annual ($490/yr), Starter + 48-Hr Done-For-You Staging Install ($789), Pro Annual ($990/yr, or $1,489 Multi-Yard DFY), or Agency 5-Site Bundle ($990/yr), all with 0% per-order fees and a 30-day 100% money-back guarantee.', 'axlemile-bulk-delivery-calculator' ); ?>
							</p>
						</div>
						<div class="axlemile-cloud-cta-group">
							<a
								id="axlemile-cloud-start-cta"
								href="<?php echo esc_url( 'https://www.axlemile.com/start' ); ?>"
								class="button button-primary"
								target="_blank"
								rel="noopener noreferrer"
								<?php echo $cloud_connected ? 'hidden' : ''; ?>
							>
								<?php esc_html_e( 'Get 7-Day Staging Test Key', 'axlemile-bulk-delivery-calculator' ); ?>
							</a>
							<a
								id="axlemile-cloud-upgrade-cta"
								href="<?php echo esc_url( 'https://www.axlemile.com/app' ); ?>"
								class="button button-primary"
								target="_blank"
								rel="noopener noreferrer"
								<?php echo ( 'expired' === $cloud_badge['state'] ) ? '' : 'hidden'; ?>
							>
								<?php esc_html_e( 'Upgrade in Yard Portal', 'axlemile-bulk-delivery-calculator' ); ?>
							</a>
						</div>
					</div>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row">
								<label for="axlemile-cloud-api-key"><?php esc_html_e( 'AxleMile Cloud Key', 'axlemile-bulk-delivery-calculator' ); ?></label>
							</th>
							<td>
								<div class="axlemile-cloud-key-row">
									<input
										type="password"
										id="axlemile-cloud-api-key"
										value=""
										class="regular-text axlemile-mono"
										autocomplete="off"
										placeholder="<?php echo $cloud_connected ? esc_attr( $masked_key ) : esc_attr( 'axm_live_...' ); ?>"
									>
									<button type="button" class="button button-primary" id="axlemile-cloud-sync-btn">
										<?php esc_html_e( 'Connect & Sync Yard', 'axlemile-bulk-delivery-calculator' ); ?>
									</button>
									<button type="button" class="button button-secondary" id="axlemile-cloud-disconnect-btn" <?php echo $cloud_connected ? '' : 'hidden'; ?>>
										<?php esc_html_e( 'Disconnect', 'axlemile-bulk-delivery-calculator' ); ?>
									</button>
								</div>
								<p class="description" id="axlemile-cloud-key-help">
									<?php
									if ( $cloud_connected ) {
										echo wp_kses(
											sprintf(
												/* translators: %s: masked API key */
												__( 'Saved key: %s. Leave blank to re-sync entitlement and yard config with your saved key, or paste a new key to replace it.', 'axlemile-bulk-delivery-calculator' ),
												'<code class="axlemile-mono" id="axlemile-cloud-masked-key">' . esc_html( $masked_key ) . '</code>'
											),
											array(
												'code' => array(
													'class' => array(),
													'id'    => array(),
												),
											)
										);
									} else {
										echo wp_kses(
											sprintf(
												/* translators: 1: link to axlemile.com/start, 2: link to axlemile.com/app */
												__( 'Generate a 7-day staging test key (no credit card required) at %1$s or copy an existing key from %2$s.', 'axlemile-bulk-delivery-calculator' ),
												'<a href="https://www.axlemile.com/start" target="_blank" rel="noopener noreferrer">axlemile.com/start</a>',
												'<a href="https://www.axlemile.com/app" target="_blank" rel="noopener noreferrer">axlemile.com/app</a>'
											),
											array(
												'a' => array(
													'href'   => array(),
													'target' => array(),
													'rel'    => array(),
												),
											)
										);
									}
									?>
								</p>
								<p class="axlemile-cloud-import-row">
									<label for="axlemile-cloud-import-catalog">
										<input type="checkbox" id="axlemile-cloud-import-catalog" value="1">
										<?php esc_html_e( 'Import synced materials and truck fleet from AxleMile Cloud into WordPress settings on sync', 'axlemile-bulk-delivery-calculator' ); ?>
									</label>
								</p>
								<div id="axlemile-cloud-feedback" class="axlemile-cloud-feedback" role="status" aria-live="polite" hidden></div>
							</td>
						</tr>

						<tr id="axlemile-cloud-details-row" <?php echo $cloud_connected ? '' : 'hidden'; ?>>
							<th scope="row"><?php esc_html_e( 'Connected Yard & Hosted Link', 'axlemile-bulk-delivery-calculator' ); ?></th>
							<td>
								<div class="axlemile-cloud-meta-grid">
									<div>
										<span class="axlemile-meta-label"><?php esc_html_e( 'Connected Yard', 'axlemile-bulk-delivery-calculator' ); ?></span>
										<strong id="axlemile-cloud-yard-name"><?php echo esc_html( '' !== $settings['cloud_yard_name'] ? $settings['cloud_yard_name'] : $settings['yard_name'] ); ?></strong>
									</div>
									<div>
										<span class="axlemile-meta-label"><?php esc_html_e( 'Last Sync', 'axlemile-bulk-delivery-calculator' ); ?></span>
										<span id="axlemile-cloud-last-sync" class="axlemile-mono"><?php echo esc_html( '' !== $settings['cloud_last_sync'] ? $settings['cloud_last_sync'] : __( 'Not synced yet', 'axlemile-bulk-delivery-calculator' ) ); ?></span>
									</div>
								</div>

								<div id="axlemile-cloud-hosted-wrap" class="axlemile-cloud-hosted-row" <?php echo '' !== $settings['cloud_hosted_url'] ? '' : 'hidden'; ?>>
									<input type="text" id="axlemile-cloud-hosted-url" class="regular-text axlemile-mono" readonly value="<?php echo esc_attr( $settings['cloud_hosted_url'] ); ?>">
									<button type="button" class="button button-secondary" id="axlemile-copy-hosted-url">
										<?php esc_html_e( 'Copy Link', 'axlemile-bulk-delivery-calculator' ); ?>
									</button>
									<a id="axlemile-open-hosted-url" href="<?php echo esc_url( $settings['cloud_hosted_url'] ); ?>" class="button button-secondary" target="_blank" rel="noopener noreferrer">
										<?php esc_html_e( 'Open Hosted Page', 'axlemile-bulk-delivery-calculator' ); ?>
									</a>
								</div>
							</td>
						</tr>

						<tr id="axlemile-cloud-push-row" <?php echo $cloud_connected ? '' : 'hidden'; ?>>
							<th scope="row"><?php esc_html_e( 'Dispatch Board Push', 'axlemile-bulk-delivery-calculator' ); ?></th>
							<td>
								<label for="axlemile-cloud-push-tickets">
									<input type="checkbox" id="axlemile-cloud-push-tickets" name="<?php echo esc_attr( $option_key ); ?>[cloud_push_tickets]" value="1" <?php checked( $settings['cloud_push_tickets'] ); ?>>
									<?php esc_html_e( 'Push completed WooCommerce bulk orders and quote requests to the AxleMile Dispatch Board', 'axlemile-bulk-delivery-calculator' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Runs non-blocking in the background after email/checkout completes so buyer checkout speed is never affected. Click Save Delivery Settings below after changing this toggle.', 'axlemile-bulk-delivery-calculator' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<div class="axlemile-admin-card">
					<h2><?php esc_html_e( 'Yard and Dispatch Settings', 'axlemile-bulk-delivery-calculator' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row">
								<label for="axlemile-yard-name"><?php esc_html_e( 'Yard Name', 'axlemile-bulk-delivery-calculator' ); ?></label>
							</th>
							<td>
								<input type="text" id="axlemile-yard-name" name="<?php echo esc_attr( $option_key ); ?>[yard_name]" value="<?php echo esc_attr( $settings['yard_name'] ); ?>" class="regular-text" required>
								<p class="description"><?php esc_html_e( 'Shown on customer quote confirmations and dispatch emails.', 'axlemile-bulk-delivery-calculator' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="axlemile-origin-zip"><?php esc_html_e( 'Origin 5-Digit US ZIP', 'axlemile-bulk-delivery-calculator' ); ?></label>
							</th>
							<td>
								<input type="text" id="axlemile-origin-zip" name="<?php echo esc_attr( $option_key ); ?>[origin_zip]" value="<?php echo esc_attr( $settings['origin_zip'] ); ?>" class="small-text axlemile-mono" maxlength="5" pattern="[0-9]{5}" inputmode="numeric" placeholder="43215">
								<p class="description"><?php esc_html_e( 'Required to calculate US road-mile driving distance from your yard to the customer delivery ZIP.', 'axlemile-bulk-delivery-calculator' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="axlemile-yard-phone"><?php esc_html_e( 'Yard Public Phone (Optional)', 'axlemile-bulk-delivery-calculator' ); ?></label>
							</th>
							<td>
								<input type="tel" id="axlemile-yard-phone" name="<?php echo esc_attr( $option_key ); ?>[yard_phone]" value="<?php echo esc_attr( $settings['yard_phone'] ); ?>" class="regular-text" placeholder="(614) 555-0192">
								<p class="description"><?php esc_html_e( 'When filled, renders a click-to-call button inside the calculator and quote confirmation.', 'axlemile-bulk-delivery-calculator' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="axlemile-dispatch-email"><?php esc_html_e( 'Dispatch Notification Email', 'axlemile-bulk-delivery-calculator' ); ?></label>
							</th>
							<td>
								<input type="email" id="axlemile-dispatch-email" name="<?php echo esc_attr( $option_key ); ?>[dispatch_email]" value="<?php echo esc_attr( $settings['dispatch_email'] ); ?>" class="regular-text" required>
								<p class="description"><?php esc_html_e( 'Receives plain-text Load Request Tickets via wp_mail() with Reply-To set to the buyer.', 'axlemile-bulk-delivery-calculator' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="axlemile-accent-color"><?php esc_html_e( 'Brand Accent Color', 'axlemile-bulk-delivery-calculator' ); ?></label>
							</th>
							<td>
								<div class="axlemile-color-row">
									<input type="color" id="axlemile-accent-picker" value="<?php echo esc_attr( $settings['accent_color'] ); ?>" aria-label="<?php esc_attr_e( 'Pick brand accent color', 'axlemile-bulk-delivery-calculator' ); ?>">
									<input type="text" id="axlemile-accent-color" name="<?php echo esc_attr( $option_key ); ?>[accent_color]" value="<?php echo esc_attr( $settings['accent_color'] ); ?>" class="small-text axlemile-mono" maxlength="7" pattern="^#[0-9A-Fa-f]{6}$">
								</div>
								<p class="description"><?php esc_html_e( 'Hex color used for active material borders and primary action buttons (default #1447E6).', 'axlemile-bulk-delivery-calculator' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Footer Attribution (Opt-In)', 'axlemile-bulk-delivery-calculator' ); ?></th>
							<td>
								<label for="axlemile-show-powered-by">
									<input type="checkbox" id="axlemile-show-powered-by" name="<?php echo esc_attr( $option_key ); ?>[show_powered_by]" value="1" <?php checked( $settings['show_powered_by'] ); ?>>
									<?php esc_html_e( 'Show a small "Powered by AxleMile" link below the calculator (off by default).', 'axlemile-bulk-delivery-calculator' ); ?>
								</label>
							</td>
						</tr>
					</table>
				</div>

				<div class="axlemile-admin-card">
					<div class="axlemile-card-head">
						<div>
							<h2><?php esc_html_e( 'Custom Material SKUs', 'axlemile-bulk-delivery-calculator' ); ?></h2>
							<p class="description"><?php esc_html_e( 'Set Unit Price to 0 for Delivery-Only quoting. For Firewood sold by the cord, enter pounds per cord (typical seasoned hardwood is 3500 lb/cord).', 'axlemile-bulk-delivery-calculator' ); ?></p>
						</div>
						<button type="button" class="button button-secondary" id="axlemile-add-material"><?php esc_html_e( '+ Add Material SKU', 'axlemile-bulk-delivery-calculator' ); ?></button>
					</div>

					<div class="axlemile-presets" aria-label="<?php esc_attr_e( 'Quick material density presets', 'axlemile-bulk-delivery-calculator' ); ?>">
						<span class="axlemile-presets-label"><?php esc_html_e( 'Quick add:', 'axlemile-bulk-delivery-calculator' ); ?></span>
						<button type="button" class="button button-small axlemile-preset-btn" data-name="Crushed Stone" data-density="2700" data-price="48" data-unit="ton" data-coverage="1"><?php esc_html_e( 'Stone (2700 lb/yd)', 'axlemile-bulk-delivery-calculator' ); ?></button>
						<button type="button" class="button button-small axlemile-preset-btn" data-name="Washed Sand" data-density="2700" data-price="44" data-unit="ton" data-coverage="1"><?php esc_html_e( 'Sand (2700 lb/yd)', 'axlemile-bulk-delivery-calculator' ); ?></button>
						<button type="button" class="button button-small axlemile-preset-btn" data-name="Clean Fill Dirt" data-density="2200" data-price="24" data-unit="cu_yd" data-coverage="1"><?php esc_html_e( 'Fill Dirt (2200 lb/yd)', 'axlemile-bulk-delivery-calculator' ); ?></button>
						<button type="button" class="button button-small axlemile-preset-btn" data-name="Screened Topsoil" data-density="2200" data-price="36" data-unit="cu_yd" data-coverage="1"><?php esc_html_e( 'Topsoil (2200 lb/yd)', 'axlemile-bulk-delivery-calculator' ); ?></button>
						<button type="button" class="button button-small axlemile-preset-btn" data-name="Bulk Rock Salt" data-density="2160" data-price="135" data-unit="ton" data-coverage="0"><?php esc_html_e( 'Rock Salt (2160 lb/yd)', 'axlemile-bulk-delivery-calculator' ); ?></button>
						<button type="button" class="button button-small axlemile-preset-btn" data-name="Hardwood Mulch" data-density="800" data-price="38" data-unit="cu_yd" data-coverage="1"><?php esc_html_e( 'Mulch (800 lb/yd)', 'axlemile-bulk-delivery-calculator' ); ?></button>
						<button type="button" class="button button-small axlemile-preset-btn" data-name="Seasoned Firewood" data-density="3500" data-price="280" data-unit="cord" data-coverage="0"><?php esc_html_e( 'Firewood (3500 lb/cord)', 'axlemile-bulk-delivery-calculator' ); ?></button>
					</div>

					<div class="axlemile-table-scroll">
						<table class="widefat striped axlemile-data-table" id="axlemile-materials-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'SKU Name', 'axlemile-bulk-delivery-calculator' ); ?></th>
									<th><?php esc_html_e( 'Density (lbs/cu yd or lbs/cord)', 'axlemile-bulk-delivery-calculator' ); ?></th>
									<th><?php esc_html_e( 'Unit Price (USD)', 'axlemile-bulk-delivery-calculator' ); ?></th>
									<th><?php esc_html_e( 'Price Unit', 'axlemile-bulk-delivery-calculator' ); ?></th>
									<th><?php esc_html_e( 'L x W x Depth Helper', 'axlemile-bulk-delivery-calculator' ); ?></th>
									<th><?php esc_html_e( 'Action', 'axlemile-bulk-delivery-calculator' ); ?></th>
								</tr>
							</thead>
							<tbody id="axlemile-materials-body">
								<?php foreach ( $settings['materials'] as $idx => $mat ) : ?>
									<?php $is_cord = ( 'cord' === $mat['price_unit'] ); ?>
									<tr class="axlemile-material-row">
										<td>
											<input type="hidden" name="<?php echo esc_attr( $option_key ); ?>[materials][<?php echo absint( $idx ); ?>][id]" value="<?php echo esc_attr( $mat['id'] ); ?>">
											<input type="text" name="<?php echo esc_attr( $option_key ); ?>[materials][<?php echo absint( $idx ); ?>][name]" value="<?php echo esc_attr( $mat['name'] ); ?>" class="regular-text" required>
										</td>
										<td>
											<div class="axlemile-unit-input">
												<input type="number" name="<?php echo esc_attr( $option_key ); ?>[materials][<?php echo absint( $idx ); ?>][lbs_per_cu_yd]" value="<?php echo esc_attr( $mat['lbs_per_cu_yd'] ); ?>" min="100" max="20000" step="1" class="small-text axlemile-mono" required>
												<span class="axlemile-density-unit"><?php echo esc_html( $is_cord ? __( 'lbs/cord', 'axlemile-bulk-delivery-calculator' ) : __( 'lbs/cu yd', 'axlemile-bulk-delivery-calculator' ) ); ?></span>
											</div>
										</td>
										<td>
											<input type="number" name="<?php echo esc_attr( $option_key ); ?>[materials][<?php echo absint( $idx ); ?>][unit_price]" value="<?php echo esc_attr( number_format( (float) $mat['unit_price'], 2, '.', '' ) ); ?>" min="0" step="0.01" class="small-text axlemile-mono" placeholder="0.00">
										</td>
										<td>
											<select name="<?php echo esc_attr( $option_key ); ?>[materials][<?php echo absint( $idx ); ?>][price_unit]" class="axlemile-price-unit-select">
												<option value="ton" <?php selected( $mat['price_unit'], 'ton' ); ?>><?php esc_html_e( 'Per Ton', 'axlemile-bulk-delivery-calculator' ); ?></option>
												<option value="cu_yd" <?php selected( $mat['price_unit'], 'cu_yd' ); ?>><?php esc_html_e( 'Per Cu Yd', 'axlemile-bulk-delivery-calculator' ); ?></option>
												<option value="cord" <?php selected( $mat['price_unit'], 'cord' ); ?>><?php esc_html_e( 'Per Cord', 'axlemile-bulk-delivery-calculator' ); ?></option>
											</select>
										</td>
										<td class="axlemile-center-cell">
											<input type="checkbox" name="<?php echo esc_attr( $option_key ); ?>[materials][<?php echo absint( $idx ); ?>][supports_coverage]" value="1" class="axlemile-coverage-check" <?php checked( ! empty( $mat['supports_coverage'] ) && ! $is_cord ); ?> <?php disabled( $is_cord ); ?>>
										</td>
										<td>
											<button type="button" class="button button-link-delete axlemile-remove-material"><?php esc_html_e( 'Remove', 'axlemile-bulk-delivery-calculator' ); ?></button>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>

				<div class="axlemile-admin-card">
					<div class="axlemile-card-head">
						<div>
							<h2><?php esc_html_e( 'Multi-Truck Dump Fleet (1 to 5 Trucks)', 'axlemile-bulk-delivery-calculator' ); ?></h2>
							<p class="description"><?php esc_html_e( 'For every quote, the calculator checks weight and volume limits on each truck within service radius and selects the lowest-cost legal truck and trip count.', 'axlemile-bulk-delivery-calculator' ); ?></p>
						</div>
						<button type="button" class="button button-secondary" id="axlemile-add-truck"><?php esc_html_e( '+ Add Truck', 'axlemile-bulk-delivery-calculator' ); ?></button>
					</div>

					<div class="axlemile-table-scroll">
						<table class="widefat striped axlemile-data-table" id="axlemile-fleet-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Truck Name', 'axlemile-bulk-delivery-calculator' ); ?></th>
									<th><?php esc_html_e( 'Max Payload (tons)', 'axlemile-bulk-delivery-calculator' ); ?></th>
									<th><?php esc_html_e( 'Max Volume (cu yd)', 'axlemile-bulk-delivery-calculator' ); ?></th>
									<th><?php esc_html_e( 'Base Fee ($)', 'axlemile-bulk-delivery-calculator' ); ?></th>
									<th><?php esc_html_e( 'Per-Mile ($)', 'axlemile-bulk-delivery-calculator' ); ?></th>
									<th><?php esc_html_e( 'Free Miles', 'axlemile-bulk-delivery-calculator' ); ?></th>
									<th><?php esc_html_e( 'Max Radius (mi)', 'axlemile-bulk-delivery-calculator' ); ?></th>
									<th><?php esc_html_e( 'Action', 'axlemile-bulk-delivery-calculator' ); ?></th>
								</tr>
							</thead>
							<tbody id="axlemile-fleet-body">
								<?php foreach ( $settings['fleet'] as $idx => $truck ) : ?>
									<tr class="axlemile-truck-row">
										<td>
											<input type="hidden" name="<?php echo esc_attr( $option_key ); ?>[fleet][<?php echo absint( $idx ); ?>][id]" value="<?php echo esc_attr( $truck['id'] ); ?>">
											<input type="text" name="<?php echo esc_attr( $option_key ); ?>[fleet][<?php echo absint( $idx ); ?>][name]" value="<?php echo esc_attr( $truck['name'] ); ?>" class="regular-text" required>
										</td>
										<td><input type="number" name="<?php echo esc_attr( $option_key ); ?>[fleet][<?php echo absint( $idx ); ?>][max_tons]" value="<?php echo esc_attr( $truck['max_tons'] ); ?>" min="0.5" max="100" step="0.1" class="small-text axlemile-mono" required></td>
										<td><input type="number" name="<?php echo esc_attr( $option_key ); ?>[fleet][<?php echo absint( $idx ); ?>][max_yards]" value="<?php echo esc_attr( $truck['max_yards'] ); ?>" min="0.5" max="150" step="0.1" class="small-text axlemile-mono" required></td>
										<td><input type="number" name="<?php echo esc_attr( $option_key ); ?>[fleet][<?php echo absint( $idx ); ?>][base_fee]" value="<?php echo esc_attr( number_format( (float) $truck['base_fee'], 2, '.', '' ) ); ?>" min="0" step="0.01" class="small-text axlemile-mono" required></td>
										<td><input type="number" name="<?php echo esc_attr( $option_key ); ?>[fleet][<?php echo absint( $idx ); ?>][per_mile]" value="<?php echo esc_attr( number_format( (float) $truck['per_mile'], 2, '.', '' ) ); ?>" min="0" step="0.01" class="small-text axlemile-mono" required></td>
										<td><input type="number" name="<?php echo esc_attr( $option_key ); ?>[fleet][<?php echo absint( $idx ); ?>][free_miles]" value="<?php echo esc_attr( $truck['free_miles'] ); ?>" min="0" step="0.5" class="small-text axlemile-mono" required></td>
										<td><input type="number" name="<?php echo esc_attr( $option_key ); ?>[fleet][<?php echo absint( $idx ); ?>][max_radius]" value="<?php echo esc_attr( $truck['max_radius'] ); ?>" min="1" max="500" step="1" class="small-text axlemile-mono" required></td>
										<td><button type="button" class="button button-link-delete axlemile-remove-truck"><?php esc_html_e( 'Remove', 'axlemile-bulk-delivery-calculator' ); ?></button></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>

				<div class="axlemile-admin-card">
					<h2>
						<?php esc_html_e( 'WooCommerce Checkout & Dump-Pin Map', 'axlemile-bulk-delivery-calculator' ); ?>
						<span class="axlemile-status-pill <?php echo $wc_active ? 'is-active' : 'is-inactive'; ?>">
							<?php echo $wc_active ? esc_html__( 'WooCommerce Active', 'axlemile-bulk-delivery-calculator' ) : esc_html__( 'WooCommerce Not Active', 'axlemile-bulk-delivery-calculator' ); ?>
						</span>
						<span id="axlemile-wc-entitlement-pill" class="axlemile-status-pill <?php echo $cloud_entitled ? 'is-active' : 'is-expired'; ?>">
							<?php echo $cloud_entitled ? esc_html__( 'Cloud Key Active', 'axlemile-bulk-delivery-calculator' ) : esc_html__( 'Cloud Key Required', 'axlemile-bulk-delivery-calculator' ); ?>
						</span>
					</h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Click-to-Drop Dump-Pin Map', 'axlemile-bulk-delivery-calculator' ); ?></th>
							<td>
								<label for="axlemile-droppin-enabled">
									<input type="checkbox" id="axlemile-droppin-enabled" name="<?php echo esc_attr( $option_key ); ?>[droppin_enabled]" value="1" <?php checked( $settings['droppin_enabled'] ); ?>>
									<?php esc_html_e( 'Enable interactive OpenStreetMap Dump-Pin picker on the quote form and WooCommerce Checkout', 'axlemile-bulk-delivery-calculator' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Requires an active AxleMile Cloud Key (7-day staging test key, Starter $490/yr, Pro $990/yr, or Agency 5-Site $990/yr). Uses bundled local Leaflet 1.9.4 assets (no external CDN scripts). Drop-pin coordinates already saved on historical WooCommerce orders always remain visible.', 'axlemile-bulk-delivery-calculator' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Checkout Shipping Method', 'axlemile-bulk-delivery-calculator' ); ?></th>
							<td>
								<label for="axlemile-wc-shipping-enabled">
									<input type="checkbox" id="axlemile-wc-shipping-enabled" name="<?php echo esc_attr( $option_key ); ?>[wc_shipping_enabled]" value="1" <?php checked( $settings['wc_shipping_enabled'] ); ?>>
									<?php esc_html_e( 'Enable native "AxleMile Bulk Dump-Truck Delivery" WooCommerce Shipping Method', 'axlemile-bulk-delivery-calculator' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'Requires an active AxleMile Cloud Key above. Calculates authoritative multi-truck road-mile, weight, volume, and multi-material split rates inside WooCommerce Shipping Zones (Classic Checkout, Cart/Checkout Blocks, and HPOS ready).', 'axlemile-bulk-delivery-calculator' ); ?>
									<?php if ( $wc_active ) : ?>
										<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ); ?>"><?php esc_html_e( 'Open WooCommerce Shipping Zones', 'axlemile-bulk-delivery-calculator' ); ?></a>
									<?php endif; ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Single Product Pages', 'axlemile-bulk-delivery-calculator' ); ?></th>
							<td>
								<label for="axlemile-wc-enabled">
									<input type="checkbox" id="axlemile-wc-enabled" name="<?php echo esc_attr( $option_key ); ?>[wc_enabled]" value="1" <?php checked( $settings['wc_enabled'] ); ?>>
									<?php esc_html_e( 'Show Delivery Calculator on WooCommerce Single Product Pages (Free)', 'axlemile-bulk-delivery-calculator' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Works free with no Cloud Key. You can also link each product to a material SKU, checkout bulk unit, and quantity per item under Product Data > Shipping.', 'axlemile-bulk-delivery-calculator' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="axlemile-wc-hook"><?php esc_html_e( 'Product Page Placement', 'axlemile-bulk-delivery-calculator' ); ?></label>
							</th>
							<td>
								<select id="axlemile-wc-hook" name="<?php echo esc_attr( $option_key ); ?>[wc_hook]">
									<option value="woocommerce_after_add_to_cart_form" <?php selected( $settings['wc_hook'], 'woocommerce_after_add_to_cart_form' ); ?>><?php esc_html_e( 'After Add to Cart Form (Recommended)', 'axlemile-bulk-delivery-calculator' ); ?></option>
									<option value="woocommerce_after_single_product_summary" <?php selected( $settings['wc_hook'], 'woocommerce_after_single_product_summary' ); ?>><?php esc_html_e( 'After Single Product Summary (Full Width)', 'axlemile-bulk-delivery-calculator' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="axlemile-wc-categories"><?php esc_html_e( 'Category Slug Filter (Optional)', 'axlemile-bulk-delivery-calculator' ); ?></label>
							</th>
							<td>
								<input type="text" id="axlemile-wc-categories" name="<?php echo esc_attr( $option_key ); ?>[wc_categories]" value="<?php echo esc_attr( $settings['wc_categories'] ); ?>" class="regular-text" placeholder="gravel, mulch, topsoil, firewood">
								<p class="description"><?php esc_html_e( 'Comma-separated WooCommerce product category slugs. Leave blank to show on all products when enabled above.', 'axlemile-bulk-delivery-calculator' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<?php submit_button( __( 'Save Delivery Settings', 'axlemile-bulk-delivery-calculator' ) ); ?>
			</form>

			<div class="axlemile-admin-grid">
				<div class="axlemile-admin-card axlemile-info-card">
					<h2><?php esc_html_e( 'Shortcode and Block Usage', 'axlemile-bulk-delivery-calculator' ); ?></h2>
					<p><?php esc_html_e( 'Add the free page calculator to any page or post with the Gutenberg block "AxleMile Bulk Delivery Calculator" or with this shortcode:', 'axlemile-bulk-delivery-calculator' ); ?></p>
					<p><code>[axlemile_calculator]</code></p>
					<p><?php esc_html_e( 'Optional shortcode attributes:', 'axlemile-bulk-delivery-calculator' ); ?></p>
					<ul class="axlemile-code-list">
						<li><code>title="Calculate Bulk Delivery"</code> <?php esc_html_e( 'Overrides the widget heading.', 'axlemile-bulk-delivery-calculator' ); ?></li>
						<li><code>material="crushed-limestone-57"</code> <?php esc_html_e( 'Pre-selects a material SKU by slug or exact name.', 'axlemile-bulk-delivery-calculator' ); ?></li>
						<li><code>accent="#1447E6"</code> <?php esc_html_e( 'Overrides the accent hex color on this embed.', 'axlemile-bulk-delivery-calculator' ); ?></li>
						<li><code>origin_zip="43215"</code> <?php esc_html_e( 'Overrides the yard origin ZIP for multi-yard pages.', 'axlemile-bulk-delivery-calculator' ); ?></li>
					</ul>
				</div>

				<div class="axlemile-admin-card axlemile-tariff-card">
					<h2><?php esc_html_e( 'AxleMile Pricing & Plans', 'axlemile-bulk-delivery-calculator' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Flat annual pricing with 0% per-order fees and a 30-day 100% money-back guarantee. Generate a 7-day staging test key (no credit card required) or book our 48-hour Done-For-You staging install.', 'axlemile-bulk-delivery-calculator' ); ?></p>
					<table class="widefat axlemile-tariff-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Plan', 'axlemile-bulk-delivery-calculator' ); ?></th>
								<th><?php esc_html_e( 'Rate', 'axlemile-bulk-delivery-calculator' ); ?></th>
								<th><?php esc_html_e( 'Order Fee', 'axlemile-bulk-delivery-calculator' ); ?></th>
								<th><?php esc_html_e( 'Included', 'axlemile-bulk-delivery-calculator' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<tr>
								<td><strong><?php esc_html_e( 'Free Page Calculator', 'axlemile-bulk-delivery-calculator' ); ?></strong></td>
								<td class="axlemile-mono">$0/yr</td>
								<td class="axlemile-mono">0%</td>
								<td><?php esc_html_e( 'Standalone [axlemile_calculator] shortcode, Gutenberg block, optional single-product estimator, US road-mile quoting, coverage helper, and email dispatch (no API key needed).', 'axlemile-bulk-delivery-calculator' ); ?></td>
							</tr>
							<tr>
								<td><strong><?php esc_html_e( 'Starter + 48-Hr DFY Install', 'axlemile-bulk-delivery-calculator' ); ?></strong></td>
								<td class="axlemile-mono">$789 total<br><small>($299 setup + $490/yr)</small></td>
								<td class="axlemile-mono">0%</td>
								<td><?php esc_html_e( 'We install and configure AxleMile on your WooCommerce staging site in 48 hours, verify 5 local ZIPs plus a live multi-truck & driveway drop-pin test order, and include 1 year of Starter Annual ($490/yr renewal). 30-day 100% money-back guarantee.', 'axlemile-bulk-delivery-calculator' ); ?></td>
							</tr>
							<tr>
								<td><strong><?php esc_html_e( 'Starter Annual', 'axlemile-bulk-delivery-calculator' ); ?></strong></td>
								<td class="axlemile-mono">$490/yr</td>
								<td class="axlemile-mono">0%</td>
								<td><?php esc_html_e( '1 yard, up to 3 dump trucks. Live WooCommerce Checkout multi-truck shipping rates, automatic load & multi-material splits, click-to-drop driveway pin maps, hosted /q/ quote link, and Driver Load Ticket board.', 'axlemile-bulk-delivery-calculator' ); ?></td>
							</tr>
							<tr>
								<td><strong><?php esc_html_e( 'Pro Annual', 'axlemile-bulk-delivery-calculator' ); ?></strong></td>
								<td class="axlemile-mono">$990/yr<br><small>($1,489 w/ Multi-Yard DFY)</small></td>
								<td class="axlemile-mono">0%</td>
								<td><?php esc_html_e( 'Unlimited branch yards and dump trucks, multi-yard routing and catalog sync, multi-stop dispatch workflows, priority support, and full WooCommerce order ticket sync.', 'axlemile-bulk-delivery-calculator' ); ?></td>
							</tr>
							<tr>
								<td><strong><?php esc_html_e( 'Agency 5-Site Bundle', 'axlemile-bulk-delivery-calculator' ); ?></strong></td>
								<td class="axlemile-mono">$990/yr</td>
								<td class="axlemile-mono">0%</td>
								<td><?php esc_html_e( 'Up to 5 independent client WooCommerce yards under one annual license ($198/site/yr). Ideal for WooCommerce agencies and regional dealer groups.', 'axlemile-bulk-delivery-calculator' ); ?></td>
							</tr>
						</tbody>
					</table>
					<p class="axlemile-tariff-actions">
						<a href="<?php echo esc_url( 'https://www.axlemile.com/setup?utm_source=plugin' ); ?>" class="button button-primary" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Book $789 48-Hr Done-For-You Install (30-Day Full Refund)', 'axlemile-bulk-delivery-calculator' ); ?>
						</a>
						<a href="<?php echo esc_url( 'https://buy.stripe.com/00wcN5f0K2cS7EjeT02sM0k' ); ?>" class="button button-secondary" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Start $789 DFY Checkout', 'axlemile-bulk-delivery-calculator' ); ?>
						</a>
						<a href="<?php echo esc_url( 'https://www.axlemile.com/start' ); ?>" class="button button-secondary" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Get 7-Day Staging Test Key', 'axlemile-bulk-delivery-calculator' ); ?>
						</a>
						<a href="<?php echo esc_url( 'https://www.axlemile.com/app' ); ?>" class="button button-secondary" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Open Yard Portal', 'axlemile-bulk-delivery-calculator' ); ?>
						</a>
					</p>
				</div>
			</div>
		</div>
		<?php
	}
}
