<?php
/**
 * Payment event domain entity.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Domain\Entities;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PaymentEventEntity {
    public $id = 0;
    public $booking_id = null;
    public $provider = '';
    public $event_type = '';
    public $provider_event_id = '';
    public $payload_json = '';
    public $created_at_utc = '';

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

