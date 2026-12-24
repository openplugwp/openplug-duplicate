<?php
/**
 * A page together with the pages below it: the copies keep the same places, and the links from one to
 * the other lead to the copies.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

/**
 * Everything below a page, at any depth: first those above, then those below, in their order.
 *
 * @param \WP_Post $post Page.
 * @return int[] Post IDs.
 */
function pages_below( $post ) {
	global $wpdb;
	if ( ! is_post_type_hierarchical( $post->post_type ) ) {
		return array();
	}
	$all   = array();
	$level = array( $post->ID );
	while ( $level ) {
		$found = array();
		foreach ( array_chunk( $level, 200 ) as $ids ) {
			// phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB -- Only IDs, one query for each level; the numbers are cast.
			$found = array_merge( $found, $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ( 'publish', 'draft', 'pending', 'private', 'future' ) AND post_parent IN ( " . implode( ',', array_map( 'intval', $ids ) ) . ' ) ORDER BY menu_order, post_title, ID', $post->post_type ) ) );
		}
		$level = array_values( array_diff( array_map( 'intval', $found ), $all, array( $post->ID ) ) ); // A page below itself would never end.
		$all   = array_merge( $all, $level );
	}
	// The new versions being written are not part of the site yet.
	return array_values( array_diff( $all, new_versions() ) );
}

/**
 * Tasks that copy a page and those below it.
 *
 * @param \WP_Post $post    Page.
 * @param array    $choices What was chosen for it.
 * @return array[] For start().
 */
function tree_tasks( $post, array $choices ) {
	$ids   = pages_below( $post );
	$tasks = array(
		array(
			'post'    => $post->ID,
			'choices' => $choices,
		),
	);
	foreach ( $ids as $id ) {
		$tasks[] = array(
			'post'    => $id,
			'choices' => array_intersect_key( $choices, array( 'status' => 1 ) ),
			'under'   => true,
		);
	}
	// When they are all there, since a page can have a link to one that comes later.
	foreach ( array_merge( array( $post->ID ), $ids ) as $id ) {
		$tasks[] = array( 'links' => $id );
	}
	return $tasks;
}

/**
 * Makes the links of a copy lead to the copies of the other pages.
 *
 * @param int   $id  Post ID of the copy.
 * @param int[] $map Post ID of each original => that of its copy.
 */
function link_together( $id, array $map ) {
	global $wpdb;
	$post  = get_post( $id );
	$text  = $post->post_content;
	$built = builder_text( $id );
	foreach ( $map as $old => $new ) {
		$from = get_post( $old );
		// Most pages do not name each other: this costs much less than looking for every way of writing an address.
		if ( ! $from || ( false === strpos( $text . $built, '=' . $old ) && ( '' === $from->post_name || false === stripos( $text . $built, $from->post_name ) && false === strpos( $text . $built, rawurldecode( $from->post_name ) ) ) ) ) {
			continue;
		}
		$to    = $new === $id ? null : get_post( $new );
		$text  = own_links( $text, $post, $from, $to );
		$built = '' === $built ? '' : own_links( $built, $post, $from, $to );
	}
	if ( $text !== $post->post_content ) {
		// Straight to the database: the copy was made a moment ago, and must still count as never changed.
		$wpdb->update( $wpdb->posts, array( 'post_content' => $text ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- See above.
		clean_post_cache( $id );
	}
	if ( '' !== $built ) {
		save_builder( $id, $built );
	}
}
