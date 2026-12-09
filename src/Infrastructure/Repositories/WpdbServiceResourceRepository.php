<?php
/**
 * Wpdb service resource repository.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Infrastructure\Repositories;

use SEBookingPro\Domain\Repositories\ServiceResourceRepositoryInterface;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Repository for the plugin's own service resources table.
 *
 * All queries here target the plugin's custom tables ({prefix}se_booking_*),
 * for which WordPress offers no API, so $wpdb is used directly. Every query
 * is passed through $wpdb->prepare() with %i for table names. Results are not
 * object-cached so admin edits are visible immediately; the per-line
 * phpcs:ignore comments refer to this note.
 */
class WpdbServiceResourceRepository implements ServiceResourceRepositoryInterface {
    /**
     * Resources table name.
     *
     * @return string
     */
    private function table() {
        global $wpdb;
        return $wpdb->prefix . 'se_booking_service_resources';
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
    public function get_enabled_by_service_id( $service_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE service_id = %d AND is_enabled = 1 ORDER BY sort_order ASC, id ASC",
                $this->table(),
                $service_id
            ),
            ARRAY_A
        );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * {@inheritDoc}
     */
    public function get_label_by_id( $resource_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT label FROM %i WHERE id = %d LIMIT 1", $this->table(), $resource_id ), ARRAY_A );

        return is_array( $row ) ? (string) $row['label'] : null;
    }
}

