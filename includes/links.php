<?php
/**
 * The addresses of what the plugin does, and Duplicate in the toolbar.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_bar_menu', __NAMESPACE__ . '\\add_admin_bar_link', 90 );

/**
 * URL that duplicates one post.
 *
 * @param \WP_Post $post Post to duplicate.
 * @return string
 */
function duplicate_url( $post ) {
	return action_url( ACTION, array( 'post' => $post->ID ), ACTION . '_' . $post->ID );
}

/**
 * URL of the window with the choices. It changes nothing, so it needs no key.
 *
 * @param \WP_Post $post Post to duplicate.
 * @return string
 */
function choose_url( $post ) {
	return action_url( ACTION . '_as', array( 'post' => $post->ID ) );
}

/**
 * What a click on "Duplicate" opens: the window with the choices, or the copy straight away.
 *
 * @param \WP_Post $post Post to duplicate.
 * @return string
 */
function click_url( $post ) {
	return asks() ? choose_url( $post ) : duplicate_url( $post );
}

/**
 * Whether the window opens at every click. Everybody can decide it for themselves, in the window.
 *
 * @return bool
 */
function asks() {
	$own = get_user_meta( get_current_user_id(), ASK, true );
	return '' === $own || false === $own ? ! empty( settings()->get( 'ask' ) ) : '1' === (string) $own;
}

/**
 * URL that removes the copies just made.
 *
 * @param string $key What remember() returned.
 * @return string
 */
function undo_url( $key ) {
	return action_url( ACTION . '_undo', array( 'made' => $key ), ACTION . '_undo_' . $key );
}

/**
 * URL that corrects one thing in a copy, or decides that it is fine.
 *
 * @param \WP_Post $post Copy.
 * @param string   $what title, address or links; the same with "leave-" before, to leave it as it is; or forget, to take the mark away.
 * @return string
 */
function fix_url( $post, $what ) {
	return action_url(
		ACTION . '_fix',
		array(
			'post' => $post->ID,
			'what' => $what,
		),
		ACTION . '_fix_' . $post->ID
	);
}

/**
 * URL that starts a new version of a page that is online, or opens the one there is.
 *
 * @param \WP_Post $post Page online.
 * @return string
 */
function rework_url( $post ) {
	return action_url( ACTION . '_rework', array( 'post' => $post->ID ), ACTION . '_rework_' . $post->ID );
}

/**
 * URL that puts a new version in its place now.
 *
 * @param \WP_Post $post New version.
 * @return string
 */
function online_url( $post ) {
	return action_url( ACTION . '_online', array( 'post' => $post->ID ), ACTION . '_online_' . $post->ID );
}

/**
 * URL that puts a page back to what it was like before its last new version.
 *
 * @param int $old Post ID of what it was like.
 * @return string
 */
function back_url( $old ) {
	return action_url( ACTION . '_back', array( 'post' => $old ), ACTION . '_back_' . $old );
}

/**
 * URL of one of our actions.
 *
 * @param string $action Action.
 * @param array  $args   Arguments.
 * @param string $nonce  Name of the key, or empty for none.
 * @return string Not escaped.
 */
function action_url( $action, array $args, $nonce = '' ) {
	$args = array( 'action' => $action ) + $args;
	if ( '' !== $nonce ) {
		$args['_wpnonce'] = wp_create_nonce( $nonce );
	}
	return add_query_arg( $args, admin_url( 'admin.php' ) );
}

/**
 * Adds "Duplicate" to the toolbar while viewing or editing one item.
 *
 * @param \WP_Admin_Bar $bar Toolbar.
 */
function add_admin_bar_link( $bar ) {
	$post = null;
	if ( is_admin() ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'post' === $screen->base && 'add' !== $screen->action ) {
			$post = get_post();
		}
	} elseif ( is_singular() ) {
		$post = get_queried_object();
	}
	if ( can_duplicate( $post ) ) {
		$bar->add_node(
			array(
				'id'    => 'openplug-duplicate',
				'title' => esc_html__( 'Duplicate', 'openplug-duplicate' ),
				'href'  => click_url( $post ),
			)
		);
		if ( ! asks() ) {
			$bar->add_node(
				array(
					'id'     => 'openplug-duplicate-as',
					'parent' => 'openplug-duplicate',
					'title'  => esc_html__( 'Duplicate as…', 'openplug-duplicate' ),
					'href'   => choose_url( $post ),
				)
			);
		}
	}
}
