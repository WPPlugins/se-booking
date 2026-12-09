<?php
/**
 * Wpdb service hours repository.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Infrastructure\Repositories;

use SEBookingPro\Domain\Repositories\ServiceHoursRepositoryInterface;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Repository for the plugin's own service hours table.
 *
 * All queries here target the plugin's custom tables ({prefix}se_booking_*),
 * for which WordPress offers no API, so $wpdb is used directly. Every query
 * is passed through $wpdb->prepare() with %i for table names. Results are not
 * object-cached so admin edits are visible immediately; the per-line
 * phpcs:ignore comments refer to this note.
 */
class WpdbServiceHoursRepository implements ServiceHoursRepositoryInterface {
    /**
     * Hours table name.
     *
     * @return string
     */
    private function table() {
        global $wpdb;
        return $wpdb->prefix . 'se_booking_service_hours';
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
    public function get_by_service_and_weekday( $service_id, $weekday ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $row = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM %i WHERE service_id = %d AND weekday = %d LIMIT 1", $this->table(), $service_id, $weekday ),
            ARRAY_A
        );

        return is_array( $row ) ? $row : null;
    }
}

