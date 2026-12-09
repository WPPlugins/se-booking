<?php
/**
 * Service resource repository contract.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Domain\Repositories;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

interface ServiceResourceRepositoryInterface {
    /**
     * Insert a resource row.
     *
     * @param array<string,mixed> $data Row data.
     * @param array<int,string>   $format Insert format.
     * @return int
     */
    public function insert( array $data, array $format = array() );

    /**
     * Get enabled resources for a service.
     *
     * @param int $service_id Service ID.
     * @return array<int,array<string,mixed>>
     */
    public function get_enabled_by_service_id( $service_id );

    /**
     * Get resource label by ID.
     *
     * @param int $resource_id Resource ID.
     * @return string|null
     */
    public function get_label_by_id( $resource_id );
}

