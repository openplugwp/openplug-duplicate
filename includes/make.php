<?php
/**
 * One copy or hundreds: a list of tasks, done a few seconds at a time.
 *
 * The page that asked goes on with it while it is open, and WordPress goes on alone when it is not.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

const GO_ON = 'openplug_duplicate_go_on';

add_action( GO_ON, __NAMESPACE__ . '\\go_on' );

/**
 * Starts making copies, for the current user.
 *
 * @param array[] $tasks Each with post, the ID of the original, and choices, as in duplicate(); under, to put the copy below that
 *                       of its parent. Or with links, the ID of an original whose copy must have its links looked at.
 * @param array   $about What else to remember with them.
 * @return string Key: see recall().
 */
function start( array $tasks, array $about = array() ) {
	$key = remember(
		$about + array(
			'todo'    => $tasks,
			'total'   => count( array_column( $tasks, 'post' ) ),
			'ids'     => array(),
			'map'     => array(),
			'skipped' => 0,
			'errors'  => array(),
		)
	);
	go_on( $key, 5 );
	return $key;
}

/**
 * Does some more of the tasks.
 *
 * @param string $key     Key.
 * @param int    $seconds For how long.
 * @return array|null What there is so far, or null when nobody knows this key any more.
 */
function go_on( $key, $seconds = 20 ) {
	$made = get_transient( 'openplug_duplicate_' . $key );
	if ( ! is_array( $made ) || empty( $made['todo'] ) ) {
		return is_array( $made ) ? $made : null;
	}
	wp_clear_scheduled_hook( GO_ON, array( $key ) );
	$before = get_current_user_id();
	if ( $before !== $made['user'] ) {
		wp_set_current_user( $made['user'] ); // From the clock of WordPress: with the rights of who asked, and no more.
	}
	$until = microtime( true ) + $seconds;
	$many  = count( $made['todo'] ) > 1;
	do {
		$task = array_shift( $made['todo'] );
		if ( $many ) {
			keep( $key, $made ); // Before each one: a post that stops PHP is not tried forever.
			wp_next_scheduled( GO_ON, array( $key ) ) || wp_schedule_single_event( time() + MINUTE_IN_SECONDS, GO_ON, array( $key ) );
		}
		do_task( $task, $made );
	} while ( $made['todo'] && microtime( true ) < $until );
	keep( $key, $made );
	wp_clear_scheduled_hook( GO_ON, array( $key ) );
	if ( $made['todo'] ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, GO_ON, array( $key ) );
	}
	if ( $before !== $made['user'] ) {
		wp_set_current_user( $before );
	}
	return $made;
}

/**
 * Makes one copy, or looks at the links of one.
 *
 * @param array $task Task.
 * @param array $made What there is so far. It is changed.
 */
function do_task( array $task, array &$made ) {
	if ( isset( $task['links'] ) ) {
		$new = isset( $made['map'][ $task['links'] ] ) ? $made['map'][ $task['links'] ] : 0;
		if ( $new && get_post( $new ) ) {
			link_together( $new, $made['map'] );
		}
		if ( ! isset( $made['todo'][0]['links'] ) ) {
			// The last one. Only now each copy is as it will be found, with those below it.
			foreach ( $made['ids'] as $id => $print ) {
				$made['ids'][ $id ] = fingerprint( $id );
			}
		}
		return;
	}
	$post    = get_post( $task['post'] );
	$choices = isset( $task['choices'] ) ? $task['choices'] : array();
	if ( ! can_duplicate( $post ) || ( ! empty( $task['under'] ) && ! isset( $made['map'][ $post->post_parent ] ) ) ) {
		++$made['skipped']; // Without the one above it, a copy would end up under the original.
		return;
	}
	if ( ! empty( $task['under'] ) ) {
		$choices['title']  = $post->post_title; // The page above says already that it is a copy.
		$choices['parent'] = $made['map'][ $post->post_parent ];
	}
	$new = duplicate( $post, $choices );
	if ( is_wp_error( $new ) ) {
		$made['errors'][] = plain( $post ) . ': ' . $new->get_error_message();
		return;
	}
	$made['map'][ $post->ID ] = $new;
	$made['ids'][ $new ]      = fingerprint( $new );
}
