<?php
/**
 * Who can duplicate, and what: a tick for each role and for each content type.
 *
 * On the page a tick means yes. What is saved is the other way round, the ones without: so a role or a
 * content type that is added to the site later works without coming back here.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

add_filter( 'option_openplug_duplicate', __NAMESPACE__ . '\\as_ticks' );
add_filter( 'pre_update_option_openplug_duplicate', __NAMESPACE__ . '\\from_ticks' );

/**
 * Whether the current person may use the plugin at all. What they can do with it still depends on their role.
 *
 * @return bool
 */
function may_use() {
	$user = wp_get_current_user();
	if ( ! $user->exists() || in_array( 'administrator', $user->roles, true ) || is_super_admin() ) {
		return true; // From code, or somebody who could give it back to themselves anyway.
	}
	return ! $user->roles || (bool) array_diff( $user->roles, (array) settings()->get( 'exclude_roles' ) );
}

/**
 * Roles that can write something, administrators apart.
 *
 * @return string[] Name, by role.
 */
function writing_roles() {
	$roles = array();
	foreach ( wp_roles()->roles as $role => $about ) {
		if ( 'administrator' !== $role && ( ! empty( $about['capabilities']['edit_posts'] ) || ! empty( $about['capabilities']['edit_pages'] ) ) ) {
			$roles[ $role ] = translate_user_role( $about['name'] );
		}
	}
	return $roles;
}

/**
 * Adds the ticks to the settings, for the page that shows them.
 *
 * @param mixed $values Settings, as saved.
 * @return mixed
 */
function as_ticks( $values ) {
	if ( ! is_array( $values ) || ! is_admin() || ! did_action( 'wp_loaded' ) ) {
		return $values;
	}
	static $all = null;
	if ( null === $all ) {
		$all = array( array_map( 'strval', array_keys( writing_roles() ) ), available_post_types() );
	}
	$values['roles'] = array_values( array_diff( $all[0], isset( $values['exclude_roles'] ) ? (array) $values['exclude_roles'] : array() ) );
	$values['types'] = array_values( array_diff( $all[1], isset( $values['exclude_types'] ) ? (array) $values['exclude_types'] : array() ) );
	return $values;
}

/**
 * Turns the ticks into what is saved.
 *
 * @param mixed $values Settings, about to be saved.
 * @return mixed
 */
function from_ticks( $values ) {
	$all = array(
		'roles' => 'exclude_roles',
		'types' => 'exclude_types',
	);
	foreach ( is_array( $values ) ? $all : array() as $ticks => $without ) {
		if ( ! isset( $values[ $ticks ] ) ) {
			continue;
		}
		$there = 'roles' === $ticks ? array_map( 'strval', array_keys( writing_roles() ) ) : available_post_types();
		$gone  = isset( $values[ $without ] ) ? array_diff( (array) $values[ $without ], $there ) : array(); // Of a plugin that is off now: it may come back.

		$values[ $without ] = array_values( array_merge( $gone, array_diff( $there, (array) $values[ $ticks ] ) ) );
		unset( $values[ $ticks ] );
	}
	return $values;
}
