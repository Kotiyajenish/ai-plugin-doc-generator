<?php
/**
 * AI Plugin Documentation Generator - Exporter Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APDG_Exporter {

	/**
	 * Register actions
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'handle_export_requests' ) );
	}

	/**
	 * Check for export queries and trigger file output
	 */
	public static function handle_export_requests() {
		if ( ! isset( $_GET['apdg_action'] ) || 'export' !== $_GET['apdg_action'] ) {
			return;
		}

		if ( ! isset( $_GET['id'] ) || ! isset( $_GET['format'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'ai-plugin-doc-generator' ) );
		}

		$post_id = intval( $_GET['id'] );
		$format  = sanitize_text_field( $_GET['format'] );

		// Validate document post exists and type
		if ( 'apdg_doc' !== get_post_type( $post_id ) ) {
			wp_die( esc_html__( 'Requested document not found.', 'ai-plugin-doc-generator' ) );
		}

		$post = get_post( $post_id );

		if ( 'markdown' === $format ) {
			self::export_as_markdown( $post );
		}
	}

	/**
	 * Export post content as a downloadable markdown document
	 */
	private static function export_as_markdown( $post ) {
		$filename = sanitize_title( $post->post_title ) . '-developer-docs.md';
		
		// Clean the output buffer to avoid any extra characters
		if ( ob_get_length() ) {
			ob_clean();
		}

		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// Output raw markdown content
		echo "# " . esc_html( $post->post_title ) . "\n\n";
		echo $post->post_content;
		exit;
	}
}
