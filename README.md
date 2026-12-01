# PDF Smart Viewer

**Documentation / Documentação**

- [English](#english)
- [Português (Brasil)](#português-brasil)

---

<a id="english"></a>
# English

PDF Smart Viewer is a WordPress plugin that opens PDF documents in a responsive Lightbox with page navigation, thumbnails, zoom, text search, comments, bookmarks, reading history, document outlines, accessibility options, Google Drive integration, and a visual shortcode builder.

This repository contains the current PDF Smart Viewer codebase. PDF text indexing is implemented in `includes/class-psv-indexer.php`.

## Requirements

- WordPress 6.0 or later.
- PHP 7.4 or later.
- A publicly accessible PDF URL for browser-based viewing. Cross-origin PDFs must allow the site's origin through CORS.
- Poppler (`pdftotext` and `pdftoppm`) and Tesseract OCR installed and executable on the server.
- PHP `proc_open` enabled, plus Tesseract traineddata for the configured languages (default `por+eng`).

## AI summary audio

After generating a document summary with the configured OpenAI integration, visitors can either listen to it using their browser's speech synthesis or generate and download an MP3 file. MP3 generation uses OpenAI's `tts-1` text-to-speech API (voice `alloy`) through a nonce-protected WordPress REST endpoint. The API key remains server-side. Audio is returned to the browser for download and is not stored permanently on the WordPress server. The feature requires a valid OpenAI API key with access to text-to-speech; API usage may incur charges. A per-IP one-minute rate limit and a 4,000-character input limit are applied.

## PDF text indexing

PDF text indexing makes the textual contents of PDF attachments in the WordPress Media Library searchable through the site's standard WordPress search.

### Storage model — no custom index table

The indexer reuses the native WordPress attachment record. It does **not** create a dedicated PDF-index database table.

| WordPress field | Purpose |
| --- | --- |
| `wp_posts.ID` | Attachment ID for the PDF in the Media Library. |
| `wp_posts.post_title` | PDF title; participates in WordPress search. |
| `wp_posts.post_content` | Extracted PDF text; participates in WordPress search. |
| `wp_postmeta._psv_pdf_hash` | SHA-256 hash used to detect changes to the PDF file. |
| `wp_postmeta._psv_pdf_indexed_at` | Date and time of the last successful text extraction. |
| `wp_postmeta._psv_pdf_index_status` | Processing state, such as `indexed`, `no_text`, `processing`, `error`, or `missing_extractor`. |
| `wp_postmeta._psv_pdf_page_count` | Optional page-count metadata; it may not be populated by the current implementation. |
| `wp_postmeta._psv_pdf_extractor` | Extraction method (`pdftotext` or `tesseract_ocr`). |
| `wp_postmeta._psv_pdf_index_owned` | Ownership marker indicating that the plugin populated `post_content`. |

The indexer protects existing attachment content. If `post_content` already contains text and is not marked as content managed by this plugin, indexing skips that attachment instead of overwriting its content.

### Automatic and manual indexing

1. Enable **PDF Smart Viewer → PDF text indexing** in the WordPress administration settings.
2. When a PDF attachment is added or edited, the plugin schedules an indexing task through WP-Cron.
3. To process PDFs already in the Media Library, use **Index / Re-index existing PDFs** on the plugin settings page.
4. Manual indexing runs in small AJAX batches to avoid a single long-running request. The administration screen displays totals for indexed files, PDFs without extractable text, errors, and pending files.
5. The SHA-256 hash is checked before extraction. An unchanged PDF that is already indexed is not extracted again.

### Search behavior

When PDF indexing is enabled, the indexer extends the main frontend WordPress search query to include PDF attachments alongside the regular post types. Attachments are restricted to the `application/pdf` MIME type. The PDF title and extracted `post_content` can therefore match visitors' search terms.

This feature indexes **PDF attachments in the WordPress Media Library**. It does not crawl arbitrary PDF URLs elsewhere on the web or files stored outside the WordPress uploads directory.

### Extraction limitations and troubleshooting

- The server administrator must install Poppler and make `pdftotext` available to the PHP process. If it cannot be found or executed, the index status is reported as `missing_extractor`.
- Selectable text is extracted with `pdftotext`; scanned/image-only PDFs use `pdftoppm` to render pages and Tesseract OCR to recognize text (maximum 200 pages per PDF).
- The indexer only processes files whose resolved path is inside the WordPress uploads directory.
- If a PDF is replaced, its SHA-256 hash changes and it can be re-indexed.
- If an attachment already has content not owned by the indexer, that content is preserved and the PDF is skipped.
- The current implementation does not calculate the page count; `_psv_pdf_page_count` is optional metadata and may remain empty.

## Integrations

- Shortcodes: `[pdf_viewer id="123"]`, `[pdf_viewer url="https://example.com/file.pdf"]`, and `[pdf_lightbox url="https://example.com/file.pdf"]`.
- Gutenberg block: **PDF Smart Viewer**.
- Elementor widget: **PDF Smart Viewer**.
- Custom HTML: `<pdf-smart-viewer src="https://example.com/file.pdf"></pdf-smart-viewer>`.
- DIV integration: `<div class="pdf-smart-viewer" data-pdf="https://example.com/file.pdf"></div>`.

See [readme.txt](readme.txt) for additional installation and usage information.

## Code structure

- `pdf-smart-viewer.php`: plugin bootstrap and component initialization.
- `includes/class-psv-core.php`: shortcodes, Gutenberg block, viewer assets, and PDF URL validation.
- `includes/class-psv-indexer.php`: PDF extraction, Tesseract OCR fallback, hash checks, batch processing, metadata, and frontend search integration.
- `includes/class-psv-admin.php`: settings, indexing controls and status, shortcode generator, and comment moderation.
- `includes/class-psv-rest.php`: REST endpoints used by viewer features, including AI text-to-speech MP3 generation.
- `includes/class-psv-elementor.php`: Elementor widget integration.
- `assets/js/viewer.js`: Lightbox interface and PDF interactions.
- `assets/js/block.js`: Gutenberg editor controls.
- `assets/css/viewer.css`: frontend styling.
- `uninstall.php`: uninstall cleanup.

## Privacy and external services

Viewer features may communicate with configured external services such as Google Drive and the PDF.js CDN. Review the plugin settings and your site's privacy policy before enabling external integrations. PDF text indexing extracts local files on the WordPress server and stores the extracted text in the site's WordPress database. That text becomes available to the site's standard search functionality.

## Development and validation

The GitHub Actions workflow in `.github/workflows/quality.yml` runs static PHP and JavaScript syntax checks. These checks do not replace integration tests on a staging WordPress installation.

Before release, test plugin activation, deactivation, uninstall, WP-Cron execution, manual batch indexing, search results, file replacement and re-indexing, permissions, CORS, accessibility, and PDF rendering on a staging site. Also verify that Poppler is installed and executable in the actual PHP hosting environment.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

---

<a id="português-brasil"></a>
# Português (Brasil)

O PDF Smart Viewer é um plugin para WordPress que abre documentos PDF em um Lightbox responsivo, com navegação entre páginas, miniaturas, zoom, pesquisa textual, comentários, favoritos, histórico de leitura, sumário do documento, recursos de acessibilidade, integração com Google Drive e gerador visual de shortcodes.

Este repositório contém atualmente a base de código da versão **1.2.0**. A indexação de textos dos PDFs está implementada em `includes/class-psv-indexer.php`.

## Requisitos

- WordPress 6.0 ou superior.
- PHP 7.4 ou superior.
- URL de PDF publicamente acessível para visualização no navegador. PDFs hospedados em outro domínio precisam permitir a origem do site por meio de CORS.
- **Poppler `pdftotext`** instalado e executável no servidor para extrair os textos que serão indexados.
- A função PHP `proc_open` habilitada para a extração. O servidor também precisa permitir que o indexador localize ou execute o binário `pdftotext`.

## Indexação de textos dos PDFs

A indexação permite que o conteúdo textual dos arquivos PDF anexados à Biblioteca de Mídia do WordPress seja encontrado pela pesquisa padrão do site.

### Modelo de armazenamento — sem tabela de indexação própria

O indexador reutiliza o registro nativo de anexo do WordPress. Ele **não cria uma tabela adicional** no banco de dados para armazenar o índice dos PDFs.

| Campo do WordPress | Finalidade |
| --- | --- |
| `wp_posts.ID` | Identificador do anexo PDF na Biblioteca de Mídia. |
| `wp_posts.post_title` | Título do PDF; participa da pesquisa do WordPress. |
| `wp_posts.post_content` | Texto extraído do PDF; participa da pesquisa do WordPress. |
| `wp_postmeta._psv_pdf_hash` | Hash SHA-256 usado para detectar alterações no arquivo PDF. |
| `wp_postmeta._psv_pdf_indexed_at` | Data e hora da última extração de texto concluída com sucesso. |
| `wp_postmeta._psv_pdf_index_status` | Estado do processamento, como `indexed`, `no_text`, `processing`, `error` ou `missing_extractor`. |
| `wp_postmeta._psv_pdf_page_count` | Metadado opcional com a quantidade de páginas; pode não ser preenchido pela implementação atual. |
| `wp_postmeta._psv_pdf_extractor` | Método de extração utilizado (atualmente `pdftotext`). |
| `wp_postmeta._psv_pdf_index_owned` | Marcador que identifica que o plugin preencheu o campo `post_content`. |

O indexador protege o conteúdo preexistente dos anexos. Se `post_content` já contiver texto e não estiver marcado como conteúdo gerenciado pelo plugin, a indexação será ignorada para esse anexo, evitando sobrescrever informações existentes.

### Indexação automática e manual

1. Ative **PDF Smart Viewer → Indexação de textos dos PDFs** nas configurações administrativas do WordPress.
2. Quando um anexo PDF for adicionado ou editado, o plugin agenda uma tarefa de indexação por meio do WP-Cron.
3. Para processar PDFs que já estão na Biblioteca de Mídia, utilize **Indexar / Reindexar PDFs existentes** na página de configurações do plugin.
4. A indexação manual é executada em pequenos lotes AJAX para evitar uma única requisição demorada. A tela administrativa apresenta os totais de arquivos indexados, PDFs sem texto extraível, erros e arquivos pendentes.
5. Antes de extrair o conteúdo, o plugin verifica o hash SHA-256. Um PDF já indexado e sem alterações não precisa ser extraído novamente.

### Funcionamento da pesquisa

Quando a indexação de PDFs está habilitada, o indexador amplia a consulta principal de pesquisa do WordPress no frontend para incluir anexos PDF junto aos tipos de conteúdo regulares. Os anexos são limitados ao tipo MIME `application/pdf`. Assim, os termos pesquisados podem corresponder ao título do PDF e ao texto extraído armazenado em `post_content`.

Este recurso indexa **anexos PDF presentes na Biblioteca de Mídia do WordPress**. Ele não rastreia URLs de PDFs arbitrárias na internet nem arquivos armazenados fora do diretório de uploads do WordPress.

### Limitações da extração e solução de problemas

- O administrador precisa instalar Poppler (`pdftotext` e `pdftoppm`), Tesseract e os dados de idioma. O padrão é `por+eng`; caminhos absolutos dos executáveis podem ser definidos nas configurações.
- PDFs que contêm texto selecionável podem ser indexados. PDFs digitalizados ou compostos apenas por imagens são processados com OCR Tesseract após renderização pelo Poppler (limite de 200 páginas).
- O indexador processa somente arquivos cujo caminho real esteja dentro do diretório de uploads do WordPress.
- Se um PDF for substituído, seu hash SHA-256 será alterado e o arquivo poderá ser reindexado.
- Se o anexo já possuir conteúdo que não seja de propriedade do indexador, esse conteúdo será preservado e o PDF será ignorado.
- A implementação atual não calcula a quantidade de páginas; o metadado `_psv_pdf_page_count` é opcional e pode permanecer vazio.

## Integrações

- Shortcodes: `[pdf_viewer id="123"]`, `[pdf_viewer url="https://example.com/file.pdf"]` e `[pdf_lightbox url="https://example.com/file.pdf"]`.
- Bloco Gutenberg: **PDF Smart Viewer**.
- Widget Elementor: **PDF Smart Viewer**.
- HTML personalizado: `<pdf-smart-viewer src="https://example.com/file.pdf"></pdf-smart-viewer>`.
- Integração por DIV: `<div class="pdf-smart-viewer" data-pdf="https://example.com/file.pdf"></div>`.

Consulte o arquivo [readme.txt](readme.txt) para informações adicionais de instalação e utilização.

## Estrutura do código

- `pdf-smart-viewer.php`: inicialização do plugin e dos componentes.
- `includes/class-psv-core.php`: shortcodes, bloco Gutenberg, recursos do visualizador e validação de URLs PDF.
- `includes/class-psv-indexer.php`: extração de PDFs, OCR Tesseract, hashes, lotes, metadados e pesquisa do frontend.
- `includes/class-psv-admin.php`: configurações, controles e status da indexação, gerador de shortcode e moderação de comentários.
- `includes/class-psv-rest.php`: endpoints REST utilizados pelos recursos do visualizador.
- `includes/class-psv-elementor.php`: integração com o widget Elementor.
- `assets/js/viewer.js`: interface do Lightbox e interações com os PDFs.
- `assets/js/block.js`: controles do editor Gutenberg.
- `assets/css/viewer.css`: estilos do frontend.
- `uninstall.php`: rotinas de limpeza durante a desinstalação.

## Resumo em áudio

O assistente de IA pode gerar um resumo textual do PDF. Após a geração, o leitor oferece **Ouvir resumo** e **Parar áudio**, usando a síntese de voz do navegador em `pt-BR`, além de **Baixar resumo em MP3**. A geração do arquivo usa a API OpenAI Text-to-Speech (`tts-1`, voz `alloy`) por uma rota REST protegida por nonce; a chave permanece no servidor. O MP3 é entregue ao navegador para download e não é armazenado permanentemente no WordPress. É necessário configurar uma chave OpenAI com acesso à API de áudio, e o uso pode gerar custos.

## Privacidade e serviços externos

Os recursos do visualizador podem se comunicar com serviços externos configurados, como Google Drive e a CDN do PDF.js. Revise as configurações do plugin e a política de privacidade do site antes de habilitar integrações externas. A indexação de textos dos PDFs extrai arquivos localmente no servidor WordPress e armazena o texto extraído no banco de dados do próprio site. Esse conteúdo passa a estar disponível para a pesquisa padrão do site.

## Desenvolvimento e validação

O workflow do GitHub Actions em `.github/workflows/quality.yml` executa verificações estáticas de sintaxe PHP e JavaScript. Essas verificações não substituem os testes de integração em uma instalação WordPress de homologação.

Antes de publicar uma versão, teste a ativação, desativação e desinstalação do plugin, a execução do WP-Cron, a indexação manual em lotes, os resultados da pesquisa, a substituição e reindexação de arquivos, as permissões, o CORS, a acessibilidade e a renderização de PDFs em um ambiente de homologação. Verifique também se o Poppler está instalado e pode ser executado pelo ambiente PHP real da hospedagem.

## Licença

GPL-2.0-or-later. Consulte o arquivo [LICENSE](LICENSE).
