<?php
/**
 * What just happened, in words, with what can be done about it.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_notices', __NAMESPACE__ . '\\show_notice' );

/**
 * What the address of this page asks to tell.
 *
 * @return array|null See story(), with the key.
 */
function now_told() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses which message of this person to show.
	$key  = isset( $_GET['openplug_made'] ) && is_string( $_GET['openplug_made'] ) ? sanitize_key( $_GET['openplug_made'] ) : '';
	$made = '' !== $key ? recall( $key ) : null;
	return $made ? story( $made, $key ) + array( 'key' => $key ) : null;
}

/**
 * Tells what happened.
 *
 * @param array  $made What was remembered.
 * @param string $key  Its key.
 * @return array{type:string,text:string,links:array[],running:bool} Plain text; each link is an address, its words and, if it asks first, the question and the answer.
 */
function story( array $made, $key ) {
	$story = array(
		'type'    => 'success',
		'text'    => '',
		'links'   => array(),
		'running' => false,
	);
	if ( isset( $made['told'] ) ) {
		if ( ! empty( $made['ids'] ) && can_undo( (int) array_key_first( $made['ids'] ) ) ) {
			$story['links']['undo'] = array( undo_url( $key ), __( 'Undo', 'openplug-duplicate' ) );
		}
		return array_merge( $story, array_intersect_key( $made, array( 'type' => 1, 'links' => 1 ) ), array( 'text' => $made['told'] ) );
	}
	$ids  = array_keys( $made['ids'] );
	$done = count( $ids );
	if ( $made['todo'] ) {
		$story['type']    = 'info';
		$story['running'] = true;
		/* translators: 1: copies made so far, 2: all of them. */
		$story['text'] = sprintf( __( 'Making the copies: %1$s of %2$s. You can leave this page: it goes on by itself.', 'openplug-duplicate' ), number_format_i18n( $done ), number_format_i18n( $made['total'] ) );
		return $story;
	}
	$text = array();
	$copy = 1 === $done ? get_post( $ids[0] ) : null;
	if ( $copy ) {
		$text[] = ready( $copy );
		$edit   = get_edit_post_link( $copy, 'raw' );
		if ( $edit ) {
			$story['links']['edit'] = array( $edit, __( 'Open the copy', 'openplug-duplicate' ) );
		}
	} elseif ( $done ) {
		/* translators: %s: number of copies. */
		$text[] = sprintf( _n( '%s copy is ready.', '%s copies are ready.', $done, 'openplug-duplicate' ), number_format_i18n( $done ) );
	}
	if ( ! empty( $made['stopped'] ) ) {
		$text[] = __( 'You stopped here: the others were not made.', 'openplug-duplicate' );
	}
	if ( $made['skipped'] ) {
		$story['type'] = 'warning';
		/* translators: %s: number of items. */
		$text[] = sprintf( _n( '%s item was not duplicated: your role does not allow it, or it is not there any more.', '%s items were not duplicated: your role does not allow it, or they are not there any more.', $made['skipped'], 'openplug-duplicate' ), number_format_i18n( $made['skipped'] ) );
	}
	if ( $made['errors'] ) {
		$story['type'] = $done ? 'warning' : 'error';
		$text          = array_merge( $text, array_slice( array_unique( $made['errors'] ), 0, 3 ) );
	}
	if ( array_filter( $ids, __NAMESPACE__ . '\\can_undo' ) ) {
		$story['links']['undo'] = array( undo_url( $key ), __( 'Undo', 'openplug-duplicate' ) );
	}
	$story['text'] = $text ? implode( ' ', $text ) : __( 'No copy was made.', 'openplug-duplicate' );
	return $story;
}

/**
 * Says that a copy is there, and who sees it.
 *
 * @param \WP_Post $copy Copy.
 * @return string
 */
function ready( $copy ) {
	$words = array(
		/* translators: %s: title. */
		'draft'   => __( '“%s” is ready. It is a draft: nobody sees it until you publish it.', 'openplug-duplicate' ),
		/* translators: %s: title. */
		'pending' => __( '“%s” is ready, and waits for review.', 'openplug-duplicate' ),
		/* translators: %s: title. */
		'private' => __( '“%s” is ready. It is private: only editors and administrators see it.', 'openplug-duplicate' ),
	);
	/* translators: %s: title. */
	return sprintf( isset( $words[ $copy->post_status ] ) ? $words[ $copy->post_status ] : __( '“%s” is ready.', 'openplug-duplicate' ), plain( $copy ) );
}

/**
 * Shows it in the lists, in the editors and on our page.
 */
function show_notice() {
	$screen = get_current_screen();
	if ( ! $screen || ! ( in_array( $screen->base, array( 'edit', 'post' ), true ) || settings()->is_here() ) || ( 'post' === $screen->base && $screen->is_block_editor() ) ) {
		return; // The block editor shows it in its own way.
	}
	$story = now_told();
	if ( ! $story ) {
		return;
	}
	printf(
		'<div class="notice notice-%s%s"%s><p><span role="status">%s</span>',
		esc_attr( $story['type'] ),
		$story['running'] ? '' : ' is-dismissible',
		$story['running'] ? ' data-openplug-made="' . esc_attr( $story['key'] ) . '" data-openplug-key="' . esc_attr( wp_create_nonce( ACTION . '_undo_' . $story['key'] ) ) . '"' : '',
		esc_html( $story['text'] )
	);
	foreach ( $story['links'] as $link ) {
		printf(
			' <a class="button button-small" href="%s"%s>%s</a>',
			esc_url( $link[0] ),
			isset( $link[2] ) ? ' data-openplug-confirm="' . esc_attr( $link[2] ) . '" data-openplug-yes="' . esc_attr( $link[3] ) . '"' : '',
			esc_html( $link[1] )
		);
	}
	if ( $story['running'] ) {
		echo ' <button type="button" class="button button-small hide-if-no-js" data-openplug-stop>' . esc_html__( 'Stop', 'openplug-duplicate' ) . '</button>';
	}
	echo '</p></div>';
}
