<?php
if (!defined('ABSPATH')) {
    exit;
}

class PSV_Admin {
    private static $instance;

    public static function instance() {
        if (!self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct() {
        add_action('admin_menu', array($this, 'menu'));
        add_action('admin_init', array($this, 'settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_media'));
        add_action('admin_post_psv_moderate', array($this, 'moderate'));
        add_filter('wp_privacy_personal_data_exporters', array($this, 'register_privacy_exporter'));
        add_filter('wp_privacy_personal_data_erasers', array($this, 'register_privacy_eraser'));
        add_action('admin_init', array($this, 'add_privacy_policy_content'));
    }

    /**
     * Register the plugin's personal-data exporter with WordPress privacy tools.
     */
    public function register_privacy_exporter($exporters) {
        $exporters['pdf-smart-viewer'] = array(
            'exporter_friendly_name' => __('PDF Smart Viewer comments', 'pdf-smart-viewer'),
            'callback' => array($this, 'export_personal_data'),
        );
        return $exporters;
    }

    /**
     * Export comments associated with the supplied email address in batches.
     */
    public function export_personal_data($email_address, $page = 1) {
        global $wpdb;

        $email_address = sanitize_email($email_address);
        if (!is_email($email_address)) {
            return array('data' => array(), 'done' => true);
        }
        $page = max(1, absint($page));
        $per_page = 50;
        $table = PSV_Core::table();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, document_url, page_number, author_name, author_email, comment_text, status, created_at
                FROM {$table}
                WHERE author_email = %s
                ORDER BY id ASC
                LIMIT %d OFFSET %d",
                $email_address,
                $per_page,
                ($page - 1) * $per_page
            ),
            ARRAY_A
        );

        $data = array();
        foreach ((array) $rows as $row) {
            $data[] = array(
                'group_id' => 'pdf-smart-viewer-comments',
                'group_label' => __('PDF Smart Viewer comments', 'pdf-smart-viewer'),
                'item_id' => 'psv-comment-' . absint($row['id']),
                'data' => array(
                    array('name' => __('Document URL', 'pdf-smart-viewer'), 'value' => $row['document_url']),
                    array('name' => __('Page', 'pdf-smart-viewer'), 'value' => (string) $row['page_number']),
                    array('name' => __('Name', 'pdf-smart-viewer'), 'value' => $row['author_name']),
                    array('name' => __('Email', 'pdf-smart-viewer'), 'value' => $row['author_email']),
                    array('name' => __('Comment', 'pdf-smart-viewer'), 'value' => $row['comment_text']),
                    array('name' => __('Moderation status', 'pdf-smart-viewer'), 'value' => $row['status']),
                    array('name' => __('Date', 'pdf-smart-viewer'), 'value' => $row['created_at']),
                ),
            );
        }

        return array(
            'data' => $data,
            'done' => count($rows) < $per_page,
        );
    }

    /**
     * Register the plugin's personal-data eraser with WordPress privacy tools.
     */
    public function register_privacy_eraser($erasers) {
        $erasers['pdf-smart-viewer'] = array(
            'eraser_friendly_name' => __('PDF Smart Viewer comments', 'pdf-smart-viewer'),
            'callback' => array($this, 'erase_personal_data'),
        );
        return $erasers;
    }

    /**
     * Remove comments belonging to an email address and detach surviving replies.
     */
    public function erase_personal_data($email_address, $page = 1) {
        global $wpdb;

        $email_address = sanitize_email($email_address);
        if (!is_email($email_address)) {
            return array(
                'items_removed' => false,
                'items_retained' => false,
                'messages' => array(),
                'done' => true,
            );
        }
        $table = PSV_Core::table();

        // Delete in small batches. Since each batch is removed, the next call
        // can safely fetch the next first page without skipping rows.
        $ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE author_email = %s ORDER BY id ASC LIMIT 50",
                $email_address
            )
        );

        if (!$ids) {
            return array(
                'items_removed' => false,
                'items_retained' => false,
                'messages' => array(),
                'done' => true,
            );
        }

        $ids = array_map('absint', $ids);
        $id_list = implode(',', $ids);
        $updated = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table} SET parent_id = 0 WHERE parent_id IN ({$id_list}) AND author_email <> %s",
                $email_address
            )
        );
        if (false === $updated) {
            return array(
                'items_removed' => false,
                'items_retained' => true,
                'messages' => array(__('Não foi possível atualizar as respostas vinculadas aos comentários.', 'pdf-smart-viewer')),
                'done' => true,
            );
        }

        $removed = $wpdb->query("DELETE FROM {$table} WHERE id IN ({$id_list})");
        if (false === $removed) {
            return array(
                'items_removed' => false,
                'items_retained' => true,
                'messages' => array(__('Não foi possível excluir todos os comentários deste endereço de e-mail.', 'pdf-smart-viewer')),
                'done' => count($ids) < 50,
            );
        }

        return array(
            'items_removed' => $removed > 0,
            'items_retained' => false,
            'messages' => array(),
            'done' => count($ids) < 50,
        );
    }

    /**
     * Explain the personal data and external services used by this plugin.
     */
    public function add_privacy_policy_content() {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        $content = '<p>' . esc_html__(
            'O PDF Smart Viewer armazena nome, endereço de e-mail, texto do comentário, URL do documento, número da página, situação da moderação e data de envio dos comentários. O e-mail é utilizado para moderação e não é exibido publicamente. Um registro temporário antispam, com duração de um minuto, é gerado a partir do endereço IP do visitante. Os comentários ficam armazenados no banco de dados deste site até que um administrador os exclua ou o responsável pelo site solicite sua remoção.',
            'pdf-smart-viewer'
        ) . '</p>';
        $content .= '<p>' . esc_html__(
            'Se a integração com o Google Drive estiver configurada, o visitante poderá optar por conectar-se ao Google e enviar o PDF selecionado para sua própria conta do Drive. A conexão é iniciada somente pelo visitante e está sujeita às políticas de privacidade do Google. Os arquivos PDF são processados no navegador; arquivos hospedados em outro domínio precisam permitir CORS.',
            'pdf-smart-viewer'
        ) . '</p>';
        $content .= '<p>' . esc_html__(
            'Se o assistente de IA estiver habilitado pelo administrador, o texto extraído do PDF e a pergunta enviada pelo visitante serão encaminhados à API OpenAI para gerar resumo, explicação ou resposta. A utilização depende de uma chave configurada pelo responsável pelo site e está sujeita aos termos e políticas do provedor. Ao solicitar um QR Code, o endereço de compartilhamento do documento é enviado ao serviço externo api.qrserver.com para gerar a imagem.',
            'pdf-smart-viewer'
        ) . '</p>';

        wp_add_privacy_policy_content(
            __('PDF Smart Viewer', 'pdf-smart-viewer'),
            wp_kses_post($content)
        );
    }

    public function menu() {
        add_menu_page(
            __('PDF Smart Viewer', 'pdf-smart-viewer'),
            __('PDF Smart Viewer', 'pdf-smart-viewer'),
            'manage_options',
            'psv-settings',
            array($this, 'page'),
            'dashicons-pdf',
            59
        );

        add_submenu_page(
            'psv-settings',
            __('Comentários', 'pdf-smart-viewer'),
            __('Comentários', 'pdf-smart-viewer'),
            'moderate_comments',
            'psv-comments',
            array($this, 'comments_page')
        );
    }

    public function settings() {
        register_setting(
            'psv_settings_group',
            'psv_settings',
            array('sanitize_callback' => array($this, 'sanitize'))
        );
    }

    public function sanitize($input) {
        $input = is_array($input) ? wp_unslash($input) : array();

        return array(
            'google_client_id' => isset($input['google_client_id']) && is_scalar($input['google_client_id'])
                ? sanitize_text_field((string) $input['google_client_id'])
                : '',
            'auto_detect' => empty($input['auto_detect']) ? 0 : 1,
            'openai_api_key' => !empty($input['openai_api_key']) && is_scalar($input['openai_api_key']) ? sanitize_text_field((string) $input['openai_api_key']) : (get_option('psv_settings', array())['openai_api_key'] ?? ''),
            'ocr_languages' => isset($input['ocr_languages']) ? preg_replace('/[^a-zA-Z0-9_+]/', '', (string) $input['ocr_languages']) : 'por+eng',
            'pdftotext_path' => isset($input['pdftotext_path']) ? sanitize_text_field((string) $input['pdftotext_path']) : '',
            'pdftoppm_path' => isset($input['pdftoppm_path']) ? sanitize_text_field((string) $input['pdftoppm_path']) : '',
            'tesseract_path' => isset($input['tesseract_path']) ? sanitize_text_field((string) $input['tesseract_path']) : '',
        );
    }

    public function enqueue_admin_media($hook) {
        if ('toplevel_page_psv-settings' === $hook) {
            wp_enqueue_media();
        }
    }

    public function page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $options = get_option('psv_settings', array());
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('PDF Smart Viewer', 'pdf-smart-viewer'); ?></h1>

            <form method="post" action="options.php">
                <?php settings_fields('psv_settings_group'); ?>

                <table class="form-table">
                    <tr>
                        <th scope="row"><?php echo esc_html__('Detecção automática', 'pdf-smart-viewer'); ?></th>
                        <td>
                            <label>
                                <input
                                    type="checkbox"
                                    name="psv_settings[auto_detect]"
                                    value="1"
                                    <?php checked(!empty($options['auto_detect'])); ?>
                                >
                                <?php echo esc_html__('Abrir automaticamente no Lightbox links que apontam para arquivos .pdf', 'pdf-smart-viewer'); ?>
                            </label>
                            <p class="description">
                                <?php echo esc_html__('Links com a classe psv-ignore e links com target="_blank" serão ignorados.', 'pdf-smart-viewer'); ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="psv-google-client-id">
                                <?php echo esc_html__('Google OAuth Client ID', 'pdf-smart-viewer'); ?>
                            </label>
                        </th>
                        <td>
                            <input
                                id="psv-google-client-id"
                                class="regular-text"
                                name="psv_settings[google_client_id]"
                                value="<?php echo esc_attr($options['google_client_id'] ?? ''); ?>"
                                placeholder="xxxx.apps.googleusercontent.com"
                            >
                            <p class="description">
                                <?php echo esc_html__('Configure a Google Drive API e as origens JavaScript autorizadas no Google Cloud.', 'pdf-smart-viewer'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="psv-openai-key">Chave da API OpenAI</label></th>
                        <td>
                            <input id="psv-openai-key" class="regular-text" type="password" autocomplete="new-password" name="psv_settings[openai_api_key]" value="" placeholder="<?php echo !empty($options['openai_api_key']) ? esc_attr__('Chave configurada — informe outra para substituir', 'pdf-smart-viewer') : esc_attr__('Opcional', 'pdf-smart-viewer'); ?>">
                            <p class="description">Opcional. A chave é armazenada no servidor e nunca é enviada ao navegador. O uso da API pode gerar custos na sua conta OpenAI. Deixe em branco para manter a chave atual.</p>
                        </td>
                    </tr>
                    <tr><th><?php echo esc_html__('OCR de PDFs digitalizados', 'pdf-smart-viewer'); ?></th><td>
                    <p><?php echo esc_html__('Configure Tesseract + Poppler. O idioma padrão é por+eng.', 'pdf-smart-viewer'); ?></p>
                    <input class="regular-text" name="psv_settings[ocr_languages]" value="<?php echo esc_attr($options['ocr_languages'] ?? 'por+eng'); ?>" aria-label="Idiomas Tesseract">
                    <?php foreach(array('pdftotext','pdftoppm','tesseract') as $bin): ?>
                    <p><label><?php echo esc_html($bin); ?> — <?php echo esc_html__('caminho absoluto opcional', 'pdf-smart-viewer'); ?><br><input class="regular-text" name="psv_settings[<?php echo esc_attr($bin); ?>_path]" value="<?php echo esc_attr($options[$bin.'_path'] ?? ''); ?>"></label></p>
                    <?php endforeach; ?>
                    <p class="description"><?php echo esc_html__('Requer PHP proc_open e traineddata dos idiomas. O OCR limita-se às primeiras 200 páginas por PDF.', 'pdf-smart-viewer'); ?></p>
                    </td></tr>
                </table>

                <?php submit_button(__('Salvar configurações', 'pdf-smart-viewer')); ?>
            </form>

            <hr>

            <h2><?php echo esc_html__('Indexação de PDFs', 'pdf-smart-viewer'); ?></h2>
            <p><?php echo esc_html__('Indexa PDFs existentes em lotes de um arquivo; novos anexos são agendados automaticamente.', 'pdf-smart-viewer'); ?></p>
            <p><button type="button" class="button button-primary" id="psv-index-start"><?php echo esc_html__('Indexar PDFs pendentes', 'pdf-smart-viewer'); ?></button> <span id="psv-index-status" role="status"></span></p>
            <script>(function(){var b=document.getElementById('psv-index-start'),s=document.getElementById('psv-index-status');if(!b)return;b.addEventListener('click',function(){b.disabled=true;function next(){var p=new URLSearchParams({action:'psv_index_batch',nonce:'<?php echo esc_js(wp_create_nonce('psv_index_batch')); ?>'});fetch(ajaxurl,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:p.toString()}).then(function(r){return r.json()}).then(function(r){if(!r.success)throw new Error('Falha ao indexar.');s.textContent='Processados: '+r.data.processed+' | Pendentes: '+r.data.remaining;if(r.data.done||!r.data.processed){b.disabled=false;return;}setTimeout(next,300)}).catch(function(e){s.textContent=e.message;b.disabled=false})}next()})})();</script><hr>
            <h2><?php echo esc_html__('Gerador visual de shortcode', 'pdf-smart-viewer'); ?></h2>
            <p><?php echo esc_html__('Selecione um PDF da biblioteca de mídia e configure os recursos sem escrever código.', 'pdf-smart-viewer'); ?></p>
            <p><button type="button" class="button" id="psv-select-pdf"><?php echo esc_html__('Selecionar PDF da biblioteca', 'pdf-smart-viewer'); ?></button> <span id="psv-selected-pdf" aria-live="polite"></span></p>
            <input type="hidden" id="psv-shortcode-url">
            <table class="form-table"><tbody>
                <tr><th><label for="psv-builder-title">Título do botão</label></th><td><input id="psv-builder-title" class="regular-text" value="Visualizar PDF"></td></tr>
                <tr><th><label for="psv-builder-height">Altura do visualizador</label></th><td><input id="psv-builder-height" type="number" min="300" max="2000" value="700"> px</td></tr>
                <tr><th>Recursos opcionais</th><td>
                    <label><input type="checkbox" id="psv-builder-comments" checked> Comentários</label><br>
                    <label><input type="checkbox" id="psv-builder-download" checked> Download</label><br>
                    <label><input type="checkbox" id="psv-builder-ai" checked> Assistente de IA (requer chave configurada)</label><br>
                    <label><input type="checkbox" id="psv-builder-qr" checked> QR Code</label>
                </td></tr>
            </tbody></table>
            <p><button type="button" class="button button-primary" id="psv-generate"><?php echo esc_html__('Gerar shortcode', 'pdf-smart-viewer'); ?></button></p>
            <input id="psv-shortcode-output" class="large-text code" readonly aria-label="Shortcode gerado">
            <p><button type="button" class="button" id="psv-copy-shortcode"><?php echo esc_html__('Copiar shortcode', 'pdf-smart-viewer'); ?></button></p>

            <h2><?php echo esc_html__('Integrações', 'pdf-smart-viewer'); ?></h2>
            <p><strong><?php echo esc_html__('Shortcode:', 'pdf-smart-viewer'); ?></strong> <code>[pdf_viewer id="123"]</code></p>
            <p><strong>HTML:</strong> <code>&lt;pdf-smart-viewer src="https://site.com/arquivo.pdf" title="Documento"&gt;&lt;/pdf-smart-viewer&gt;</code></p>
            <p><strong><?php echo esc_html__('Div HTML:', 'pdf-smart-viewer'); ?></strong> <code>&lt;div class="pdf-smart-viewer" data-pdf="https://site.com/arquivo.pdf" data-title="Documento"&gt;&lt;/div&gt;</code></p>
            <p><strong>PHP:</strong> <code>echo do_shortcode('[pdf_viewer id="123"]');</code></p>

            <p>
                <?php echo esc_html__('O PDF precisa ser acessível publicamente e, se estiver em outro domínio, permitir CORS para o domínio do site.', 'pdf-smart-viewer'); ?>
            </p>
        </div>

        <script>
        (function () {
            'use strict';
            var selectButton = document.getElementById('psv-select-pdf');
            var urlField = document.getElementById('psv-shortcode-url');
            var output = document.getElementById('psv-shortcode-output');
            var mediaFrame;
            if (selectButton && window.wp && wp.media) {
                selectButton.addEventListener('click', function () {
                    if (!mediaFrame) {
                        mediaFrame = wp.media({ title: 'Selecionar PDF', button: { text: 'Usar este PDF' }, library: { type: 'application/pdf' }, multiple: false });
                        mediaFrame.on('select', function () {
                            var item = mediaFrame.state().get('selection').first().toJSON();
                            if (!item || !item.url || !/\.pdf(?:$|[?#])/i.test(item.url)) {
                                window.alert('Selecione um arquivo PDF válido.');
                                return;
                            }
                            urlField.value = item.url;
                            document.getElementById('psv-selected-pdf').textContent = item.filename || item.url;
                        });
                    }
                    mediaFrame.open();
                });
            }
            var generate = document.getElementById('psv-generate');
            if (generate) generate.addEventListener('click', function () {
                var url = urlField.value.trim();
                if (!url) { window.alert('Selecione um PDF da biblioteca de mídia.'); return; }
                var title = document.getElementById('psv-builder-title').value.trim() || 'Visualizar PDF';
                var height = Math.min(2000, Math.max(300, parseInt(document.getElementById('psv-builder-height').value, 10) || 700));
                var attrs = ['url="' + url.replace(/"/g, '&quot;') + '"', 'title="' + title.replace(/"/g, '&quot;') + '"', 'height="' + height + '"'];
                attrs.push('comments="' + (document.getElementById('psv-builder-comments').checked ? 'yes' : 'no') + '"');
                attrs.push('download="' + (document.getElementById('psv-builder-download').checked ? 'yes' : 'no') + '"');
                attrs.push('ai="' + (document.getElementById('psv-builder-ai').checked ? 'yes' : 'no') + '"');
                attrs.push('qrcode="' + (document.getElementById('psv-builder-qr').checked ? 'yes' : 'no') + '"');
                output.value = '[pdf_viewer ' + attrs.join(' ') + ']';
                output.select();
            });
            var copy = document.getElementById('psv-copy-shortcode');
            if (copy) copy.addEventListener('click', function () {
                if (!output.value) return;
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(output.value);
                } else {
                    output.select();
                    document.execCommand('copy');
                }
            });
        })();
        </script>
        <?php
    }

    public function comments_page() {
        if (!current_user_can('moderate_comments')) {
            return;
        }

        global $wpdb;

        $table = PSV_Core::table();
        $rows = $wpdb->get_results(
            "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT 500"
        );
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('Comentários dos PDFs', 'pdf-smart-viewer'); ?></h1>
            <p><?php echo esc_html__('Comentários e respostas aguardam aprovação.', 'pdf-smart-viewer'); ?></p>

            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php echo esc_html__('Documento', 'pdf-smart-viewer'); ?></th>
                        <th><?php echo esc_html__('Página', 'pdf-smart-viewer'); ?></th>
                        <th><?php echo esc_html__('Autor', 'pdf-smart-viewer'); ?></th>
                        <th><?php echo esc_html__('Comentário', 'pdf-smart-viewer'); ?></th>
                        <th><?php echo esc_html__('Data', 'pdf-smart-viewer'); ?></th>
                        <th><?php echo esc_html__('Ações', 'pdf-smart-viewer'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($rows) : ?>
                        <?php foreach ($rows as $row) : ?>
                            <tr>
                                <td>
                                    <a
                                        href="<?php echo esc_url($row->document_url); ?>"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        <?php echo esc_html__('Abrir PDF', 'pdf-smart-viewer'); ?>
                                    </a>
                                </td>
                                <td><?php echo esc_html(absint($row->page_number)); ?></td>
                                <td>
                                    <?php echo esc_html($row->author_name); ?><br>
                                    <?php echo esc_html($row->author_email); ?>
                                </td>
                                <td>
                                    <?php if (!empty($row->parent_id)) : ?>
                                        <em><?php echo esc_html__('Resposta', 'pdf-smart-viewer'); ?></em><br>
                                    <?php endif; ?>
                                    <?php echo esc_html($row->comment_text); ?>
                                </td>
                                <td><?php echo esc_html($row->created_at); ?></td>
                                <td>
                                    <?php
                                    $actions = array(
                                        'approved' => __('Aprovar', 'pdf-smart-viewer'),
                                        'rejected' => __('Rejeitar', 'pdf-smart-viewer'),
                                        'delete' => __('Excluir', 'pdf-smart-viewer'),
                                    );
                                    ?>

                                    <?php foreach ($actions as $status => $label) : ?>
                                        <form
                                            style="display:inline-block;margin:2px"
                                            method="post"
                                            action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                                        >
                                            <input type="hidden" name="action" value="psv_moderate">
                                            <input type="hidden" name="id" value="<?php echo esc_attr(absint($row->id)); ?>">
                                            <input type="hidden" name="status" value="<?php echo esc_attr($status); ?>">
                                            <?php wp_nonce_field('psv_moderate_' . absint($row->id)); ?>
                                            <?php submit_button($label, 'small'); ?>
                                        </form>
                                    <?php endforeach; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <tr>
                            <td colspan="6"><?php echo esc_html__('Nenhum comentário.', 'pdf-smart-viewer'); ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function moderate() {
        if (!current_user_can('moderate_comments')) {
            wp_die(esc_html__('Acesso negado.', 'pdf-smart-viewer'));
        }

        $raw_id = isset($_POST['id']) ? wp_unslash($_POST['id']) : 0;
        $id = is_scalar($raw_id) ? absint($raw_id) : 0;
        check_admin_referer('psv_moderate_' . $id);

        $raw_status = isset($_POST['status']) ? wp_unslash($_POST['status']) : '';
        $status = is_scalar($raw_status) ? sanitize_key((string) $raw_status) : '';

        global $wpdb;
        $table = PSV_Core::table();

        if ('delete' === $status) {
            $wpdb->delete($table, array('id' => $id), array('%d'));
        } elseif (in_array($status, array('approved', 'rejected'), true)) {
            $wpdb->update(
                $table,
                array('status' => $status),
                array('id' => $id),
                array('%s'),
                array('%d')
            );
        }

        wp_safe_redirect(admin_url('admin.php?page=psv-comments'));
        exit;
    }
}
