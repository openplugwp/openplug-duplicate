<?php
/**
 * In the lists of posts, pages and custom post types: Duplicate under each title and for several
 * items at once, what is a copy of what, and the copies nobody has changed.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_init', __NAMESPACE__ . '\\register_list_hooks' );
add_filter( 'post_row_actions', __NAMESPACE__ . '\\add_row_action', 10, 2 );
add_filter( 'page_row_actions', __NAMESPACE__ . '\\add_row_action', 10, 2 );
add_filter( 'display_post_states', __NAMESPACE__ . '\\show_origin', 10, 2 );
add_action( 'pre_get_posts', __NAMESPACE__ . '\\show_only_copies' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_list' );

/**
 * Adds the menu action and the filters to each list.
 */
function register_list_hooks() {
	if ( ! may_use() ) {
		return;
	}
	foreach ( supported_post_types() as $type ) {
		if ( ! current_user_can( get_post_type_object( $type )->cap->create_posts ) ) {
			continue;
		}
		add_filter( "bulk_actions-edit-{$type}", __NAMESPACE__ . '\\add_bulk_action' );
		add_filter( "handle_bulk_actions-edit-{$type}", __NAMESPACE__ . '\\handle_bulk', 10, 3 );
		add_filter( "views_edit-{$type}", __NAMESPACE__ . '\\add_views' );
	}
}

/**
 * Whether the list being printed is one of WordPress, or a row of it sent in the background.
 *
 * @return bool
 */
function in_list() {
	if ( wp_doing_ajax() ) {
		return in_array( asked( 'action' ), array( ACTION, 'inline-save' ), true );
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	return $screen && 'edit' === $screen->base;
}

/**
 * Adds "Duplicate" under a title.
 *
 * @param string[] $actions Row actions.
 * @param \WP_Post $post    Post of the row.
 * @return string[]
 */
function add_row_action( $actions, $post ) {
	if ( in_array( $post->post_status, array( 'trash', 'draft' ), true ) && current_user_can( 'edit_post', $post->ID ) && get_post_meta( $post->ID, WAS, true ) ) {
		$actions[ ACTION . '_back' ] = '<a href="' . esc_url( back_url( $post->ID ) ) . '">' . esc_html__( 'Put it back online', 'openplug-duplicate' ) . '</a>';
	}
	if ( ! can_duplicate( $post ) ) {
		return $actions;
	}
	$page = to_replace( $post->ID );
	if ( $page && may_replace( $page ) ) {
		$actions[ ACTION . '_online' ] = '<a href="' . esc_url( online_url( $post ) ) . '" data-openplug-confirm="' . esc_attr( online_question( $post->ID, $page ) ) . '" data-openplug-yes="' . esc_attr__( 'Put it online', 'openplug-duplicate' ) . '">' . esc_html__( 'Put it online now', 'openplug-duplicate' ) . '</a>';
	}
	$link = static function ( $url, $label, $text ) use ( $post ) {
		return sprintf( '<a href="%s" aria-label="%s" data-openplug-duplicate>%s</a>', esc_url( $url ), esc_attr( sprintf( $label, _draft_or_post_title( $post ) ) ), esc_html( $text ) );
	};
	/* translators: %s: post title. */
	$actions[ ACTION ] = $link( click_url( $post ), __( 'Duplicate &#8220;%s&#8221;', 'openplug-duplicate' ), __( 'Duplicate', 'openplug-duplicate' ) );
	if ( ! asks() ) {
		/* translators: %s: post title. */
		$actions[ ACTION . '_as' ] = $link( choose_url( $post ), __( 'Duplicate &#8220;%s&#8221;, choosing title, address and status', 'openplug-duplicate' ), __( 'Duplicate as…', 'openplug-duplicate' ) );
	}
	if ( can_rework( $post ) ) {
		$all = new_versions();
		/* translators: %s: post title. */
		$label = isset( $all[ $post->ID ] ) ? __( 'Open the new version of &#8220;%s&#8221;', 'openplug-duplicate' ) : __( 'Work on a new version of &#8220;%s&#8221; while this one stays online', 'openplug-duplicate' );
		$text  = isset( $all[ $post->ID ] ) ? __( 'Open the new version', 'openplug-duplicate' ) : __( 'New version', 'openplug-duplicate' );

		$actions[ ACTION . '_rework' ] = sprintf( '<a href="%s" aria-label="%s">%s</a>', esc_url( rework_url( $post ) ), esc_attr( sprintf( $label, _draft_or_post_title( $post ) ) ), esc_html( $text ) );
	}
	return $actions;
}

/**
 * What is asked before a new version takes its place.
 *
 * @param int      $id   Post ID of the new version.
 * @param \WP_Post $page Page online.
 * @return string
 */
function online_question( $id, $page ) {
	/* translators: %s: title. */
	return trim( sprintf( __( 'Replace “%s” with this new version now? What is online stays in the Trash, in case you want it back.', 'openplug-duplicate' ), plain( $page ) ) . ' ' . changed_since( $id, $page ) );
}

/**
 * Adds "Duplicate" to the menu above the list.
 *
 * @param string[] $actions Bulk actions.
 * @return string[]
 */
function add_bulk_action( $actions ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which list is open.
	if ( isset( $_REQUEST['post_status'] ) && 'trash' === $_REQUEST['post_status'] ) {
		return $actions;
	}
	$actions[ BULK ] = __( 'Duplicate', 'openplug-duplicate' );
	return $actions;
}

/**
 * Duplicates the chosen items. WordPress has already checked the key of the form.
 *
 * @param string $redirect Address of the list.
 * @param string $action   Chosen action.
 * @param int[]  $ids      Post IDs.
 * @return string
 */
function handle_bulk( $redirect, $action, $ids ) {
	if ( BULK !== $action || ! $ids ) {
		return $redirect;
	}
	$tasks = array();
	foreach ( array_filter( array_map( 'absint', $ids ) ) as $id ) {
		$tasks[] = array( 'post' => $id );
	}
	$key = start( $tasks );
	note_copies( $key );
	return add_query_arg( 'openplug_made', $key, $redirect );
}

/**
 * Says what a post is a copy of, next to its title.
 *
 * @param string[] $states States.
 * @param \WP_Post $post   Post.
 * @return string[]
 */
function show_origin( $states, $post ) {
	if ( ! in_list() ) {
		return $states;
	}
	if ( get_post_meta( $post->ID, TEMPLATE, true ) ) {
		$states['openplug_template'] = esc_html__( 'Template', 'openplug-duplicate' );
	}
	$all = new_versions();
	if ( isset( $all[ $post->ID ] ) ) {
		$states['openplug_version'] = esc_html__( 'New version in progress', 'openplug-duplicate' );
	}
	$was = (int) get_post_meta( $post->ID, WAS, true );
	if ( $was && get_post( $was ) ) {
		$time = (int) get_post_meta( $post->ID, '_wp_trash_meta_time', true );
		/* translators: %s: date. */
		$states['openplug_was'] = $time ? sprintf( esc_html__( 'As it was online until %s', 'openplug-duplicate' ), esc_html( wp_date( get_option( 'date_format' ), $time ) ) ) : esc_html__( 'As it was online before', 'openplug-duplicate' );
	}
	$page = to_replace( $post->ID );
	if ( $page ) {
		/* translators: %s: title, with a link. */
		$states['openplug_copy'] = sprintf( esc_html__( 'New version of %s', 'openplug-duplicate' ), linked( $page ) );
		return $states;
	}
	$from = original( $post->ID );
	if ( $from && $from->ID !== $post->ID ) {
		/* translators: %s: title, with a link. */
		$states['openplug_copy'] = sprintf( esc_html__( 'Copy of %s', 'openplug-duplicate' ), linked( $from ) );
	}
	return $states;
}

/**
 * Title of a post, with a link to edit it for who may.
 *
 * @param \WP_Post $post Post.
 * @return string HTML.
 */
function linked( $post ) {
	$url = get_edit_post_link( $post );
	return $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( plain( $post ) ) . '</a>' : esc_html( plain( $post ) );
}

/**
 * How many copies there are in a list, and how many nobody has changed.
 *
 * @param string $type Post type.
 * @return array{all:int,fresh:int}
 */
function count_in_list( $type ) {
	global $wpdb;
	$mine = current_user_can( get_post_type_object( $type )->cap->edit_others_posts ) ? '' : $wpdb->prepare( 'AND p.post_author = %d', get_current_user_id() );
	// phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB -- WordPress has no way to count these; $mine is prepared above.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT m.meta_key AS mark, COUNT( DISTINCT p.ID ) AS copies FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key IN ( %s, %s ) AND p.post_type = %s AND p.post_status NOT IN ( 'trash', 'auto-draft' ) $mine GROUP BY m.meta_key", MARK, FRESH, $type ), OBJECT_K );
	return array(
		'all'   => isset( $rows[ MARK ] ) ? (int) $rows[ MARK ]->copies : 0,
		'fresh' => isset( $rows[ FRESH ] ) ? (int) $rows[ FRESH ]->copies : 0,
	);
}

/**
 * Which copies the list was asked to show.
 *
 * @return string all, fresh, or empty for every post.
 */
function wanted_copies() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only a filter of a list.
	$wanted = isset( $_GET['openplug_copies'] ) && is_string( $_GET['openplug_copies'] ) ? sanitize_key( $_GET['openplug_copies'] ) : '';
	return in_array( $wanted, array( 'all', 'fresh' ), true ) ? $wanted : '';
}

/**
 * Adds "Copies" and "Copies never changed" to the filters above a list, when there are any.
 *
 * @param string[] $views Links.
 * @return string[]
 */
function add_views( $views ) {
	$type  = get_current_screen()->post_type;
	$count = count_in_list( $type );
	$names = array(
		'all'   => __( 'Copies', 'openplug-duplicate' ),
		'fresh' => __( 'Copies never changed', 'openplug-duplicate' ),
	);
	foreach ( $names as $which => $name ) {
		if ( $count[ $which ] || wanted_copies() === $which ) {
			$views[ 'openplug_' . $which ] = sprintf( '<a href="%s"%s>%s <span class="count">(%s)</span></a>', esc_url( copies_url( $type, $which ) ), wanted_copies() === $which ? ' class="current" aria-current="page"' : '', esc_html( $name ), esc_html( number_format_i18n( $count[ $which ] ) ) );
		}
	}
	return $views;
}

/**
 * Address of the list of the copies.
 *
 * @param string $type  Post type.
 * @param string $which all or fresh.
 * @return string
 */
function copies_url( $type, $which ) {
	return add_query_arg(
		array(
			'post_type'       => $type,
			'openplug_copies' => $which,
		),
		admin_url( 'edit.php' )
	);
}

/**
 * Shows only the copies, when the list was asked to.
 *
 * @param \WP_Query $query Query.
 */
function show_only_copies( $query ) {
	global $pagenow;
	if ( 'edit.php' !== $pagenow || ! $query->is_main_query() || '' === wanted_copies() ) {
		return;
	}
	$also   = $query->get( 'meta_query' );
	$also   = is_array( $also ) ? $also : array();
	$also[] = array(
		'key'     => 'fresh' === wanted_copies() ? FRESH : MARK,
		'compare' => 'EXISTS',
	);
	$query->set( 'meta_query', $also );
}

/**
 * Loads what makes the lists answer in place.
 */
function enqueue_list() {
	$screen = get_current_screen();
	if ( $screen && 'edit' === $screen->base && may_use() && in_array( $screen->post_type, supported_post_types(), true ) ) {
		load_assets();
		if ( current_user_can( get_post_type_object( $screen->post_type )->cap->create_posts ) && templates( $screen->post_type ) ) {
			// WordPress leaves no room beside its own button, so the script puts it there. It is under "New" in the toolbar too.
			wp_localize_script(
				'openplug-duplicate',
				'openplugDuplicateNew',
				array(
					'url'   => new_url( $screen->post_type ),
					'label' => __( 'New from a template', 'openplug-duplicate' ),
				)
			);
		}
	}
}

/**
 * Loads our style and script, with the messages and the questions that every page of ours has.
 */
function load_assets() {
	settings()->assets();
	wp_enqueue_style( 'openplug-duplicate', plugins_url( 'assets/admin.css', __DIR__ ), array(), VERSION );
	wp_enqueue_script( 'openplug-duplicate', plugins_url( 'assets/admin.js', __DIR__ ), array( 'openplug-duplicate-settings' ), VERSION, true );
	wp_localize_script(
		'openplug-duplicate',
		'openplugDuplicateList',
		array(
			'url'    => admin_url( 'admin-ajax.php' ),
			'action' => ACTION,
			'failed' => __( 'The site did not answer. Check the connection, then load the page again to see what was made.', 'openplug-duplicate' ),
			'made'   => __( 'The copies are ready.', 'openplug-duplicate' ),
			'new'    => __( 'Just made', 'openplug-duplicate' ),
		)
	);
}
