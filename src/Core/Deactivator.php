<?php
/**
 * Deactivation callback.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Core;


if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Deactivator {
    /**
     * Run deactivation tasks.
     *
     * @return void
     */
    public static function deactivate() {
        wp_clear_scheduled_hook( 'se_booking_pro_expire_pending_bookings' );
        wp_clear_scheduled_hook( 'se_booking_pro_send_booking_reminders' );
        flush_rewrite_rules();
    }
}
