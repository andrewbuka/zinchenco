<?php
/**
 * Plugin Name: МАКРОЭФФЕКТ — 2026
 * Description: Премия признания коллег: голосование, импорт сотрудников и результаты.
 * Version: 1.0.1
 * Requires PHP: 7.4
 * Text Domain: macroeffect-awards
 */

namespace Macroeffect2026;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'MAE2026_PATH', plugin_dir_path( __FILE__ ) );
define( 'MAE2026_URL', plugin_dir_url( __FILE__ ) );
define( 'MAE2026_VERSION', '1.0.1' );

// Keep whitespace emitted by an older theme out of this plugin's JSON responses.
if ( isset( $_SERVER['REQUEST_URI'] ) && strpos( $_SERVER['REQUEST_URI'], 'macroeffect/v1' ) !== false ) {
    ob_start();
    $mae_buffer_level = ob_get_level();
    add_filter( 'rest_pre_serve_request', function ( $served, $result, $request ) use ( $mae_buffer_level ) {
        if ( strpos( $request->get_route(), '/macroeffect/v1/' ) === 0 ) {
            while ( ob_get_level() >= $mae_buffer_level ) {
                ob_end_clean();
            }
        }
        return $served;
    }, 10, 3 );
}
if ( isset( $_REQUEST['action'] ) && $_REQUEST['action'] === 'mae_export' ) {
    ob_start();
    define( 'MAE2026_EXPORT_BUFFER', ob_get_level() );
}

require_once MAE2026_PATH . 'includes/core.php';
require_once MAE2026_PATH . 'includes/import.php';
require_once MAE2026_PATH . 'includes/public.php';
require_once MAE2026_PATH . 'includes/admin.php';

register_activation_hook( __FILE__, __NAMESPACE__ . '\\activate' );
add_action( 'plugins_loaded', __NAMESPACE__ . '\\maybe_upgrade' );
add_filter( 'template_include', __NAMESPACE__ . '\\template_include' );
add_action( 'template_redirect', __NAMESPACE__ . '\\public_no_cache' );
add_action( 'rest_api_init', __NAMESPACE__ . '\\register_routes' );
add_action( 'admin_menu', __NAMESPACE__ . '\\register_admin_menu' );
add_action( 'admin_init', __NAMESPACE__ . '\\register_admin_actions' );
