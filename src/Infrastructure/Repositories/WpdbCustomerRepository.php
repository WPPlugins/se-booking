<?php
/**
 * Wpdb customer repository.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Infrastructure\Repositories;

use SEBookingPro\Domain\Repositories\CustomerRepositoryInterface;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Repository for the plugin's own customers table.
 *
 * All queries here target the plugin's custom tables ({prefix}se_booking_*),
 * for which WordPress offers no API, so $wpdb is used directly. Every query
 * is passed through $wpdb->prepare() with %i for table names. Results are not
 * object-cached because customer data is edited from the admin and must be
 * read fresh; the per-line phpcs:ignore comments refer to this note.
 */
class WpdbCustomerRepository implements CustomerRepositoryInterface {
    /**
     * Customers table name.
     *
     * @return string
     */
    private function table() {
        global $wpdb;
        return $wpdb->prefix . 'se_booking_customers';
    }

    /**
     * Bookings table name.
     *
     * @return string
     */
    private function bookings_table() {
        global $wpdb;
        return $wpdb->prefix . 'se_booking_bookings';
    }

    /**
     * {@inheritDoc}
     */
    public function listAll() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $rows = $wpdb->get_results(
            $wpdb->prepare( 'SELECT * FROM %i ORDER BY name ASC', $this->table() ),
            ARRAY_A
        );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * {@inheritDoc}
     */
    public function findById( $id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $row = $wpdb->get_row(
            $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1', $this->table(), (int) $id ),
            ARRAY_A
        );

        return is_array( $row ) ? $row : null;
    }

    /**
     * {@inheritDoc}
     */
    public function create( array $data, array $format = array() ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $ok = $wpdb->insert( $this->table(), $data, $format );
        if ( false === $ok ) {
            return 0;
        }

        return (int) $wpdb->insert_id;
    }

    /**
     * {@inheritDoc}
     */
    public function update( $id, array $data, array $format = array(), array $where_format = array( '%d' ) ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $updated = $wpdb->update(
            $this->table(),
            $data,
            array( 'id' => (int) $id ),
            $format,
            $where_format
        );

        return false !== $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function findByEmail( $email ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE email = %s LIMIT 1',
                $this->table(),
                sanitize_email( (string) $email )
            ),
            ARRAY_A
        );

        return is_array( $row ) ? $row : null;
    }

    /**
     * {@inheritDoc}
     */
    public function deleteByEmail( $email ) {
        global $wpdb;
        $email = sanitize_email( (string) $email );
        if ( '' === $email ) {
            return 0;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $deleted = $wpdb->delete( $this->table(), array( 'email' => $email ), array( '%s' ) );

        return false === $deleted ? 0 : (int) $deleted;
    }

    /**
     * {@inheritDoc}
     */
    public function listByService( $service_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT DISTINCT c.*
                FROM %i c
                INNER JOIN %i b
                    ON (b.customer_id = c.id OR ((b.customer_id IS NULL OR b.customer_id = 0) AND b.customer_email = c.email))
                WHERE b.service_id = %d
                ORDER BY c.name ASC",
                $this->table(),
                $this->bookings_table(),
                (int) $service_id
            ),
            ARRAY_A
        );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * {@inheritDoc}
     */
    public function listByDateRange( $start_date, $end_date ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT DISTINCT c.*
                FROM %i c
                INNER JOIN %i b
                    ON (b.customer_id = c.id OR ((b.customer_id IS NULL OR b.customer_id = 0) AND b.customer_email = c.email))
                WHERE (
                    (b.booking_date IS NOT NULL AND b.booking_date BETWEEN %s AND %s)
                    OR (DATE(b.start_at_utc) BETWEEN %s AND %s)
                )
                ORDER BY c.name ASC",
                $this->table(),
                $this->bookings_table(),
                (string) $start_date,
                (string) $end_date,
                (string) $start_date,
                (string) $end_date
            ),
            ARRAY_A
        );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * {@inheritDoc}
     */
    public function listPaginated( $start_date = '', $end_date = '', $search = '', $limit = 20, $offset = 0 ) {
        global $wpdb;

        $start_date = sanitize_text_field( (string) $start_date );
        $end_date   = sanitize_text_field( (string) $end_date );
        $search     = sanitize_text_field( (string) $search );

        // The date filter applies only to a valid pair of Y-m-d dates; it keeps
        // customers that have at least one booking in the range.
        $by_date = (
            '' !== $start_date &&
            '' !== $end_date &&
            preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start_date ) &&
            preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end_date )
        ) ? 1 : 0;
        if ( ! $by_date ) {
            $start_date = '';
            $end_date   = '';
        }

        $like = '' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';

        $limit  = max( 1, (int) $limit );
        $offset = max( 0, (int) $offset );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $total = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(DISTINCT c.id) FROM %i c
                WHERE (%d = 0 OR EXISTS (
                        SELECT 1 FROM %i b
                        WHERE (b.customer_id = c.id OR ((b.customer_id IS NULL OR b.customer_id = 0) AND b.customer_email = c.email))
                            AND ( (b.booking_date IS NOT NULL AND b.booking_date BETWEEN %s AND %s) OR (DATE(b.start_at_utc) BETWEEN %s AND %s) )
                    ))
                    AND (%s = '' OR c.name LIKE %s OR c.email LIKE %s OR c.phone LIKE %s)",
                $this->table(),
                $by_date,
                $this->bookings_table(),
                $start_date,
                $end_date,
                $start_date,
                $end_date,
                $search,
                $like,
                $like,
                $like
            )
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT DISTINCT c.* FROM %i c
                WHERE (%d = 0 OR EXISTS (
                        SELECT 1 FROM %i b
                        WHERE (b.customer_id = c.id OR ((b.customer_id IS NULL OR b.customer_id = 0) AND b.customer_email = c.email))
                            AND ( (b.booking_date IS NOT NULL AND b.booking_date BETWEEN %s AND %s) OR (DATE(b.start_at_utc) BETWEEN %s AND %s) )
                    ))
                    AND (%s = '' OR c.name LIKE %s OR c.email LIKE %s OR c.phone LIKE %s)
                ORDER BY c.name ASC, c.id ASC
                LIMIT %d OFFSET %d",
                $this->table(),
                $by_date,
                $this->bookings_table(),
                $start_date,
                $end_date,
                $start_date,
                $end_date,
                $search,
                $like,
                $like,
                $like,
                $limit,
                $offset
            ),
            ARRAY_A
        );

        return array(
            'rows'  => is_array( $rows ) ? $rows : array(),
            'total' => $total,
        );
    }
}
