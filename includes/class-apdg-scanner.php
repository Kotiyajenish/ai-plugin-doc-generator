<?php
/**
 * AI Plugin Documentation Generator - Codebase Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APDG_Scanner {

	/**
	 * Scan an installed plugin or theme codebase
	 *
	 * @param string $type Either 'plugin' or 'theme'
	 * @param string $slug Folder name / main file name
	 * @return array|WP_Error Scan results manifest
	 */
	public static function scan_local_item( $type, $slug ) {
		$target_dir = '';

		if ( 'plugin' === $type ) {
			// Find plugin absolute path
			$plugins_dir = WP_PLUGIN_DIR;
			$target_dir  = $plugins_dir . '/' . $slug;

			// If it's a single file plugin
			if ( ! is_dir( $target_dir ) ) {
				// Check if slug contains filename, else check in main directory
				if ( file_exists( $plugins_dir . '/' . $slug . '.php' ) ) {
					$target_dir = $plugins_dir . '/' . $slug . '.php';
				} else {
					$target_dir = $plugins_dir . '/' . $slug;
				}
			}
		} elseif ( 'theme' === $type ) {
			$target_dir = get_theme_root() . '/' . $slug;
		}

		if ( ! file_exists( $target_dir ) ) {
			return new WP_Error( 'apdg_scan_error', __( 'Source codebase directory not found.', 'ai-plugin-doc-generator' ) );
		}

		return self::scan_directory( $target_dir );
	}

	/**
	 * Extract a uploaded ZIP file and scan its contents
	 *
	 * @param string $zip_file_path Path to uploaded ZIP
	 * @return array|WP_Error Scan results manifest
	 */
	public static function scan_zip_file( $zip_file_path ) {
		if ( ! file_exists( $zip_file_path ) ) {
			return new WP_Error( 'apdg_scan_error', __( 'Uploaded file not found on server.', 'ai-plugin-doc-generator' ) );
		}

		// Ensure unzip utility is loaded
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();

		$temp_dir_name = 'zip_' . uniqid() . '_' . time();
		$extract_path  = APDG_UPLOAD_DIR . '/' . $temp_dir_name;

		if ( ! wp_mkdir_p( $extract_path ) ) {
			return new WP_Error( 'apdg_scan_error', __( 'Unable to create temp directory for ZIP extraction.', 'ai-plugin-doc-generator' ) );
		}

		$unzipped = unzip_file( $zip_file_path, $extract_path );

		if ( is_wp_error( $unzipped ) ) {
			self::cleanup_directory( $extract_path );
			return $unzipped;
		}

		// Run the scan on the extracted directory
		$manifest = self::scan_directory( $extract_path );

		// Clean up the extracted files
		self::cleanup_directory( $extract_path );

		return $manifest;
	}

	/**
	 * Recursively scan all files in a directory and build manifest
	 *
	 * @param string $dir_path Absolute directory path
	 * @return array Scan manifest
	 */
	public static function scan_directory( $dir_path ) {
		$manifest = array(
			'name'       => basename( $dir_path ),
			'files'      => array(),
			'classes'    => array(),
			'functions'  => array(),
			'hooks'      => array(),
			'shortcodes' => array(),
			'stats'      => array(
				'total_files' => 0,
				'php_files'   => 0,
				'loc'         => 0, // Lines of Code
			),
		);

		if ( is_file( $dir_path ) ) {
			// Single file scan (e.g. single-file plugins)
			if ( 'php' === pathinfo( $dir_path, PATHINFO_EXTENSION ) ) {
				self::process_file( $dir_path, dirname( $dir_path ), $manifest );
			}
			return $manifest;
		}

		$directory_iterator = new RecursiveDirectoryIterator( $dir_path, RecursiveDirectoryIterator::SKIP_DOTS );
		$iterator           = new RecursiveIteratorIterator( $directory_iterator, RecursiveIteratorIterator::SELF_FIRST );

		foreach ( $iterator as $file ) {
			if ( $file->isFile() ) {
				$manifest['stats']['total_files']++;
				$ext = strtolower( pathinfo( $file->getPathname(), PATHINFO_EXTENSION ) );
				
				// We focus on PHP files for parsing backend logic, docs, hooks
				if ( 'php' === $ext ) {
					$manifest['stats']['php_files']++;
					self::process_file( $file->getPathname(), $dir_path, $manifest );
				}
			}
		}

		return $manifest;
	}

	/**
	 * Process an individual PHP file and update the manifest
	 */
	private static function process_file( $file_path, $base_dir, &$manifest ) {
		$relative_path = str_replace( $base_dir, '', $file_path );
		$relative_path = ltrim( str_replace( '\\', '/', $relative_path ), '/' );
		
		$content = file_get_contents( $file_path );
		if ( false === $content ) {
			return;
		}

		// Calculate LOC
		$lines = explode( "\n", $content );
		$manifest['stats']['loc'] += count( $lines );
		$manifest['files'][]       = $relative_path;

		// Extract Namespace
		$namespace = '';
		if ( preg_match( '/namespace\s+([^;]+);/', $content, $matches ) ) {
			$namespace = trim( $matches[1] );
		}

		// 1. Extract Classes
		// Matches: /** ... */ class Name { ...
		preg_match_all( '/(?:\/\*\*([\s\S]*?)\*\/)?\s*(?:abstract\s+)?class\s+([a-zA-Z0-9_]+)/', $content, $class_matches, PREG_SET_ORDER );
		foreach ( $class_matches as $match ) {
			$docblock = isset( $match[1] ) ? self::clean_docblock( $match[1] ) : '';
			$class_name = $match[2];
			
			$manifest['classes'][] = array(
				'name'      => $namespace ? $namespace . '\\' . $class_name : $class_name,
				'file'      => $relative_path,
				'doc'       => $docblock,
			);
		}

		// 2. Extract Functions and Methods
		// Matches function signature and docblock
		preg_match_all( '/(?:\/\*\*([\s\S]*?)\*\/)?\s*function\s+([a-zA-Z0-9_]+)\s*\(([^)]*)\)/', $content, $func_matches, PREG_SET_ORDER );
		foreach ( $func_matches as $match ) {
			$docblock = isset( $match[1] ) ? self::clean_docblock( $match[1] ) : '';
			$name     = $match[2];
			$params   = trim( $match[3] );

			// Clean arguments listing
			$param_list = array();
			if ( ! empty( $params ) ) {
				$split_params = explode( ',', $params );
				foreach ( $split_params as $p ) {
					$param_list[] = trim( $p );
				}
			}

			// Exclude common construct overrides or trivial closures if necessary, but keep major function definitions
			$manifest['functions'][] = array(
				'name'   => $name,
				'params' => $param_list,
				'file'   => $relative_path,
				'doc'    => $docblock,
			);
		}

		// 3. Extract WordPress Hooks (add_action, add_filter, do_action, apply_filters)
		
		// add_action( 'hook_name', ... )
		preg_match_all( '/add_action\(\s*[\'"]([^\'"]+)[\'"]\s*,\s*([^\n\),]+)/', $content, $action_matches, PREG_SET_ORDER );
		foreach ( $action_matches as $match ) {
			$hook_name = $match[1];
			$callback  = trim( $match[2] );
			$manifest['hooks'][] = array(
				'type'     => 'action_registered',
				'hook'     => $hook_name,
				'callback' => $callback,
				'file'     => $relative_path,
			);
		}

		// do_action( 'hook_name', ... )
		preg_match_all( '/do_action\(\s*[\'"]([^\'"]+)[\'"]/', $content, $do_matches, PREG_SET_ORDER );
		foreach ( $do_matches as $match ) {
			$hook_name = $match[1];
			$manifest['hooks'][] = array(
				'type' => 'action_triggered',
				'hook' => $hook_name,
				'file' => $relative_path,
			);
		}

		// add_filter( 'hook_name', ... )
		preg_match_all( '/add_filter\(\s*[\'"]([^\'"]+)[\'"]\s*,\s*([^\n\),]+)/', $content, $filter_matches, PREG_SET_ORDER );
		foreach ( $filter_matches as $match ) {
			$hook_name = $match[1];
			$callback  = trim( $match[2] );
			$manifest['hooks'][] = array(
				'type'     => 'filter_registered',
				'hook'     => $hook_name,
				'callback' => $callback,
				'file'     => $relative_path,
			);
		}

		// apply_filters( 'hook_name', ... )
		preg_match_all( '/apply_filters\(\s*[\'"]([^\'"]+)[\'"]/', $content, $apply_matches, PREG_SET_ORDER );
		foreach ( $apply_matches as $match ) {
			$hook_name = $match[1];
			$manifest['hooks'][] = array(
				'type' => 'filter_triggered',
				'hook' => $hook_name,
				'file' => $relative_path,
			);
		}

		// 4. Extract Shortcodes (add_shortcode( 'name', ... ))
		preg_match_all( '/add_shortcode\(\s*[\'"]([^\'"]+)[\'"]\s*,\s*([^\n\),]+)/', $content, $shortcode_matches, PREG_SET_ORDER );
		foreach ( $shortcode_matches as $match ) {
			$tag      = $match[1];
			$callback = trim( $match[2] );
			$manifest['shortcodes'][] = array(
				'tag'      => $tag,
				'callback' => $callback,
				'file'     => $relative_path,
			);
		}
	}

	/**
	 * Standardize docblock formatting (remove stars, trim whitespace)
	 */
	private static function clean_docblock( $docblock ) {
		$lines = explode( "\n", $docblock );
		$clean_lines = array();
		foreach ( $lines as $line ) {
			$line = trim( $line );
			// Remove leading asterisk and slash
			$line = ltrim( $line, '/*' );
			$line = ltrim( $line, ' *' );
			$line = trim( $line );
			if ( ! empty( $line ) ) {
				$clean_lines[] = $line;
			}
		}
		return implode( ' ', $clean_lines );
	}

	/**
	 * Recursively delete a directory
	 */
	public static function cleanup_directory( $dir_path ) {
		if ( ! file_exists( $dir_path ) ) {
			return;
		}

		if ( is_file( $dir_path ) ) {
			unlink( $dir_path );
			return;
		}

		$files = array_diff( scandir( $dir_path ), array( '.', '..' ) );
		foreach ( $files as $file ) {
			self::cleanup_directory( "$dir_path/$file" );
		}
		rmdir( $dir_path );
	}
}
