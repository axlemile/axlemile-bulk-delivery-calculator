<?php
/**
 * AJAX handlers for road-mile distance proxy and server-verified dispatch quote emails.
 *
 * @package AxleMile_Bulk_Delivery_Calculator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles frontend AJAX requests with nonce validation, transient caching, and rate limiting.
 */
class AxleMile_BDC_Ajax {

	/**
	 * External road-mile distance API endpoint.
	 *
	 * @var string
	 */
	const DISTANCE_API_URL = 'https://www.axlemile.com/api/distance';

	/**
	 * Maximum quote submissions allowed per IP per 15-minute window.
	 *
	 * @var int
	 */
	const QUOTE_RATE_LIMIT_MAX = 10;

	/**
	 * Rate limit sliding window in seconds (15 minutes).
	 *
	 * @var int
	 */
	const QUOTE_RATE_LIMIT_WINDOW = 900;

	/**
	 * Register WordPress AJAX hooks for logged-in and guest visitors.
	 */
	public static function init() {
		add_action( 'wp_ajax_axlemile_distance', array( __CLASS__, 'handle_distance' ) );
		add_action( 'wp_ajax_nopriv_axlemile_distance', array( __CLASS__, 'handle_distance' ) );

		add_action( 'wp_ajax_axlemile_submit_quote', array( __CLASS__, 'handle_submit_quote' ) );
		add_action( 'wp_ajax_nopriv_axlemile_submit_quote', array( __CLASS__, 'handle_submit_quote' ) );
	}

	/**
	 * Resolve effective origin ZIP, accepting shortcode overrides only with valid server signature.
	 *
	 * @param array  $settings   Saved plugin settings.
	 * @param string $origin_zip Candidate override ZIP.
	 * @param string $origin_sig Candidate override signature.
	 * @return string
	 */
	public static function resolve_origin_zip( $settings, $origin_zip, $origin_sig ) {
		$candidate = preg_replace( '/[^0-9]/', '', (string) $origin_zip );
		$sig       = trim( (string) $origin_sig );

		if ( 5 === strlen( $candidate ) && '' !== $sig ) {
			$expected = AxleMile_BDC_Calculator::sign_origin_zip( $candidate );
			if ( hash_equals( $expected, $sig ) ) {
				return $candidate;
			}
		}

		$saved_zip = isset( $settings['origin_zip'] ) ? preg_replace( '/[^0-9]/', '', (string) $settings['origin_zip'] ) : '';
		return ( 5 === strlen( $saved_zip ) ) ? $saved_zip : '';
	}

	/**
	 * Look up driving distance between two 5-digit US ZIPs using a 24-hour transient cache.
	 * Preserves optional lat/lng coordinates and provides graceful Haversine fallback when requested.
	 *
	 * @param string $origin_zip      5-digit US origin ZIP.
	 * @param string $destination_zip 5-digit US delivery ZIP.
	 * @param bool   $allow_fallback  Whether to fall back to Haversine ZIP estimation if upstream API is unreachable.
	 * @return array|WP_Error
	 */
	public static function lookup_distance( $origin_zip, $destination_zip, $allow_fallback = false ) {
		if ( ! preg_match( '/^\d{5}$/', $origin_zip ) ) {
			return new WP_Error( 'invalid_origin_zip', __( 'Yard origin ZIP code is not configured.', 'axlemile-bulk-delivery-calculator' ), array( 'status' => 400 ) );
		}

		if ( ! preg_match( '/^\d{5}$/', $destination_zip ) ) {
			return new WP_Error( 'invalid_dest_zip', __( 'Please enter a valid 5-digit US delivery ZIP code.', 'axlemile-bulk-delivery-calculator' ), array( 'status' => 400 ) );
		}

		$cache_key = 'axlemile_dist_' . $origin_zip . '_' . $destination_zip;
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) && isset( $cached['distanceMiles'] ) && is_numeric( $cached['distanceMiles'] ) ) {
			$cached['cached'] = true;
			return $cached;
		}

		$request_url = add_query_arg(
			array(
				'originZip'      => $origin_zip,
				'destinationZip' => $destination_zip,
			),
			self::DISTANCE_API_URL
		);

		$response = wp_remote_get(
			$request_url,
			array(
				'timeout' => 8,
				'headers' => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			if ( $allow_fallback ) {
				return self::build_haversine_fallback_distance( $origin_zip, $destination_zip, $cache_key );
			}
			return new WP_Error(
				'distance_upstream_error',
				__( 'Unable to reach the distance service right now. Please try again in a moment.', 'axlemile-bulk-delivery-calculator' ),
				array( 'status' => 502 )
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$body_raw    = wp_remote_retrieve_body( $response );
		$body        = json_decode( $body_raw, true );

		if ( 200 !== $status_code ) {
			if ( $allow_fallback && ( $status_code >= 500 || 0 === $status_code ) ) {
				return self::build_haversine_fallback_distance( $origin_zip, $destination_zip, $cache_key );
			}

			$api_error = ( is_array( $body ) && ! empty( $body['error'] ) && is_string( $body['error'] ) )
				? sanitize_text_field( $body['error'] )
				: __( 'Delivery ZIP code was not recognized as a valid US ZIP.', 'axlemile-bulk-delivery-calculator' );

			return new WP_Error(
				'distance_api_rejected',
				$api_error,
				array( 'status' => ( $status_code >= 400 && $status_code < 500 ) ? 400 : 502 )
			);
		}

		if ( ! is_array( $body ) || ! isset( $body['distanceMiles'] ) || ! is_numeric( $body['distanceMiles'] ) ) {
			if ( $allow_fallback ) {
				return self::build_haversine_fallback_distance( $origin_zip, $destination_zip, $cache_key );
			}
			return new WP_Error(
				'distance_invalid_payload',
				__( 'Received an unexpected distance response. Please try again.', 'axlemile-bulk-delivery-calculator' ),
				array( 'status' => 502 )
			);
		}

		$distance_miles   = max( 0.0, round( (float) $body['distanceMiles'], 1 ) );
		$duration_minutes = ( isset( $body['durationMinutes'] ) && is_numeric( $body['durationMinutes'] ) )
			? max( 0, (int) round( (float) $body['durationMinutes'] ) )
			: null;

		$origin_coords = class_exists( 'AxleMile_BDC_DropPin' )
			? AxleMile_BDC_DropPin::validate_coordinates(
				isset( $body['originLat'] ) ? $body['originLat'] : null,
				isset( $body['originLng'] ) ? $body['originLng'] : null
			)
			: null;

		$dest_coords = class_exists( 'AxleMile_BDC_DropPin' )
			? AxleMile_BDC_DropPin::validate_coordinates(
				isset( $body['destinationLat'] ) ? $body['destinationLat'] : null,
				isset( $body['destinationLng'] ) ? $body['destinationLng'] : null
			)
			: null;

		$coords_approx = false;
		if ( null === $dest_coords && class_exists( 'AxleMile_BDC_DropPin' ) ) {
			$est_dest      = AxleMile_BDC_DropPin::estimate_zip_coords( $destination_zip );
			$dest_coords   = array(
				'lat' => $est_dest['lat'],
				'lng' => $est_dest['lng'],
			);
			$coords_approx = true;
		}
		if ( null === $origin_coords && class_exists( 'AxleMile_BDC_DropPin' ) ) {
			$est_origin    = AxleMile_BDC_DropPin::estimate_zip_coords( $origin_zip );
			$origin_coords = array(
				'lat' => $est_origin['lat'],
				'lng' => $est_origin['lng'],
			);
		}

		$result = array(
			'originZip'         => $origin_zip,
			'destinationZip'    => $destination_zip,
			'distanceMiles'     => $distance_miles,
			'durationMinutes'   => $duration_minutes,
			'originLat'         => ( null !== $origin_coords ) ? $origin_coords['lat'] : null,
			'originLng'         => ( null !== $origin_coords ) ? $origin_coords['lng'] : null,
			'destinationLat'    => ( null !== $dest_coords ) ? $dest_coords['lat'] : null,
			'destinationLng'    => ( null !== $dest_coords ) ? $dest_coords['lng'] : null,
			'coordsApproximate' => $coords_approx,
			'distanceProvider'  => isset( $body['distanceProvider'] ) && is_string( $body['distanceProvider'] ) ? sanitize_key( $body['distanceProvider'] ) : 'axlemile_api',
			'cached'            => false,
		);

		set_transient( $cache_key, $result, DAY_IN_SECONDS );

		return $result;
	}

	/**
	 * Build a graceful Haversine distance fallback (1.25x road factor, 15-min cache)
	 * so WooCommerce checkout continues quoting if the remote distance API is briefly unreachable.
	 *
	 * @param string $origin_zip      5-digit origin ZIP.
	 * @param string $destination_zip 5-digit destination ZIP.
	 * @param string $cache_key       Transient cache key.
	 * @return array
	 */
	private static function build_haversine_fallback_distance( $origin_zip, $destination_zip, $cache_key ) {
		$orig = class_exists( 'AxleMile_BDC_DropPin' )
			? AxleMile_BDC_DropPin::estimate_zip_coords( $origin_zip )
			: array( 'lat' => 39.8283, 'lng' => -98.5795 );
		$dest = class_exists( 'AxleMile_BDC_DropPin' )
			? AxleMile_BDC_DropPin::estimate_zip_coords( $destination_zip )
			: array( 'lat' => 39.8283, 'lng' => -98.5795 );

		if ( $origin_zip === $destination_zip ) {
			$miles = 0.0;
		} else {
			$straight = class_exists( 'AxleMile_BDC_DropPin' )
				? AxleMile_BDC_DropPin::haversine_miles( $orig['lat'], $orig['lng'], $dest['lat'], $dest['lng'] )
				: 10.0;
			// Same-state centroid returns 0; apply modest local ZIP delta estimate (min 5 mi).
			$miles = ( $straight < 0.5 ) ? 8.0 : round( $straight * 1.25, 1 );
		}

		$result = array(
			'originZip'         => $origin_zip,
			'destinationZip'    => $destination_zip,
			'distanceMiles'     => $miles,
			'durationMinutes'   => (int) max( 0, round( $miles * 1.8 ) ),
			'originLat'         => $orig['lat'],
			'originLng'         => $orig['lng'],
			'destinationLat'    => $dest['lat'],
			'destinationLng'    => $dest['lng'],
			'coordsApproximate' => true,
			'distanceProvider'  => 'haversine_fallback',
			'fallback'          => true,
			'cached'            => false,
		);

		set_transient( $cache_key, $result, 15 * MINUTE_IN_SECONDS );
		return $result;
	}

	/**
	 * AJAX handler: axlemile_distance.
	 */
	public static function handle_distance() {
		check_ajax_referer( 'axlemile_bdc_nonce', 'nonce' );

		$settings   = AxleMile_BDC_Settings::get_settings();
		$dest_zip   = isset( $_POST['destination_zip'] ) ? preg_replace( '/[^0-9]/', '', sanitize_text_field( wp_unslash( $_POST['destination_zip'] ) ) ) : '';
		$origin_raw = isset( $_POST['origin_zip'] ) ? sanitize_text_field( wp_unslash( $_POST['origin_zip'] ) ) : '';
		$origin_sig = isset( $_POST['origin_sig'] ) ? sanitize_text_field( wp_unslash( $_POST['origin_sig'] ) ) : '';

		$origin_zip = self::resolve_origin_zip( $settings, $origin_raw, $origin_sig );
		$result     = self::lookup_distance( $origin_zip, $dest_zip );

		if ( is_wp_error( $result ) ) {
			$data   = $result->get_error_data();
			$status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 400;
			wp_send_json_error(
				array(
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				),
				$status
			);
		}

		wp_send_json_success( $result );
	}

	/**
	 * Enforce per-IP sliding-window transient rate limit (10 submissions per 15 minutes).
	 *
	 * @param string $ip_address Remote IP address.
	 * @return bool True if allowed, false if rate-limited.
	 */
	public static function check_and_record_rate_limit( $ip_address ) {
		$now   = time();
		$key   = 'axlemile_rl_' . md5( (string) $ip_address );
		$times = get_transient( $key );

		if ( ! is_array( $times ) ) {
			$times = array();
		}

		$cutoff = $now - self::QUOTE_RATE_LIMIT_WINDOW;
		$recent = array();

		foreach ( $times as $ts ) {
			$ts_int = (int) $ts;
			if ( $ts_int > $cutoff ) {
				$recent[] = $ts_int;
			}
		}

		if ( count( $recent ) >= self::QUOTE_RATE_LIMIT_MAX ) {
			return false;
		}

		$recent[] = $now;
		set_transient( $key, $recent, self::QUOTE_RATE_LIMIT_WINDOW );

		return true;
	}

	/**
	 * Strip carriage returns and newlines from strings inserted into email headers.
	 *
	 * @param string $value Raw header text.
	 * @return string
	 */
	private static function sanitize_header_text( $value ) {
		return trim( str_replace( array( "\r", "\n" ), '', (string) $value ) );
	}

	/**
	 * Build plain-text dispatch load request email body.
	 *
	 * @param string $ticket_id Ticket reference ID.
	 * @param array  $settings  Saved plugin settings.
	 * @param array  $buyer     Sanitized buyer inputs.
	 * @param array  $quote     Server-verified quote array.
	 * @return string
	 */
	public static function format_dispatch_email( $ticket_id, $settings, $buyer, $quote ) {
		$selected = $quote['selected'];
		$load     = $quote['load'];
		$material = $quote['material'];

		$unit_label = ( 'cord' === $load['input_unit'] ) ? 'cords' : ( ( 'cu_yd' === $load['input_unit'] ) ? 'cu yd' : 'tons' );

		$lines = array(
			'LOAD REQUEST TICKET: ' . $ticket_id,
			'Yard: ' . $settings['yard_name'],
			'Submitted: ' . gmdate( 'Y-m-d H:i' ) . ' UTC',
			'--------------------------------------------------',
			'CUSTOMER CONTACT',
			'Name: ' . $buyer['name'],
			'Phone: ' . $buyer['phone'],
			'Email: ' . $buyer['email'],
			'',
			'DELIVERY LOCATION',
			'Address: ' . ( '' !== $buyer['address'] ? $buyer['address'] : 'Not provided' ),
			'Delivery ZIP: ' . $buyer['delivery_zip'],
			'Road Distance: ' . number_format( (float) $quote['distance_miles'], 1 ) . ' miles',
			'Preferred Date: ' . ( '' !== $buyer['preferred_date'] ? $buyer['preferred_date'] : 'Next available' ),
			'Drop-Off Notes: ' . ( '' !== $buyer['notes'] ? $buyer['notes'] : 'None' ),
		);

		if ( ! empty( $buyer['drop_maps_url'] ) && isset( $buyer['drop_lat'], $buyer['drop_lng'] ) && '' !== (string) $buyer['drop_lat'] && '' !== (string) $buyer['drop_lng'] ) {
			$lines[] = 'Dump Pin Coordinates: ' . number_format( (float) $buyer['drop_lat'], 6, '.', '' ) . ', ' . number_format( (float) $buyer['drop_lng'], 6, '.', '' );
			$lines[] = 'Google Maps Drop Pin: ' . $buyer['drop_maps_url'];
		}

		$lines = array_merge(
			$lines,
			array(
				'',
				'LOAD & TRUCK PLAN (SERVER VERIFIED)',
				'Material: ' . $material['name'],
				'Requested Quantity: ' . AxleMile_BDC_Calculator::format_clean_number( $load['quantity'] ) . ' ' . $unit_label,
				'Calculated Weight: ' . number_format( (float) $load['weight_tons'], 2 ) . ' tons',
				'Calculated Volume: ' . number_format( (float) $load['cubic_yards'], 2 ) . ' cu yd',
				'Assigned Truck: ' . $selected['truck_name'] . ' (max ' . AxleMile_BDC_Calculator::format_clean_number( $selected['max_tons'] ) . 't / ' . AxleMile_BDC_Calculator::format_clean_number( $selected['max_yards'] ) . ' cu yd)',
				'Trips Required: ' . $selected['trips'] . ' (' . $selected['binding_limit'] . ' limit)',
				'',
				'ESTIMATED PRICING',
			)
		);

		if ( $quote['has_material_price'] ) {
			$lines[] = 'Material Subtotal: $' . number_format( (float) $quote['material_cost'], 2 );
		} else {
			$lines[] = 'Material Subtotal: Delivery-only quote (price material separately)';
		}

		$lines[] = 'Delivery Charge: $' . number_format( (float) $selected['delivery_cost'], 2 ) . ' (' . $selected['trips'] . ' x $' . number_format( (float) $selected['cost_per_trip'], 2 ) . '/trip)';

		if ( $quote['has_material_price'] ) {
			$lines[] = 'Estimated Grand Total: $' . number_format( (float) $selected['total_cost'], 2 );
		} else {
			$lines[] = 'Estimated Delivery Total: $' . number_format( (float) $selected['delivery_cost'], 2 );
		}

		$lines[] = '--------------------------------------------------';
		$lines[] = 'Reply directly to this email to reach ' . $buyer['name'] . ' at ' . $buyer['email'] . '.';

		return implode( "\n", $lines );
	}

	/**
	 * Build plain-text buyer confirmation email body.
	 *
	 * @param string $ticket_id Ticket reference ID.
	 * @param array  $settings  Saved plugin settings.
	 * @param array  $buyer     Sanitized buyer inputs.
	 * @param array  $quote     Server-verified quote array.
	 * @return string
	 */
	public static function format_buyer_email( $ticket_id, $settings, $buyer, $quote ) {
		$selected   = $quote['selected'];
		$load       = $quote['load'];
		$material   = $quote['material'];
		$unit_label = ( 'cord' === $load['input_unit'] ) ? 'cords' : ( ( 'cu_yd' === $load['input_unit'] ) ? 'cu yd' : 'tons' );

		$lines = array(
			'Thank you, ' . $buyer['name'] . '.',
			'',
			'Your bulk delivery quote request has been sent to ' . $settings['yard_name'] . '.',
			'Reference Ticket: ' . $ticket_id,
			'--------------------------------------------------',
			'Material: ' . $material['name'],
			'Quantity: ' . AxleMile_BDC_Calculator::format_clean_number( $load['quantity'] ) . ' ' . $unit_label . ' (' . number_format( (float) $load['weight_tons'], 2 ) . ' tons / ' . number_format( (float) $load['cubic_yards'], 2 ) . ' cu yd)',
			'Delivery ZIP: ' . $buyer['delivery_zip'] . ' (' . number_format( (float) $quote['distance_miles'], 1 ) . ' road miles)',
			'Truck & Trips: ' . $selected['truck_name'] . ' (' . $selected['trips'] . ( 1 === (int) $selected['trips'] ? ' trip' : ' trips' ) . ')',
		);

		if ( ! empty( $buyer['drop_maps_url'] ) ) {
			$lines[] = 'Pinned Dump Spot: ' . $buyer['drop_maps_url'];
		}

		if ( $quote['has_material_price'] ) {
			$lines[] = 'Material Estimate: $' . number_format( (float) $quote['material_cost'], 2 );
			$lines[] = 'Delivery Estimate: $' . number_format( (float) $selected['delivery_cost'], 2 );
			$lines[] = 'Estimated Total: $' . number_format( (float) $selected['total_cost'], 2 );
		} else {
			$lines[] = 'Estimated Delivery: $' . number_format( (float) $selected['delivery_cost'], 2 ) . ' (material priced separately)';
		}

		$lines[] = '--------------------------------------------------';
		$lines[] = 'Dispatch will confirm delivery availability, driveway access, and final scheduling.';

		if ( '' !== $settings['yard_phone'] ) {
			$lines[] = 'Need to reach dispatch faster? Call ' . $settings['yard_phone'] . '.';
		}

		return implode( "\n", $lines );
	}

	/**
	 * AJAX handler: axlemile_submit_quote.
	 */
	public static function handle_submit_quote() {
		check_ajax_referer( 'axlemile_bdc_nonce', 'nonce' );

		$honeypot = isset( $_POST['company_website'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['company_website'] ) ) ) : '';
		if ( '' !== $honeypot ) {
			wp_send_json_error(
				array(
					'code'    => 'spam_detected',
					'message' => __( 'Unable to process request.', 'axlemile-bulk-delivery-calculator' ),
				),
				400
			);
		}

		$remote_ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
		if ( ! self::check_and_record_rate_limit( $remote_ip ) ) {
			wp_send_json_error(
				array(
					'code'    => 'rate_limited',
					'message' => __( 'Too many quote requests from this connection. Please wait 15 minutes or call the yard directly.', 'axlemile-bulk-delivery-calculator' ),
				),
				429
			);
		}

		$settings = AxleMile_BDC_Settings::get_settings();

		$buyer_name     = isset( $_POST['buyer_name'] ) ? substr( trim( sanitize_text_field( wp_unslash( $_POST['buyer_name'] ) ) ), 0, 120 ) : '';
		$buyer_email    = isset( $_POST['buyer_email'] ) ? sanitize_email( wp_unslash( $_POST['buyer_email'] ) ) : '';
		$buyer_phone    = isset( $_POST['buyer_phone'] ) ? substr( trim( sanitize_text_field( wp_unslash( $_POST['buyer_phone'] ) ) ), 0, 32 ) : '';
		$delivery_addr  = isset( $_POST['delivery_address'] ) ? substr( trim( sanitize_text_field( wp_unslash( $_POST['delivery_address'] ) ) ), 0, 250 ) : '';
		$delivery_zip   = isset( $_POST['delivery_zip'] ) ? preg_replace( '/[^0-9]/', '', sanitize_text_field( wp_unslash( $_POST['delivery_zip'] ) ) ) : '';
		$preferred_date = isset( $_POST['preferred_date'] ) ? sanitize_text_field( wp_unslash( $_POST['preferred_date'] ) ) : '';
		$delivery_notes = isset( $_POST['delivery_notes'] ) ? substr( trim( sanitize_textarea_field( wp_unslash( $_POST['delivery_notes'] ) ) ), 0, 1000 ) : '';
		$raw_drop_lat   = isset( $_POST['drop_lat'] ) ? sanitize_text_field( wp_unslash( $_POST['drop_lat'] ) ) : '';
		$raw_drop_lng   = isset( $_POST['drop_lng'] ) ? sanitize_text_field( wp_unslash( $_POST['drop_lng'] ) ) : '';

		$droppin_allowed = class_exists( 'AxleMile_BDC_DropPin' ) && AxleMile_BDC_DropPin::is_droppin_active( $settings );
		$drop_coords     = $droppin_allowed ? AxleMile_BDC_DropPin::validate_coordinates( $raw_drop_lat, $raw_drop_lng ) : null;
		$drop_maps_url   = ( null !== $drop_coords && class_exists( 'AxleMile_BDC_DropPin' ) )
			? AxleMile_BDC_DropPin::build_google_maps_url( $drop_coords['lat'], $drop_coords['lng'] )
			: '';

		$material_id       = isset( $_POST['material_id'] ) ? sanitize_title( wp_unslash( $_POST['material_id'] ) ) : '';
		$quantity          = isset( $_POST['quantity'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['quantity'] ) ) : 0.0;
		$input_unit        = isset( $_POST['input_unit'] ) ? sanitize_key( wp_unslash( $_POST['input_unit'] ) ) : 'ton';
		$selected_truck_id = isset( $_POST['selected_truck_id'] ) ? sanitize_title( wp_unslash( $_POST['selected_truck_id'] ) ) : '';

		$origin_raw = isset( $_POST['origin_zip'] ) ? sanitize_text_field( wp_unslash( $_POST['origin_zip'] ) ) : '';
		$origin_sig = isset( $_POST['origin_sig'] ) ? sanitize_text_field( wp_unslash( $_POST['origin_sig'] ) ) : '';

		if ( '' === $buyer_name || '' === $buyer_phone || ! is_email( $buyer_email ) ) {
			wp_send_json_error(
				array(
					'code'    => 'invalid_contact',
					'message' => __( 'Please enter your name, a valid email address, and your phone number.', 'axlemile-bulk-delivery-calculator' ),
				),
				400
			);
		}

		if ( '' !== $preferred_date && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $preferred_date ) ) {
			$preferred_date = '';
		}

		if ( ! in_array( $input_unit, array( 'ton', 'cu_yd', 'cord' ), true ) ) {
			$input_unit = 'ton';
		}

		if ( $quantity <= 0 || $quantity > 100000 ) {
			wp_send_json_error(
				array(
					'code'    => 'invalid_quantity',
					'message' => __( 'Please enter a valid load quantity.', 'axlemile-bulk-delivery-calculator' ),
				),
				400
			);
		}

		$origin_zip = self::resolve_origin_zip( $settings, $origin_raw, $origin_sig );
		$dist       = self::lookup_distance( $origin_zip, $delivery_zip );

		if ( is_wp_error( $dist ) ) {
			wp_send_json_error(
				array(
					'code'    => $dist->get_error_code(),
					'message' => $dist->get_error_message(),
				),
				400
			);
		}

		// Strictly recalculate pricing on the server from saved WP options. Never trust client amounts.
		$quote = AxleMile_BDC_Calculator::calculate_quote(
			$settings,
			$material_id,
			$quantity,
			$input_unit,
			(float) $dist['distanceMiles'],
			$selected_truck_id
		);

		if ( empty( $quote['ok'] ) ) {
			wp_send_json_error(
				array(
					'code'    => isset( $quote['error_code'] ) ? $quote['error_code'] : 'quote_error',
					'message' => isset( $quote['message'] ) ? $quote['message'] : __( 'Could not calculate quote.', 'axlemile-bulk-delivery-calculator' ),
				),
				400
			);
		}

		$buyer = array(
			'name'           => $buyer_name,
			'email'          => $buyer_email,
			'phone'          => $buyer_phone,
			'address'        => $delivery_addr,
			'delivery_zip'   => $delivery_zip,
			'preferred_date' => $preferred_date,
			'notes'          => $delivery_notes,
			'drop_lat'       => ( null !== $drop_coords ) ? $drop_coords['lat'] : null,
			'drop_lng'       => ( null !== $drop_coords ) ? $drop_coords['lng'] : null,
			'drop_maps_url'  => $drop_maps_url,
		);

		$ticket_id      = 'AXM-' . gmdate( 'Ymd' ) . '-' . strtoupper( substr( wp_generate_password( 6, false, false ), 0, 4 ) );
		$dispatch_email = is_email( $settings['dispatch_email'] ) ? $settings['dispatch_email'] : get_option( 'admin_email' );

		$selected   = $quote['selected'];
		$unit_short = ( 'cord' === $quote['load']['input_unit'] ) ? 'cord' : ( ( 'cu_yd' === $quote['load']['input_unit'] ) ? 'cu yd' : 'ton' );
		$trip_word  = ( 1 === (int) $selected['trips'] ) ? 'trip' : 'trips';

		$dispatch_subject = self::sanitize_header_text(
			sprintf(
				'[Load Quote %1$s] %2$s %3$s %4$s to %5$s (%6$d %7$s - %8$s)',
				$ticket_id,
				AxleMile_BDC_Calculator::format_clean_number( $quote['load']['quantity'] ),
				$unit_short,
				$quote['material']['name'],
				$delivery_zip,
				(int) $selected['trips'],
				$trip_word,
				$selected['truck_name']
			)
		);

		$dispatch_headers = array(
			'Content-Type: text/plain; charset=UTF-8',
			'Reply-To: ' . self::sanitize_header_text( $buyer_name ) . ' <' . self::sanitize_header_text( $buyer_email ) . '>',
		);

		$dispatch_body = self::format_dispatch_email( $ticket_id, $settings, $buyer, $quote );
		$sent_dispatch = wp_mail( $dispatch_email, $dispatch_subject, $dispatch_body, $dispatch_headers );

		if ( ! $sent_dispatch ) {
			$fallback_msg = '' !== $settings['yard_phone']
				? sprintf(
					/* translators: %s: Yard phone number */
					__( 'Email delivery failed on this server. Please call dispatch directly at %s.', 'axlemile-bulk-delivery-calculator' ),
					$settings['yard_phone']
				)
				: __( 'Email delivery failed on this server. Please contact the yard directly.', 'axlemile-bulk-delivery-calculator' );

			wp_send_json_error(
				array(
					'code'    => 'mail_failed',
					'message' => $fallback_msg,
				),
				500
			);
		}

		$buyer_subject = self::sanitize_header_text(
			sprintf(
				'Delivery Quote Request Received (%1$s) - %2$s',
				$ticket_id,
				$settings['yard_name']
			)
		);

		$buyer_headers = array(
			'Content-Type: text/plain; charset=UTF-8',
		);

		if ( is_email( $dispatch_email ) ) {
			$buyer_headers[] = 'Reply-To: ' . self::sanitize_header_text( $settings['yard_name'] ) . ' <' . self::sanitize_header_text( $dispatch_email ) . '>';
		}

		$buyer_body = self::format_buyer_email( $ticket_id, $settings, $buyer, $quote );
		wp_mail( $buyer_email, $buyer_subject, $buyer_body, $buyer_headers );

		if ( class_exists( 'AxleMile_BDC_Cloud' ) ) {
			AxleMile_BDC_Cloud::push_quote_ticket( $ticket_id, $settings, $buyer, $quote );
		}

		wp_send_json_success(
			array(
				'ticketId'    => $ticket_id,
				'buyerEmail'  => $buyer_email,
				'yardName'    => $settings['yard_name'],
				'yardPhone'   => $settings['yard_phone'],
				'yardTelHref' => AxleMile_BDC_Calculator::format_tel_href( $settings['yard_phone'] ),
				'dropLat'     => $buyer['drop_lat'],
				'dropLng'     => $buyer['drop_lng'],
				'dropMapsUrl' => $buyer['drop_maps_url'],
				'quote'       => array(
					'materialName'     => $quote['material']['name'],
					'quantity'         => $quote['load']['quantity'],
					'inputUnit'        => $quote['load']['input_unit'],
					'weightTons'       => $quote['load']['weight_tons'],
					'cubicYards'       => $quote['load']['cubic_yards'],
					'distanceMiles'    => $quote['distance_miles'],
					'truckName'        => $selected['truck_name'],
					'trips'            => $selected['trips'],
					'hasMaterialPrice' => $quote['has_material_price'],
					'materialCost'     => $quote['material_cost'],
					'deliveryCost'     => $selected['delivery_cost'],
					'totalCost'        => $selected['total_cost'],
				),
			)
		);
	}
}
