<?php
/**
 * What comes here from other plugins. The page that does it is in move.php.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

/**
 * Plugins that copy pages.
 *
 * @return array[] See sdk/INTERFACE.md.
 */
function moves() {
	return Move::same(
		array(
			'Yoast Duplicate Post' => array( 'duplicate-post/duplicate-post.php' ),
			'Duplicate Page' => array( 'duplicate-page/duplicatepage.php' ),
			'Duplicate Page and Post' => array( 'duplicate-wp-page-post/duplicate-wp-page-post.php' ),
		),
		__( 'There is nothing to copy: the pages it made are pages like the others.', 'openplug-duplicate' )
	);
}
