<?php
/**
 * Optional AxleMile Cloud Connect sync and Driver Load Ticket dispatch push.
 *
 * @package AxleMile_Bulk_Delivery_Calculator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connects WordPress to AxleMile Cloud (optional) for catalog sync and dispatch tickets.
 */
class AxleMile_BDC_Cloud {

	/**
	 * AxleMile Cloud yard configuration endpoint.
	 *
	 * @var string
	 */
	const CONFIG_API_URL = 'https://www.axlemile.com/api/wp/config';

	/**
	 * AxleMile Cloud authoritative WooCommerce multi-truck rate endpoint.
	 *
	 * @var string
	 */
	const RATE_API_URL = 'https://www.axlemile.com/api/wp/rate';

	/**
	 * AxleMile Cloud dispatch ticket push endpoint.
	 *
	 * @var string
	 */
	const TICKET_API_URL = 'https://www.axlemile.com/api/wp/ticket';

	/**
	 * Transient TTL in seconds for cached WooCommerce checkout rate responses (5 minutes).
	 *
	 * @var int
	 */
	const RATE_CACHE_TTL = 300;

	/**
	 * HPOS order meta key ensuring a WooCommerce order is only pushed once.
	 *
	 * @var string
	 */
	const ORDER_META_SYNCED = '_axlemile_cloud_synced';

	/**
	 * Register admin AJAX and WooCommerce dispatch push hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_axlemile_cloud_sync', array( __CLASS__, 'handle_cloud_sync' ) );
		add_action( 'wp_ajax_axlemile_cloud_disconnect', array( __CLASS__, 'handle_cloud_disconnect' ) );

		if ( class_exists( 'WooCommerce' ) ) {
			add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'maybe_push_wc_order' ), 20, 1 );
			add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'maybe_push_wc_order' ), 20, 1 );
		}
	}

	/**
	 * Mask a stored API key for safe display in WordPress Admin.
	 *
	 * @param string $api_key Raw saved API key.
	 * @return string
	 */
	public static function mask_api_key( $api_key ) {
		$key = trim( (string) $api_key );
		$len = strlen( $key );
		if ( 0 === $len ) {
			return '';
		}
		if ( $len <= 8 ) {
			return str_repeat( '*', $len );
		}
		$prefix_len = ( 0 === strpos( $key, 'axm_live_' ) ) ? 9 : ( ( 0 === strpos( $key, 'axm_test_' ) ) ? 9 : 4 );
		$prefix     = substr( $key, 0, min( $prefix_len, $len - 4 ) );
		$suffix     = substr( $key, -4 );
		return $prefix . '****' . $suffix;
	}

	/**
	 * Sanitize a raw AxleMile Connect API key.
	 *
	 * @param string $raw Raw input string.
	 * @return string
	 */
	public static function sanitize_api_key( $raw ) {
		$clean = trim( sanitize_text_field( (string) $raw ) );
		$clean = preg_replace( '/[^A-Za-z0-9_\-\.]/', '', $clean );
		return substr( (string) $clean, 0, 128 );
	}

	/**
	 * Normalize a cloud entitlement plan to none | trial | starter | pro | agency | expired.
	 *
	 * @param string $raw Raw entitlement plan string.
	 * @return string
	 */
	public static function sanitize_cloud_plan( $raw ) {
		$plan = sanitize_key( (string) $raw );
		if ( in_array( $plan, array( 'none', 'trial', 'starter', 'pro', 'agency', 'expired' ), true ) ) {
			return $plan;
		}
		return 'none';
	}

	/**
	 * Determine whether this site has an active AxleMile Cloud Key entitlement for
	 * WooCommerce Checkout rates, multi-truck load splits, and driveway drop-pin maps.
	 *
	 * Returns true ONLY when a Cloud API key is stored, cloud_entitled is truthy,
	 * the plan is not expired, and (for trial plans with a trial_ends_at timestamp)
	 * the trial end timestamp is still in the future.
	 *
	 * @param array|null $settings Optional plugin settings array.
	 * @return bool
	 */
	public static function has_active_checkout_entitlement( $settings = null ) {
		if ( null === $settings ) {
			$settings = AxleMile_BDC_Settings::get_settings();
		}

		if ( ! is_array( $settings ) ) {
			return false;
		}

		$api_key = isset( $settings['cloud_api_key'] ) ? trim( (string) $settings['cloud_api_key'] ) : '';
		if ( '' === $api_key ) {
			return false;
		}

		if ( empty( $settings['cloud_entitled'] ) ) {
			return false;
		}

		$plan = isset( $settings['cloud_plan'] ) ? self::sanitize_cloud_plan( $settings['cloud_plan'] ) : 'none';
		if ( 'expired' === $plan ) {
			return false;
		}

		if ( 'trial' === $plan && ! empty( $settings['cloud_trial_ends_at'] ) ) {
			$ends_ts = strtotime( (string) $settings['cloud_trial_ends_at'] );
			if ( false === $ends_ts || $ends_ts <= time() ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Compute remaining free-trial days using live clock when cloud_trial_ends_at is set.
	 *
	 * @param array $settings Plugin settings array.
	 * @return int
	 */
	public static function get_trial_days_remaining( $settings ) {
		if ( ! is_array( $settings ) ) {
			return 0;
		}

		if ( ! empty( $settings['cloud_trial_ends_at'] ) ) {
			$ends_ts = strtotime( (string) $settings['cloud_trial_ends_at'] );
			if ( false !== $ends_ts ) {
				$diff = $ends_ts - time();
				if ( $diff <= 0 ) {
					return 0;
				}
				return max( 1, (int) ceil( $diff / DAY_IN_SECONDS ) );
			}
		}

		return isset( $settings['cloud_trial_days_left'] ) ? max( 0, (int) $settings['cloud_trial_days_left'] ) : 0;
	}

	/**
	 * Build a clear status badge summary for WordPress Admin UI screens.
	 *
	 * @param array|null $settings Optional plugin settings array.
	 * @return array
	 */
	public static function get_entitlement_status_badge( $settings = null ) {
		if ( null === $settings ) {
			$settings = AxleMile_BDC_Settings::get_settings();
		}

		$api_key   = isset( $settings['cloud_api_key'] ) ? trim( (string) $settings['cloud_api_key'] ) : '';
		$plan      = isset( $settings['cloud_plan'] ) ? self::sanitize_cloud_plan( $settings['cloud_plan'] ) : 'none';
		$entitled  = self::has_active_checkout_entitlement( $settings );
		$days_left = self::get_trial_days_remaining( $settings );

		if ( '' === $api_key ) {
			return array(
				'label'       => __( 'Not Connected - Free Page Calculator Mode', 'axlemile-bulk-delivery-calculator' ),
				'state'       => 'disconnected',
				'entitled'    => false,
				'plan'        => 'none',
				'days_left'   => 0,
				'billing_url' => 'https://www.axlemile.com/start',
			);
		}

		if ( $entitled ) {
			if ( 'agency' === $plan ) {
				return array(
					'label'       => __( 'Active · Agency 5-Site ($990/yr)', 'axlemile-bulk-delivery-calculator' ),
					'state'       => 'active',
					'entitled'    => true,
					'plan'        => 'agency',
					'days_left'   => 0,
					'billing_url' => 'https://www.axlemile.com/app',
				);
			}

			if ( 'pro' === $plan ) {
				return array(
					'label'       => __( 'Active · Pro ($990/yr)', 'axlemile-bulk-delivery-calculator' ),
					'state'       => 'active',
					'entitled'    => true,
					'plan'        => 'pro',
					'days_left'   => 0,
					'billing_url' => 'https://www.axlemile.com/app',
				);
			}

			if ( 'starter' === $plan ) {
				return array(
					'label'       => __( 'Active · Starter ($490/yr)', 'axlemile-bulk-delivery-calculator' ),
					'state'       => 'active',
					'entitled'    => true,
					'plan'        => 'starter',
					'days_left'   => 0,
					'billing_url' => 'https://www.axlemile.com/app',
				);
			}

			$remaining = max( 1, $days_left );
			if ( $remaining <= 7 ) {
				$trial_label = sprintf(
					/* translators: %d: number of staging key days remaining */
					__( '7-Day Staging Key (%d days left)', 'axlemile-bulk-delivery-calculator' ),
					$remaining
				);
			} else {
				$trial_label = sprintf(
					/* translators: %d: number of staging key days remaining */
					__( 'Staging Test Key (%d days left)', 'axlemile-bulk-delivery-calculator' ),
					$remaining
				);
			}

			return array(
				'label'       => $trial_label,
				'state'       => 'trial',
				'entitled'    => true,
				'plan'        => 'trial',
				'days_left'   => $remaining,
				'billing_url' => 'https://www.axlemile.com/app',
			);
		}

		return array(
			'label'       => __( 'Staging Key Expired - Upgrade in Yard Portal', 'axlemile-bulk-delivery-calculator' ),
			'state'       => 'expired',
			'entitled'    => false,
			'plan'        => 'expired',
			'days_left'   => 0,
			'billing_url' => 'https://www.axlemile.com/app',
		);
	}

	/**
	 * Normalize a cloud plan tier to free | starter | pro | agency.
	 *
	 * @param string $raw Raw plan string.
	 * @return string
	 */
	public static function sanitize_plan_tier( $raw ) {
		$tier = sanitize_key( (string) $raw );
		if ( in_array( $tier, array( 'free', 'starter', 'pro', 'agency' ), true ) ) {
			return $tier;
		}
		return 'free';
	}

	/**
	 * Human-readable badge label for a cloud plan tier.
	 *
	 * @param string $tier Normalized plan tier.
	 * @return string
	 */
	public static function get_plan_label( $tier ) {
		switch ( self::sanitize_plan_tier( $tier ) ) {
			case 'agency':
				return __( 'Agency 5-Site $990/yr', 'axlemile-bulk-delivery-calculator' );
			case 'pro':
				return __( 'Pro $990/yr', 'axlemile-bulk-delivery-calculator' );
			case 'starter':
				return __( 'Starter $490/yr', 'axlemile-bulk-delivery-calculator' );
			default:
				return __( 'Free', 'axlemile-bulk-delivery-calculator' );
		}
	}

	/**
	 * Parse and sanitize an AxleMile Cloud /api/wp/config JSON response body.
	 *
	 * @param mixed $body Decoded JSON associative array.
	 * @return array|WP_Error
	 */
	public static function parse_config_response( $body ) {
		if ( ! is_array( $body ) ) {
			return new WP_Error(
				'cloud_invalid_response',
				__( 'Received an invalid response from AxleMile Cloud.', 'axlemile-bulk-delivery-calculator' ),
				array( 'status' => 502 )
			);
		}

		// Support top-level fields or nested under 'store' / 'yard'.
		$store = isset( $body['store'] ) && is_array( $body['store'] )
			? $body['store']
			: ( isset( $body['yard'] ) && is_array( $body['yard'] ) ? $body['yard'] : $body );

		$yard_name = '';
		if ( isset( $store['yardName'] ) ) {
			$yard_name = sanitize_text_field( (string) $store['yardName'] );
		} elseif ( isset( $store['yard_name'] ) ) {
			$yard_name = sanitize_text_field( (string) $store['yard_name'] );
		} elseif ( isset( $store['name'] ) ) {
			$yard_name = sanitize_text_field( (string) $store['name'] );
		}
		$yard_name = substr( trim( $yard_name ), 0, 120 );

		$store_slug = '';
		if ( isset( $store['storeSlug'] ) ) {
			$store_slug = sanitize_title( (string) $store['storeSlug'] );
		} elseif ( isset( $store['store_slug'] ) ) {
			$store_slug = sanitize_title( (string) $store['store_slug'] );
		} elseif ( isset( $store['slug'] ) ) {
			$store_slug = sanitize_title( (string) $store['slug'] );
		}

		$hosted_url = '';
		if ( isset( $store['hostedCalculatorUrl'] ) ) {
			$hosted_url = esc_url_raw( (string) $store['hostedCalculatorUrl'] );
		} elseif ( isset( $store['hostedUrl'] ) ) {
			$hosted_url = esc_url_raw( (string) $store['hostedUrl'] );
		} elseif ( isset( $store['hosted_url'] ) ) {
			$hosted_url = esc_url_raw( (string) $store['hosted_url'] );
		} elseif ( '' !== $store_slug ) {
			$hosted_url = 'https://www.axlemile.com/q/' . $store_slug;
		}

		// Parse explicit entitlement payload returned by /api/wp/config (v1.2.0+).
		$entitlement_raw       = isset( $body['entitlement'] ) && is_array( $body['entitlement'] ) ? $body['entitlement'] : null;
		$cloud_entitled        = false;
		$cloud_plan            = 'none';
		$cloud_trial_ends_at   = '';
		$cloud_trial_days_left = 0;
		$billing_url           = 'https://www.axlemile.com/app';

		$plan_tier_raw = '';
		if ( isset( $body['planTier'] ) ) {
			$plan_tier_raw = (string) $body['planTier'];
		} elseif ( isset( $body['plan_tier'] ) ) {
			$plan_tier_raw = (string) $body['plan_tier'];
		} elseif ( isset( $store['billingTier'] ) ) {
			$plan_tier_raw = (string) $store['billingTier'];
		} elseif ( isset( $store['planTier'] ) ) {
			$plan_tier_raw = (string) $store['planTier'];
		} elseif ( isset( $store['plan'] ) ) {
			$plan_tier_raw = (string) $store['plan'];
		} elseif ( null !== $entitlement_raw && isset( $entitlement_raw['plan'] ) ) {
			$plan_tier_raw = (string) $entitlement_raw['plan'];
		}
		$plan_tier = self::sanitize_plan_tier( $plan_tier_raw );

		$plan_status_raw = '';
		if ( isset( $body['planStatus'] ) ) {
			$plan_status_raw = (string) $body['planStatus'];
		} elseif ( isset( $body['plan_status'] ) ) {
			$plan_status_raw = (string) $body['plan_status'];
		} elseif ( null !== $entitlement_raw && isset( $entitlement_raw['status'] ) ) {
			$plan_status_raw = (string) $entitlement_raw['status'];
		} elseif ( isset( $store['billingStatus'] ) ) {
			$plan_status_raw = (string) $store['billingStatus'];
		} elseif ( isset( $store['planStatus'] ) ) {
			$plan_status_raw = (string) $store['planStatus'];
		} else {
			$plan_status_raw = 'connected';
		}
		$plan_status = sanitize_key( $plan_status_raw );
		if ( '' === $plan_status ) {
			$plan_status = 'connected';
		}

		if ( null !== $entitlement_raw ) {
			$cloud_entitled = ! empty( $entitlement_raw['entitled'] );
			$cloud_plan     = isset( $entitlement_raw['plan'] ) ? self::sanitize_cloud_plan( $entitlement_raw['plan'] ) : 'none';
			if ( ! $cloud_entitled && 'none' === $cloud_plan ) {
				$cloud_plan = 'expired';
			}
			if ( ! empty( $entitlement_raw['trialEndsAt'] ) && is_string( $entitlement_raw['trialEndsAt'] ) ) {
				$cloud_trial_ends_at = sanitize_text_field( $entitlement_raw['trialEndsAt'] );
			}
			if ( isset( $entitlement_raw['trialDaysRemaining'] ) && is_numeric( $entitlement_raw['trialDaysRemaining'] ) ) {
				$cloud_trial_days_left = max( 0, (int) $entitlement_raw['trialDaysRemaining'] );
			}
			if ( ! empty( $entitlement_raw['billingUrl'] ) && is_string( $entitlement_raw['billingUrl'] ) ) {
				$billing_url = esc_url_raw( $entitlement_raw['billingUrl'] );
			}
		} elseif ( in_array( $plan_tier, array( 'starter', 'pro' ), true ) && in_array( $plan_status, array( 'active', 'trialing', 'connected' ), true ) ) {
			$cloud_entitled = true;
			$cloud_plan     = $plan_tier;
		} elseif ( 'trial' === $plan_status || 'trialing' === $plan_status ) {
			$cloud_entitled = true;
			$cloud_plan     = 'trial';
		}

		$origin_zip_raw = isset( $store['originZip'] ) ? (string) $store['originZip'] : ( isset( $store['origin_zip'] ) ? (string) $store['origin_zip'] : '' );
		$origin_zip     = preg_replace( '/[^0-9]/', '', $origin_zip_raw );
		if ( 5 !== strlen( $origin_zip ) ) {
			$origin_zip = '';
		}

		$yard_phone_raw = '';
		if ( isset( $store['yardPhone'] ) ) {
			$yard_phone_raw = (string) $store['yardPhone'];
		} elseif ( isset( $store['yard_phone'] ) ) {
			$yard_phone_raw = (string) $store['yard_phone'];
		} elseif ( isset( $store['phone'] ) ) {
			$yard_phone_raw = (string) $store['phone'];
		}
		$yard_phone = substr( preg_replace( '/[^0-9\+\-\(\)\.\s]/', '', sanitize_text_field( $yard_phone_raw ) ), 0, 32 );

		$dispatch_email_raw = isset( $store['dispatchEmail'] ) ? (string) $store['dispatchEmail'] : ( isset( $store['dispatch_email'] ) ? (string) $store['dispatch_email'] : '' );
		$dispatch_email     = sanitize_email( $dispatch_email_raw );
		if ( ! is_email( $dispatch_email ) ) {
			$dispatch_email = '';
		}

		$accent_raw = '';
		if ( isset( $store['accentColor'] ) ) {
			$accent_raw = (string) $store['accentColor'];
		} elseif ( isset( $store['accentHex'] ) ) {
			$accent_raw = (string) $store['accentHex'];
		} elseif ( isset( $store['accent_hex'] ) ) {
			$accent_raw = (string) $store['accent_hex'];
		}
		$accent_color = sanitize_hex_color( trim( $accent_raw ) );
		$accent_color = $accent_color ? strtoupper( $accent_color ) : '';

		// Normalize optional materials/catalog and fleet/trucks payloads to plugin schema.
		$density_defaults = array(
			'stone'    => 2700,
			'sand'     => 2800,
			'fill'     => 2600,
			'soil'     => 2100,
			'salt'     => 2160,
			'mulch'    => 850,
			'firewood' => 3500,
		);

		$raw_materials = array();
		if ( isset( $body['materials'] ) && is_array( $body['materials'] ) ) {
			$raw_materials = $body['materials'];
		} elseif ( isset( $body['catalog'] ) && is_array( $body['catalog'] ) ) {
			$raw_materials = $body['catalog'];
		} elseif ( isset( $store['materials'] ) && is_array( $store['materials'] ) ) {
			$raw_materials = $store['materials'];
		}

		$normalized_materials = array();
		foreach ( $raw_materials as $mat ) {
			if ( ! is_array( $mat ) ) {
				continue;
			}
			if ( array_key_exists( 'enabled', $mat ) && ! $mat['enabled'] ) {
				continue;
			}
			$density_key = isset( $mat['densityId'] ) ? sanitize_key( (string) $mat['densityId'] ) : '';
			$default_lbs = isset( $density_defaults[ $density_key ] ) ? $density_defaults[ $density_key ] : 2700;
			$price_unit  = isset( $mat['price_unit'] ) ? $mat['price_unit'] : ( isset( $mat['priceUnit'] ) ? $mat['priceUnit'] : 'ton' );
			$unit_price  = 0;
			if ( isset( $mat['unit_price'] ) ) {
				$unit_price = $mat['unit_price'];
			} elseif ( isset( $mat['unitPrice'] ) ) {
				$unit_price = $mat['unitPrice'];
			} elseif ( isset( $mat['unitPriceUsd'] ) && is_numeric( $mat['unitPriceUsd'] ) ) {
				$unit_price = $mat['unitPriceUsd'];
			}

			$normalized_materials[] = array(
				'id'                => isset( $mat['id'] ) ? $mat['id'] : ( isset( $mat['skuId'] ) ? $mat['skuId'] : '' ),
				'name'              => isset( $mat['name'] ) ? $mat['name'] : '',
				'lbs_per_cu_yd'     => isset( $mat['lbs_per_cu_yd'] ) ? $mat['lbs_per_cu_yd'] : ( isset( $mat['lbsPerYard'] ) ? $mat['lbsPerYard'] : $default_lbs ),
				'unit_price'        => $unit_price,
				'price_unit'        => $price_unit,
				'supports_coverage' => isset( $mat['supports_coverage'] ) ? $mat['supports_coverage'] : ( isset( $mat['supportsCoverage'] ) ? $mat['supportsCoverage'] : ( 'cord' !== $price_unit ) ),
			);
		}

		$raw_fleet = array();
		if ( isset( $body['fleet'] ) && is_array( $body['fleet'] ) ) {
			$raw_fleet = $body['fleet'];
		} elseif ( isset( $body['trucks'] ) && is_array( $body['trucks'] ) ) {
			$raw_fleet = $body['trucks'];
		} elseif ( isset( $store['fleet'] ) && is_array( $store['fleet'] ) ) {
			$raw_fleet = $store['fleet'];
		}

		$normalized_fleet = array();
		foreach ( $raw_fleet as $truck ) {
			if ( ! is_array( $truck ) ) {
				continue;
			}
			$max_tons = 15;
			if ( isset( $truck['max_tons'] ) ) {
				$max_tons = $truck['max_tons'];
			} elseif ( isset( $truck['maxTons'] ) ) {
				$max_tons = $truck['maxTons'];
			} elseif ( isset( $truck['maxPayloadTons'] ) ) {
				$max_tons = $truck['maxPayloadTons'];
			}

			$max_yards = 14;
			if ( isset( $truck['max_yards'] ) ) {
				$max_yards = $truck['max_yards'];
			} elseif ( isset( $truck['maxYards'] ) ) {
				$max_yards = $truck['maxYards'];
			} elseif ( isset( $truck['maxCubicYards'] ) ) {
				$max_yards = $truck['maxCubicYards'];
			}

			$max_radius = 60;
			if ( isset( $truck['max_radius'] ) ) {
				$max_radius = $truck['max_radius'];
			} elseif ( isset( $truck['maxRadius'] ) ) {
				$max_radius = $truck['maxRadius'];
			} elseif ( isset( $truck['maxRadiusMiles'] ) ) {
				$max_radius = $truck['maxRadiusMiles'];
			}

			$normalized_fleet[] = array(
				'id'         => isset( $truck['id'] ) ? (string) $truck['id'] : '',
				'name'       => isset( $truck['name'] ) ? $truck['name'] : '',
				'max_tons'   => $max_tons,
				'max_yards'  => $max_yards,
				'base_fee'   => isset( $truck['base_fee'] ) ? $truck['base_fee'] : ( isset( $truck['baseFee'] ) ? $truck['baseFee'] : 115 ),
				'per_mile'   => isset( $truck['per_mile'] ) ? $truck['per_mile'] : ( isset( $truck['perMile'] ) ? $truck['perMile'] : 4.5 ),
				'free_miles' => isset( $truck['free_miles'] ) ? $truck['free_miles'] : ( isset( $truck['freeMiles'] ) ? $truck['freeMiles'] : 0 ),
				'max_radius' => $max_radius,
			);
		}

		return array(
			'yard_name'             => $yard_name,
			'store_slug'            => $store_slug,
			'hosted_url'            => $hosted_url,
			'plan_tier'             => $plan_tier,
			'plan_status'           => $plan_status,
			'cloud_entitled'        => $cloud_entitled,
			'cloud_plan'            => $cloud_plan,
			'cloud_trial_ends_at'   => $cloud_trial_ends_at,
			'cloud_trial_days_left' => $cloud_trial_days_left,
			'billing_url'           => $billing_url,
			'origin_zip'            => $origin_zip,
			'yard_phone'            => $yard_phone,
			'dispatch_email'        => $dispatch_email,
			'accent_color'          => $accent_color,
			'materials'             => ! empty( $normalized_materials ) ? AxleMile_BDC_Settings::sanitize_materials( $normalized_materials ) : array(),
			'fleet'                 => ! empty( $normalized_fleet ) ? AxleMile_BDC_Settings::sanitize_fleet( $normalized_fleet ) : array(),
		);
	}

	/**
	 * Calculate authoritative multi-truck WooCommerce checkout delivery rates via AxleMile Cloud.
	 *
	 * Validates the stored Cloud API key (`axm_...`) and active checkout entitlement, checks a
	 * 5-minute WordPress transient cache (`axm_wc_rate_*`), and calls POST /api/wp/rate.
	 * If the API responds with HTTP 402 (trial_expired), local entitlement settings are updated
	 * immediately and a WP_Error('axlemile_trial_expired') is returned.
	 *
	 * @param array      $payload  Normalized cart load payload (destinationZip, weightLbs, cubicYards, etc.).
	 * @param array|null $settings Optional plugin settings array.
	 * @return array|WP_Error Decoded JSON response array on HTTP 200 (ok === true), or WP_Error.
	 */
	public static function calculate_cloud_rate( $payload, $settings = null ) {
		if ( null === $settings ) {
			$settings = AxleMile_BDC_Settings::get_settings();
		}

		$api_key = isset( $settings['cloud_api_key'] ) ? self::sanitize_api_key( $settings['cloud_api_key'] ) : '';
		if ( '' === $api_key || 0 !== strpos( $api_key, 'axm_' ) ) {
			return new WP_Error(
				'axlemile_missing_cloud_key',
				__( 'Connect a valid AxleMile Cloud Key (axm_live_...) in Settings > AxleMile Delivery to enable WooCommerce checkout shipping rates.', 'axlemile-bulk-delivery-calculator' ),
				array( 'status' => 401 )
			);
		}

		if ( ! self::has_active_checkout_entitlement( $settings ) ) {
			return new WP_Error(
				'axlemile_not_entitled',
				__( 'An active AxleMile Cloud Key (7-day staging test key, Starter $490/yr, Pro $990/yr, or Agency 5-Site $990/yr) is required for WooCommerce checkout rates.', 'axlemile-bulk-delivery-calculator' ),
				array( 'status' => 402 )
			);
		}

		$dest_zip           = isset( $payload['destinationZip'] ) ? preg_replace( '/[^0-9]/', '', (string) $payload['destinationZip'] ) : '';
		$dest_address       = isset( $payload['destinationAddress'] ) ? sanitize_text_field( (string) $payload['destinationAddress'] ) : '';
		$dest_city          = isset( $payload['destinationCity'] ) ? sanitize_text_field( (string) $payload['destinationCity'] ) : '';
		$dest_state         = isset( $payload['destinationState'] ) ? sanitize_text_field( (string) $payload['destinationState'] ) : '';
		$weight_lbs         = isset( $payload['weightLbs'] ) && is_numeric( $payload['weightLbs'] ) ? round( max( 0.0, (float) $payload['weightLbs'] ), 2 ) : 0.0;
		$cubic_yards        = isset( $payload['cubicYards'] ) && is_numeric( $payload['cubicYards'] ) ? round( max( 0.0, (float) $payload['cubicYards'] ), 2 ) : 0.0;
		$distinct_materials = isset( $payload['distinctBulkMaterials'] ) ? max( 1, (int) $payload['distinctBulkMaterials'] ) : 1;
		$separate_materials = array_key_exists( 'separateBulkMaterials', $payload ) ? (bool) $payload['separateBulkMaterials'] : true;

		if ( 5 !== strlen( $dest_zip ) ) {
			return new WP_Error(
				'axlemile_invalid_zip',
				__( 'Destination must include a valid 5-digit US ZIP code.', 'axlemile-bulk-delivery-calculator' ),
				array( 'status' => 400 )
			);
		}

		$key_suffix = substr( $api_key, -8 );
		$cache_sig  = implode(
			'|',
			array(
				$key_suffix,
				$dest_zip,
				strtolower( trim( $dest_address ) ),
				strtolower( trim( $dest_city ) ),
				strtolower( trim( $dest_state ) ),
				number_format( $weight_lbs, 2, '.', '' ),
				number_format( $cubic_yards, 2, '.', '' ),
				(string) $distinct_materials,
				$separate_materials ? '1' : '0',
			)
		);
		$cache_key  = 'axm_wc_rate_' . md5( $cache_sig );

		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) && ! empty( $cached['ok'] ) ) {
			return $cached;
		}

		$request_body = array(
			'destinationZip'        => $dest_zip,
			'destinationAddress'    => $dest_address,
			'destinationCity'       => $dest_city,
			'destinationState'      => $dest_state,
			'weightLbs'             => $weight_lbs,
			'cubicYards'            => $cubic_yards,
			'distinctBulkMaterials' => $distinct_materials,
			'separateBulkMaterials' => $separate_materials,
		);

		$site_url = function_exists( 'home_url' ) ? esc_url_raw( home_url( '/' ) ) : '';
		$response = wp_remote_post(
			self::RATE_API_URL,
			array(
				'timeout'  => 8,
				'blocking' => true,
				'headers'  => array(
					'Authorization'   => 'Bearer ' . $api_key,
					'Content-Type'    => 'application/json; charset=utf-8',
					'Accept'          => 'application/json',
					'X-AxleMile-Site' => $site_url,
				),
				'body'     => wp_json_encode( $request_body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'axlemile_rate_unreachable',
				__( 'Unable to reach AxleMile Cloud rate engine right now.', 'axlemile-bulk-delivery-calculator' ),
				array( 'status' => 502 )
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$body_raw    = wp_remote_retrieve_body( $response );
		$body        = json_decode( $body_raw, true );

		if ( 402 === $status_code || ( is_array( $body ) && isset( $body['code'] ) && 'trial_expired' === $body['code'] ) ) {
			$saved                          = AxleMile_BDC_Settings::get_settings();
			$saved['cloud_entitled']        = false;
			$saved['cloud_plan']            = 'expired';
			$saved['cloud_plan_status']     = 'expired';
			$saved['cloud_trial_days_left'] = 0;
			if ( is_array( $body ) && isset( $body['entitlement']['trialEndsAt'] ) && is_string( $body['entitlement']['trialEndsAt'] ) ) {
				$saved['cloud_trial_ends_at'] = sanitize_text_field( $body['entitlement']['trialEndsAt'] );
			}
			update_option( AXLEMILE_BDC_OPTION_KEY, $saved );

			$expired_msg = ( is_array( $body ) && ! empty( $body['error'] ) && is_string( $body['error'] ) )
				? sanitize_text_field( $body['error'] )
				: __( 'Your 7-day AxleMile staging key has ended. Activate Starter Annual ($490/yr), Pro Annual ($990/yr), or Done-For-You Staging Install ($789) at axlemile.com/setup or axlemile.com/app to keep WooCommerce checkout rates active.', 'axlemile-bulk-delivery-calculator' );

			return new WP_Error(
				'axlemile_trial_expired',
				$expired_msg,
				array(
					'status'     => 402,
					'billingUrl' => ( is_array( $body ) && ! empty( $body['billingUrl'] ) ) ? esc_url_raw( (string) $body['billingUrl'] ) : 'https://www.axlemile.com/app',
				)
			);
		}

		if ( 200 !== $status_code || ! is_array( $body ) || empty( $body['ok'] ) ) {
			$err_msg = ( is_array( $body ) && ! empty( $body['error'] ) && is_string( $body['error'] ) )
				? sanitize_text_field( $body['error'] )
				: __( 'AxleMile Cloud could not calculate a delivery rate for this cart.', 'axlemile-bulk-delivery-calculator' );

			return new WP_Error(
				'axlemile_rate_error',
				$err_msg,
				array( 'status' => $status_code > 0 ? $status_code : 502 )
			);
		}

		set_transient( $cache_key, $body, self::RATE_CACHE_TTL );
		return $body;
	}

	/**
	 * Admin AJAX handler: axlemile_cloud_sync.
	 * Connects the yard key to AxleMile Cloud and optionally imports fleet & catalog.
	 */
	public static function handle_cloud_sync() {
		check_ajax_referer( 'axlemile_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'code'    => 'forbidden',
					'message' => __( 'You do not have permission to manage AxleMile settings.', 'axlemile-bulk-delivery-calculator' ),
				),
				403
			);
		}

		$settings       = AxleMile_BDC_Settings::get_settings();
		$submitted_key  = isset( $_POST['api_key'] ) ? self::sanitize_api_key( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '';
		$import_raw     = isset( $_POST['import_catalog'] ) ? sanitize_text_field( wp_unslash( $_POST['import_catalog'] ) ) : '';
		$import_catalog = ( '' !== $import_raw && '0' !== $import_raw && 'false' !== strtolower( $import_raw ) );

		$api_key = '' !== $submitted_key ? $submitted_key : ( isset( $settings['cloud_api_key'] ) ? (string) $settings['cloud_api_key'] : '' );
		if ( '' === $api_key ) {
			wp_send_json_error(
				array(
					'code'    => 'missing_api_key',
					'message' => __( 'Paste your AxleMile Cloud Key (axm_live_...) from axlemile.com/start or axlemile.com/app first.', 'axlemile-bulk-delivery-calculator' ),
				),
				400
			);
		}

		$site_url    = function_exists( 'home_url' ) ? home_url( '/' ) : '';
		$request_url = add_query_arg(
			array(
				'site'    => $site_url,
				'siteUrl' => $site_url,
			),
			self::CONFIG_API_URL
		);

		$response = wp_remote_get(
			$request_url,
			array(
				'timeout' => 10,
				'headers' => array(
					'Authorization'   => 'Bearer ' . $api_key,
					'Accept'          => 'application/json',
					'X-AxleMile-Site' => esc_url_raw( $site_url ),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error(
				array(
					'code'    => 'cloud_unreachable',
					'message' => __( 'Could not reach AxleMile Cloud right now. Check your server outbound HTTPS connectivity and try again.', 'axlemile-bulk-delivery-calculator' ),
				),
				502
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$body_raw    = wp_remote_retrieve_body( $response );
		$body        = json_decode( $body_raw, true );

		if ( 200 !== $status_code ) {
			$api_error = ( is_array( $body ) && ! empty( $body['error'] ) && is_string( $body['error'] ) )
				? sanitize_text_field( $body['error'] )
				: __( 'AxleMile Cloud rejected this Cloud Key. Verify the key in axlemile.com/app and try again.', 'axlemile-bulk-delivery-calculator' );

			wp_send_json_error(
				array(
					'code'    => 'cloud_auth_failed',
					'message' => $api_error,
				),
				( $status_code >= 400 && $status_code < 500 ) ? 400 : 502
			);
		}

		$parsed = self::parse_config_response( $body );
		if ( is_wp_error( $parsed ) ) {
			wp_send_json_error(
				array(
					'code'    => $parsed->get_error_code(),
					'message' => $parsed->get_error_message(),
				),
				502
			);
		}

		$now_utc                           = gmdate( 'Y-m-d H:i:s' ) . ' UTC';
		$settings['cloud_api_key']         = $api_key;
		$settings['cloud_yard_name']       = '' !== $parsed['yard_name'] ? $parsed['yard_name'] : $settings['yard_name'];
		$settings['cloud_store_slug']      = $parsed['store_slug'];
		$settings['cloud_hosted_url']      = $parsed['hosted_url'];
		$settings['cloud_plan_tier']       = $parsed['plan_tier'];
		$settings['cloud_plan_status']     = $parsed['plan_status'];
		$settings['cloud_entitled']        = ! empty( $parsed['cloud_entitled'] );
		$settings['cloud_plan']            = $parsed['cloud_plan'];
		$settings['cloud_trial_ends_at']   = $parsed['cloud_trial_ends_at'];
		$settings['cloud_trial_days_left'] = (int) $parsed['cloud_trial_days_left'];
		$settings['cloud_last_sync']       = $now_utc;

		$imported_materials = 0;
		$imported_trucks    = 0;

		if ( $import_catalog ) {
			if ( '' !== $parsed['yard_name'] ) {
				$settings['yard_name'] = $parsed['yard_name'];
			}
			if ( '' !== $parsed['origin_zip'] ) {
				$settings['origin_zip'] = $parsed['origin_zip'];
			}
			if ( '' !== $parsed['yard_phone'] ) {
				$settings['yard_phone'] = $parsed['yard_phone'];
			}
			if ( '' !== $parsed['dispatch_email'] ) {
				$settings['dispatch_email'] = $parsed['dispatch_email'];
			}
			if ( '' !== $parsed['accent_color'] ) {
				$settings['accent_color'] = $parsed['accent_color'];
			}
			if ( ! empty( $parsed['materials'] ) ) {
				$settings['materials'] = $parsed['materials'];
				$imported_materials    = count( $parsed['materials'] );
			}
			if ( ! empty( $parsed['fleet'] ) ) {
				$settings['fleet'] = $parsed['fleet'];
				$imported_trucks   = count( $parsed['fleet'] );
			}
		}

		update_option( AXLEMILE_BDC_OPTION_KEY, $settings );

		$badge = self::get_entitlement_status_badge( $settings );

		wp_send_json_success(
			array(
				'yardName'          => $settings['cloud_yard_name'],
				'maskedKey'         => self::mask_api_key( $api_key ),
				'storeSlug'         => $settings['cloud_store_slug'],
				'hostedUrl'         => $settings['cloud_hosted_url'],
				'planTier'          => $settings['cloud_plan_tier'],
				'planLabel'         => self::get_plan_label( $settings['cloud_plan_tier'] ),
				'planStatus'        => $settings['cloud_plan_status'],
				'entitled'          => $badge['entitled'],
				'cloudPlan'         => $settings['cloud_plan'],
				'trialEndsAt'       => $settings['cloud_trial_ends_at'],
				'trialDaysLeft'     => $badge['days_left'],
				'statusBadge'       => $badge['label'],
				'statusState'       => $badge['state'],
				'billingUrl'        => $parsed['billing_url'],
				'lastSync'          => $settings['cloud_last_sync'],
				'importedCatalog'   => $import_catalog,
				'importedMaterials' => $imported_materials,
				'importedTrucks'    => $imported_trucks,
			)
		);
	}

	/**
	 * Admin AJAX handler: axlemile_cloud_disconnect.
	 * Removes the stored AxleMile Cloud key and resets local cloud connection metadata.
	 */
	public static function handle_cloud_disconnect() {
		check_ajax_referer( 'axlemile_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'code'    => 'forbidden',
					'message' => __( 'You do not have permission to manage AxleMile settings.', 'axlemile-bulk-delivery-calculator' ),
				),
				403
			);
		}

		$settings                          = AxleMile_BDC_Settings::get_settings();
		$settings['cloud_api_key']         = '';
		$settings['cloud_yard_name']       = '';
		$settings['cloud_store_slug']      = '';
		$settings['cloud_hosted_url']      = '';
		$settings['cloud_plan_tier']       = 'free';
		$settings['cloud_plan_status']     = '';
		$settings['cloud_entitled']        = false;
		$settings['cloud_plan']            = 'none';
		$settings['cloud_trial_ends_at']   = '';
		$settings['cloud_trial_days_left'] = 0;
		$settings['cloud_last_sync']       = '';
		$settings['cloud_push_tickets']    = false;

		update_option( AXLEMILE_BDC_OPTION_KEY, $settings );

		$badge = self::get_entitlement_status_badge( $settings );

		wp_send_json_success(
			array(
				'disconnected' => true,
				'statusBadge'  => $badge['label'],
				'statusState'  => $badge['state'],
			)
		);
	}

	/**
	 * Build a sanitized Driver Load Ticket payload for a standalone calculator quote.
	 *
	 * @param string $ticket_id Local reference ticket ID.
	 * @param array  $settings  Plugin settings.
	 * @param array  $buyer     Sanitized buyer fields (including optional drop_lat/drop_lng).
	 * @param array  $quote     Server-verified quote array.
	 * @return array
	 */
	public static function build_quote_ticket_payload( $ticket_id, $settings, $buyer, $quote ) {
		$selected = $quote['selected'];
		$load     = $quote['load'];
		$material = $quote['material'];

		$coords   = AxleMile_BDC_DropPin::validate_coordinates(
			isset( $buyer['drop_lat'] ) ? $buyer['drop_lat'] : null,
			isset( $buyer['drop_lng'] ) ? $buyer['drop_lng'] : null
		);
		$maps_url = ( null !== $coords ) ? AxleMile_BDC_DropPin::build_google_maps_url( $coords['lat'], $coords['lng'] ) : '';

		return array(
			'source'        => 'wp_calculator',
			'siteUrl'       => function_exists( 'home_url' ) ? esc_url_raw( home_url( '/' ) ) : '',
			'storeSlug'     => isset( $settings['cloud_store_slug'] ) ? sanitize_title( (string) $settings['cloud_store_slug'] ) : '',
			'ticketRef'     => sanitize_text_field( (string) $ticket_id ),
			'submittedAt'   => gmdate( 'c' ),
			'buyer'         => array(
				'name'          => sanitize_text_field( (string) $buyer['name'] ),
				'email'         => sanitize_email( (string) $buyer['email'] ),
				'phone'         => sanitize_text_field( (string) $buyer['phone'] ),
				'address'       => sanitize_text_field( (string) $buyer['address'] ),
				'deliveryZip'   => preg_replace( '/[^0-9]/', '', (string) $buyer['delivery_zip'] ),
				'preferredDate' => sanitize_text_field( (string) $buyer['preferred_date'] ),
				'notes'         => sanitize_textarea_field( (string) $buyer['notes'] ),
			),
			'load'          => array(
				'materialId'       => sanitize_title( (string) $material['id'] ),
				'materialName'     => sanitize_text_field( (string) $material['name'] ),
				'quantity'         => round( (float) $load['quantity'], 2 ),
				'inputUnit'        => sanitize_key( (string) $load['input_unit'] ),
				'weightTons'       => round( (float) $load['weight_tons'], 2 ),
				'cubicYards'       => round( (float) $load['cubic_yards'], 2 ),
				'distanceMiles'    => round( (float) $quote['distance_miles'], 1 ),
				'truckId'          => sanitize_title( (string) $selected['truck_id'] ),
				'truckName'        => sanitize_text_field( (string) $selected['truck_name'] ),
				'trips'            => max( 1, (int) $selected['trips'] ),
				'bindingLimit'     => sanitize_key( (string) $selected['binding_limit'] ),
				'materialCost'     => round( (float) $quote['material_cost'], 2 ),
				'deliveryCost'     => round( (float) $selected['delivery_cost'], 2 ),
				'totalCost'        => round( (float) $selected['total_cost'], 2 ),
				'hasMaterialPrice' => ! empty( $quote['has_material_price'] ),
			),
			'dropLat'       => ( null !== $coords ) ? $coords['lat'] : null,
			'dropLng'       => ( null !== $coords ) ? $coords['lng'] : null,
			'dropMapsUrl'   => $maps_url,
			'dropNotes'     => sanitize_textarea_field( (string) $buyer['notes'] ),
		);
	}

	/**
	 * Build a sanitized Driver Load Ticket payload from a WooCommerce HPOS order.
	 *
	 * @param WC_Order $order    WooCommerce order object.
	 * @param array    $settings Plugin settings.
	 * @return array
	 */
	public static function build_wc_order_ticket_payload( $order, $settings ) {
		$dispatch = AxleMile_BDC_DropPin::get_order_dispatch_data( $order );
		$coords   = AxleMile_BDC_DropPin::validate_coordinates( $dispatch['drop_lat'], $dispatch['drop_lng'] );

		$items_payload = array();
		if ( method_exists( $order, 'get_items' ) ) {
			foreach ( $order->get_items() as $item ) {
				if ( ! is_object( $item ) || ! method_exists( $item, 'get_name' ) ) {
					continue;
				}
				$items_payload[] = array(
					'name'      => sanitize_text_field( (string) $item->get_name() ),
					'quantity'  => method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 1,
					'total'     => method_exists( $item, 'get_total' ) ? round( (float) $item->get_total(), 2 ) : 0.0,
					'productId' => method_exists( $item, 'get_product_id' ) ? (int) $item->get_product_id() : 0,
				);
			}
		}

		$shipping_meta = array(
			'truckName'       => '',
			'distance'        => '',
			'trips'           => 1,
			'splitReason'     => '',
			'estimatedWeight' => '',
			'estimatedVolume' => '',
			'shippingTotal'   => method_exists( $order, 'get_shipping_total' ) ? round( (float) $order->get_shipping_total(), 2 ) : 0.0,
		);

		if ( method_exists( $order, 'get_shipping_methods' ) ) {
			foreach ( $order->get_shipping_methods() as $ship_item ) {
				if ( is_object( $ship_item ) && method_exists( $ship_item, 'get_method_id' ) && 'axlemile_bulk_delivery' === $ship_item->get_method_id() ) {
					$shipping_meta['truckName']       = sanitize_text_field( (string) $ship_item->get_meta( 'Truck', true ) );
					$shipping_meta['distance']        = sanitize_text_field( (string) $ship_item->get_meta( 'Distance', true ) );
					$shipping_meta['trips']           = max( 1, (int) $ship_item->get_meta( 'Trips', true ) );
					$shipping_meta['splitReason']     = sanitize_text_field( (string) $ship_item->get_meta( 'Split Reason', true ) );
					$shipping_meta['estimatedWeight'] = sanitize_text_field( (string) $ship_item->get_meta( 'Estimated Weight', true ) );
					$shipping_meta['estimatedVolume'] = sanitize_text_field( (string) $ship_item->get_meta( 'Estimated Volume', true ) );
					break;
				}
			}
		}

		$ship_first = method_exists( $order, 'get_shipping_first_name' ) ? trim( (string) $order->get_shipping_first_name() ) : '';
		$ship_last  = method_exists( $order, 'get_shipping_last_name' ) ? trim( (string) $order->get_shipping_last_name() ) : '';
		$bill_first = method_exists( $order, 'get_billing_first_name' ) ? trim( (string) $order->get_billing_first_name() ) : '';
		$bill_last  = method_exists( $order, 'get_billing_last_name' ) ? trim( (string) $order->get_billing_last_name() ) : '';
		$buyer_name = trim( '' !== $ship_first || '' !== $ship_last ? $ship_first . ' ' . $ship_last : $bill_first . ' ' . $bill_last );

		$ship_addr1 = method_exists( $order, 'get_shipping_address_1' ) ? trim( (string) $order->get_shipping_address_1() ) : '';
		$ship_city  = method_exists( $order, 'get_shipping_city' ) ? trim( (string) $order->get_shipping_city() ) : '';
		$ship_state = method_exists( $order, 'get_shipping_state' ) ? trim( (string) $order->get_shipping_state() ) : '';
		$ship_zip   = method_exists( $order, 'get_shipping_postcode' ) ? trim( (string) $order->get_shipping_postcode() ) : '';
		if ( '' === $ship_zip && method_exists( $order, 'get_billing_postcode' ) ) {
			$ship_zip = trim( (string) $order->get_billing_postcode() );
		}
		if ( '' === $ship_addr1 && method_exists( $order, 'get_billing_address_1' ) ) {
			$ship_addr1 = trim( (string) $order->get_billing_address_1() );
			$ship_city  = method_exists( $order, 'get_billing_city' ) ? trim( (string) $order->get_billing_city() ) : '';
			$ship_state = method_exists( $order, 'get_billing_state' ) ? trim( (string) $order->get_billing_state() ) : '';
		}

		$address_parts = array_filter( array( $ship_addr1, $ship_city, $ship_state ) );
		$full_address  = implode( ', ', $address_parts );

		return array(
			'source'       => 'woocommerce_order',
			'siteUrl'      => function_exists( 'home_url' ) ? esc_url_raw( home_url( '/' ) ) : '',
			'storeSlug'    => isset( $settings['cloud_store_slug'] ) ? sanitize_title( (string) $settings['cloud_store_slug'] ) : '',
			'orderId'      => method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0,
			'orderNumber'  => method_exists( $order, 'get_order_number' ) ? sanitize_text_field( (string) $order->get_order_number() ) : '',
			'orderTotal'   => method_exists( $order, 'get_total' ) ? round( (float) $order->get_total(), 2 ) : 0.0,
			'submittedAt'  => gmdate( 'c' ),
			'buyer'        => array(
				'name'        => sanitize_text_field( $buyer_name ),
				'email'       => method_exists( $order, 'get_billing_email' ) ? sanitize_email( (string) $order->get_billing_email() ) : '',
				'phone'       => method_exists( $order, 'get_billing_phone' ) ? sanitize_text_field( (string) $order->get_billing_phone() ) : '',
				'address'     => sanitize_text_field( $full_address ),
				'deliveryZip' => preg_replace( '/[^0-9]/', '', substr( $ship_zip, 0, 5 ) ),
			),
			'items'        => $items_payload,
			'shipping'     => $shipping_meta,
			'truckSummary' => sanitize_text_field( $dispatch['truck_summary'] ),
			'dropLat'      => ( null !== $coords ) ? $coords['lat'] : null,
			'dropLng'      => ( null !== $coords ) ? $coords['lng'] : null,
			'dropMapsUrl'  => $dispatch['maps_url'],
			'dropNotes'    => sanitize_textarea_field( $dispatch['drop_notes'] ),
		);
	}

	/**
	 * Send a ticket payload to AxleMile Cloud (non-blocking by default).
	 *
	 * @param string $api_key  Stored AxleMile Connect Key.
	 * @param array  $payload  Sanitized ticket payload.
	 * @param bool   $blocking Whether to wait for the HTTP response (default false).
	 * @return array|WP_Error|false
	 */
	public static function push_ticket_payload( $api_key, $payload, $blocking = false ) {
		$key = self::sanitize_api_key( $api_key );
		if ( '' === $key || ! function_exists( 'wp_remote_post' ) ) {
			return false;
		}

		return wp_remote_post(
			self::TICKET_API_URL,
			array(
				'timeout'  => 5,
				'blocking' => (bool) $blocking,
				'headers'  => array(
					'Authorization' => 'Bearer ' . $key,
					'Content-Type'  => 'application/json; charset=utf-8',
					'Accept'        => 'application/json',
				),
				'body'     => wp_json_encode( $payload ),
			)
		);
	}

	/**
	 * Push a standalone calculator load request to AxleMile Cloud when connected and enabled.
	 *
	 * @param string $ticket_id Local ticket ID.
	 * @param array  $settings  Plugin settings.
	 * @param array  $buyer     Sanitized buyer array.
	 * @param array  $quote     Server-verified quote array.
	 * @return bool True if dispatch push was attempted.
	 */
	public static function push_quote_ticket( $ticket_id, $settings, $buyer, $quote ) {
		if ( empty( $settings['cloud_api_key'] ) || empty( $settings['cloud_push_tickets'] ) ) {
			return false;
		}

		$payload = self::build_quote_ticket_payload( $ticket_id, $settings, $buyer, $quote );
		self::push_ticket_payload( (string) $settings['cloud_api_key'], $payload, false );
		return true;
	}

	/**
	 * Push a completed WooCommerce bulk delivery order to AxleMile Cloud once (HPOS-safe).
	 *
	 * @param int|WC_Order $order_or_id Order ID (Classic Checkout) or WC_Order (Store API Blocks).
	 * @return bool True if order was pushed on this call, false if skipped or already synced.
	 */
	public static function maybe_push_wc_order( $order_or_id ) {
		$settings = AxleMile_BDC_Settings::get_settings();
		if ( empty( $settings['cloud_api_key'] ) || empty( $settings['cloud_push_tickets'] ) ) {
			return false;
		}

		$order = is_object( $order_or_id )
			? $order_or_id
			: ( function_exists( 'wc_get_order' ) ? wc_get_order( absint( $order_or_id ) ) : null );

		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) || ! method_exists( $order, 'update_meta_data' ) ) {
			return false;
		}

		// Idempotency guard: never push the same order twice across Classic/Blocks/retries.
		if ( '' !== (string) $order->get_meta( self::ORDER_META_SYNCED, true ) ) {
			return false;
		}

		$dispatch = AxleMile_BDC_DropPin::get_order_dispatch_data( $order );
		if ( empty( $dispatch['has_data'] ) ) {
			return false;
		}

		$payload = self::build_wc_order_ticket_payload( $order, $settings );

		// Mark synced via HPOS CRUD before dispatch so concurrent retries cannot double-send.
		$order->update_meta_data( self::ORDER_META_SYNCED, gmdate( 'c' ) );
		if ( method_exists( $order, 'save' ) ) {
			$order->save();
		}

		self::push_ticket_payload( (string) $settings['cloud_api_key'], $payload, false );
		return true;
	}
}
