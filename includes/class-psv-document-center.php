<?php
if (!defined('ABSPATH')) { exit; }
final class PSV_Document_Center {
    private static $instance;
    public static function instance() { if (!self::$instance) { self::$instance = new self(); } return self::$instance; }
    private function __construct() {
        add_action('admin_menu', array($this, 'menu'), 20);
        add_action('admin_post_psv_save_document_config', array($this, 'save'));
        add_action('admin_post_psv_save_tts_settings', array($this, 'save_tts_settings'));
        add_action('admin_enqueue_scripts', array($this, 'assets'));
    }
    public function menu() {
        add_menu_page(__('Documentos, Shortcodes e QR Codes','pdf-smart-viewer'), __('Documentos e QR Codes','pdf-smart-viewer'), 'manage_options', 'psv-documents', array($this,'render'), 'dashicons-media-document', 59);
    }
    public function assets($hook) { if ('toplevel_page_psv-documents' === $hook) { wp_enqueue_media(); } }
    private function qr_url($url,$size,$format='png') {
        return add_query_arg(array('size'=>absint($size).'x'.absint($size),'data'=>$url,'format'=>$format,'margin'=>10),'https://api.qrserver.com/v1/create-qr-code/');
    }
    public function save() {
        if (!current_user_can('upload_files')) { wp_die(esc_html__('Acesso negado.','pdf-smart-viewer')); }
        check_admin_referer('psv_save_document_config');
        $id = isset($_POST['attachment_id']) ? absint($_POST['attachment_id']) : 0;
        if (!$id || get_post_mime_type($id) !== 'application/pdf' || !current_user_can('edit_post', $id)) { wp_die(esc_html__('Selecione um PDF válido.','pdf-smart-viewer')); }
        $width = isset($_POST['width']) ? sanitize_text_field(wp_unslash($_POST['width'])) : '100%';
        if (!preg_match('/^(100%|[0-9]{2,4}px)$/',$width)) { $width='100%'; }
        $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : 'lightbox';
        $theme = isset($_POST['theme']) ? sanitize_key(wp_unslash($_POST['theme'])) : 'auto';
        $summary = isset($_POST['summary']) ? sanitize_key(wp_unslash($_POST['summary'])) : 'auto';
        $controls = isset($_POST['controls']) && is_array($_POST['controls']) ? array_map('sanitize_key',wp_unslash($_POST['controls'])) : array();
        $config = array(
            'title'=>isset($_POST['title'])?sanitize_text_field(wp_unslash($_POST['title'])):get_the_title($id),
            'width'=>$width,
            'height'=>isset($_POST['height'])?min(2000,max(300,absint($_POST['height']))):700,
            'mode'=>in_array($mode,array('lightbox','link'),true)?$mode:'lightbox',
            'theme'=>in_array($theme,array('auto','light','dark'),true)?$theme:'auto',
            'summary'=>in_array($summary,array('auto','show','hide'),true)?$summary:'auto',
            'controls'=>array_values(array_intersect($controls,array('comments','download','ai','qrcode'))),
            'qr_size'=>isset($_POST['qr_size'])?min(1000,max(100,absint($_POST['qr_size']))):240
        );
        update_post_meta($id,'_psv_document_config',$config);
        wp_safe_redirect(add_query_arg(array('page'=>'psv-documents','document'=>$id,'updated'=>'1'),admin_url('admin.php'))); exit;
    }
    /**
     * Save text-to-speech provider credentials. Blank fields retain existing keys
     * unless the matching remove checkbox is explicitly selected.
     */
    public function save_tts_settings() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Acesso negado.', 'pdf-smart-viewer'));
        }
        check_admin_referer('psv_save_tts_settings');

        $current = get_option('psv_tts_settings', array());
        $current = is_array($current) ? $current : array();
        $settings = array(
            'openai_api_key' => isset($current['openai_api_key']) ? (string) $current['openai_api_key'] : '',
            'gemini_api_key' => isset($current['gemini_api_key']) ? (string) $current['gemini_api_key'] : '',
            'provider' => 'auto',
        );

        if (!empty($_POST['remove_openai_key'])) {
            $settings['openai_api_key'] = '';
        } elseif (isset($_POST['openai_api_key']) && is_scalar($_POST['openai_api_key'])) {
            $new_key = trim(sanitize_text_field(wp_unslash((string) $_POST['openai_api_key'])));
            if ('' !== $new_key) {
                $settings['openai_api_key'] = $new_key;
            }
        }

        if (!empty($_POST['remove_gemini_key'])) {
            $settings['gemini_api_key'] = '';
        } elseif (isset($_POST['gemini_api_key']) && is_scalar($_POST['gemini_api_key'])) {
            $new_key = trim(sanitize_text_field(wp_unslash((string) $_POST['gemini_api_key'])));
            if ('' !== $new_key) {
                $settings['gemini_api_key'] = $new_key;
            }
        }

        $provider = isset($_POST['provider']) ? sanitize_key(wp_unslash($_POST['provider'])) : 'auto';
        $settings['provider'] = in_array($provider, array('auto', 'openai', 'gemini'), true) ? $provider : 'auto';
        update_option('psv_tts_settings', $settings, false);

        wp_safe_redirect(add_query_arg(array('page' => 'psv-documents', 'tts_updated' => '1'), admin_url('admin.php')));
        exit;
    }

    public function render() {
        if (!current_user_can('manage_options')) { return; }
        $id=isset($_GET['document'])?absint($_GET['document']):0;
        $url=$id?wp_get_attachment_url($id):'';
        if (!$url || get_post_mime_type($id)!=='application/pdf') { $id=0; $url=''; }
        $saved=$id?get_post_meta($id,'_psv_document_config',true):array();
        $cfg=wp_parse_args(is_array($saved)?$saved:array(),array('title'=>'Visualizar PDF','width'=>'100%','height'=>700,'mode'=>'lightbox','theme'=>'auto','summary'=>'auto','controls'=>array('comments','download','qrcode'),'qr_size'=>240));
        $sc=$id?'[pdf_viewer id="'.$id.'" title="'.esc_attr($cfg['title']).'" height="'.absint($cfg['height']).'" width="'.esc_attr($cfg['width']).'" button="'.($cfg['mode']==='lightbox'?'yes':'no').'" comments="'.(in_array('comments',$cfg['controls'],true)?'yes':'no').'" download="'.(in_array('download',$cfg['controls'],true)?'yes':'no').'" ai="'.(in_array('ai',$cfg['controls'],true)?'yes':'no').'" qrcode="'.(in_array('qrcode',$cfg['controls'],true)?'yes':'no').'"]':'';
        $qr=$url?$this->qr_url($url,$cfg['qr_size']):'';
        ?>
        <div class="wrap psv-document-center">
        <h1><?php esc_html_e('Documentos, Shortcodes e QR Codes','pdf-smart-viewer'); ?></h1>
        <p><?php esc_html_e('Configure documentos PDF, gere shortcodes e distribua o acesso por QR Code.','pdf-smart-viewer'); ?></p>
        <?php
        $tts = get_option('psv_tts_settings', array());
        $tts = is_array($tts) ? $tts : array();
        $has_openai_tts = !empty($tts['openai_api_key']);
        $has_gemini_tts = !empty($tts['gemini_api_key']);
        $tts_provider = isset($tts['provider']) ? $tts['provider'] : 'auto';
        $active_tts = ('openai' === $tts_provider && $has_openai_tts) ? 'OpenAI' : (('gemini' === $tts_provider && $has_gemini_tts) ? 'Gemini' : ($has_openai_tts ? 'OpenAI' : ($has_gemini_tts ? 'Gemini' : '')));
        ?>
        <?php if(isset($_GET['tts_updated'])): ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e('Configurações de áudio salvas.','pdf-smart-viewer'); ?></p></div><?php endif; ?>
        <hr>
        <h2><?php esc_html_e('Configuração de voz para resumo em MP3','pdf-smart-viewer'); ?></h2>
        <p><?php esc_html_e('Configure uma chave OpenAI Text-to-Speech ou Gemini Text-to-Speech. A chave é armazenada apenas no servidor e nunca é enviada ao navegador.','pdf-smart-viewer'); ?></p>
        <p class="description notice notice-info" style="padding:10px 12px;border-left:4px solid #72aee6;background:#f0f6fc"><?php esc_html_e('A geração de áudio em MP3 do Gemini usa o FFmpeg, então é necessário o servidor/site ter o `proc_open` habilitado e o FFmpeg com `libmp3lame` instalado.', 'pdf-smart-viewer'); ?></p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="psv_save_tts_settings"><?php wp_nonce_field('psv_save_tts_settings'); ?>
            <table class="form-table"><tbody>
                <tr><th scope="row"><label for="psv-openai-tts-key"><?php esc_html_e('OpenAI Text-to-Speech API Key','pdf-smart-viewer'); ?></label></th><td>
                    <input type="password" id="psv-openai-tts-key" name="openai_api_key" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo $has_openai_tts ? esc_attr__('Chave configurada — informe outra apenas para substituir','pdf-smart-viewer') : esc_attr__('Cole sua chave OpenAI','pdf-smart-viewer'); ?>">
                    <?php if($has_openai_tts): ?><p class="description"><?php esc_html_e('Chave OpenAI configurada.','pdf-smart-viewer'); ?> <label><input type="checkbox" name="remove_openai_key" value="1"> <?php esc_html_e('Remover esta chave','pdf-smart-viewer'); ?></label></p><?php endif; ?>
                </td></tr>
                <tr><th scope="row"><label for="psv-gemini-tts-key"><?php esc_html_e('Google Gemini Text-to-Speech API Key','pdf-smart-viewer'); ?></label></th><td>
                    <input type="password" id="psv-gemini-tts-key" name="gemini_api_key" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo $has_gemini_tts ? esc_attr__('Chave configurada — informe outra apenas para substituir','pdf-smart-viewer') : esc_attr__('Cole sua chave Gemini','pdf-smart-viewer'); ?>">
                    <?php if($has_gemini_tts): ?><p class="description"><?php esc_html_e('Chave Gemini configurada.','pdf-smart-viewer'); ?> <label><input type="checkbox" name="remove_gemini_key" value="1"> <?php esc_html_e('Remover esta chave','pdf-smart-viewer'); ?></label></p><?php endif; ?>
                </td></tr>
                <tr><th scope="row"><label for="psv-tts-provider"><?php esc_html_e('Provedor preferencial','pdf-smart-viewer'); ?></label></th><td>
                    <select name="provider" id="psv-tts-provider">
                        <option value="auto" <?php selected($tts_provider,'auto'); ?>><?php esc_html_e('Automático (OpenAI primeiro; Gemini como alternativa)','pdf-smart-viewer'); ?></option>
                        <option value="openai" <?php selected($tts_provider,'openai'); ?>>OpenAI</option>
                        <option value="gemini" <?php selected($tts_provider,'gemini'); ?>>Google Gemini</option>
                    </select>
                    <p class="description"><?php esc_html_e('Se apenas uma chave estiver configurada, ela será utilizada automaticamente. Se as duas estiverem configuradas, escolha o provedor ou mantenha Automático.','pdf-smart-viewer'); ?></p>
                </td></tr>
            </tbody></table>
            <p><button type="submit" class="button button-primary"><?php esc_html_e('Salvar configurações de áudio','pdf-smart-viewer'); ?></button></p>
        </form>
        <p><strong><?php esc_html_e('Situação do MP3:','pdf-smart-viewer'); ?></strong>
        <?php if($active_tts): ?><span style="color:#008a20"><?php echo esc_html(sprintf(__('Ativo — provedor selecionado: %s','pdf-smart-viewer'),$active_tts)); ?></span><?php else: ?><span style="color:#b32d2e"><?php esc_html_e('Desativado — nenhuma chave TTS configurada.','pdf-smart-viewer'); ?></span><?php endif; ?></p>

        <?php if(isset($_GET['updated'])): ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e('Configurações salvas.','pdf-smart-viewer'); ?></p></div><?php endif; ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="psv_save_document_config"><?php wp_nonce_field('psv_save_document_config'); ?>
        <input type="hidden" name="attachment_id" id="psv-document-id" value="<?php echo esc_attr($id); ?>">
        <h2>1. <?php esc_html_e('Selecionar documento PDF','pdf-smart-viewer'); ?></h2>
        <button type="button" class="button" id="psv-document-select"><?php esc_html_e('Escolher na Biblioteca de Mídia','pdf-smart-viewer'); ?></button>
        <span id="psv-document-name"><?php echo $id?esc_html(get_the_title($id)):esc_html__('Nenhum PDF selecionado.','pdf-smart-viewer'); ?></span>
        <h2>2. <?php esc_html_e('Configurações do visualizador','pdf-smart-viewer'); ?></h2>
        <table class="form-table"><tbody>
        <tr><th><label for="psv-title"><?php esc_html_e('Título','pdf-smart-viewer'); ?></label></th><td><input id="psv-title" class="regular-text" name="title" value="<?php echo esc_attr($cfg['title']); ?>"></td></tr>
        <tr><th><?php esc_html_e('Dimensões','pdf-smart-viewer'); ?></th><td><label><?php esc_html_e('Largura','pdf-smart-viewer'); ?> <select name="width"><option value="100%" <?php selected($cfg['width'],'100%'); ?>>100%</option><?php foreach(array(600,800,1000,1200) as $w): ?><option value="<?php echo esc_attr($w); ?>px" <?php selected($cfg['width'],$w.'px'); ?>><?php echo esc_html($w); ?> px</option><?php endforeach; ?></select></label> &nbsp; <label><?php esc_html_e('Altura','pdf-smart-viewer'); ?> <input type="number" min="300" max="2000" name="height" value="<?php echo esc_attr($cfg['height']); ?>"> px</label></td></tr>
        <tr><th><?php esc_html_e('Modo de visualização','pdf-smart-viewer'); ?></th><td><select name="mode"><option value="lightbox" <?php selected($cfg['mode'],'lightbox'); ?>><?php esc_html_e('Lightbox','pdf-smart-viewer'); ?>/option><option value="link" <?php selected($cfg['mode'],'link'); ?>><?php esc_html_e('Link para PDF','pdf-smart-viewer'); ?>/option></select></td></tr>
        <tr><th><?php esc_html_e('Tema e sumário','pdf-smart-viewer'); ?></th><td><label><?php esc_html_e('Tema','pdf-smart-viewer'); ?> <select name="theme"><option value="auto" <?php selected($cfg['theme'],'auto'); ?>><?php esc_html_e('Automático','pdf-smart-viewer'); ?>/option><option value="light" <?php selected($cfg['theme'],'light'); ?>><?php esc_html_e('Claro','pdf-smart-viewer'); ?>/option><option value="dark" <?php selected($cfg['theme'],'dark'); ?>><?php esc_html_e('Escuro','pdf-smart-viewer'); ?>/option></select></label> &nbsp; <label><?php esc_html_e('Sumário','pdf-smart-viewer'); ?> <select name="summary"><option value="auto" <?php selected($cfg['summary'],'auto'); ?>><?php esc_html_e('Automático','pdf-smart-viewer'); ?>/option><option value="show" <?php selected($cfg['summary'],'show'); ?>><?php esc_html_e('Exibir','pdf-smart-viewer'); ?>/option><option value="hide" <?php selected($cfg['summary'],'hide'); ?>><?php esc_html_e('Ocultar','pdf-smart-viewer'); ?>/option></select></label><p class="description"><?php esc_html_e('Preferências armazenadas por documento. Tema e sumário ainda dependem de suporte correspondente no visualizador.','pdf-smart-viewer'); ?></p></td></tr>
        <tr><th><?php esc_html_e('QR Code','pdf-smart-viewer'); ?></th><td><label><?php esc_html_e('Tamanho da imagem','pdf-smart-viewer'); ?> <select name="qr_size"><?php foreach(array(150,240,400,600,1000) as $s): ?><option value="<?php echo esc_attr($s); ?>" <?php selected($cfg['qr_size'],$s); ?>><?php echo esc_html($s); ?> px</option><?php endforeach; ?></select></label></td></tr><tr><th><?php esc_html_e('Ferramentas','pdf-smart-viewer'); ?></th><td><?php foreach(array('comments'=>__('Comentários','pdf-smart-viewer'),'download'=>__('Download','pdf-smart-viewer'),'ai'=>__('Assistente de IA','pdf-smart-viewer'),'qrcode'=>__('QR Code','pdf-smart-viewer')) as $k=>$label): ?><label style="display:inline-block;min-width:180px;margin:4px 12px 4px 0"><input type="checkbox" name="controls[]" value="<?php echo esc_attr($k); ?>" <?php checked(in_array($k,$cfg['controls'],true)); ?>> <?php echo esc_html($label); ?></label><?php endforeach; ?></td></tr>
        </tbody></table><p><button class="button button-primary"><?php esc_html_e('Salvar configurações','pdf-smart-viewer'); ?></button></p>
        </form>
        <?php if($id && $url): ?>
        <hr><h2>3. <?php esc_html_e('Shortcode','pdf-smart-viewer'); ?></h2><input readonly class="large-text code" id="psv-doc-shortcode" value="<?php echo esc_attr($sc); ?>"><p><button type="button" class="button" data-psv-copy="psv-doc-shortcode"><?php esc_html_e('Copiar shortcode','pdf-smart-viewer'); ?></button></p>
        <h2>4. <?php esc_html_e('Prévia','pdf-smart-viewer'); ?></h2><div style="max-width:<?php echo esc_attr($cfg['width']); ?>;padding:16px;border:1px solid #c3c4c7;background:#fff"><p><strong><?php echo esc_html($cfg['title']); ?></strong></p><iframe title="<?php echo esc_attr($cfg['title']); ?>" src="<?php echo esc_url($url); ?>" style="display:block;width:100%;height:<?php echo esc_attr($cfg['height']); ?>px;border:0" loading="lazy"></iframe></div>
        <hr><h2>5. <?php esc_html_e('QR Code e compartilhamento','pdf-smart-viewer'); ?></h2><p><?php esc_html_e('O QR Code aponta para a URL pública do PDF. O endereço é enviado ao serviço externo api.qrserver.com para gerar a imagem.','pdf-smart-viewer'); ?></p>
        <p><img src="<?php echo esc_url($qr); ?>" width="<?php echo esc_attr($cfg['qr_size']); ?>" height="<?php echo esc_attr($cfg['qr_size']); ?>" alt="<?php esc_attr_e('QR Code do documento','pdf-smart-viewer'); ?>"></p>
        <p><a class="button" href="<?php echo esc_url($this->qr_url($url,$cfg['qr_size'],'png')); ?>" download="pdf-qr-<?php echo esc_attr($id); ?>.png"><?php esc_html_e('Baixar PNG','pdf-smart-viewer'); ?>/a> <a class="button" href="<?php echo esc_url($this->qr_url($url,$cfg['qr_size'],'svg')); ?>" target="_blank" rel="noopener noreferrer"<?php esc_html_e('Abrir / baixar SVG','pdf-smart-viewer'); ?>/a> <button type="button" class="button" data-psv-copy-url="<?php echo esc_url($url); ?>"<?php esc_html_e('Copiar link de compartilhamento','pdf-smart-viewer'); ?>/button> <button type="button" class="button" onclick="window.print()"<?php esc_html_e('Imprimir QR Code','pdf-smart-viewer'); ?>/button></p>
        <h3><?php esc_html_e('Inserir QR Code em páginas','pdf-smart-viewer'); ?></h3><p><?php esc_html_e('Cole o shortcode abaixo em páginas, posts, Gutenberg ou Elementor.','pdf-smart-viewer'); ?></p><input readonly class="large-text code" id="psv-qr-shortcode" value="<?php echo esc_attr('[psv_qrcode id="'.$id.'" size="'.$cfg['qr_size'].'"]'); ?>"><p><button type="button" class="button" data-psv-copy="psv-qr-shortcode"<?php esc_html_e('Copiar shortcode do QR','pdf-smart-viewer'); ?>/button></p><p><strong><?php esc_html_e('Link público:','pdf-smart-viewer'); ?></strong> <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($url); ?></a></p>
        <?php endif; ?>
        <hr><h2><?php esc_html_e('Documentos cadastrados','pdf-smart-viewer'); ?></h2><table class="widefat striped"><thead><tr><th><?php esc_html_e('Documento','pdf-smart-viewer'); ?></th><th><?php esc_html_e('Shortcode','pdf-smart-viewer'); ?></th><th><?php esc_html_e('Ação','pdf-smart-viewer'); ?></th></tr></thead><tbody>
        <?php $docs=get_posts(array('post_type'=>'attachment','post_status'=>'inherit','post_mime_type'=>'application/pdf','posts_per_page'=>100,'orderby'=>'date','order'=>'DESC')); if($docs): foreach($docs as $doc): ?><tr><td><?php echo esc_html(get_the_title($doc)); ?></td><td><code>[pdf_viewer id="<?php echo esc_html($doc->ID); ?>"]</code></td><td><a href="<?php echo esc_url(add_query_arg(array('page'=>'psv-documents','document'=>$doc->ID),admin_url('admin.php'))); ?>"><?php esc_html_e('Gerenciar','pdf-smart-viewer'); ?></a></td></tr><?php endforeach; else: ?><tr><td colspan="3"><?php esc_html_e('Nenhum PDF encontrado.','pdf-smart-viewer'); ?></td></tr><?php endif; ?>
        </tbody></table></div>
        <script>(function(){'use strict';var frame,b=document.getElementById('psv-document-select');if(b&&window.wp&&wp.media){b.addEventListener('click',function(){if(!frame){frame=wp.media({title:'<?php echo esc_js(__('Selecionar PDF','pdf-smart-viewer')); ?>',button:{text:'<?php echo esc_js(__('Usar PDF','pdf-smart-viewer')); ?>'},library:{type:'application/pdf'},multiple:false});frame.on('select',function(){var a=frame.state().get('selection').first().toJSON();if(!a||a.mime!=='application/pdf'){window.alert('<?php echo esc_js(__('Selecione um PDF.','pdf-smart-viewer')); ?>');return;}var u=new URL(window.location.href);u.searchParams.set('page','psv-documents');u.searchParams.set('document',a.id);window.location.href=u.toString();});}frame.open();});}document.querySelectorAll('[data-psv-copy]').forEach(function(x){x.addEventListener('click',function(){var e=document.getElementById(x.getAttribute('data-psv-copy'));if(e){e.select();if(navigator.clipboard){navigator.clipboard.writeText(e.value);}else{document.execCommand('copy');}}});});document.querySelectorAll('[data-psv-copy-url]').forEach(function(x){x.addEventListener('click',function(){var u=x.getAttribute('data-psv-copy-url');if(navigator.clipboard){navigator.clipboard.writeText(u);}else{window.prompt('<?php echo esc_js(__('Copie o link','pdf-smart-viewer')); ?>',u);}});});})();</script>
        <?php
    }
}
