<?php
/**
 * What a copy can still have of its original when it goes online: "(copy)" in the title or in the
 * address, and links that lead to the original.
 *
 * It only says it and offers to correct it: a link to the original can be there on purpose.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

add_filter( 'openplug_weekly', __NAMESPACE__ . '\\weekly' );
add_action( 'rest_api_init', __NAMESPACE__ . '\\register_check' );

/**
 * The texts that tell a copy from its original: the one of the settings, and the usual one, in case it was changed since.
 *
 * @return string[]
 */
function suffixes() {
	return array_values( array_unique( array_filter( array( trim( settings()->get( 'suffix' ) ), '(copy)' ), 'strlen' ) ) );
}

/**
 * A title without "(copy)" at the end, however many times it is there.
 *
 * @param string $title Title.
 * @return string
 */
function without_suffix( $title ) {
	$texts = array();
	foreach ( suffixes() as $suffix ) {
		$texts[] = preg_quote( $suffix, '~' );
		$texts[] = preg_quote( esc_html( $suffix ), '~' ); // As WordPress keeps it, when who writes may not use HTML.
	}
	$short = preg_replace( '~(?:\s+(?:' . implode( '|', $texts ) . '))+\s*$~iu', '', $title );
	return null === $short ? $title : trim( $short );
}

/**
 * The address without "-copy", or null when it doesn't have it.
 *
 * @param string $slug  Address.
 * @param string $title Title, without "(copy)". An address that comes from it is right: a page can be about a copy.
 * @return string|null
 */
function without_slug_suffix( $slug, $title ) {
	$natural = sanitize_title( $title );
	foreach ( array_filter( array_map( 'sanitize_title', suffixes() ), 'strlen' ) as $end ) {
		if ( preg_match( '~^(.+?)(?:-' . preg_quote( $end, '~' ) . '(?:-\d+)?)+$~', $slug, $found ) && $natural !== $slug && preg_replace( '~-\d+$~', '', $slug ) !== $natural ) {
			return '' !== $natural ? $natural : $found[1];
		}
	}
	return null;
}

/**
 * What a copy, as it is saved, still has of its original.
 *
 * @param \WP_Post $post  Copy.
 * @param bool     $links Whether to look at the links too: it reads the whole text.
 * @return array Any of: title (the right one), address (the right one), links (count and texts).
 */
function leftovers( $post, $links = true ) {
	$from = (int) get_post_meta( $post->ID, MARK, true );
	if ( ! $from || get_post_meta( $post->ID, REPLACES, true ) ) {
		return array(); // A new version takes the place of its original: title and links are right.
	}
	$fine  = (array) get_post_meta( $post->ID, FINE, true );
	$found = array();
	$title = without_suffix( $post->post_title );
	if ( $title !== trim( $post->post_title ) && '' !== $title ) {
		$found['title'] = $title;
	}
	if ( '' !== $post->post_name && get_option( 'permalink_structure' ) && is_post_type_viewable( $post->post_type ) ) {
		$slug = without_slug_suffix( $post->post_name, $title );
		if ( null !== $slug ) {
			$found['address'] = $slug;
		}
	}
	if ( $links ) {
		$there = links_to_original( $post );
		if ( $there['count'] ) {
			$found['links'] = $there;
		}
	}
	return array_diff_key( $found, array_flip( array_filter( $fine, 'is_string' ) ) );
}

/**
 * Takes note that something is there on purpose, so that nobody mentions it again.
 *
 * @param int    $id   Post ID of the copy.
 * @param string $what title, address or links.
 */
function it_is_fine( $id, $what ) {
	if ( in_array( $what, array( 'title', 'address', 'links' ), true ) ) {
		$fine = array_filter( (array) get_post_meta( $id, FINE, true ), 'is_string' );
		update_post_meta( $id, FINE, array_values( array_unique( array_merge( array_filter( $fine, 'strlen' ), array( $what ) ) ) ) );
	}
}

/**
 * Says in words what a copy still has of its original.
 *
 * @param array $found As from leftovers().
 * @return string[] By what it is about: title, address or links.
 */
function in_words( array $found ) {
	$words = array();
	if ( isset( $found['title'] ) ) {
		/* translators: 1: text at the end of the title, such as (copy). 2: title without it. */
		$words['title'] = sprintf( __( 'The title still ends with “%1$s”. Without it: “%2$s”.', 'openplug-duplicate' ), suffixes() ? suffixes()[0] : '(copy)', plain( $found['title'] ) );
	}
	if ( isset( $found['address'] ) ) {
		/* translators: %s: last part of an address. */
		$words['address'] = sprintf( __( 'The address still says that it is a copy. It can be “%s”.', 'openplug-duplicate' ), rawurldecode( $found['address'] ) );
	}
	if ( isset( $found['links'] ) ) {
		$count = $found['links']['count'];
		$texts = $found['links']['texts'];
		/* translators: %s: number of links. */
		$words['links'] = sprintf( _n( '%s link leads to the original.', '%s links lead to the original.', $count, 'openplug-duplicate' ), number_format_i18n( $count ) );
		if ( $texts ) {
			/* translators: %s: texts of some links. */
			$words['links'] .= ' ' . sprintf( __( 'Look at: %s.', 'openplug-duplicate' ), '“' . implode( '”, “', $texts ) . '”' );
		}
	}
	return $words;
}

/**
 * What the button that corrects each thing says.
 *
 * @param string $what title, address or links.
 * @return string
 */
function button_for( $what ) {
	$words = array(
		'title'   => __( 'Correct the title', 'openplug-duplicate' ),
		'address' => __( 'Correct the address', 'openplug-duplicate' ),
		'links'   => __( 'Make them lead to this page', 'openplug-duplicate' ),
	);
	return $words[ $what ];
}

/**
 * Lets the block editor check a copy before it goes online, with the changes that are not saved yet.
 */
function register_check() {
	$may = static function ( $request ) {
		return current_user_can( 'edit_post', (int) $request['id'] );
	};
	$id  = array(
		'type'     => 'integer',
		'required' => true,
	);
	$text = array( 'type' => 'string' );
	register_rest_route(
		'openplug-duplicate/v1',
		'/check',
		array(
			'methods'             => 'POST',
			'callback'            => __NAMESPACE__ . '\\check_unsaved',
			'permission_callback' => $may,
			'args'                => array(
				'id'      => $id,
				'title'   => $text,
				'slug'    => $text,
				'content' => $text,
			),
		)
	);
	register_rest_route(
		'openplug-duplicate/v1',
		'/fine',
		array(
			'methods'             => 'POST',
			'callback'            => static function ( $request ) {
				it_is_fine( (int) $request['id'], (string) $request['what'] );
				return array( 'done' => true );
			},
			'permission_callback' => $may,
			'args'                => array(
				'id'   => $id,
				'what' => array(
					'type'     => 'string',
					'enum'     => array( 'title', 'address', 'links' ),
					'required' => true,
				),
			),
		)
	);
}

/**
 * What is still of the original in a text that is being written.
 *
 * @param \WP_REST_Request $request Request.
 * @return array[] Each with what, text, button and the right value.
 */
function check_unsaved( $request ) {
	$post = get_post( (int) $request['id'] );
	if ( ! $post ) {
		return array();
	}
	$now   = clone $post;
	$items = array();
	foreach ( array(
		'title'   => 'post_title',
		'slug'    => 'post_name',
		'content' => 'post_content',
	) as $name => $column ) {
		if ( isset( $request[ $name ] ) ) {
			$now->$column = (string) $request[ $name ];
		}
	}
	$found = leftovers( $now, false );
	$links = isset( $request['content'] ) && ! in_array( 'links', (array) get_post_meta( $post->ID, FINE, true ), true ) ? links_to_original( $now, $now->post_content ) : array( 'count' => 0 );
	if ( $links['count'] ) {
		$found['links'] = $links;
	}
	foreach ( in_words( $found ) as $what => $text ) {
		$items[] = array(
			'what'   => $what,
			'text'   => $text,
			'button' => button_for( $what ),
			'value'  => 'links' === $what ? own_links( $now->post_content, $now ) : $found[ $what ],
		);
	}
	return $items;
}

/**
 * Pattern of the addresses of a post, inside the quotes of HTML, of the notes of blocks, or of the JSON of a page builder.
 *
 * @param \WP_Post $original Post.
 * @return string Regular expression, or empty when every page can have links to it, as with the home page.
 */
function address_pattern( $original ) {
	if ( ! is_post_type_viewable( $original->post_type ) || in_array( $original->ID, array( (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) ), true ) ) {
		return '';
	}
	$home  = wp_parse_url( home_url( '/' ) );
	$host  = preg_quote( $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ), '~' );
	$slash = '\\\\?/';
	$tidy  = static function ( $path ) use ( $slash ) {
		return str_replace( '/', $slash, preg_quote( $path, '~' ) );
	};
	$root  = '(?:https?:)?' . $slash . $slash . $host;
	$base  = $tidy( untrailingslashit( $home['path'] ) );
	$ways  = array( '(?:' . $root . ')?' . $base . '(?:' . $slash . ')?\?(?:[\w-]+=[\w-]+&(?:amp;|\#0?38;)?)?(?:page_id|p)=' . $original->ID );
	$path  = in_array( $original->post_status, array( 'publish', 'private', 'future' ), true ) ? (string) wp_parse_url( get_permalink( $original ), PHP_URL_PATH ) : '';
	$path  = untrailingslashit( $path );
	if ( '' !== $path && untrailingslashit( $home['path'] ) !== $path && ! wp_parse_url( get_permalink( $original ), PHP_URL_QUERY ) ) {
		$names  = array_unique( array( $path, rawurldecode( $path ) ) );
		$ways[] = '(?:' . $root . ')?(?:' . implode( '|', array_map( $tidy, $names ) ) . ')(?:' . $slash . ')?';
	}
	return '~(?<=["\']|\\\\u0022|&quot;)(?:' . implode( '|', $ways ) . ')(?=["\'\#?&]|\\\\["u])~i';
}

/**
 * Looks for the links of a copy that lead to its original.
 *
 * @param \WP_Post    $post    Copy.
 * @param string|null $content Text to look into, or null for the saved one with what a page builder keeps apart.
 * @return array{count:int,texts:string[]}
 */
function links_to_original( $post, $content = null ) {
	$found    = array(
		'count' => 0,
		'texts' => array(),
	);
	$original = original( $post->ID );
	$pattern  = $original && $original->ID !== $post->ID ? address_pattern( $original ) : '';
	if ( '' === $pattern ) {
		return $found;
	}
	// The text that a page builder leaves in the page is a copy of what it keeps apart: they count once.
	$built = null === $content ? builder_text( $post->ID ) : '';
	$text  = null === $content ? $post->post_content : $content;
	$count = max( (int) preg_match_all( $pattern, $text ), '' === $built ? 0 : (int) preg_match_all( $pattern, $built ) );
	if ( ! $count ) {
		return $found;
	}
	$found['count'] = $count;
	if ( preg_match_all( '~<a\s[^>]*?href=(["\'])(.*?)\1[^>]*>(.*?)</a>~is', $text, $links, PREG_SET_ORDER ) ) {
		foreach ( $links as $link ) {
			$name = trim( wp_strip_all_tags( $link[3] ) );
			if ( '' !== $name && preg_match( $pattern, '"' . $link[2] . '"' ) ) {
				$found['texts'][] = html_entity_decode( wp_html_excerpt( $name, 40, '…' ), ENT_QUOTES, 'UTF-8' );
			}
		}
		$found['texts'] = array_slice( array_values( array_unique( $found['texts'] ) ), 0, 3 );
	}
	return $found;
}

/**
 * What a page builder keeps apart from the text of the page, when it is a plain text that can be corrected.
 *
 * @param int $id Post ID.
 * @return string
 */
function builder_text( $id ) {
	$text = get_post_meta( $id, '_elementor_data', true );
	return is_string( $text ) ? $text : '';
}

/**
 * Makes the links to the original lead to the copy. A link to a point of the page stays inside the page.
 *
 * @param string        $text     Text with links.
 * @param \WP_Post      $post     Copy the text belongs to.
 * @param \WP_Post|null $original Post the links lead to now, or null for the original of the copy.
 * @param \WP_Post|null $to       Where they must lead, when it is another page.
 * @return string
 */
function own_links( $text, $post, $original = null, $to = null ) {
	$original = $original ? $original : original( $post->ID );
	$target   = $to ? $to : $post;
	$pattern  = $original ? address_pattern( $original ) : '';
	if ( '' === $pattern ) {
		return $text;
	}
	// A draft has no address yet. This one works now and leads to the right one later, whatever it will be.
	$own  = 'publish' === $target->post_status ? get_permalink( $target ) : home_url( '/?p=' . $target->ID );
	$done = preg_replace_callback(
		substr( $pattern, 0, -2 ) . '(\?|\#|&(?!quot;)(?:amp;|\#0?38;)?)?~i',
		static function ( $match ) use ( $own, $to ) {
			$next = isset( $match[1] ) ? $match[1] : '';
			if ( '#' === $next && ! $to ) {
				return '#';
			}
			$link = false !== strpos( $match[0], '\\/' ) ? str_replace( '/', '\\/', $own ) : $own;
			if ( '' === $next || '#' === $next ) {
				return $link . $next;
			}
			return $link . ( false === strpos( $own, '?' ) ? '?' : ( '?' === $next ? '&' : $next ) );
		},
		$text
	);
	return null === $done ? $text : $done;
}

/**
 * Corrects one thing a copy still has of its original.
 *
 * @param \WP_Post $post Copy.
 * @param string   $what title, address or links.
 * @return string|\WP_Error What was done, in words.
 */
function correct( $post, $what ) {
	$found = leftovers( $post );
	if ( ! isset( $found[ $what ] ) ) {
		return __( 'There was nothing left to correct.', 'openplug-duplicate' );
	}
	$change = array();
	if ( 'title' === $what ) {
		$change['post_title'] = $found['title'];
	} elseif ( 'address' === $what ) {
		$change['post_name'] = $found['address'];
	} else {
		$change['post_content'] = own_links( $post->post_content, $post );
	}
	$texts = array( 'post_title', 'post_content', 'post_content_filtered', 'post_excerpt' );
	$data  = $change + array( 'ID' => $post->ID );
	foreach ( $texts as $column ) {
		$data += array( $column => $post->$column );
	}
	$saved = save_exactly( $data, $texts );
	if ( is_wp_error( $saved ) ) {
		return $saved;
	}
	if ( 'links' === $what && '' !== builder_text( $post->ID ) && ! correct_builder( $post ) ) {
		return new \WP_Error( 'openplug_duplicate', __( 'The links in the text were corrected, those kept by the page builder were not. Open the page with it and correct them there.', 'openplug-duplicate' ) );
	}
	$now = get_post( $post->ID );
	if ( isset( leftovers( $now )[ $what ] ) ) {
		return new \WP_Error( 'openplug_duplicate', __( 'It could not be corrected: something on the site puts it back. Open the page and correct it there.', 'openplug-duplicate' ) );
	}
	if ( 'title' === $what ) {
		$from = original( $post->ID );
		/* translators: %s: title. */
		$text = sprintf( __( 'The title is now “%s”.', 'openplug-duplicate' ), plain( $now->post_title ) );
		if ( $from && trim( $from->post_title ) === $now->post_title ) {
			$text .= ' ' . __( 'The original has the same: if both stay online, give this one a title of its own.', 'openplug-duplicate' );
		}
		return $text;
	}
	if ( 'address' === $what ) {
		/* translators: %s: address of a page. */
		return sprintf( __( 'The address is now %s.', 'openplug-duplicate' ), short_address( $now ) ) . ( 'publish' === $now->post_status ? ' ' . old_address( $now ) : '' );
	}
	/* translators: %s: number of links. */
	return sprintf( _n( '%s link now stays in this page.', '%s links now stay in this page.', $found['links']['count'], 'openplug-duplicate' ), number_format_i18n( $found['links']['count'] ) );
}

/**
 * Corrects the links in what a page builder keeps apart, byte by byte: the rest does not change.
 *
 * @param \WP_Post $post Copy.
 * @return bool
 */
function correct_builder( $post ) {
	return save_builder( $post->ID, own_links( builder_text( $post->ID ), $post ) );
}

/**
 * Writes again what a page builder keeps apart.
 *
 * @param int    $id  Post ID.
 * @param string $new Text.
 * @return bool
 */
function save_builder( $id, $new ) {
	global $wpdb;
	if ( $new === builder_text( $id ) ) {
		return true;
	}
	if ( null === json_decode( $new ) ) {
		return false;
	}
	$done = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- update_post_meta() would take the backslashes away.
		$wpdb->postmeta,
		array( 'meta_value' => $new ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Written, not searched.
		array(
			'post_id'  => $id,
			'meta_key' => '_elementor_data', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only the rows of one post.
		)
	);
	wp_cache_delete( $id, 'post_meta' );
	delete_post_meta( $id, '_elementor_element_cache' );
	return false !== $done;
}

/**
 * What happens to an address that changes.
 *
 * @param \WP_Post $post Post.
 * @return string
 */
function old_address( $post ) {
	return is_post_type_hierarchical( $post->post_type ) ? __( 'If you gave the old one to somebody, it may not work any more.', 'openplug-duplicate' ) : __( 'The old one leads to it.', 'openplug-duplicate' );
}

/**
 * Address of a post, without that of the site.
 *
 * @param \WP_Post $post Post.
 * @return string
 */
function short_address( $post ) {
	return rawurldecode( wp_make_link_relative( get_permalink( $post ) ) );
}

/**
 * Title as plain text, for messages that are escaped later.
 *
 * @param string|\WP_Post $title Title, or post.
 * @return string
 */
function plain( $title ) {
	$title = $title instanceof \WP_Post ? $title->post_title : $title;
	$title = trim( html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES, 'UTF-8' ) );
	return '' === $title ? __( '(no title)', 'openplug-duplicate' ) : $title;
}

/**
 * The copies that are online, or will be, with something left from the original. The newest first.
 *
 * The database chooses the ones to look at, so it takes little also with thousands of pages.
 *
 * @param bool $links Whether to look at the links too.
 * @param int  $limit How many copies, at most.
 * @return array[] Each with the post and what was found, as in leftovers().
 */
function online_leftovers( $links = false, $limit = 50 ) {
	global $wpdb;
	$ways   = array();
	$values = array( MARK );
	foreach ( suffixes() as $suffix ) {
		$ways[]   = 'c.post_title LIKE %s';
		$values[] = '%' . $wpdb->esc_like( $suffix ) . '%';
		$ways[]   = 'c.post_title LIKE %s';
		$values[] = '%' . $wpdb->esc_like( esc_html( $suffix ) ) . '%';
		$slug     = sanitize_title( $suffix );
		if ( '' !== $slug ) {
			$ways[]   = 'c.post_name LIKE %s';
			$values[] = '%-' . $wpdb->esc_like( $slug ) . '%';
		}
	}
	if ( $links ) {
		$texts = array( 'c.post_content', 'b.meta_value' );
		foreach ( $texts as $text ) {
			$ways[] = "( o.post_name <> '' AND $text LIKE CONCAT( '%%', o.post_name, '%%' ) ) OR $text LIKE CONCAT( '%%p=', o.ID, '%%' ) OR $text LIKE CONCAT( '%%page_id=', o.ID, '%%' )";
		}
	}
	$join  = $links ? "LEFT JOIN {$wpdb->posts} o ON o.ID = CAST( m.meta_value AS UNSIGNED ) LEFT JOIN {$wpdb->postmeta} b ON b.post_id = c.ID AND b.meta_key = '_elementor_data'" : '';
	$where = implode( ' OR ', $ways );
	$found = array();
	$last  = PHP_INT_MAX;
	do {
		// phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB -- Only names of tables and columns written above; the values go through prepare().
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT c.ID FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} c ON c.ID = m.post_id $join WHERE m.meta_key = %s AND c.post_status IN ( 'publish', 'future' ) AND ( $where ) AND c.ID < %d ORDER BY c.ID DESC LIMIT 200", array_merge( $values, array( $last ) ) ) );
		_prime_post_caches( array_map( 'intval', $ids ), false, true );
		foreach ( $ids as $id ) {
			$last = (int) $id;
			$post = get_post( $last );
			$left = $post ? leftovers( $post, $links ) : array();
			if ( $left ) {
				$found[] = array(
					'post' => $post,
					'left' => $left,
				);
				if ( count( $found ) >= $limit ) {
					break 2;
				}
			}
		}
	} while ( 200 === count( $ids ) );
	return $found;
}

/**
 * How many copies there are.
 *
 * @return array{all:int,waiting:int,fresh:int} All, those not online yet, and those nobody has changed.
 */
function count_copies() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress has no way to count these.
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT SUM( m.meta_key = %s ) AS copies, SUM( m.meta_key = %s AND p.post_status IN ( 'draft', 'pending', 'future' ) ) AS waiting, SUM( m.meta_key = %s ) AS fresh FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key IN ( %s, %s ) AND p.post_status NOT IN ( 'trash', 'auto-draft' )", MARK, MARK, FRESH, MARK, FRESH ) );
	return array(
		'all'     => $row ? (int) $row->copies : 0,
		'waiting' => $row ? (int) $row->waiting : 0,
		'fresh'   => $row ? (int) $row->fresh : 0,
	);
}

/**
 * What the summary of the week says.
 *
 * @param array[] $parts Parts of the summary.
 * @return array[]
 */
function weekly( $parts ) {
	$lines = array();
	$left  = count( online_leftovers() );
	if ( $left ) {
		/* translators: %s: number of copies. */
		$lines[] = sprintf( _n( '%s copy is online and still says it is a copy, in its title or address.', '%s copies are online and still say they are copies, in their title or address.', $left, 'openplug-duplicate' ), number_format_i18n( $left ) );
	}
	$parts['openplug-duplicate'] = array(
		'name'       => __( 'Duplicate', 'openplug-duplicate' ),
		'url'        => admin_url( 'admin.php?page=openplug-duplicate' ),
		'capability' => 'manage_options',
		'lines'      => $lines,
	);
	return $parts;
}
