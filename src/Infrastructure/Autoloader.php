<?php
/**
 * PSR-4 style autoloader.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Infrastructure;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Autoloader {
    /**
     * Register autoloader.
     *
     * @return void
     */
    public static function register() {
        spl_autoload_register( array( __CLASS__, 'load' ) );
    }

    /**
     * Load class.
     *
     * @param string $class Fully-qualified class name.
     * @return void
     */
    public static function load( $class ) {
        $prefix = 'SEBookingPro\\';
        if ( 0 !== strpos( $class, $prefix ) ) {
            return;
        }

        $relative = substr( $class, strlen( $prefix ) );
        $relative = str_replace( '\\', DIRECTORY_SEPARATOR, $relative );
        $file     = SE_BOOKING_PRO_DIR . 'src/' . $relative . '.php';

        if ( file_exists( $file ) ) {
            require_once $file;
        }
    }
}
