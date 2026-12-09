<?php
/**
 * Wpdb location repository.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Infrastructure\Repositories;

use SEBookingPro\Domain\Repositories\LocationRepositoryInterface;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Repository for the plugin's own locations table.
 *
 * All queries here target the plugin's custom tables ({prefix}se_booking_*),
 * for which WordPress offers no API, so $wpdb is used directly. Every query
 * is passed through $wpdb->prepare() with %i for table names. Results are not
 * object-cached so admin edits are visible immediately; the per-line
 * phpcs:ignore comments refer to this note.
 */
class WpdbLocationRepository implements LocationRepositoryInterface {
    /**
     * Locations table name.
     *
     * @return string
     */
    private function table() {
        global $wpdb;
        return $wpdb->prefix . 'se_booking_locations';
    }

    /**
     * Services table name.
     *
     * @return string
     */
    private function services_table() {
        global $wpdb;
        return $wpdb->prefix . 'se_booking_services';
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
    public function findPrimary() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $row = $wpdb->get_row(
            $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC LIMIT 1', $this->table() ),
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
        $value = sanitize_text_field( (string) $email );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $row   = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                FROM %i
                WHERE name = %s OR address = %s OR city = %s OR country = %s
                ORDER BY id DESC
                LIMIT 1",
                $this->table(),
                $value,
                $value,
                $value,
                $value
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
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT DISTINCT l.*
                FROM %i l
                INNER JOIN %i s ON s.location_id = l.id
                WHERE s.id = %d
                ORDER BY l.name ASC",
                $this->table(),
                $this->services_table(),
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
                "SELECT DISTINCT l.*
                FROM %i l
                INNER JOIN %i b ON b.location_id = l.id
                WHERE (
                    (b.booking_date IS NOT NULL AND b.booking_date BETWEEN %s AND %s)
                    OR (DATE(b.start_at_utc) BETWEEN %s AND %s)
                )
                ORDER BY l.name ASC",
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
