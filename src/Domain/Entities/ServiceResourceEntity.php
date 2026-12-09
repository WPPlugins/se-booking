<?php
/**
 * Service resource domain entity.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Domain\Entities;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ServiceResourceEntity {
    public $id = 0;
    public $service_id = 0;
    public $label = '';
    public $sort_order = 0;
    public $is_enabled = 1;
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

