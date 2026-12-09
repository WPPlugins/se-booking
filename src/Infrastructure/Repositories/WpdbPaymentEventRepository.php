<?php
/**
 * Wpdb payment event repository.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Infrastructure\Repositories;

use SEBookingPro\Domain\Repositories\PaymentEventRepositoryInterface;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Repository for the plugin's own payment events table.
 *
 * All queries here target the plugin's custom tables ({prefix}se_booking_*),
 * for which WordPress offers no API, so $wpdb is used directly. Every query
 * is passed through $wpdb->prepare() with %i for table names. Results are not
 * object-cached so admin edits are visible immediately; the per-line
 * phpcs:ignore comments refer to this note.
 */
class WpdbPaymentEventRepository implements PaymentEventRepositoryInterface {
    /**
     * Payment events table name.
     *
     * @return string
     */
    private function table() {
        global $wpdb;
        return $wpdb->prefix . 'se_booking_payment_events';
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
    public function find_by_provider_event_id( $provider, $provider_event_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, booking_id, provider, event_type, provider_event_id, created_at_utc FROM %i WHERE provider = %s AND provider_event_id = %s LIMIT 1",
                $this->table(),
                sanitize_key( (string) $provider ),
                sanitize_text_field( (string) $provider_event_id )
            ),
            ARRAY_A
        );
        return is_array( $row ) ? $row : null;
    }

    /**
     * {@inheritDoc}
     */
    public function get_for_booking( $booking_id ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, booking_id, provider, event_type, provider_event_id, created_at_utc
                FROM %i
                WHERE booking_id = %d
                ORDER BY id ASC",
                $this->table(),
                (int) $booking_id
            ),
            ARRAY_A
        );

        return is_array( $rows ) ? $rows : array();
    }
}

