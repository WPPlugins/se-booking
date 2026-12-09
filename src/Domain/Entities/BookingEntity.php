<?php
/**
 * Booking domain entity.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Domain\Entities;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BookingEntity {
    public $id = 0;
    public $booking_number = '';
    public $booking_uid = '';
    public $service_id = 0;
    public $resource_id = 0;
    public $staff_id = 0;
    public $location_id = 0;
    public $status = 'pending';
    public $customer_name = '';
    public $customer_email = '';
    public $customer_phone = '';
    public $participants_count = 1;
    public $guests_count = 0;
    public $start_at_utc = '';
    public $end_at_utc = '';
    public $display_timezone = 'UTC';
    public $subtotal = 0.0;
    public $total = 0.0;
    public $currency = 'USD';
    public $payment_status = 'pending';
    public $payment_method = '';
    public $notes = '';
    public $lock_expires_at_utc = null;
    public $paypal_order_id = null;
    public $paypal_capture_id = null;
    public $verification_token = '';
    public $qr_token = null;
    public $checkin_status = 0;
    public $checkin_at_utc = null;
    public $created_at_utc = '';
    public $updated_at_utc = '';

    public function __construct( array $data = array() ) {
        foreach ( $data as $key => $value ) {
            if ( property_exists( $this, $key ) ) {
                $this->{$key} = $value;
            }
        }
    }

    public static function from_array( array $data ) {
        return new self( $data );
    }

    public function to_array() {
        return get_object_vars( $this );
    }
}

