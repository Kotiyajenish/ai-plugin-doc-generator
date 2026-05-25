jQuery(document).ready(function($) {
	// Active state variables
	let currentScanSession = '';
	let currentScanManifest = null;
	let compiledMarkdown = '';
	let activeSavedPostId = null;

	// Load History on Page Init
	loadDocumentationHistory();

	// 1. TAB ROUTING & SWITCHING
	$('.apdg-tabs .nav-tab').on('click', function(e) {
		e.preventDefault();
		const targetTab = $(this).attr('href');
		
		// Manage active navigation classes
		$('.apdg-tabs .nav-tab').removeClass('nav-tab-active');
		$(this).addClass('nav-tab-active');
		
		// Manage active tab panel views
		$('.apdg-tab-content .apdg-tab-pane').removeClass('active');
		$(targetTab).addClass('active');
	});

	// 2. TOGGLE CODEBASE SOURCE PANELS
	$('input[name="codebase_source"]').on('change', function() {
		const source = $(this).val();
		$('.source-panel').hide();
		if ('installed' === source) {
			$('#source-installed-section').show();
		} else {
			$('#source-upload-section').show();
		}
	});

	// 3. FILE ZIP UPLOAD - WP MEDIA UPLOADER INTEGRATION
	$('.apdg-upload-drag-drop').on('click', function(e) {
		if (e.target.type === 'file') return; // Let default input click handle it if file field clicked directly
		$('#apdg_zip_file').click();
	});

	// Handle Drag Over
	$('.apdg-upload-drag-drop').on('dragover', function(e) {
		e.preventDefault();
		$(this).addClass('dragover');
	});

	$('.apdg-upload-drag-drop').on('dragleave', function(e) {
		e.preventDefault();
		$(this).removeClass('dragover');
	});

	$('.apdg-upload-drag-drop').on('drop', function(e) {
		e.preventDefault();
		$(this).removeClass('dragover');
		
		const files = e.originalEvent.dataTransfer.files;
		if (files.length > 0 && files[0].name.endsWith('.zip')) {
			uploadZipFile(files[0]);
		} else {
			alert('Please select a valid WordPress plugin/theme ZIP file.');
		}
	});

	// Handle File Input Selection
	$('#apdg_zip_file').on('change', function() {
		const file = this.files[0];
		if (file && file.name.endsWith('.zip')) {
			uploadZipFile(file);
		} else if (file) {
			alert('Please select a valid WordPress plugin/theme ZIP file.');
		}
	});

	// Perform ZIP File Upload via AJAX
	let uploadedZipAttachmentId = 0;
	function uploadZipFile(file) {
		const formData = new FormData();
		formData.append('action', 'apdg_upload_zip');
		formData.append('security', apdg_vars.nonce);
		formData.append('async-upload', file);

		const uploadZone = $('.apdg-upload-drag-drop');
		const filenameEl = uploadZone.find('.upload-filename');

		uploadZone.find('p').text('Uploading ZIP archive...');
		uploadZone.find('span.dashicons').addClass('apdg-spinner-glow');

		$.ajax({
			url: apdg_vars.ajax_url,
			type: 'POST',
			data: formData,
			contentType: false,
			processData: false,
			success: function(response) {
				uploadZone.find('span.dashicons').removeClass('apdg-spinner-glow');
				if (response.success) {
					uploadedZipAttachmentId = response.data.attachment_id;
					filenameEl.text('✔️ ' + file.name).show();
					uploadZone.find('p').text('Upload complete! Ready to scan.');
				} else {
					filenameEl.hide();
					uploadZone.find('p').text('Upload failed.');
					alert(response.data.message || 'Upload error occurred.');
				}
			},
			error: function() {
				uploadZone.find('span.dashicons').removeClass('apdg-spinner-glow');
				filenameEl.hide();
				uploadZone.find('p').text('Upload failed.');
				alert('Server network error during upload.');
			}
		});
	}

	// 4. ACCORDION UI TOGGLE
	$(document).on('click', '.accordion-title', function() {
		const parent = $(this).parent('.manifest-accordion-item');
		parent.toggleClass('open');
	});

	// 5. SCAN CODEBASE
	$('#apdg-btn-scan-start').on('click', function() {
		const source = $('input[name="codebase_source"]:checked').val();
		const data = {
			action: 'apdg_scan_codebase',
			security: apdg_vars.nonce,
			source: source
		};

		if ('installed' === source) {
			data.item = $('#installed_item').val();
		} else {
			if (!uploadedZipAttachmentId) {
				alert('Please upload a ZIP file first.');
				return;
			}
			data.zip_id = uploadedZipAttachmentId;
		}

		// Reset views
		$('#apdg-intro-card').hide();
		$('#apdg-manifest-card').hide();
		$('#apdg-status-box').show();
		updateProgressBar(0, 'scanning', apdg_vars.strings.scanning);

		$.post(apdg_vars.ajax_url, data, function(response) {
			if (response.success) {
				currentScanSession = response.data.session_id;
				currentScanManifest = response.data.manifest;
				
				updateProgressBar(100, 'scan_complete', apdg_vars.strings.scan_complete);
				setTimeout(function() {
					$('#apdg-status-box').hide();
					renderManifestUI(response.data.manifest);
				}, 600);
			} else {
				updateProgressBar(0, 'scan_failed', apdg_vars.strings.scan_failed);
				alert(response.data.message || 'Scanning process failed.');
			}
		}).fail(function() {
			updateProgressBar(0, 'scan_failed', apdg_vars.strings.scan_failed);
			alert('Network error connecting to scanning API.');
		});
	});

	// Render Manifest UI metrics and lists
	function renderManifestUI(manifest) {
		$('#metric-files').text(manifest.stats.php_files);
		$('#metric-classes').text(manifest.classes.length);
		$('#metric-functions').text(manifest.functions.length);
		
		// Filter hooks/filters vs actions
		$('#metric-hooks').text(manifest.hooks.length);
		$('#metric-shortcodes').text(manifest.shortcodes.length);

		// 1. Files List
		let filesHtml = '<ul class="manifest-list">';
		manifest.files.forEach(f => {
			filesHtml += `<li>📄 <code>${f}</code></li>`;
		});
		filesHtml += '</ul>';
		$('#accordion-files-list').html(filesHtml);

		// 2. Classes List
		let classesHtml = '<ul class="manifest-list">';
		if (manifest.classes.length > 0) {
			manifest.classes.forEach(c => {
				classesHtml += `<li>📦 <strong>${c.name}</strong> - <small>(${c.file})</small><br/><span class="doc-comment">${c.doc || 'No comments'}</span></li>`;
			});
		} else {
			classesHtml += '<li>No classes found.</li>';
		}
		classesHtml += '</ul>';
		$('#accordion-classes-list').html(classesHtml);

		// 3. Functions List
		let functionsHtml = '<ul class="manifest-list">';
		if (manifest.functions.length > 0) {
			manifest.functions.forEach(f => {
				const args = f.params.join(', ');
				functionsHtml += `<li>⚙️ <strong>${f.name}( ${args} )</strong> - <small>(${f.file})</small><br/><span class="doc-comment">${f.doc || 'No comments'}</span></li>`;
			});
		} else {
			functionsHtml += '<li>No standalone functions found.</li>';
		}
		functionsHtml += '</ul>';
		$('#accordion-functions-list').html(functionsHtml);

		// 4. Hooks List
		let hooksHtml = '<ul class="manifest-list">';
		if (manifest.hooks.length > 0) {
			manifest.hooks.forEach(h => {
				let icon = '⚓';
				let desc = '';
				if (h.type === 'action_registered') {
					icon = '⚡';
					desc = `hooks <strong>${h.callback}</strong> to action <strong>${h.hook}</strong>`;
				} else if (h.type === 'filter_registered') {
					icon = '🔍';
					desc = `hooks <strong>${h.callback}</strong> to filter <strong>${h.hook}</strong>`;
				} else if (h.type === 'action_triggered') {
					icon = '🔥';
					desc = `fires custom action <strong>${h.hook}</strong>`;
				} else if (h.type === 'filter_triggered') {
					icon = '🔮';
					desc = `applies filter <strong>${h.hook}</strong>`;
				}
				hooksHtml += `<li>${icon} ${desc} - <small>(${h.file})</small></li>`;
			});
		} else {
			hooksHtml += '<li>No hooks or filters found.</li>';
		}
		hooksHtml += '</ul>';
		$('#accordion-hooks-list').html(hooksHtml);

		// 5. Shortcodes List
		let shortcodesHtml = '<ul class="manifest-list">';
		if (manifest.shortcodes.length > 0) {
			manifest.shortcodes.forEach(s => {
				shortcodesHtml += `<li>🔌 Shortcode: <code>[${s.tag}]</code> calls callback <strong>${s.callback}</strong> - <small>(${s.file})</small></li>`;
			});
		} else {
			shortcodesHtml += '<li>No shortcodes found.</li>';
		}
		shortcodesHtml += '</ul>';
		$('#accordion-shortcodes-list').html(shortcodesHtml);

		// Show card
		$('#apdg-manifest-card').fadeIn();
	}

	// Helper to update progress UI
	function updateProgressBar(percent, state, message) {
		const bar = $('#apdg-status-box');
		bar.find('.apdg-progress-fill').css('width', percent + '%');
		bar.find('#status-title').text(state.replace('_', ' ').toUpperCase());
		bar.find('#status-message').text(message);
	}

	// 6. GENERATE DOCUMENTATION (Sequential Section requests)
	$('#apdg-btn-generate-start').on('click', function() {
		let generationMode = 'openai';
		if (!apdg_vars.has_api_key) {
			const useLocal = confirm('OpenAI API Key is not configured.\n\nWould you like to generate the developer documentation offline using local template mode instead?');
			if (!useLocal) {
				$('.apdg-tabs a[href="#tab-settings"]').click();
				return;
			}
			generationMode = 'local';
		}

		// Collect checked sections
		const selectedSections = [];
		$('input[name="sections[]"]:checked').each(function() {
			selectedSections.push($(this).val());
		});

		if (selectedSections.length === 0) {
			alert('Please select at least one documentation section to generate.');
			return;
		}

		executeGeneration(selectedSections, generationMode);
	});

	function executeGeneration(selectedSections, generationMode) {
		$('#apdg-manifest-card').hide();
		$('#apdg-status-box').show();
		
		compiledMarkdown = '';
		activeSavedPostId = null; // reset history saved state

		// Setup multi-step queue
		let currentStepIndex = 0;

		function processNextSection() {
			if (currentStepIndex >= selectedSections.length) {
				// Completed all sections
				updateProgressBar(100, 'complete', apdg_vars.strings.gen_complete);
				setTimeout(function() {
					$('#apdg-status-box').hide();
					
					// Load content into viewer
					$('#current-doc-title').text(currentScanManifest.name + ' Technical Documentation');
					$('#current-doc-meta').text(generationMode === 'local' ? 'Offline Codebase Docs' : 'Session Codebase Docs');
					$('#apdg-markdown-content').val(compiledMarkdown);
					
					// Parse and show HTML
					const renderedHtml = parseMarkdown(compiledMarkdown);
					$('#apdg-viewer-html-pane').html(renderedHtml);
					
					// Switch to Viewer Tab
					$('#tab-viewer-nav').show().click();
				}, 600);
				return;
			}

			const section = selectedSections[currentStepIndex];
			const percentage = Math.round((currentStepIndex / selectedSections.length) * 100);
			const label = section.toUpperCase();

			updateProgressBar(
				percentage, 
				'generating', 
				generationMode === 'local' ? 'Compiling local ' + label + ' guide...' : apdg_vars.strings.generating.replace('{section}', label)
			);

			$.post(apdg_vars.ajax_url, {
				action: 'apdg_generate_section',
				security: apdg_vars.nonce,
				session_id: currentScanSession,
				section: section,
				mode: generationMode
			}, function(response) {
				if (response.success) {
					compiledMarkdown += response.data.markdown + "\n\n---\n\n";
					currentStepIndex++;
					processNextSection(); // loop recursion
				} else {
					updateProgressBar(0, 'error', response.data.message);
					if (generationMode === 'openai') {
						const tryLocal = confirm('OpenAI Generation failed: ' + response.data.message + '\n\nWould you like to generate the technical documentation locally/offline instead (no API key required)?');
						if (tryLocal) {
							executeGeneration(selectedSections, 'local');
						}
					} else {
						alert('Local generation failed: ' + response.data.message);
					}
				}
			}).fail(function() {
				updateProgressBar(0, 'error', 'Server API Timeout/Error.');
				if (generationMode === 'openai') {
					const tryLocal = confirm('OpenAI Generation timed out or failed.\n\nWould you like to generate the technical documentation locally/offline instead?');
					if (tryLocal) {
						executeGeneration(selectedSections, 'local');
					}
				} else {
					alert('Local generation failed.');
				}
			});
		}

		// Begin queue
		processNextSection();
	}

	// 7. MARKDOWN VIEWER PANEL SWITCHES
	$('#apdg-view-mode-html').on('click', function() {
		$('.viewer-toggle-btn').removeClass('active');
		$(this).addClass('active');
		$('#apdg-viewer-md-pane').hide();
		$('#apdg-viewer-html-pane').show();
	});

	$('#apdg-view-mode-md').on('click', function() {
		$('.viewer-toggle-btn').removeClass('active');
		$(this).addClass('active');
		$('#apdg-viewer-html-pane').hide();
		$('#apdg-viewer-md-pane').show();
	});

	// 8. CLIPBOARD COPY
	$('#apdg-btn-copy').on('click', function() {
		const md = $('#apdg-markdown-content').val();
		navigator.clipboard.writeText(md).then(function() {
			alert('Markdown copied to clipboard!');
		}, function() {
			alert('Failed to copy text.');
		});
	});

	// 9. CLIENT SIDE DOWNLOAD MARKDOWN
	$('#apdg-btn-download-md').on('click', function() {
		// If saved to history, we can fetch from server export,
		// otherwise run standard browser Blob download (super convenient)
		if (activeSavedPostId) {
			window.location.href = apdg_vars.ajax_url + '?action=apdg_get_history&apdg_action=export&format=markdown&id=' + activeSavedPostId + '&security=' + apdg_vars.nonce;
		} else {
			const mdContent = $('#apdg-markdown-content').val();
			const blob = new Blob([mdContent], { type: 'text/markdown;charset=utf-8;' });
			const link = document.createElement("a");
			const filename = sanitizeTitle($('#current-doc-title').text()) + '.md';
			
			if (navigator.msSaveBlob) { // IE 10+
				navigator.msSaveBlob(blob, filename);
			} else {
				const url = URL.createObjectURL(blob);
				link.setAttribute("href", url);
				link.setAttribute("download", filename);
				link.style.visibility = 'hidden';
				document.body.appendChild(link);
				link.click();
				document.body.removeChild(link);
			}
		}
	});

	// Clean titles for filenames
	function sanitizeTitle(string) {
		return string.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '');
	}

	// 10. PRINT / SAVE PDF ACTION
	$('#apdg-btn-print-pdf').on('click', function() {
		// Toggle html render mode first so print layout catches it
		$('#apdg-view-mode-html').click();
		setTimeout(function() {
			window.print();
		}, 200);
	});

	// 11. SAVE DOCUMENT TO CPT HISTORY
	$('#apdg-btn-save-doc').on('click', function() {
		const title = $('#current-doc-title').text();
		const md = $('#apdg-markdown-content').val();
		
		if (!md) {
			alert('No documentation available to save.');
			return;
		}

		const btn = $(this);
		btn.text('Saving...').prop('disabled', true);

		$.post(apdg_vars.ajax_url, {
			action: 'apdg_save_doc',
			security: apdg_vars.nonce,
			title: title,
			markdown: md,
			type: currentScanManifest ? currentScanManifest.name : 'Custom'
		}, function(response) {
			btn.html('<span class="dashicons dashicons-backup"></span> Save to History').prop('disabled', false);
			if (response.success) {
				activeSavedPostId = response.data.post_id;
				alert(apdg_vars.strings.saved);
				loadDocumentationHistory(); // Reload table
			} else {
				alert(response.data.message || 'Error saving document.');
			}
		}).fail(function() {
			btn.html('<span class="dashicons dashicons-backup"></span> Save to History').prop('disabled', false);
			alert('Network failure saving document.');
		});
	});

	// 12. SAVE SETTINGS VIA AJAX
	$('#apdg-settings-form').on('submit', function(e) {
		e.preventDefault();
		const btn = $('#apdg-btn-save-settings');
		const indicator = $('#settings-save-status');

		btn.prop('disabled', true);

		$.post(apdg_vars.ajax_url, {
			action: 'apdg_save_settings',
			security: apdg_vars.nonce,
			apdg_openai_key: $('#apdg_openai_key').val(),
			apdg_model: $('#apdg_model').val()
		}, function(response) {
			btn.prop('disabled', false);
			if (response.success) {
				apdg_vars.has_api_key = true;
				indicator.fadeIn();
				setTimeout(function() {
					indicator.fadeOut();
				}, 2000);
			} else {
				alert(response.data.message || 'Error saving settings.');
			}
		}).fail(function() {
			btn.prop('disabled', false);
			alert('Network failure saving settings.');
		});
	});

	// 13. LOAD DOCUMENTATION HISTORY TABLE
	function loadDocumentationHistory() {
		const tbody = $('#apdg-history-list');
		tbody.html('<tr><td colspan="4">Loading saved logs...</td></tr>');

		$.post(apdg_vars.ajax_url, {
			action: 'apdg_get_history',
			security: apdg_vars.nonce
		}, function(response) {
			if (response.success) {
				const history = response.data.history;
				if (history.length === 0) {
					tbody.html('<tr><td colspan="4">No saved documentation found. Run a scan to get started!</td></tr>');
					return;
				}

				let tableRows = '';
				history.forEach(item => {
					tableRows += `
						<tr id="history-row-${item.id}">
							<td class="row-title"><strong>${item.title}</strong></td>
							<td><code>${item.type}</code></td>
							<td>${item.date}</td>
							<td class="apdg-history-actions">
								<button class="history-btn-view" data-id="${item.id}">📄 View</button>
								<button class="history-btn-delete" data-id="${item.id}">🗑️ Delete</button>
							</td>
						</tr>
					`;
				});
				tbody.html(tableRows);
			} else {
				tbody.html('<tr><td colspan="4">Failed to load history.</td></tr>');
			}
		}).fail(function() {
			tbody.html('<tr><td colspan="4">Connection error.</td></tr>');
		});
	}

	// 14. VIEW FROM HISTORY TABLE
	$(document).on('click', '.history-btn-view', function() {
		const docId = $(this).data('id');
		const row = $(this).closest('tr');
		
		row.find('.history-btn-view').text('Loading...');

		$.post(apdg_vars.ajax_url, {
			action: 'apdg_load_doc',
			security: apdg_vars.nonce,
			id: docId
		}, function(response) {
			row.find('.history-btn-view').text('📄 View');
			if (response.success) {
				const doc = response.data;
				compiledMarkdown = doc.markdown;
				activeSavedPostId = doc.id;

				$('#current-doc-title').text(doc.title);
				$('#current-doc-meta').text('Saved ' + doc.date);
				$('#apdg-markdown-content').val(compiledMarkdown);
				
				// Render Markdown
				const renderedHtml = parseMarkdown(compiledMarkdown);
				$('#apdg-viewer-html-pane').html(renderedHtml);

				// Open HTML view mode default
				$('#apdg-view-mode-html').click();

				// Switch to Viewer Tab
				$('#tab-viewer-nav').show().click();
			} else {
				alert(response.data.message || 'Error loading documentation.');
			}
		}).fail(function() {
			row.find('.history-btn-view').text('📄 View');
			alert('Network failure loading document.');
		});
	});

	// 15. DELETE FROM HISTORY TABLE
	$(document).on('click', '.history-btn-delete', function() {
		if (!confirm(apdg_vars.strings.confirm_delete)) {
			return;
		}

		const docId = $(this).data('id');
		const row = $(this).closest('tr');
		
		row.css('opacity', '0.5');

		$.post(apdg_vars.ajax_url, {
			action: 'apdg_delete_doc',
			security: apdg_vars.nonce,
			id: docId
		}, function(response) {
			if (response.success) {
				row.fadeOut(function() {
					row.remove();
					// If table is empty now, show empty row
					if ($('#apdg-history-list tr').length === 0) {
						$('#apdg-history-list').html('<tr><td colspan="4">No saved documentation found. Run a scan to get started!</td></tr>');
					}
				});
			} else {
				row.css('opacity', '1');
				alert(response.data.message || 'Error deleting item.');
			}
		}).fail(function() {
			row.css('opacity', '1');
			alert('Network failure deleting item.');
		});
	});

	// 16. CLIENT-SIDE LIGHTWEIGHT MARKDOWN TO HTML RENDER ENGINE
	function parseMarkdown(md) {
		if (!md) return '';
		
		// Escape simple characters to clean formatting
		let html = md;

		// Codeblocks parser
		html = html.replace(/```(\w*)\n([\s\S]*?)```/g, function(match, lang, code) {
			const escapedCode = code.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
			return `<pre class="language-${lang}"><code>${escapedCode}</code></pre>`;
		});

		// Inline code
		html = html.replace(/`([^`\n]+)`/g, function(match, code) {
			return `<code>${code.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')}</code>`;
		});

		// Headers
		html = html.replace(/^\s*# (.*?)$/gm, '<h1>$1</h1>');
		html = html.replace(/^\s*## (.*?)$/gm, '<h2>$1</h2>');
		html = html.replace(/^\s*### (.*?)$/gm, '<h3>$1</h3>');
		html = html.replace(/^\s*#### (.*?)$/gm, '<h4>$1</h4>');

		// Bold/Italics
		html = html.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
		html = html.replace(/\*([^*]+)\*/g, '<em>$1</em>');
		html = html.replace(/__([^_]+)__/g, '<strong>$1</strong>');
		html = html.replace(/_([^_]+)_/g, '<em>$1</em>');

		// Tables
		const tableRegex = /((?:\|[^\n]+\|\r?\n)+)/g;
		html = html.replace(tableRegex, function(tableBlock) {
			const rows = tableBlock.trim().split('\n');
			if (rows.length < 2) return tableBlock;

			let htmlTable = '<table>';
			let isHead = true;

			for (let i = 0; i < rows.length; i++) {
				const row = rows[i].trim();
				// Skip separator lines like |---|---|
				if (row.match(/^\|?\s*:?-+:?\s*\|/)) {
					continue;
				}

				const cells = row.split('|').map(c => c.trim());
				if (cells[0] === '') cells.shift();
				if (cells[cells.length - 1] === '') cells.pop();

				if (cells.length === 0) continue;

				htmlTable += '<tr>';
				for (let j = 0; j < cells.length; j++) {
					const cellText = cells[j];
					if (isHead) {
						htmlTable += `<th>${cellText}</th>`;
					} else {
						htmlTable += `<td>${cellText}</td>`;
					}
				}
				htmlTable += '</tr>';
				isHead = false; // Next lines are data rows
			}
			htmlTable += '</table>';
			return htmlTable;
		});

		// Blockquotes
		html = html.replace(/^\s*>\s+(.*?)$/gm, '<blockquote>$1</blockquote>');

		// Unordered Lists
		html = html.replace(/^\s*[\-\*]\s+(.*?)$/gm, '<li>$1</li>');
		html = html.replace(/((?:<li>.*?<\/li>\s*)+)/g, '<ul>$1</ul>');
		html = html.replace(/<\/ul>\s*<ul>/g, '');

		// Ordered Lists
		html = html.replace(/^\s*(\d+)\.\s+(.*?)$/gm, '<li class="ol-item" data-num="$1">$2</li>');
		html = html.replace(/((?:<li class="ol-item".*?<\/li>\s*)+)/g, '<ol>$1</ol>');
		html = html.replace(/<\/ol>\s*<ol>/g, '');
		html = html.replace(/class="ol-item" data-num="\d+"/g, '');

		// Paragraph Parser (splits by double line-breaks)
		const lines = html.split(/\n\s*\n/);
		html = lines.map(line => {
			const trimmed = line.trim();
			if (trimmed === '') return '';
			// Skip wrapping if it is a block container tag
			const blockTags = ['<h', '<pre', '<table', '<ul', '<ol', '<blockquote', '<tr', '<li>'];
			const isBlock = blockTags.some(tag => trimmed.startsWith(tag));
			if (isBlock) {
				return trimmed;
			}
			return `<p>${trimmed}</p>`;
		}).join('\n');

		return html;
	}
});
