<?php
/**
 * Location domain entity.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Domain\Entities;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LocationEntity {
    public $id = 0;
    public $name = '';
    public $address = '';
    public $city = '';
    public $country = '';
    public $timezone = 'UTC';
    public $created_at = '';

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

