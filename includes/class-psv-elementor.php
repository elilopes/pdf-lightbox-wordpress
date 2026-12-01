<?php
if (!defined('ABSPATH')) { exit; }

class PSV_Elementor {
    private static $instance;

    public static function instance() {
        if (!self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('elementor/widgets/register', array($this, 'register'));
    }

    public function register($manager) {
        if (!did_action('elementor/loaded') || !class_exists('\\Elementor\\Widget_Base')) {
            return;
        }

        $manager->register(new class extends \\Elementor\\Widget_Base {
            public function get_name() {
                return 'psv_pdf_viewer';
            }

            public function get_title() {
                return esc_html__('PDF Smart Viewer', 'pdf-smart-viewer');
            }

            public function get_icon() {
                return 'eicon-pdf-file';
            }

            public function get_categories() {
                return array('general');
            }

            protected function register_controls() {
                $this->start_controls_section('psv_document', array(
                    'label' => esc_html__('Documento', 'pdf-smart-viewer'),
                    'tab' => \\Elementor\\Controls_Manager::TAB_CONTENT,
                ));
                $this->add_control('pdf_media', array(
                    'label' => esc_html__('Selecionar PDF da biblioteca', 'pdf-smart-viewer'),
                    'type' => \\Elementor\\Controls_Manager::MEDIA,
                    'media_types' => array('application/pdf'),
                ));
                $this->add_control('url', array(
                    'label' => esc_html__('URL do PDF (alternativa)', 'pdf-smart-viewer'),
                    'type' => \\Elementor\\Controls_Manager::URL,
                    'placeholder' => 'https://exemplo.com/documento.pdf',
                    'show_external' => false,
                    'dynamic' => array('active' => true),
                ));
                $this->add_control('title', array(
                    'label' => esc_html__('Texto do botão ou link', 'pdf-smart-viewer'),
                    'type' => \\Elementor\\Controls_Manager::TEXT,
                    'default' => esc_html__('Visualizar PDF', 'pdf-smart-viewer'),
                    'dynamic' => array('active' => true),
                ));
                $this->add_control('button', array(
                    'label' => esc_html__('Apresentação', 'pdf-smart-viewer'),
                    'type' => \\Elementor\\Controls_Manager::SELECT,
                    'default' => 'yes',
                    'options' => array(
                        'yes' => esc_html__('Botão de abertura', 'pdf-smart-viewer'),
                        'no' => esc_html__('Link de texto', 'pdf-smart-viewer'),
                    ),
                ));
                $this->end_controls_section();

                $this->start_controls_section('psv_features', array(
                    'label' => esc_html__('Recursos do visualizador', 'pdf-smart-viewer'),
                    'tab' => \\Elementor\\Controls_Manager::TAB_CONTENT,
                ));
                foreach (array(
                    'comments' => esc_html__('Comentários e respostas', 'pdf-smart-viewer'),
                    'download' => esc_html__('Permitir download', 'pdf-smart-viewer'),
                    'ai' => esc_html__('Assistente de IA (resumo e perguntas)', 'pdf-smart-viewer'),
                    'qrcode' => esc_html__('Exibir QR Code', 'pdf-smart-viewer'),
                ) as $key => $label) {
                    $this->add_control($key, array(
                        'label' => $label,
                        'type' => \\Elementor\\Controls_Manager::SWITCHER,
                        'label_on' => esc_html__('Exibir', 'pdf-smart-viewer'),
                        'label_off' => esc_html__('Ocultar', 'pdf-smart-viewer'),
                        'return_value' => 'yes',
                        'default' => 'yes',
                    ));
                }
                $this->end_controls_section();

                $this->start_controls_section('psv_dimensions', array(
                    'label' => esc_html__('Dimensões', 'pdf-smart-viewer'),
                    'tab' => \\Elementor\\Controls_Manager::TAB_CONTENT,
                ));
                $this->add_control('height', array(
                    'label' => esc_html__('Altura do visualizador (px)', 'pdf-smart-viewer'),
                    'type' => \\Elementor\\Controls_Manager::NUMBER,
                    'min' => 300,
                    'max' => 2000,
                    'step' => 50,
                    'default' => 700,
                ));
                $this->add_control('width', array(
                    'label' => esc_html__('Largura', 'pdf-smart-viewer'),
                    'type' => \\Elementor\\Controls_Manager::SELECT,
                    'default' => '100%',
                    'options' => array(
                        '100%' => esc_html__('Largura total', 'pdf-smart-viewer'),
                        '640px' => '640 px',
                        '800px' => '800 px',
                        '960px' => '960 px',
                        '1200px' => '1200 px',
                    ),
                ));
                $this->end_controls_section();
            }

            protected function render() {
                $settings = $this->get_settings_for_display();
                $media = isset($settings['pdf_media']) && is_array($settings['pdf_media']) ? $settings['pdf_media'] : array();
                $url_setting = isset($settings['url']) && is_array($settings['url']) ? $settings['url'] : array();
                $id = !empty($media['id']) ? absint($media['id']) : 0;
                $url = !empty($url_setting['url']) ? $url_setting['url'] : '';
                $title = isset($settings['title']) ? sanitize_text_field($settings['title']) : __('Visualizar PDF', 'pdf-smart-viewer');

                echo PSV_Core::instance()->shortcode(array(
                    'id' => $id,
                    'url' => $url,
                    'title' => $title,
                    'button' => isset($settings['button']) && 'no' === $settings['button'] ? 'no' : 'yes',
                    'comments' => isset($settings['comments']) && 'yes' === $settings['comments'] ? 'yes' : 'no',
                    'download' => isset($settings['download']) && 'yes' === $settings['download'] ? 'yes' : 'no',
                    'ai' => isset($settings['ai']) && 'yes' === $settings['ai'] ? 'yes' : 'no',
                    'qrcode' => isset($settings['qrcode']) && 'yes' === $settings['qrcode'] ? 'yes' : 'no',
                    'height' => isset($settings['height']) ? absint($settings['height']) : 700,
                    'width' => isset($settings['width']) ? sanitize_text_field($settings['width']) : '100%',
                ));
            }
        });
    }
}
