<?php
/**
 * Wpdb staff repository.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Infrastructure\Repositories;

use SEBookingPro\Domain\Repositories\StaffRepositoryInterface;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Repository for the plugin's own staff table.
 *
 * All queries here target the plugin's custom tables ({prefix}se_booking_*),
 * for which WordPress offers no API, so $wpdb is used directly. Every query
 * is passed through $wpdb->prepare() with %i for table names. Results are not
 * object-cached so admin edits are visible immediately; the per-line
 * phpcs:ignore comments refer to this note.
 */
class WpdbStaffRepository implements StaffRepositoryInterface {
    /**
     * Staff table name.
     *
     * @return string
     */
    private function table() {
        global $wpdb;
        return $wpdb->prefix . 'se_booking_staff';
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
            $wpdb->prepare( "SELECT * FROM %i WHERE id = %d LIMIT 1", $this->table(), (int) $id ),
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
                "SELECT * FROM %i WHERE email = %s LIMIT 1",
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
    public function listByService( $service_id ) {
        global $wpdb;

        $service_id = (int) $service_id;

        // Filter in PHP rather than with MySQL-only FIND_IN_SET(), so the query
        // also runs on SQLite (WordPress Playground, the directory's Live Preview).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $rows = $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM %i WHERE services IS NOT NULL AND services <> '' ORDER BY name ASC", $this->table() ),
            ARRAY_A
        );

        if ( ! is_array( $rows ) ) {
            return array();
        }

        return array_values(
            array_filter(
                $rows,
                static function ( $row ) use ( $service_id ) {
                    $ids = json_decode( (string) ( $row['services'] ?? '' ), true );
                    if ( ! is_array( $ids ) ) {
                        $ids = explode( ',', str_replace( array( '[', ']', '"', ' ' ), '', (string) ( $row['services'] ?? '' ) ) );
                    }
                    return in_array( $service_id, array_map( 'intval', $ids ), true );
                }
            )
        );
    }

    /**
     * {@inheritDoc}
     */
    public function listByDateRange( $start_date, $end_date ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT DISTINCT s.*
                FROM %i s
                INNER JOIN %i b ON b.staff_id = s.id
                WHERE (
                    (b.booking_date IS NOT NULL AND b.booking_date BETWEEN %s AND %s)
                    OR (DATE(b.start_at_utc) BETWEEN %s AND %s)
                )
                ORDER BY s.name ASC",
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
    public function delete( $id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $deleted = $wpdb->delete(
            $this->table(),
            array( 'id' => (int) $id ),
            array( '%d' )
        );

        return false !== $deleted;
    }
}
