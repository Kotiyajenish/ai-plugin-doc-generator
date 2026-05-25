<?php
/**
 * AI Plugin Documentation Generator - AJAX Handlers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APDG_Ajax {

	/**
	 * Register AJAX Hooks
	 */
	public static function init() {
		$actions = array(
			'save_settings',
			'scan_codebase',
			'generate_section',
			'save_doc',
			'get_history',
			'load_doc',
			'delete_doc',
			'upload_zip',
		);

		foreach ( $actions as $action ) {
			add_action( 'wp_ajax_apdg_' . $action, array( __CLASS__, $action ) );
		}
	}

	/**
	 * Save OpenAI Configuration Settings
	 */
	public static function save_settings() {
		self::verify_request();

		$api_key = isset( $_POST['apdg_openai_key'] ) ? sanitize_text_field( $_POST['apdg_openai_key'] ) : '';
		$model   = isset( $_POST['apdg_model'] ) ? sanitize_text_field( $_POST['apdg_model'] ) : 'gpt-4o-mini';

		// Prevent overwriting API key if dummy string (••••) is submitted
		if ( '••••••••••••••••••••••••' === $api_key ) {
			$api_key = get_option( 'apdg_openai_api_key', '' );
		}

		update_option( 'apdg_openai_api_key', $api_key );
		update_option( 'apdg_openai_model', $model );

		wp_send_json_success( array( 'message' => __( 'Settings saved successfully!', 'ai-plugin-doc-generator' ) ) );
	}

	/**
	 * Scan the codebase and cache the manifest
	 */
	public static function scan_codebase() {
		self::verify_request();

		$source = isset( $_POST['source'] ) ? sanitize_text_field( $_POST['source'] ) : '';
		
		if ( 'installed' === $source ) {
			$item = isset( $_POST['item'] ) ? sanitize_text_field( $_POST['item'] ) : '';
			if ( empty( $item ) ) {
				wp_send_json_error( array( 'message' => __( 'No local item selected.', 'ai-plugin-doc-generator' ) ) );
			}

			// Format: "plugin:slug" or "theme:slug"
			$parts = explode( ':', $item );
			if ( count( $parts ) !== 2 ) {
				wp_send_json_error( array( 'message' => __( 'Invalid item format.', 'ai-plugin-doc-generator' ) ) );
			}

			$type = $parts[0];
			$slug = $parts[1];

			$manifest = APDG_Scanner::scan_local_item( $type, $slug );
		} elseif ( 'upload' === $source ) {
			$zip_attachment_id = isset( $_POST['zip_id'] ) ? intval( $_POST['zip_id'] ) : 0;
			if ( ! $zip_attachment_id ) {
				wp_send_json_error( array( 'message' => __( 'No uploaded file found.', 'ai-plugin-doc-generator' ) ) );
			}

			$zip_path = get_attached_file( $zip_attachment_id );
			if ( ! $zip_path || ! file_exists( $zip_path ) ) {
				wp_send_json_error( array( 'message' => __( 'ZIP file does not exist on the server.', 'ai-plugin-doc-generator' ) ) );
			}

			$manifest = APDG_Scanner::scan_zip_file( $zip_path );

			// Delete the temporary attachment and its file to keep site tidy
			wp_delete_attachment( $zip_attachment_id, true );
		} else {
			wp_send_json_error( array( 'message' => __( 'Invalid scan source.', 'ai-plugin-doc-generator' ) ) );
		}

		if ( is_wp_error( $manifest ) ) {
			wp_send_json_error( array( 'message' => $manifest->get_error_message() ) );
		}

		// Store manifest in transient so it can be retrieved by generation steps (cache for 1 hour)
		$session_id = uniqid( 'apdg_manifest_' );
		set_transient( $session_id, $manifest, HOUR_IN_SECONDS );

		wp_send_json_success( array(
			'session_id' => $session_id,
			'manifest'   => $manifest,
		) );
	}

	/**
	 * Run OpenAI Generation for a single section
	 */
	public static function generate_section() {
		self::verify_request();

		$session_id = isset( $_POST['session_id'] ) ? sanitize_text_field( $_POST['session_id'] ) : '';
		$section    = isset( $_POST['section'] ) ? sanitize_text_field( $_POST['section'] ) : '';
		$mode       = isset( $_POST['mode'] ) ? sanitize_text_field( $_POST['mode'] ) : 'openai';

		if ( empty( $session_id ) || empty( $section ) ) {
			wp_send_json_error( array( 'message' => __( 'Session or section parameter missing.', 'ai-plugin-doc-generator' ) ) );
		}

		$manifest = get_transient( $session_id );
		if ( ! $manifest ) {
			wp_send_json_error( array( 'message' => __( 'Codebase scan session expired. Please re-scan.', 'ai-plugin-doc-generator' ) ) );
		}

		if ( 'local' === $mode ) {
			$markdown = APDG_OpenAI::generate_local_fallback( $manifest, $section );
		} else {
			$markdown = APDG_OpenAI::generate_section( $manifest, $section );
		}

		if ( is_wp_error( $markdown ) ) {
			wp_send_json_error( array( 'message' => $markdown->get_error_message() ) );
		}

		wp_send_json_success( array(
			'section'  => $section,
			'markdown' => $markdown,
		) );
	}

	/**
	 * Save Documentation to WordPress Custom Post Type
	 */
	public static function save_doc() {
		self::verify_request();

		$title    = isset( $_POST['title'] ) ? sanitize_text_field( $_POST['title'] ) : '';
		$markdown = isset( $_POST['markdown'] ) ? wp_kses_post( $_POST['markdown'] ) : '';
		$type     = isset( $_POST['type'] ) ? sanitize_text_field( $_POST['type'] ) : ''; // e.g. "plugin" / "theme"
		
		if ( empty( $title ) || empty( $markdown ) ) {
			wp_send_json_error( array( 'message' => __( 'Title or content missing.', 'ai-plugin-doc-generator' ) ) );
		}

		$post_id = wp_insert_post( array(
			'post_title'   => $title,
			'post_content' => $markdown,
			'post_status'  => 'publish',
			'post_type'    => 'apdg_doc',
		) );

		if ( is_wp_error( $post_id ) ) {
			wp_send_json_error( array( 'message' => $post_id->get_error_message() ) );
		}

		// Store codebase metadata as post meta
		update_post_meta( $post_id, '_apdg_doc_type', $type );
		update_post_meta( $post_id, '_apdg_doc_date', current_time( 'mysql' ) );

		wp_send_json_success( array(
			'message' => __( 'Documentation saved successfully!', 'ai-plugin-doc-generator' ),
			'post_id' => $post_id,
		) );
	}

	/**
	 * Retrieve saved documentation logs
	 */
	public static function get_history() {
		self::verify_request();

		$query = new WP_Query( array(
			'post_type'      => 'apdg_doc',
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'orderby'        => 'date',
			'order'          => 'DESC',
		) );

		$history = array();
		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$post_id = get_the_ID();
				$history[] = array(
					'id'    => $post_id,
					'title' => get_the_title(),
					'type'  => get_post_meta( $post_id, '_apdg_doc_type', true ) ?: 'Unknown',
					'date'  => get_the_date( 'M d, Y h:i A' ),
				);
			}
			wp_reset_postdata();
		}

		wp_send_json_success( array( 'history' => $history ) );
	}

	/**
	 * Load specific saved documentation content
	 */
	public static function load_doc() {
		self::verify_request();

		$post_id = isset( $_POST['id'] ) ? intval( $_POST['id'] ) : 0;
		if ( ! $post_id || 'apdg_doc' !== get_post_type( $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid document identifier.', 'ai-plugin-doc-generator' ) ) );
		}

		$post = get_post( $post_id );

		wp_send_json_success( array(
			'id'       => $post_id,
			'title'    => $post->post_title,
			'markdown' => $post->post_content,
			'date'     => get_the_date( 'M d, Y h:i A', $post ),
		) );
	}

	/**
	 * Delete documentation history record
	 */
	public static function delete_doc() {
		self::verify_request();

		$post_id = isset( $_POST['id'] ) ? intval( $_POST['id'] ) : 0;
		if ( ! $post_id || 'apdg_doc' !== get_post_type( $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid document identifier.', 'ai-plugin-doc-generator' ) ) );
		}

		$deleted = wp_delete_post( $post_id, true ); // Bypass trash, delete permanently

		if ( ! $deleted ) {
			wp_send_json_error( array( 'message' => __( 'Could not delete item.', 'ai-plugin-doc-generator' ) ) );
		}

		wp_send_json_success( array( 'message' => __( 'Document successfully deleted.', 'ai-plugin-doc-generator' ) ) );
	}

	/**
	 * Upload files safely to WordPress media library via AJAX
	 */
	public static function upload_zip() {
		self::verify_request();

		if ( empty( $_FILES['async-upload'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No files uploaded.', 'ai-plugin-doc-generator' ) ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		// Overwrite standard allowed file types list temporarily to permit ZIP uploads
		add_filter( 'upload_mimes', array( __CLASS__, 'allow_zip_mimes' ) );

		$attachment_id = media_handle_upload( 'async-upload', 0 );

		remove_filter( 'upload_mimes', array( __CLASS__, 'allow_zip_mimes' ) );

		if ( is_wp_error( $attachment_id ) ) {
			wp_send_json_error( array( 'message' => $attachment_id->get_error_message() ) );
		}

		wp_send_json_success( array(
			'attachment_id' => $attachment_id,
			'message'       => __( 'ZIP file uploaded successfully!', 'ai-plugin-doc-generator' ),
		) );
	}

	/**
	 * Temporary mimetype filter for zip uploads
	 */
	public static function allow_zip_mimes( $mimes ) {
		$mimes['zip'] = 'application/zip';
		return $mimes;
	}

	/**
	 * Shared AJAX request verification for permissions and CSRF nonces
	 */
	private static function verify_request() {
		if ( ! check_ajax_referer( 'apdg_security_nonce', 'security', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security verification failed.', 'ai-plugin-doc-generator' ) ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient user capabilities.', 'ai-plugin-doc-generator' ) ) );
		}
	}
}
