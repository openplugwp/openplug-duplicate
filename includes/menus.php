<?php
/**
 * Copies a menu, with its items, their order and what is under what.
 *
 * @package OpenPlug\Duplicate
 */

namespace OpenPlug\Duplicate;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_action_' . ACTION . '_menu', __NAMESPACE__ . '\\handle_menu' );

/**
 * The menus of the site: the usual ones, and those of themes made of blocks.
 *
 * @return string[] Name, by "menu-" or "block-" and the ID.
 */
function menus() {
	$all = array();
	foreach ( wp_get_nav_menus() as $menu ) {
		$all[ 'menu-' . $menu->term_id ] = html_entity_decode( $menu->name, ENT_QUOTES, 'UTF-8' );
	}
	if ( wp_is_block_theme() ) {
		foreach ( get_posts(
			array(
				'post_type'   => 'wp_navigation',
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => 100,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		) as $menu ) {
			$all[ 'block-' . $menu->ID ] = plain( $menu );
		}
	}
	return $all;
}

/**
 * Prints the choice of the menu to copy.
 */
function render_menus() {
	$menus = menus();
	if ( ! $menus || ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}
	settings()->open_panel( __( 'Copy a menu', 'openplug-duplicate' ), __( 'To try a change without touching the one visitors see.', 'openplug-duplicate' ), true, 'openplug-menus' );
	echo '<div class="openplug-body"><form method="post" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( ACTION . '_menu' ) . '">';
	wp_nonce_field( ACTION . '_menu', '_wpnonce', false );
	echo '<p><label for="openplug-menu">' . esc_html__( 'Menu', 'openplug-duplicate' ) . '</label><br><select id="openplug-menu" name="menu">';
	foreach ( $menus as $id => $name ) {
		printf( '<option value="%s">%s</option>', esc_attr( $id ), esc_html( $name ) );
	}
	echo '</select> <button type="submit" class="button">' . esc_html__( 'Copy this menu', 'openplug-duplicate' ) . '</button></p></form></div>';
	settings()->close_panel( true );
}

/**
 * Copies the chosen menu.
 */
function handle_menu() {
	verify( ACTION . '_menu' );
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		refuse( __( 'You are not allowed to change the menus. Nothing has changed.', 'openplug-duplicate' ), 403 );
	}
	list( $kind, $id ) = array_pad( explode( '-', asked( 'menu' ), 2 ), 2, '' );

	$new  = 'block' === $kind ? copy_block_menu( (int) $id ) : copy_menu( (int) $id );
	$back = settings()->url( 'copies' );
	$back = 0 === strpos( $back, admin_url() ) && current_user_can( 'manage_options' ) ? $back : admin_url();
	if ( is_wp_error( $new ) ) {
		tell_there( $new->get_error_message(), 'error', $back );
	}
	if ( 'block' === $kind ) {
		$name = plain( get_post( $new ) );
		$url  = get_edit_post_link( $new, 'raw' );
	} else {
		$name = html_entity_decode( wp_get_nav_menu_object( $new )->name, ENT_QUOTES, 'UTF-8' );
		$url  = admin_url( 'nav-menus.php?action=edit&menu=' . $new );
	}
	tell_there(
		/* translators: %s: name of a menu. */
		sprintf( __( '“%s” is ready. Visitors do not see it until you choose it for a place of the theme.', 'openplug-duplicate' ), $name ),
		'success',
		$back,
		array( 'links' => array( 'open' => array( $url, __( 'Open the menu', 'openplug-duplicate' ) ) ) )
	);
}

/**
 * A name no other menu has.
 *
 * @param string $name Name of the original.
 * @return string
 */
function free_menu_name( $name ) {
	$suffix = trim( settings()->get( 'suffix' ) );
	$base   = $name . ' ' . ( '' === $suffix ? '(copy)' : $suffix );
	$free   = $base;
	for ( $number = 2; get_term_by( 'name', $free, 'nav_menu' ); $number++ ) {
		$free = $base . ' ' . $number;
	}
	return $free;
}

/**
 * Copies one of the usual menus. If something can't be copied, no menu is left.
 *
 * @param int $id Term ID.
 * @return int|\WP_Error Term ID.
 */
function copy_menu( $id ) {
	$menu = wp_get_nav_menu_object( $id );
	if ( ! $menu ) {
		return new \WP_Error( 'openplug_duplicate', __( 'This menu is not there any more. Load the page again and choose another.', 'openplug-duplicate' ) );
	}
	$new = wp_create_nav_menu( wp_slash( free_menu_name( $menu->name ) ) );
	if ( is_wp_error( $new ) ) {
		return $new;
	}
	$items = get_posts(
		array(
			'post_type'   => 'nav_menu_item',
			'post_status' => array( 'publish', 'draft' ),
			'numberposts' => -1,
			'orderby'     => 'menu_order',
			'order'       => 'ASC',
			'tax_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery -- How WordPress finds the items of a menu.
				array(
					'taxonomy' => 'nav_menu',
					'field'    => 'term_id',
					'terms'    => $menu->term_id,
				),
			),
		)
	);
	$map  = array();
	$done = true;
	foreach ( $items as $item ) {
		$texts = array( 'post_title', 'post_content', 'post_excerpt' );
		$copy  = save_exactly(
			array(
				'post_type'    => 'nav_menu_item',
				'post_status'  => $item->post_status,
				'post_title'   => $item->post_title,
				'post_content' => $item->post_content,
				'post_excerpt' => $item->post_excerpt,
				'post_parent'  => $item->post_parent,
				'menu_order'   => $item->menu_order,
			),
			$texts
		);
		// The fields hold what the item leads to, and what other plugins add to it.
		if ( is_wp_error( $copy ) || is_wp_error( wp_set_object_terms( $copy, array( (int) $new ), 'nav_menu' ) ) || ! copy_meta( $item, $copy, true, true, true ) ) {
			$done = false;
			break;
		}
		$map[ $item->ID ] = $copy;
	}
	foreach ( $done ? $map : array() as $old => $copy ) {
		$above = (int) get_post_meta( $copy, '_menu_item_menu_item_parent', true );
		if ( $above ) {
			update_post_meta( $copy, '_menu_item_menu_item_parent', (string) ( isset( $map[ $above ] ) ? $map[ $above ] : 0 ) );
		}
		if ( 'custom' === get_post_meta( $copy, '_menu_item_type', true ) ) {
			update_post_meta( $copy, '_menu_item_object_id', (string) $copy ); // A link written by hand is about itself.
		}
		wp_after_insert_post( $copy, false, null );
	}
	foreach ( $done ? get_term_meta( $menu->term_id ) : array() as $key => $values ) {
		foreach ( $values as $value ) {
			add_term_meta( $new, $key, wp_slash( maybe_unserialize( $value ) ) );
		}
	}
	if ( ! $done ) {
		wp_delete_nav_menu( $new );
		foreach ( $map as $copy ) {
			wp_delete_post( $copy, true );
		}
		return new \WP_Error( 'openplug_duplicate', __( 'The database refused part of the menu, so no copy was made. The menu has not changed. Try again, and if it happens again ask your hosting provider about database errors.', 'openplug-duplicate' ) );
	}
	return (int) $new;
}

/**
 * Copies a menu of a theme made of blocks. It is one post, which only the blocks that choose it show.
 *
 * @param int $id Post ID.
 * @return int|\WP_Error Post ID.
 */
function copy_block_menu( $id ) {
	$menu = get_post( $id );
	if ( ! $menu || 'wp_navigation' !== $menu->post_type || ! current_user_can( 'edit_post', $id ) ) {
		return new \WP_Error( 'openplug_duplicate', __( 'This menu is not there any more. Load the page again and choose another.', 'openplug-duplicate' ) );
	}
	return save_exactly(
		array(
			'post_type'    => 'wp_navigation',
			'post_status'  => 'publish', // The blocks can only choose among these.
			'post_title'   => copy_title( $menu ),
			'post_content' => $menu->post_content,
		),
		array( 'post_title', 'post_content' )
	);
}
