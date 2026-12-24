<?php
/**
 * Removes the settings and every note about the copies. The copies are normal posts and stay.
 *
 * @package OpenPlug\Duplicate
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require __DIR__ . '/includes/leave.php';

( static function () {
	global $wpdb;
	$sites = is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 );
	foreach ( $sites as $site ) {
		$site && switch_to_blog( $site );
		delete_option( 'openplug_duplicate' );
		delete_option( 'openplug_duplicate_trouble' );
		wp_unschedule_hook( 'openplug_duplicate_go_on' );
		wp_unschedule_hook( 'openplug_duplicate_replace' );
		// phpcs:disable WordPress.DB -- One by one, thousands of copies would not end in time.
		$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\_openplug\_duplicate\_%'" );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_openplug\_duplicate\_%' OR option_name LIKE '\_transient\_timeout\_openplug\_duplicate\_%'" );
		// phpcs:enable
		$site && restore_current_blog();
	}
	delete_metadata( 'user', 0, 'openplug_duplicate_ask', '', true );
	wp_cache_flush(); // The notes were removed behind the back of WordPress.
} )();
