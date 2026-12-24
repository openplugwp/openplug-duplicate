<?php
/**
 * In the editors: Duplicate, and what a copy still has of its original, said before it goes online.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

add_action( 'enqueue_block_editor_assets', __NAMESPACE__ . '\\enqueue_editor' );
add_action( 'post_submitbox_misc_actions', __NAMESPACE__ . '\\show_in_box' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_classic' );

/**
 * Loads our part of the block editor.
 */
function enqueue_editor() {
	$post   = get_post();
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $post instanceof \WP_Post || ! $screen || 'post' !== $screen->base || ! current_user_can( 'edit_post', $post->ID ) ) {
		return;
	}
	$data = editor_data( $post );
	if ( ! $data ) {
		return;
	}
	wp_enqueue_script( 'openplug-duplicate-editor', plugins_url( 'assets/editor.js', __DIR__ ), array( 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-blocks', 'wp-api-fetch', 'wp-notices' ), VERSION, true );
	wp_add_inline_script( 'openplug-duplicate-editor', 'window.openplugDuplicate = ' . wp_json_encode( $data ) . ';', 'before' );
}

/**
 * What the editor needs to know about the post it opens.
 *
 * @param \WP_Post $post Post.
 * @return array Empty when there is nothing to show.
 */
function editor_data( $post ) {
	$data = array();
	$like = $post;
	if ( 'auto-draft' === $post->post_status ) {
		// A new post can be duplicated after its first save, which doesn't reload the page.
		$like              = clone $post;
		$like->post_status = 'draft';
	}
	if ( can_duplicate( $like ) ) {
		$data['duplicate'] = array(
			'url'   => click_url( $post ),
			'label' => __( 'Duplicate', 'openplug-duplicate' ),
		);
	}
	$page = to_replace( $post->ID );
	$from = $page ? null : original( $post->ID );
	if ( $page ) {
		$data['version'] = array(
			'id'      => $post->ID,
			'title'   => __( 'New version', 'openplug-duplicate' ),
			'text'    => what_will_happen( $post, $page ),
			'warning' => changed_since( $post->ID, $page ),
			'see'     => array( get_permalink( $page ), __( 'See the page online', 'openplug-duplicate' ) ),
			'button'  => may_replace( $page ) ? __( 'Put it online now', 'openplug-duplicate' ) : '',
			'wait'    => __( 'Putting the new version in its place…', 'openplug-duplicate' ),
			'failed'  => __( 'The site did not answer. Load this page again: if the new version is still here, it did not go online.', 'openplug-duplicate' ),
		);
	}
	if ( $from ) {
		$data['copy'] = array(
			'id'       => $post->ID,
			'title'    => __( 'Before you publish this copy', 'openplug-duplicate' ),
			/* translators: %s: title. */
			'text'     => sprintf( __( 'It was made from “%s”.', 'openplug-duplicate' ), plain( $from ) ),
			'checking' => __( 'Looking for what is left of the original…', 'openplug-duplicate' ),
			'good'     => __( 'Nothing of the original is left in the title, in the address or in the links.', 'openplug-duplicate' ),
			'fine'     => __( 'It is fine as it is', 'openplug-duplicate' ),
			'online'   => __( 'Look at this copy again:', 'openplug-duplicate' ),
			'fixed'    => __( 'Corrected. Press Save to put it online.', 'openplug-duplicate' ),
		);
	}
	$story = now_told();
	if ( $story ) {
		$data['story'] = array(
			'type'  => $story['type'],
			'text'  => $story['text'],
			'links' => array_values( array_diff_key( $story['links'], array( 'edit' => 1 ) ) ), // It is already open.
		);
	}
	return $data;
}

/**
 * Whether this is the page of the classic editor.
 *
 * @return bool
 */
function in_classic() {
	$screen = get_current_screen();
	return $screen && 'post' === $screen->base && ! $screen->is_block_editor();
}

/**
 * Loads the script of the classic editor.
 */
function enqueue_classic() {
	if ( in_classic() && get_post() && original( get_post()->ID ) ) {
		load_assets();
	}
}

/**
 * In the Publish box of the classic editor: what is left of the original.
 *
 * @param \WP_Post $post Post.
 */
function show_in_box( $post ) {
	$page = to_replace( $post->ID );
	if ( $page ) {
		/* translators: %s: title, with a link. */
		echo '<div class="misc-pub-section openplug-duplicate-box"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span> ' . sprintf( esc_html__( 'New version of %s', 'openplug-duplicate' ), linked( $page ) ) . '<p>' . esc_html( what_will_happen( $post, $page ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped by linked().
		$changed = changed_since( $post->ID, $page );
		echo $changed ? '<p><strong>' . esc_html( $changed ) . '</strong></p></div>' : '</div>';
		return;
	}
	$from = original( $post->ID );
	if ( ! $from ) {
		return;
	}
	/* translators: %s: title, with a link. */
	echo '<div class="misc-pub-section openplug-duplicate-box"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span> ' . sprintf( esc_html__( 'Copy of %s', 'openplug-duplicate' ), linked( $from ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped by linked().
	$found = leftovers( $post );
	foreach ( in_words( $found ) as $what => $text ) {
		echo '<p>' . esc_html( $text ) . '<br>';
		if ( 'title' === $what ) {
			printf( '<button type="button" class="button button-small hide-if-no-js" data-openplug-title="%s">%s</button>', esc_attr( $found['title'] ), esc_html( button_for( $what ) ) );
		} else {
			printf( '<a class="button button-small" href="%s">%s</a>', esc_url( fix_url( $post, $what ) ), esc_html( button_for( $what ) ) );
		}
		printf( ' <a href="%s">%s</a></p>', esc_url( fix_url( $post, 'leave-' . $what ) ), esc_html__( 'It is fine as it is', 'openplug-duplicate' ) );
	}
	echo '</div>';
}
