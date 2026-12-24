<?php
/**
 * What happens at each click: duplicate, go on, undo, correct.
 *
 * Every request works as a normal link or form. The lists send the same ones in the background, and get an answer to show in place.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_action_' . ACTION, __NAMESPACE__ . '\\handle_duplicate' );
add_action( 'wp_ajax_' . ACTION, __NAMESPACE__ . '\\handle_duplicate' );
add_action( 'wp_ajax_' . ACTION . '_go_on', __NAMESPACE__ . '\\handle_go_on' );
add_action( 'admin_action_' . ACTION . '_undo', __NAMESPACE__ . '\\handle_undo' );
add_action( 'wp_ajax_' . ACTION . '_undo', __NAMESPACE__ . '\\handle_undo' );
add_action( 'admin_action_' . ACTION . '_fix', __NAMESPACE__ . '\\handle_fix' );
add_action( 'admin_action_' . ACTION . '_rework', __NAMESPACE__ . '\\handle_rework' );
add_action( 'admin_action_' . ACTION . '_online', __NAMESPACE__ . '\\handle_online' );
add_action( 'admin_action_' . ACTION . '_back', __NAMESPACE__ . '\\handle_back' );
add_filter( 'removable_query_args', __NAMESPACE__ . '\\removable_query_args' );

/**
 * A value of the request, as text.
 *
 * @param string $name Name.
 * @return string Unslashed, not cleaned.
 */
function asked( $name ) {
	// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Each handler checks its own key first, and cleans what it uses.
	return isset( $_REQUEST[ $name ] ) && is_string( $_REQUEST[ $name ] ) ? wp_check_invalid_utf8( wp_unslash( $_REQUEST[ $name ] ) ) : '';
}

/**
 * Stops a request that did not come from one of our links or forms.
 *
 * @param string $nonce Name of the key.
 */
function verify( $nonce ) {
	if ( ! wp_verify_nonce( asked( '_wpnonce' ), $nonce ) ) {
		refuse( __( 'This page was open for too long. Load it again and repeat: nothing has changed.', 'openplug-duplicate' ), 403 );
	}
}

/**
 * Ends a request that can't be done, saying why.
 *
 * @param string $message Plain text.
 * @param int    $code    HTTP status.
 */
function refuse( $message, $code = 400 ) {
	if ( wp_doing_ajax() ) {
		wp_send_json_error( array( 'message' => $message ), $code );
	}
	wp_die(
		esc_html( $message ),
		'',
		array(
			'response'  => (int) $code,
			'back_link' => true,
		)
	);
}

/**
 * The page the request came from, when it is one of the dashboard.
 *
 * @return string Address without old messages, or empty.
 */
function came_from() {
	$from = asked( 'from' ); // The window keeps the page it was opened from.
	$from = '' !== $from ? wp_validate_redirect( esc_url_raw( $from ), '' ) : (string) wp_get_referer();
	return 0 === strpos( $from, admin_url() ) ? remove_query_arg( wp_removable_query_args(), $from ) : '';
}

/**
 * Whether the request came from a list.
 *
 * @return bool
 */
function from_list() {
	return strtok( came_from(), '?' ) === admin_url( 'edit.php' );
}

/**
 * Address of the list of a post type: the one the request came from, with its filters and page, when it is the same.
 *
 * @param string $type Post type.
 * @return string
 */
function list_url( $type ) {
	if ( from_list() ) {
		$query = array();
		wp_parse_str( (string) wp_parse_url( came_from(), PHP_URL_QUERY ), $query );
		if ( $type === ( isset( $query['post_type'] ) ? $query['post_type'] : 'post' ) ) {
			return came_from();
		}
	}
	return add_query_arg( 'post_type', $type, admin_url( 'edit.php' ) );
}

/**
 * Duplicates one post, from a link or from the window.
 */
function handle_duplicate() {
	$id = absint( asked( 'post' ) );
	verify( ACTION . '_' . $id );
	$post = get_post( $id );
	if ( ! can_duplicate( $post ) ) {
		refuse( __( 'You are not allowed to duplicate this item. Nothing has changed.', 'openplug-duplicate' ), 403 );
	}
	$tasks = array( array( 'post' => $id ) );
	if ( '' !== asked( 'window' ) ) {
		$tasks = window_tasks( $post, window_choices( $post ) );
		if ( is_wp_error( $tasks ) ) {
			refuse( $tasks->get_error_message() );
		}
		$ask = '' !== asked( 'ask' );
		if ( asks() !== $ask ) {
			update_user_meta( get_current_user_id(), ASK, $ask ? '1' : '0' );
		}
	}
	answer( start( $tasks ), $post );
}

/**
 * Goes to what was just made, or tells it to the list that asked.
 *
 * @param string   $key  Key, from start().
 * @param \WP_Post $post Original.
 */
function answer( $key, $post ) {
	$made = recall( $key );
	$ids  = array_keys( $made['ids'] );
	if ( ! $ids && ! $made['todo'] ) {
		refuse( $made['errors'] ? $made['errors'][0] : __( 'You are not allowed to duplicate this item. Nothing has changed.', 'openplug-duplicate' ), $made['errors'] ? 500 : 403 );
	}
	$one  = 1 === count( $ids ) && ! $made['todo'] && ! $made['skipped'] && ! $made['errors'] ? get_post( $ids[0] ) : null;
	note_copies( $key );
	$type = $ids ? get_post_type( $ids[0] ) : $post->post_type;
	$url  = list_url( $type );
	$open = $one && ( 'list' !== settings()->get( 'after' ) || ! from_list() ) ? get_edit_post_link( $one, 'raw' ) : '';
	$told = array( 'url' => add_query_arg( 'openplug_made', $key, $open ? $open : $url ) );

	if ( ! wp_doing_ajax() ) {
		wp_safe_redirect( $told['url'] );
		exit;
	}
	if ( $one && ! $open && $type === $post->post_type ) {
		$told += array(
			'id'    => $one->ID,
			'after' => $post->ID,
			'row'   => row( $one ),
			'text'  => story( $made, $key )['text'],
			'undo'  => can_undo( $one->ID ) ? undo_url( $key ) : '',
		);
	}
	wp_send_json_success( $told );
}

/**
 * The row of a post, as the list prints it.
 *
 * @param \WP_Post $post Post.
 * @return string
 */
function row( $post ) {
	$GLOBALS['mode'] = 'excerpt' === get_user_setting( 'posts_list_mode', 'list' ) ? 'excerpt' : 'list'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- As WordPress does after Quick Edit.
	$level           = is_post_type_hierarchical( $post->post_type ) ? count( get_post_ancestors( $post ) ) : 0;
	$table           = _get_list_table( 'WP_Posts_List_Table', array( 'screen' => 'edit-' . $post->post_type ) );
	ob_start();
	$table->display_rows( array( $post ), $level );
	return (string) ob_get_clean();
}

/**
 * Does some more copies, while the page that shows them is open. Or stops.
 */
function handle_go_on() {
	$key = asked( 'made' );
	verify( ACTION . '_undo_' . $key );
	$made = recall( $key );
	if ( ! $made || ! isset( $made['ids'] ) ) {
		refuse( __( 'Nothing is known about these copies any more. Look at the list: those already made are there.', 'openplug-duplicate' ), 404 );
	}
	if ( '' !== asked( 'stop' ) ) {
		// No more copies. The links between those already made are still looked at.
		$made['todo']    = array_values( array_filter( $made['todo'], static function ( $task ) {
			return isset( $task['links'] );
		} ) );
		$made['stopped'] = true;
		keep( $key, $made );
		wp_clear_scheduled_hook( GO_ON, array( $key ) );
	}
	$made = go_on( $key, 5 );
	wp_send_json_success(
		array(
			'left' => count( $made['todo'] ),
			'done' => count( $made['ids'] ),
			'text' => story( $made, $key )['text'],
		)
	);
}

/**
 * Takes away the copies just made.
 */
function handle_undo() {
	$key = asked( 'made' );
	verify( ACTION . '_undo_' . $key );
	$made = recall( $key );
	if ( ! $made || empty( $made['ids'] ) ) {
		refuse( __( 'It is too late to undo this. The copies are still there: move to the Trash those you do not need.', 'openplug-duplicate' ), 404 );
	}
	$made['todo'] = array();
	keep( $key, $made );
	wp_clear_scheduled_hook( GO_ON, array( $key ) );
	$type = get_post_type( (int) array_key_first( $made['ids'] ) );
	$done = undo( $made['ids'] );
	delete_transient( 'openplug_duplicate_' . $key );

	$gone = count( $done['gone'] );
	$kept = count( $done['kept'] );
	$text = array();
	if ( 1 === $gone ) {
		/* translators: %s: title. */
		$text[] = sprintf( __( '“%s” is gone. The original has not changed.', 'openplug-duplicate' ), reset( $done['gone'] ) );
	} elseif ( $gone ) {
		/* translators: %s: number of copies. */
		$text[] = sprintf( _n( '%s copy is gone. The originals have not changed.', '%s copies are gone. The originals have not changed.', $gone, 'openplug-duplicate' ), number_format_i18n( $gone ) );
	}
	if ( $kept ) {
		/* translators: %s: number of copies. */
		$text[] = sprintf( _n( '%s copy stays, because somebody already worked on it or is working on it now. If you do not need it, move it to the Trash.', '%s copies stay, because somebody already worked on them or is working on them now. If you do not need them, move them to the Trash.', $kept, 'openplug-duplicate' ), number_format_i18n( $kept ) );
	}
	$text = $text ? implode( ' ', $text ) : __( 'The copy was already gone.', 'openplug-duplicate' );
	if ( wp_doing_ajax() ) {
		wp_send_json_success(
			array(
				'text' => $text,
				'gone' => array_keys( $done['gone'] ),
				'kept' => $done['kept'],
			)
		);
	}
	tell_there( $text, $kept ? 'warning' : 'success', list_url( $type ? $type : 'post' ) );
}

/**
 * Corrects what a copy still has of its original, or takes note that it is fine.
 */
function handle_fix() {
	$id   = absint( asked( 'post' ) );
	$what = sanitize_key( asked( 'what' ) );
	verify( ACTION . '_fix_' . $id );
	$post = get_post( $id );
	if ( ! $post || ! current_user_can( 'edit_post', $id ) ) {
		refuse( __( 'You are not allowed to change this item. Nothing has changed.', 'openplug-duplicate' ), 403 );
	}
	$back = came_from() ? came_from() : list_url( $post->post_type );
	if ( 'forget' === $what ) {
		foreach ( marks() as $mark ) {
			delete_post_meta( $id, $mark );
		}
		/* translators: %s: title. */
		tell_there( sprintf( __( '“%s” is a page of its own now: it does not count as a copy any more.', 'openplug-duplicate' ), plain( $post ) ), 'success', $back );
	}
	if ( 0 === strpos( $what, 'leave-' ) ) {
		it_is_fine( $id, substr( $what, 6 ) );
		/* translators: %s: title. */
		tell_there( sprintf( __( '“%s” stays as it is, and will not be mentioned again.', 'openplug-duplicate' ), plain( $post ) ), 'success', $back );
	}
	$done = correct( $post, $what );
	tell_there( is_wp_error( $done ) ? $done->get_error_message() : $done, is_wp_error( $done ) ? 'error' : 'success', $back );
}

/**
 * Starts a new version of a page that is online, and opens it.
 */
function handle_rework() {
	$id = absint( asked( 'post' ) );
	verify( ACTION . '_rework_' . $id );
	$page = get_post( $id );
	$all  = new_versions();
	if ( $page && isset( $all[ $id ] ) && get_edit_post_link( $all[ $id ], 'raw' ) ) {
		wp_safe_redirect( get_edit_post_link( $all[ $id ], 'raw' ) ); // Somebody has already started it.
		exit;
	}
	if ( ! can_rework( $page ) ) {
		refuse( __( 'A new version can be started only of what is online and you may change. Nothing has changed.', 'openplug-duplicate' ), 403 );
	}
	$new = start_version( $page );
	if ( is_wp_error( $new ) ) {
		refuse( $new->get_error_message(), 500 );
	}
	/* translators: %s: title. */
	tell_there( sprintf( __( 'This is the new version of “%s”: change it as you like. The page online stays as it is until you publish this one.', 'openplug-duplicate' ), plain( $page ) ), 'info', get_edit_post_link( $new, 'raw' ) );
}

/**
 * Puts a new version in its place now.
 */
function handle_online() {
	$id = absint( asked( 'post' ) );
	verify( ACTION . '_online_' . $id );
	$post = get_post( $id );
	$page = $post ? to_replace( $id ) : null;
	if ( ! $page || 'trash' === $post->post_status ) {
		refuse( __( 'There is no page online for this one to replace. Nothing has changed.', 'openplug-duplicate' ), 409 );
	}
	if ( ! current_user_can( 'edit_post', $id ) || ! may_replace( $page ) ) {
		refuse( __( 'Your role does not allow to change the page online. Ask somebody who can publish: nothing has changed.', 'openplug-duplicate' ), 403 );
	}
	$list  = from_list() ? list_url( $page->post_type ) : '';
	$old   = replace( $post, $page );
	if ( ! is_wp_error( $old ) ) {
		History::way( 'openplug-duplicate/bring-page-back', array( 'before' => (int) $old ), array(), array( 'post-' . $page->ID => $page->post_title ) );
		History::note( __( 'New version put online', 'openplug-duplicate' ), null, array( 'url' => (string) get_edit_post_link( $page, 'raw' ) ) );
	}
	$after = after_url( $old, $id, $page );
	if ( $list ) {
		$query = array();
		wp_parse_str( (string) wp_parse_url( $after, PHP_URL_QUERY ), $query );
		$after = add_query_arg( 'openplug_made', $query['openplug_made'], $list );
	}
	wp_safe_redirect( $after );
	exit;
}

/**
 * Puts a page back to what it was like before.
 */
function handle_back() {
	$id = absint( asked( 'post' ) );
	verify( ACTION . '_back_' . $id );
	$old  = get_post( $id );
	$page = $old ? get_post( (int) get_post_meta( $id, WAS, true ) ) : null;
	if ( ! $page ) {
		refuse( __( 'What the page was like before is not there any more: the Trash was emptied, or it was already put back. Nothing has changed.', 'openplug-duplicate' ), 404 );
	}
	if ( ! may_replace( $page ) || ! current_user_can( 'edit_post', $page->ID ) ) {
		refuse( __( 'Your role does not allow to change the page online. Ask somebody who can publish: nothing has changed.', 'openplug-duplicate' ), 403 );
	}
	$done = put_back( $old );
	$url  = list_url( $page->post_type );
	if ( is_wp_error( $done ) ) {
		tell_there( $done->get_error_message(), 'error', $url );
	}
	History::settle( 'post-' . $page->ID );
	/* translators: %s: title. */
	tell_there( sprintf( __( '“%s” is back as it was. The version you took away is not lost: it is among the drafts.', 'openplug-duplicate' ), plain( get_post( $page->ID ) ) ), 'success', add_query_arg( 'post_type', $page->post_type, admin_url( 'edit.php' ) ) );
}

/**
 * Goes to a page of the dashboard with a message.
 *
 * @param string $text Plain text.
 * @param string $type success, warning or error.
 * @param string $url  Address.
 * @param array  $more What else to remember.
 */
function tell_there( $text, $type, $url, array $more = array() ) {
	$key = remember(
		$more + array(
			'told' => $text,
			'type' => $type,
		)
	);
	wp_safe_redirect( add_query_arg( 'openplug_made', $key, $url ) );
	exit;
}

/**
 * The messages do not stay in the address bar.
 *
 * @param string[] $args Query arguments that WordPress removes.
 * @return string[]
 */
function removable_query_args( $args ) {
	$args[] = 'openplug_made';
	return $args;
}
