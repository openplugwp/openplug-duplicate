<?php
/**
 * A new version of a page that is online: a copy to work on, which takes its place when it is published,
 * at once or on a date. Until then the page online does not change.
 *
 * What the page was like before goes in the Trash, whole, and can be put back.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

// Custom fields of ours. On the new version: which page it replaces, when that page had last changed, and
// that somebody pressed Publish. On what the page was like before: which page it was.
const REPLACES = '_openplug_duplicate_replaces';
const SEEN     = '_openplug_duplicate_seen';
const PRESSED  = '_openplug_duplicate_pressed';
const WAS      = '_openplug_duplicate_was';
// New versions that could not take their place while nobody was looking: post ID => reason.
const TROUBLE  = 'openplug_duplicate_trouble';
const LATE     = 'openplug_duplicate_replace';
// New versions that have just taken their place, each with the page and what it was like before.
const DONE     = 'openplug_duplicate_done_';

add_filter( 'wp_insert_post_data', __NAMESPACE__ . '\\hold', 20, 2 );
add_action( 'wp_after_insert_post', __NAMESPACE__ . '\\after_save', 100, 2 );
add_action( 'publish_future_post', __NAMESPACE__ . '\\replace_in_time', 1 );
add_action( LATE, __NAMESPACE__ . '\\replace_late' );
add_action( 'rest_api_init', __NAMESPACE__ . '\\register_replace' );
add_filter( 'site_status_tests', __NAMESPACE__ . '\\register_health_test' );

/**
 * Whether the current person may start a new version of a post.
 *
 * @param \WP_Post|null $post Post.
 * @return bool
 */
function can_rework( $post ) {
	return can_duplicate( $post ) && in_array( $post->post_status, array( 'publish', 'private' ), true ) && ! get_post_meta( $post->ID, REPLACES, true );
}

/**
 * The page a new version is for, while it is still there to be replaced.
 *
 * @param int $id Post ID of the new version.
 * @return \WP_Post|null
 */
function to_replace( $id ) {
	$page = (int) get_post_meta( $id, REPLACES, true );
	$page = $page ? get_post( $page ) : null;
	return $page && in_array( $page->post_status, array( 'publish', 'private' ), true ) ? $page : null;
}

/**
 * Whether the current person may put something in the place of a page that is online.
 *
 * @param \WP_Post $page Page online.
 * @return bool
 */
function may_replace( $page ) {
	return ! get_current_user_id() || ( current_user_can( 'edit_post', $page->ID ) && current_user_can( get_post_type_object( $page->post_type )->cap->publish_posts ) );
}

/**
 * The new versions being written, read once for each page load.
 *
 * @param bool $again Whether to read them again.
 * @return int[] Post ID of the page online => that of its new version.
 */
function new_versions( $again = false ) {
	static $all = null;
	if ( null === $all || $again ) {
		global $wpdb;
		$all = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A few rows, found by an indexed key.
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT m.meta_value AS page, p.ID AS version FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_status NOT IN ( 'trash', 'auto-draft', 'publish' ) ORDER BY p.ID", REPLACES ) ) as $row ) {
			$all[ (int) $row->page ] = (int) $row->version;
		}
	}
	return $all;
}

/**
 * Does something to a page while nobody else does: a second click, the block editor and WordPress by itself
 * can all ask for the same page in the same moment, and the second would take from what the first has thrown away.
 *
 * @param int      $page Post ID of the page.
 * @param callable $work What to do.
 * @return mixed What it returns, or \WP_Error when the turn does not come.
 */
function in_turn( $page, $work ) {
	global $wpdb;
	$name = 'openplug_duplicate_' . md5( DB_NAME . $wpdb->posts . $page );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A lock of the database: it goes by itself if the server stops.
	if ( '0' === $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 30 )', $name ) ) ) {
		return new \WP_Error( 'openplug_duplicate', __( 'Something else is still working on this page, so nothing was done. Try again in a minute.', 'openplug-duplicate' ) );
	}
	try {
		return $work();
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $name ) );
	}
	// phpcs:enable
}

/**
 * A post as it is in the database now, whatever this request had read before.
 *
 * @param int $id Post ID.
 * @return \WP_Post|null
 */
function fresh_post( $id ) {
	clean_post_cache( $id );
	return get_post( $id );
}

/**
 * Starts a new version of a page: a draft with everything the page has.
 *
 * @param \WP_Post $page Page online.
 * @return int|\WP_Error Post ID. The one there is already, if somebody had started it.
 */
function start_version( $page ) {
	return in_turn(
		$page->ID,
		static function () use ( $page ) {
			return start_version_now( $page );
		}
	);
}

/**
 * Starts a new version. See start_version().
 *
 * @param \WP_Post $page Page online.
 * @return int|\WP_Error
 */
function start_version_now( $page ) {
	$all = new_versions( true );
	if ( isset( $all[ $page->ID ] ) ) {
		return $all[ $page->ID ];
	}
	$new = duplicate(
		$page,
		array(
			'title'  => $page->post_title,
			'status' => 'draft',
			'whole'  => true,
		)
	);
	if ( is_wp_error( $new ) ) {
		return $new;
	}
	delete_post_meta( $new, FRESH ); // It is there on purpose: nobody forgot it.
	add_post_meta( $new, SEEN, $page->post_modified_gmt, true );
	add_post_meta( $new, REPLACES, $page->ID, true );
	new_versions( true );
	return $new;
}

/**
 * Says who changed the page online after its new version was started: those changes would be lost.
 *
 * @param int      $id   Post ID of the new version.
 * @param \WP_Post $page Page online.
 * @return string Empty when nobody did.
 */
function changed_since( $id, $page ) {
	$seen = (string) get_post_meta( $id, SEEN, true );
	if ( '' === $seen || $seen === $page->post_modified_gmt ) {
		return '';
	}
	/* translators: 1: title, 2: date and time. */
	return sprintf( __( 'Careful: “%1$s” was changed on %2$s, after this new version was started. What was changed there is not here: look at it before you go on.', 'openplug-duplicate' ), plain( $page ), get_the_modified_date( '', $page ) . ' ' . get_the_modified_time( '', $page ) );
}

/**
 * What happens to a new version when it is published, in words.
 *
 * @param \WP_Post $post New version.
 * @param \WP_Post $page Page online.
 * @return string
 */
function what_will_happen( $post, $page ) {
	if ( ! may_replace( $page ) ) {
		/* translators: %s: title. */
		return sprintf( __( 'When you send it for review, somebody who can publish puts it in the place of “%s”.', 'openplug-duplicate' ), plain( $page ) );
	}
	if ( 'future' === $post->post_status ) {
		/* translators: 1: date and time, 2: title. */
		return sprintf( __( 'On %1$s it takes the place of “%2$s”, at the same address. Until then the page online does not change.', 'openplug-duplicate' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $post->post_date_gmt . ' GMT' ) ), plain( $page ) );
	}
	/* translators: %s: title. */
	return sprintf( __( 'When you publish it, now or on a date, it takes the place of “%s”. Address, date, author and parent stay those of the page online, which does not change until then.', 'openplug-duplicate' ), plain( $page ) );
}

/**
 * When somebody publishes a new version, it does not become a page of its own: it stays a draft for the
 * moment it takes to put it in its place. A date is kept: WordPress comes back on that day.
 *
 * @param array $data   Slashed columns about to be saved.
 * @param array $posted What was sent.
 * @return array
 */
function hold( $data, $posted ) {
	$id = empty( $posted['ID'] ) ? 0 : (int) $posted['ID'];
	if ( ! $id || ! in_array( $data['post_status'], array( 'publish', 'future' ), true ) ) {
		return $data;
	}
	$page = to_replace( $id );
	if ( ! $page ) {
		return $data; // Not a new version, or its page is gone: it is published as any other.
	}
	if ( ! may_replace( $page ) ) {
		$data['post_status'] = 'pending'; // Somebody who may will do it.
	} elseif ( 'publish' === $data['post_status'] ) {
		$data['post_status'] = 'draft';
		pressed( $id, true );
	}
	return $data;
}

/**
 * New versions that somebody is publishing in this request.
 *
 * @param int       $id  Post ID.
 * @param bool|null $set True or false to change it.
 * @return bool
 */
function pressed( $id, $set = null ) {
	static $all = array();
	if ( null !== $set ) {
		$all[ $id ] = $set;
	}
	return ! empty( $all[ $id ] );
}

/**
 * Puts a new version in its place once everything of it is saved.
 *
 * The block editor saves the boxes of other plugins in a second request, after this one. There it only
 * takes note: the editor asks for the rest when it has finished, and WordPress does it alone if it doesn't.
 *
 * @param int      $id   Post ID.
 * @param \WP_Post $post Post.
 */
function after_save( $id, $post ) {
	$alone = 'publish' === $post->post_status && get_post_meta( $id, REPLACES, true ); // Published without passing from hold().
	if ( ! pressed( $id ) && ! $alone ) {
		return;
	}
	pressed( $id, false );
	$page = to_replace( $id );
	if ( ! $page ) {
		return;
	}
	if ( ! $alone && defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		update_post_meta( $id, PRESSED, 1 );
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, LATE, array( $id ) );
		return;
	}
	$old = replace( $post, $page, true );
	add_filter(
		'redirect_post_location',
		static function ( $url, $saved ) use ( $id, $old, $page ) {
			return $id === (int) $saved ? after_url( $old, $id, $page ) : $url;
		},
		10,
		2
	);
}

/**
 * Where to go after a replacement, with its message.
 *
 * @param int|\WP_Error $old  What replace() returned.
 * @param int           $id   Post ID of the new version.
 * @param \WP_Post      $page Page online.
 * @return string
 */
function after_url( $old, $id, $page ) {
	if ( is_wp_error( $old ) ) {
		$told = array(
			'told' => $old->get_error_message(),
			'type' => 'error',
		);
	} else {
		/* translators: %s: title. */
		$text = sprintf( __( 'The new version of “%s” is online, at the same address.', 'openplug-duplicate' ), plain( get_post( $page->ID ) ) );
		if ( 'trash' === get_post_status( $old ) ) {
			/* translators: %s: number of days. */
			$text .= ' ' . sprintf( _n( 'What it was like before stays in the Trash for %s day.', 'What it was like before stays in the Trash for %s days.', EMPTY_TRASH_DAYS, 'openplug-duplicate' ), number_format_i18n( EMPTY_TRASH_DAYS ) );
		} else {
			$text .= ' ' . __( 'What it was like before is among the drafts.', 'openplug-duplicate' );
		}
		$told = array(
			'told'  => $text,
			'type'  => 'success',
			'links' => array(
				'see'  => array( get_permalink( $page->ID ), __( 'See it online', 'openplug-duplicate' ) ),
				'back' => array( back_url( $old ), __( 'Put the one before back', 'openplug-duplicate' ) ),
			),
		);
	}
	$url = get_edit_post_link( is_wp_error( $old ) ? $id : $page->ID, 'raw' );
	return add_query_arg( 'openplug_made', remember( $told ), $url ? $url : admin_url( 'edit.php?post_type=' . $page->post_type ) );
}

/**
 * On its day: WordPress is about to publish a new version.
 *
 * @param int $id Post ID.
 */
function replace_in_time( $id ) {
	$post = get_post( $id );
	$page = $post && 'future' === $post->post_status && strtotime( $post->post_date_gmt . ' GMT' ) <= time() ? to_replace( $post->ID ) : null;
	if ( $page ) {
		replace_alone( $post, $page );
	}
}

/**
 * Somebody pressed Publish and closed the page before the end.
 *
 * @param int $id Post ID.
 */
function replace_late( $id ) {
	$post = get_post( $id );
	$page = $post && 'trash' !== $post->post_status && get_post_meta( $id, PRESSED, true ) ? to_replace( $id ) : null;
	if ( $page ) {
		replace_alone( $post, $page );
	}
}

/**
 * Replaces while nobody is looking. If it fails, it says so where somebody will see it.
 *
 * @param \WP_Post $post New version.
 * @param \WP_Post $page Page online.
 */
function replace_alone( $post, $page ) {
	$old = replace( $post, $page );
	if ( ! is_wp_error( $old ) ) {
		return;
	}
	delete_post_meta( $post->ID, PRESSED );
	change_status( $post, 'draft' );
	$all              = (array) get_option( TROUBLE, array() );
	$all[ $post->ID ] = $old->get_error_message();
	update_option( TROUBLE, $all, false );
}

/**
 * New versions that did not take their place, and why.
 *
 * @return string[] Reasons, by post ID.
 */
function troubles() {
	return array_filter(
		(array) get_option( TROUBLE, array() ),
		static function ( $id ) {
			$post = get_post( $id );
			return $post && 'draft' === $post->post_status && to_replace( $id );
		},
		ARRAY_FILTER_USE_KEY
	);
}

/**
 * Changes only the status of a post: its texts stay byte by byte.
 *
 * @param \WP_Post $post   Post.
 * @param string   $status Status.
 * @return bool
 */
function change_status( $post, $status ) {
	$texts = array( 'post_title', 'post_content', 'post_content_filtered', 'post_excerpt' );
	$data  = array(
		'ID'          => $post->ID,
		'post_status' => $status,
	);
	foreach ( $texts as $column ) {
		$data[ $column ] = $post->$column;
	}
	return ! is_wp_error( save_exactly( $data, $texts ) );
}

/**
 * Puts a new version in the place of the page online, which keeps its address, date, author and comments.
 *
 * First the page is saved as it is. If anything fails after that, it goes back to how it was.
 *
 * @param \WP_Post $post  New version.
 * @param \WP_Post $page  Page online.
 * @param bool     $later Whether something in this request still reads the new version: it goes away at the end.
 * @return int|\WP_Error Post ID of what the page was like before.
 */
function replace( $post, $page, $later = false ) {
	return in_turn(
		$page->ID,
		static function () use ( $post, $page, $later ) {
			$version = fresh_post( $post->ID );
			$online  = fresh_post( $page->ID );
			if ( $version && $online && (int) get_post_meta( $version->ID, REPLACES, true ) === $online->ID ) {
				return replace_now( $version, $online, $later );
			}
			$done = get_transient( DONE . $post->ID ); // Somebody was quicker: it is online already.
			return is_array( $done ) ? $done[1] : new \WP_Error( 'openplug_duplicate', __( 'There is no page online for this one to replace. Nothing has changed.', 'openplug-duplicate' ) );
		}
	);
}

/**
 * Puts a new version in its place. See replace().
 *
 * @param \WP_Post $post  New version.
 * @param \WP_Post $page  Page online.
 * @param bool     $later Whether it goes away only at the end.
 * @return int|\WP_Error
 */
function replace_now( $post, $page, $later ) {
	$old = keep_as_it_is( $page );
	if ( is_wp_error( $old ) ) {
		return new \WP_Error( 'openplug_duplicate', __( 'The page online could not be saved first, so nothing was replaced: it is as it was. Try again, and if it happens again ask your hosting provider about database errors.', 'openplug-duplicate' ) );
	}
	if ( ! pour( $post, $page ) ) {
		$back = pour( get_post( $old ), get_post( $page->ID ) );
		if ( $back ) {
			wp_delete_post( $old, true );
			return new \WP_Error( 'openplug_duplicate', __( 'The database refused part of the new version, so the page online was put back as it was. Your work is still here. Try again, and if it happens again ask your hosting provider about database errors.', 'openplug-duplicate' ) );
		}
		/* translators: %s: title. */
		return new \WP_Error( 'openplug_duplicate', sprintf( __( 'The database stopped halfway: look at “%s” now, because it may be incomplete. What it was like before is among the drafts, with the same title. Ask your hosting provider about database errors.', 'openplug-duplicate' ), plain( $page ) ) );
	}
	if ( EMPTY_TRASH_DAYS ) {
		add_post_meta( $old, '_wp_trash_meta_status', 'draft' );
		add_post_meta( $old, '_wp_trash_meta_time', time() );
		change_status( get_post( $old ), 'trash' );
	}

	global $wpdb;
	// The files uploaded while writing belong to the page now.
	$files = get_posts(
		array(
			'post_type'   => 'attachment',
			'post_status' => 'any',
			'post_parent' => $post->ID,
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	);
	if ( $files ) {
		$wpdb->update( $wpdb->posts, array( 'post_parent' => $page->ID ), array( 'post_parent' => $post->ID, 'post_type' => 'attachment' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress has no function for it.
		array_map( 'clean_post_cache', $files );
	}
	foreach ( array( REPLACES, SEEN, PRESSED ) as $mark ) {
		delete_post_meta( $post->ID, $mark );
	}
	wp_clear_scheduled_hook( LATE, array( $post->ID ) );
	wp_clear_scheduled_hook( 'publish_future_post', array( $post->ID ) );
	$all = (array) get_option( TROUBLE, array() );
	if ( isset( $all[ $post->ID ] ) ) {
		unset( $all[ $post->ID ] );
		$all ? update_option( TROUBLE, $all, false ) : delete_option( TROUBLE );
	}
	set_transient( DONE . $post->ID, array( $page->ID, $old ), HOUR_IN_SECONDS ); // For who asks for the same thing a moment later.
	if ( $later ) {
		add_action(
			'shutdown',
			static function () use ( $post ) {
				wp_delete_post( $post->ID, true );
			}
		);
	} else {
		wp_delete_post( $post->ID, true );
	}

	/**
	 * Fires when a new version has taken the place of a page.
	 *
	 * @param int $id  Post ID of the page.
	 * @param int $old Post ID of what it was like before.
	 */
	do_action( 'openplug_duplicate_replaced', $page->ID, $old );

	return $old;
}

/**
 * Saves a page as it is now in a draft, before something takes its place.
 *
 * @param \WP_Post $page Page.
 * @return int|\WP_Error Post ID.
 */
function keep_as_it_is( $page ) {
	$old = duplicate(
		$page,
		array(
			'title'  => $page->post_title,
			'status' => 'draft',
			'whole'  => true,
			'mark'   => false,
		)
	);
	if ( ! is_wp_error( $old ) ) {
		add_post_meta( $old, WAS, $page->ID, true );
	}
	return $old;
}

/**
 * Pours everything of a post into another: texts, terms and custom fields. Address, parent, date, author and
 * status stay those of the second, and so does what is only about it.
 *
 * @param \WP_Post $from Post to take from.
 * @param \WP_Post $page Post to change.
 * @return bool Whether everything was saved.
 */
function pour( $from, $page ) {
	global $wpdb;
	$texts  = array( 'post_title', 'post_content', 'post_content_filtered', 'post_excerpt' );
	$data   = array( 'ID' => $page->ID );
	$before = clone $page;
	foreach ( array_merge( $texts, array( 'post_password', 'menu_order', 'comment_status', 'ping_status' ) ) as $column ) {
		$data[ $column ] = $from->$column;
	}
	if ( is_wp_error( save_exactly( $data, $texts, false ) ) || ! copy_terms( $from, $page->ID, true ) ) {
		return false;
	}

	// phpcs:disable WordPress.DB -- As in copy_meta(): the values go from row to row, exactly as stored.
	$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_key FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key IS NOT NULL", $page->ID ) );
	$own   = array_diff( own_meta( $page ), cache_meta() ); // What was made for the old text goes, and is made again.
	$gone  = array();
	foreach ( $rows as $row ) {
		if ( ! in_array( $row->meta_key, $own, true ) && ! is_counter( $row->meta_key, $page->ID ) ) {
			$gone[] = (int) $row->meta_id;
		}
	}
	// Those that keep the address for search engines together with the rest: that part belongs to the page.
	$kept = array();
	foreach ( array( 'slim_seo', 'surerank_settings_general' ) as $key ) {
		$value = get_post_meta( $page->ID, $key, true );
		if ( is_array( $value ) ) {
			$kept[ $key ] = array_intersect_key( $value, array( 'canonical' => 1, 'canonical_url' => 1 ) );
		}
	}
	// All or nothing: if the server stopped in the middle, the page would be online without its custom fields.
	$wpdb->query( 'START TRANSACTION' );
	$done = true;
	foreach ( array_chunk( $gone, 500 ) as $ids ) {
		$done = $done && false !== $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_id IN ( " . implode( ',', $ids ) . ' )' );
	}
	$done = $done && copy_meta( $from, $page->ID, true, true, true );
	$wpdb->query( $done ? 'COMMIT' : 'ROLLBACK' );
	// phpcs:enable
	wp_cache_delete( $page->ID, 'post_meta' );
	if ( ! $done ) {
		return false;
	}
	foreach ( array_filter( $kept ) as $key => $value ) {
		$new = get_post_meta( $page->ID, $key, true );
		update_post_meta( $page->ID, $key, wp_slash( $value + ( is_array( $new ) ? $new : array() ) ) );
	}

	// Now that terms and custom fields are there too: caches, search engines and the like look again.
	wp_after_insert_post( $page->ID, true, $before );
	clean_post_cache( $page->ID );
	return true;
}

/**
 * Puts a page back to what it was like before. What is online now is not lost: it becomes a new version to work on.
 *
 * @param \WP_Post $old What the page was like before.
 * @return int|\WP_Error Post ID of the page.
 */
function put_back( $old ) {
	return in_turn(
		(int) get_post_meta( $old->ID, WAS, true ),
		static function () use ( $old ) {
			$before = fresh_post( $old->ID );
			return $before ? put_back_now( $before ) : new \WP_Error( 'openplug_duplicate', __( 'What the page was like before is not there any more: the Trash was emptied, or it was already put back. Nothing has changed.', 'openplug-duplicate' ) );
		}
	);
}

/**
 * Puts a page back. See put_back().
 *
 * @param \WP_Post $old What the page was like before.
 * @return int|\WP_Error
 */
function put_back_now( $old ) {
	$page = fresh_post( (int) get_post_meta( $old->ID, WAS, true ) );
	if ( ! $page || 'trash' === $page->post_status ) {
		return new \WP_Error( 'openplug_duplicate', __( 'The page that was replaced is not there any more, so there is nothing to put back. You can restore this one from the Trash as a draft.', 'openplug-duplicate' ) );
	}
	$versions = new_versions( true );
	$now      = isset( $versions[ $page->ID ] ) ? keep_as_it_is( $page ) : start_version_now( $page ); // Not start_version(): older databases would give up the turn we have.
	if ( is_wp_error( $now ) ) {
		return $now;
	}
	if ( ! pour( $old, $page ) ) {
		return new \WP_Error( 'openplug_duplicate', __( 'The database refused part of it. Look at the page now, because it may be incomplete: try again, and if it happens again ask your hosting provider about database errors.', 'openplug-duplicate' ) );
	}
	if ( get_post_meta( $now, REPLACES, true ) ) {
		update_post_meta( $now, SEEN, get_post( $page->ID )->post_modified_gmt );
	}
	wp_delete_post( $old->ID, true );
	return $page->ID;
}

/**
 * New versions waiting for their date go back to draft when the plugin is turned off: without it,
 * WordPress would publish each one as a second page beside the one it was to replace.
 */
function call_back_versions() {
	foreach ( new_versions( true ) as $id ) {
		$post = get_post( $id );
		if ( $post && 'future' === $post->post_status ) {
			change_status( $post, 'draft' );
		}
	}
	new_versions( true );
}

/**
 * Lets the block editor put a new version in its place, after it has saved everything.
 */
function register_replace() {
	register_rest_route(
		'openplug-duplicate/v1',
		'/replace',
		array(
			'methods'             => 'POST',
			'callback'            => static function ( $request ) {
				$id   = (int) $request['id'];
				$done = get_transient( DONE . $id );
				if ( is_array( $done ) ) { // WordPress did it already by itself, while the editor was still saving.
					return array( 'url' => after_url( $done[1], $id, get_post( $done[0] ) ) );
				}
				$page = to_replace( $id );
				if ( ! $page ) {
					return new \WP_Error( 'openplug_duplicate', __( 'The page this one was to replace is not online any more. Publish it as a page of its own.', 'openplug-duplicate' ), array( 'status' => 409 ) );
				}
				if ( $request['if_pressed'] && ! get_post_meta( $id, PRESSED, true ) ) {
					return array( 'url' => '' );
				}
				if ( ! may_replace( $page ) ) {
					return new \WP_Error( 'openplug_duplicate', __( 'Your role does not allow to change the page online. Ask somebody who can publish: nothing has changed.', 'openplug-duplicate' ), array( 'status' => 403 ) );
				}
				$old = replace( get_post( $id ), $page );
				if ( is_wp_error( $old ) ) {
					delete_post_meta( $id, PRESSED );
					wp_clear_scheduled_hook( LATE, array( $id ) );
					$old->add_data( array( 'status' => 500 ) );
					return $old;
				}
				return array( 'url' => after_url( $old, $id, $page ) );
			},
			'permission_callback' => static function ( $request ) {
				$done = get_transient( DONE . (int) $request['id'] );
				return current_user_can( 'edit_post', is_array( $done ) ? $done[0] : (int) $request['id'] );
			},
			'args'                => array(
				'id'         => array(
					'type'     => 'integer',
					'required' => true,
				),
				'if_pressed' => array(
					'type'    => 'boolean',
					'default' => false,
				),
			),
		)
	);
}

/**
 * Adds a line to Site Health.
 *
 * @param array $tests Tests.
 * @return array
 */
function register_health_test( $tests ) {
	$tests['direct']['openplug_duplicate'] = array(
		'label' => __( 'New versions of pages', 'openplug-duplicate' ),
		'test'  => __NAMESPACE__ . '\\health_test',
	);
	return $tests;
}

/**
 * Says whether every new version took its place on its day.
 *
 * @return array
 */
function health_test() {
	$troubles = troubles();
	$result   = array(
		'label'       => __( 'New versions of pages go online when they should', 'openplug-duplicate' ),
		'status'      => 'good',
		'badge'       => array(
			'label' => __( 'Duplicate', 'openplug-duplicate' ),
			'color' => 'blue',
		),
		'description' => '<p>' . esc_html__( 'No new version is late.', 'openplug-duplicate' ) . '</p>',
		'actions'     => '',
		'test'        => 'openplug_duplicate',
	);
	if ( $troubles ) {
		$result['status']      = 'recommended';
		$result['label']       = __( 'A new version of a page did not go online', 'openplug-duplicate' );
		$result['description'] = '';
		foreach ( $troubles as $id => $why ) {
			$result['description'] .= '<p><strong>' . esc_html( plain( get_post( $id ) ) ) . '</strong>: ' . esc_html( $why ) . '</p>';
		}
		$result['actions'] = sprintf( '<p><a href="%s">%s</a></p>', esc_url( admin_url( 'admin.php?page=openplug-duplicate' ) ), esc_html__( 'Look at it', 'openplug-duplicate' ) );
	}
	return $result;
}
