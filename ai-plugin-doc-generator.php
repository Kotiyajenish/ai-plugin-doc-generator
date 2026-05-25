<?php
/**
 * Plugin Name: AI Plugin Documentation Generator
 * Description: Automatically scans and analyzes WordPress plugin/theme code to generate developer documentation using OpenAI.
 * Version: 1.0.0
 * Author: Jenish Kotiya
 * Author URI: https://jkporfolio.vercel.app/
 * License: GPLv2 or later
 * Text Domain: ai-plugin-doc-generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define Plugin Constants
define( 'APDG_VERSION', '1.0.0' );
define( 'APDG_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'APDG_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'APDG_UPLOAD_DIR', wp_upload_dir()['basedir'] . '/apdg-temp' );
define( 'APDG_UPLOAD_URL', wp_upload_dir()['baseurl'] . '/apdg-temp' );

// Include Core Classes
require_once APDG_PLUGIN_DIR . 'includes/class-apdg-scanner.php';
require_once APDG_PLUGIN_DIR . 'includes/class-apdg-openai.php';
require_once APDG_PLUGIN_DIR . 'includes/class-apdg-ajax.php';
require_once APDG_PLUGIN_DIR . 'includes/class-apdg-exporter.php';

// Initialize AJAX Handlers
APDG_Ajax::init();

// Initialize Exporter
APDG_Exporter::init();

/**
 * Register Custom Post Type for Documentation History
 */
add_action( 'init', 'apdg_register_doc_cpt' );
function apdg_register_doc_cpt() {
	$labels = array(
		'name'               => _x( 'AI Documentation', 'post type general name', 'ai-plugin-doc-generator' ),
		'singular_name'      => _x( 'Documentation', 'post type singular name', 'ai-plugin-doc-generator' ),
		'menu_name'          => _x( 'AI Docs', 'admin menu', 'ai-plugin-doc-generator' ),
		'name_admin_bar'     => _x( 'AI Documentation', 'add new on admin bar', 'ai-plugin-doc-generator' ),
		'add_new'            => _x( 'Add New', 'documentation', 'ai-plugin-doc-generator' ),
		'add_new_item'       => __( 'Add New Documentation', 'ai-plugin-doc-generator' ),
		'new_item'           => __( 'New Documentation', 'ai-plugin-doc-generator' ),
		'edit_item'          => __( 'Edit Documentation', 'ai-plugin-doc-generator' ),
		'view_item'          => __( 'View Documentation', 'ai-plugin-doc-generator' ),
		'all_items'          => __( 'All Documentation', 'ai-plugin-doc-generator' ),
		'search_items'       => __( 'Search Documentation', 'ai-plugin-doc-generator' ),
		'not_found'          => __( 'No documentation found.', 'ai-plugin-doc-generator' ),
		'not_found_in_trash' => __( 'No documentation found in Trash.', 'ai-plugin-doc-generator' ),
	);

	$args = array(
		'labels'             => $labels,
		'public'             => false, // Keep it internal to admin dashboard
		'publicly_queryable' => false,
		'show_ui'            => true,
		'show_in_menu'       => false, // We will show it within our custom dashboard UI
		'query_var'          => true,
		'rewrite'            => array( 'slug' => 'apdg_doc' ),
		'capability_type'    => 'post',
		'has_archive'        => false,
		'hierarchical'       => false,
		'menu_position'      => null,
		'supports'           => array( 'title', 'editor', 'excerpt', 'custom-fields' ),
	);

	register_post_type( 'apdg_doc', $args );
}

/**
 * Register Admin Menu Page
 */
add_action( 'admin_menu', 'apdg_register_menu' );
function apdg_register_menu() {
	add_menu_page(
		__( 'AI Doc Generator', 'ai-plugin-doc-generator' ),
		__( 'AI Doc Gen', 'ai-plugin-doc-generator' ),
		'manage_options',
		'ai-plugin-doc-generator',
		'apdg_render_dashboard',
		'dashicons-media-document',
		100
	);
}

/**
 * Enqueue Styles and Scripts for Admin page
 */
add_action( 'admin_enqueue_scripts', 'apdg_enqueue_assets' );
function apdg_enqueue_assets( $hook ) {
	if ( 'toplevel_page_ai-plugin-doc-generator' !== $hook ) {
		return;
	}

	// Enqueue styles
	wp_enqueue_style( 'apdg-style', APDG_PLUGIN_URL . 'assets/css/admin-style.css', array(), APDG_VERSION );

	// Enqueue scripts (including jQuery and WordPress media uploader)
	wp_enqueue_media();
	wp_enqueue_script( 'apdg-script', APDG_PLUGIN_URL . 'assets/js/admin-script.js', array( 'jquery' ), APDG_VERSION, true );

	// Localize strings and endpoints
	wp_localize_script( 'apdg-script', 'apdg_vars', array(
		'ajax_url' => admin_url( 'admin-ajax.php' ),
		'nonce'    => wp_create_nonce( 'apdg_security_nonce' ),
		'has_api_key' => defined( 'APDG_OPENAI_API_KEY' ) || ! empty( get_option( 'apdg_openai_api_key', '' ) ),
		'strings'  => array(
			'scanning'       => __( 'Scanning codebase files, please wait...', 'ai-plugin-doc-generator' ),
			'scan_complete'  => __( 'Scanning complete! Generating manifest...', 'ai-plugin-doc-generator' ),
			'scan_failed'    => __( 'Scanning failed. Please check permissions.', 'ai-plugin-doc-generator' ),
			'generating'     => __( 'Generating {section} documentation using OpenAI...', 'ai-plugin-doc-generator' ),
			'gen_complete'   => __( 'Documentation successfully generated!', 'ai-plugin-doc-generator' ),
			'saving'         => __( 'Saving to documentation history...', 'ai-plugin-doc-generator' ),
			'saved'          => __( 'Documentation saved successfully!', 'ai-plugin-doc-generator' ),
			'api_key_error'  => __( 'Please set your OpenAI API Key in the Settings tab first.', 'ai-plugin-doc-generator' ),
			'error'          => __( 'An error occurred: ', 'ai-plugin-doc-generator' ),
			'confirm_delete' => __( 'Are you sure you want to delete this documentation?', 'ai-plugin-doc-generator' ),
		),
	) );
}

/**
 * Render Admin Dashboard Page
 */
function apdg_render_dashboard() {
	$api_key = defined( 'APDG_OPENAI_API_KEY' ) ? APDG_OPENAI_API_KEY : get_option( 'apdg_openai_api_key', '' );
	$model   = get_option( 'apdg_openai_model', 'gpt-4o-mini' );
	
	// Get local plugins and themes
	$plugins = get_plugins();
	$themes  = wp_get_themes();
	?>
	<div class="wrap apdg-wrap">
		<div class="apdg-header">
			<div class="apdg-header-title">
				<h1><span class="dashicons dashicons-media-document"></span> <?php esc_html_e( 'AI Plugin Documentation Generator', 'ai-plugin-doc-generator' ); ?></h1>
				<p class="subtitle"><?php esc_html_e( 'Scan plugins and themes to instantly generate developer-friendly technical documentation.', 'ai-plugin-doc-generator' ); ?></p>
			</div>
		</div>

		<!-- Main Workspace Navigation -->
		<h2 class="nav-tab-wrapper apdg-tabs">
			<a href="#tab-generate" class="nav-tab nav-tab-active"><?php esc_html_e( 'Scan & Generate', 'ai-plugin-doc-generator' ); ?></a>
			<a href="#tab-viewer" class="nav-tab" id="tab-viewer-nav" style="display:none;"><?php esc_html_e( 'Document Viewer', 'ai-plugin-doc-generator' ); ?></a>
			<a href="#tab-history" class="nav-tab"><?php esc_html_e( 'Documentation History', 'ai-plugin-doc-generator' ); ?></a>
			<a href="#tab-settings" class="nav-tab"><?php esc_html_e( 'Settings', 'ai-plugin-doc-generator' ); ?></a>
		</h2>

		<div class="apdg-tab-content">
			<!-- TAB 1: SCAN & GENERATE -->
			<div id="tab-generate" class="apdg-tab-pane active">
				<div class="apdg-grid">
					<!-- Left Control Panel -->
					<div class="apdg-col-sidebar">
						<div class="apdg-card">
							<h3><?php esc_html_e( 'Select Codebase Source', 'ai-plugin-doc-generator' ); ?></h3>
							
							<div class="apdg-source-selector">
								<label class="apdg-radio-label">
									<input type="radio" name="codebase_source" value="installed" checked />
									<span><?php esc_html_e( 'Scan Installed Plugin/Theme', 'ai-plugin-doc-generator' ); ?></span>
								</label>
								<label class="apdg-radio-label">
									<input type="radio" name="codebase_source" value="upload" />
									<span><?php esc_html_e( 'Upload Plugin/Theme ZIP', 'ai-plugin-doc-generator' ); ?></span>
								</label>
							</div>

							<!-- Installed Selection Section -->
							<div id="source-installed-section" class="source-panel">
								<div class="apdg-form-group">
									<label for="installed_item"><?php esc_html_e( 'Select Local Item', 'ai-plugin-doc-generator' ); ?></label>
									<select id="installed_item" class="apdg-select">
										<optgroup label="Plugins">
											<?php foreach ( $plugins as $file => $data ) : ?>
												<option value="plugin:<?php echo esc_attr( dirname( $file ) ); ?>" data-name="<?php echo esc_attr( $data['Name'] ); ?>">
													🔌 <?php echo esc_html( $data['Name'] ); ?> (v<?php echo esc_html( $data['Version'] ); ?>)
												</option>
											<?php endforeach; ?>
										</optgroup>
										<optgroup label="Themes">
											<?php foreach ( $themes as $slug => $theme ) : ?>
												<option value="theme:<?php echo esc_attr( $slug ); ?>" data-name="<?php echo esc_attr( $theme->get( 'Name' ) ); ?>">
													🎨 <?php echo esc_html( $theme->get( 'Name' ) ); ?> (v<?php echo esc_html( $theme->get( 'Version' ) ); ?>)
												</option>
											<?php endforeach; ?>
										</optgroup>
									</select>
								</div>
							</div>

							<!-- Upload ZIP Section -->
							<div id="source-upload-section" class="source-panel" style="display:none;">
								<div class="apdg-upload-drag-drop">
									<span class="dashicons dashicons-cloud-upload"></span>
									<p><?php esc_html_e( 'Drag & Drop Plugin ZIP here or click to upload', 'ai-plugin-doc-generator' ); ?></p>
									<input type="file" id="apdg_zip_file" accept=".zip" />
									<div class="upload-filename" style="display:none;"></div>
								</div>
							</div>

							<!-- Document Options -->
							<div class="apdg-document-options" style="margin-top: 20px; border-top: 1px solid rgba(255,255,255,0.1); padding-top: 15px;">
								<h4><?php esc_html_e( 'Documentation Sections to Generate', 'ai-plugin-doc-generator' ); ?></h4>
								<div class="apdg-checkbox-group">
									<label><input type="checkbox" name="sections[]" value="overview" checked /> <?php esc_html_e( 'Overview & Architecture', 'ai-plugin-doc-generator' ); ?></label>
									<label><input type="checkbox" name="sections[]" value="installation" checked /> <?php esc_html_e( 'Installation & Setup', 'ai-plugin-doc-generator' ); ?></label>
									<label><input type="checkbox" name="sections[]" value="structure" checked /> <?php esc_html_e( 'File Structure Summary', 'ai-plugin-doc-generator' ); ?></label>
									<label><input type="checkbox" name="sections[]" value="hooks" checked /> <?php esc_html_e( 'Hooks & Filters List', 'ai-plugin-doc-generator' ); ?></label>
									<label><input type="checkbox" name="sections[]" value="shortcodes" checked /> <?php esc_html_e( 'Shortcodes Reference', 'ai-plugin-doc-generator' ); ?></label>
									<label><input type="checkbox" name="sections[]" value="functions" checked /> <?php esc_html_e( 'Functions & Classes Reference', 'ai-plugin-doc-generator' ); ?></label>
								</div>
							</div>

							<div class="apdg-action-btn-wrap" style="margin-top: 20px;">
								<button id="apdg-btn-scan-start" class="apdg-btn apdg-btn-primary full-width">
									<span class="dashicons dashicons-search"></span> <?php esc_html_e( 'Scan Codebase', 'ai-plugin-doc-generator' ); ?>
								</button>
							</div>
						</div>
					</div>

					<!-- Right Manifest / Analysis Workspace -->
					<div class="apdg-col-main">
						<!-- Scan progress box -->
						<div id="apdg-status-box" class="apdg-card status-card" style="display:none;">
							<div class="status-header">
								<h3 id="status-title"><?php esc_html_e( 'Processing...', 'ai-plugin-doc-generator' ); ?></h3>
								<div class="apdg-spinner-glow"></div>
							</div>
							<div class="apdg-progress-bar">
								<div class="apdg-progress-fill" style="width: 0%"></div>
							</div>
							<p id="status-message"></p>
						</div>

						<!-- Scan Results / Codebase Manifest Card -->
						<div id="apdg-manifest-card" class="apdg-card" style="display:none;">
							<div class="manifest-header" style="display:flex; justify-content:space-between; align-items:center;">
								<h2><span class="dashicons dashicons-analytics"></span> <?php esc_html_e( 'Codebase Manifest & Metrics', 'ai-plugin-doc-generator' ); ?></h2>
								<button id="apdg-btn-generate-start" class="apdg-btn apdg-btn-accent">
									<span class="dashicons dashicons-admin-customizer"></span> <?php esc_html_e( 'Generate AI Documentation', 'ai-plugin-doc-generator' ); ?>
								</button>
							</div>
							<p class="description"><?php esc_html_e( 'Below is a summary of the codebase structure analyzed by the scanner. This metadata will be sent to the AI.', 'ai-plugin-doc-generator' ); ?></p>
							
							<!-- Summary Metrics Grid -->
							<div class="metrics-grid">
								<div class="metric-box">
									<span class="num" id="metric-files">0</span>
									<span class="lbl"><?php esc_html_e( 'PHP Files', 'ai-plugin-doc-generator' ); ?></span>
								</div>
								<div class="metric-box">
									<span class="num" id="metric-classes">0</span>
									<span class="lbl"><?php esc_html_e( 'Classes', 'ai-plugin-doc-generator' ); ?></span>
								</div>
								<div class="metric-box">
									<span class="num" id="metric-functions">0</span>
									<span class="lbl"><?php esc_html_e( 'Functions', 'ai-plugin-doc-generator' ); ?></span>
								</div>
								<div class="metric-box">
									<span class="num" id="metric-hooks">0</span>
									<span class="lbl"><?php esc_html_e( 'Hooks & Filters', 'ai-plugin-doc-generator' ); ?></span>
								</div>
								<div class="metric-box">
									<span class="num" id="metric-shortcodes">0</span>
									<span class="lbl"><?php esc_html_e( 'Shortcodes', 'ai-plugin-doc-generator' ); ?></span>
								</div>
							</div>

							<!-- Accordion details of parsed items -->
							<div class="manifest-details">
								<div class="manifest-accordion-item">
									<div class="accordion-title">🗂️ <?php esc_html_e( 'File Directory List', 'ai-plugin-doc-generator' ); ?> <span class="dashicons dashicons-arrow-down"></span></div>
									<div class="accordion-content" id="accordion-files-list"></div>
								</div>
								<div class="manifest-accordion-item">
									<div class="accordion-title">📦 <?php esc_html_e( 'Classes Found', 'ai-plugin-doc-generator' ); ?> <span class="dashicons dashicons-arrow-down"></span></div>
									<div class="accordion-content" id="accordion-classes-list"></div>
								</div>
								<div class="manifest-accordion-item">
									<div class="accordion-title">⚙️ <?php esc_html_e( 'Functions Found', 'ai-plugin-doc-generator' ); ?> <span class="dashicons dashicons-arrow-down"></span></div>
									<div class="accordion-content" id="accordion-functions-list"></div>
								</div>
								<div class="manifest-accordion-item">
									<div class="accordion-title">⚓ <?php esc_html_e( 'WordPress Hooks & Filters', 'ai-plugin-doc-generator' ); ?> <span class="dashicons dashicons-arrow-down"></span></div>
									<div class="accordion-content" id="accordion-hooks-list"></div>
								</div>
								<div class="manifest-accordion-item">
									<div class="accordion-title">🔌 <?php esc_html_e( 'Shortcodes Found', 'ai-plugin-doc-generator' ); ?> <span class="dashicons dashicons-arrow-down"></span></div>
									<div class="accordion-content" id="accordion-shortcodes-list"></div>
								</div>
							</div>
						</div>

						<!-- Informational/Intro Card -->
						<div id="apdg-intro-card" class="apdg-card">
							<h2><?php esc_html_e( 'Getting Started', 'ai-plugin-doc-generator' ); ?></h2>
							<p><?php esc_html_e( 'Generate clean documentation for your WordPress project in three simple steps:', 'ai-plugin-doc-generator' ); ?></p>
							<ol class="setup-list">
								<li><strong><?php esc_html_e( 'Step 1: Set OpenAI API Key', 'ai-plugin-doc-generator' ); ?></strong> - <?php esc_html_e( 'Go to the Settings tab, enter your OpenAI API key, and select a model (e.g. gpt-4o-mini).', 'ai-plugin-doc-generator' ); ?></li>
								<li><strong><?php esc_html_e( 'Step 2: Scan the Codebase', 'ai-plugin-doc-generator' ); ?></strong> - <?php esc_html_e( 'Select an installed plugin/theme or upload a zip file, select the sections to document, and click Scan Codebase.', 'ai-plugin-doc-generator' ); ?></li>
								<li><strong><?php esc_html_e( 'Step 3: Generate & Export', 'ai-plugin-doc-generator' ); ?></strong> - <?php esc_html_e( 'Review the parsed signatures and elements. Click Generate AI Documentation to trigger documentation creation. View, edit, print, or download your new markdown document.', 'ai-plugin-doc-generator' ); ?></li>
							</ol>
						</div>
					</div>
				</div>
			</div>

			<!-- TAB 2: DOCUMENT VIEWER -->
			<div id="tab-viewer" class="apdg-tab-pane">
				<div class="viewer-actions-bar">
					<div class="left-actions">
						<button id="apdg-view-mode-html" class="viewer-toggle-btn active"><?php esc_html_e( 'Rendered HTML', 'ai-plugin-doc-generator' ); ?></button>
						<button id="apdg-view-mode-md" class="viewer-toggle-btn"><?php esc_html_e( 'Raw Markdown', 'ai-plugin-doc-generator' ); ?></button>
					</div>
					<div class="right-actions">
						<button id="apdg-btn-save-doc" class="apdg-btn apdg-btn-success"><span class="dashicons dashicons-backup"></span> <?php esc_html_e( 'Save to History', 'ai-plugin-doc-generator' ); ?></button>
						<button id="apdg-btn-copy" class="apdg-btn apdg-btn-secondary"><span class="dashicons dashicons-clipboard"></span> <?php esc_html_e( 'Copy to Clipboard', 'ai-plugin-doc-generator' ); ?></button>
						<button id="apdg-btn-download-md" class="apdg-btn apdg-btn-secondary"><span class="dashicons dashicons-download"></span> <?php esc_html_e( 'Download Markdown', 'ai-plugin-doc-generator' ); ?></button>
						<button id="apdg-btn-print-pdf" class="apdg-btn apdg-btn-secondary"><span class="dashicons dashicons-pdf"></span> <?php esc_html_e( 'Print / PDF', 'ai-plugin-doc-generator' ); ?></button>
					</div>
				</div>

				<div class="viewer-title-section">
					<h2 id="current-doc-title"><?php esc_html_e( 'Plugin Documentation', 'ai-plugin-doc-generator' ); ?></h2>
					<span id="current-doc-meta" class="doc-meta-badge"></span>
				</div>

				<!-- HTML Render Pane -->
				<div id="apdg-viewer-html-pane" class="markdown-body">
					<!-- AI Content rendered here -->
				</div>

				<!-- Markdown Code Pane -->
				<div id="apdg-viewer-md-pane" style="display:none;">
					<textarea id="apdg-markdown-content" readonly></textarea>
				</div>
			</div>

			<!-- TAB 3: DOCUMENTATION HISTORY -->
			<div id="tab-history" class="apdg-tab-pane">
				<div class="apdg-card">
					<h2><span class="dashicons dashicons-backup"></span> <?php esc_html_e( 'Saved Documentation History', 'ai-plugin-doc-generator' ); ?></h2>
					<p class="description"><?php esc_html_e( 'View, edit, export, or delete previously generated documentation files stored inside your database.', 'ai-plugin-doc-generator' ); ?></p>
					
					<table class="wp-list-table widefat fixed striped table-view-list apdg-history-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Title / Codebase Name', 'ai-plugin-doc-generator' ); ?></th>
								<th><?php esc_html_e( 'Type', 'ai-plugin-doc-generator' ); ?></th>
								<th><?php esc_html_e( 'Date Generated', 'ai-plugin-doc-generator' ); ?></th>
								<th style="width: 180px; text-align: right;"><?php esc_html_e( 'Actions', 'ai-plugin-doc-generator' ); ?></th>
							</tr>
						</thead>
						<tbody id="apdg-history-list">
							<!-- Populated via AJAX -->
						</tbody>
					</table>
				</div>
			</div>

			<!-- TAB 4: SETTINGS -->
			<div id="tab-settings" class="apdg-tab-pane">
				<div class="apdg-card settings-card">
					<h2><span class="dashicons dashicons-admin-generic"></span> <?php esc_html_e( 'OpenAI Configuration Settings', 'ai-plugin-doc-generator' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Configure your OpenAI API credentials and preferences to generate developer-friendly documentation.', 'ai-plugin-doc-generator' ); ?></p>
					
					<form id="apdg-settings-form" method="post" action="">
						<div class="apdg-form-group">
							<label for="apdg_openai_key"><?php esc_html_e( 'OpenAI API Key', 'ai-plugin-doc-generator' ); ?></label>
							<input type="password" id="apdg_openai_key" name="apdg_openai_key" class="apdg-input" value="<?php echo esc_attr( $api_key ? '••••••••••••••••••••••••' : '' ); ?>" placeholder="sk-proj-..." <?php disabled( defined( 'APDG_OPENAI_API_KEY' ) ); ?> />
							<?php if ( defined( 'APDG_OPENAI_API_KEY' ) ) : ?>
								<p class="description" style="color: var(--apdg-success); font-weight: 500;"><?php esc_html_e( 'API Key defined securely in wp-config.php constant.', 'ai-plugin-doc-generator' ); ?></p>
							<?php else : ?>
								<p class="description"><?php esc_html_e( 'Enter your API key. It is stored securely in the local WordPress options database.', 'ai-plugin-doc-generator' ); ?></p>
							<?php endif; ?>
						</div>

						<div class="apdg-form-group">
							<label for="apdg_model"><?php esc_html_e( 'OpenAI Model Preference', 'ai-plugin-doc-generator' ); ?></label>
							<select id="apdg_model" name="apdg_model" class="apdg-select">
								<option value="gpt-4o-mini" <?php selected( $model, 'gpt-4o-mini' ); ?>><?php esc_html_e( 'GPT-4o-Mini (Recommended - Fast & Budget Friendly)', 'ai-plugin-doc-generator' ); ?></option>
								<option value="gpt-4o" <?php selected( $model, 'gpt-4o' ); ?>><?php esc_html_e( 'GPT-4o (Most detailed, high-quality)', 'ai-plugin-doc-generator' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'GPT-4o-Mini runs significantly faster and is ideal for API generation, while GPT-4o produces slightly richer descriptions.', 'ai-plugin-doc-generator' ); ?></p>
						</div>

						<div class="settings-actions">
							<button type="submit" id="apdg-btn-save-settings" class="apdg-btn apdg-btn-primary">
								<span class="dashicons dashicons-saved"></span> <?php esc_html_e( 'Save Settings', 'ai-plugin-doc-generator' ); ?>
							</button>
							<span id="settings-save-status" class="settings-saved-indicator" style="display:none;">✔️ <?php esc_html_e( 'Saved', 'ai-plugin-doc-generator' ); ?></span>
						</div>
					</form>
				</div>
			</div>
		</div>
	</div>
	<?php
}

/**
 * Setup upload temp folder on activation
 */
register_activation_hook( __FILE__, 'apdg_on_activation' );
function apdg_on_activation() {
	if ( ! file_exists( APDG_UPLOAD_DIR ) ) {
		wp_mkdir_p( APDG_UPLOAD_DIR );
		
		// Secure folder
		$htaccess = "Order Deny,Allow\nDeny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>";
		file_put_contents( APDG_UPLOAD_DIR . '/.htaccess', $htaccess );
		file_put_contents( APDG_UPLOAD_DIR . '/index.php', '<?php // Silence is golden' );
	}
}
