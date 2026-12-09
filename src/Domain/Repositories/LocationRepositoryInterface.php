<?php
/**
 * Location repository contract.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Domain\Repositories;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

interface LocationRepositoryInterface {
    /**
     * List all locations.
     *
     * @return array<int,array<string,mixed>>
     */
    public function listAll();

    /**
     * Find location row by ID.
     *
     * @param int $id Location ID.
     * @return array<string,mixed>|null
     */
    public function findById( $id );

    /**
     * Find the primary location: the one with the lowest ID.
     *
     * @return array<string,mixed>|null
     */
    public function findPrimary();

    /**
     * Create location row.
     *
     * @param array<string,mixed> $data Row data.
     * @param array<int,string>   $format Insert format.
     * @return int
     */
    public function create( array $data, array $format = array() );

    /**
     * Update location row by ID.
     *
     * @param int                 $id Location ID.
     * @param array<string,mixed> $data Row data.
     * @param array<int,string>   $format Update format.
     * @param array<int,string>   $where_format Where format.
     * @return bool
     */
    public function update( $id, array $data, array $format = array(), array $where_format = array( '%d' ) );

    /**
     * Find location row by email-like identifier.
     *
     * The locations schema has no email field, so this method accepts a
     * generic string and checks name/address/city/country.
     *
     * @param string $email Input identifier.
     * @return array<string,mixed>|null
     */
    public function findByEmail( $email );

    /**
     * List locations by service.
     *
     * @param int $service_id Service ID.
     * @return array<int,array<string,mixed>>
     */
    public function listByService( $service_id );

    /**
     * List locations with bookings in date range (inclusive).
     *
     * @param string $start_date Start date (Y-m-d).
     * @param string $end_date End date (Y-m-d).
     * @return array<int,array<string,mixed>>
     */
    public function listByDateRange( $start_date, $end_date );

    /**
     * Delete location row by ID.
     *
     * @param int $id Location ID.
     * @return bool
     */
    public function delete( $id );
}
