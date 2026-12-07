<?php
/**
 * Plugin Name: Webmasters Guest Taxonomy
 * Description: Restores the historical Guests taxonomy and archives without Castos.
 * Version: 1.0.0
 * Author: Brian Coords
 * License: GPL-2.0-or-later
 */

namespace WebmastersGuestTaxonomy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep legacy guest terms available when Seriously Simple Podcasting is inactive.
 *
 * Reuse the taxonomy key and archive slug so existing post relationships,
 * term images, and the taxonomy-speaker template continue to work.
 */
function register_guest_taxonomy() {
	if ( taxonomy_exists( 'speaker' ) ) {
		return;
	}

	register_taxonomy(
		'speaker',
		'post',
		array(
			'labels'            => array(
				'name'          => 'Guests',
				'singular_name' => 'Guest',
				'search_items'  => 'Search Guests',
				'all_items'     => 'All Guests',
				'edit_item'     => 'Edit Guest',
				'update_item'   => 'Update Guest',
				'add_new_item'  => 'Add New Guest',
				'new_item_name' => 'New Guest Name',
				'not_found'     => 'No guests found.',
			),
			'public'            => true,
			'hierarchical'      => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'rewrite'           => array( 'slug' => 'speaker' ),
		)
	);
}
// Seriously Simple Speakers registers the taxonomy at priority 12, when available.
add_action( 'init', __NAMESPACE__ . '\register_guest_taxonomy', 20 );

/**
 * Rebuild the rewrite rules once, when this plugin is activated.
 */
function activate() {
	register_guest_taxonomy();
	flush_rewrite_rules( false );
}
register_activation_hook( __FILE__, __NAMESPACE__ . '\activate' );
