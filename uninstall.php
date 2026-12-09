<?php
/**
 * Uninstall handler.
 *
 * @package SEBookingPro
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

define( 'SE_BOOKING_PRO_DIR', plugin_dir_path( __FILE__ ) );

require_once __DIR__ . '/src/Infrastructure/Autoloader.php';
\SEBookingPro\Infrastructure\Autoloader::register();
\SEBookingPro\Core\Uninstaller::run();
