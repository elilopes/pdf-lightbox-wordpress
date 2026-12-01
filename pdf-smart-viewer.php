<?php
/**
 * Plugin Name: PDF Smart Viewer
 * Description: Visualizador PDF com sumário, acessibilidade, IA opcional, QR Code, comentários, miniaturas e gerador visual de shortcode.
 * Version: 1.12.0
 * Author: PDF Smart Viewer
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: pdf-smart-viewer
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('PSV_VERSION')) {
    define('PSV_VERSION', '1.12.0');
}
if (!defined('PSV_FILE')) {
    define('PSV_FILE', __FILE__);
}
if (!defined('PSV_PATH')) {
    define('PSV_PATH', plugin_dir_path(__FILE__));
}
if (!defined('PSV_URL')) {
    define('PSV_URL', plugin_dir_url(__FILE__));
}

add_action('plugins_loaded', function () {
    load_plugin_textdomain('pdf-smart-viewer', false, dirname(plugin_basename(__FILE__)) . '/languages');
}, 0);

/**
 * Report initialization problems in wp-admin without taking down the public site.
 */
function psv_admin_error_notice() {
    if (!current_user_can('activate_plugins')) {
        return;
    }

    $message = get_option('psv_bootstrap_error');
    if (!$message) {
        return;
    }

    echo '<div class="notice notice-error"><p><strong>PDF Smart Viewer:</strong> ' .
        esc_html($message) . '</p></div>';
}
add_action('admin_notices', 'psv_admin_error_notice');

$psv_php_ok = version_compare(PHP_VERSION, '7.4', '>=');
$psv_wp_ok = isset($GLOBALS['wp_version']) && version_compare($GLOBALS['wp_version'], '6.0', '>=');

if (!$psv_php_ok || !$psv_wp_ok) {
    $psv_requirements_error = !$psv_php_ok
        ? 'Este plugin requer PHP 7.4 ou superior. Atualize o PHP para ativá-lo.'
        : 'Este plugin requer WordPress 6.0 ou superior. Atualize o WordPress para ativá-lo.';
    update_option('psv_bootstrap_error', $psv_requirements_error, false);
    return;
}

$psv_required_files = array(
    'includes/class-psv-core.php',
    'includes/class-psv-indexer.php',
    'includes/class-psv-rest.php',
    'includes/class-psv-elementor.php',
);
if (is_admin()) {
    $psv_required_files[] = 'includes/class-psv-admin.php';
}

foreach ($psv_required_files as $psv_relative_file) {
    if (!is_readable(PSV_PATH . $psv_relative_file)) {
        update_option(
            'psv_bootstrap_error',
            'Um ou mais arquivos essenciais do plugin estão ausentes ou sem permissão de leitura. Reinstale o plugin.',
            false
        );
        return;
    }
}

try {
    require_once PSV_PATH . 'includes/class-psv-core.php';
    require_once PSV_PATH . 'includes/class-psv-indexer.php';
    require_once PSV_PATH . 'includes/class-psv-rest.php';
    require_once PSV_PATH . 'includes/class-psv-elementor.php';
    if (is_admin()) {
        require_once PSV_PATH . 'includes/class-psv-admin.php';
        require_once PSV_PATH . 'includes/class-psv-document-center.php';
    }
    delete_option('psv_bootstrap_error');
} catch (Throwable $error) {
    update_option(
        'psv_bootstrap_error',
        'O plugin não pôde carregar seus componentes. Verifique os arquivos e o log de erros do PHP.',
        false
    );
    error_log('[PDF Smart Viewer] Bootstrap error: ' . $error->getMessage());
}

register_activation_hook(__FILE__, function () {
    if (!class_exists('PSV_Core')) {
        update_option(
            'psv_bootstrap_error',
            'A ativação foi interrompida porque os componentes do plugin não foram carregados. Verifique os requisitos e os arquivos.',
            false
        );
        return;
    }

    try {
        PSV_Core::activate();
        delete_option('psv_bootstrap_error');
    } catch (Throwable $error) {
        update_option(
            'psv_bootstrap_error',
            'Não foi possível concluir a instalação da tabela de comentários. Verifique o log de erros do PHP.',
            false
        );
        error_log('[PDF Smart Viewer] Activation error: ' . $error->getMessage());
    }
});

add_action('plugins_loaded', function () {
    try {
        if (class_exists('PSV_Core')) {
            PSV_Core::instance();
            PSV_Indexer::instance();
        }
        if (class_exists('PSV_REST')) {
            PSV_REST::instance();
        }
        if (is_admin() && class_exists('PSV_Admin')) {
            PSV_Admin::instance();
            if (class_exists('PSV_Document_Center')) { PSV_Document_Center::instance(); }
        }
        if (class_exists('PSV_Elementor')) {
            PSV_Elementor::instance();
        }
    } catch (Throwable $error) {
        update_option(
            'psv_bootstrap_error',
            'O plugin encontrou uma falha durante a inicialização e foi desativado nesta requisição para proteger o site. Verifique o log de erros do PHP.',
            false
        );
        error_log('[PDF Smart Viewer] Initialization error: ' . $error->getMessage());
    }
});
