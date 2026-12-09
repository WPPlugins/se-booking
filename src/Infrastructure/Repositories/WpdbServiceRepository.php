<?php
/**
 * Wpdb service repository.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Infrastructure\Repositories;

use SEBookingPro\Domain\Repositories\ServiceRepositoryInterface;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Repository for the plugin's own services table.
 *
 * All queries here target the plugin's custom tables ({prefix}se_booking_*),
 * for which WordPress offers no API, so $wpdb is used directly. Every query
 * is passed through $wpdb->prepare() with %i for table names. Results are not
 * object-cached so admin edits are visible immediately; the per-line
 * phpcs:ignore comments refer to this note.
 */
class WpdbServiceRepository implements ServiceRepositoryInterface {
    /**
     * Services table name.
     *
     * @return string
     */
    private function table() {
        global $wpdb;
        return $wpdb->prefix . 'se_booking_services';
    }

    /**
     * {@inheritDoc}
     */
    public function count_all() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $this->table() ) );
    }

    /**
     * {@inheritDoc}
     */
    public function insert( array $data, array $format = array() ) {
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
    public function get_enabled_ordered_by_name() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE is_enabled = 1 ORDER BY name ASC', $this->table() ), ARRAY_A );
        return is_array( $rows ) ? $rows : array();
    }

    /**
     * {@inheritDoc}
     */
    public function get_by_id( $service_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d LIMIT 1", $this->table(), $service_id ), ARRAY_A );

        return is_array( $row ) ? $row : null;
    }

    /**
     * {@inheritDoc}
     */
    public function get_name_by_id( $service_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT name FROM %i WHERE id = %d LIMIT 1", $this->table(), $service_id ), ARRAY_A );

        return is_array( $row ) ? (string) $row['name'] : null;
    }

    /**
     * {@inheritDoc}
     */
    public function count_by_location( $location_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE location_id = %d',
                $this->table(),
                (int) $location_id
            )
        );
    }
}
