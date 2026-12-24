<?php
/**
 * Makes the copies: who may, and what goes in them.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

add_action( 'deleted_post', __NAMESPACE__ . '\\forget_original', 10, 2 );
add_action( 'post_updated', __NAMESPACE__ . '\\forget_fresh' );
add_filter( 'wxr_export_skip_postmeta', __NAMESPACE__ . '\\stay_out_of_exports', 10, 2 );

/**
 * Post types that can be duplicated: everything editable in the admin, except:
 * - media: a file is not a draft;
 * - parts of the theme, which WordPress finds by their slug;
 * - WooCommerce products and orders: it has its own Duplicate, which handles SKUs and lookup tables;
 * - field groups and content types of ACF: they are found by a key that a copy can't have, and ACF has its own Duplicate.
 *
 * @return string[]
 */
function available_post_types() {
	$types = get_post_types( array( 'show_ui' => true ) );
	$types = array_diff( $types, array( 'attachment', 'product', 'shop_order', 'shop_coupon', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_global_styles', 'wp_font_family', 'wp_font_face', 'acf-field-group', 'acf-post-type', 'acf-taxonomy', 'acf-ui-options-page' ) );
	if ( function_exists( 'wc_get_order_types' ) ) {
		$types = array_diff( $types, wc_get_order_types() ); // Subscriptions and the like are orders too.
	}

	/**
	 * Filters the post types that show the Duplicate action.
	 *
	 * @param string[] $types Post type names.
	 */
	return array_values( array_filter( (array) apply_filters( 'openplug_duplicate_post_types', $types ), 'post_type_exists' ) );
}

/**
 * Post types that show the link: the available ones, minus those hidden in the settings.
 *
 * @return string[]
 */
function supported_post_types() {
	return array_diff( available_post_types(), (array) settings()->get( 'exclude_types' ) );
}

/**
 * Whether the current user may duplicate a post: they must be able to edit
 * the original and to create new content of the same type.
 *
 * @param \WP_Post|null $post Post to check.
 * @return bool
 */
function can_duplicate( $post ) {
	if ( ! may_use() || ! $post instanceof \WP_Post || 'trash' === $post->post_status || 'auto-draft' === $post->post_status ) {
		return false;
	}
	if ( ! in_array( $post->post_type, supported_post_types(), true ) ) {
		return false;
	}
	$type = get_post_type_object( $post->post_type );

	return $type && current_user_can( $type->cap->create_posts ) && current_user_can( 'edit_post', $post->ID );
}

/**
 * Content types a copy can become: those with a page on the site, that the current user may write.
 *
 * @param \WP_Post $post Original post.
 * @return string[] Name of each, its own first. Empty when there is no choice.
 */
function types_for( $post ) {
	$types = array( $post->post_type => get_post_type_object( $post->post_type )->labels->singular_name );
	foreach ( is_post_type_viewable( $post->post_type ) ? supported_post_types() : array() as $name ) {
		$type = get_post_type_object( $name );
		if ( is_post_type_viewable( $type ) && current_user_can( $type->cap->create_posts ) ) {
			$types[ $name ] = $type->labels->singular_name;
		}
	}
	return count( $types ) > 1 ? $types : array();
}

/**
 * Copies a post, as the settings say. If something can't be copied, no copy is left.
 *
 * Does not check who may copy: call can_duplicate() first. It does check that neither the
 * settings nor the choices give the current user more than their role allows.
 *
 * @param \WP_Post $post    Post to copy.
 * @param array    $choices What is decided for this copy only: title, slug, type (another content type), status (draft, pending, private) and copy (as in the settings).
 *                          author: its ID. parent: the page above it. swap: a word, and what it becomes in the copy. whole: everything, whatever the settings leave out. mark: false for a post that must not count as a copy.
 * @return int|\WP_Error New post ID.
 */
function duplicate( $post, array $choices = array() ) {
	$whole  = ! empty( $choices['whole'] );
	$copy   = isset( $choices['copy'] ) ? (array) $choices['copy'] : (array) settings()->get( 'copy' );
	$copy   = $whole ? array( 'terms', 'meta', 'thumbnail', 'excerpt', 'parent', 'password' ) : $copy;
	$mark   = ! isset( $choices['mark'] ) || $choices['mark'];
	$status = isset( $choices['status'] ) && in_array( $choices['status'], array( 'draft', 'pending', 'private' ), true ) ? $choices['status'] : settings()->get( 'status' );
	$type   = get_post_type_object( isset( $choices['type'] ) ? $choices['type'] : $post->post_type );
	$user   = get_current_user_id(); // 0 when called from code or WP-CLI, which may do anything.
	$author = $user;
	if ( 'private' === $status && $user && ! current_user_can( $type->cap->publish_posts ) ) {
		$status = 'draft'; // Private content is published content.
	}
	if ( ! $user || ( 'original' === settings()->get( 'author' ) && current_user_can( $type->cap->edit_others_posts ) ) ) {
		$author = $post->post_author;
	}
	$data = array(
		'post_type'             => $type->name,
		'post_status'           => $status,
		'post_author'           => $author,
		'post_title'            => isset( $choices['title'] ) ? trim( $choices['title'] ) : copy_title( $post ),
		'post_name'             => isset( $choices['slug'] ) ? sanitize_title( $choices['slug'] ) : '',
		'post_content'          => $post->post_content,
		'post_content_filtered' => $post->post_content_filtered,
		'post_excerpt'          => in_array( 'excerpt', $copy, true ) ? $post->post_excerpt : '',
		'post_parent'           => in_array( 'parent', $copy, true ) && $type->name === $post->post_type ? $post->post_parent : 0,
		'post_password'         => in_array( 'password', $copy, true ) ? $post->post_password : '',
		'menu_order'            => in_array( 'parent', $copy, true ) ? $post->menu_order : 0,
		'comment_status'        => $post->comment_status,
		'ping_status'           => $post->ping_status,
	);
	if ( ! empty( $choices['author'] ) ) {
		$data['post_author'] = (int) $choices['author'];
	}
	if ( isset( $choices['parent'] ) ) {
		$data['post_parent'] = (int) $choices['parent'];
		$data['menu_order']  = $post->menu_order;
	}
	if ( isset( $choices['swap'] ) ) {
		foreach ( array( 'post_content', 'post_excerpt' ) as $column ) {
			$data[ $column ] = swap_words( $data[ $column ], $choices['swap'][0], $choices['swap'][1] );
		}
		$data['post_content_filtered'] = ''; // Other plugins make it from the content.
	}

	/**
	 * Filters the fields of the copy before it is saved.
	 *
	 * @param array    $data Unslashed wp_insert_post() data.
	 * @param \WP_Post $post Original post.
	 */
	$data   = apply_filters( 'openplug_duplicate_data', $data, $post );
	$exact  = array( 'post_content', 'post_content_filtered', 'post_excerpt' );
	$typed  = isset( $choices['title'] ) && ! in_array( $choices['title'], array( $post->post_title, copy_title( $post ) ), true );
	$new_id = save_exactly( $data, $typed ? $exact : array_merge( $exact, array( 'post_title' ) ) );
	if ( is_wp_error( $new_id ) ) {
		return $new_id;
	}

	$done = in_array( 'terms', $copy, true ) ? copy_terms( $post, $new_id, $whole ) : true;
	$done = $done && copy_meta( $post, $new_id, in_array( 'meta', $copy, true ), in_array( 'thumbnail', $copy, true ), $whole );
	if ( $done && $type->name !== $post->post_type ) {
		$template = (string) get_post_meta( $new_id, '_wp_page_template', true );
		if ( '' !== $template && ! isset( wp_get_theme()->get_page_templates( null, $type->name )[ $template ] ) ) {
			delete_post_meta( $new_id, '_wp_page_template' ); // The theme has it only for the other type.
		}
	}
	$done = $done && ( ! isset( $choices['swap'] ) || swap_meta( $new_id, $choices['swap'][0], $choices['swap'][1] ) );
	$done = $done && ( ! $mark || add_post_meta( $new_id, MARK, $post->ID, true ) );
	if ( ! $done ) {
		wp_delete_post( $new_id, true );
		return new \WP_Error( 'openplug_duplicate', __( 'The database refused part of the copy, so no copy was made. The original has not changed. Try again, and if it happens again ask your hosting provider about database errors.', 'openplug-duplicate' ) );
	}

	// Now that terms and custom fields are there too.
	wp_after_insert_post( $new_id, false, null );

	/**
	 * Fires when a copy is complete.
	 *
	 * @param int      $new_id New post ID.
	 * @param \WP_Post $post   Original post.
	 */
	do_action( 'openplug_duplicated', $new_id, $post );

	$mark && add_post_meta( $new_id, FRESH, 1, true ); // The last thing: whoever saves it from now on takes it away.
	return $new_id;
}

/**
 * Title of the copy, when nobody writes another.
 *
 * @param \WP_Post $post Original post.
 * @return string
 */
function copy_title( $post ) {
	return trim( $post->post_title . ' ' . settings()->get( 'suffix' ) );
}

/**
 * Saves a post with some of its texts exactly as given.
 *
 * WordPress cleans the texts of who may not write any HTML. Those that are already on the site were
 * written by somebody who may: cleaning them would take away videos, forms and scripts without a word.
 *
 * @param array    $data  Unslashed data for wp_insert_post(). With an ID, that post is updated.
 * @param string[] $exact Columns that nothing may change.
 * @param bool     $done  Whether an update is complete, or terms and custom fields still have to follow.
 * @return int|\WP_Error
 */
function save_exactly( array $data, array $exact, $done = true ) {
	$texts = array_intersect_key( $data, array_flip( $exact ) );
	$write = static function ( $row, $post ) use ( $texts ) {
		return empty( $post['openplug_duplicate'] ) ? $row : array_merge( $row, wp_slash( $texts ) );
	};
	// A post can be made only of custom fields.
	$empty = static function ( $refused, $post ) {
		return $refused && empty( $post['openplug_duplicate'] );
	};
	$data['openplug_duplicate'] = 1; // Other posts can be saved meanwhile, by other plugins.
	add_filter( 'wp_insert_post_data', $write, PHP_INT_MAX, 2 );
	add_filter( 'wp_insert_post_empty_content', $empty, PHP_INT_MAX, 2 );
	$id = empty( $data['ID'] ) ? wp_insert_post( wp_slash( $data ), true, false ) : wp_update_post( wp_slash( $data ), true, $done );
	remove_filter( 'wp_insert_post_data', $write, PHP_INT_MAX );
	remove_filter( 'wp_insert_post_empty_content', $empty, PHP_INT_MAX );
	return $id;
}

/**
 * Copies categories, tags, formats and custom taxonomies, in order.
 *
 * As in the editor, only the taxonomies the current user may assign. Those without an
 * editor are data of other plugins, such as the language, and are always copied.
 *
 * @param \WP_Post $post   Original post.
 * @param int      $new_id New post ID.
 * @param bool     $all    Whether to copy also what the current user may not assign, because it changes nothing: the page had it already.
 * @return bool Whether everything was copied.
 */
function copy_terms( $post, $new_id, $all = false ) {
	/**
	 * Filters the taxonomies that are not copied.
	 *
	 * `post_translations` ties a post to its translations: each has one post for each language, so a copy can't join.
	 *
	 * @param string[] $taxonomies Taxonomy names.
	 * @param \WP_Post $post       Original post.
	 */
	$excluded = (array) apply_filters( 'openplug_duplicate_excluded_taxonomies', array( 'post_translations' ), $post );

	$shared = get_object_taxonomies( get_post_type( $new_id ) ); // A copy of another type takes only what both have.
	foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $taxonomy ) {
		if ( ! in_array( $taxonomy->name, $shared, true ) ) {
			continue;
		}
		if ( in_array( $taxonomy->name, $excluded, true ) || ( ! $all && $taxonomy->show_ui && get_current_user_id() && ! current_user_can( $taxonomy->cap->assign_terms ) ) ) {
			continue;
		}
		$terms = wp_get_object_terms(
			$post->ID,
			$taxonomy->name,
			array(
				'fields'  => 'ids',
				'orderby' => 'term_order',
			)
		);
		if ( is_wp_error( $terms ) || is_wp_error( wp_set_object_terms( $new_id, array_map( 'intval', $terms ), $taxonomy->name ) ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Custom fields that belong to one post only, and make no sense in its copy.
 *
 * @param \WP_Post $post Original post.
 * @return string[] Meta keys.
 */
function own_meta( $post ) {
	$own = array_merge(
		cache_meta(),
		array(
			// The history of the original.
			'_edit_lock',
			'_edit_last',
			'_wp_old_slug',
			'_wp_old_date',
			'_wp_trash_meta_status',
			'_wp_trash_meta_time',
			'_wp_desired_post_slug',
			'_pingme',
			'_encloseme',
			'_trackbackme',
			'_wpas_done_all',
			// The address search engines should look at: that of the original.
			'_openplug_seo_canonical',
			'_yoast_wpseo_canonical',
			'rank_math_canonical_url',
			'_seopress_robots_canonical',
			'_siteseo_robots_canonical',
			'_genesis_canonical_uri',
			'_wds_canonical',
			'rank_math_permalink',
			'rank_math_analytic_object_id',
			'rank_math_internal_links_processed',
			// Ties to its translations, or to the post it was itself copied from.
			'_icl_lang_duplicate_of',
			'_dp_original',
			'_dp_is_rewrite_republish_copy',
			// Codes that only one thing can have.
			'_sku',
			'_global_unique_id',
			'edd_sku',
		)
	);

	/**
	 * Filters the custom fields that are not copied.
	 *
	 * @param string[] $keys Meta keys.
	 * @param \WP_Post $post Original post.
	 */
	return array_merge( (array) apply_filters( 'openplug_duplicate_excluded_meta', $own, $post ), marks() );
}

/**
 * Styles and caches made for one post. With these, its copy would look for a file that isn't there, instead of making it.
 *
 * @return string[]
 */
function cache_meta() {
	return array( '_elementor_css', '_elementor_page_assets', '_elementor_element_cache', '_elementor_markdown_cache', '_elementor_controls_usage', '_elementor_global_class_usage_indexed', '_elementor_global_class_usage_indexed_preview', '_elementor_screenshot' );
}

/**
 * Our own custom fields: they are about one post, and only on this site.
 *
 * @return string[]
 */
function marks() {
	return array( MARK, FINE, FRESH, REPLACES, SEEN, PRESSED, WAS, TEMPLATE );
}

/**
 * Whether a custom field counts the visits, the votes or the sales of the original.
 *
 * Some of these names are used for other things too: only plain numbers are counters.
 *
 * @param string $key Meta key.
 * @param int    $id  Post ID.
 * @return bool
 */
function is_counter( $key, $id ) {
	$counters = array( 'views', '_views', 'post_views', 'post_views_count', '_post_views_count', 'post_view_count', 'wpb_post_views_count', 'entry_views', 'pageviews', '_pageviews', '_post_like_count', 'ratings_users', 'ratings_score', 'ratings_average', 'total_sales', '_wc_average_rating', '_wc_review_count', '_edd_download_sales', '_edd_download_earnings' );
	return in_array( $key, $counters, true ) && is_numeric( get_post_meta( $id, $key, true ) );
}

/**
 * Copies custom fields inside the database, exactly as stored.
 *
 * Going through add_post_meta() would unserialize and re-slash every value,
 * which damages data that holds backslashes inside objects.
 *
 * @param \WP_Post $post      Original post.
 * @param int      $new_id    New post ID.
 * @param bool     $fields    Whether to copy custom fields.
 * @param bool     $thumbnail Whether to copy the featured image.
 * @param bool     $whole     Whether to copy also those the settings leave out.
 * @return bool Whether everything was copied.
 */
function copy_meta( $post, $new_id, $fields, $thumbnail, $whole = false ) {
	global $wpdb;

	$excluded = own_meta( $post );

	// phpcs:disable WordPress.DB -- Raw copy on purpose, see above.
	$done = true;
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_key FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key IS NOT NULL ORDER BY meta_id", $post->ID ) );
	$rows = array_filter(
		$rows,
		static function ( $row ) use ( $post, $fields, $thumbnail, $whole, $excluded ) {
			return ( '_thumbnail_id' === $row->meta_key ? $thumbnail : $fields ) && ! in_array( $row->meta_key, $excluded, true ) && ! is_counter( $row->meta_key, $post->ID ) && ( $whole || ! is_skipped( $row->meta_key ) );
		}
	);
	foreach ( array_unique( wp_list_pluck( $rows, 'meta_key' ) ) as $key ) {
		// Another plugin may have written defaults when the draft was created.
		$done = $done && false !== $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $new_id, $key ) );
	}
	foreach ( array_chunk( wp_list_pluck( $rows, 'meta_id' ), 500 ) as $ids ) {
		$ids  = implode( ',', array_map( 'intval', $ids ) );
		$done = $done && false !== $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->postmeta} ( post_id, meta_key, meta_value ) SELECT %d, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_id IN ( $ids ) ORDER BY meta_id", $new_id ) );
	}
	// phpcs:enable

	wp_cache_delete( $new_id, 'post_meta' );
	clean_post_cache( $new_id );

	// Those that keep the address for search engines together with the rest.
	foreach ( array( 'slim_seo', 'surerank_settings_general' ) as $key ) {
		$value = $fields && ! is_skipped( $key ) ? get_post_meta( $new_id, $key, true ) : null;
		if ( is_array( $value ) && ( ! empty( $value['canonical'] ) || ! empty( $value['canonical_url'] ) ) ) {
			update_post_meta( $new_id, $key, wp_slash( array_diff_key( $value, array( 'canonical' => 1, 'canonical_url' => 1 ) ) ) );
		}
	}
	return $done;
}

/**
 * Whether a custom field matches the list in the settings.
 *
 * @param string $key Meta key.
 * @return bool
 */
function is_skipped( $key ) {
	foreach ( (array) settings()->get( 'skip_meta' ) as $pattern ) {
		if ( preg_match( '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . '$#', $key ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The post a copy was made from, if it is still there and the current user may read it.
 *
 * @param int $id Post ID of the copy.
 * @return \WP_Post|null
 */
function original( $id ) {
	$from = (int) get_post_meta( $id, MARK, true );
	$post = $from ? get_post( $from ) : null;
	return $post && 'trash' !== $post->post_status && current_user_can( 'read_post', $post->ID ) ? $post : null;
}

/**
 * An original that is gone leaves no mark: its number could one day be of another post.
 *
 * @param int      $id   Post ID.
 * @param \WP_Post $post Post that was deleted.
 */
function forget_original( $id, $post ) {
	if ( 'revision' !== $post->post_type ) {
		foreach ( array( MARK, REPLACES, WAS ) as $mark ) {
			delete_metadata( 'post', 0, $mark, $id, true );
		}
	}
}

/**
 * A copy that somebody saves is not as it was made any more.
 *
 * @param int $id Post ID.
 */
function forget_fresh( $id ) {
	delete_post_meta( $id, FRESH );
}

/**
 * In the file of Tools, Export the marks stay out: on another site the same number is another post.
 *
 * @param bool   $skip Whether the custom field is left out.
 * @param string $key  Meta key.
 * @return bool
 */
function stay_out_of_exports( $skip, $key ) {
	return $skip || in_array( $key, marks(), true );
}
