<?php
/**
 * Wpdb booking repository.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Infrastructure\Repositories;

use SEBookingPro\Domain\Repositories\BookingRepositoryInterface;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Repository for the plugin's own bookings table.
 *
 * All queries here target the plugin's custom tables ({prefix}se_booking_*),
 * for which WordPress offers no API, so $wpdb is used directly. Every query
 * is passed through $wpdb->prepare() with %i for table names. Results are not
 * object-cached because booking data (availability, conflicts, locks) must
 * always be read fresh; the per-line phpcs:ignore comments refer to this note.
 */
class WpdbBookingRepository implements BookingRepositoryInterface {
    /**
     * Bookings table name.
     *
     * @return string
     */
    private function table() {
        global $wpdb;
        return $wpdb->prefix . 'se_booking_bookings';
    }

    /**
     * {@inheritDoc}
     */
    public function begin_transaction() {
        global $wpdb;
        $wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control for custom-table writes.
    }

    /**
     * {@inheritDoc}
     */
    public function commit() {
        global $wpdb;
        $wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control for custom-table writes.
    }

    /**
     * {@inheritDoc}
     */
    public function rollback() {
        global $wpdb;
        $wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control for custom-table writes.
    }

    /**
     * {@inheritDoc}
     */
    public function find_active_conflict_for_update( $service_id, $resource_id, $now_utc, $end_at_utc, $start_at_utc ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        return $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id
                FROM %i
                WHERE service_id = %d
                    AND (%d = 0 OR resource_id = %d)
                    AND status IN ('confirmed','pending')
                    AND (status != 'pending' OR lock_expires_at_utc IS NULL OR lock_expires_at_utc > %s)
                    AND start_at_utc < %s
                    AND end_at_utc > %s
                LIMIT 1 FOR UPDATE",
                $this->table(),
                $service_id,
                (int) $resource_id,
                (int) $resource_id,
                $now_utc,
                $end_at_utc,
                $start_at_utc
            )
        );
    }

    /**
     * {@inheritDoc}
     */
    public function has_active_conflict( $service_id, $resource_id, $start_at_utc, $end_at_utc, $exclude_booking_id = 0 ) {
        global $wpdb;
        $now = gmdate( 'Y-m-d H:i:s' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $exists = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id
                FROM %i
                WHERE service_id = %d
                    AND resource_id = %d
                    AND id != %d
                    AND status IN ('confirmed','pending')
                    AND (status != 'pending' OR lock_expires_at_utc IS NULL OR lock_expires_at_utc > %s)
                    AND start_at_utc < %s
                    AND end_at_utc > %s
                LIMIT 1",
                $this->table(),
                $service_id,
                $resource_id,
                (int) $exclude_booking_id,
                $now,
                $end_at_utc,
                $start_at_utc
            )
        );
        return empty( $exists );
    }

    /**
     * {@inheritDoc}
     */
    public function count_active_resource_conflicts( $service_id, $resource_id, $start_at_utc, $end_at_utc, $exclude_booking_id = 0 ) {
        global $wpdb;
        $now = gmdate( 'Y-m-d H:i:s' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                FROM %i
                WHERE service_id = %d
                    AND (%d = 0 OR resource_id = %d)
                    AND id != %d
                    AND status IN ('confirmed','pending')
                    AND (status != 'pending' OR lock_expires_at_utc IS NULL OR lock_expires_at_utc > %s)
                    AND start_at_utc < %s
                    AND end_at_utc > %s",
                $this->table(),
                (int) $service_id,
                (int) $resource_id,
                (int) $resource_id,
                (int) $exclude_booking_id,
                $now,
                (string) $end_at_utc,
                (string) $start_at_utc
            )
        );
    }

    /**
     * {@inheritDoc}
     */
    public function count_active_staff_conflicts( $staff_id, $start_at_utc, $end_at_utc, $exclude_booking_id = 0 ) {
        global $wpdb;
        $now = gmdate( 'Y-m-d H:i:s' );

        if ( (int) $staff_id <= 0 ) {
            return 0;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                FROM %i
                WHERE staff_id = %d
                    AND id != %d
                    AND status IN ('confirmed','pending')
                    AND (status != 'pending' OR lock_expires_at_utc IS NULL OR lock_expires_at_utc > %s)
                    AND start_at_utc < %s
                    AND end_at_utc > %s",
                $this->table(),
                (int) $staff_id,
                (int) $exclude_booking_id,
                $now,
                (string) $end_at_utc,
                (string) $start_at_utc
            )
        );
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
    public function update_by_id( $booking_id, array $data, array $format, array $where_format = array( '%d' ) ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $updated = $wpdb->update(
            $this->table(),
            $data,
            array( 'id' => (int) $booking_id ),
            $format,
            $where_format
        );

        return false !== $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function expire_pending_before( $now_utc ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i
                SET status = 'expired', lock_expires_at_utc = NULL, updated_at_utc = %s
                WHERE status = 'pending'
                    AND lock_expires_at_utc IS NOT NULL
                    AND lock_expires_at_utc < %s",
                $this->table(),
                $now_utc,
                $now_utc
            )
        );
    }

    /**
     * {@inheritDoc}
     */
    public function get_pending_expired_before( $now_utc ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE status = 'pending' AND lock_expires_at_utc IS NOT NULL AND lock_expires_at_utc < %s ORDER BY id ASC",
                $this->table(),
                $now_utc
            ),
            ARRAY_A
        );
        return is_array( $rows ) ? $rows : array();
    }

    /**
     * {@inheritDoc}
     */
    public function expire_pending_by_id( $booking_id, $now_utc ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $updated = $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET status = 'expired', lifecycle_status = 'expired', lock_expires_at_utc = NULL, updated_at_utc = %s WHERE id = %d AND status = 'pending' AND lock_expires_at_utc IS NOT NULL AND lock_expires_at_utc < %s",
                $this->table(),
                $now_utc,
                (int) $booking_id,
                $now_utc
            )
        );
        return 1 === (int) $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function get_for_local_date( $date_local, $staff_id = 0, $service_id = 0, $status = '' ) {
        return $this->get_for_local_date_range( $date_local, $date_local, $staff_id, $service_id, $status );
    }

    /**
     * {@inheritDoc}
     */
    private function local_date_range_filter( $date_from, $date_to, $staff_id = 0, $service_id = 0, $status = '' ) {
        try {
			$utc_timezone   = new \DateTimeZone( 'UTC' );
			$utc_start      = new \DateTimeImmutable( (string) $date_from . ' 00:00:00', $utc_timezone );
			$utc_end        = new \DateTimeImmutable( (string) $date_to . ' 00:00:00', $utc_timezone );
			$utc_end        = $utc_end->modify( '+1 day' );
			$utc_start      = $utc_start->format( 'Y-m-d H:i:s' );
			$utc_end        = $utc_end->format( 'Y-m-d H:i:s' );
        } catch ( \Exception $exception ) {
            $utc_start = (string) $date_from . ' 00:00:00';
            $utc_end   = gmdate( 'Y-m-d H:i:s', strtotime( (string) $date_to . ' +1 day' ) );
        }

        // Bind values for the fixed WHERE clause in get_for_local_date_range() and
        // count_for_local_date_range(). The staff, service and status filters are
        // skipped when 0 / '' is bound (each of those values is bound twice by the callers).
        $status     = sanitize_key( (string) $status );
        $service_id = max( 0, (int) $service_id );
        $staff_id   = max( 0, (int) $staff_id );

        return array(
            'date_from'  => (string) $date_from,
            'date_to'    => (string) $date_to,
            'utc_start'  => $utc_start,
            'utc_end'    => $utc_end,
            'staff_id'   => $staff_id,
            'service_id' => $service_id,
            'status'     => $status,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function get_for_local_date_range( $date_from, $date_to, $staff_id = 0, $service_id = 0, $status = '', $limit = 0, $offset = 0 ) {
        global $wpdb;

        $filter = $this->local_date_range_filter( $date_from, $date_to, $staff_id, $service_id, $status );

        $limit  = max( 0, (int) $limit );
        $offset = max( 0, (int) $offset );
        if ( $limit > 0 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT b.id, b.booking_number, b.booking_uid, b.verification_token, b.service_id, s.name AS service_name, b.resource_id, r.label AS resource_label, b.staff_id, st.name AS staff_name,
                        b.location_id, l.name AS location_name, b.customer_name, b.customer_email, b.booking_date, b.start_time, b.end_time, b.display_timezone, l.timezone AS location_timezone, b.status,
                        b.lifecycle_status, b.checkin_status, b.payment_status, b.payment_method, b.total, b.currency
                    FROM %i b
                    LEFT JOIN %i s ON s.id = b.service_id
                    LEFT JOIN %i r ON r.id = b.resource_id
                    LEFT JOIN %i st ON st.id = b.staff_id
                    LEFT JOIN %i l ON l.id = b.location_id
                    WHERE b.status <> 'expired'
                        AND ( (b.booking_date IS NOT NULL AND b.booking_date BETWEEN %s AND %s) OR (b.booking_date IS NULL AND b.start_at_utc >= %s AND b.start_at_utc < %s) )
                        AND (%d = 0 OR b.staff_id = %d)
                        AND (%d = 0 OR b.service_id = %d)
                        AND (%s = '' OR COALESCE(NULLIF(b.lifecycle_status, ''), b.status) = %s)
                    ORDER BY b.booking_date ASC, b.start_time ASC, b.start_at_utc ASC, b.id ASC
                    LIMIT %d OFFSET %d",
                    $this->table(),
                    $wpdb->prefix . 'se_booking_services',
                    $wpdb->prefix . 'se_booking_service_resources',
                    $wpdb->prefix . 'se_booking_staff',
                    $wpdb->prefix . 'se_booking_locations',
                    $filter['date_from'],
                    $filter['date_to'],
                    $filter['utc_start'],
                    $filter['utc_end'],
                    $filter['staff_id'],
                    $filter['staff_id'],
                    $filter['service_id'],
                    $filter['service_id'],
                    $filter['status'],
                    $filter['status'],
                    $limit,
                    $offset
                ),
                ARRAY_A
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT b.id, b.booking_number, b.booking_uid, b.verification_token, b.service_id, s.name AS service_name, b.resource_id, r.label AS resource_label, b.staff_id, st.name AS staff_name,
                        b.location_id, l.name AS location_name, b.customer_name, b.customer_email, b.booking_date, b.start_time, b.end_time, b.display_timezone, l.timezone AS location_timezone, b.status,
                        b.lifecycle_status, b.checkin_status, b.payment_status, b.payment_method, b.total, b.currency
                    FROM %i b
                    LEFT JOIN %i s ON s.id = b.service_id
                    LEFT JOIN %i r ON r.id = b.resource_id
                    LEFT JOIN %i st ON st.id = b.staff_id
                    LEFT JOIN %i l ON l.id = b.location_id
                    WHERE b.status <> 'expired'
                        AND ( (b.booking_date IS NOT NULL AND b.booking_date BETWEEN %s AND %s) OR (b.booking_date IS NULL AND b.start_at_utc >= %s AND b.start_at_utc < %s) )
                        AND (%d = 0 OR b.staff_id = %d)
                        AND (%d = 0 OR b.service_id = %d)
                        AND (%s = '' OR COALESCE(NULLIF(b.lifecycle_status, ''), b.status) = %s)
                    ORDER BY b.booking_date ASC, b.start_time ASC, b.start_at_utc ASC, b.id ASC",
                    $this->table(),
                    $wpdb->prefix . 'se_booking_services',
                    $wpdb->prefix . 'se_booking_service_resources',
                    $wpdb->prefix . 'se_booking_staff',
                    $wpdb->prefix . 'se_booking_locations',
                    $filter['date_from'],
                    $filter['date_to'],
                    $filter['utc_start'],
                    $filter['utc_end'],
                    $filter['staff_id'],
                    $filter['staff_id'],
                    $filter['service_id'],
                    $filter['service_id'],
                    $filter['status'],
                    $filter['status']
                ),
                ARRAY_A
            );
        }

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * {@inheritDoc}
     */
    public function count_for_local_date_range( $date_from, $date_to, $staff_id = 0, $service_id = 0, $status = '' ) {
        global $wpdb;

        $filter = $this->local_date_range_filter( $date_from, $date_to, $staff_id, $service_id, $status );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM %i b
                WHERE b.status <> 'expired'
                    AND ( (b.booking_date IS NOT NULL AND b.booking_date BETWEEN %s AND %s) OR (b.booking_date IS NULL AND b.start_at_utc >= %s AND b.start_at_utc < %s) )
                    AND (%d = 0 OR b.staff_id = %d)
                    AND (%d = 0 OR b.service_id = %d)
                    AND (%s = '' OR COALESCE(NULLIF(b.lifecycle_status, ''), b.status) = %s)",
                $this->table(),
                $filter['date_from'],
                $filter['date_to'],
                $filter['utc_start'],
                $filter['utc_end'],
                $filter['staff_id'],
                $filter['staff_id'],
                $filter['service_id'],
                $filter['service_id'],
                $filter['status'],
                $filter['status']
            )
        );
    }

    /**
     * {@inheritDoc}
     */
    public function get_by_id( $booking_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $row = $wpdb->get_row(
            $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1', $this->table(), $booking_id ),
            ARRAY_A
        );

        return is_array( $row ) ? $row : null;
    }

    /**
     * {@inheritDoc}
     */
    public function get_id_by_uid_and_verification_token( $booking_uid, $verification_token ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT id FROM %i WHERE booking_uid = %s AND verification_token = %s LIMIT 1',
                $this->table(),
                $booking_uid,
                $verification_token
            ),
            ARRAY_A
        );

        return is_array( $row ) ? (int) $row['id'] : 0;
    }

    /**
     * {@inheritDoc}
     */
    public function get_for_privacy_export( $email_address, $limit, $offset ) {
        global $wpdb;
        $locations_table = $wpdb->prefix . 'se_booking_locations';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT b.id, b.booking_number, b.customer_name, b.customer_phone, b.notes, b.status, b.start_at_utc, b.end_at_utc, b.total, b.currency,
                        b.location_id, COALESCE(l.name, '') AS location_name, b.booking_date, b.start_time, b.end_time,
                        b.display_timezone, l.timezone AS location_timezone
                FROM %i b
                LEFT JOIN %i l ON l.id = b.location_id
                WHERE b.customer_email = %s
                ORDER BY b.id DESC
                LIMIT %d OFFSET %d",
                $this->table(),
                $locations_table,
                $email_address,
                $limit,
                $offset
            ),
            ARRAY_A
        );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * {@inheritDoc}
     */
    public function get_ids_for_privacy_erase( $email_address, $limit, $offset ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $ids = $wpdb->get_col(
            $wpdb->prepare(
                'SELECT id
                FROM %i
                WHERE customer_email = %s
                ORDER BY id DESC
                LIMIT %d OFFSET %d',
                $this->table(),
                $email_address,
                $limit,
                $offset
            )
        );

        return is_array( $ids ) ? $ids : array();
    }

    /**
     * {@inheritDoc}
     */
    public function anonymize_customer( $booking_id, $updated_at_utc ) {
        global $wpdb;
        // The customer's free-text notes and the link to the customer record go
        // too, and so do the guests they named on the booking.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $updated = $wpdb->update(
            $this->table(),
            array(
                'customer_name'  => '',
                'customer_email' => '',
                'customer_phone' => '',
                'notes'          => null,
                'customer_id'    => null,
                'updated_at_utc' => $updated_at_utc,
            ),
            array( 'id' => (int) $booking_id ),
            array( '%s', '%s', '%s', '%s', '%d', '%s' ),
            array( '%d' )
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET full_name = '', email = NULL, phone = NULL WHERE booking_id = %d",
                $this->guests_table(),
                (int) $booking_id
            )
        );

        return false !== $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function anonymize_guests_by_email( $email_address ) {
        global $wpdb;
        if ( '' === (string) $email_address ) {
            return 0;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        $updated = $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET full_name = '', email = NULL, phone = NULL WHERE email = %s",
                $this->guests_table(),
                (string) $email_address
            )
        );

        return false === $updated ? 0 : (int) $updated;
    }

    /**
     * Guests table name.
     *
     * @return string
     */
    private function guests_table() {
        global $wpdb;
        return $wpdb->prefix . 'se_booking_guests';
    }

    /**
     * {@inheritDoc}
     */
    public function count_by_staff( $staff_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, see class docblock.
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE staff_id = %d',
                $this->table(),
                (int) $staff_id
            )
        );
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
