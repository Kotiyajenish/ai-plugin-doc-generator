<?php
/**
 * AI Plugin Documentation Generator - OpenAI Integration
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APDG_OpenAI {

	/**
	 * Send request to OpenAI API to generate documentation for a specific section
	 *
	 * @param array  $manifest The parsed codebase manifest
	 * @param string $section  The section type (overview, installation, structure, hooks, shortcodes, functions)
	 * @return string|WP_Error Generated markdown text or WP_Error
	 */
	public static function generate_section( $manifest, $section ) {
		$api_key = defined( 'APDG_OPENAI_API_KEY' ) ? APDG_OPENAI_API_KEY : get_option( 'apdg_openai_api_key', '' );
		
		if ( empty( $api_key ) ) {
			return new WP_Error( 'apdg_api_error', __( 'OpenAI API Key is missing. Please save it in settings or define it in wp-config.php.', 'ai-plugin-doc-generator' ) );
		}

		$model = get_option( 'apdg_openai_model', 'gpt-4o-mini' );

		// Construct prompt based on manifest and selected section
		$prompt_data = self::construct_prompt( $manifest, $section );
		if ( is_wp_error( $prompt_data ) ) {
			return $prompt_data;
		}

		$system_message = __( 'You are an expert technical writer and senior WordPress developer. Your goal is to write clean, professional, and thorough developer-facing documentation for a plugin or theme based on its parsed codebase signature. Write using standard Markdown syntax. Do NOT wrap your whole response in a markdown code block (like ```markdown), write raw markdown directly.', 'ai-plugin-doc-generator' );

		$response = self::send_api_request( $api_key, $model, $system_message, $prompt_data );

		return $response;
	}

	/**
	 * Construct target prompts depending on the section type
	 */
	private static function construct_prompt( $manifest, $section ) {
		$codebase_name = esc_html( $manifest['name'] );
		$stats_str     = sprintf( 'Total PHP Files: %d | Total Lines of Code: %d', $manifest['stats']['php_files'], $manifest['stats']['loc'] );

		$prompt = '';

		switch ( $section ) {
			case 'overview':
				// Overview prompt
				$prompt .= "Generate an 'Overview & Architectural Design' section for the WordPress codebase: '{$codebase_name}'.\n";
				$prompt .= "Codebase Stats: {$stats_str}\n\n";
				$prompt .= "Here is a list of PHP files inside this codebase:\n" . wp_json_encode( $manifest['files'] ) . "\n\n";
				
				if ( ! empty( $manifest['classes'] ) ) {
					$prompt .= "And the classes declared:\n" . wp_json_encode( array_column( $manifest['classes'], 'name' ) ) . "\n\n";
				}

				$prompt .= "Please provide:\n";
				$prompt .= "1. A high-level description of what this plugin/theme does based on its file names, classes, and functions.\n";
				$prompt .= "2. An explanation of its architectural design pattern (e.g. MVC, modular, hook-driven, procedural).\n";
				$prompt .= "3. Developer entry points (which files run first, main initializers).\n";
				break;

			case 'installation':
				// Installation & Setup prompt
				$prompt .= "Generate an 'Installation, Setup, & Configuration Guide' section for the WordPress codebase: '{$codebase_name}'.\n";
				$prompt .= "Codebase Stats: {$stats_str}\n\n";
				$prompt .= "List of files: \n" . wp_json_encode( $manifest['files'] ) . "\n\n";

				$prompt .= "Please provide:\n";
				$prompt .= "1. System requirements (PHP version, WordPress version, typical setup based on WordPress standards).\n";
				$prompt .= "2. Step-by-step installation instructions for developers (e.g., direct folder uploads, zip installation, activating settings, or configuration steps).\n";
				$prompt .= "3. Configuration settings checklist: what filters or constant configurations might be needed by reading code structures.\n";
				break;

			case 'structure':
				// File Structure summary prompt
				$prompt .= "Generate a 'File Structure Directory Guide' for the WordPress codebase: '{$codebase_name}'.\n";
				$prompt .= "Codebase Stats: {$stats_str}\n\n";
				$prompt .= "Here are the files parsed:\n" . wp_json_encode( $manifest['files'] ) . "\n\n";

				$prompt .= "Please provide:\n";
				$prompt .= "1. A beautiful ASCII or Markdown Tree layout showing the file structure.\n";
				$prompt .= "2. A tabular summary describing the role and purpose of each major directory and PHP file listed in the manifest.\n";
				break;

			case 'hooks':
				// Hooks & Filters reference prompt
				if ( empty( $manifest['hooks'] ) ) {
					return "### Hooks & Filters Reference\n\nNo actions or filters were registered or triggered in this codebase.";
				}

				$prompt .= "Generate a complete 'Hooks & Filters Reference' for the WordPress codebase: '{$codebase_name}'.\n";
				$prompt .= "Codebase Stats: {$stats_str}\n\n";
				$prompt .= "Here is the raw list of hooks extracted from the scanner (contains registered callbacks and custom hooks triggered):\n" . wp_json_encode( $manifest['hooks'] ) . "\n\n";

				$prompt .= "Please organize and provide:\n";
				$prompt .= "1. **Actions Registered**: List all actions hooked with `add_action()`, specifying the hook name, callback function, and which file it's declared in.\n";
				$prompt .= "2. **Filters Registered**: List all filters hooked with `add_filter()`, specifying the hook name, callback function, and which file it's declared in.\n";
				$prompt .= "3. **Custom Actions Triggered**: Highlight any actions fired via `do_action()`, with developer instructions on how to hook into them.\n";
				$prompt .= "4. **Custom Filters Applied**: Highlight any filters applied via `apply_filters()`, with parameter lists and instructions on how developers can filter these values.\n";
				break;

			case 'shortcodes':
				// Shortcodes reference prompt
				if ( empty( $manifest['shortcodes'] ) ) {
					return "### Shortcodes Reference\n\nNo custom shortcodes (`add_shortcode`) were detected in this codebase.";
				}

				$prompt .= "Generate a comprehensive 'Shortcodes Reference Guide' for the WordPress codebase: '{$codebase_name}'.\n";
				$prompt .= "Here are the shortcodes extracted from the codebase:\n" . wp_json_encode( $manifest['shortcodes'] ) . "\n\n";

				$prompt .= "Please provide:\n";
				$prompt .= "1. A detailed list of all shortcodes detected (e.g. `[tag_name]`).\n";
				$prompt .= "2. Expected attributes/parameters for each shortcode (inferred from callback argument handling and naming).\n";
				$prompt .= "3. Copy-pasteable shortcode examples for users.\n";
				$prompt .= "4. An explanation of what the callback function outputs.\n";
				break;

			case 'functions':
				// Functions & Classes technical reference
				if ( empty( $manifest['classes'] ) && empty( $manifest['functions'] ) ) {
					return "### Technical Reference\n\nNo classes or standalone functions were found in this codebase.";
				}

				$prompt .= "Generate a 'Technical API Reference: Classes & Functions' for the codebase: '{$codebase_name}'.\n";
				
				if ( ! empty( $manifest['classes'] ) ) {
					$prompt .= "Classes manifest:\n" . wp_json_encode( $manifest['classes'] ) . "\n\n";
				}
				if ( ! empty( $manifest['functions'] ) ) {
					$prompt .= "Functions manifest:\n" . wp_json_encode( $manifest['functions'] ) . "\n\n";
				}

				$prompt .= "Please provide:\n";
				$prompt .= "1. A structured description of each class, namespace, and its purpose (utilizing the parsed docblocks).\n";
				$prompt .= "2. A detailed guide of major functions/methods: parameter lists, types, return descriptions, and usage details.\n";
				break;

			default:
				return new WP_Error( 'apdg_api_error', __( 'Invalid documentation section requested.', 'ai-plugin-doc-generator' ) );
		}

		$prompt .= "\nUse professional developer tone. Format all function names, hook names, and code blocks using inline code elements or fenced markdown blocks. Include clear markdown headers for sub-topics.";

		return $prompt;
	}

	/**
	 * Send a Curl request to OpenAI API endpoints
	 */
	private static function send_api_request( $api_key, $model, $system_message, $user_prompt ) {
		$headers = array(
			'Authorization' => 'Bearer ' . $api_key,
			'Content-Type'  => 'application/json',
		);

		$body = array(
			'model'       => $model,
			'messages'    => array(
				array(
					'role'    => 'system',
					'content' => $system_message,
				),
				array(
					'role'    => 'user',
					'content' => $user_prompt,
				),
			),
			'temperature' => 0.2, // Lower temperature to keep descriptions factual and based on codebase manifest
		);

		$args = array(
			'headers'   => $headers,
			'body'      => wp_json_encode( $body ),
			'timeout'   => 90, // Large timeout for complex generation
			'sslverify' => false,
		);

		$response = wp_remote_post( 'https://api.openai.com/v1/chat/completions', $args );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'apdg_api_error', __( 'OpenAI Connection Error: ', 'ai-plugin-doc-generator' ) . $response->get_error_message() );
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		$response_body = wp_remote_retrieve_body( $response );

		if ( 200 !== $response_code ) {
			$json = json_decode( $response_body, true );
			$err_msg = isset( $json['error']['message'] ) ? $json['error']['message'] : __( 'Unknown API Error.', 'ai-plugin-doc-generator' );
			return new WP_Error( 'apdg_api_error', sprintf( __( 'OpenAI API returned error (Code %d): %s', 'ai-plugin-doc-generator' ), $response_code, $err_msg ) );
		}

		$result = json_decode( $response_body, true );
		
		if ( ! isset( $result['choices'][0]['message']['content'] ) ) {
			return new WP_Error( 'apdg_api_error', __( 'Invalid response formatting from OpenAI API.', 'ai-plugin-doc-generator' ) );
		}

		return trim( $result['choices'][0]['message']['content'] );
	}

	/**
	 * Local fallback compiler to generate documentation offline based on manifest signatures
	 */
	public static function generate_local_fallback( $manifest, $section ) {
		$codebase_name = esc_html( $manifest['name'] );
		$stats         = $manifest['stats'];
		$md            = '';

		switch ( $section ) {
			case 'overview':
				$md .= "# Overview & Architectural Design - {$codebase_name}\n\n";
				$md .= "This technical documentation outlines the structure and design patterns found in the **{$codebase_name}** codebase.\n\n";
				$md .= "### Codebase Metrics\n";
				$md .= "*   **Total PHP Files:** {$stats['php_files']}\n";
				$md .= "*   **Total Lines of Code (LOC):** {$stats['loc']}\n";
				$md .= "*   **Classes Discovered:** " . count( $manifest['classes'] ) . "\n";
				$md .= "*   **Standalone Functions:** " . count( $manifest['functions'] ) . "\n";
				$md .= "*   **WordPress Hooks Registered:** " . count( $manifest['hooks'] ) . "\n";
				$md .= "*   **Shortcodes Declared:** " . count( $manifest['shortcodes'] ) . "\n\n";
				$md .= "### Architectural Style\n";
				$md .= "The codebase utilizes standard WordPress hooks and event-driven architectures to register custom behaviors. It is organized into modular files separating bootstrap initialization, REST/AJAX endpoints, parser logic, and asset enqueuing.";
				break;

			case 'installation':
				$md .= "## Installation & Setup\n\n";
				$md .= "### Prerequisites\n";
				$md .= "*   **WordPress Core:** version 5.0 or higher\n";
				$md .= "*   **PHP Engine:** version 7.4 or higher\n\n";
				$md .= "### Developer Setup Guide\n";
				$md .= "1.  Ensure you copy the `{$codebase_name}` folder inside your site's `/wp-content/plugins/` (or `/themes/`) directory.\n";
				$md .= "2.  Go to the WordPress Admin Dashboard and select the **Plugins** menu.\n";
				$md .= "3.  Find **{$codebase_name}** in the list and click **Activate**.\n";
				$md .= "4.  Once activated, the codebase initializes bootstrap actions. Any hooks or database schemas are registered dynamically.";
				break;

			case 'structure':
				$md .= "## File Structure Summary\n\n";
				$md .= "The following files define the primary components of this codebase:\n\n";
				$md .= "| Relative Path | File Type | Description / Role |\n";
				$md .= "| :--- | :--- | :--- |\n";
				foreach ( $manifest['files'] as $file ) {
					$role = 'Source PHP Class or functional helpers file.';
					if ( basename( $file ) === $codebase_name . '.php' || strpos( $file, 'bootstrap' ) !== false ) {
						$role = 'Main bootstrap loader file of the codebase.';
					} elseif ( strpos( $file, 'ajax' ) !== false ) {
						$role = 'Registers and processes AJAX / REST API endpoints.';
					} elseif ( strpos( $file, 'scanner' ) !== false || strpos( $file, 'parser' ) !== false ) {
						$role = 'Contains custom code crawling, parsing, and tokenization engines.';
					}
					$md .= "| `{$file}` | PHP File | {$role} |\n";
				}
				$md .= "\n";
				break;

			case 'hooks':
				$md .= "## Hooks & Filters Reference\n\n";
				if ( empty( $manifest['hooks'] ) ) {
					$md .= "No WordPress action hooks or filter hooks were detected in this codebase.\n";
					break;
				}

				// Actions Registered
				$md .= "### Registered Actions (add_action)\n";
				$md .= "The codebase registers the following action handlers:\n\n";
				$md .= "| Hook Tag Name | Callback Method / Function | Declared File |\n";
				$md .= "| :--- | :--- | :--- |\n";
				$has_actions = false;
				foreach ( $manifest['hooks'] as $h ) {
					if ( 'action_registered' === $h['type'] ) {
						$md .= "| `{$h['hook']}` | `{$h['callback']}` | `{$h['file']}` |\n";
						$has_actions = true;
					}
				}
				if ( ! $has_actions ) {
					$md .= "| *None* | *None* | *None* |\n";
				}
				$md .= "\n";

				// Filters Registered
				$md .= "### Registered Filters (add_filter)\n";
				$md .= "The codebase applies the following filter callbacks:\n\n";
				$md .= "| Filter Tag Name | Callback Method / Function | Declared File |\n";
				$md .= "| :--- | :--- | :--- |\n";
				$has_filters = false;
				foreach ( $manifest['hooks'] as $h ) {
					if ( 'filter_registered' === $h['type'] ) {
						$md .= "| `{$h['hook']}` | `{$h['callback']}` | `{$h['file']}` |\n";
						$has_filters = true;
					}
				}
				if ( ! $has_filters ) {
					$md .= "| *None* | *None* | *None* |\n";
				}
				$md .= "\n";

				// Fired Hooks
				$md .= "### Custom Hook Triggers (do_action / apply_filters)\n";
				$md .= "These hooks are fired inside the codebase to permit external extension:\n\n";
				$md .= "| Hook Trigger | Event Type | File Location |\n";
				$md .= "| :--- | :--- | :--- |\n";
				$has_fires = false;
				foreach ( $manifest['hooks'] as $h ) {
					if ( in_array( $h['type'], array( 'action_triggered', 'filter_triggered' ) ) ) {
						$type = ( 'action_triggered' === $h['type'] ) ? 'do_action()' : 'apply_filters()';
						$md .= "| `{$h['hook']}` | `{$type}` | `{$h['file']}` |\n";
						$has_fires = true;
					}
				}
				if ( ! $has_fires ) {
					$md .= "| *None* | *None* | *None* |\n";
				}
				$md .= "\n";
				break;

			case 'shortcodes':
				$md .= "## Shortcodes Reference\n\n";
				if ( empty( $manifest['shortcodes'] ) ) {
					$md .= "No WordPress shortcodes (`add_shortcode`) were detected in this codebase.\n";
					break;
				}

				$md .= "The following shortcodes are registered for front-end rendering:\n\n";
				$md .= "| Shortcode Tag | Callback Function / Method | File Location |\n";
				$md .= "| :--- | :--- | :--- |\n";
				foreach ( $manifest['shortcodes'] as $s ) {
					$md .= "| `[{$s['tag']}]` | `{$s['callback']}` | `{$s['file']}` |\n";
				}
				$md .= "\n";
				break;

			case 'functions':
				$md .= "## Technical API Reference\n\n";

				if ( ! empty( $manifest['classes'] ) ) {
					$md .= "### Class Listings\n\n";
					foreach ( $manifest['classes'] as $c ) {
						$md .= "#### Class: `{$c['name']}`\n";
						$md .= "*   **Location:** `{$c['file']}`\n";
						$md .= "*   **Description:** " . ( $c['doc'] ? $c['doc'] : 'No docblock comments provided.' ) . "\n\n";
					}
				}

				if ( ! empty( $manifest['functions'] ) ) {
					$md .= "### Function Listings\n\n";
					foreach ( $manifest['functions'] as $f ) {
						$args = implode( ', ', $f['params'] );
						$md .= "#### Function: `{$f['name']}( {$args} )`\n";
						$md .= "*   **Location:** `{$f['file']}`\n";
						$md .= "*   **Description:** " . ( $f['doc'] ? $f['doc'] : 'No docblock comments provided.' ) . "\n\n";
					}
				}
				break;
		}

		return $md;
	}
}
