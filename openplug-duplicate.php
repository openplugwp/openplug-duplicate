<?php
/**
 * Plugin Name:       OPDuplicate
 * Description:       Copy any post, page or custom post type into a new draft, and check that nothing of the original is left when it goes online.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            OpenPlugWP
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       openplug-duplicate
 * Update URI:        https://openplugwp.com/plugins/openplug-duplicate/
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.1.0';
const ACTION  = 'openplug_duplicate';
// Not the same as ACTION: WordPress runs admin_action_{name} on the lists too, and would take a bulk action for a click on one link.
const BULK    = 'openplug_duplicate_selected';
// Custom fields of ours: which post a copy was made from, what its author decided to leave as it is, and
// whether nobody has saved it since.
const MARK    = '_openplug_duplicate_of';
const FINE    = '_openplug_duplicate_fine';
const FRESH   = '_openplug_duplicate_untouched';
// Of a person: whether the window with the choices opens at every click.
const ASK     = 'openplug_duplicate_ask';

require_once __DIR__ . '/includes/suite.php';
require_once __DIR__ . '/includes/actions.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/who.php';
require_once __DIR__ . '/includes/copy.php';
require_once __DIR__ . '/includes/check.php';
require_once __DIR__ . '/includes/undo.php';
require_once __DIR__ . '/includes/make.php';
require_once __DIR__ . '/includes/tree.php';
require_once __DIR__ . '/includes/many.php';
require_once __DIR__ . '/includes/rework.php';
require_once __DIR__ . '/includes/links.php';
require_once __DIR__ . '/includes/templates.php';

/**
 * Loads what only the dashboard needs, and who asks for it from outside: see actions.php.
 */
function load_admin() {
	require_once __DIR__ . '/includes/page.php';
	require_once __DIR__ . '/includes/requests.php';
	require_once __DIR__ . '/includes/notices.php';
	require_once __DIR__ . '/includes/choose.php';
	require_once __DIR__ . '/includes/list.php';
	require_once __DIR__ . '/includes/editor.php';
	require_once __DIR__ . '/includes/menus.php';
	require_once __DIR__ . '/includes/abilities.php';
	require_once __DIR__ . '/includes/moves.php';
}
if ( is_admin() ) {
	load_admin();
}

/**
 * Settings of the plugin.
 *
 * @return Settings
 */
function settings() {
	static $settings = null;
	if ( null === $settings ) {
		$settings = new Settings(
			'openplug_duplicate',
			array(
				'exclude_types' => array(),
				'exclude_roles' => array(),
				'copy'          => array( 'terms', 'meta', 'thumbnail', 'excerpt', 'parent', 'password' ),
				'suffix'        => '(copy)',
				'status'        => 'draft',
				'author'        => 'current',
				'after'         => 'edit',
				'ask'           => 0,
				'skip_meta'     => array(),
			),
			__NAMESPACE__ . '\\settings_page'
		);
	}
	return $settings;
}
settings();

register_activation_hook(
	__FILE__,
	static function ( $network ) {
		foreach ( $network && is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 ) as $site ) {
			$site && switch_to_blog( $site );
			first_choice( true );
			$site && restore_current_blog();
		}
	}
);
register_deactivation_hook(
	__FILE__,
	static function ( $network ) {
		foreach ( $network && is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 ) as $site ) {
			$site && switch_to_blog( $site );
			call_back_versions();
			wp_unschedule_hook( GO_ON );
			wp_unschedule_hook( LATE );
			$site && restore_current_blog();
		}
	}
);
add_action( 'wp_initialize_site', __NAMESPACE__ . '\\start_new_site', 200 );
// Nothing written on a site already at work: it had the plugin when a click made the copy and opened it. It still does.
add_action(
	'admin_init',
	static function () {
		first_choice( false );
	}
);

/**
 * Writes what a click does, on a site where nobody has saved the settings yet.
 *
 * @param bool $new Whether the plugin was never here: a window asks what the copy is like, and the copy appears in the list.
 */
function first_choice( $new ) {
	if ( false === get_option( 'openplug_duplicate' ) ) {
		add_option(
			'openplug_duplicate',
			array(
				'after' => $new ? 'list' : 'edit',
				'ask'   => $new ? 1 : 0,
			)
		);
	}
}

/**
 * A site born in a network that has the plugin everywhere.
 *
 * @param \WP_Site $site Site.
 */
function start_new_site( $site ) {
	if ( isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ plugin_basename( __FILE__ ) ] ) ) {
		switch_to_blog( $site->blog_id );
		first_choice( true );
		restore_current_blog();
	}
}
