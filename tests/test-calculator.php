<?php
/**
 * Standalone PHP unit tests and WordPress.org compliance static audit
 * for AxleMile Bulk Delivery Calculator.
 *
 * Run with: php tests/test-calculator.php
 *
 * @package AxleMile_Bulk_Delivery_Calculator
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'AXLEMILE_BDC_VERSION' ) ) {
	define( 'AXLEMILE_BDC_VERSION', '1.0.0' );
}
if ( ! defined( 'AXLEMILE_BDC_OPTION_KEY' ) ) {
	define( 'AXLEMILE_BDC_OPTION_KEY', 'axlemile_bdc_settings' );
}
if ( ! defined( 'AXLEMILE_BDC_PLUGIN_URL' ) ) {
	define( 'AXLEMILE_BDC_PLUGIN_URL', 'https://example.com/wp-content/plugins/axlemile-bulk-delivery-calculator/' );
}

// Minimal WordPress function shims for standalone execution.
$GLOBALS['axlemile_test_options']    = array( 'admin_email' => 'dispatch@yardexample.com' );
$GLOBALS['axlemile_test_transients'] = array();
$GLOBALS['axlemile_test_post_meta']  = array();
$GLOBALS['axlemile_test_terms']      = array();
$GLOBALS['axlemile_test_errors']     = array();

function get_bloginfo( $show = '' ) {
	return 'name' === $show ? 'Buckeye Aggregate Supply' : '';
}
function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['axlemile_test_options'] ) ? $GLOBALS['axlemile_test_options'][ $key ] : $default;
}
function get_transient( $key ) {
	return array_key_exists( $key, $GLOBALS['axlemile_test_transients'] ) ? $GLOBALS['axlemile_test_transients'][ $key ] : false;
}
function set_transient( $key, $val, $ttl = 0 ) {
	$GLOBALS['axlemile_test_transients'][ $key ] = $val;
	return true;
}
function get_post_meta( $post_id, $key, $single = false ) {
	if ( isset( $GLOBALS['axlemile_test_post_meta'][ $post_id ][ $key ] ) ) {
		return $GLOBALS['axlemile_test_post_meta'][ $post_id ][ $key ];
	}
	return $single ? '' : array();
}
function has_term( $terms, $taxonomy, $post_id ) {
	$assigned = isset( $GLOBALS['axlemile_test_terms'][ $post_id ] ) ? $GLOBALS['axlemile_test_terms'][ $post_id ] : array();
	foreach ( (array) $terms as $term ) {
		if ( in_array( $term, $assigned, true ) ) {
			return true;
		}
	}
	return false;
}
function wp_parse_args( $args, $defaults = array() ) {
	return array_merge( $defaults, (array) $args );
}
function sanitize_text_field( $str ) {
	return trim( preg_replace( '/[\r\n\t]+/', ' ', strip_tags( (string) $str ) ) );
}
function sanitize_textarea_field( $str ) {
	return trim( strip_tags( (string) $str ) );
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
	return (bool) filter_var( (string) $email, FILTER_VALIDATE_EMAIL );
}
function sanitize_hex_color( $color ) {
	if ( preg_match( '/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', (string) $color ) ) {
		return $color;
	}
	return '';
}
function add_settings_error( $setting, $code, $message, $type = 'error' ) {
	$GLOBALS['axlemile_test_errors'][] = array( $setting, $code, $message, $type );
}
function __( $text, $domain = 'default' ) {
	return $text;
}
function wp_hash( $data ) {
	return hash_hmac( 'sha256', (string) $data, 'test-secret-salt' );
}

$plugin_dir = dirname( __DIR__ ) . '/axlemile-bulk-delivery-calculator';

require_once $plugin_dir . '/includes/class-axlemile-settings.php';
require_once $plugin_dir . '/includes/class-axlemile-calculator.php';
require_once $plugin_dir . '/includes/class-axlemile-ajax.php';
require_once $plugin_dir . '/includes/class-axlemile-woocommerce.php';

$passed = 0;
$failed = 0;

function axm_assert( $condition, $message ) {
	global $passed, $failed;
	if ( $condition ) {
		++$passed;
		echo "[PASS] {$message}\n";
	} else {
		++$failed;
		echo "[FAIL] {$message}\n";
	}
}

function axm_assert_close( $actual, $expected, $message, $delta = 0.01 ) {
	axm_assert( abs( (float) $actual - (float) $expected ) <= $delta, "{$message} (expected {$expected}, got {$actual})" );
}

echo "=== 1. Unit & Multi-Truck Engine Tests ===\n";

$settings = AxleMile_BDC_Settings::get_defaults();
$settings['origin_zip'] = '43215';
$settings['yard_phone'] = '(614) 555-0192';

// Test default opt-in powered-by is strictly false.
axm_assert( false === $settings['show_powered_by'], 'show_powered_by defaults to false (WP.org Guideline #10)' );
axm_assert( 6 === count( $settings['materials'] ), 'Default materials include 6 bulk SKUs' );
axm_assert( 3 === count( $settings['fleet'] ), 'Default fleet includes 3 dump trucks' );

// Test floating-point epsilon ceiling safety.
axm_assert( 2 === AxleMile_BDC_Calculator::ceil_safe( 16.0, 8.0 ), 'ceil_safe exact multiple 16/8 === 2' );
axm_assert( 2 === AxleMile_BDC_Calculator::ceil_safe( 16.000000000000004, 8.0 ), 'ceil_safe IEEE-754 jitter 16.000000000000004/8 === 2' );
axm_assert( 3 === AxleMile_BDC_Calculator::ceil_safe( 16.01, 8.0 ), 'ceil_safe real overshoot 16.01/8 === 3' );

// Test cu_yd <-> ton density conversion.
$limestone = AxleMile_BDC_Calculator::find_material( $settings['materials'], 'crushed-limestone-57' );
$conv_ton  = AxleMile_BDC_Calculator::convert_quantity( $limestone, 10, 'ton' );
axm_assert_close( $conv_ton['weight_tons'], 10.0, 'Limestone 10 tons -> 10.0 tons' );
axm_assert_close( $conv_ton['cubic_yards'], 7.41, 'Limestone 10 tons at 2700 lb/yd -> 7.41 cu yd' );

$conv_yd = AxleMile_BDC_Calculator::convert_quantity( $limestone, 10, 'cu_yd' );
axm_assert_close( $conv_yd['weight_tons'], 13.5, 'Limestone 10 cu yd at 2700 lb/yd -> 13.5 tons' );

$mulch     = AxleMile_BDC_Calculator::find_material( $settings['materials'], 'hardwood-bark-mulch' );
$conv_mul  = AxleMile_BDC_Calculator::convert_quantity( $mulch, 12, 'cu_yd' );
axm_assert_close( $conv_mul['weight_tons'], 4.8, 'Mulch 12 cu yd at 800 lb/yd -> 4.8 tons' );

$firewood  = AxleMile_BDC_Calculator::find_material( $settings['materials'], 'seasoned-firewood' );
$conv_cord = AxleMile_BDC_Calculator::convert_quantity( $firewood, 2, 'ton' );
axm_assert( 'cord' === $conv_cord['input_unit'], 'Firewood forces cord unit' );
axm_assert_close( $conv_cord['weight_tons'], 3.5, 'Firewood 2 cords at 3500 lb/cord -> 3.5 tons' );
axm_assert_close( $conv_cord['cubic_yards'], 9.48, 'Firewood 2 cords -> 9.48 cu yd (2 * 128/27)' );

// Test L x W x Depth coverage helper.
$cov = AxleMile_BDC_Calculator::calculate_coverage( 40, 12, 4, 2700 );
axm_assert_close( $cov['cubic_feet'], 160.0, 'Coverage 40x12x4in -> 160 cu ft' );
axm_assert_close( $cov['cubic_yards'], 5.93, 'Coverage 40x12x4in -> 5.93 cu yd' );
axm_assert_close( $cov['weight_tons'], 8.0, 'Coverage 40x12x4in stone -> 8.00 tons' );

// Test volume-bound mulch load: 12 cu yd mulch at 10 miles.
$q_mulch = AxleMile_BDC_Calculator::calculate_quote( $settings, 'hardwood-bark-mulch', 12, 'cu_yd', 10.0 );
axm_assert( true === $q_mulch['ok'], 'Mulch 12 yd quote succeeds' );
axm_assert( 'tandem-dump' === $q_mulch['recommended']['truck_id'], 'Volume-bound 12 yd mulch picks Tandem Dump (1 trip $160 vs Single-Axle 2 trips $230)' );
axm_assert( 1 === $q_mulch['recommended']['trips'], 'Tandem Dump hauls 12 yd mulch in 1 trip' );
axm_assert_close( $q_mulch['recommended']['delivery_cost'], 160.0, 'Tandem 10 mi delivery cost = $160.00' );
axm_assert_close( $q_mulch['material_cost'], 456.0, '12 yd mulch @ $38/yd = $456.00' );
axm_assert_close( $q_mulch['recommended']['total_cost'], 616.0, 'Grand total = $616.00' );
axm_assert_close( $q_mulch['savings_vs_next'], 45.0, 'Tandem saves $45.00 vs Tri-Axle ($205)' );

$single_opt = null;
foreach ( $q_mulch['fleet_options'] as $opt ) {
	if ( 'single-axle-dump' === $opt['truck_id'] ) {
		$single_opt = $opt;
	}
}
axm_assert( null !== $single_opt && 2 === $single_opt['trips'] && 'volume' === $single_opt['binding_limit'], 'Single-Axle requires 2 trips bound by volume on 12 yd mulch' );
axm_assert_close( $single_opt['delivery_cost'], 230.0, 'Single-Axle 2 trips at 10 mi = $230.00' );

// Test weight-bound heavy stone load: 20 tons limestone at 15 miles.
$q_stone = AxleMile_BDC_Calculator::calculate_quote( $settings, 'crushed-limestone-57', 20, 'ton', 15.0 );
axm_assert( 'tri-axle-dump' === $q_stone['recommended']['truck_id'], 'Heavy 20t stone picks Tri-Axle (1 trip $230 vs Tandem 2 trips $365)' );
axm_assert( 1 === $q_stone['recommended']['trips'], 'Tri-Axle hauls 20t stone in 1 trip' );
axm_assert( 'weight' === $q_stone['recommended']['binding_limit'], 'Tri-Axle 20t stone is weight-bound' );
axm_assert_close( $q_stone['recommended']['delivery_cost'], 230.0, 'Tri-Axle 15 mi delivery = $230.00' );
axm_assert_close( $q_stone['material_cost'], 960.0, '20t limestone @ $48/ton = $960.00' );
axm_assert_close( $q_stone['recommended']['total_cost'], 1190.0, '20t limestone grand total = $1190.00' );

// Test multi-trip split across entire fleet: 35 tons limestone at 10 miles.
$q_split = AxleMile_BDC_Calculator::calculate_quote( $settings, 'crushed-limestone-57', 35, 'ton', 10.0 );
axm_assert( 'tri-axle-dump' === $q_split['recommended']['truck_id'], '35t stone picks Tri-Axle 2 trips ($410) over Tandem 3 trips ($480)' );
axm_assert( 2 === $q_split['recommended']['trips'], '35t stone splits into 2 Tri-Axle trips' );
axm_assert_close( $q_split['recommended']['delivery_cost'], 410.0, 'Tri-Axle 2 trips at 10 mi = $410.00' );

// Test preferred truck override (buyer chooses smaller truck for narrow driveway).
$q_pref = AxleMile_BDC_Calculator::calculate_quote( $settings, 'crushed-limestone-57', 10, 'ton', 10.0, 'single-axle-dump' );
axm_assert( 'tandem-dump' === $q_pref['recommended']['truck_id'], 'Recommended remains Tandem for 10t stone' );
axm_assert( 'single-axle-dump' === $q_pref['selected']['truck_id'], 'Selected respects preferred Single-Axle override' );
axm_assert( 2 === $q_pref['selected']['trips'], 'Single-Axle override computes 2 trips for 10t stone' );

// Test free miles credit & delivery-only mode (unit_price = 0).
$custom_settings = $settings;
$custom_settings['materials'][0]['unit_price'] = 0.0;
$custom_settings['fleet'][0]['free_miles']     = 5.0;
$q_free_inside = AxleMile_BDC_Calculator::calculate_quote( $custom_settings, 'crushed-limestone-57', 5, 'ton', 3.0 );
axm_assert( false === $q_free_inside['has_material_price'], 'Unit price 0 enables delivery-only mode' );
axm_assert_close( $q_free_inside['material_cost'], 0.0, 'Delivery-only material cost is $0.00' );
axm_assert_close( $q_free_inside['recommended']['delivery_cost'], 75.0, '3 mi within 5 free miles charges base fee only ($75.00)' );

$q_free_outside = AxleMile_BDC_Calculator::calculate_quote( $custom_settings, 'crushed-limestone-57', 5, 'ton', 12.0 );
axm_assert_close( $q_free_outside['recommended']['billable_miles'], 7.0, '12 mi minus 5 free miles = 7 billable miles' );
axm_assert_close( $q_free_outside['recommended']['delivery_cost'], 103.0, '$75 + 7 * $4 = $103.00' );

// Test partial and total out-of-radius rejection.
$q_mid_radius = AxleMile_BDC_Calculator::calculate_quote( $settings, 'crushed-limestone-57', 4, 'ton', 55.0 );
axm_assert( true === $q_mid_radius['ok'], '55 mi succeeds with Tandem/Tri-Axle' );
axm_assert( 'tandem-dump' === $q_mid_radius['recommended']['truck_id'], 'At 55 mi Single-Axle (45 mi max) is excluded and Tandem wins' );

$q_oor = AxleMile_BDC_Calculator::calculate_quote( $settings, 'crushed-limestone-57', 10, 'ton', 90.0 );
axm_assert( false === $q_oor['ok'] && 'out_of_radius' === $q_oor['error_code'], '90 mi exceeds all fleet radii and returns out_of_radius' );
axm_assert_close( $q_oor['max_fleet_radius'], 75.0, 'Reports max_fleet_radius = 75 mi' );

echo "\n=== 2. Sanitization, Security, Rate-Limit & WooCommerce Tests ===\n";

$sanitized = AxleMile_BDC_Settings::sanitize_settings(
	array(
		'yard_name'       => '  <b>Midwest Rock</b>  ',
		'origin_zip'      => '43215',
		'yard_phone'      => '(614) 555-0192',
		'dispatch_email'  => 'orders@midwestrock.com',
		'accent_color'    => 'javascript:alert(1)',
		'show_powered_by' => '',
		'wc_enabled'      => '1',
		'wc_categories'   => 'Gravel & Stone, Mulch, gravel-stone',
		'materials'       => array(
			array(
				'name'              => 'Test Firewood',
				'lbs_per_cu_yd'     => 3500,
				'unit_price'        => -25,
				'price_unit'        => 'cord',
				'supports_coverage' => '1',
			),
		),
		'fleet'           => array_fill(
			0,
			8,
			array(
				'name'       => 'Dump Truck',
				'max_tons'   => 12,
				'max_yards'  => 10,
				'base_fee'   => 100,
				'per_mile'   => 4.5,
				'free_miles' => 0,
				'max_radius' => 50,
			)
		),
	)
);

axm_assert( 'Midwest Rock' === $sanitized['yard_name'], 'HTML tags stripped from yard_name' );
axm_assert( '#1447E6' === $sanitized['accent_color'], 'Invalid accent hex falls back to #1447E6' );
axm_assert( false === $sanitized['show_powered_by'], 'Empty show_powered_by stays false' );
axm_assert( 5 === count( $sanitized['fleet'] ), 'Fleet sanitization caps trucks at 5' );
axm_assert( 0.0 === $sanitized['materials'][0]['unit_price'], 'Negative material unit_price clamped to 0.0' );
axm_assert( false === $sanitized['materials'][0]['supports_coverage'], 'Cord material forces supports_coverage=false' );

// Signed origin ZIP override verification.
$valid_sig = AxleMile_BDC_Calculator::sign_origin_zip( '43017' );
axm_assert( '43017' === AxleMile_BDC_Ajax::resolve_origin_zip( $settings, '43017', $valid_sig ), 'Signed origin_zip override accepted' );
axm_assert( '43215' === AxleMile_BDC_Ajax::resolve_origin_zip( $settings, '90210', 'forged-sig' ), 'Forged origin_zip override rejected and falls back to saved setting' );

// Per-IP sliding-window rate limiter (10 allowed, 11th rejected).
$ip_ok_count = 0;
for ( $i = 1; $i <= 10; $i++ ) {
	if ( AxleMile_BDC_Ajax::check_and_record_rate_limit( '198.51.100.42' ) ) {
		++$ip_ok_count;
	}
}
$eleventh = AxleMile_BDC_Ajax::check_and_record_rate_limit( '198.51.100.42' );
axm_assert( 10 === $ip_ok_count && false === $eleventh, 'Rate limiter allows 10 submissions/15m and blocks 11th' );

// Dispatch and buyer email body generation check.
$buyer = array(
	'name'           => 'Jane Contractor',
	'email'          => 'jane@contractor.example',
	'phone'          => '614-555-0100',
	'address'        => '1200 Quarry Rd, Dublin OH',
	'delivery_zip'   => '43017',
	'preferred_date' => '2026-12-24',
	'notes'          => 'Dump on left side of gravel pad',
);
$dispatch_body = AxleMile_BDC_Ajax::format_dispatch_email( 'AXM-20261222-TEST', $settings, $buyer, $q_stone );
$buyer_body    = AxleMile_BDC_Ajax::format_buyer_email( 'AXM-20261222-TEST', $settings, $buyer, $q_stone );
axm_assert( false !== strpos( $dispatch_body, 'AXM-20261222-TEST' ) && false !== strpos( $dispatch_body, '$1,190.00' ), 'Dispatch email includes ticket ID and server-verified grand total' );
axm_assert( false !== strpos( $buyer_body, '(614) 555-0192' ) && false !== strpos( $buyer_body, '$230.00' ), 'Buyer email includes yard phone and verified delivery total' );

// WooCommerce product display logic tests.
$GLOBALS['axlemile_test_post_meta'][101] = array( '_axlemile_show_calc' => 'yes' );
$GLOBALS['axlemile_test_terms'][102]     = array( 'gravel' );
$GLOBALS['axlemile_test_terms'][103]     = array( 'tools' );

$wc_off = array( 'wc_enabled' => false, 'wc_categories' => '' );
$wc_cat = array( 'wc_enabled' => true, 'wc_categories' => 'gravel, mulch' );
$wc_all = array( 'wc_enabled' => true, 'wc_categories' => '' );

axm_assert( true === AxleMile_BDC_WooCommerce::should_show_for_product( 101, $wc_off ), 'Per-product _axlemile_show_calc=yes shows even when global toggle is off' );
axm_assert( false === AxleMile_BDC_WooCommerce::should_show_for_product( 102, $wc_off ), 'Global toggle off hides normal products' );
axm_assert( true === AxleMile_BDC_WooCommerce::should_show_for_product( 102, $wc_cat ), 'Category slug match shows calculator' );
axm_assert( false === AxleMile_BDC_WooCommerce::should_show_for_product( 103, $wc_cat ), 'Non-matching category slug hides calculator' );
axm_assert( true === AxleMile_BDC_WooCommerce::should_show_for_product( 103, $wc_all ), 'Empty category filter shows calculator on all products when enabled' );

echo "\n=== 3. WordPress.org Compliance & Security Static Audit ===\n";

$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $plugin_dir ) );
$all_files        = array();
$php_files        = array();
$first_party_php  = array();

foreach ( $iterator as $file ) {
	if ( $file->isFile() ) {
		$path        = $file->getPathname();
		$rel_check   = str_replace( $plugin_dir . '/', '', $path );
		$all_files[] = $path;
		if ( '.php' === substr( $path, -4 ) ) {
			$php_files[] = $path;
			if ( 0 !== strpos( $rel_check, 'vendor/' ) ) {
				$first_party_php[] = $path;
			}
		}
	}
}

axm_assert( count( $first_party_php ) === 9, 'Exactly 9 first-party PHP files in plugin directory' );
axm_assert( file_exists( $plugin_dir . '/vendor/plugin-update-checker/plugin-update-checker.php' ), 'Bundled YahnisElsts/plugin-update-checker v6.0 exists in vendor/plugin-update-checker/' );

$prohibited_terms = array(
	'60-day',
	'$49/mo',
	'$99/mo',
	'$199/mo',
	'$299/mo',
	'dumpster',
	'propane',
	'rental',
	'maps.apple',
	'apple.com/maps',
);

$cdn_patterns = array(
	'fonts.googleapis.com',
	'fonts.gstatic.com',
	'cdnjs.cloudflare.com',
	'cdn.jsdelivr.net',
	'unpkg.com',
	'bootstrapcdn.com',
	'googletagmanager.com',
	'google-analytics.com',
	'connect.facebook.net',
);

$php8_only_funcs = array( 'str_contains(', 'str_starts_with(', 'str_ends_with(' );
$unsafe_php      = array( 'eval(', 'extract(', 'curl_init(', 'unserialize(', 'base64_decode(', 'shell_exec(' );

$all_clean_prohibited = true;
$all_clean_cdn        = true;
$all_clean_emdash     = true;
$all_have_abspath     = true;
$all_php74_compat     = true;
$all_safe_php         = true;
$all_post_sanitized   = true;

foreach ( $all_files as $path ) {
	$rel     = str_replace( $plugin_dir . '/', '', $path );
	$content = file_get_contents( $path );

	foreach ( $prohibited_terms as $term ) {
		if ( false !== stripos( $content, $term ) ) {
			$all_clean_prohibited = false;
			echo "  [ERR] Prohibited term '{$term}' found in {$rel}\n";
		}
	}

	foreach ( $cdn_patterns as $cdn ) {
		if ( false !== stripos( $content, $cdn ) ) {
			$all_clean_cdn = false;
			echo "  [ERR] External CDN '{$cdn}' found in {$rel}\n";
		}
	}

	if ( 'LICENSE' !== $rel && ( false !== strpos( $content, "\xE2\x80\x94" ) || false !== stripos( $content, '&mdash;' ) ) ) {
		$all_clean_emdash = false;
		echo "  [ERR] Em dash found in {$rel}\n";
	}
}

foreach ( $first_party_php as $path ) {
	$rel     = str_replace( $plugin_dir . '/', '', $path );
	$content = file_get_contents( $path );

	if ( 'uninstall.php' === $rel ) {
		if ( false === strpos( $content, 'WP_UNINSTALL_PLUGIN' ) ) {
			$all_have_abspath = false;
			echo "  [ERR] Missing WP_UNINSTALL_PLUGIN guard in {$rel}\n";
		}
	} elseif ( false === strpos( $content, "defined( 'ABSPATH' )" ) ) {
		$all_have_abspath = false;
		echo "  [ERR] Missing ABSPATH guard in {$rel}\n";
	}

	foreach ( $php8_only_funcs as $fn ) {
		if ( false !== strpos( $content, $fn ) ) {
			$all_php74_compat = false;
			echo "  [ERR] PHP 8+ only function {$fn} in {$rel}\n";
		}
	}

	foreach ( $unsafe_php as $bad ) {
		if ( false !== strpos( $content, $bad ) ) {
			$all_safe_php = false;
			echo "  [ERR] Unsafe function {$bad} in {$rel}\n";
		}
	}

	// Verify every non-isset $_POST read passes through wp_unslash.
	$lines = explode( "\n", $content );
	foreach ( $lines as $line_no => $line ) {
		if ( false !== strpos( $line, '$_POST[' ) && false === strpos( $line, 'wp_unslash' ) && false === strpos( $line, 'isset( $_POST[' ) ) {
			$all_post_sanitized = false;
			echo "  [ERR] Unslashed \$_POST read at {$rel}:" . ( $line_no + 1 ) . "\n";
		}
	}
}

axm_assert( $all_clean_prohibited, 'Zero prohibited strings across all plugin files' );
axm_assert( $all_clean_cdn, 'Zero external CDN/font/analytics URLs across all plugin files' );
axm_assert( $all_clean_emdash, 'Zero em dashes across all plugin files and readme.txt' );
axm_assert( $all_have_abspath, 'Every PHP file has ABSPATH / WP_UNINSTALL_PLUGIN guard' );
axm_assert( $all_php74_compat, 'Zero PHP 8.0-only string functions (PHP 7.4+ safe)' );
axm_assert( $all_safe_php, 'Zero eval/extract/curl_init/unserialize/base64_decode/shell_exec calls' );
axm_assert( $all_post_sanitized, 'All $_POST reads use wp_unslash and sanitization' );

// Nonce & capability presence checks.
$ajax_src    = file_get_contents( $plugin_dir . '/includes/class-axlemile-ajax.php' );
$wc_src      = file_get_contents( $plugin_dir . '/includes/class-axlemile-woocommerce.php' );
$droppin_src = file_get_contents( $plugin_dir . '/includes/class-axlemile-droppin.php' );
$cloud_src   = file_get_contents( $plugin_dir . '/includes/class-axlemile-cloud.php' );
axm_assert( substr_count( $ajax_src, 'check_ajax_referer' ) >= 2, 'Both public AJAX endpoints enforce check_ajax_referer' );
axm_assert( false !== strpos( $droppin_src, 'check_ajax_referer' ) && false !== strpos( $droppin_src, 'wp_verify_nonce' ), 'Drop-pin AJAX and checkout save verify nonces' );
axm_assert( substr_count( $cloud_src, 'check_ajax_referer' ) >= 2 && substr_count( $cloud_src, "current_user_can( 'manage_options' )" ) >= 2, 'Cloud AJAX endpoints enforce nonces and manage_options capability' );
axm_assert( false !== strpos( $wc_src, 'wp_nonce_field' ) && false !== strpos( $wc_src, 'wp_verify_nonce' ), 'WooCommerce meta box creates and verifies nonce' );
axm_assert( false === strpos( $droppin_src, 'update_post_meta' ) && false === strpos( $droppin_src, 'get_post_meta' ), 'Drop-pin order metadata uses HPOS CRUD exclusively (zero post meta calls)' );
axm_assert( false === strpos( $cloud_src, 'update_post_meta' ) && false === strpos( $cloud_src, 'get_post_meta' ), 'Cloud order sync guard uses HPOS CRUD exclusively (zero post meta calls)' );

// LICENSE, Leaflet local bundle, and readme.txt WP.org validator checks.
$license_path = $plugin_dir . '/LICENSE';
$readme_path  = $plugin_dir . '/readme.txt';
$main_path    = $plugin_dir . '/axlemile-bulk-delivery-calculator.php';

axm_assert( file_exists( $license_path ) && false !== strpos( file_get_contents( $license_path ), 'GNU GENERAL PUBLIC LICENSE' ) && false !== strpos( file_get_contents( $license_path ), 'Version 2' ), 'LICENSE file exists with GPLv2 text' );
axm_assert(
	file_exists( $plugin_dir . '/assets/vendor/leaflet/leaflet.js' )
	&& file_exists( $plugin_dir . '/assets/vendor/leaflet/leaflet.css' )
	&& file_exists( $plugin_dir . '/assets/vendor/leaflet/LICENSE' )
	&& file_exists( $plugin_dir . '/assets/vendor/leaflet/images/marker-icon.png' ),
	'Bundled local Leaflet 1.9.4 JS, CSS, LICENSE, and marker assets exist'
);

$readme = file_get_contents( $readme_path );
$main   = file_get_contents( $main_path );

axm_assert( false !== strpos( $readme, '=== AxleMile Bulk Delivery Calculator ===' ), 'readme.txt starts with valid WP.org header' );
axm_assert( false !== strpos( $readme, 'Contributors: axlemile' ), 'readme.txt has Contributors: axlemile' );
axm_assert( false !== strpos( $readme, 'Stable tag: 1.2.2' ) && 1 === preg_match( '/Version:\s+1\.2\.2/', $main ), 'readme.txt Stable tag matches plugin header Version 1.2.2' );
axm_assert( false !== strpos( $readme, 'Requires at least: 6.2' ) && false !== strpos( $readme, 'Tested up to: 7.2' ) && false !== strpos( $readme, 'Requires PHP: 7.4' ), 'readme.txt has required WP/PHP version fields (WP 7.2 PCP ready)' );
axm_assert( 1 === preg_match( '/WC requires at least:\s+7\.0/', $main ) && 1 === preg_match( '/WC tested up to:\s+11\.4/', $main ), 'Main plugin header declares WC requires at least 7.0 and WC tested up to 11.4' );
axm_assert( false !== strpos( $main, 'Plugin URI:           https://www.axlemile.com/wordpress' ), 'Main plugin header uses https://www.axlemile.com/wordpress Plugin URI' );
axm_assert( false !== strpos( $main, "declare_compatibility( 'custom_order_tables'" ) && false !== strpos( $main, "declare_compatibility( 'cart_checkout_blocks'" ), 'Main plugin declares HPOS and Cart/Checkout Blocks compatibility' );

preg_match( '/^Tags:\s*(.+)$/m', $readme, $tag_match );
$tags = isset( $tag_match[1] ) ? array_filter( array_map( 'trim', explode( ',', $tag_match[1] ) ) ) : array();
axm_assert( count( $tags ) > 0 && count( $tags ) <= 5, 'readme.txt has 1-5 tags (found ' . count( $tags ) . ')' );

preg_match( '/License URI:.*\n\n([^\n]+)/', $readme, $short_desc_match );
$short_desc = isset( $short_desc_match[1] ) ? trim( $short_desc_match[1] ) : '';
axm_assert( strlen( $short_desc ) > 20 && strlen( $short_desc ) <= 150, 'readme.txt short description is <= 150 chars (' . strlen( $short_desc ) . ' chars)' );

axm_assert(
	false !== stripos( $readme, '== External services ==' )
	&& false !== strpos( $readme, 'https://www.axlemile.com/api/distance' )
	&& false !== strpos( $readme, 'https://tile.openstreetmap.org' )
	&& false !== strpos( $readme, 'https://www.axlemile.com/api/wp/config' )
	&& false !== strpos( $readme, 'https://www.axlemile.com/api/wp/rate' )
	&& false !== strpos( $readme, 'https://www.axlemile.com/api/wp/ticket' )
	&& false !== strpos( $readme, 'https://www.axlemile.com/api/plugin/update.json' )
	&& false !== strpos( $readme, 'https://www.axlemile.com/terms' )
	&& false !== strpos( $readme, 'https://www.axlemile.com/privacy' ),
	'readme.txt includes External services disclosure for AxleMile Distance, OSM Tiles, Cloud API (/config, /rate, /ticket), and Update Check'
);

echo "\nSUMMARY: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
