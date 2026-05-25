=== AI Plugin Documentation Generator ===
Contributors: antigravity
Tags: ai, documentation, openai, generator, developer, shortcodes, hooks, api-reference
Requires at least: 5.6
Tested up to: 6.4
Stable tag: 1.0.0
License: GPLv2 or later

Automatically scan, parse, and generate developer documentation for plugins or themes using OpenAI.

== Description ==

AI Plugin Documentation Generator is a high-productivity tool built specifically for WordPress developers, agency owners, and freelancers. It automatically analyzes local plugin or theme files, extracts critical code structures (classes, functions, DocBlocks, hooks, shortcodes), and leverages OpenAI to construct professional developer-facing markdown documentation.

=== Key Features ===
* **Automatic Code Scan:** Reads PHP namespace, classes, functions, action and filter hooks, and shortcodes.
* **OpenAI API Integration:** Generates technical references (Overview, Architecture, Setup, Hook Lists, and API Guides).
* **Document Viewer:** Real-time markdown parsing with tabs to switch between Rendered HTML and raw Markdown.
* **History Log:** Save generated documents into a custom dashboard database list.
* **Multiple Formats Exporter:** Download as Markdown (`.md`) or Print/Save directly to PDF.
* **Sleek Admin Dashboard:** Features a modern glassmorphic slate-dark dashboard.

== Installation ==

1. Upload the `ai-plugin-doc-generator` folder to the `/wp-content/plugins/` directory, or upload the ZIP file directly via the WordPress Plugins dashboard.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Go to the new menu page **AI Doc Gen** in the admin sidebar.
4. Open the **Settings** tab, input your OpenAI API Key, and save.
5. Head to the **Scan & Generate** tab to choose a plugin/theme and generate documentation!

== Upgrade Notice ==

= 1.0.0 =
* Initial production release.
