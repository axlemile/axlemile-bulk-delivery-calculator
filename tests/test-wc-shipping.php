<?php
/**
 * Unit test suite for AxleMile Bulk Delivery Calculator v1.2.2:
 * - Cloud Key entitlement gating for WooCommerce Checkout shipping rates (/api/wp/rate)
 *   with 5-minute transient caching, HTTP 402 trial_expired handling, show_all_trucks,
 *   multi-material split metadata, and structured HPOS shipping item meta
 * - Click-to-Drop Dump-Pin Cloud Key gating, Checkout Blocks asset enqueue/i18n/meta sync,
 *   Store API update_order_from_request + set_additional_field_value HPOS persistence,
 *   and permanent historical order metadata visibility
 * - AxleMile Cloud Connect v1.2.2 entitlement config parsing, ticket push idempotency, and settings preservation
 *
 * Run: php tests/test-wc-shipping.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'AXLEMILE_BDC_VERSION', '1.2.2' );
define( 'AXLEMILE_BDC_OPTION_KEY', 'axlemile_bdc_settings' );
define( 'AXLEMILE_BDC_PLUGIN_DIR', dirname( __DIR__ ) . '/axlemile-bulk-delivery-calculator/' );
define( 'AXLEMILE_BDC_PLUGIN_URL', 'https://example.test/wp-content/plugins/axlemile-bulk-delivery-calculator/' );

$axm_options            = array();
$axm_transients         = array();
$axm_post_meta          = array();
$axm_remote_gets        = array();
$axm_remote_post        = array();
$axm_mock_get_cb        = null;
$axm_mock_post_cb       = null;
$axm_enqueued_styles    = array();
$axm_enqueued_scripts   = array();
$axm_localized_scripts  = array();
$axm_is_checkout        = false;
$axm_has_checkout_block = false;
$axm_is_order_received  = false;

class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	public function get_error_code() {
		return $this->code;
	}
	public function get_error_message() {
		return $this->message;
	}
}

function is_wp_error( $thing ) {
	return ( $thing instanceof WP_Error );
}

function __( $text, $domain = '' ) {
	return $text;
}
function esc_html__( $text, $domain = '' ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_html_e( $text, $domain = '' ) {
	echo htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_attr_e( $text, $domain = '' ) {
	echo htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_url( $url ) {
	return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
}
function esc_url_raw( $url ) {
	return filter_var( (string) $url, FILTER_SANITIZE_URL );
}
function absint( $val ) {
	return abs( (int) $val );
}
function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}
function sanitize_text_field( $str ) {
	$str = wp_strip_all_tags( (string) $str );
	return trim( preg_replace( '/[\r\n\t]+/', ' ', $str ) );
}
function sanitize_textarea_field( $str ) {
	return trim( wp_strip_all_tags( (string) $str ) );
}
function wp_strip_all_tags( $text ) {
	$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text );
	return strip_tags( $text );
}
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function sanitize_title( $title ) {
	$slug = strtolower( trim( (string) $title ) );
	$slug = preg_replace( '/[^a-z0-9]+/', '-', $slug );
	return trim( $slug, '-' );
}
function sanitize_email( $email ) {
	return filter_var( trim( (string) $email ), FILTER_SANITIZE_EMAIL );
}
function is_email( $email ) {
	return (bool) filter_var( $email, FILTER_VALIDATE_EMAIL );
}
function sanitize_hex_color( $color ) {
	return preg_match( '/^#[a-fA-F0-9]{6}$/', (string) $color ) ? $color : '';
}
function wp_parse_args( $args, $defaults = array() ) {
	return array_merge( $defaults, is_array( $args ) ? $args : array() );
}
function get_bloginfo( $show = '' ) {
	return 'Buckeye Stone Yard';
}
function home_url( $path = '' ) {
	return 'https://buckeyestone.example' . $path;
}
function admin_url( $path = '' ) {
	return 'https://buckeyestone.example/wp-admin/' . ltrim( $path, '/' );
}
function add_action( $tag, $cb, $prio = 10, $args = 1 ) {}
function add_filter( $tag, $cb, $prio = 10, $args = 1 ) {}
function add_settings_error( $setting, $code, $msg, $type = 'error' ) {}
function wp_verify_nonce( $nonce, $action ) {
	return ( 'valid_' . $action ) === $nonce;
}
function wp_create_nonce( $action ) {
	return 'valid_' . $action;
}
function wp_enqueue_style( $handle ) {
	global $axm_enqueued_styles;
	$axm_enqueued_styles[] = $handle;
}
function wp_enqueue_script( $handle ) {
	global $axm_enqueued_scripts;
	$axm_enqueued_scripts[] = $handle;
}
function wp_localize_script( $handle, $object_name, $l10n ) {
	global $axm_localized_scripts;
	$axm_localized_scripts[ $handle ][ $object_name ] = $l10n;
}
function is_checkout() {
	global $axm_is_checkout;
	return (bool) $axm_is_checkout;
}
function has_block( $block_name ) {
	global $axm_has_checkout_block;
	return ( 'woocommerce/checkout' === $block_name ) && (bool) $axm_has_checkout_block;
}
function is_order_received_page() {
	global $axm_is_order_received;
	return (bool) $axm_is_order_received;
}
function get_option( $key, $default = false ) {
	global $axm_options;
	return array_key_exists( $key, $axm_options ) ? $axm_options[ $key ] : $default;
}
function update_option( $key, $value ) {
	global $axm_options;
	$axm_options[ $key ] = $value;
	return true;
}
function get_transient( $key ) {
	global $axm_transients;
	return array_key_exists( $key, $axm_transients ) ? $axm_transients[ $key ] : false;
}
function set_transient( $key, $val, $exp = 0 ) {
	global $axm_transients;
	$axm_transients[ $key ] = $val;
	return true;
}
function get_post_meta( $post_id, $key = '', $single = false ) {
	global $axm_post_meta;
	if ( isset( $axm_post_meta[ $post_id ][ $key ] ) ) {
		return $axm_post_meta[ $post_id ][ $key ];
	}
	return '';
}
function add_query_arg( $args, $url ) {
	return $url . '?' . http_build_query( $args );
}
function wp_json_encode( $data ) {
	return json_encode( $data );
}
function wp_remote_get( $url, $args = array() ) {
	global $axm_remote_gets, $axm_mock_get_cb;
	$axm_remote_gets[] = array( 'url' => $url, 'args' => $args );
	if ( is_callable( $axm_mock_get_cb ) ) {
		return call_user_func( $axm_mock_get_cb, $url, $args );
	}
	return new WP_Error( 'http_request_failed', 'Mock network unreachable' );
}
function wp_remote_retrieve_response_code( $resp ) {
	return isset( $resp['response']['code'] ) ? (int) $resp['response']['code'] : 0;
}
function wp_remote_retrieve_body( $resp ) {
	return isset( $resp['body'] ) ? (string) $resp['body'] : '';
}
function wp_remote_post( $url, $args = array() ) {
	global $axm_remote_post, $axm_mock_post_cb;
	$axm_remote_post[] = array( 'url' => $url, 'args' => $args );
	if ( is_callable( $axm_mock_post_cb ) ) {
		return call_user_func( $axm_mock_post_cb, $url, $args );
	}
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => '{"ok":true}',
	);
}

// Minimal WooCommerce stubs (WC_Shipping_Method, WC_Product, WC_Order, WC_Order_Item_Shipping).
class WC_Shipping_Method {
	public $id = '';
	public $instance_id = 0;
	public $method_title = '';
	public $method_description = '';
	public $supports = array();
	public $title = '';
	public $tax_status = 'taxable';
	public $instance_form_fields = array();
	public $settings = array();
	public $rates = array();

	public function init_settings() {}
	public function get_option( $key, $empty_value = '' ) {
		return array_key_exists( $key, $this->settings ) ? $this->settings[ $key ] : $empty_value;
	}
	public function get_rate_id( $suffix = '' ) {
		$id = $this->id . ':' . $this->instance_id;
		return '' !== $suffix ? $id . ':' . $suffix : $id;
	}
	public function add_rate( $args = array() ) {
		$this->rates[] = $args;
	}
}

class Mock_WC_Product {
	private $id;
	private $parent_id;
	private $weight;
	private $virtual;

	public function __construct( $id, $weight = '', $parent_id = 0, $virtual = false ) {
		$this->id        = $id;
		$this->weight    = $weight;
		$this->parent_id = $parent_id;
		$this->virtual   = $virtual;
	}
	public function get_id() { return $this->id; }
	public function get_parent_id() { return $this->parent_id; }
	public function get_weight() { return $this->weight; }
	public function is_virtual() { return $this->virtual; }
	public function needs_shipping() { return ! $this->virtual; }
}

class Mock_WC_Shipping_Item {
	private $method_id;
	private $name;
	private $meta;
	public function __construct( $method_id, $name, $meta = array() ) {
		$this->method_id = $method_id;
		$this->name      = $name;
		$this->meta      = $meta;
	}
	public function get_method_id() { return $this->method_id; }
	public function get_name() { return $this->name; }
	public function get_meta( $key, $single = true ) {
		return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : '';
	}
}

class Mock_WC_Order_Item {
	private $name;
	private $qty;
	private $total;
	private $product_id;
	public function __construct( $name, $qty, $total, $product_id ) {
		$this->name       = $name;
		$this->qty        = $qty;
		$this->total      = $total;
		$this->product_id = $product_id;
	}
	public function get_name() { return $this->name; }
	public function get_quantity() { return $this->qty; }
	public function get_total() { return $this->total; }
	public function get_product_id() { return $this->product_id; }
}

class Mock_WC_Order {
	private $id;
	private $meta = array();
	private $shipping_items = array();
	private $line_items = array();
	public $saved_count = 0;

	public function __construct( $id, $shipping_items = array(), $line_items = array() ) {
		$this->id             = $id;
		$this->shipping_items = $shipping_items;
		$this->line_items     = $line_items;
	}
	public function get_id() { return $this->id; }
	public function get_order_number() { return 'WC-' . $this->id; }
	public function get_total() { return 658.90; }
	public function get_shipping_total() { return 178.90; }
	public function get_shipping_methods() { return $this->shipping_items; }
	public function get_items() { return $this->line_items; }
	public function get_meta( $key, $single = true ) {
		return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : '';
	}
	public function update_meta_data( $key, $val ) {
		$this->meta[ $key ] = $val;
	}
	public function save() {
		++$this->saved_count;
	}
	public function get_shipping_first_name() { return 'Sam'; }
	public function get_shipping_last_name() { return 'Contractor'; }
	public function get_billing_first_name() { return 'Sam'; }
	public function get_billing_last_name() { return 'Contractor'; }
	public function get_billing_email() { return 'sam@contractor.example'; }
	public function get_billing_phone() { return '614-555-0199'; }
	public function get_shipping_address_1() { return '100 Main St'; }
	public function get_shipping_city() { return 'Dublin'; }
	public function get_shipping_state() { return 'OH'; }
	public function get_shipping_postcode() { return '43017'; }
	public function get_billing_postcode() { return '43017'; }
	public function get_billing_address_1() { return '100 Main St'; }
	public function get_billing_city() { return 'Dublin'; }
	public function get_billing_state() { return 'OH'; }
}

require_once AXLEMILE_BDC_PLUGIN_DIR . 'includes/class-axlemile-settings.php';
require_once AXLEMILE_BDC_PLUGIN_DIR . 'includes/class-axlemile-calculator.php';
require_once AXLEMILE_BDC_PLUGIN_DIR . 'includes/class-axlemile-ajax.php';
require_once AXLEMILE_BDC_PLUGIN_DIR . 'includes/class-axlemile-droppin.php';
require_once AXLEMILE_BDC_PLUGIN_DIR . 'includes/class-axlemile-cloud.php';
require_once AXLEMILE_BDC_PLUGIN_DIR . 'includes/class-axlemile-woocommerce.php';
require_once AXLEMILE_BDC_PLUGIN_DIR . 'includes/class-axlemile-wc-shipping.php';

$passed = 0;
$failed = 0;

function wc_assert( $condition, $label ) {
	global $passed, $failed;
	if ( $condition ) {
		++$passed;
		echo "[PASS] {$label}\n";
	} else {
		++$failed;
		echo "[FAIL] {$label}\n";
	}
}

function wc_assert_near( $actual, $expected, $tol, $label ) {
	$diff = abs( (float) $actual - (float) $expected );
	wc_assert( $diff <= $tol, "{$label} (got {$actual}, expected {$expected})" );
}

// Seed default yard settings with Origin ZIP 43215 (NO Cloud Key yet).
$base_settings                = AxleMile_BDC_Settings::get_defaults();
$base_settings['origin_zip']  = '43215';
$base_settings['yard_name']   = 'Buckeye Stone Yard';
$axm_options[ AXLEMILE_BDC_OPTION_KEY ] = $base_settings;

$axm_post_meta[101] = array(
	AxleMile_BDC_WooCommerce::META_MATERIAL_ID => 'crushed-limestone-57',
);
$prod_limestone = new Mock_WC_Product( 101 );

// =========================================================================
// 0. Unentitled / No Cloud Key Gate (Zero Checkout Rates + Admin Notice)
// =========================================================================
$method_unkeyed = new AxleMile_BDC_WC_Shipping_Method( 6 );
$method_unkeyed->calculate_shipping(
	array(
		'destination' => array( 'country' => 'US', 'postcode' => '43017' ),
		'contents'    => array( array( 'data' => $prod_limestone, 'quantity' => 10 ) ),
	)
);
wc_assert( 0 === count( $method_unkeyed->rates ), 'Unconnected store adds ZERO WooCommerce checkout shipping rates (no unkeyed local fallback)' );
wc_assert( 0 === count( $axm_remote_post ), 'Unconnected store makes zero outbound /api/wp/rate HTTP calls' );
wc_assert( false === AxleMile_BDC_DropPin::is_droppin_active( $base_settings ), 'Drop-pin UI is gated off when no Cloud Key is connected' );

ob_start();
$method_unkeyed->admin_options();
$admin_notice_html = ob_get_clean();
wc_assert( false !== strpos( $admin_notice_html, 'https://www.axlemile.com/start' ) && false !== strpos( $admin_notice_html, '7-day staging test key' ), 'admin_options() renders Cloud Key notice directing merchant to axlemile.com/start (7-day staging test key)' );
wc_assert( false !== strpos( $admin_notice_html, 'https://www.axlemile.com/setup?utm_source=plugin' ) && false !== strpos( $admin_notice_html, 'https://buy.stripe.com/00wcN5f0K2cS7EjeT02sM0k' ), 'admin_options() renders Done-For-You Staging Install ($789) callout buttons' );
wc_assert( false === stripos( $admin_notice_html, '60-day' ) && false === strpos( $admin_notice_html, '$49/mo' ) && false === strpos( $admin_notice_html, '$99/mo' ), 'admin_options() contains zero stale 60-day or monthly pricing strings' );

// Verify Cloud entitlement status badges use v1.2.2 annual & staging key copy (zero 60-Day / $49/mo / $99/mo).
$badge_7d = AxleMile_BDC_Cloud::get_entitlement_status_badge(
	array_merge(
		$base_settings,
		array(
			'cloud_api_key'         => 'axm_live_stage7key12345678',
			'cloud_entitled'        => true,
			'cloud_plan'            => 'trial',
			'cloud_trial_ends_at'   => gmdate( 'c', time() + 6 * DAY_IN_SECONDS ),
			'cloud_trial_days_left' => 6,
		)
	)
);
wc_assert( false !== strpos( $badge_7d['label'], '7-Day Staging Key (' ) && false === stripos( $badge_7d['label'], '60-day' ), 'Trial badge <= 7 days renders 7-Day Staging Key label' );

$badge_long = AxleMile_BDC_Cloud::get_entitlement_status_badge(
	array_merge(
		$base_settings,
		array(
			'cloud_api_key'         => 'axm_live_stagelongkey12345',
			'cloud_entitled'        => true,
			'cloud_plan'            => 'trial',
			'cloud_trial_ends_at'   => gmdate( 'c', time() + 14 * DAY_IN_SECONDS ),
			'cloud_trial_days_left' => 14,
		)
	)
);
wc_assert( false !== strpos( $badge_long['label'], 'Staging Test Key (' ) && false === stripos( $badge_long['label'], '60-day' ), 'Trial badge > 7 days renders Staging Test Key label without 60-Day' );

$badge_starter = AxleMile_BDC_Cloud::get_entitlement_status_badge(
	array_merge(
		$base_settings,
		array(
			'cloud_api_key'  => 'axm_live_starterkey12345678',
			'cloud_entitled' => true,
			'cloud_plan'     => 'starter',
		)
	)
);
wc_assert( 'Active · Starter ($490/yr)' === $badge_starter['label'], 'Starter badge renders Active · Starter ($490/yr)' );

$badge_pro = AxleMile_BDC_Cloud::get_entitlement_status_badge(
	array_merge(
		$base_settings,
		array(
			'cloud_api_key'  => 'axm_live_prokey123456789012',
			'cloud_entitled' => true,
			'cloud_plan'     => 'pro',
		)
	)
);
wc_assert( 'Active · Pro ($990/yr)' === $badge_pro['label'], 'Pro badge renders Active · Pro ($990/yr)' );

$badge_agency = AxleMile_BDC_Cloud::get_entitlement_status_badge(
	array_merge(
		$base_settings,
		array(
			'cloud_api_key'  => 'axm_live_agencykey123456789',
			'cloud_entitled' => true,
			'cloud_plan'     => 'agency',
		)
	)
);
wc_assert( 'Active · Agency 5-Site ($990/yr)' === $badge_agency['label'], 'Agency badge renders Active · Agency 5-Site ($990/yr)' );

// Activate an entitled 7-day staging test Cloud Key for Checkout tests below.
$entitled_settings                          = $base_settings;
$entitled_settings['cloud_api_key']         = 'axm_live_testtrialkey12345678';
$entitled_settings['cloud_entitled']        = true;
$entitled_settings['cloud_plan']            = 'trial';
$entitled_settings['cloud_trial_ends_at']   = gmdate( 'c', time() + 7 * DAY_IN_SECONDS );
$entitled_settings['cloud_trial_days_left'] = 7;
$axm_options[ AXLEMILE_BDC_OPTION_KEY ]     = $entitled_settings;

// Mock /api/wp/rate server reflecting authoritative AxleMile Cloud responses.
$axm_mock_post_cb = function ( $url, $args ) {
	if ( AxleMile_BDC_Cloud::RATE_API_URL !== $url ) {
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => '{"ok":true}',
		);
	}
	$req = json_decode( $args['body'], true );
	$zip = isset( $req['destinationZip'] ) ? $req['destinationZip'] : '';

	if ( '90210' === $zip ) {
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode(
				array(
					'ok'                 => true,
					'eligible'           => false,
					'reasonIfIneligible' => 'Address is 2240.0 road miles away (yard limit is 75 mi).',
					'distanceMiles'      => 2240.0,
					'selected'           => null,
					'alternatives'       => array(),
				)
			),
		);
	}

	if ( (int) $req['distinctBulkMaterials'] >= 2 ) {
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode(
				array(
					'ok'             => true,
					'eligible'       => true,
					'distanceMiles'  => 14.2,
					'originYardName' => 'Buckeye Main Yard',
					'selected'       => array(
						'truckId'       => 'single-axle-dump',
						'truckName'     => 'Single-Axle Dump',
						'trips'         => 2,
						'distanceMiles' => 14.2,
						'perTripCents'  => 13180,
						'totalCents'    => 26360,
						'splitReason'   => 'material_separation',
					),
					'alternatives'   => array(),
				)
			),
		);
	}

	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode(
			array(
				'ok'             => true,
				'eligible'       => true,
				'distanceMiles'  => 14.2,
				'originYardName' => 'Buckeye Main Yard',
				'selected'       => array(
					'truckId'       => 'tandem-dump',
					'truckName'     => 'Tandem Dump',
					'trips'         => 1,
					'distanceMiles' => 14.2,
					'perTripCents'  => 17890,
					'totalCents'    => 17890,
					'splitReason'   => 'none',
				),
				'alternatives'   => array(
					array(
						'truckId'       => 'tri-axle-dump',
						'truckName'     => 'Tri-Axle Dump',
						'trips'         => 1,
						'distanceMiles' => 14.2,
						'perTripCents'  => 22600,
						'totalCents'    => 22600,
						'splitReason'   => 'none',
					),
					array(
						'truckId'       => 'single-axle-dump',
						'truckName'     => 'Single-Axle Dump',
						'trips'         => 2,
						'distanceMiles' => 14.2,
						'perTripCents'  => 13180,
						'totalCents'    => 26360,
						'splitReason'   => 'weight',
					),
				),
			)
		),
	);
};

// =========================================================================
// 1. WooCommerce Shipping Method: Single Material SKU (Cheapest Truck Mode)
// =========================================================================
$method = new AxleMile_BDC_WC_Shipping_Method( 7 );
$method->calculate_shipping(
	array(
		'destination' => array(
			'country'  => 'US',
			'postcode' => '43017-1234',
		),
		'contents'    => array(
			array(
				'data'     => $prod_limestone,
				'quantity' => 10, // 10 tons limestone @ 14.2 mi -> Tandem 1 trip = $178.90
			),
		),
	)
);

wc_assert( 1 === count( $method->rates ), 'Cheapest truck mode adds exactly 1 rate' );
wc_assert( 'axlemile_bulk_delivery:7:tandem-dump' === $method->rates[0]['id'], 'Rate ID includes instance ID and truck ID' );
wc_assert( 'Tandem Dump Delivery (14.2 mi, 1 trip)' === $method->rates[0]['label'], 'Rate label matches expected format (' . $method->rates[0]['label'] . ')' );
wc_assert_near( $method->rates[0]['cost'], 178.90, 0.01, 'Tandem 10t @ 14.2 mi rate is $178.90 (totalCents / 100.0)' );
wc_assert( 'Tandem Dump' === $method->rates[0]['meta_data']['Truck'], 'Rate meta_data contains Truck' );
wc_assert( '14.2 mi' === $method->rates[0]['meta_data']['Distance'], 'Rate meta_data contains Distance' );
wc_assert( '1' === $method->rates[0]['meta_data']['Trips'], 'Rate meta_data contains Trips' );
wc_assert( 'Single trip' === $method->rates[0]['meta_data']['Split Reason'], 'Rate meta_data contains Split Reason' );
wc_assert( 'Tandem Dump' === $method->rates[0]['meta_data']['_axlemile_truck'], 'Rate meta_data contains HPOS _axlemile_truck' );
wc_assert( '1' === $method->rates[0]['meta_data']['_axlemile_trips'], 'Rate meta_data contains HPOS _axlemile_trips' );
wc_assert( '14.2' === $method->rates[0]['meta_data']['_axlemile_distance_miles'], 'Rate meta_data contains HPOS _axlemile_distance_miles' );
wc_assert( false !== strpos( $method->rates[0]['meta_data']['Estimated Weight'], '10.00 tons' ), 'Rate meta_data contains Estimated Weight' );
wc_assert( false !== strpos( $method->rates[0]['meta_data']['Estimated Volume'], '7.41 cu yd' ), 'Rate meta_data contains Estimated Volume' );
wc_assert( 1 === count( $axm_remote_post ), 'First checkout calculation triggers exactly 1 POST to /api/wp/rate' );

// =========================================================================
// 2. Show All Eligible Trucks Mode (Hits 5-Minute Transient Cache!)
// =========================================================================
$method_all                  = new AxleMile_BDC_WC_Shipping_Method( 8 );
$method_all->show_all_trucks = 'yes';
$method_all->calculate_shipping(
	array(
		'destination' => array( 'country' => 'US', 'postcode' => '43017' ),
		'contents'    => array(
			array( 'data' => $prod_limestone, 'quantity' => 10 ),
		),
	)
);
wc_assert( 1 === count( $axm_remote_post ), 'Identical load & ZIP hits 5-minute axm_wc_rate_* transient cache (0 new HTTP calls)' );
wc_assert( 3 === count( $method_all->rates ), 'Show-all-trucks mode exposes all 3 eligible fleet trucks (selected + alternatives)' );
wc_assert( 'Tandem Dump' === $method_all->rates[0]['meta_data']['Truck'], 'Cheapest truck (Tandem $178.90) is listed first' );
wc_assert( 'Tri-Axle Dump' === $method_all->rates[1]['meta_data']['Truck'], 'Tri-Axle ($226.00) is listed second' );
wc_assert( 'Single-Axle Dump' === $method_all->rates[2]['meta_data']['Truck'], 'Single-Axle (2 trips, $263.60) is listed third' );
wc_assert( '2' === $method_all->rates[2]['meta_data']['Trips'], 'Single-Axle splits 10t into 2 trips' );

// =========================================================================
// 3. Multi-Material Cart Split (Limestone + Hardwood Mulch = Separate Beds!)
// =========================================================================
$axm_post_meta[102] = array(
	AxleMile_BDC_WooCommerce::META_MATERIAL_ID => 'hardwood-bark-mulch',
);
$prod_mulch = new Mock_WC_Product( 102 );

$method_multi = new AxleMile_BDC_WC_Shipping_Method( 9 );
$method_multi->calculate_shipping(
	array(
		'destination' => array( 'country' => 'US', 'postcode' => '43017' ),
		'contents'    => array(
			array( 'data' => $prod_limestone, 'quantity' => 3 ), // 3 tons = 2.22 cu yd
			array( 'data' => $prod_mulch, 'quantity' => 3 ),     // 3 cu yd = 1.20 tons
		),
	)
);
wc_assert( 1 === count( $method_multi->rates ), 'Multi-material cart produces rate' );
wc_assert( '2' === $method_multi->rates[0]['meta_data']['Trips'], 'Multi-material cart enforces >= 2 trips for 2 distinct bulk materials' );
wc_assert( false !== strpos( $method_multi->rates[0]['meta_data']['Split Reason'], '2 distinct materials' ), 'Split Reason explains distinct material separation' );
wc_assert_near( $method_multi->rates[0]['cost'], 263.60, 0.01, 'Multi-material cart picks cheapest 2-trip truck (Single-Axle $263.60)' );

// Same SKU across two variations should NOT falsely split into 2 materials.
$prod_limestone_var_a = new Mock_WC_Product( 201, '', 101 );
$prod_limestone_var_b = new Mock_WC_Product( 202, '', 101 );
$load_same_sku        = AxleMile_BDC_WC_Shipping_Method::aggregate_package_load(
	array(
		'contents' => array(
			array( 'data' => $prod_limestone_var_a, 'quantity' => 2 ),
			array( 'data' => $prod_limestone_var_b, 'quantity' => 3 ),
		),
	),
	$base_settings
);
wc_assert( 1 === $load_same_sku['distinct_materials'], 'Two variations of same linked SKU stay 1 distinct material' );
wc_assert_near( $load_same_sku['weight_tons'], 5.0, 0.01, 'Variation parent fallback aggregates 5 tons cleanly' );

// =========================================================================
// 4. Per-Product Checkout Unit & Qty-Per-Item Override (0.5 cu yd scoops)
// =========================================================================
$axm_post_meta[103] = array(
	AxleMile_BDC_WooCommerce::META_MATERIAL_ID     => 'screened-topsoil',
	AxleMile_BDC_WooCommerce::META_WC_UNIT         => 'cu_yd',
	AxleMile_BDC_WooCommerce::META_WC_QTY_PER_ITEM => '0.5',
);
$prod_half_yard = new Mock_WC_Product( 103 );
$load_scoops    = AxleMile_BDC_WC_Shipping_Method::aggregate_package_load(
	array(
		'contents' => array(
			array( 'data' => $prod_half_yard, 'quantity' => 8 ), // 8 x 0.5 = 4 cu yd @ 2200 lb/yd = 4.4 tons
		),
	),
	$base_settings
);
wc_assert_near( $load_scoops['cubic_yards'], 4.0, 0.01, 'Half-yard scoop product x 8 = 4.00 cu yd' );
wc_assert_near( $load_scoops['weight_tons'], 4.4, 0.01, 'Half-yard topsoil x 8 = 4.40 tons' );

// =========================================================================
// 5. Fallback Mode vs require_bulk_product Filter
// =========================================================================
$prod_generic = new Mock_WC_Product( 999, '2000' ); // 2000 lbs unconfigured product
$load_fallback = AxleMile_BDC_WC_Shipping_Method::aggregate_package_load(
	array( 'contents' => array( array( 'data' => $prod_generic, 'quantity' => 5 ) ) ),
	$base_settings,
	2700.0,
	false
);
wc_assert( true === $load_fallback['eligible'], 'Unconfigured weighted product quotes in fallback mode' );
wc_assert_near( $load_fallback['weight_tons'], 5.0, 0.01, 'Fallback uses WC weight (5 x 2000 lbs = 5 tons)' );

$load_strict = AxleMile_BDC_WC_Shipping_Method::aggregate_package_load(
	array( 'contents' => array( array( 'data' => $prod_generic, 'quantity' => 5 ) ) ),
	$base_settings,
	2700.0,
	true
);
wc_assert( false === $load_strict['eligible'], 'require_bulk_product=yes skips unconfigured generic carts' );

// =========================================================================
// 6. Out-of-Radius, Non-US Country, and HTTP 402 Trial Expired Handling
// =========================================================================
$method_far = new AxleMile_BDC_WC_Shipping_Method( 10 );
$method_far->calculate_shipping(
	array(
		'destination' => array( 'country' => 'US', 'postcode' => '90210' ),
		'contents'    => array( array( 'data' => $prod_limestone, 'quantity' => 5 ) ),
	)
);
wc_assert( 0 === count( $method_far->rates ), 'Out-of-radius ZIP (eligible=false) adds zero shipping rates cleanly' );

$method_ca = new AxleMile_BDC_WC_Shipping_Method( 11 );
$method_ca->calculate_shipping(
	array(
		'destination' => array( 'country' => 'CA', 'postcode' => 'M5V 2T6' ),
		'contents'    => array( array( 'data' => $prod_limestone, 'quantity' => 5 ) ),
	)
);
wc_assert( 0 === count( $method_ca->rates ), 'Non-US destination adds zero rates cleanly' );

// Simulate HTTP 402 trial_expired from /api/wp/rate on uncached ZIP 43081.
$axm_mock_post_cb = function ( $url, $args ) {
	if ( AxleMile_BDC_Cloud::RATE_API_URL === $url ) {
		return array(
			'response' => array( 'code' => 402 ),
			'body'     => json_encode(
				array(
					'ok'         => false,
					'code'       => 'trial_expired',
					'error'      => 'Your 7-day AxleMile staging key has ended.',
					'billingUrl' => 'https://www.axlemile.com/app',
				)
			),
		);
	}
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => '{"ok":true}',
	);
};

$method_expired = new AxleMile_BDC_WC_Shipping_Method( 12 );
$method_expired->calculate_shipping(
	array(
		'destination' => array( 'country' => 'US', 'postcode' => '43081' ),
		'contents'    => array( array( 'data' => $prod_limestone, 'quantity' => 6 ) ),
	)
);
$after_402 = AxleMile_BDC_Settings::get_settings();
wc_assert( 0 === count( $method_expired->rates ), 'HTTP 402 trial_expired adds ZERO checkout rates (no local fallback)' );
wc_assert( false === $after_402['cloud_entitled'], 'HTTP 402 updates saved cloud_entitled = false' );
wc_assert( 'expired' === $after_402['cloud_plan'], 'HTTP 402 updates saved cloud_plan = expired' );
wc_assert( false === AxleMile_BDC_DropPin::is_droppin_active( $after_402 ), 'Expired trial gates drop-pin UI off' );
$axm_mock_post_cb = null;

// =========================================================================
// 7. Click-to-Drop Dump-Pin Validation, HPOS CRUD Save, Admin & Email Output
// =========================================================================
$valid_pin = AxleMile_BDC_DropPin::validate_coordinates( '40.0992123', '-83.1141987' );
wc_assert( is_array( $valid_pin ) && 40.099212 === $valid_pin['lat'] && -83.114199 === $valid_pin['lng'], 'Validates and rounds coordinates to 6 decimals' );
wc_assert( null === AxleMile_BDC_DropPin::validate_coordinates( '91.5', '-83.0' ), 'Rejects latitude > 90' );
wc_assert( null === AxleMile_BDC_DropPin::validate_coordinates( '40.0', '-181.0' ), 'Rejects longitude < -180' );
wc_assert( null === AxleMile_BDC_DropPin::validate_coordinates( '<script>', '-83.0' ), 'Rejects non-numeric XSS latitude' );

$parsed_pair = AxleMile_BDC_DropPin::parse_coords_string( '40.0992, -83.1141' );
wc_assert( is_array( $parsed_pair ) && 40.0992 === $parsed_pair['lat'] && -83.1141 === $parsed_pair['lng'], 'Parses comma-separated coordinate pair' );
wc_assert( 'https://www.google.com/maps?q=40.099200,-83.114100' === AxleMile_BDC_DropPin::build_google_maps_url( 40.0992, -83.1141 ), 'Builds exact Google Maps drop-pin URL' );

// Classic checkout HPOS meta save
$ship_item = new Mock_WC_Shipping_Item(
	'axlemile_bulk_delivery',
	'Tandem Dump Delivery (14.2 mi, 1 trip)',
	array(
		'Truck'        => 'Tandem Dump',
		'Distance'     => '14.2 mi',
		'Trips'        => '1',
		'Split Reason' => 'Single trip',
	)
);
$order = new Mock_WC_Order(
	501,
	array( $ship_item ),
	array( new Mock_WC_Order_Item( '#57 Crushed Limestone', 10, 480.00, 101 ) )
);

$_POST = array(
	'axlemile_wc_droppin_nonce' => 'valid_axlemile_wc_droppin_save',
	'axlemile_drop_lat'         => '40.099200',
	'axlemile_drop_lng'         => '-83.114100',
	'axlemile_drop_notes'       => 'Right side of driveway <script>alert(1)</script> past mailbox',
);
AxleMile_BDC_DropPin::save_classic_checkout_meta( $order );
$_POST = array();

wc_assert( '40.099200' === $order->get_meta( AxleMile_BDC_DropPin::META_DROP_LAT, true ), 'Classic checkout saves drop_lat via HPOS order CRUD' );
wc_assert( '-83.114100' === $order->get_meta( AxleMile_BDC_DropPin::META_DROP_LNG, true ), 'Classic checkout saves drop_lng via HPOS order CRUD' );
wc_assert( false === strpos( $order->get_meta( AxleMile_BDC_DropPin::META_DROP_NOTES, true ), '<script>' ), 'Drop notes strip script tags on save' );
wc_assert( false !== strpos( $order->get_meta( AxleMile_BDC_DropPin::META_TRUCK_SUMMARY, true ), 'Tandem Dump (1 trip, 14.2 mi)' ), 'Saves structured truck summary onto HPOS order' );

// Checkout Blocks Store API sync (woocommerce_store_api_checkout_order_processed fallback)
$blocks_order = new Mock_WC_Order( 502, array( $ship_item ) );
$blocks_order->update_meta_data( '_wc_other/axlemile/drop-notes', 'Dump near back barn' );
$blocks_order->update_meta_data( '_wc_other/axlemile/drop-coords', '40.1055, -83.1205' );
AxleMile_BDC_DropPin::sync_blocks_checkout_meta( $blocks_order );
wc_assert( '40.105500' === $blocks_order->get_meta( AxleMile_BDC_DropPin::META_DROP_LAT, true ), 'Blocks sync extracts canonical _axlemile_drop_lat' );
wc_assert( '-83.120500' === $blocks_order->get_meta( AxleMile_BDC_DropPin::META_DROP_LNG, true ), 'Blocks sync extracts canonical _axlemile_drop_lng' );
wc_assert( 'https://www.google.com/maps?q=40.105500,-83.120500' === $blocks_order->get_meta( AxleMile_BDC_DropPin::META_DROP_MAPS_URL, true ), 'Blocks sync stores Google Maps driver link in _axlemile_drop_maps_url' );
wc_assert( 'Dump near back barn' === $blocks_order->get_meta( AxleMile_BDC_DropPin::META_DROP_NOTES, true ), 'Blocks sync extracts canonical _axlemile_drop_notes' );
wc_assert( $blocks_order->saved_count >= 1, 'Blocks sync persists changes via $order->save()' );

// Checkout Blocks Store API direct request hook (woocommerce_store_api_checkout_update_order_from_request) - zero duplicate saves
$store_api_order = new Mock_WC_Order( 504, array( $ship_item ) );
$mock_rest_req   = new class() {
	private $params = array(
		'additional_fields' => array(
			'axlemile/drop-coords' => '40.099212, -83.114199',
			'axlemile/drop-notes'  => 'Dump on gravel apron <script>alert(1)</script> by red barn',
		),
	);
	public function get_param( $key ) {
		return isset( $this->params[ $key ] ) ? $this->params[ $key ] : null;
	}
};
AxleMile_BDC_DropPin::update_order_from_store_api_request( $store_api_order, $mock_rest_req );
wc_assert( '40.099212' === $store_api_order->get_meta( AxleMile_BDC_DropPin::META_DROP_LAT, true ), 'Store API update_order_from_request writes _axlemile_drop_lat to HPOS meta' );
wc_assert( '-83.114199' === $store_api_order->get_meta( AxleMile_BDC_DropPin::META_DROP_LNG, true ), 'Store API update_order_from_request writes _axlemile_drop_lng to HPOS meta' );
wc_assert( 'https://www.google.com/maps?q=40.099212,-83.114199' === $store_api_order->get_meta( AxleMile_BDC_DropPin::META_DROP_MAPS_URL, true ), 'Store API update_order_from_request writes Google Maps driver link to HPOS meta' );
wc_assert( false === strpos( $store_api_order->get_meta( AxleMile_BDC_DropPin::META_DROP_NOTES, true ), '<script>' ) && false !== strpos( $store_api_order->get_meta( AxleMile_BDC_DropPin::META_DROP_NOTES, true ), 'gravel apron' ), 'Store API update_order_from_request sanitizes _axlemile_drop_notes' );
wc_assert( 0 === $store_api_order->saved_count, 'Store API update_order_from_request avoids premature $order->save()' );
AxleMile_BDC_DropPin::sync_blocks_checkout_meta( $store_api_order );
wc_assert( 0 === $store_api_order->saved_count, 'Subsequent sync_blocks_checkout_meta skips duplicate $order->save() when meta is already persisted' );

// Checkout Blocks woocommerce_set_additional_field_value hook
$field_hook_order = new Mock_WC_Order( 505, array( $ship_item ) );
AxleMile_BDC_DropPin::handle_set_additional_field_value( 'axlemile/drop-coords', '40.1122, -83.1333', 'other', $field_hook_order );
AxleMile_BDC_DropPin::handle_set_additional_field_value( 'axlemile/drop-notes', 'Left of mailbox', 'other', $field_hook_order );
wc_assert( '40.112200' === $field_hook_order->get_meta( AxleMile_BDC_DropPin::META_DROP_LAT, true ), 'woocommerce_set_additional_field_value writes _axlemile_drop_lat' );
wc_assert( '-83.133300' === $field_hook_order->get_meta( AxleMile_BDC_DropPin::META_DROP_LNG, true ), 'woocommerce_set_additional_field_value writes _axlemile_drop_lng' );
wc_assert( 'https://www.google.com/maps?q=40.112200,-83.133300' === $field_hook_order->get_meta( AxleMile_BDC_DropPin::META_DROP_MAPS_URL, true ), 'woocommerce_set_additional_field_value writes _axlemile_drop_maps_url' );
wc_assert( 'Left of mailbox' === $field_hook_order->get_meta( AxleMile_BDC_DropPin::META_DROP_NOTES, true ), 'woocommerce_set_additional_field_value writes _axlemile_drop_notes' );
wc_assert( 0 === $field_hook_order->saved_count, 'woocommerce_set_additional_field_value avoids extra $order->save()' );

// Fallback dispatch read when order only has _wc_other/* Blocks meta (pre-sync)
$blocks_presync_order = new Mock_WC_Order( 503, array( $ship_item ) );
$blocks_presync_order->update_meta_data( '_wc_other/axlemile/drop-notes', 'Left gravel apron' );
$blocks_presync_order->update_meta_data( '_wc_other/axlemile/drop-coords', '40.1095, -83.1141' );
$blocks_presync_dispatch = AxleMile_BDC_DropPin::get_order_dispatch_data( $blocks_presync_order );
wc_assert( '40.109500' === $blocks_presync_dispatch['drop_lat'] && '-83.114100' === $blocks_presync_dispatch['drop_lng'], 'get_order_dispatch_data falls back to _wc_other/axlemile/drop-coords when canonical meta is absent' );
wc_assert( 'Left gravel apron' === $blocks_presync_dispatch['drop_notes'], 'get_order_dispatch_data falls back to _wc_other/axlemile/drop-notes when canonical meta is absent' );

// Checkout Blocks asset enqueuing (has_block fallback + localized i18n keys)
$axm_options[ AXLEMILE_BDC_OPTION_KEY ] = $entitled_settings;
$axm_enqueued_styles    = array();
$axm_enqueued_scripts   = array();
$axm_localized_scripts  = array();
$axm_is_checkout        = false;
$axm_has_checkout_block = true;
$axm_is_order_received  = false;
AxleMile_BDC_DropPin::maybe_enqueue_checkout_assets();
wc_assert( in_array( 'axlemile-leaflet', $axm_enqueued_scripts, true ) && in_array( 'axlemile-droppin', $axm_enqueued_scripts, true ), 'maybe_enqueue_checkout_assets enqueues axlemile-leaflet and axlemile-droppin when has_block(woocommerce/checkout) is true' );
wc_assert( in_array( 'axlemile-leaflet', $axm_enqueued_styles, true ) && in_array( 'axlemile-droppin', $axm_enqueued_styles, true ), 'maybe_enqueue_checkout_assets enqueues leaflet and droppin stylesheets' );
$droppin_i18n = isset( $axm_localized_scripts['axlemile-droppin']['axlemileDropPinConfig']['i18n'] ) ? $axm_localized_scripts['axlemile-droppin']['axlemileDropPinConfig']['i18n'] : array();
wc_assert(
	! empty( $droppin_i18n['blocksTitle'] )
	&& ! empty( $droppin_i18n['blocksDesc'] )
	&& ! empty( $droppin_i18n['clearPin'] )
	&& ! empty( $droppin_i18n['mapAriaLabel'] ),
	'axlemileDropPinConfig.i18n includes blocksTitle, blocksDesc, clearPin, and mapAriaLabel'
);
$axm_enqueued_scripts  = array();
$axm_is_checkout       = true;
$axm_is_order_received = true;
AxleMile_BDC_DropPin::maybe_enqueue_checkout_assets();
wc_assert( empty( $axm_enqueued_scripts ), 'maybe_enqueue_checkout_assets skips order-received thank-you page' );
$axm_is_checkout        = false;
$axm_has_checkout_block = false;
$axm_is_order_received  = false;

// Admin Order Screen & Email render checks
ob_start();
AxleMile_BDC_DropPin::render_admin_order_dispatch_box( $order );
$admin_html = ob_get_clean();
wc_assert( false !== strpos( $admin_html, 'AxleMile Dump-Pin &amp; Truck Dispatch' ), 'Admin order box renders heading' );
wc_assert( false !== strpos( $admin_html, 'https://www.google.com/maps?q=40.099200,-83.114100' ), 'Admin order box renders Google Maps link' );
wc_assert( false === strpos( $admin_html, '<script>' ), 'Admin order box escapes XSS cleanly' );

ob_start();
AxleMile_BDC_DropPin::render_email_dispatch_box( $order, true, true, null );
$plain_email = ob_get_clean();
wc_assert( false !== strpos( $plain_email, 'https://www.google.com/maps?q=40.099200,-83.114100' ), 'Plain text dispatch email includes Google Maps pin link' );

// =========================================================================
// 8. AxleMile Cloud Connect: Masking, Config Parse, Settings Preservation, Idempotent Push
// =========================================================================
wc_assert( 'axm_live_****9f8e' === AxleMile_BDC_Cloud::mask_api_key( 'axm_live_1234567890abcdef9f8e' ), 'Masks axm_live_ API keys cleanly' );

$parsed_cfg = AxleMile_BDC_Cloud::parse_config_response(
	array(
		'yardName'      => 'Granite Ridge Supply',
		'storeSlug'     => 'granite-ridge-supply',
		'planTier'      => 'pro',
		'planStatus'    => 'active',
		'originZip'     => '43215',
		'yardPhone'     => '(614) 555-0148',
		'dispatchEmail' => 'dispatch@graniteridge.example',
		'accentHex'     => '#1447E6',
		'materials'     => array(
			array(
				'skuId'      => 'river-rock',
				'name'       => 'River Rock',
				'lbsPerYard' => 2600,
				'unitPrice'  => 68,
				'priceUnit'  => 'cu_yd',
			),
		),
	)
);
wc_assert( ! is_wp_error( $parsed_cfg ), 'Cloud config parser handles camelCase API response' );
wc_assert( 'https://www.axlemile.com/q/granite-ridge-supply' === $parsed_cfg['hosted_url'], 'Derives hosted /q/[slug] URL when omitted' );
wc_assert( 'pro' === $parsed_cfg['plan_tier'], 'Normalizes plan tier to pro' );
wc_assert( 1 === count( $parsed_cfg['materials'] ) && 'river-rock' === $parsed_cfg['materials'][0]['id'], 'Normalizes synced materials into plugin schema' );

// Settings form save MUST preserve saved Cloud credentials & entitlement metadata!
$connected_settings                          = $base_settings;
$connected_settings['cloud_api_key']         = 'axm_live_supersecretkey9999';
$connected_settings['cloud_store_slug']      = 'granite-ridge-supply';
$connected_settings['cloud_hosted_url']      = 'https://www.axlemile.com/q/granite-ridge-supply';
$connected_settings['cloud_plan_tier']       = 'starter';
$connected_settings['cloud_entitled']        = true;
$connected_settings['cloud_plan']            = 'trial';
$connected_settings['cloud_trial_ends_at']   = gmdate( 'c', time() + 30 * DAY_IN_SECONDS );
$connected_settings['cloud_trial_days_left'] = 30;
$connected_settings['cloud_push_tickets']    = true;
$axm_options[ AXLEMILE_BDC_OPTION_KEY ]      = $connected_settings;

$after_form_save = AxleMile_BDC_Settings::sanitize_settings(
	array(
		'yard_name'           => 'Buckeye Stone Yard',
		'origin_zip'          => '43215',
		'dispatch_email'      => 'dispatch@buckeye.example',
		'accent_color'        => '#1447E6',
		'droppin_enabled'     => '1',
		'wc_shipping_enabled' => '1',
		'cloud_push_tickets'  => '1',
		'materials'           => $base_settings['materials'],
		'fleet'               => $base_settings['fleet'],
	)
);
wc_assert( 'axm_live_supersecretkey9999' === $after_form_save['cloud_api_key'], 'Normal settings form submit preserves saved cloud_api_key' );
wc_assert( 'starter' === $after_form_save['cloud_plan_tier'], 'Normal settings form submit preserves cloud_plan_tier' );
wc_assert( true === $after_form_save['cloud_entitled'], 'Normal settings form submit preserves cloud_entitled' );
wc_assert( 'trial' === $after_form_save['cloud_plan'] && 30 === $after_form_save['cloud_trial_days_left'], 'Normal settings form submit preserves cloud_plan and cloud_trial_days_left' );
wc_assert( true === $after_form_save['cloud_push_tickets'], 'Preserves cloud_push_tickets toggle when connected' );

// WooCommerce order push idempotency test (HPOS _axlemile_cloud_synced guard)
$axm_remote_post = array();
$first_push      = AxleMile_BDC_Cloud::maybe_push_wc_order( $order );
$second_push     = AxleMile_BDC_Cloud::maybe_push_wc_order( $order );

wc_assert( true === $first_push, 'First WooCommerce order push dispatches ticket payload to AxleMile Cloud' );
wc_assert( false === $second_push, 'Second call for same order is blocked by HPOS _axlemile_cloud_synced guard' );
wc_assert( 1 === count( $axm_remote_post ), 'Exactly 1 non-blocking HTTP POST was fired to /api/wp/ticket' );
wc_assert( false === $axm_remote_post[0]['args']['blocking'], 'Cloud ticket push uses blocking => false' );
wc_assert( 5 === $axm_remote_post[0]['args']['timeout'], 'Cloud ticket push uses timeout => 5' );
$pushed_body = json_decode( $axm_remote_post[0]['args']['body'], true );
wc_assert( 'woocommerce_order' === $pushed_body['source'] && 40.0992 === (float) $pushed_body['dropLat'], 'Pushed order ticket contains source and validated drop-pin lat/lng' );

echo "\nSUMMARY: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
