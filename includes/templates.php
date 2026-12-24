<?php
/**
 * Start from a template: any page can be marked as one, and new pages are made from it with a click.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

// Custom field of ours, on what is a template.
const TEMPLATE = '_openplug_duplicate_template';

add_action( 'admin_bar_menu', __NAMESPACE__ . '\\add_new_from_template', 100 );
add_action( 'admin_action_' . ACTION . '_new', __NAMESPACE__ . '\\show_templates' );
add_action( 'wp_ajax_' . ACTION . '_new', __NAMESPACE__ . '\\show_templates' );
add_action( 'admin_action_' . ACTION . '_from', __NAMESPACE__ . '\\handle_from_template' );
add_action( 'wp_ajax_' . ACTION . '_from', __NAMESPACE__ . '\\handle_from_template' );
add_action( 'admin_action_' . ACTION . '_template', __NAMESPACE__ . '\\handle_template' );

/**
 * Whether the current person decides what is a template: everybody who writes will see it.
 *
 * @param \WP_Post|null $post Post.
 * @return bool
 */
function can_set_template( $post ) {
	return can_duplicate( $post ) && current_user_can( get_post_type_object( $post->post_type )->cap->edit_others_posts ) && ! get_post_meta( $post->ID, REPLACES, true );
}

/**
 * Whether the current person can start something new from a template. They may not be able to open the
 * template itself: who marked it chose to give it to everybody who writes.
 *
 * @param \WP_Post|null $post Template.
 * @return bool
 */
function can_start_from( $post ) {
	return may_use() && $post instanceof \WP_Post && 'trash' !== $post->post_status && get_post_meta( $post->ID, TEMPLATE, true ) && in_array( $post->post_type, supported_post_types(), true ) && current_user_can( get_post_type_object( $post->post_type )->cap->create_posts );
}

/**
 * The templates of a post type, or of all of them, by title.
 *
 * @param string $type Post type, or empty.
 * @return \WP_Post[]
 */
function templates( $type = '' ) {
	static $all = null;
	if ( null === $all ) {
		$all = get_posts(
			array(
				'post_type'        => supported_post_types() ? supported_post_types() : array( 'none' ),
				'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'numberposts'      => 100,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'meta_key'         => TEMPLATE, // phpcs:ignore WordPress.DB.SlowDBQuery -- A few rows, found by an indexed key.
				'suppress_filters' => false, // In the language of the page, on sites with more than one.
				'update_post_term_cache' => false, // It is on every page of the dashboard: only what the menu shows.
			)
		);
	}
	return '' === $type ? $all : array_values( wp_list_filter( $all, array( 'post_type' => $type ) ) );
}

/**
 * URL of the choice of a template. It changes nothing, so it needs no key.
 *
 * @param string $type Post type.
 * @return string
 */
function new_url( $type ) {
	return action_url( ACTION . '_new', array( 'type' => $type ) );
}

/**
 * URL that makes a post a template, or an ordinary one again.
 *
 * @param \WP_Post $post Post.
 * @param bool     $on   Whether it becomes a template.
 * @return string
 */
function template_url( $post, $on ) {
	return action_url(
		ACTION . '_template',
		array(
			'post' => $post->ID,
			'on'   => $on ? 1 : 0,
		),
		ACTION . '_template_' . $post->ID
	);
}

/**
 * The words of the link: they name what is made, as WordPress does.
 *
 * @param string $type Post type.
 * @return string
 */
function new_label( $type ) {
	/* translators: %s: content type, such as Page. */
	return sprintf( __( '%s from a template', 'openplug-duplicate' ), get_post_type_object( $type )->labels->singular_name );
}

/**
 * Adds the templates to "New" in the toolbar, for the types that have some.
 *
 * @param \WP_Admin_Bar $bar Toolbar.
 */
function add_new_from_template( $bar ) {
	if ( ! may_use() || ! $bar->get_node( 'new-content' ) ) {
		return;
	}
	foreach ( array_unique( wp_list_pluck( templates(), 'post_type' ) ) as $type ) {
		if ( current_user_can( get_post_type_object( $type )->cap->create_posts ) ) {
			$bar->add_node(
				array(
					'parent' => 'new-content',
					'id'     => 'openplug-new-' . $type,
					'title'  => esc_html( new_label( $type ) ),
					'href'   => new_url( $type ),
				)
			);
		}
	}
}

/**
 * Prints the choice of a template, alone for the lists or as a page.
 */
function show_templates() {
	$type = sanitize_key( asked( 'type' ) );
	if ( ! may_use() || ! in_array( $type, supported_post_types(), true ) || ! current_user_can( get_post_type_object( $type )->cap->create_posts ) ) {
		refuse( __( 'You are not allowed to make new items of this type.', 'openplug-duplicate' ), 403 );
	}
	if ( wp_doing_ajax() ) {
		ob_start();
		print_templates( $type );
		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}
	print_page( new_label( $type ), $type, __NAMESPACE__ . '\\print_templates', $type );
}

/**
 * Prints the choice of a template and the title of the new page.
 *
 * @param string $type Post type.
 */
function print_templates( $type ) {
	$all = array_filter( templates( $type ), __NAMESPACE__ . '\\can_start_from' );
	echo '<form method="post" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="openplug-duplicate-window"><h1 id="openplug-duplicate-title">' . esc_html( new_label( $type ) ) . '</h1>';
	$back = '<a class="button" href="' . esc_url( came_from() ? came_from() : admin_url( 'edit.php?post_type=' . $type ) ) . '" data-openplug-cancel>' . esc_html__( 'Cancel', 'openplug-duplicate' ) . '</a>';
	if ( ! $all ) {
		echo '<p>' . esc_html__( 'There is no template yet. To make one, click “Duplicate” on something you have already written, then “Use it as a template”.', 'openplug-duplicate' ) . '</p><p class="openplug-dialog-buttons">' . $back . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
		return;
	}
	echo '<input type="hidden" name="action" value="' . esc_attr( ACTION . '_from' ) . '">';
	wp_nonce_field( ACTION . '_from', '_wpnonce', false );
	echo '<p><label for="openplug-copy-title">' . esc_html__( 'Title of the new one', 'openplug-duplicate' ) . '</label><input type="text" id="openplug-copy-title" name="title" value="" autocomplete="off"></p>';
	echo '<fieldset><legend>' . esc_html__( 'Start from', 'openplug-duplicate' ) . '</legend>';
	foreach ( array_values( $all ) as $place => $post ) {
		printf( '<p><label><input type="radio" name="post" value="%d"%s required> %s</label></p>', (int) $post->ID, checked( 0, $place, false ), esc_html( plain( $post ) ) );
	}
	echo '</fieldset><p class="openplug-wrong" role="alert" hidden></p><p class="openplug-dialog-buttons">' . $back . ' <button type="submit" class="button button-primary">' . esc_html__( 'Make the draft', 'openplug-duplicate' ) . '</button></p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
}

/**
 * Makes a draft from a template, and opens it.
 */
function handle_from_template() {
	verify( ACTION . '_from' );
	$post = get_post( absint( asked( 'post' ) ) );
	if ( ! can_start_from( $post ) ) {
		refuse( __( 'This template is not there any more, or you may not use it. Choose another.', 'openplug-duplicate' ), 403 );
	}
	$title = trim( asked( 'title' ) );
	$new   = duplicate(
		$post,
		array(
			'title'  => $title, // Empty is fine: whoever writes gives it one, as with any new page.
			'status' => 'draft',
			'author' => get_current_user_id(),
			'mark'   => false,
		)
	);
	if ( is_wp_error( $new ) ) {
		refuse( $new->get_error_message(), 500 );
	}
	link_together( $new, array( $post->ID => $new ) );
	$key = remember(
		array(
			/* translators: %s: title of a template. */
			'told'  => sprintf( __( 'A new draft, made from “%s”. The template has not changed.', 'openplug-duplicate' ), plain( $post ) ),
			'type'  => 'success',
			'ids'   => array( $new => fingerprint( $new ) ),
			'todo'  => array(),
		)
	);
	note_copies( $key );
	$url = get_edit_post_link( $new, 'raw' );
	$url = add_query_arg( 'openplug_made', $key, $url ? $url : list_url( $post->post_type ) );
	if ( wp_doing_ajax() ) {
		wp_send_json_success( array( 'url' => $url ) );
	}
	wp_safe_redirect( $url );
	exit;
}

/**
 * Makes a post a template, or an ordinary one again.
 */
function handle_template() {
	$id = absint( asked( 'post' ) );
	verify( ACTION . '_template_' . $id );
	$post = get_post( $id );
	if ( ! can_set_template( $post ) ) {
		refuse( __( 'Only who can edit the work of others decides what is a template. Nothing has changed.', 'openplug-duplicate' ), 403 );
	}
	$back = came_from() ? came_from() : list_url( $post->post_type );
	History::way( 'openplug-duplicate/set-template', array( 'id' => $id, 'on' => '1' !== asked( 'on' ) ), array(), array( 'post-' . $id => $post->post_title ) );
	History::note( '1' === asked( 'on' ) ? __( 'Page made a template', 'openplug-duplicate' ) : __( 'Not a template any more', 'openplug-duplicate' ), null, array( 'url' => $back ) );
	if ( '1' === asked( 'on' ) ) {
		update_post_meta( $id, TEMPLATE, 1 );
		/* translators: 1: title, 2: words of the menu, such as “Page from a template”. */
		tell_there( sprintf( __( '“%1$s” is a template now. To start from it, choose “%2$s” under “New” in the toolbar, or above the list.', 'openplug-duplicate' ), plain( $post ), new_label( $post->post_type ) ), 'success', $back );
	}
	delete_post_meta( $id, TEMPLATE );
	/* translators: %s: title. */
	tell_there( sprintf( __( '“%s” is not a template any more. The page itself is still there.', 'openplug-duplicate' ), plain( $post ) ), 'success', $back );
}
