<?php
/**
 * Public contract for an SE Booking Pro payment provider.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Extensions;

use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

interface PaymentProviderInterface {
    /** Register provider-specific REST routes beneath the supplied namespace. */
    public function register_routes( $namespace );

    /** @return string */
    public function get_id();

    /** @return array<string,mixed>|null */
    public function get_public_method( array $context );

    /** @return bool */
    public function is_available( array $context );

    /** @return array<string,mixed>|WP_Error */
    public function create_checkout( array $booking_snapshot, array $request );

    /** @return array<string,mixed>|WP_Error */
    public function handle_return_or_capture( array $request );

    /** @return true|WP_Error */
    public function handle_webhook( WP_REST_Request $request );

    /** @return array<string,mixed> */
    public function get_admin_settings_section();
}
