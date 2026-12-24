<?php
/**
 * Undo: removes the copies just made, but only those nobody has touched since.
 *
 * What a copy was like when it was made is kept for a day, for who made it.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers for a day something to say to the current user, or to undo.
 *
 * @param array $what What happened. "ids" are the copies: post ID => what it was like, as from fingerprint(). "told" is a message.
 * @return string Key, for the address of the page that tells it.
 */
function remember( array $what ) {
	$key = strtolower( wp_generate_password( 16, false ) );
	keep( $key, $what + array( 'user' => get_current_user_id() ) );
	return $key;
}

/**
 * Writes again what was remembered under a key.
 *
 * @param string $key  Key.
 * @param array  $what What happened.
 */
function keep( $key, array $what ) {
	set_transient( 'openplug_duplicate_' . $key, $what, DAY_IN_SECONDS );
}

/**
 * What was remembered under a key, if it is of the current user.
 *
 * @param string $key Key.
 * @return array|null
 */
function recall( $key ) {
	$what = preg_match( '/^[a-z0-9]{16}$/', $key ) ? get_transient( 'openplug_duplicate_' . $key ) : false;
	return is_array( $what ) && isset( $what['user'] ) && get_current_user_id() === $what['user'] ? $what : null;
}

/**
 * Everything a post is made of, in a few letters: they change when anybody changes anything.
 *
 * @param int $id Post ID.
 * @return string Empty when the post is not there.
 */
function fingerprint( $id ) {
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- What is in the database now, not what is remembered.
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $id ), ARRAY_N );
	if ( ! $row ) {
		return '';
	}
	// Locks and caches are not changes: opening a page is enough to make them.
	$own  = own_meta( get_post( $id ) );
	$meta = array_filter(
		(array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_id", $id ), ARRAY_N ),
		static function ( $field ) use ( $own ) {
			return ! in_array( $field[0], $own, true );
		}
	);
	$terms = $wpdb->get_col( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_relationships} WHERE object_id = %d ORDER BY term_taxonomy_id", $id ) );
	// Versions, unsaved texts, pages below it and files uploaded to it.
	$below = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_parent = %d ORDER BY ID", $id ) );
	// phpcs:enable
	return md5( serialize( array( $row, array_values( $meta ), $terms, $below ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Only to compare; never read back.
}

/**
 * Whether the current user may take a copy away.
 *
 * @param int $id Post ID.
 * @return bool
 */
function can_undo( $id ) {
	return current_user_can( 'delete_post', $id );
}

/**
 * Removes copies that nobody has touched. A page that keeps one below it stays too, or that one would lose its place.
 *
 * @param array $prints Post ID => what it was like when it was made, the pages above before those below.
 * @return array{gone:array,kept:int[]} Titles of those removed, by ID, and those that stay.
 */
function undo( array $prints ) {
	$done = array(
		'gone' => array(),
		'kept' => array(),
	);
	require_once ABSPATH . 'wp-admin/includes/post.php';
	// All compared before the first one goes: a page that loses one below it is not the same any more.
	$same = array();
	$stay = array();
	foreach ( array_reverse( $prints, true ) as $id => $print ) {
		$now = fingerprint( $id );
		if ( '' === $now ) {
			continue; // Somebody already removed it.
		}
		$same[ $id ] = $now === $print && can_undo( $id ) && ! wp_check_post_lock( $id ) && empty( $stay[ $id ] );
		if ( ! $same[ $id ] ) {
			$stay[ (int) get_post( $id )->post_parent ] = true;
		}
	}
	History::settle( 'copy-' . (int) array_key_first( $prints ) );
	foreach ( $same as $id => $go ) {
		$name = plain( get_post( $id ) );
		if ( $go && wp_delete_post( $id, true ) ) {
			$done['gone'][ $id ] = $name;
		} else {
			$done['kept'][] = $id;
		}
	}
	return $done;
}

/**
 * Tells the history how to take away the copies just made.
 *
 * @param string $key Key of what was made.
 */
function way_of_copies( $key ) {
	$made = recall( $key );
	if ( ! $made || empty( $made['ids'] ) ) {
		return;
	}
	$first = (int) array_key_first( $made['ids'] );
	$names = array_map( 'get_the_title', array_keys( $made['ids'] ) );
	History::way(
		'openplug-duplicate/take-copies-away',
		array(
			'key' => $key,
			'ids' => $made['ids'],
		),
		array(),
		array( 'copy-' . $first => History::first_of( $names ) )
	);
}

/**
 * Writes in the history the copies just made.
 *
 * @param string $key Key of what was made.
 */
function note_copies( $key ) {
	way_of_copies( $key );
	History::note_message( __( 'Copies made', 'openplug-duplicate' ), list_url( 'post' ) );
}

/**
 * Takes away copies, also those made since the line was written.
 *
 * @param array $input key, and ids: the fingerprint of each copy, by ID.
 * @return array|\WP_Error
 */
function take_copies_away( array $input ) {
	$made = recall( $input['key'] );
	if ( $made ) {
		$made['todo'] = array();
		keep( $input['key'], $made );
		wp_clear_scheduled_hook( GO_ON, array( $input['key'] ) );
	}
	$done = undo( $made && $made['ids'] ? $made['ids'] : $input['ids'] );
	delete_transient( 'openplug_duplicate_' . $input['key'] );
	return $done['gone'] ? array( 'done' => true ) : new \WP_Error( 'openplug_worked_on', __( 'Somebody already worked on these copies, or they are gone. Nothing has changed.', 'openplug-duplicate' ), array( 'status' => 409 ) );
}
