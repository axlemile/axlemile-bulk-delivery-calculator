<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package AxleMile_Bulk_Delivery_Calculator
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'axlemile_bdc_settings' );

global $wpdb;

$axlemile_prefixes = array(
	'_transient_axlemile_dist_%',
	'_transient_timeout_axlemile_dist_%',
	'_transient_axlemile_rl_%',
	'_transient_timeout_axlemile_rl_%',
	'_transient_axm_wc_rate_%',
	'_transient_timeout_axm_wc_rate_%',
);

foreach ( $axlemile_prefixes as $axlemile_prefix ) {
	$axlemile_like_pattern = $wpdb->esc_like( rtrim( $axlemile_prefix, '%' ) ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			$axlemile_like_pattern
		)
	);
}

delete_post_meta_by_key( '_axlemile_show_calc' );
delete_post_meta_by_key( '_axlemile_material_id' );
delete_post_meta_by_key( '_axlemile_wc_unit' );
delete_post_meta_by_key( '_axlemile_wc_qty_per_item' );
