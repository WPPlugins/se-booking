<?php
/**
 * Plugin Name:       SE Booking – Appointment Booking & Scheduling
 * Plugin URI:        https://sebookingpro.stridedge.com/
 * Description:       Take appointment bookings in WordPress. Customers choose a service, staff member and time slot in a guided booking wizard and pay at your location.
 * Version:           1.0.0
 * Author:            StrideEdge
 * Author URI:        https://stridedge.com/
 * Text Domain:       se-booking
 * Domain Path:       /languages
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package SEBookingPro
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'SE_BOOKING_PRO_FILE', __FILE__ );
define( 'SE_BOOKING_PRO_DIR', plugin_dir_path( __FILE__ ) );
define( 'SE_BOOKING_PRO_URL', plugin_dir_url( __FILE__ ) );
define( 'SE_BOOKING_PRO_BASENAME', plugin_basename( __FILE__ ) );
define( 'SE_BOOKING_PRO_VERSION', '1.0.0' );

require_once SE_BOOKING_PRO_DIR . 'src/Infrastructure/Autoloader.php';

\SEBookingPro\Infrastructure\Autoloader::register();

register_activation_hook( __FILE__, array( '\\SEBookingPro\\Core\\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\\SEBookingPro\\Core\\Deactivator', 'deactivate' ) );

add_action(
    'plugins_loaded',
    static function () {
        \SEBookingPro\Core\Plugin::instance()->boot();
    }
);
