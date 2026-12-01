<?php
if (!defined('ABSPATH')) { exit; }

final class PSV_Core {
    private static $instance;

    public static function instance() {
        if (!self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'psv_comments';
    }

    /**
     * Canonical URL representation shared by all PDF entry points and REST validation.
     */
    public static function normalize_url($value) {
        if (!is_scalar($value)) {
            return '';
        }

        $value = trim((string) wp_unslash($value));
        if ($value === '') {
            return '';
        }

        $parts = wp_parse_url($value);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }

        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, array('http', 'https'), true) || isset($parts['user']) || isset($parts['pass'])) {
            return '';
        }

        $host = strtolower($parts['host']);
        if (function_exists('idn_to_ascii') && preg_match('/[^\x20-\x7e]/', $host)) {
            $ascii_host = idn_to_ascii($host, 0, defined('INTL_IDNA_VARIANT_UTS46') ? INTL_IDNA_VARIANT_UTS46 : 0);
            if ($ascii_host) {
                $host = strtolower($ascii_host);
            }
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        if (($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443)) {
            $port = null;
        }

        $path = isset($parts['path']) && $parts['path'] !== '' ? $parts['path'] : '/';
        $url = $scheme . '://' . $host . ($port ? ':' . $port : '') . self::normalize_url_component($path);

        if (isset($parts['query'])) {
            $url .= '?' . self::normalize_url_component($parts['query']);
        }
        if (isset($parts['fragment'])) {
            $url .= '#' . self::normalize_url_component($parts['fragment']);
        }

        return wp_http_validate_url($url) ? $url : '';
    }

    private static function normalize_url_component($value) {
        $encoded = rawurlencode($value);
        $encoded = str_replace(
            array('%2F', '%3A', '%40', '%21', '%24', '%26', '%27', '%28', '%29', '%2A', '%2B', '%2C', '%3B', '%3D'),
            array('/', ':', '@', '!', '$', '&', "'", '(', ')', '*', '+', ',', ';', '='),
            $encoded
        );
        $encoded = preg_replace_callback('/%25([0-9a-f]{2})/i', function ($match) {
            return '%' . strtoupper($match[1]);
        }, $encoded);

        return preg_replace_callback('/%[0-9a-f]{2}/i', function ($match) {
            return strtoupper($match[0]);
        }, $encoded);
    }

    public static function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $table = self::table();
        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
            document_key varchar(64) NOT NULL,
            document_url text NOT NULL,
            page_number int(10) unsigned NOT NULL DEFAULT 1,
            author_name varchar(100) NOT NULL,
            author_email varchar(190) NOT NULL,
            comment_text text NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY document_key (document_key),
            KEY status (status),
            KEY parent_id (parent_id)
        ) {$charset};";
        dbDelta($sql);

        $installed_table = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        if ($installed_table !== $table) {
            throw new RuntimeException('A tabela de comentários do PDF Smart Viewer não foi criada.');
        }
    }

    private function __construct() {
        add_action('wp_enqueue_scripts', array($this, 'register_assets'));
        add_action('wp_enqueue_scripts', array($this, 'maybe_enqueue_assets'), 20);
        add_shortcode('pdf_viewer', array($this, 'shortcode'));
        add_shortcode('pdf_lightbox', array($this, 'button_shortcode'));
        add_shortcode('psv_qrcode', array($this, 'qrcode_shortcode'));
        add_action('init', array($this, 'register_block'));
        add_filter('script_loader_tag', array($this, 'script_tag'), 10, 3);
    }

    public function script_tag($tag, $handle, $src) {
        if ('psv-viewer' === $handle) {
            return '<script src="' . esc_url($src) . '" id="psv-viewer-js" defer></script>';
        }
        return $tag;
    }

    public function register_assets() {
        wp_register_style('psv-viewer', PSV_URL . 'assets/css/viewer.css', array(), PSV_VERSION);
        wp_register_script('psv-pdfjs', 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js', array(), '3.11.174', true);
        wp_register_script('psv-viewer', PSV_URL . 'assets/js/viewer.js', array('psv-pdfjs'), PSV_VERSION, true);

        $options = get_option('psv_settings', array());
        $tts_settings = get_option('psv_tts_settings', array());
        $tts_settings = is_array($tts_settings) ? $tts_settings : array();
        $tts_enabled = !empty($tts_settings['openai_api_key']) || !empty($tts_settings['gemini_api_key']);
        wp_localize_script('psv-viewer', 'PSV_CONFIG', array(
            'restUrl' => esc_url_raw(rest_url('psv/v1/')),
            'nonce' => wp_create_nonce('wp_rest'),
            'googleClientId' => isset($options['google_client_id']) ? sanitize_text_field($options['google_client_id']) : '',
            'aiEnabled' => !empty($options['openai_api_key']),
            'mp3Enabled' => $tts_enabled,
            'autoDetect' => !empty($options['auto_detect']),
            'strings' => array(
                'loading' => __('Carregando PDF…', 'pdf-smart-viewer'),
                'loadError' => __('Não foi possível abrir este PDF. Verifique o endereço e as permissões.', 'pdf-smart-viewer'),
                'Página ' => __('Página ', 'pdf-smart-viewer'),
                "Visualizador PDF" => __("Visualizador PDF", 'pdf-smart-viewer'),
                "Documento PDF" => __("Documento PDF", 'pdf-smart-viewer'),
                "Página anterior" => __("Página anterior", 'pdf-smart-viewer'),
                "Próxima página" => __("Próxima página", 'pdf-smart-viewer'),
                "Diminuir zoom" => __("Diminuir zoom", 'pdf-smart-viewer'),
                "Aumentar zoom" => __("Aumentar zoom", 'pdf-smart-viewer'),
                "Ajustar" => __("Ajustar", 'pdf-smart-viewer'),
                "Sumário" => __("Sumário", 'pdf-smart-viewer'),
                "Buscar" => __("Buscar", 'pdf-smart-viewer'),
                "Comentários" => __("Comentários", 'pdf-smart-viewer'),
                "Favoritar" => __("Favoritar", 'pdf-smart-viewer'),
                "Anotação" => __("Anotação", 'pdf-smart-viewer'),
                "Compartilhar página" => __("Compartilhar página", 'pdf-smart-viewer'),
                "Abrir PDF" => __("Abrir PDF", 'pdf-smart-viewer'),
                "Baixar" => __("Baixar", 'pdf-smart-viewer'),
                "Exportar DOCX" => __("Exportar DOCX", 'pdf-smart-viewer'),
                "Modo escuro" => __("Modo escuro", 'pdf-smart-viewer'),
                "Contraste" => __("Contraste", 'pdf-smart-viewer'),
                "Modo de leitura" => __("Modo de leitura", 'pdf-smart-viewer'),
                "Resumir com IA" => __("Resumir com IA", 'pdf-smart-viewer'),
                "Perguntar à IA" => __("Perguntar à IA", 'pdf-smart-viewer'),
                "Explicar termo" => __("Explicar termo", 'pdf-smart-viewer'),
                "Tela cheia" => __("Tela cheia", 'pdf-smart-viewer'),
                "Fechar" => __("Fechar", 'pdf-smart-viewer'),
                "Pesquisar no PDF" => __("Pesquisar no PDF", 'pdf-smart-viewer'),
                "Próxima ocorrência" => __("Próxima ocorrência", 'pdf-smart-viewer'),
                "Páginas" => __("Páginas", 'pdf-smart-viewer'),
                "Sumário do documento" => __("Sumário do documento", 'pdf-smart-viewer'),
                "Verificando marcadores…" => __("Verificando marcadores…", 'pdf-smart-viewer'),
                "Favoritos pessoais" => __("Favoritos pessoais", 'pdf-smart-viewer'),
                "Carregando PDF…" => __("Carregando PDF…", 'pdf-smart-viewer'),
                "Anterior" => __("Anterior", 'pdf-smart-viewer'),
                "Próxima" => __("Próxima", 'pdf-smart-viewer'),
                "Respondendo a" => __("Respondendo a", 'pdf-smart-viewer'),
                "Cancelar" => __("Cancelar", 'pdf-smart-viewer'),
                "Nome" => __("Nome", 'pdf-smart-viewer'),
                "E-mail" => __("E-mail", 'pdf-smart-viewer'),
                "Comentário" => __("Comentário", 'pdf-smart-viewer'),
                "Enviar comentário" => __("Enviar comentário", 'pdf-smart-viewer'),
                "Comentários e respostas aparecem após moderação. Seu e-mail não será publicado." => __("Comentários e respostas aparecem após moderação. Seu e-mail não será publicado.", 'pdf-smart-viewer'),
                "Assistente de IA" => __("Assistente de IA", 'pdf-smart-viewer'),
                "Assistente do documento" => __("Assistente do documento", 'pdf-smart-viewer'),
                "Fechar assistente" => __("Fechar assistente", 'pdf-smart-viewer'),
                "Pergunta ou termo para explicar" => __("Pergunta ou termo para explicar", 'pdf-smart-viewer'),
                "Enviar pergunta" => __("Enviar pergunta", 'pdf-smart-viewer'),
                "O texto do PDF será enviado ao serviço de IA configurado pelo administrador para gerar a resposta." => __("O texto do PDF será enviado ao serviço de IA configurado pelo administrador para gerar a resposta.", 'pdf-smart-viewer'),
                "Ouvir resumo" => __("Ouvir resumo", 'pdf-smart-viewer'),
                "Parar áudio" => __("Parar áudio", 'pdf-smart-viewer'),
                "Baixar resumo em MP3" => __("Baixar resumo em MP3", 'pdf-smart-viewer'),
                "QR Code do documento" => __("QR Code do documento", 'pdf-smart-viewer'),
                "QR Code para acessar este documento" => __("QR Code para acessar este documento", 'pdf-smart-viewer'),
                "Fechar QR Code" => __("Fechar QR Code", 'pdf-smart-viewer'),
                "QR Code de acesso ao documento" => __("QR Code de acesso ao documento", 'pdf-smart-viewer'),
                "O QR Code é gerado por um serviço externo. O endereço do documento será enviado a esse serviço." => __("O QR Code é gerado por um serviço externo. O endereço do documento será enviado a esse serviço.", 'pdf-smart-viewer'),
                "Abrir imagem do QR Code para salvar" => __("Abrir imagem do QR Code para salvar", 'pdf-smart-viewer'),
                "Anotação particular desta página" => __("Anotação particular desta página", 'pdf-smart-viewer'),
                "Salvar anotação" => __("Salvar anotação", 'pdf-smart-viewer'),
                "Protocolo de PDF inválido." => __("Protocolo de PDF inválido.", 'pdf-smart-viewer'),
                "Preparando documento…" => __("Preparando documento…", 'pdf-smart-viewer'),
                "Não foi possível preparar o endereço do PDF." => __("Não foi possível preparar o endereço do PDF.", 'pdf-smart-viewer'),
                "PDF.js não foi carregado." => __("PDF.js não foi carregado.", 'pdf-smart-viewer'),
                "Erro ao abrir PDF." => __("Erro ao abrir PDF.", 'pdf-smart-viewer'),
                "Erro ao renderizar página." => __("Erro ao renderizar página.", 'pdf-smart-viewer'),
                "Anotação salva neste navegador." => __("Anotação salva neste navegador.", 'pdf-smart-viewer'),
                "Carregando comentários…" => __("Carregando comentários…", 'pdf-smart-viewer'),
                "O WordPress retornou uma resposta inesperada ao carregar os comentários." => __("O WordPress retornou uma resposta inesperada ao carregar os comentários.", 'pdf-smart-viewer'),
                "Nenhum comentário publicado nesta página." => __("Nenhum comentário publicado nesta página.", 'pdf-smart-viewer'),
                "O WordPress retornou uma resposta inválida. Verifique a API REST." => __("O WordPress retornou uma resposta inválida. Verifique a API REST.", 'pdf-smart-viewer'),
                "Não foi possível renovar o código de segurança. Verifique sua conexão e tente novamente." => __("Não foi possível renovar o código de segurança. Verifique sua conexão e tente novamente.", 'pdf-smart-viewer'),
                "Abra um documento antes de enviar comentários." => __("Abra um documento antes de enviar comentários.", 'pdf-smart-viewer'),
                "Comentário enviado para moderação." => __("Comentário enviado para moderação.", 'pdf-smart-viewer'),
                "Pesquisando…" => __("Pesquisando…", 'pdf-smart-viewer'),
                "Ocorrência encontrada na página " => __("Ocorrência encontrada na página ", 'pdf-smart-viewer'),
                "Não há outras ocorrências. A busca será reiniciada na próxima tentativa." => __("Não há outras ocorrências. A busca será reiniciada na próxima tentativa.", 'pdf-smart-viewer'),
                "Abra um PDF antes de exportar." => __("Abra um PDF antes de exportar.", 'pdf-smart-viewer'),
                "Preparando DOCX…" => __("Preparando DOCX…", 'pdf-smart-viewer'),
                "A exportação foi interrompida porque o documento foi fechado." => __("A exportação foi interrompida porque o documento foi fechado.", 'pdf-smart-viewer'),
                "Não foi possível exportar o PDF para DOCX." => __("Não foi possível exportar o PDF para DOCX.", 'pdf-smart-viewer'),
                "Este PDF não possui marcadores internos." => __("Este PDF não possui marcadores internos.", 'pdf-smart-viewer'),
                "Seção sem título" => __("Seção sem título", 'pdf-smart-viewer'),
                "Não foi possível abrir este marcador." => __("Não foi possível abrir este marcador.", 'pdf-smart-viewer'),
                "Não foi possível carregar o sumário deste PDF." => __("Não foi possível carregar o sumário deste PDF.", 'pdf-smart-viewer'),
                "Nenhum PDF está aberto." => __("Nenhum PDF está aberto.", 'pdf-smart-viewer'),
                "Não foi possível extrair texto. PDFs digitalizados podem precisar de OCR." => __("Não foi possível extrair texto. PDFs digitalizados podem precisar de OCR.", 'pdf-smart-viewer'),
                "Lendo o documento e preparando a resposta…" => __("Lendo o documento e preparando a resposta…", 'pdf-smart-viewer'),
                "O código de segurança foi atualizado. Clique novamente para repetir a solicitação." => __("O código de segurança foi atualizado. Clique novamente para repetir a solicitação.", 'pdf-smart-viewer'),
                "Download de MP3 desativado. O administrador precisa configurar uma chave OpenAI TTS ou Gemini TTS." => __("Download de MP3 desativado. O administrador precisa configurar uma chave OpenAI TTS ou Gemini TTS.", 'pdf-smart-viewer'),
                "Gere primeiro o resumo do documento." => __("Gere primeiro o resumo do documento.", 'pdf-smart-viewer'),
                "Gerando arquivo MP3…" => __("Gerando arquivo MP3…", 'pdf-smart-viewer'),
                "MP3 gerado. O download foi iniciado." => __("MP3 gerado. O download foi iniciado.", 'pdf-smart-viewer'),
                "Não foi possível reproduzir o resumo neste navegador." => __("Não foi possível reproduzir o resumo neste navegador.", 'pdf-smart-viewer'),
                "Reproduzindo resumo em áudio…" => __("Reproduzindo resumo em áudio…", 'pdf-smart-viewer'),
                "Reprodução concluída." => __("Reprodução concluída.", 'pdf-smart-viewer'),
                "O navegador não conseguiu reproduzir o áudio." => __("O navegador não conseguiu reproduzir o áudio.", 'pdf-smart-viewer'),
                "Não foi possível carregar a autenticação do Google." => __("Não foi possível carregar a autenticação do Google.", 'pdf-smart-viewer'),
                "Configure o Client ID do Google no painel." => __("Configure o Client ID do Google no painel.", 'pdf-smart-viewer'),
                "O serviço de autenticação do Google não está disponível." => __("O serviço de autenticação do Google não está disponível.", 'pdf-smart-viewer'),
                "Autorização Google não concluída." => __("Autorização Google não concluída.", 'pdf-smart-viewer'),
                "PDF indisponível ou bloqueado por CORS." => __("PDF indisponível ou bloqueado por CORS.", 'pdf-smart-viewer'),
                "Falha ao enviar." => __("Falha ao enviar.", 'pdf-smart-viewer'),
                "Documento salvo no Google Drive." => __("Documento salvo no Google Drive.", 'pdf-smart-viewer'),
                "Não foi possível iniciar a integração com o Google Drive." => __("Não foi possível iniciar a integração com o Google Drive.", 'pdf-smart-viewer'),
                "Link da página copiado." => __("Link da página copiado.", 'pdf-smart-viewer'),
                "Digite sua pergunta sobre o documento…" => __("Digite sua pergunta sobre o documento…", 'pdf-smart-viewer'),
            ),
        ));
    }

    /**
     * Enqueue frontend assets only when the current queried page uses the viewer.
     * Auto-detection is also limited to content that contains a PDF link.
     */
    public function maybe_enqueue_assets() {
        if (is_admin() || !is_singular()) {
            return;
        }

        $post_id = get_queried_object_id();
        if (!$post_id) {
            return;
        }

        $post = get_post($post_id);
        if (!$post) {
            return;
        }

        $content = (string) $post->post_content;
        $uses_viewer = has_shortcode($content, 'pdf_viewer') || has_shortcode($content, 'pdf_lightbox');
        if (!$uses_viewer) {
            $uses_viewer = false !== strpos($content, '<pdf-smart-viewer') ||
                false !== strpos($content, 'class="pdf-smart-viewer"') ||
                false !== strpos($content, "class='pdf-smart-viewer'");
        }

        if (!$uses_viewer && function_exists('has_block')) {
            $uses_viewer = has_block('pdf-smart-viewer/viewer', $post);
        }

        if (!$uses_viewer && !empty(get_post_meta($post_id, '_elementor_data', true))) {
            $elementor_data = (string) get_post_meta($post_id, '_elementor_data', true);
            $uses_viewer = false !== strpos($elementor_data, 'psv_pdf_viewer');
        }

        $options = get_option('psv_settings', array());
        if (!$uses_viewer && !empty($options['auto_detect'])) {
            $uses_viewer = (bool) preg_match('/\.pdf/i', $content);
        }

        if ($uses_viewer) {
            $this->enqueue();
        }
    }

    private function enqueue() {
        wp_enqueue_style('psv-viewer');
        wp_enqueue_script('psv-pdfjs');
        wp_enqueue_script('psv-viewer');
        $options = get_option('psv_settings', array());
    }

    private function pdf_url($url) {
        return self::normalize_url($url);
    }

    public function shortcode($atts) {
        $atts = shortcode_atts(array(
            'id' => 0,
            'url' => '',
            'title' => __('Visualizar PDF', 'pdf-smart-viewer'),
            'button' => 'yes',
            'comments' => 'yes',
            'download' => 'yes',
            'ai' => 'yes',
            'qrcode' => 'yes',
            'height' => 700,
            'width' => '100%',
        ), (array) $atts, 'pdf_viewer');

        $url = isset($atts['url']) ? $atts['url'] : '';
        $attachment_id = absint($atts['id']);
        if (!$url && $attachment_id) {
            $url = wp_get_attachment_url($attachment_id);
        }

        $url = $this->pdf_url($url);
        if (!$url) {
            return current_user_can('upload_files') ? '<p class="psv-error">' . esc_html__('PDF inválido.', 'pdf-smart-viewer') . '</p>' : '';
        }

        // Fallback for content rendered after wp_enqueue_scripts (e.g. some builders).
        $this->enqueue();
        $key = hash('sha256', $url);
        $title = sanitize_text_field($atts['title']);

        return $this->launcher(
            $url,
            $key,
            $title,
            'yes' === $atts['comments'],
            'yes' === $atts['download'],
            'yes' === $atts['button'],
            'yes' === $atts['ai'],
            'yes' === $atts['qrcode'],
            min(2000, max(300, absint($atts['height']))),
            preg_match('/^(100%|[0-9]{2,4}px)$/', (string) $atts['width']) ? (string) $atts['width'] : '100%'
        );
    }

    private function launcher($url, $key, $title, $comments = true, $download = true, $button = true, $ai = true, $qrcode = true, $height = 700, $width = '100%') {
        ob_start();
        ?>
        <span class="psv-launcher" style="display:inline-block;width:<?php echo esc_attr($width); ?>;max-width:100%"
            data-psv-url="<?php echo esc_url($url); ?>"
            data-psv-key="<?php echo esc_attr($key); ?>"
            data-psv-title="<?php echo esc_attr($title); ?>"
            data-psv-comments="<?php echo $comments ? '1' : '0'; ?>"
            data-psv-download="<?php echo $download ? '1' : '0'; ?>"
            data-psv-ai="<?php echo $ai ? '1' : '0'; ?>"
            data-psv-qrcode="<?php echo $qrcode ? '1' : '0'; ?>"
            data-psv-height="<?php echo esc_attr(min(2000, max(300, absint($height)))); ?>">
            <?php if ($button) : ?>
                <button type="button" class="psv-open"><?php echo esc_html($title); ?></button>
            <?php else : ?>
                <a href="<?php echo esc_url($url); ?>" class="psv-open-link"><?php echo esc_html($title); ?></a>
            <?php endif; ?>
        </span>
        <?php
        return ob_get_clean();
    }

    /** Render a QR image for a public PDF attachment. */
    public function qrcode_shortcode($atts) {
        $atts = shortcode_atts(array('id' => 0, 'size' => 240, 'align' => 'center', 'alt' => __('QR Code do documento', 'pdf-smart-viewer')), (array) $atts, 'psv_qrcode');
        $id = absint($atts['id']);
        $url = $id ? wp_get_attachment_url($id) : '';
        if (!$url || get_post_mime_type($id) !== 'application/pdf') { return ''; }
        $size = min(1000, max(100, absint($atts['size'])));
        $qr_url = add_query_arg(array('size' => $size . 'x' . $size, 'data' => $url, 'format' => 'png', 'margin' => 10), 'https://api.qrserver.com/v1/create-qr-code/');
        $align = in_array($atts['align'], array('left', 'center', 'right'), true) ? $atts['align'] : 'center';
        return '<div class="psv-qr-code" style="text-align:' . esc_attr($align) . '"><a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer"><img src="' . esc_url($qr_url) . '" width="' . esc_attr($size) . '" height="' . esc_attr($size) . '" alt="' . esc_attr(sanitize_text_field($atts['alt'])) . '" loading="lazy" decoding="async"></a></div>';
    }

    public function button_shortcode($atts) {
        $atts = shortcode_atts(array(
            'url' => '',
            'text' => 'Visualizar PDF',
            'comments' => 'yes',
            'ai' => 'yes',
            'qrcode' => 'yes',
        ), (array) $atts, 'pdf_lightbox');

        return $this->shortcode(array(
            'url' => $atts['url'],
            'title' => sanitize_text_field($atts['text']),
            'comments' => 'yes' === $atts['comments'] ? 'yes' : 'no',
            'button' => 'yes',
            'ai' => 'yes' === $atts['ai'] ? 'yes' : 'no',
            'qrcode' => 'yes' === $atts['qrcode'] ? 'yes' : 'no',
        ));
    }

    public function register_block() {
        if (!function_exists('register_block_type')) {
            return;
        }

        wp_register_script(
            'psv-block',
            PSV_URL . 'assets/js/block.js',
            array('wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n'),
            PSV_VERSION,
            true
        );

        register_block_type('pdf-smart-viewer/viewer', array(
            'api_version' => 2,
            'editor_script' => 'psv-block',
            'render_callback' => function ($attributes) {
                $attributes = is_array($attributes) ? $attributes : array();
                $attributes['id'] = isset($attributes['id']) ? absint($attributes['id']) : 0;
                $attributes['url'] = isset($attributes['url']) ? PSV_Core::normalize_url($attributes['url']) : '';
                $attributes['title'] = isset($attributes['title']) ? sanitize_text_field($attributes['title']) : __('Visualizar PDF', 'pdf-smart-viewer');
                $attributes['button'] = isset($attributes['button']) && 'no' === $attributes['button'] ? 'no' : 'yes';
                foreach (array('comments', 'download', 'ai', 'qrcode') as $feature) {
                    $attributes[$feature] = isset($attributes[$feature]) && 'no' === $attributes[$feature] ? 'no' : 'yes';
                }
                $attributes['height'] = isset($attributes['height']) ? absint($attributes['height']) : 700;
                $attributes['width'] = isset($attributes['width']) ? sanitize_text_field($attributes['width']) : '100%';
                return PSV_Core::instance()->shortcode($attributes);
            },
            'attributes' => array(
                'id' => array('type' => 'integer', 'default' => 0),
                'url' => array('type' => 'string', 'default' => ''),
                'title' => array('type' => 'string', 'default' => 'Visualizar PDF'),
                'button' => array('type' => 'string', 'default' => 'yes'),
                'comments' => array('type' => 'string', 'default' => 'yes'),
                'download' => array('type' => 'string', 'default' => 'yes'),
                'ai' => array('type' => 'string', 'default' => 'yes'),
                'qrcode' => array('type' => 'string', 'default' => 'yes'),
                'height' => array('type' => 'number', 'default' => 700),
                'width' => array('type' => 'string', 'default' => '100%'),
            ),
        ));
    }
}
