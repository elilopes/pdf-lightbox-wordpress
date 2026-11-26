=== PDF Smart Viewer ===
Contributors: pdfsmartviewer
Tags: pdf, lightbox, viewer, google drive, comments
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

PDF Lightbox com sumário por marcadores, acessibilidade, modo de leitura, assistente de IA opcional, QR Code, gerador visual de shortcode, miniaturas, zoom, busca, comentários moderados, anotações, favoritos, histórico e Google Drive.

== Instalação ==
Instale o ZIP em Plugins > Adicionar novo > Enviar plugin e ative.

== Integrações ==
Shortcode: [pdf_viewer id="123"]
Shortcode URL: [pdf_viewer url="https://site.com/arquivo.pdf" title="Abrir PDF"]
Botão: [pdf_lightbox url="https://site.com/arquivo.pdf" text="Visualizar"]
Gutenberg: bloco PDF Smart Viewer.
Elementor: widget PDF Smart Viewer.
PHP: echo do_shortcode('[pdf_viewer id="123"]');

Tag HTML:
<pdf-smart-viewer src="https://site.com/arquivo.pdf" title="Documento" comments="true" download="true"></pdf-smart-viewer>

Elemento DIV:
<div class="pdf-smart-viewer" data-pdf="https://site.com/arquivo.pdf" data-title="Documento"></div>

Detecção automática:
Ative em PDF Smart Viewer > configurações. Links cujo href termina em .pdf serão abertos no Lightbox. Use class="psv-ignore" no link ou em um ancestral para ignorar. Links target="_blank" são ignorados.

== Google Drive ==
Ative Google Drive API no Google Cloud, configure OAuth Client ID Web, adicione a origem HTTPS do site e informe o Client ID no painel. O visitante concede o escopo drive.file e salva na própria conta. Arquivos em outros domínios precisam permitir CORS.

== Comentários ==
Comentários públicos são moderados no painel. O nome é exibido; o e-mail não. Há limitação simples de frequência por IP. Respostas também passam por moderação.

== Recursos ==
Sumário inteligente: identifica marcadores internos (bookmarks/outlines) do PDF e cria navegação hierárquica por capítulos e seções. PDFs sem marcadores exibem uma mensagem informativa.
Acessibilidade: modo escuro, alto contraste, foco visível e atalhos de teclado (setas/PgUp/PgDn para páginas, +/- para zoom, Ctrl/Cmd+F para busca, D para modo escuro, C para contraste, R para modo de leitura, Esc para fechar).
Modo de leitura: oculta painéis e controles secundários para ampliar a área de leitura; o botão de alternância e o botão fechar permanecem disponíveis.
Assistente de IA opcional: resumo, explicação de termos e perguntas sobre o documento. Requer chave OpenAI configurada em PDF Smart Viewer > configurações. O texto extraído no navegador é enviado ao serviço OpenAI; PDFs digitalizados precisam de OCR. Há limite de 24.000 caracteres por solicitação e limitação de uma solicitação por IP a cada minuto.
QR Code opcional: cria código de acesso por meio do serviço externo api.qrserver.com. O endereço do documento é enviado a esse serviço; use somente com documentos cujo compartilhamento por URL seja apropriado.
Gerador visual de shortcode: seleciona PDF da biblioteca de mídia, configura altura, comentários, download, IA e QR Code e gera shortcode copiável.
Miniaturas reais, zoom, navegação, rotação, busca textual, download, impressão, tela cheia, favoritos, marcadores, anotações locais, histórico local, link compartilhável de página, comentários e respostas.

== Limitações e observações ==
Anotações e favoritos são armazenados localmente no navegador, não sincronizados entre dispositivos. As anotações desta versão são notas privadas por página, não marcações visuais sobre o texto do PDF.
A indexação usa pdftotext em PDFs textuais e OCR Tesseract (pdftoppm + Tesseract) em PDFs digitalizados. Requer Poppler, Tesseract, traineddata por+eng (ou idiomas configurados) e PHP proc_open. Limite de 200 páginas por arquivo.
O botão de impressão abre o PDF original em outra aba.
O PDF deve ser acessível ao navegador. URLs externas precisam de CORS para renderização e upload ao Drive.
A biblioteca PDF.js ainda é carregada por CDN. Para publicação no diretório oficial do WordPress, essa dependência precisa ser distribuída localmente, com sua licença e arquivos de atribuição incluídos.
O link compartilhado utiliza os parâmetros ?pdf=URL& page=N na URL atual; a página deve ter o plugin carregado.
Teste OAuth, CORS, cache e compatibilidade no ambiente de homologação antes de produção.

== Privacidade ==
Ao desinstalar o plugin, os dados e configurações próprios do PDF Smart Viewer são removidos do banco de dados. O plugin armazena nome, e-mail, conteúdo do comentário, URL do documento, página, estado de moderação e data no banco de dados do site. O e-mail não é exibido publicamente. Um transient antispam temporário utiliza um hash do endereço IP por até 60 segundos. O plugin disponibiliza as ferramentas de exportação e exclusão de dados pessoais do WordPress.

A integração opcional com Google Drive só carrega o serviço de autenticação quando o visitante escolhe essa função. O Google processa a autenticação e o envio conforme seus próprios termos. O PDF é processado no navegador; documentos hospedados em outro domínio precisam permitir CORS.

== Changelog ==
= 1.5.0 =
* Indexação de PDFs na Biblioteca de Mídia integrada à pesquisa padrão do WordPress.
* OCR Tesseract para PDFs digitalizados, com configuração de idiomas e executáveis.
* Indexação automática e processamento manual em lotes AJAX.
* Sumário hierárquico com navegação por marcadores internos do PDF.
* Modo escuro, alto contraste, atalhos de teclado e modo de leitura.
* Assistente de IA opcional com proxy server-side, chave não exposta ao navegador, limite de conteúdo e rate limiting.
* QR Code opcional para compartilhamento rápido, com aviso sobre serviço externo.
* Gerador visual de shortcode com seleção de PDF na biblioteca de mídia e configuração de recursos e altura.

= 1.3.0 =
* Integração com as ferramentas de exportação e exclusão de dados pessoais do WordPress.
* Inclusão das informações de privacidade e tratamento de dados.
* Respostas limitadas a comentários principais, impedindo encadeamento ilimitado.
* Limite de segurança na resposta da API e tratamento explícito de erros de banco de dados.
* Carregamento dos recursos do painel administrativo somente no wp-admin.
* Detecção de elementos HTML personalizados para carregamento condicional dos recursos.

= 1.2.0 =
* Exportação do texto dos PDFs para DOCX diretamente no Lightbox.
* Respostas dos comentários recolhidas por padrão, com expansão individual.
* Verificações de requisitos, arquivos essenciais e instalação da tabela; falhas de bootstrap e ativação são tratadas sem interromper o WordPress.

= 1.1.0 =
* Detecção automática de links PDF opcional.
* Tag HTML customizada e integração por DIV.
* Gerador de shortcode no painel.
* Miniaturas de páginas renderizadas.
* Favoritos, marcadores, anotações privadas e histórico local.
* Compartilhamento de página específica.
* Respostas e moderação aprovar/rejeitar/excluir.
* Melhorias de interface responsiva.
