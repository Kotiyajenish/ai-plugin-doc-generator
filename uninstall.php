<?php
/**
 * AI Plugin Documentation Generator - Uninstall Script
 *
 * This file is run when the user deletes the plugin from the WordPress Plugins panel.
 * It removes all configuration data and custom post types associated with the plugin.
 */

// If uninstall not called from WordPress, exit
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// 1. Delete Saved Configuration Settings
delete_option( 'apdg_openai_api_key' );
delete_option( 'apdg_openai_model' );

// 2. Delete all Saved Documentation Posts permanently
$all_docs = get_posts( array(
	'post_type'   => 'apdg_doc',
	'post_status' => 'any',
	'numberposts' => -1,
) );

if ( ! empty( $all_docs ) ) {
	foreach ( $all_docs as $doc ) {
		wp_delete_post( $doc->ID, true ); // True bypasses trash for a permanent delete
	}
}
