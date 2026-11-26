# PDF Smart Viewer

A WordPress plugin that opens PDF documents in a responsive Lightbox with page navigation, thumbnails, zoom, text search, comments, bookmarks, reading history, document outlines, accessibility options, Google Drive integration, and a visual shortcode builder.

This repository currently contains the **1.2.0** codebase. The PDF text-indexing feature described below is implemented by `includes/class-psv-indexer.php`.

## Requirements

- WordPress 6.0 or later.
- PHP 7.4 or later.
- A publicly accessible PDF URL for browser-based viewing. Cross-origin PDFs must allow the site's origin through CORS.
- **Poppler `pdftotext`** installed and executable on the web server to extract text for search indexing.
- PHP `proc_open` enabled for extraction. The server must also permit the indexer to locate or use the `pdftotext` executable.

## PDF text indexing

PDF text indexing makes the textual contents of PDFs in the WordPress Media Library searchable through the site's standard WordPress search.

### Storage model — no custom index table

The indexer reuses the native WordPress attachment record. It does **not** create a dedicated PDF-index database table.

| WordPress field | Purpose |
| --- | --- |
| `wp_posts.ID` | Attachment ID for the PDF in the Media Library. |
| `wp_posts.post_title` | PDF title; participates in WordPress search. |
| `wp_posts.post_content` | Extracted text from the PDF; participates in WordPress search. |
| `wp_postmeta._psv_pdf_hash` | SHA-256 hash used to detect changes to the PDF file. |
| `wp_postmeta._psv_pdf_indexed_at` | Date and time of the last successful text extraction. |
| `wp_postmeta._psv_pdf_index_status` | Processing state, such as `indexed`, `no_text`, `processing`, `error`, or `missing_extractor`. |
| `wp_postmeta._psv_pdf_page_count` | Reserved metadata for the page count; it may be absent when the extractor does not provide it. |
| `wp_postmeta._psv_pdf_extractor` | Extraction method (currently `pdftotext`). |
| `wp_postmeta._psv_pdf_index_owned` | Ownership marker indicating that the plugin populated `post_content`. |

The indexer protects existing attachment content: if `post_content` already contains text and is not marked as content managed by this plugin, indexing skips that attachment rather than overwriting its content.

### Automatic and manual indexing

1. Enable **PDF Smart Viewer → PDF text indexing** in the WordPress administration settings.
2. When a PDF attachment is added or edited, the plugin schedules an indexing task through WP-Cron.
3. To process PDFs already in the Media Library, use **Index / Re-index existing PDFs** on the plugin settings page.
4. Manual indexing runs in small AJAX batches to avoid a single long-running request. The administration screen displays totals for indexed files, PDFs without extractable text, errors, and pending files.
5. The SHA-256 hash is checked before extraction. An unchanged PDF that is already indexed is not extracted again.

### Search behavior

When PDF indexing is enabled, the indexer extends the main frontend WordPress search query to include PDF attachments as well as the normal post types. PDF attachments are restricted to the `application/pdf` MIME type. The indexed PDF title and extracted `post_content` can therefore match the visitor's search terms.

This feature indexes **PDF attachments in the WordPress Media Library**. It does not crawl arbitrary PDF URLs elsewhere on the web or files stored outside the WordPress uploads directory.

### Extraction limitations and troubleshooting

- The server administrator must install Poppler and make `pdftotext` available to the PHP process. If it cannot be found or executed, the index status is reported as `missing_extractor`.
- PDFs containing selectable text can be indexed. Image-only/scanned PDFs generally produce no extracted text; OCR is **not** included.
- The indexer only processes files whose resolved path is inside the WordPress uploads directory.
- If a PDF is replaced, its SHA-256 hash changes and it can be re-indexed.
- If an attachment already has content not owned by the indexer, that content is preserved and the PDF is skipped.
- The plugin does not calculate a page count in the current implementation; `_psv_pdf_page_count` is optional metadata and may not be populated.

## Integrations

- Shortcodes: `[pdf_viewer id="123"]`, `[pdf_viewer url="https://example.com/file.pdf"]`, and `[pdf_lightbox url="https://example.com/file.pdf"]`.
- Gutenberg block: **PDF Smart Viewer**.
- Elementor widget: **PDF Smart Viewer**.
- Custom HTML: `<pdf-smart-viewer src="https://example.com/file.pdf"></pdf-smart-viewer>`.
- DIV integration: `<div class="pdf-smart-viewer" data-pdf="https://example.com/file.pdf"></div>`.

See [readme.txt](readme.txt) for installation and usage details.

## Code structure

- `pdf-smart-viewer.php`: plugin bootstrap and component initialization.
- `includes/class-psv-core.php`: shortcodes, Gutenberg block, viewer assets, and PDF URL validation.
- `includes/class-psv-indexer.php`: PDF discovery, extraction, hash checks, batch processing, metadata, and frontend search integration.
- `includes/class-psv-admin.php`: settings, indexing controls/status, shortcode generator, and comment moderation.
- `includes/class-psv-rest.php`: REST endpoints used by viewer features.
- `includes/class-psv-elementor.php`: Elementor widget integration.
- `assets/js/viewer.js`: Lightbox interface and PDF interactions.
- `assets/js/block.js`: Gutenberg editor controls.
- `assets/css/viewer.css`: frontend styling.
- `uninstall.php`: uninstall cleanup.

## Privacy and external services

The plugin's viewer features may communicate with configured external services such as Google Drive and the PDF.js CDN. Review the plugin settings and your site's privacy policy before enabling external integrations. PDF text indexing itself extracts local files on the WordPress server and stores extracted text in the site's own WordPress database; that extracted text becomes available to the site's normal search functionality.

## Development and validation

The GitHub Actions workflow in `.github/workflows/quality.yml` runs static PHP and JavaScript syntax checks. These checks do not replace integration tests on a staging WordPress installation.

Before release, test plugin activation, deactivation, uninstall, WP-Cron execution, manual batch indexing, search results, file replacement/re-indexing, permissions, CORS, accessibility, and PDF rendering on a staging site. Also verify that Poppler is installed and executable in the actual PHP hosting environment.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
