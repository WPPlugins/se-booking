<?php
/**
 * Customer repository contract.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Domain\Repositories;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

interface CustomerRepositoryInterface {
    /**
     * List all customers.
     *
     * @return array<int,array<string,mixed>>
     */
    public function listAll();

    /**
     * Find customer row by ID.
     *
     * @param int $id Customer ID.
     * @return array<string,mixed>|null
     */
    public function findById( $id );

    /**
     * Create customer row.
     *
     * @param array<string,mixed> $data Row data.
     * @param array<int,string>   $format Insert format.
     * @return int
     */
    public function create( array $data, array $format = array() );

    /**
     * Update customer row by ID.
     *
     * @param int                 $id Customer ID.
     * @param array<string,mixed> $data Row data.
     * @param array<int,string>   $format Update format.
     * @param array<int,string>   $where_format Where format.
     * @return bool
     */
    public function update( $id, array $data, array $format = array(), array $where_format = array( '%d' ) );

    /**
     * Find customer row by email.
     *
     * @param string $email Email.
     * @return array<string,mixed>|null
     */
    public function findByEmail( $email );

    /**
     * Delete the customer row with this email (privacy erasure).
     *
     * @param string $email Email.
     * @return int Rows deleted.
     */
    public function deleteByEmail( $email );

    /**
     * List customers by service ID.
     *
     * @param int $service_id Service ID.
     * @return array<int,array<string,mixed>>
     */
    public function listByService( $service_id );

    /**
     * List customers by booking date range (inclusive).
     *
     * @param string $start_date Start date (Y-m-d).
     * @param string $end_date End date (Y-m-d).
     * @return array<int,array<string,mixed>>
     */
    public function listByDateRange( $start_date, $end_date );

    /**
     * List a filtered customer page and total matching row count.
     *
     * @param string $start_date Start date (Y-m-d).
     * @param string $end_date End date (Y-m-d).
     * @param string $search Search term.
     * @param int    $limit Maximum rows.
     * @param int    $offset Row offset.
     * @return array{rows:array<int,array<string,mixed>>,total:int}
     */
    public function listPaginated( $start_date = '', $end_date = '', $search = '', $limit = 20, $offset = 0 );
}
