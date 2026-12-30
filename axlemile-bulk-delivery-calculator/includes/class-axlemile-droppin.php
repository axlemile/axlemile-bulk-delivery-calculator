<?php
/**
 * Click-to-Drop interactive dump-pin map, coordinate validation, and WooCommerce
 * checkout / HPOS order / dispatch email integration.
 *
 * @package AxleMile_Bulk_Delivery_Calculator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages local Leaflet 1.9.4 dump-pin maps, coordinate sanitization, and HPOS order metadata.
 */
class AxleMile_BDC_DropPin {

	/**
	 * HPOS order meta key for dump-pin latitude.
	 *
	 * @var string
	 */
	const META_DROP_LAT = '_axlemile_drop_lat';

	/**
	 * HPOS order meta key for dump-pin longitude.
	 *
	 * @var string
	 */
	const META_DROP_LNG = '_axlemile_drop_lng';

	/**
	 * HPOS order meta key for customer dump-off instructions.
	 *
	 * @var string
	 */
	const META_DROP_NOTES = '_axlemile_drop_notes';

	/**
	 * HPOS order meta key for formatted Google Maps drop-pin driver link.
	 *
	 * @var string
	 */
	const META_DROP_MAPS_URL = '_axlemile_drop_maps_url';

	/**
	 * HPOS order meta key for formatted truck & trip summary.
	 *
	 * @var string
	 */
	const META_TRUCK_SUMMARY = '_axlemile_truck_summary';

	/**
	 * Default US geographic center fallback when no ZIP is known.
	 *
	 * @var array
	 */
	const DEFAULT_US_CENTER = array(
		'lat'  => 39.8283,
		'lng'  => -98.5795,
		'zoom' => 4,
	);

	/**
	 * Register WordPress, AJAX, and WooCommerce hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_assets' ) );

		add_action( 'wp_ajax_axlemile_zip_coords', array( __CLASS__, 'handle_zip_coords' ) );
		add_action( 'wp_ajax_nopriv_axlemile_zip_coords', array( __CLASS__, 'handle_zip_coords' ) );

		if ( class_exists( 'WooCommerce' ) ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_checkout_assets' ) );
			add_action( 'woocommerce_after_order_notes', array( __CLASS__, 'render_classic_checkout_field' ) );
			add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_classic_checkout_meta' ), 10, 2 );

			// WooCommerce Checkout Blocks additional checkout fields + Store API HPOS persistence.
			add_action( 'woocommerce_init', array( __CLASS__, 'register_blocks_checkout_fields' ) );
			add_action( 'woocommerce_set_additional_field_value', array( __CLASS__, 'handle_set_additional_field_value' ), 10, 4 );
			add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'update_order_from_store_api_request' ), 10, 2 );
			add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'sync_blocks_checkout_meta' ), 10, 1 );

			// Admin order screen & dispatch emails (HPOS-safe).
			add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'render_admin_order_dispatch_box' ), 20, 1 );
			add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'render_email_dispatch_box' ), 20, 4 );
		}
	}

	/**
	 * Register bundled local Leaflet 1.9.4 assets and our thin dump-pin wrapper.
	 */
	public static function register_assets() {
		wp_register_style(
			'axlemile-leaflet',
			AXLEMILE_BDC_PLUGIN_URL . 'assets/vendor/leaflet/leaflet.css',
			array(),
			'1.9.4'
		);

		wp_register_script(
			'axlemile-leaflet',
			AXLEMILE_BDC_PLUGIN_URL . 'assets/vendor/leaflet/leaflet.js',
			array(),
			'1.9.4',
			true
		);

		wp_register_style(
			'axlemile-droppin',
			AXLEMILE_BDC_PLUGIN_URL . 'assets/axlemile-droppin.css',
			array( 'axlemile-leaflet' ),
			AXLEMILE_BDC_VERSION
		);

		wp_register_script(
			'axlemile-droppin',
			AXLEMILE_BDC_PLUGIN_URL . 'assets/axlemile-droppin.js',
			array( 'axlemile-leaflet' ),
			AXLEMILE_BDC_VERSION,
			true
		);
	}

	/**
	 * Enqueue local dump-pin map assets and localized config strictly when needed.
	 */
	public static function enqueue_assets() {
		$settings    = AxleMile_BDC_Settings::get_settings();
		$origin_zip  = isset( $settings['origin_zip'] ) ? (string) $settings['origin_zip'] : '';
		$origin_info = ( 5 === strlen( $origin_zip ) ) ? self::estimate_zip_coords( $origin_zip ) : self::DEFAULT_US_CENTER;

			wp_enqueue_style( 'axlemile-leaflet' );
			wp_enqueue_style( 'axlemile-droppin' );
			wp_enqueue_script( 'axlemile-leaflet' );
			wp_enqueue_script( 'axlemile-droppin' );

			wp_localize_script(
				'axlemile-droppin',
				'axlemileDropPinConfig',
				array(
					'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
					'nonce'            => wp_create_nonce( 'axlemile_bdc_nonce' ),
					'leafletImagesUrl' => AXLEMILE_BDC_PLUGIN_URL . 'assets/vendor/leaflet/images/',
					'tileUrl'          => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
					'defaultLat'       => $origin_info['lat'],
					'defaultLng'       => $origin_info['lng'],
					'defaultZoom'      => $origin_info['zoom'],
					'i18n'             => array(
						'blocksTitle'   => __( 'Dump Location Pin (Optional)', 'axlemile-bulk-delivery-calculator' ),
						'blocksDesc'    => __( 'Click your driveway, gravel pad, or yard spot so our dump truck driver knows exactly where to unload.', 'axlemile-bulk-delivery-calculator' ),
						'promptClick'   => __( 'Click map to place dump pin', 'axlemile-bulk-delivery-calculator' ),
						'pinPlaced'     => __( 'Dump pin set:', 'axlemile-bulk-delivery-calculator' ),
						'centering'     => __( 'Centering...', 'axlemile-bulk-delivery-calculator' ),
						'centerOnZip'   => __( 'Center on Delivery ZIP', 'axlemile-bulk-delivery-calculator' ),
						'clearPin'      => __( 'Clear Pin', 'axlemile-bulk-delivery-calculator' ),
						'invalidZip'    => __( 'Enter a 5-digit US delivery ZIP code first.', 'axlemile-bulk-delivery-calculator' ),
						'markerTooltip' => __( 'Drag pin or click map to adjust dump spot', 'axlemile-bulk-delivery-calculator' ),
						'mapAriaLabel'  => __( 'Interactive dump location map. Click to place a pin, or use arrow keys to pan and Enter to drop a pin at map center.', 'axlemile-bulk-delivery-calculator' ),
					),
				)
			);
	}

	/**
	 * Determine whether click-to-drop driveway pin maps are enabled AND entitled
	 * by an active AxleMile Cloud Key (7-day staging test key, Starter, Pro, or Agency).
	 *
	 * Note: Reading/rendering already-saved drop-pin metadata on existing WooCommerce
	 * admin orders and customer emails is NEVER gated by this check.
	 *
	 * @param array|null $settings Optional plugin settings array.
	 * @return bool
	 */
	public static function is_droppin_active( $settings = null ) {
		if ( null === $settings ) {
			$settings = AxleMile_BDC_Settings::get_settings();
		}
		if ( empty( $settings['droppin_enabled'] ) ) {
			return false;
		}
		if ( ! class_exists( 'AxleMile_BDC_Cloud' ) ) {
			return false;
		}
		return AxleMile_BDC_Cloud::has_active_checkout_entitlement( $settings );
	}

		/**
		 * Enqueue dump-pin assets only on WooCommerce checkout (Classic or Checkout Blocks) when enabled and entitled.
		 */
		public static function maybe_enqueue_checkout_assets() {
			$is_checkout_page = ( function_exists( 'is_checkout' ) && is_checkout() )
				|| ( function_exists( 'has_block' ) && has_block( 'woocommerce/checkout' ) );
			if ( ! $is_checkout_page ) {
				return;
			}
			if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
				return;
			}
			if ( ! self::is_droppin_active() ) {
				return;
			}
			self::enqueue_assets();
		}

	/**
	 * Validate finite geographic coordinates strictly within WGS-84 bounds.
	 *
	 * @param mixed $lat Raw latitude.
	 * @param mixed $lng Raw longitude.
	 * @return array|null Associative array with float 'lat' and 'lng', or null when invalid/empty.
	 */
	public static function validate_coordinates( $lat, $lng ) {
		if ( null === $lat || null === $lng ) {
			return null;
		}

		$lat_str = trim( (string) $lat );
		$lng_str = trim( (string) $lng );

		if ( '' === $lat_str || '' === $lng_str ) {
			return null;
		}

		if ( ! is_numeric( $lat_str ) || ! is_numeric( $lng_str ) ) {
			return null;
		}

		$lat_f = (float) $lat_str;
		$lng_f = (float) $lng_str;

		if ( ! is_finite( $lat_f ) || ! is_finite( $lng_f ) ) {
			return null;
		}

		if ( $lat_f < -90.0 || $lat_f > 90.0 || $lng_f < -180.0 || $lng_f > 180.0 ) {
			return null;
		}

		return array(
			'lat' => round( $lat_f, 6 ),
			'lng' => round( $lng_f, 6 ),
		);
	}

	/**
	 * Parse a "lat, lng" coordinate pair string into validated coordinates.
	 *
	 * @param string $raw Raw coordinate pair string.
	 * @return array|null
	 */
	public static function parse_coords_string( $raw ) {
		$trimmed = trim( (string) $raw );
		if ( '' === $trimmed ) {
			return null;
		}
		$parts = preg_split( '/[\s,]+/', $trimmed );
		if ( ! is_array( $parts ) || 2 !== count( $parts ) ) {
			return null;
		}
		return self::validate_coordinates( $parts[0], $parts[1] );
	}

	/**
	 * Format validated coordinates into a clickable Google Maps pin URL.
	 *
	 * @param float $lat Validated latitude.
	 * @param float $lng Validated longitude.
	 * @return string
	 */
	public static function build_google_maps_url( $lat, $lng ) {
		$coords = self::validate_coordinates( $lat, $lng );
		if ( null === $coords ) {
			return '';
		}
		return sprintf(
			'https://www.google.com/maps?q=%s,%s',
			number_format( $coords['lat'], 6, '.', '' ),
			number_format( $coords['lng'], 6, '.', '' )
		);
	}

	/**
	 * Compute great-circle Haversine distance in US statute miles.
	 *
	 * @param float $lat1 Origin latitude.
	 * @param float $lng1 Origin longitude.
	 * @param float $lat2 Destination latitude.
	 * @param float $lng2 Destination longitude.
	 * @return float
	 */
	public static function haversine_miles( $lat1, $lng1, $lat2, $lng2 ) {
		$earth_radius_miles = 3958.8;
		$d_lat              = deg2rad( (float) $lat2 - (float) $lat1 );
		$d_lng              = deg2rad( (float) $lng2 - (float) $lng1 );
		$a                  = sin( $d_lat / 2 ) * sin( $d_lat / 2 )
			+ cos( deg2rad( (float) $lat1 ) ) * cos( deg2rad( (float) $lat2 ) )
			* sin( $d_lng / 2 ) * sin( $d_lng / 2 );
		$c                  = 2 * atan2( sqrt( $a ), sqrt( max( 0.0, 1.0 - $a ) ) );
		return round( $earth_radius_miles * $c, 2 );
	}

	/**
	 * Estimate approximate map center coordinates for any 5-digit US ZIP code
	 * using deterministic USPS 3-digit prefix to US state/territory ranges.
	 *
	 * Used as a local zero-network fallback when upstream distance responses omit
	 * exact ZIP coordinates or when the API is unreachable.
	 *
	 * @param string $zip 5-digit US ZIP code.
	 * @return array Array with 'lat', 'lng', 'zoom', and 'approximate' => true.
	 */
	public static function estimate_zip_coords( $zip ) {
		$clean = preg_replace( '/[^0-9]/', '', (string) $zip );
		if ( 5 !== strlen( $clean ) ) {
			return array(
				'lat'         => self::DEFAULT_US_CENTER['lat'],
				'lng'         => self::DEFAULT_US_CENTER['lng'],
				'zoom'        => self::DEFAULT_US_CENTER['zoom'],
				'approximate' => true,
			);
		}

		$prefix = (int) substr( $clean, 0, 3 );

		// USPS 3-digit ZIP prefix ranges mapped to state/DC centroids.
		$ranges = array(
			array( 6, 9, 18.2208, -66.5901 ),      // PR
			array( 10, 27, 42.3601, -71.0589 ),    // MA
			array( 28, 29, 41.8240, -71.4128 ),    // RI
			array( 30, 38, 43.2081, -71.5376 ),    // NH
			array( 39, 49, 44.3106, -69.7795 ),    // ME
			array( 50, 59, 44.2601, -72.5754 ),    // VT
			array( 60, 69, 41.7658, -72.6734 ),    // CT
			array( 70, 89, 40.2206, -74.7597 ),    // NJ
			array( 100, 149, 42.6526, -73.7562 ),  // NY
			array( 150, 196, 40.2732, -76.8867 ),  // PA
			array( 197, 199, 39.1582, -75.5244 ),  // DE
			array( 200, 205, 38.9072, -77.0369 ),  // DC
			array( 206, 219, 39.0458, -76.6413 ),  // MD
			array( 220, 246, 37.5407, -77.4360 ),  // VA
			array( 247, 268, 38.3498, -81.6326 ),  // WV
			array( 270, 289, 35.7796, -78.6382 ),  // NC
			array( 290, 299, 34.0007, -81.0348 ),  // SC
			array( 300, 319, 33.7490, -84.3880 ),  // GA
			array( 320, 349, 28.5383, -81.3792 ),  // FL
			array( 350, 369, 33.5186, -86.8104 ),  // AL
			array( 370, 385, 36.1627, -86.7816 ),  // TN
			array( 386, 397, 32.2988, -90.1848 ),  // MS
			array( 398, 399, 33.7490, -84.3880 ),  // GA
			array( 400, 427, 38.2527, -85.7585 ),  // KY
			array( 430, 459, 39.9612, -82.9988 ),  // OH
			array( 460, 479, 39.7684, -86.1581 ),  // IN
			array( 480, 499, 42.7325, -84.5555 ),  // MI
			array( 500, 528, 41.5868, -93.6250 ),  // IA
			array( 530, 549, 43.0731, -89.4012 ),  // WI
			array( 550, 567, 44.9778, -93.2650 ),  // MN
			array( 570, 577, 44.3683, -100.3510 ), // SD
			array( 580, 588, 46.8083, -100.7837 ), // ND
			array( 590, 599, 46.5891, -112.0391 ), // MT
			array( 600, 629, 40.6331, -89.3985 ),  // IL
			array( 630, 658, 38.5767, -92.1735 ),  // MO
			array( 660, 679, 39.0473, -95.6752 ),  // KS
			array( 680, 693, 41.2565, -95.9345 ),  // NE
			array( 700, 714, 30.4515, -91.1871 ),  // LA
			array( 716, 729, 34.7465, -92.2896 ),  // AR
			array( 730, 749, 35.4676, -97.5164 ),  // OK
			array( 750, 799, 31.9686, -99.9018 ),  // TX
			array( 800, 816, 39.7392, -104.9903 ), // CO
			array( 820, 831, 41.1400, -104.8202 ), // WY
			array( 832, 838, 43.6150, -116.2023 ), // ID
			array( 840, 847, 40.7608, -111.8910 ), // UT
			array( 850, 865, 33.4484, -112.0740 ), // AZ
			array( 870, 884, 35.0844, -106.6504 ), // NM
			array( 885, 885, 31.7619, -106.4850 ), // TX (El Paso)
			array( 889, 898, 36.1699, -115.1398 ), // NV
			array( 900, 961, 36.7783, -119.4179 ), // CA
			array( 967, 968, 21.3069, -157.8583 ), // HI
			array( 970, 979, 44.9429, -123.0351 ), // OR
			array( 980, 994, 47.6062, -122.3321 ), // WA
			array( 995, 999, 61.2181, -149.9003 ), // AK
		);

		foreach ( $ranges as $range ) {
			if ( $prefix >= $range[0] && $prefix <= $range[1] ) {
				return array(
					'lat'         => $range[2],
					'lng'         => $range[3],
					'zoom'        => 10,
					'approximate' => true,
				);
			}
		}

		return array(
			'lat'         => self::DEFAULT_US_CENTER['lat'],
			'lng'         => self::DEFAULT_US_CENTER['lng'],
			'zoom'        => self::DEFAULT_US_CENTER['zoom'],
			'approximate' => true,
		);
	}

	/**
	 * AJAX handler: axlemile_zip_coords.
	 * Resolves coordinates for a 5-digit US delivery ZIP so the map centers smoothly.
	 */
	public static function handle_zip_coords() {
		check_ajax_referer( 'axlemile_bdc_nonce', 'nonce' );

		$settings = AxleMile_BDC_Settings::get_settings();
		if ( ! self::is_droppin_active( $settings ) ) {
			wp_send_json_error(
				array(
					'code'    => 'droppin_not_entitled',
					'message' => __( 'Driveway drop-pin maps require an active AxleMile Cloud Key.', 'axlemile-bulk-delivery-calculator' ),
				),
				403
			);
		}

		$zip = isset( $_POST['zip'] ) ? preg_replace( '/[^0-9]/', '', sanitize_text_field( wp_unslash( $_POST['zip'] ) ) ) : '';
		if ( 5 !== strlen( $zip ) ) {
			wp_send_json_error(
				array(
					'code'    => 'invalid_zip',
					'message' => __( 'Please enter a valid 5-digit US ZIP code.', 'axlemile-bulk-delivery-calculator' ),
				),
				400
			);
		}

		$origin_zip = isset( $settings['origin_zip'] ) ? preg_replace( '/[^0-9]/', '', (string) $settings['origin_zip'] ) : '';

		if ( 5 === strlen( $origin_zip ) ) {
			$dist = AxleMile_BDC_Ajax::lookup_distance( $origin_zip, $zip, true );
			if ( ! is_wp_error( $dist ) && isset( $dist['destinationLat'], $dist['destinationLng'] ) ) {
				$valid = self::validate_coordinates( $dist['destinationLat'], $dist['destinationLng'] );
				if ( null !== $valid ) {
					$is_approx = ! empty( $dist['coordsApproximate'] );
					wp_send_json_success(
						array(
							'zip'         => $zip,
							'lat'         => $valid['lat'],
							'lng'         => $valid['lng'],
							'zoom'        => $is_approx ? 10 : 14,
							'approximate' => $is_approx,
						)
					);
				}
			}
		}

		$fallback = self::estimate_zip_coords( $zip );
		wp_send_json_success(
			array(
				'zip'         => $zip,
				'lat'         => $fallback['lat'],
				'lng'         => $fallback['lng'],
				'zoom'        => $fallback['zoom'],
				'approximate' => true,
			)
		);
	}

	/**
	 * Render the Dump Location Pin card on WooCommerce Classic Checkout.
	 *
	 * @param WC_Checkout $checkout Checkout instance.
	 */
	public static function render_classic_checkout_field( $checkout ) {
		unset( $checkout );

		if ( ! self::is_droppin_active() ) {
			return;
		}

		self::enqueue_assets();
		?>
		<div class="axlemile-wc-droppin-card" id="axlemile-wc-droppin-section">
			<div class="axlemile-droppin-head">
				<h3 class="axlemile-droppin-title"><?php esc_html_e( 'Dump Location Pin (Optional)', 'axlemile-bulk-delivery-calculator' ); ?></h3>
				<p class="axlemile-droppin-desc">
					<?php esc_html_e( 'Click your driveway, gravel pad, or yard spot so our dump truck driver knows exactly where to unload.', 'axlemile-bulk-delivery-calculator' ); ?>
				</p>
			</div>

			<?php wp_nonce_field( 'axlemile_wc_droppin_save', 'axlemile_wc_droppin_nonce' ); ?>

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
				id="axlemile-wc-droppin-map"
				class="axlemile-droppin-map"
				data-axlemile-droppin="checkout"
				tabindex="0"
				role="application"
				aria-label="<?php esc_attr_e( 'Interactive dump location map. Click to place a pin, or use arrow keys to pan and Enter to drop a pin at map center.', 'axlemile-bulk-delivery-calculator' ); ?>"
			></div>

			<input type="hidden" name="axlemile_drop_lat" class="axlemile-drop-lat-input" value="">
			<input type="hidden" name="axlemile_drop_lng" class="axlemile-drop-lng-input" value="">

			<div class="axlemile-droppin-notes-wrap">
				<label for="axlemile-wc-drop-notes" class="axlemile-droppin-label">
					<?php esc_html_e( 'Drop-Off Instructions (Optional)', 'axlemile-bulk-delivery-calculator' ); ?>
				</label>
				<textarea
					id="axlemile-wc-drop-notes"
					name="axlemile_drop_notes"
					class="axlemile-droppin-textarea"
					rows="2"
					maxlength="1000"
					placeholder="<?php esc_attr_e( 'Right side of driveway past mailbox, overhead wire clearance, gate code, or tarp area', 'axlemile-bulk-delivery-calculator' ); ?>"
				></textarea>
			</div>
		</div>
		<?php
	}

	/**
	 * Build a concise truck & trip dispatch summary from an order's shipping items.
	 *
	 * @param WC_Order $order WooCommerce order object.
	 * @return string
	 */
	public static function extract_order_truck_summary( $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_shipping_methods' ) ) {
			return '';
		}

		$shipping_items = $order->get_shipping_methods();
		if ( empty( $shipping_items ) || ! is_array( $shipping_items ) ) {
			return '';
		}

		foreach ( $shipping_items as $item ) {
			if ( ! is_object( $item ) || ! method_exists( $item, 'get_method_id' ) ) {
				continue;
			}
			if ( 'axlemile_bulk_delivery' !== $item->get_method_id() ) {
				continue;
			}

			$truck        = method_exists( $item, 'get_meta' ) ? (string) $item->get_meta( 'Truck', true ) : '';
			$distance     = method_exists( $item, 'get_meta' ) ? (string) $item->get_meta( 'Distance', true ) : '';
			$trips        = method_exists( $item, 'get_meta' ) ? (string) $item->get_meta( 'Trips', true ) : '';
			$split_reason = method_exists( $item, 'get_meta' ) ? (string) $item->get_meta( 'Split Reason', true ) : '';

			if ( '' !== $truck ) {
				$trip_num  = max( 1, (int) $trips );
				$trip_word = ( 1 === $trip_num ) ? 'trip' : 'trips';
				$summary   = sprintf( '%1$s (%2$d %3$s', $truck, $trip_num, $trip_word );
				if ( '' !== $distance ) {
					$summary .= ', ' . $distance;
				}
				$summary .= ')';
				if ( '' !== $split_reason && 'Single trip' !== $split_reason ) {
					$summary .= ' - ' . $split_reason;
				}
				return $summary;
			}

			if ( method_exists( $item, 'get_name' ) ) {
				return (string) $item->get_name();
			}
		}

		return '';
	}

	/**
	 * Save dump-pin coordinates, drop notes, and truck summary onto the order (HPOS-safe).
	 *
	 * @param WC_Order $order WooCommerce order object.
	 * @param array    $data  Posted checkout data.
	 */
	public static function save_classic_checkout_meta( $order, $data = array() ) {
		unset( $data );

		if ( ! is_object( $order ) || ! method_exists( $order, 'update_meta_data' ) ) {
			return;
		}

		$truck_summary = self::extract_order_truck_summary( $order );
		if ( '' !== $truck_summary ) {
			$order->update_meta_data( self::META_TRUCK_SUMMARY, sanitize_text_field( $truck_summary ) );
		}

		if ( ! isset( $_POST['axlemile_wc_droppin_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['axlemile_wc_droppin_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'axlemile_wc_droppin_save' ) ) {
			return;
		}

		$raw_lat = isset( $_POST['axlemile_drop_lat'] ) ? sanitize_text_field( wp_unslash( $_POST['axlemile_drop_lat'] ) ) : '';
		$raw_lng = isset( $_POST['axlemile_drop_lng'] ) ? sanitize_text_field( wp_unslash( $_POST['axlemile_drop_lng'] ) ) : '';
		$notes   = isset( $_POST['axlemile_drop_notes'] ) ? substr( trim( sanitize_textarea_field( wp_unslash( $_POST['axlemile_drop_notes'] ) ) ), 0, 1000 ) : '';

		$coords = self::validate_coordinates( $raw_lat, $raw_lng );
		if ( null !== $coords ) {
			$order->update_meta_data( self::META_DROP_LAT, number_format( $coords['lat'], 6, '.', '' ) );
			$order->update_meta_data( self::META_DROP_LNG, number_format( $coords['lng'], 6, '.', '' ) );
			$maps_url = self::build_google_maps_url( $coords['lat'], $coords['lng'] );
			if ( '' !== $maps_url ) {
				$order->update_meta_data( self::META_DROP_MAPS_URL, $maps_url );
			}
		}

		if ( '' !== $notes ) {
			$order->update_meta_data( self::META_DROP_NOTES, $notes );
		}
	}

	/**
	 * Register WooCommerce Checkout Blocks Additional Checkout Fields when supported (WC 8.9+).
	 */
	public static function register_blocks_checkout_fields() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}

		if ( ! self::is_droppin_active() ) {
			return;
		}

		woocommerce_register_additional_checkout_field(
			array(
				'id'            => 'axlemile/drop-notes',
				'label'         => __( 'Dump-Off Instructions', 'axlemile-bulk-delivery-calculator' ),
				'optionalLabel' => __( 'Dump-Off Instructions (Optional)', 'axlemile-bulk-delivery-calculator' ),
				'location'      => 'order',
				'type'          => 'text',
				'required'      => false,
			)
		);

		woocommerce_register_additional_checkout_field(
			array(
				'id'                => 'axlemile/drop-coords',
				'label'             => __( 'Dump Pin Coordinates (lat, lng)', 'axlemile-bulk-delivery-calculator' ),
				'optionalLabel'     => __( 'Dump Pin Coordinates (Optional, e.g. 40.0992, -83.1141)', 'axlemile-bulk-delivery-calculator' ),
				'location'          => 'order',
				'type'              => 'text',
				'required'          => false,
				'sanitize_callback' => array( __CLASS__, 'sanitize_blocks_coords_field' ),
				'validate_callback' => array( __CLASS__, 'validate_blocks_coords_field' ),
			)
		);
	}

	/**
	 * Sanitize Checkout Blocks dump coordinate string.
	 *
	 * @param string $value Raw field value.
	 * @return string
	 */
	public static function sanitize_blocks_coords_field( $value ) {
		return trim( sanitize_text_field( (string) $value ) );
	}

	/**
	 * Validate optional Checkout Blocks dump coordinate string.
	 *
	 * @param string $value Sanitized coordinate string.
	 * @return true|WP_Error
	 */
	public static function validate_blocks_coords_field( $value ) {
		$trimmed = trim( (string) $value );
		if ( '' === $trimmed ) {
			return true;
		}
		if ( null === self::parse_coords_string( $trimmed ) ) {
			return new WP_Error(
				'axlemile_invalid_drop_coords',
				__( 'Enter dump pin coordinates as latitude, longitude (for example 40.0992, -83.1141) or leave blank.', 'axlemile-bulk-delivery-calculator' )
			);
		}
		return true;
	}

		/**
		 * Read a WooCommerce Checkout Blocks additional checkout field value from order meta
		 * or the WooCommerce CheckoutFields service API (covers WC 8.9 through 11.4+).
		 *
		 * @param WC_Order $order    WooCommerce order object.
		 * @param string   $field_id Registered field ID (for example 'axlemile/drop-coords').
		 * @return string
		 */
		public static function read_blocks_checkout_field( $order, $field_id ) {
			if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
				return '';
			}

			$meta_key = '_wc_other/' . $field_id;
			$value    = (string) $order->get_meta( $meta_key, true );
			if ( '' !== trim( $value ) ) {
				return $value;
			}

			if (
				class_exists( '\Automattic\WooCommerce\Blocks\Package' )
				&& class_exists( '\Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields' )
			) {
				try {
					$container = \Automattic\WooCommerce\Blocks\Package::container();
					if ( is_object( $container ) && method_exists( $container, 'get' ) ) {
						$checkout_fields = $container->get( \Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields::class );
						if ( is_object( $checkout_fields ) && method_exists( $checkout_fields, 'get_field_from_object' ) ) {
							$api_value = $checkout_fields->get_field_from_object( $field_id, $order, 'other' );
							if ( is_scalar( $api_value ) && '' !== trim( (string) $api_value ) ) {
								return (string) $api_value;
							}
						}
					}
				} catch ( \Throwable $e ) {
					unset( $e );
				}
			}

			return '';
		}

		/**
		 * Verify an object is a WooCommerce order (and never WC_Customer or unrelated object).
		 *
		 * @param mixed $maybe_order Candidate order object.
		 * @return bool
		 */
		private static function is_order_object( $maybe_order ) {
			if ( ! is_object( $maybe_order ) || ! method_exists( $maybe_order, 'update_meta_data' ) || ! method_exists( $maybe_order, 'get_meta' ) ) {
				return false;
			}
			if ( class_exists( 'WC_Customer' ) && $maybe_order instanceof WC_Customer ) {
				return false;
			}
			if ( class_exists( 'WC_Order' ) ) {
				return ( $maybe_order instanceof WC_Order );
			}
			return method_exists( $maybe_order, 'get_shipping_methods' );
		}

		/**
		 * Safely read a top-level parameter from a WP_REST_Request or array payload.
		 *
		 * @param mixed  $request Store API request object or array.
		 * @param string $param   Parameter key.
		 * @return mixed
		 */
		private static function read_store_api_param( $request, $param ) {
			if ( is_object( $request ) && method_exists( $request, 'get_param' ) ) {
				return $request->get_param( $param );
			}
			if ( is_array( $request ) && isset( $request[ $param ] ) ) {
				return $request[ $param ];
			}
			if ( $request instanceof ArrayAccess && isset( $request[ $param ] ) ) {
				return $request[ $param ];
			}
			return null;
		}

		/**
		 * Persist validated drop-pin coordinates, Google Maps driver link, and unload notes
		 * onto an order via HPOS CRUD without calling $order->save().
		 *
		 * @param WC_Order    $order     WooCommerce order object.
		 * @param array|null  $coords    Validated array('lat' => float, 'lng' => float) or null.
		 * @param string      $raw_notes Raw drop-off notes string.
		 * @param bool        $overwrite Whether to overwrite existing canonical meta when new data is provided.
		 * @return bool True when any order meta field was modified.
		 */
		private static function apply_dispatch_meta_to_order( $order, $coords, $raw_notes, $overwrite = false ) {
			$changed = false;

			$existing_summary = (string) $order->get_meta( self::META_TRUCK_SUMMARY, true );
			if ( '' === $existing_summary ) {
				$summary = self::extract_order_truck_summary( $order );
				if ( '' !== $summary ) {
					$order->update_meta_data( self::META_TRUCK_SUMMARY, sanitize_text_field( $summary ) );
					$changed = true;
				}
			}

			$clean_notes = substr( trim( sanitize_textarea_field( (string) $raw_notes ) ), 0, 1000 );
			if ( '' !== $clean_notes ) {
				$existing_notes = (string) $order->get_meta( self::META_DROP_NOTES, true );
				if ( ( $overwrite && $existing_notes !== $clean_notes ) || '' === $existing_notes ) {
					$order->update_meta_data( self::META_DROP_NOTES, $clean_notes );
					$changed = true;
				}
			}

			if ( is_array( $coords ) && isset( $coords['lat'], $coords['lng'] ) ) {
				$lat_str  = number_format( (float) $coords['lat'], 6, '.', '' );
				$lng_str  = number_format( (float) $coords['lng'], 6, '.', '' );
				$maps_url = self::build_google_maps_url( $coords['lat'], $coords['lng'] );

				$existing_lat  = (string) $order->get_meta( self::META_DROP_LAT, true );
				$existing_lng  = (string) $order->get_meta( self::META_DROP_LNG, true );
				$existing_maps = (string) $order->get_meta( self::META_DROP_MAPS_URL, true );

				if ( ( $overwrite && $existing_lat !== $lat_str ) || '' === $existing_lat ) {
					$order->update_meta_data( self::META_DROP_LAT, $lat_str );
					$changed = true;
				}
				if ( ( $overwrite && $existing_lng !== $lng_str ) || '' === $existing_lng ) {
					$order->update_meta_data( self::META_DROP_LNG, $lng_str );
					$changed = true;
				}
				if ( '' !== $maps_url && ( ( $overwrite && $existing_maps !== $maps_url ) || '' === $existing_maps ) ) {
					$order->update_meta_data( self::META_DROP_MAPS_URL, $maps_url );
					$changed = true;
				}
			}

			return $changed;
		}

		/**
		 * Capture Checkout Blocks additional fields immediately when WooCommerce persists them
		 * onto an order (`woocommerce_set_additional_field_value`) so HPOS saves them atomically
		 * without an extra `$order->save()`.
		 *
		 * @param string $key       Additional field ID (for example 'axlemile/drop-coords').
		 * @param mixed  $value     Submitted field value.
		 * @param string $group     Field group ('other', 'billing', or 'shipping').
		 * @param mixed  $wc_object Target WooCommerce object (WC_Order or WC_Customer).
		 */
		public static function handle_set_additional_field_value( $key, $value, $group, $wc_object ) {
			if ( ! self::is_order_object( $wc_object ) ) {
				return;
			}
			if ( '' !== (string) $group && 'other' !== (string) $group ) {
				return;
			}
			if ( ! is_scalar( $value ) ) {
				return;
			}

			if ( 'axlemile/drop-coords' === (string) $key ) {
				$coords = self::parse_coords_string( (string) $value );
				if ( null !== $coords ) {
					self::apply_dispatch_meta_to_order( $wc_object, $coords, '', true );
				}
			} elseif ( 'axlemile/drop-notes' === (string) $key ) {
				self::apply_dispatch_meta_to_order( $wc_object, null, (string) $value, true );
			}
		}

		/**
		 * Persist Checkout Blocks drop-pin coordinates, unload notes, truck summary, and Google Maps
		 * driver link directly from the Store API checkout request before WooCommerce saves the HPOS order.
		 *
		 * Hooked to `woocommerce_store_api_checkout_update_order_from_request` (does not call `$order->save()`
		 * because Store API saves the order immediately afterward).
		 *
		 * @param WC_Order        $order   WooCommerce order being updated.
		 * @param WP_REST_Request $request Store API checkout request.
		 */
		public static function update_order_from_store_api_request( $order, $request ) {
			if ( ! self::is_order_object( $order ) ) {
				return;
			}

			$additional_fields = self::read_store_api_param( $request, 'additional_fields' );
			$extensions        = self::read_store_api_param( $request, 'extensions' );
			$ext_axlemile      = ( is_array( $extensions ) && isset( $extensions['axlemile'] ) && is_array( $extensions['axlemile'] ) )
				? $extensions['axlemile']
				: array();

			$coords = null;
			if ( is_array( $additional_fields ) && isset( $additional_fields['axlemile/drop-coords'] ) && is_scalar( $additional_fields['axlemile/drop-coords'] ) ) {
				$coords = self::parse_coords_string( (string) $additional_fields['axlemile/drop-coords'] );
			}
			if ( null === $coords && isset( $ext_axlemile['drop_lat'], $ext_axlemile['drop_lng'] ) ) {
				$coords = self::validate_coordinates( $ext_axlemile['drop_lat'], $ext_axlemile['drop_lng'] );
			}
			if ( null === $coords && isset( $ext_axlemile['drop_coords'] ) && is_scalar( $ext_axlemile['drop_coords'] ) ) {
				$coords = self::parse_coords_string( (string) $ext_axlemile['drop_coords'] );
			}
			if ( null === $coords ) {
				$fallback_coords = self::read_blocks_checkout_field( $order, 'axlemile/drop-coords' );
				if ( '' !== trim( $fallback_coords ) ) {
					$coords = self::parse_coords_string( $fallback_coords );
				}
			}

			$raw_notes = '';
			if ( is_array( $additional_fields ) && isset( $additional_fields['axlemile/drop-notes'] ) && is_scalar( $additional_fields['axlemile/drop-notes'] ) ) {
				$raw_notes = (string) $additional_fields['axlemile/drop-notes'];
			} elseif ( isset( $ext_axlemile['drop_notes'] ) && is_scalar( $ext_axlemile['drop_notes'] ) ) {
				$raw_notes = (string) $ext_axlemile['drop_notes'];
			} else {
				$raw_notes = self::read_blocks_checkout_field( $order, 'axlemile/drop-notes' );
			}

			self::apply_dispatch_meta_to_order( $order, $coords, $raw_notes, true );
		}

		/**
		 * Sync WooCommerce Checkout Blocks (Store API) additional fields into canonical HPOS order meta.
		 * Acts as a safe fallback on `woocommerce_store_api_checkout_order_processed` and skips `$order->save()`
		 * when all canonical fields were already written during `update_order_from_store_api_request`.
		 *
		 * @param WC_Order $order Processed WooCommerce order.
		 */
		public static function sync_blocks_checkout_meta( $order ) {
			if ( ! self::is_order_object( $order ) ) {
				return;
			}

			$blocks_notes  = self::read_blocks_checkout_field( $order, 'axlemile/drop-notes' );
			$blocks_coords = self::read_blocks_checkout_field( $order, 'axlemile/drop-coords' );
			$coords        = ( '' !== trim( $blocks_coords ) ) ? self::parse_coords_string( $blocks_coords ) : null;

			// If lat/lng were already stored without the Google Maps link, backfill the link cleanly.
			if ( null === $coords ) {
				$coords = self::validate_coordinates(
					(string) $order->get_meta( self::META_DROP_LAT, true ),
					(string) $order->get_meta( self::META_DROP_LNG, true )
				);
			}

			$changed = self::apply_dispatch_meta_to_order( $order, $coords, $blocks_notes, false );

			if ( $changed && method_exists( $order, 'save' ) ) {
				$order->save();
			}
		}

		/**
		 * Extract unified AxleMile dispatch metadata from a WooCommerce order (HPOS-safe).
		 *
		 * @param WC_Order $order Order object.
		 * @return array
		 */
		public static function get_order_dispatch_data( $order ) {
			if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
				return array(
					'has_data'      => false,
					'truck_summary' => '',
					'drop_notes'    => '',
					'drop_lat'      => '',
					'drop_lng'      => '',
					'maps_url'      => '',
				);
			}

			$truck_summary = (string) $order->get_meta( self::META_TRUCK_SUMMARY, true );
			if ( '' === $truck_summary ) {
				$truck_summary = self::extract_order_truck_summary( $order );
			}

			$drop_notes = (string) $order->get_meta( self::META_DROP_NOTES, true );
			if ( '' === trim( $drop_notes ) ) {
				$blocks_notes = self::read_blocks_checkout_field( $order, 'axlemile/drop-notes' );
				if ( '' !== trim( $blocks_notes ) ) {
					$drop_notes = substr( trim( sanitize_textarea_field( $blocks_notes ) ), 0, 1000 );
				}
			}

			$raw_lat = (string) $order->get_meta( self::META_DROP_LAT, true );
			$raw_lng = (string) $order->get_meta( self::META_DROP_LNG, true );
			$coords  = self::validate_coordinates( $raw_lat, $raw_lng );
			if ( null === $coords ) {
				$blocks_coords = self::read_blocks_checkout_field( $order, 'axlemile/drop-coords' );
				if ( '' !== trim( $blocks_coords ) ) {
					$coords = self::parse_coords_string( $blocks_coords );
				}
			}

		$drop_lat = ( null !== $coords ) ? number_format( $coords['lat'], 6, '.', '' ) : '';
		$drop_lng = ( null !== $coords ) ? number_format( $coords['lng'], 6, '.', '' ) : '';
		$maps_url = ( null !== $coords ) ? self::build_google_maps_url( $coords['lat'], $coords['lng'] ) : '';

		return array(
			'has_data'      => ( '' !== $truck_summary || '' !== $drop_notes || '' !== $maps_url ),
			'truck_summary' => $truck_summary,
			'drop_notes'    => $drop_notes,
			'drop_lat'      => $drop_lat,
			'drop_lng'      => $drop_lng,
			'maps_url'      => $maps_url,
		);
	}

	/**
	 * Render the "AxleMile Dump-Pin & Truck Dispatch" card in WooCommerce Admin Order view (HPOS-safe).
	 *
	 * @param WC_Order $order WooCommerce order object.
	 */
	public static function render_admin_order_dispatch_box( $order ) {
		$dispatch = self::get_order_dispatch_data( $order );
		if ( empty( $dispatch['has_data'] ) ) {
			return;
		}
		?>
		<div class="axlemile-order-dispatch-box" style="margin-top:14px;padding:12px 14px;background:#F6F8FA;border:1px solid #D8E0EA;border-radius:6px;color:#0C1421;">
			<h4 style="margin:0 0 8px;font-size:13px;font-weight:700;color:#0C1421;">
				<?php esc_html_e( 'AxleMile Dump-Pin & Truck Dispatch', 'axlemile-bulk-delivery-calculator' ); ?>
			</h4>
			<?php if ( '' !== $dispatch['truck_summary'] ) : ?>
				<p style="margin:0 0 6px;font-size:12px;">
					<strong><?php esc_html_e( 'Truck Plan:', 'axlemile-bulk-delivery-calculator' ); ?></strong>
					<?php echo esc_html( $dispatch['truck_summary'] ); ?>
				</p>
			<?php endif; ?>
			<?php if ( '' !== $dispatch['drop_notes'] ) : ?>
				<p style="margin:0 0 6px;font-size:12px;">
					<strong><?php esc_html_e( 'Drop-Off Instructions:', 'axlemile-bulk-delivery-calculator' ); ?></strong>
					<?php echo esc_html( $dispatch['drop_notes'] ); ?>
				</p>
			<?php endif; ?>
			<?php if ( '' !== $dispatch['maps_url'] ) : ?>
				<p style="margin:0 0 8px;font-size:12px;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;">
					<strong><?php esc_html_e( 'Coordinates:', 'axlemile-bulk-delivery-calculator' ); ?></strong>
					<?php echo esc_html( $dispatch['drop_lat'] . ', ' . $dispatch['drop_lng'] ); ?>
				</p>
				<p style="margin:0;">
					<a href="<?php echo esc_url( $dispatch['maps_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary">
						<?php esc_html_e( 'Open Drop Pin in Google Maps', 'axlemile-bulk-delivery-calculator' ); ?>
					</a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render AxleMile Dump-Pin & Truck Dispatch details inside WooCommerce order emails.
	 *
	 * @param WC_Order $order         WooCommerce order object.
	 * @param bool     $sent_to_admin Whether the email is sent to store admin/dispatch.
	 * @param bool     $plain_text    Whether the email is plain text.
	 * @param mixed    $email         WC_Email instance.
	 */
	public static function render_email_dispatch_box( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		unset( $email );

		$dispatch = self::get_order_dispatch_data( $order );
		if ( empty( $dispatch['has_data'] ) ) {
			return;
		}

		// Show on admin dispatch emails and customer order confirmations alike so both parties see the drop spot.
		unset( $sent_to_admin );

		if ( $plain_text ) {
			echo "\n" . esc_html__( 'AXLEMILE DUMP-PIN & TRUCK DISPATCH', 'axlemile-bulk-delivery-calculator' ) . "\n";
			if ( '' !== $dispatch['truck_summary'] ) {
				echo esc_html__( 'Truck Plan: ', 'axlemile-bulk-delivery-calculator' ) . esc_html( $dispatch['truck_summary'] ) . "\n";
			}
			if ( '' !== $dispatch['drop_notes'] ) {
				echo esc_html__( 'Drop-Off Instructions: ', 'axlemile-bulk-delivery-calculator' ) . esc_html( $dispatch['drop_notes'] ) . "\n";
			}
			if ( '' !== $dispatch['maps_url'] ) {
				echo esc_html__( 'Coordinates: ', 'axlemile-bulk-delivery-calculator' ) . esc_html( $dispatch['drop_lat'] . ', ' . $dispatch['drop_lng'] ) . "\n";
				echo esc_html__( 'Open Drop Pin in Google Maps: ', 'axlemile-bulk-delivery-calculator' ) . esc_url( $dispatch['maps_url'] ) . "\n";
			}
			echo "\n";
			return;
		}
		?>
		<div style="margin:20px 0;padding:14px 16px;background:#F6F8FA;border:1px solid #D8E0EA;border-radius:6px;color:#0C1421;">
			<h2 style="margin:0 0 10px;font-size:15px;font-weight:700;color:#0C1421;">
				<?php esc_html_e( 'AxleMile Dump-Pin & Truck Dispatch', 'axlemile-bulk-delivery-calculator' ); ?>
			</h2>
			<?php if ( '' !== $dispatch['truck_summary'] ) : ?>
				<p style="margin:0 0 6px;font-size:13px;color:#0C1421;">
					<strong><?php esc_html_e( 'Truck Plan:', 'axlemile-bulk-delivery-calculator' ); ?></strong>
					<?php echo esc_html( $dispatch['truck_summary'] ); ?>
				</p>
			<?php endif; ?>
			<?php if ( '' !== $dispatch['drop_notes'] ) : ?>
				<p style="margin:0 0 6px;font-size:13px;color:#0C1421;">
					<strong><?php esc_html_e( 'Drop-Off Instructions:', 'axlemile-bulk-delivery-calculator' ); ?></strong>
					<?php echo esc_html( $dispatch['drop_notes'] ); ?>
				</p>
			<?php endif; ?>
			<?php if ( '' !== $dispatch['maps_url'] ) : ?>
				<p style="margin:0 0 8px;font-size:13px;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;color:#0C1421;">
					<strong><?php esc_html_e( 'Dump Coordinates:', 'axlemile-bulk-delivery-calculator' ); ?></strong>
					<?php echo esc_html( $dispatch['drop_lat'] . ', ' . $dispatch['drop_lng'] ); ?>
				</p>
				<p style="margin:0;">
					<a href="<?php echo esc_url( $dispatch['maps_url'] ); ?>" target="_blank" rel="noopener noreferrer" style="display:inline-block;padding:8px 14px;background:#1447E6;color:#FFFFFF;text-decoration:none;border-radius:4px;font-size:13px;font-weight:600;">
						<?php esc_html_e( 'Open Drop Pin in Google Maps', 'axlemile-bulk-delivery-calculator' ); ?>
					</a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}
}
