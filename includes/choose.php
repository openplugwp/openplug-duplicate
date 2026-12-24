<?php
/**
 * The small window that asks what the copy is like: title, address and status, and what few people need below.
 *
 * In the lists it opens over them. Everywhere else, and without JavaScript, it is a page.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_action_' . ACTION . '_as', __NAMESPACE__ . '\\show_window' );
add_action( 'wp_ajax_' . ACTION . '_as', __NAMESPACE__ . '\\show_window' );

/**
 * Prints the window, alone for the lists or as a page.
 */
function show_window() {
	$post = get_post( absint( asked( 'post' ) ) );
	if ( ! can_duplicate( $post ) ) {
		refuse( __( 'You are not allowed to duplicate this item. Nothing has changed.', 'openplug-duplicate' ), 403 );
	}
	if ( wp_doing_ajax() ) {
		ob_start();
		print_window( $post );
		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}
	/* translators: %s: title. */
	print_page( sprintf( __( 'Duplicate “%s”', 'openplug-duplicate' ), plain( $post ) ), $post->post_type, __NAMESPACE__ . '\\print_window', $post );
}

/**
 * Prints a page of the dashboard with one of our windows in it, and ends.
 *
 * @param string   $name Title of the page.
 * @param string   $type Post type it is about, for the menu.
 * @param callable $body Prints the window.
 * @param mixed    $what What it takes.
 */
function print_page( $name, $type, $body, $what ) {
	global $title, $parent_file, $submenu_file, $typenow;
	// phpcs:disable WordPress.WP.GlobalVariablesOverride -- How a page of the dashboard says its title and its place in the menu.
	$title        = $name;
	$typenow      = $type;
	$parent_file  = 'post' === $type ? 'edit.php' : 'edit.php?post_type=' . $type;
	$submenu_file = $parent_file;
	// phpcs:enable
	add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\load_assets' );
	require_once ABSPATH . 'wp-admin/admin-header.php';
	echo '<div class="wrap openplug openplug-duplicate-page"><div class="card">';
	call_user_func( $body, $what );
	echo '</div></div>';
	require_once ABSPATH . 'wp-admin/admin-footer.php';
	exit;
}

/**
 * Statuses the current person can give to a copy.
 *
 * @param string $type Post type.
 * @return array Status => what it means.
 */
function statuses( $type ) {
	$all = array(
		'draft'   => __( 'Draft: nobody sees it until you publish it', 'openplug-duplicate' ),
		'pending' => __( 'Pending review: an editor will look at it', 'openplug-duplicate' ),
		'private' => __( 'Private: online, for editors and administrators only', 'openplug-duplicate' ),
	);
	if ( ! current_user_can( get_post_type_object( $type )->cap->publish_posts ) ) {
		unset( $all['private'] );
	}
	return $all;
}

/**
 * Prints the window.
 *
 * @param \WP_Post $post Post to duplicate.
 */
function print_window( $post ) {
	$status  = settings()->get( 'status' );
	$address = is_post_type_viewable( $post->post_type ) && get_option( 'permalink_structure' );

	echo '<form method="post" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="openplug-duplicate-window">';
	/* translators: %s: title. */
	echo '<h1 id="openplug-duplicate-title">' . esc_html( sprintf( __( 'Duplicate “%s”', 'openplug-duplicate' ), plain( $post ) ) ) . '</h1>';
	echo '<input type="hidden" name="action" value="' . esc_attr( ACTION ) . '"><input type="hidden" name="post" value="' . (int) $post->ID . '"><input type="hidden" name="window" value="1"><input type="hidden" name="from" value="' . esc_url( came_from() ) . '">';
	wp_nonce_field( ACTION . '_' . $post->ID, '_wpnonce', false );

	echo '<p><label for="openplug-copy-title">' . esc_html__( 'Title of the copy', 'openplug-duplicate' ) . '</label><input type="text" id="openplug-copy-title" name="title" value="' . esc_attr( html_entity_decode( copy_title( $post ), ENT_QUOTES, 'UTF-8' ) ) . '" autocomplete="off"></p>';
	if ( $address ) {
		echo '<p><label for="openplug-copy-slug">' . esc_html__( 'Address', 'openplug-duplicate' ) . '</label><input type="text" id="openplug-copy-slug" name="slug" value="" autocomplete="off" spellcheck="false" placeholder="' . esc_attr__( 'Made from the title when you publish', 'openplug-duplicate' ) . '" aria-describedby="openplug-copy-slug-help"><span class="description" id="openplug-copy-slug-help">' . esc_html__( 'Only the last part, such as about-us. You can leave it empty.', 'openplug-duplicate' ) . '</span></p>';
	}
	echo '<p><label for="openplug-copy-status">' . esc_html__( 'Status', 'openplug-duplicate' ) . '</label><select id="openplug-copy-status" name="status">';
	foreach ( statuses( $post->post_type ) as $value => $text ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $value, $status, false ), esc_html( $text ) );
	}
	echo '</select></p>';

	$below = count( pages_below( $post ) );
	if ( $below ) {
		/* translators: %s: number of pages. */
		echo '<p><label><input type="checkbox" name="below" value="1"> ' . esc_html( sprintf( _n( 'With the %s page below it', 'With the %s pages below it', $below, 'openplug-duplicate' ), number_format_i18n( $below ) ) ) . '</label><span class="description">' . esc_html__( 'They keep their places, and the links from one to the other lead to the copies.', 'openplug-duplicate' ) . '</span></p>';
	}

	$types = types_for( $post );
	if ( $types ) {
		echo '<details class="openplug-more"><summary>' . esc_html__( 'Another content type', 'openplug-duplicate' ) . '</summary>';
		echo '<p><label for="openplug-copy-type">' . esc_html__( 'Type of the copy', 'openplug-duplicate' ) . '</label><select id="openplug-copy-type" name="type" aria-describedby="openplug-copy-type-help">';
		foreach ( $types as $name => $text ) {
			printf( '<option value="%s">%s</option>', esc_attr( $name ), esc_html( $text ) );
		}
		echo '</select><span class="description" id="openplug-copy-type-help">' . esc_html__( 'To turn a post into a page, or a page into a post. Categories, tags and template stay only if the other type has them too. The original stays where it is: when the copy is online, move it to the Trash if you do not need it.', 'openplug-duplicate' ) . '</span></p></details>';
	}

	echo '<details class="openplug-more"><summary>' . esc_html__( 'Many versions, from a list', 'openplug-duplicate' ) . '</summary>';
	echo '<p>' . esc_html__( 'For pages that differ in one word, such as the name of a city: one copy for each line, with the word already changed in the title and in the text. The title above is not used.', 'openplug-duplicate' ) . '</p>';
	echo '<p><label for="openplug-copy-word">' . esc_html__( 'Word that changes, as it is written in this page', 'openplug-duplicate' ) . '</label><input type="text" id="openplug-copy-word" name="word" value="" autocomplete="off" placeholder="' . esc_attr__( 'Such as London', 'openplug-duplicate' ) . '"></p>';
	echo '<p><label for="openplug-copy-list">' . esc_html__( 'What it becomes, one for each line', 'openplug-duplicate' ) . '</label><textarea id="openplug-copy-list" name="list" rows="4"></textarea></p></details>';

	echo '<p class="openplug-duplicate-ask"><label><input type="checkbox" name="ask" value="1"' . checked( asks(), true, false ) . '> ' . esc_html__( 'Show this window every time I click Duplicate', 'openplug-duplicate' ) . '</label></p>';
	echo '<p class="openplug-wrong" role="alert" hidden></p>';
	$back = came_from() ? came_from() : list_url( $post->post_type );
	echo '<p class="openplug-dialog-buttons"><a class="button" href="' . esc_url( $back ) . '" data-openplug-cancel>' . esc_html__( 'Cancel', 'openplug-duplicate' ) . '</a> <button type="submit" class="button button-primary">' . esc_html__( 'Duplicate', 'openplug-duplicate' ) . '</button></p>';
	if ( can_set_template( $post ) ) {
		$is = (bool) get_post_meta( $post->ID, TEMPLATE, true );
		echo '<p class="openplug-duplicate-also"><a href="' . esc_url( add_query_arg( 'from', rawurlencode( $back ), template_url( $post, ! $is ) ) ) . '">' . ( $is ? esc_html__( 'It is a template: make it an ordinary one again', 'openplug-duplicate' ) : esc_html__( 'Use it as a template', 'openplug-duplicate' ) ) . '</a> <span class="description">' . ( $is ? esc_html__( 'The page itself stays as it is.', 'openplug-duplicate' ) : esc_html__( 'Everybody who writes here will be able to start a new one from it.', 'openplug-duplicate' ) ) . '</span></p>';
	}
	echo '</form>';
}

/**
 * The tasks for what was chosen in the window.
 *
 * @param \WP_Post $post    Post to duplicate.
 * @param array    $choices As from window_choices().
 * @return array[]|\WP_Error For start().
 */
function window_tasks( $post, array $choices ) {
	if ( '' !== trim( asked( 'word' ) . asked( 'list' ) ) ) {
		return '' !== asked( 'below' ) ? new \WP_Error( 'openplug_duplicate', __( 'Choose one of the two: with the pages below it, or many versions from a list. Nothing was made.', 'openplug-duplicate' ) ) : many_tasks( $post, $choices, asked( 'word' ), asked( 'list' ) );
	}
	if ( '' !== asked( 'below' ) && isset( $choices['type'] ) ) {
		return new \WP_Error( 'openplug_duplicate', __( 'Choose one of the two: with the pages below it, or another content type. Nothing was made.', 'openplug-duplicate' ) );
	}
	if ( '' !== asked( 'below' ) ) {
		return tree_tasks( $post, $choices );
	}
	return array(
		array(
			'post'    => $post->ID,
			'choices' => $choices,
		),
	);
}

/**
 * What was chosen in the window, for duplicate().
 *
 * @param \WP_Post $post Post to duplicate.
 * @return array
 */
function window_choices( $post ) {
	$title = trim( asked( 'title' ) );
	// As the window showed it: not a title of who may not write HTML, but the one that was already there.
	$choices = html_entity_decode( copy_title( $post ), ENT_QUOTES, 'UTF-8' ) === $title ? array() : array( 'title' => $title );
	if ( '' !== asked( 'slug' ) ) {
		$choices['slug'] = sanitize_title( asked( 'slug' ) );
	}
	if ( isset( statuses( $post->post_type )[ asked( 'status' ) ] ) ) {
		$choices['status'] = asked( 'status' );
	}
	if ( isset( types_for( $post )[ asked( 'type' ) ] ) && asked( 'type' ) !== $post->post_type ) {
		$choices['type'] = asked( 'type' );
	}
	return $choices;
}
