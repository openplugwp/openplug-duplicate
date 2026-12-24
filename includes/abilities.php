<?php
/**
 * What an AI, or any other program, can do with the plugin. How it is reached is in actions.php.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

/**
 * The actions of this plugin, besides those every plugin has. Whoever writes may ask: what each person can do with each
 * page is checked one by one.
 *
 * @return array[]
 */
function actions() {
	$id     = array(
		'type'        => 'integer',
		'minimum'     => 1,
		'description' => 'ID of the page, post, product or other content.',
	);
	$status = array(
		'type'        => 'string',
		'enum'        => array( 'draft', 'pending', 'private' ),
		'description' => 'Status of the copies. Without it, the one of the settings.',
	);
	return array(
		'duplicate'         => array(
			'label'       => __( 'Duplicate', 'openplug-duplicate' ),
			'told'        => __( 'Copies made', 'openplug-duplicate' ),
			'description' => 'Makes a copy of one or more pages, with their pictures, categories, fields and what a page builder keeps. Copies are never online. Then change what is different, and use check-copies before they are published.',
			'kind'        => 'change',
			'capability'  => 'edit_posts',
			'input'       => array(
				'ids'         => array(
					'type'        => 'array',
					'minItems'    => 1,
					'maxItems'    => 200,
					'items'       => array( 'type' => 'integer' ),
					'description' => 'IDs of the originals.',
				),
				'title'       => array(
					'type'        => 'string',
					'description' => 'Title of the copy, when the original is only one.',
				),
				'slug'        => array(
					'type'        => 'string',
					'description' => 'Last part of its address, when the original is only one.',
				),
				'status'      => $status,
				'type'        => array(
					'type'        => 'string',
					'description' => 'Another content type for the copy, such as page or post, when the original is only one.',
				),
				'pages_below' => array(
					'type'        => 'boolean',
					'description' => 'true: copies the pages below it too, and the links between them lead to the copies. When the original is only one.',
				),
			),
			'required'    => array( 'ids' ),
			'returns'     => 'copies: id, title, status, edit; making (true when the others are being made in the background), problems, and undo, which takes away the copies nobody has touched.',
			'example'     => array(
				'ids'   => array( 12 ),
				'title' => 'Summer offer',
			),
			'run'         => __NAMESPACE__ . '\\act_duplicate',
		),
		'make-versions'     => array(
			'label'       => __( 'Many versions from a list', 'openplug-duplicate' ),
			'told'        => __( 'Versions made from a list', 'openplug-duplicate' ),
			'description' => 'Makes one copy for each line of a list, changing a word in the title, text and fields: from "Plumber in Milan" one page for each town. Pages that differ only in one word are of little use to visitors and search engines: say it to the person, and write something true and different in each.',
			'kind'        => 'change',
			'capability'  => 'edit_posts',
			'input'       => array(
				'id'      => $id,
				'word'    => array(
					'type'        => 'string',
					'description' => 'The word that changes, written as in the page.',
				),
				'becomes' => array(
					'type'        => 'array',
					'minItems'    => 1,
					'maxItems'    => MOST,
					'items'       => array( 'type' => 'string' ),
					'description' => 'What it becomes, one for each copy.',
				),
				'status'  => $status,
			),
			'required'    => array( 'id', 'word', 'becomes' ),
			'returns'     => 'As duplicate.',
			'run'         => __NAMESPACE__ . '\\act_versions',
		),
		'take-copies-away' => array(
			'label'       => __( 'Put back what there was', 'openplug-duplicate' ),
			'description' => '',
			'kind'        => 'change',
			'capability'  => 'edit_posts',
			'inner'       => true,
			'run'         => __NAMESPACE__ . '\\take_copies_away',
		),
		'undo-copies'       => array(
			'label'       => __( 'Take away the copies just made', 'openplug-duplicate' ),
			'told'        => __( 'Copies taken away', 'openplug-duplicate' ),
			'description' => 'Takes away the copies made by duplicate or make-versions, with the key given in "undo", within a day. Those that somebody has changed stay.',
			'kind'        => 'change',
			'capability'  => 'edit_posts',
			'input'       => array( 'key' => array( 'type' => 'string' ) ),
			'required'    => array( 'key' ),
			'returns'     => 'gone (titles), kept (IDs of those that stay).',
			'run'         => static function ( $input ) {
				$key  = $input['key'];
				$made = recall( $key );
				if ( ! $made || empty( $made['ids'] ) ) {
					return new \WP_Error( 'openplug_too_late', __( 'It is too late to undo this. The copies are still there: move to the Trash those you do not need.', 'openplug-duplicate' ), array( 'status' => 404 ) );
				}
				$made['todo'] = array();
				keep( $key, $made );
				wp_clear_scheduled_hook( GO_ON, array( $key ) );
				$done = undo( $made['ids'] );
				delete_transient( 'openplug_duplicate_' . $key );
				return array(
					'gone' => array_values( $done['gone'] ),
					'kept' => $done['kept'],
				);
			},
		),
		'check-copies'      => array(
			'label'       => __( 'What copies still have of their original', 'openplug-duplicate' ),
			'description' => 'Finds what was forgotten in copies: "(copy)" in the title, "-copy" in the address, links that lead to the original.',
			'capability'  => 'edit_posts',
			'input'       => array( 'id' => array( 'description' => 'ID of one copy. Without it, all those that are online.' ) + $id ),
			'returns'     => 'copies: id, title, original (its ID), left: what (title, address or links) and text.',
			'run'         => __NAMESPACE__ . '\\act_check',
		),
		'correct-copy'      => array(
			'label'       => __( 'Correct a copy', 'openplug-duplicate' ),
			'told'        => __( 'Copy corrected', 'openplug-duplicate' ),
			'description' => 'Corrects one thing found by check-copies, or takes note that it is there on purpose.',
			'kind'        => 'change',
			'capability'  => 'edit_posts',
			'input'       => array(
				'id'      => $id,
				'what'    => array(
					'type' => 'string',
					'enum' => array( 'title', 'address', 'links' ),
				),
				'is_fine' => array(
					'type'        => 'boolean',
					'description' => 'true: changes nothing, and it is not mentioned again.',
				),
			),
			'required'    => array( 'id', 'what' ),
			'returns'     => 'done, message.',
			'run'         => static function ( $input ) {
				$post = get_post( $input['id'] );
				if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
					return not_yours();
				}
				if ( ! empty( $input['is_fine'] ) ) {
					it_is_fine( $post->ID, $input['what'] );
					return array(
						'done'    => true,
						'message' => 'It stays as it is.',
					);
				}
				$done = correct( $post, $input['what'] );
				return is_wp_error( $done ) ? $done : array(
					'done'    => true,
					'message' => wp_strip_all_tags( $done ),
				);
			},
		),
		'start-new-version' => array(
			'label'       => __( 'Rework a page that is online', 'openplug-duplicate' ),
			'told'        => __( 'New version of a page started', 'openplug-duplicate' ),
			'description' => 'Makes a draft with everything of a page that is online, to change it calmly while visitors see the page as it is. When it is ready, publish-new-version puts it in its place. The safest way to change much of an important page.',
			'kind'        => 'change',
			'capability'  => 'edit_posts',
			'input'       => array( 'id' => $id ),
			'required'    => array( 'id' ),
			'returns'     => 'version (id, title, status, edit), was_there (true when somebody had started it already).',
			'run'         => static function ( $input ) {
				$page = get_post( $input['id'] );
				$all  = new_versions();
				if ( $page && isset( $all[ $page->ID ] ) && current_user_can( 'edit_post', $all[ $page->ID ] ) ) {
					return array(
						'version'   => describe_copy( $all[ $page->ID ] ),
						'was_there' => true,
					);
				}
				if ( ! can_rework( $page ) ) {
					return new \WP_Error( 'openplug_not_allowed', __( 'A new version can be started only of what is online and you may change. Nothing has changed.', 'openplug-duplicate' ), array( 'status' => 403 ) );
				}
				$new = start_version( $page );
				return is_wp_error( $new ) ? $new : array(
					'version'   => describe_copy( $new ),
					'was_there' => false,
				);
			},
		),
		'publish-new-version' => array(
			'label'       => __( 'Put a new version in its place', 'openplug-duplicate' ),
			'told'        => __( 'New version put online', 'openplug-duplicate' ),
			'description' => 'Puts a draft made by start-new-version in the place of the page online. Address, date, author and comments stay those of the page. What the page was like before goes in the Trash, and can come back.',
			'kind'        => 'delete',
			'capability'  => 'edit_posts',
			'input'       => array(
				'version' => array(
					'type'        => 'integer',
					'description' => 'ID of the draft.',
				),
			),
			'required'    => array( 'version' ),
			'warning'     => static function ( $input ) {
				return warn_of_replacement( $input );
			},
			'returns'     => 'done, page (id, title, status, edit), address, and undo.',
			'run'         => __NAMESPACE__ . '\\act_publish',
		),
		'bring-page-back'   => array(
			'label'       => __( 'Put a page back as it was', 'openplug-duplicate' ),
			'told'        => __( 'Page put back as it was', 'openplug-duplicate' ),
			'description' => 'Puts a page back to what it was like before its last new version. What is online now becomes a draft.',
			'kind'        => 'change',
			'capability'  => 'edit_posts',
			'input'       => array(
				'before' => array(
					'type'        => 'integer',
					'description' => 'ID given by publish-new-version in "undo".',
				),
			),
			'required'    => array( 'before' ),
			'returns'     => 'done, page.',
			'run'         => static function ( $input ) {
				$old  = get_post( $input['before'] );
				$page = $old ? get_post( (int) get_post_meta( $old->ID, WAS, true ) ) : null;
				if ( ! $page ) {
					return new \WP_Error( 'openplug_not_found', __( 'What the page was like before is not there any more: the Trash was emptied, or it was already put back. Nothing has changed.', 'openplug-duplicate' ), array( 'status' => 404 ) );
				}
				if ( ! may_replace( $page ) || ! current_user_can( 'edit_post', $page->ID ) ) {
					return not_yours();
				}
				$done = put_back( $old );
				return is_wp_error( $done ) ? $done : array(
					'done' => true,
					'page' => describe_copy( $page->ID ),
				);
			},
		),
		'list-templates'    => array(
			'label'       => __( 'Templates', 'openplug-duplicate' ),
			'description' => 'Lists the pages that somebody chose as a starting point for new ones.',
			'capability'  => 'edit_posts',
			'returns'     => 'templates: id, title, type.',
			'run'         => static function () {
				$list = array();
				foreach ( array_filter( templates(), __NAMESPACE__ . '\\can_start_from' ) as $post ) {
					$list[] = array(
						'id'    => $post->ID,
						'title' => plain( $post ),
						'type'  => $post->post_type,
					);
				}
				return array( 'templates' => $list );
			},
		),
		'set-template'      => array(
			'label'       => __( 'Make a page a template, or not any more', 'openplug-duplicate' ),
			'told'        => __( 'Templates changed', 'openplug-duplicate' ),
			'description' => 'Everybody who writes on the site can then start a new page from it.',
			'kind'        => 'change',
			'capability'  => 'edit_posts',
			'input'       => array(
				'id' => $id,
				'on' => array( 'type' => 'boolean' ),
			),
			'required'    => array( 'id', 'on' ),
			'returns'     => 'done, and undo.',
			'run'         => static function ( $input ) {
				if ( ! can_set_template( get_post( $input['id'] ) ) ) {
					return not_yours();
				}
				$input['on'] ? update_post_meta( $input['id'], TEMPLATE, 1 ) : delete_post_meta( $input['id'], TEMPLATE );
				return array(
					'done' => true,
					'undo' => array(
						'action' => 'openplug-duplicate/set-template',
						'input'  => array( 'on' => ! $input['on'] ) + $input,
					),
				);
			},
		),
		'start-from-template' => array(
			'label'       => __( 'Start from a template', 'openplug-duplicate' ),
			'told'        => __( 'Page started from a template', 'openplug-duplicate' ),
			'description' => 'Makes a draft from a template given by list-templates.',
			'kind'        => 'change',
			'capability'  => 'edit_posts',
			'input'       => array(
				'template' => array( 'type' => 'integer' ),
				'title'    => array( 'type' => 'string' ),
			),
			'required'    => array( 'template', 'title' ),
			'returns'     => 'draft: id, title, status, edit.',
			'run'         => static function ( $input ) {
				$post = get_post( $input['template'] );
				if ( ! can_start_from( $post ) ) {
					return new \WP_Error( 'openplug_not_found', __( 'This template is not there any more, or you may not use it. Choose another.', 'openplug-duplicate' ), array( 'status' => 404 ) );
				}
				$new = duplicate(
					$post,
					array(
						'title'  => sanitize_text_field( $input['title'] ),
						'status' => 'draft',
						'author' => get_current_user_id(),
						'mark'   => false,
					)
				);
				if ( is_wp_error( $new ) ) {
					return $new;
				}
				link_together( $new, array( $post->ID => $new ) );
				return array( 'draft' => describe_copy( $new ) );
			},
		),
		'list-menus'        => array(
			'label'       => __( 'Menus that can be copied', 'openplug-duplicate' ),
			'description' => 'Lists the menus of the site.',
			'capability'  => 'edit_theme_options',
			'returns'     => 'menus: menu (its id here), name.',
			'run'         => static function () {
				$list = array();
				foreach ( menus() as $menu => $name ) {
					$list[] = compact( 'menu', 'name' );
				}
				return array( 'menus' => $list );
			},
		),
		'copy-menu'         => array(
			'label'       => __( 'Copy a menu', 'openplug-duplicate' ),
			'told'        => __( 'Menu copied', 'openplug-duplicate' ),
			'description' => 'Copies a menu given by list-menus. Visitors do not see the copy until somebody chooses it for a place of the theme.',
			'kind'        => 'change',
			'capability'  => 'edit_theme_options',
			'input'       => array( 'menu' => array( 'type' => 'string' ) ),
			'required'    => array( 'menu' ),
			'returns'     => 'done, menu (id of the copy here).',
			'run'         => static function ( $input ) {
				if ( ! may_use() || ! isset( menus()[ $input['menu'] ] ) ) {
					return new \WP_Error( 'openplug_not_found', 'There is no menu with this id. Read them with list-menus. Nothing has changed.', array( 'status' => 404 ) );
				}
				list( $kind, $number ) = explode( '-', $input['menu'], 2 );
				$new                   = 'block' === $kind ? copy_block_menu( (int) $number ) : copy_menu( (int) $number );
				return is_wp_error( $new ) ? $new : array(
					'done' => true,
					'menu' => $kind . '-' . $new,
				);
			},
		),
	);
}

/**
 * Says no to who may not.
 *
 * @return \WP_Error
 */
function not_yours() {
	return new \WP_Error( 'openplug_not_allowed', 'It is not there, or the person signed in may not do this with it. Nothing has changed.', array( 'status' => 403 ) );
}

/**
 * A page just made, for the answers.
 *
 * @param int $id Post ID.
 * @return array
 */
function describe_copy( $id ) {
	$post = get_post( $id );
	return array(
		'id'     => (int) $id,
		'title'  => $post ? plain( $post ) : '',
		'status' => $post ? $post->post_status : '',
		'edit'   => (string) get_edit_post_link( $id, 'raw' ),
	);
}

/**
 * Makes copies, and says how it went.
 *
 * @param array[]|\WP_Error $tasks See start().
 * @return array|\WP_Error
 */
function make_and_tell( $tasks ) {
	if ( is_wp_error( $tasks ) ) {
		return $tasks;
	}
	$key  = start( $tasks );
	$made = go_on( $key, 15 );
	way_of_copies( $key );
	$text = story( $made, $key );
	return array(
		'copies'   => array_map( __NAMESPACE__ . '\\describe_copy', array_keys( $made['ids'] ) ),
		'making'   => $text['running'],
		'problems' => in_array( $text['type'], array( 'warning', 'error' ), true ) ? $text['text'] : '',
		'undo'     => $made['ids'] || $made['todo'] ? array(
			'action' => 'openplug-duplicate/undo-copies',
			'input'  => array( 'key' => $key ),
		) : null,
	);
}

/**
 * Action: copies some pages.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_duplicate( array $input ) {
	$ids     = array_values( array_unique( $input['ids'] ) );
	$choices = array_intersect_key( $input, array( 'status' => 1 ) );
	$only    = array_intersect_key( $input, array_flip( array( 'title', 'slug', 'type', 'pages_below' ) ) );
	if ( count( $ids ) > 1 ) {
		if ( $only ) {
			return new \WP_Error( 'openplug_only_one', 'title, slug, type and pages_below are for one original at a time. Nothing was made.', array( 'status' => 400 ) );
		}
		$tasks = array();
		foreach ( $ids as $id ) {
			$tasks[] = compact( 'choices' ) + array( 'post' => $id );
		}
		return make_and_tell( $tasks );
	}
	$post = get_post( $ids[0] );
	if ( ! can_duplicate( $post ) ) {
		return not_yours();
	}
	if ( isset( $input['title'] ) ) {
		$choices['title'] = sanitize_text_field( $input['title'] );
	}
	if ( isset( $input['slug'] ) ) {
		$choices['slug'] = sanitize_title( $input['slug'] );
	}
	if ( isset( $input['type'] ) && $input['type'] !== $post->post_type ) {
		if ( ! isset( types_for( $post )[ $input['type'] ] ) ) {
			return new \WP_Error( 'openplug_wrong_type', 'The copy can be only one of these: ' . implode( ', ', array_keys( types_for( $post ) ) ) . '. Nothing was made.', array( 'status' => 400 ) );
		}
		if ( ! empty( $input['pages_below'] ) ) {
			return new \WP_Error( 'openplug_choose_one', __( 'Choose one of the two: with the pages below it, or another content type. Nothing was made.', 'openplug-duplicate' ), array( 'status' => 400 ) );
		}
		$choices['type'] = $input['type'];
	}
	return make_and_tell(
		empty( $input['pages_below'] ) ? array(
			array(
				'post'    => $post->ID,
				'choices' => $choices,
			),
		) : tree_tasks( $post, $choices )
	);
}

/**
 * Action: one copy for each line of a list.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_versions( array $input ) {
	$post = get_post( $input['id'] );
	if ( ! can_duplicate( $post ) ) {
		return not_yours();
	}
	return make_and_tell( many_tasks( $post, array_intersect_key( $input, array( 'status' => 1 ) ), $input['word'], $input['becomes'] ) );
}

/**
 * Action: what copies still have of their original.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_check( array $input ) {
	if ( isset( $input['id'] ) ) {
		$post = get_post( $input['id'] );
		if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
			return not_yours();
		}
		$found = array(
			array(
				'post' => $post,
				'left' => leftovers( $post ),
			),
		);
	} else {
		$found = online_leftovers( true );
	}
	$list = array();
	foreach ( $found as $item ) {
		if ( ! current_user_can( 'edit_post', $item['post']->ID ) ) {
			continue;
		}
		$left = array();
		foreach ( in_words( $item['left'] ) as $what => $text ) {
			$left[] = array(
				'what' => $what,
				'text' => wp_strip_all_tags( $text ),
			);
		}
		$list[] = array(
			'id'       => $item['post']->ID,
			'title'    => plain( $item['post'] ),
			'original' => (int) get_post_meta( $item['post']->ID, MARK, true ),
			'left'     => $left,
		);
	}
	return array( 'copies' => $list );
}

/**
 * The draft of a new version and the page it is for, when the person signed in may put it there.
 *
 * @param int $id Post ID of the draft.
 * @return \WP_Post[]|\WP_Error
 */
function draft_and_page( $id ) {
	$post = get_post( $id );
	$page = $post ? to_replace( $post->ID ) : null;
	if ( ! $page || 'trash' === $post->post_status ) {
		return new \WP_Error( 'openplug_not_found', __( 'There is no page online for this one to replace. Nothing has changed.', 'openplug-duplicate' ), array( 'status' => 409 ) );
	}
	if ( ! current_user_can( 'edit_post', $post->ID ) || ! may_replace( $page ) ) {
		return new \WP_Error( 'openplug_not_allowed', __( 'Your role does not allow to change the page online. Ask somebody who can publish: nothing has changed.', 'openplug-duplicate' ), array( 'status' => 403 ) );
	}
	return array( $post, $page );
}

/**
 * What happens when a new version takes its place.
 *
 * @param array $input Input.
 * @return string|\WP_Error
 */
function warn_of_replacement( $input ) {
	$both = draft_and_page( $input['version'] );
	if ( is_wp_error( $both ) ) {
		return $both;
	}
	$since = changed_since( $both[0]->ID, $both[1] );
	return sprintf( 'Visitors see the new version of "%s" at once, at the same address. What is online now goes in the Trash and can come back with bring-page-back.', plain( $both[1] ) ) . ( '' === $since ? '' : ' ' . wp_strip_all_tags( $since ) );
}

/**
 * Action: puts a new version in its place.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_publish( array $input ) {
	$both = draft_and_page( $input['version'] );
	$old  = is_wp_error( $both ) ? $both : replace( $both[0], $both[1] );
	return is_wp_error( $old ) ? $old : array(
		'done'    => true,
		'page'    => describe_copy( $both[1]->ID ),
		'address' => (string) get_permalink( $both[1]->ID ),
		'undo'    => array(
			'action' => 'openplug-duplicate/bring-page-back',
			'input'  => array( 'before' => $old ),
		),
	);
}
