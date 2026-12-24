<?php
/**
 * The page of the plugin: how the copies are, what is left to do, and the settings.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_page' );

/**
 * Loads our script on our page.
 */
function enqueue_page() {
	if ( settings()->is_here() ) {
		load_assets();
	}
}

/**
 * Describes the page.
 *
 * @return array
 */
function settings_page() {
	$types = array();
	foreach ( available_post_types() as $type ) {
		$types[ $type ] = get_post_type_object( $type )->labels->name;
	}
	return array(
		'name'     => 'OPDuplicate',
		'title'    => __( 'Duplicate', 'openplug-duplicate' ),
		'menu'     => __( 'Duplicate', 'openplug-duplicate' ),
		'intro'    => esc_html__( 'Makes a copy of any page or post with a click on “Duplicate”, in your lists, in the editor and in the toolbar. The original never changes.', 'openplug-duplicate' ),
		'overview' => __NAMESPACE__ . '\\overview',
		'tabs'     => array(
			'copies'   => array(
				'title'  => __( 'Copies', 'openplug-duplicate' ),
				'render' => __NAMESPACE__ . '\\render_copies',
			),
			'settings' => array(
				'title'    => __( 'Settings', 'openplug-duplicate' ),
				'sections' => array(
					array(
						'title'  => __( 'When you click Duplicate', 'openplug-duplicate' ),
						'text'   => __( 'What happens, and what the copy is like unless you say otherwise.', 'openplug-duplicate' ),
						'fields' => array(
							'ask'    => array(
								'type'  => 'checkbox',
								'label' => __( 'Ask first', 'openplug-duplicate' ),
								'text'  => __( 'Open a small window with title, address and status', 'openplug-duplicate' ),
								'help'  => __( 'Everybody can turn it off for themselves, in the window. When it is off, the window is still there under “Duplicate as…”.', 'openplug-duplicate' ),
							),
							'after'  => array(
								'type'    => 'radio',
								'label'   => __( 'After duplicating from a list', 'openplug-duplicate' ),
								'options' => array(
									'list' => array( __( 'Stay in the list', 'openplug-duplicate' ), __( 'The copy appears under its original.', 'openplug-duplicate' ) ),
									'edit' => array( __( 'Open the copy', 'openplug-duplicate' ), __( 'As it always does from the editor and from the toolbar.', 'openplug-duplicate' ) ),
								),
							),
							'suffix' => array(
								'type'  => 'text',
								'label' => __( 'Text added to the title', 'openplug-duplicate' ),
								'help'  => __( 'Tells the copy from the original in the lists. If it is still there when you publish, you are told. Empty: the same title.', 'openplug-duplicate' ),
							),
							'status' => array(
								'type'    => 'radio',
								'label'   => __( 'Status of the copy', 'openplug-duplicate' ),
								'options' => array(
									'draft'   => array( __( 'Draft', 'openplug-duplicate' ), __( 'Nobody sees it until you publish it.', 'openplug-duplicate' ) ),
									'pending' => array( __( 'Pending review', 'openplug-duplicate' ), __( 'Waits for an editor to approve it.', 'openplug-duplicate' ) ),
									'private' => array( __( 'Private', 'openplug-duplicate' ), __( 'Already on the site, but only editors and administrators see it. Who is not allowed to publish gets a draft.', 'openplug-duplicate' ) ),
								),
							),
							'author' => array(
								'type'    => 'radio',
								'label'   => __( 'Author of the copy', 'openplug-duplicate' ),
								'options' => array(
									'current'  => __( 'Who makes the copy', 'openplug-duplicate' ),
									'original' => __( 'The author of the original', 'openplug-duplicate' ),
								),
							),
						),
					),
					array(
						'title'  => __( 'What is copied', 'openplug-duplicate' ),
						'text'   => __( 'Title and content always are. The rest is on for a copy that looks the same.', 'openplug-duplicate' ),
						'fields' => array(
							'copy' => array(
								'type'    => 'checks',
								'label'   => __( 'Copy also', 'openplug-duplicate' ),
								'options' => array(
									'terms'     => __( 'Categories, tags and other taxonomies', 'openplug-duplicate' ),
									'thumbnail' => __( 'Featured image', 'openplug-duplicate' ),
									'meta'      => array( __( 'Custom fields and page template', 'openplug-duplicate' ), __( 'What other plugins keep about the content is here too, such as what a page builder needs.', 'openplug-duplicate' ) ),
									'excerpt'   => __( 'Excerpt', 'openplug-duplicate' ),
									'parent'    => __( 'Parent and order', 'openplug-duplicate' ),
									'password'  => __( 'Password', 'openplug-duplicate' ),
								),
							),
						),
					),
					array(
						'id'     => 'who',
						'title'  => __( 'Who can duplicate, and what', 'openplug-duplicate' ),
						'text'   => __( 'Nobody gets more than their role allows: they copy only what they may edit, and publish only if they may publish.', 'openplug-duplicate' ),
						'fields' => array(
							'roles' => array(
								'type'    => 'checks',
								'label'   => __( 'Who can duplicate', 'openplug-duplicate' ),
								'options' => writing_roles(),
								'help'    => __( 'Administrators always can.', 'openplug-duplicate' ),
							),
							'types' => array(
								'type'    => 'checks',
								'label'   => __( 'What can be duplicated', 'openplug-duplicate' ),
								'options' => $types,
							),
						),
					),
					array(
						'title'  => __( 'Advanced', 'openplug-duplicate' ),
						'text'   => __( 'Custom fields to leave out.', 'openplug-duplicate' ),
						'closed' => true,
						'fields' => array(
							'skip_meta' => array(
								'type'  => 'lines',
								'label' => __( 'Custom fields not copied', 'openplug-duplicate' ),
								'help'  => __( 'One name per line. An asterisk matches any text, as in <code>_stats_*</code>.', 'openplug-duplicate' ),
							),
						),
					),
				),
			),
		),
	);
}

/**
 * How things are, for Home and for our page.
 *
 * @param array[]|null $left As from online_leftovers(), when it is already known.
 * @return array
 */
function overview( $left = null ) {
	$left  = is_array( $left ) ? $left : online_leftovers();
	$count = count_copies();
	$todo  = array();
	if ( $left ) {
		$todo[] = array(
			'state'  => 'warning',
			/* translators: %s: number of copies. */
			'title'  => sprintf( _n( '%s copy is online and still looks like a copy', '%s copies are online and still look like copies', count( $left ), 'openplug-duplicate' ), number_format_i18n( count( $left ) ) ),
			'text'   => __( 'Visitors and search engines see it in the title or in the address.', 'openplug-duplicate' ),
			'url'    => settings()->url( 'copies' ),
			'button' => __( 'Correct', 'openplug-duplicate' ),
		);
	}
	$troubles = troubles();
	if ( $troubles ) {
		array_unshift(
			$todo,
			array(
				'state'  => 'bad',
				/* translators: %s: title. */
				'title'  => sprintf( __( 'The new version of “%s” did not go online', 'openplug-duplicate' ), plain( get_post( (int) array_key_first( $troubles ) ) ) ),
				'text'   => (string) reset( $troubles ),
				'url'    => settings()->url( 'copies' ),
				'button' => __( 'Look at it', 'openplug-duplicate' ),
			)
		);
	}
	return array(
		'state'  => $todo ? $todo[0]['state'] : 'good',
		'title'  => $todo ? $todo[0]['title'] : __( 'All is well', 'openplug-duplicate' ),
		'text'   => '',
		'number' => $count['all'] ? number_format_i18n( $count['all'] ) : '',
		'label'  => _n( 'copy on the site', 'copies on the site', $count['all'], 'openplug-duplicate' ),
		'todo'   => $todo,
	);
}

/**
 * Prints the tab of the copies.
 */
function render_copies() {
	$left  = online_leftovers( true );
	$count = count_copies();

	$troubles = troubles();

	if ( $troubles ) {
		$state = 'bad';
		$title = __( 'A new version did not go online', 'openplug-duplicate' );
		$text  = esc_html__( 'It is here below with the reason. The page online is still the one before.', 'openplug-duplicate' );
	} elseif ( $left ) {
		$state = 'warning';
		/* translators: %s: number of copies. */
		$title = sprintf( _n( '%s copy is online with something of its original', '%s copies are online with something of their original', count( $left ), 'openplug-duplicate' ), number_format_i18n( count( $left ) ) );
		$text  = esc_html__( 'Correct what is not meant, here below. What is there on purpose can stay.', 'openplug-duplicate' );
	} elseif ( $count['all'] ) {
		$state = 'good';
		$title = __( 'All is well', 'openplug-duplicate' );
		$text  = esc_html__( 'No copy that is online says “copy” or leads to its original.', 'openplug-duplicate' );
	} else {
		$state = 'good';
		$title = __( 'Ready to use', 'openplug-duplicate' );
		$text  = esc_html__( 'Open the list of your pages or posts, move over a title and click “Duplicate”.', 'openplug-duplicate' );
	}
	$first = supported_post_types();
	$first = in_array( 'page', $first, true ) ? 'page' : (string) reset( $first );
	settings()->status(
		$state,
		$title,
		$text,
		$count['all'] ? array(
			__( 'Copies on the site', 'openplug-duplicate' )  => number_format_i18n( $count['all'] ),
			__( 'Not online yet', 'openplug-duplicate' )       => number_format_i18n( $count['waiting'] ),
			__( 'Never changed', 'openplug-duplicate' )        => number_format_i18n( $count['fresh'] ),
		) : array(),
		$troubles || $left || '' === $first ? null : static function () use ( $first ) {
			/* translators: %s: content type, such as Pages. */
			echo '<a class="button button-primary" href="' . esc_url( add_query_arg( 'post_type', $first, admin_url( 'edit.php' ) ) ) . '">' . esc_html( sprintf( __( 'Open the list: %s', 'openplug-duplicate' ), get_post_type_object( $first )->labels->name ) ) . '</a>';
		}
	);
	render_versions( $troubles );
	render_leftovers( $left );
	render_templates();
	render_fresh();
	render_menus();
}

/**
 * Prints the new versions somebody is working on.
 *
 * @param string[] $troubles Reasons of those that did not go online, by post ID.
 */
function render_versions( array $troubles ) {
	$all = array_filter( array_slice( new_versions(), 0, 50, true ), __NAMESPACE__ . '\\to_replace' );
	if ( ! $all ) {
		return;
	}
	settings()->open_panel( __( 'New versions in progress', 'openplug-duplicate' ), __( 'Drafts that will take the place of a page. The pages online do not change until then.', 'openplug-duplicate' ) );
	echo '<div class="openplug-body"><ul class="openplug-records">';
	foreach ( $all as $page => $id ) {
		$page    = get_post( $page );
		$post    = get_post( $id );
		$changed = changed_since( $id, $page );
		echo '<li><div><strong>' . linked( $post ) . '</strong>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped by linked().
		if ( isset( $troubles[ $id ] ) ) {
			echo '<p><span class="openplug-mood openplug-bad">' . esc_html__( 'It did not go online', 'openplug-duplicate' ) . '</span> ' . esc_html( $troubles[ $id ] ) . '</p>';
		} else {
			echo '<p>' . esc_html( what_will_happen( $post, $page ) ) . '</p>';
		}
		echo ( $changed ? '<p>' . esc_html( $changed ) . '</p>' : '' ) . '</div><div class="openplug-buttons">';
		if ( may_replace( $page ) ) {
			printf( '<a class="button" href="%s" data-openplug-confirm="%s" data-openplug-yes="%s">%s</a> ', esc_url( online_url( $post ) ), esc_attr( online_question( $id, $page ) ), esc_attr__( 'Put it online', 'openplug-duplicate' ), esc_html__( 'Put it online now', 'openplug-duplicate' ) );
		}
		printf( '<a class="button" href="%s">%s</a></div></li>', esc_url( get_permalink( $page ) ), esc_html__( 'See the page online', 'openplug-duplicate' ) );
	}
	echo '</ul></div>';
	settings()->close_panel();
}

/**
 * Prints what is left of the originals in the copies that are online, each with its buttons.
 *
 * @param array[] $left As from online_leftovers().
 */
function render_leftovers( array $left ) {
	if ( ! $left ) {
		return;
	}
	settings()->open_panel( __( 'To look at', 'openplug-duplicate' ), __( 'Copies that are online, or are about to be.', 'openplug-duplicate' ) );
	echo '<div class="openplug-body"><ul class="openplug-records">';
	foreach ( $left as $one ) {
		$post = $one['post'];
		$from = original( $post->ID );
		echo '<li><div><strong>' . linked( $post ) . '</strong> '; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped by linked().
		if ( $from ) {
			/* translators: %s: title, with a link. */
			echo '<span class="openplug-from">' . sprintf( esc_html__( 'Copy of %s', 'openplug-duplicate' ), linked( $from ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped by linked().
		}
		foreach ( in_words( $one['left'] ) as $what => $text ) {
			echo '<p>' . esc_html( $text ) . '<br>';
			printf( '<a class="button button-small" href="%s">%s</a> ', esc_url( fix_url( $post, $what ) ), esc_html( button_for( $what ) ) );
			printf( '<a href="%s">%s</a></p>', esc_url( fix_url( $post, 'leave-' . $what ) ), esc_html__( 'It is fine as it is', 'openplug-duplicate' ) );
		}
		if ( ! $from ) {
			printf( '<p><a href="%s">%s</a></p>', esc_url( fix_url( $post, 'forget' ) ), esc_html__( 'It is not a copy any more', 'openplug-duplicate' ) );
		}
		echo '</div></li>';
	}
	echo '</ul></div>';
	settings()->close_panel();
}

/**
 * Prints the templates.
 */
function render_templates() {
	$all = templates();
	settings()->open_panel( __( 'Your templates', 'openplug-duplicate' ), $all ? __( 'What new pages can start from. They are also under “New” in the toolbar, for everybody who writes.', 'openplug-duplicate' ) : __( 'For pages that always start in the same way. Click “Duplicate” on one you have already written, then “Use it as a template”: new ones can start from it.', 'openplug-duplicate' ), ! $all );
	echo '<div class="openplug-body">';
	if ( $all ) {
		echo '<ul class="openplug-records">';
		foreach ( $all as $post ) {
			echo '<li><div><strong>' . linked( $post ) . '</strong> <span class="openplug-from">' . esc_html( get_post_type_object( $post->post_type )->labels->singular_name ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped by linked().
			printf( '<a class="button" href="%s">%s</a>', esc_url( template_url( $post, false ) ), esc_html__( 'Not a template any more', 'openplug-duplicate' ) );
			echo '</li>';
		}
		echo '</ul><p>';
		foreach ( array_unique( wp_list_pluck( $all, 'post_type' ) ) as $type ) {
			printf( '<a class="button" href="%s">%s</a> ', esc_url( new_url( $type ) ), esc_html( new_label( $type ) ) );
		}
		echo '</p>';
	} else {
		echo '<p>' . esc_html__( 'There is no template yet.', 'openplug-duplicate' ) . '</p>';
	}
	echo '</div>';
	settings()->close_panel( ! $all );
}

/**
 * Prints where the copies that nobody has changed are: often they are there by mistake.
 */
function render_fresh() {
	$links = array();
	foreach ( supported_post_types() as $type ) {
		$count = count_in_list( $type );
		if ( $count['fresh'] ) {
			$links[] = '<li><a href="' . esc_url( copies_url( $type, 'fresh' ) ) . '">' . esc_html( get_post_type_object( $type )->labels->name ) . '</a> <span class="openplug-tag">' . esc_html( number_format_i18n( $count['fresh'] ) ) . '</span></li>';
		}
	}
	if ( $links ) {
		settings()->open_panel( __( 'Copies nobody has changed', 'openplug-duplicate' ), __( 'Exactly as they were made. If you do not need them, choose them in the list and move them to the Trash.', 'openplug-duplicate' ) );
		echo '<div class="openplug-body"><ul>' . implode( '', $links ) . '</ul></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
		settings()->close_panel();
	}
}
