<?php
/**
 * Many versions of one page from a list: in each copy a word becomes another, wherever it is written.
 *
 * Only what people read changes: titles, texts, and the texts that other plugins and page builders keep.
 * Addresses of pages, pictures and files stay as they are, or they would lead nowhere.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

/**
 * Most copies from one list.
 */
const MOST = 200;

/**
 * What was written in the list: one copy for each line, or for each comma when it is all on one line.
 *
 * @param string $text Text.
 * @return string[]
 */
function lines_of( $text ) {
	$lines = preg_split( '~\R~u', trim( $text ) );
	if ( is_array( $lines ) && 1 === count( $lines ) ) {
		$lines = explode( ',', $lines[0] );
	}
	return array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) $lines ), 'strlen' ) ) );
}

/**
 * Tasks that make one copy for each line of a list.
 *
 * @param \WP_Post $post    Post to duplicate.
 * @param array    $choices What was chosen in the window.
 * @param string   $word    Word that changes, as it is written in the post.
 * @param string   $list    What it becomes in each copy.
 * @return array[]|\WP_Error For start().
 */
function many_tasks( $post, array $choices, $word, $list ) {
	$word  = sanitize_text_field( $word );
	$lines = is_array( $list ) ? array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $list ), 'strlen' ) ) ) : lines_of( $list );
	if ( ! $lines ) {
		return new \WP_Error( 'openplug_duplicate', __( 'Write what the word becomes, one for each line. Nothing was made.', 'openplug-duplicate' ) );
	}
	if ( count( $lines ) > MOST ) {
		/* translators: %s: number of copies. */
		return new \WP_Error( 'openplug_duplicate', sprintf( __( 'The list is too long: %s copies at most, then you can start again with the rest. Nothing was made.', 'openplug-duplicate' ), number_format_i18n( MOST ) ) );
	}
	if ( '' === $word ) {
		return new \WP_Error( 'openplug_duplicate', __( 'Write the word that changes, as it is written in the page. Nothing was made.', 'openplug-duplicate' ) );
	}
	$title = $post->post_title;
	if ( ! says( $post, $word ) ) {
		/* translators: %s: word. */
		return new \WP_Error( 'openplug_duplicate', sprintf( __( '“%s” is not in the title nor in the text, so every copy would be the same. Look at how it is written in the page, capital letters included. Nothing was made.', 'openplug-duplicate' ), $word ) );
	}
	$tasks = array();
	foreach ( $lines as $line ) {
		$new = swap_words( $title, $word, $line );
		if ( $new === $title ) {
			$new = $title . ' – ' . $line; // The titles must tell them apart.
		}
		$tasks[] = array(
			'post'    => $post->ID,
			'choices' => array(
				'title' => $new,
				'swap'  => array( $word, $line ),
			) + array_intersect_key( $choices, array( 'status' => 1, 'type' => 1 ) ),
		);
	}
	return $tasks;
}

/**
 * Whether a word is in what a post says: title, text, excerpt or what a page builder keeps.
 *
 * @param \WP_Post $post Post.
 * @param string   $word Word.
 * @return bool
 */
function says( $post, $word ) {
	$probe = $word . 'x'; // Anything different.
	foreach ( array( $post->post_title, $post->post_content, $post->post_excerpt ) as $text ) {
		if ( swap_words( $text, $word, $probe ) !== $text ) {
			return true;
		}
	}
	foreach ( (array) get_post_meta( $post->ID ) as $key => $values ) {
		foreach ( keeps_words( $key ) ? $values : array() as $value ) {
			$value = maybe_unserialize( $value );
			if ( swap_value( $value, $word, $probe ) !== $value ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Changes a word in the HTML of a text and in what blocks keep in their notes.
 *
 * @param string $text Text.
 * @param string $word Word, as people read it.
 * @param string $new  What it becomes.
 * @return string
 */
function swap_words( $text, $word, $new ) {
	if ( '' === $text ) {
		return $text;
	}
	$parts = preg_split( '~(<!--\s+/?wp:.*?-->)~s', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( ! is_array( $parts ) ) {
		return $text;
	}
	foreach ( $parts as $place => $part ) {
		$parts[ $place ] = $place % 2 ? swap_note( $part, $word, $new ) : swap_html( $part, $word, $new );
	}
	return implode( '', $parts );
}

/**
 * Changes a word in the note of a block, which holds its choices as JSON.
 *
 * @param string $note Note, as a comment of HTML.
 * @param string $word Word.
 * @param string $new  What it becomes.
 * @return string
 */
function swap_note( $note, $word, $new ) {
	if ( ! preg_match( '~^(<!--\s+wp:\S+\s+)(\{.*\})(\s+/?-->)$~s', $note, $found ) ) {
		return $note;
	}
	$swapped = swap_json( json_decode( $found[2] ), $word, $new );
	return $swapped[1] ? $found[1] . serialize_block_attributes( $swapped[0] ) . $found[3] : $note;
}

/**
 * Changes a word wherever people read it alone, not as a part of a longer one, of an address or of the code.
 *
 * @param string $text Text, plain or HTML.
 * @param string $word Word.
 * @param string $new  What it becomes.
 * @return string
 */
function swap_html( $text, $word, $new ) {
	$html = static function ( $value ) {
		return str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), $value );
	};
	$safe  = preg_match( '~<[a-z/!]|&#?\w+;~i', $text ) ? $html( $new ) : $new;
	$pairs = array( $word => $safe );
	if ( false !== strpos( $word, "'" ) ) {
		$pairs[ str_replace( "'", '’', $word ) ] = str_replace( "'", '’', $safe ); // As editors write it.
	}
	if ( mb_strlen( $word, 'UTF-8' ) > 2 ) {
		$pairs += array( mb_strtoupper( $word, 'UTF-8' ) => $safe === $new ? mb_strtoupper( $new, 'UTF-8' ) : $html( mb_strtoupper( $new, 'UTF-8' ) ) ); // Titles all in capitals.
	}
	$pairs += array( $html( $word ) => $html( $new ) );

	$there = array_filter(
		array_keys( $pairs ),
		static function ( $one ) use ( $text ) {
			return false !== strpos( $text, (string) $one );
		}
	);
	if ( ! $there ) {
		return $text;
	}
	$find = implode(
		'|',
		array_map(
			static function ( $one ) {
				return preg_quote( (string) $one, '~' );
			},
			$there
		)
	);
	$skip = array(
		'(?s:<(style|script)\b.*?</\1>)',                                                              // Code.
		'</?[a-z][\w-]*',                                                                              // Names of tags.
		'\s(?:href|src|srcset|sizes|class|id|for|name|style|action|data-[\w-]+)=(?:"[^"]*"|\'[^\']*\')', // Attributes nobody reads.
		'\s[\w:-]+(?==["\'])',                                                                         // Names of the others.
		'(?:https?:)?//[^\s"\'<>]+',                                                                   // Addresses.
		'[^\s"\'<>()=]+\.(?:jpe?g|png|gif|webp|avif|svg|pdf|mp4|webm|mp3|zip|docx?|xlsx?|css|js)\b',   // Files.
	);
	$done = preg_replace_callback(
		'~(?:' . implode( '|', $skip ) . ')(*SKIP)(*F)|(?<![\p{L}\p{N}_])(?:' . $find . ')(?![\p{L}\p{N}_])~u',
		static function ( $match ) use ( $pairs ) {
			return isset( $pairs[ $match[0] ] ) ? $pairs[ $match[0] ] : $match[0];
		},
		$text
	);
	return null === $done ? $text : $done;
}

/**
 * Changes a word in a value of any shape, as custom fields can be.
 *
 * @param mixed  $value Value.
 * @param string $word  Word.
 * @param string $new   What it becomes.
 * @return mixed
 */
function swap_value( $value, $word, $new ) {
	if ( is_array( $value ) ) {
		foreach ( $value as $key => $one ) {
			$value[ $key ] = swap_value( $one, $word, $new );
		}
		return $value;
	}
	if ( ! is_string( $value ) || '' === $value || is_numeric( $value ) ) {
		return $value; // Objects belong to the plugin that made them.
	}
	if ( '[' === $value[0] || '{' === $value[0] ) {
		$data = json_decode( $value );
		if ( is_array( $data ) || $data instanceof \stdClass ) {
			$swapped = swap_json( $data, $word, $new );
			return $swapped[1] ? wp_json_encode( $swapped[0] ) : $value; // Untouched when there is nothing to change.
		}
	}
	return swap_words( $value, $word, $new );
}

/**
 * Changes a word in what was JSON, as page builders keep their pages.
 *
 * @param mixed  $data Decoded, with objects.
 * @param string $word Word.
 * @param string $new  What it becomes.
 * @return array{0:mixed,1:bool} The same with the word changed, and whether anything did.
 */
function swap_json( $data, $word, $new ) {
	$changed = false;
	// What a block or a page builder calls its parts, and where things are.
	$code = array( 'id', '_id', 'ref', 'url', 'href', 'src', 'name', 'slug', 'type', 'className', 'anchor', 'elType', 'widgetType', 'tagName', 'css_classes', '_css_classes', '_element_id', 'custom_css' );
	if ( is_array( $data ) || $data instanceof \stdClass ) {
		foreach ( $data as $key => $one ) {
			$swapped = is_string( $key ) && in_array( $key, $code, true ) ? array( $one, false ) : swap_json( $one, $word, $new );
			if ( $swapped[1] ) {
				$changed = true;
				if ( is_array( $data ) ) {
					$data[ $key ] = $swapped[0];
				} else {
					$data->$key = $swapped[0];
				}
			}
		}
	} elseif ( is_string( $data ) && '' !== $data && ! is_numeric( $data ) ) {
		$text    = swap_words( $data, $word, $new );
		$changed = $text !== $data;
		$data    = $text;
	}
	return array( $data, $changed );
}

/**
 * Whether a custom field can hold words people read, and not a choice of the theme.
 *
 * @param string $key Meta key.
 * @return bool
 */
function keeps_words( $key ) {
	return ! in_array( $key, array_merge( array( '_wp_page_template', '_thumbnail_id' ), marks() ), true );
}

/**
 * Changes a word in the custom fields of a copy.
 *
 * @param int    $id   Post ID.
 * @param string $word Word.
 * @param string $new  What it becomes.
 * @return bool Whether everything was saved.
 */
function swap_meta( $id, $word, $new ) {
	global $wpdb;
	$done = true;
	// phpcs:disable WordPress.DB -- Row by row: a field can be there more than once, and update_post_meta() would take the backslashes away.
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d", $id ) ) as $row ) {
		if ( null === $row->meta_value || ! keeps_words( $row->meta_key ) ) {
			continue;
		}
		$old  = maybe_unserialize( $row->meta_value );
		$text = swap_value( $old, $word, $new );
		if ( $text !== $old ) {
			$done = $done && false !== $wpdb->update( $wpdb->postmeta, array( 'meta_value' => maybe_serialize( $text ) ), array( 'meta_id' => $row->meta_id ) );
		}
	}
	// phpcs:enable
	wp_cache_delete( $id, 'post_meta' );
	return $done;
}
