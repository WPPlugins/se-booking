<?php
/**
 * Service hours repository contract.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Domain\Repositories;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

interface ServiceHoursRepositoryInterface {
    /**
     * Insert service hours row.
     *
     * @param array<string,mixed> $data Row data.
     * @param array<int,string>   $format Insert format.
     * @return int
     */
    public function insert( array $data, array $format = array() );

    /**
     * Get service hours row by service and weekday.
     *
     * @param int $service_id Service ID.
     * @param int $weekday Weekday number.
     * @return array<string,mixed>|null
     */
    public function get_by_service_and_weekday( $service_id, $weekday );
}

