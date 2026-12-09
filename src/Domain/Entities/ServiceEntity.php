<?php
/**
 * Service domain entity.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Domain\Entities;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ServiceEntity {
    public $id = 0;
    public $name = '';
    public $slug = '';
    public $description = '';
    public $is_enabled = 1;
    public $resource_count = 1;
    public $slot_interval_minutes = 30;
    public $min_participants = 1;
    public $max_participants = 1;
    public $price_type = 'per_slot';
    public $base_price = 0.0;
    public $participant_price = 0.0;
    public $location_id = 0;
    public $timezone = 'UTC';
    public $booking_type = 'appointment';
    public $capacity = 1;
    public $requires_guests = 0;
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

