<?php
/**
 * Service repository contract.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Domain\Repositories;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

interface ServiceRepositoryInterface {
    /**
     * Count all service rows.
     *
     * @return int
     */
    public function count_all();

    /**
     * Insert a service row.
     *
     * @param array<string,mixed> $data Row data.
     * @param array<int,string>   $format Insert format.
     * @return int
     */
    public function insert( array $data, array $format = array() );

    /**
     * Get enabled services sorted by name.
     *
     * @return array<int,array<string,mixed>>
     */
    public function get_enabled_ordered_by_name();

    /**
     * Get service row by ID.
     *
     * @param int $service_id Service ID.
     * @return array<string,mixed>|null
     */
    public function get_by_id( $service_id );

    /**
     * Get service name by ID.
     *
     * @param int $service_id Service ID.
     * @return string|null
     */
    public function get_name_by_id( $service_id );

    /**
     * Count services assigned to a location.
     *
     * @param int $location_id Location ID.
     * @return int
     */
    public function count_by_location( $location_id );
}
