<?php
/**
 * Booking repository contract.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Domain\Repositories;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

interface BookingRepositoryInterface {
    /**
     * Start database transaction.
     *
     * @return void
     */
    public function begin_transaction();

    /**
     * Commit database transaction.
     *
     * @return void
     */
    public function commit();

    /**
     * Roll back database transaction.
     *
     * @return void
     */
    public function rollback();

    /**
     * Find conflicting booking row for update lock.
     *
     * @param int    $service_id Service ID.
     * @param int    $resource_id Resource ID, or 0 for any booking of the service.
     * @param string $now_utc Current UTC datetime.
     * @param string $end_at_utc End UTC datetime.
     * @param string $start_at_utc Start UTC datetime.
     * @return mixed
     */
    public function find_active_conflict_for_update( $service_id, $resource_id, $now_utc, $end_at_utc, $start_at_utc );

    /**
     * Check conflict for availability checks.
     *
     * @param int    $service_id Service ID.
     * @param int    $resource_id Resource ID.
     * @param string $start_at_utc Start UTC datetime.
     * @param string $end_at_utc End UTC datetime.
     * @param int    $exclude_booking_id Booking ID to exclude.
     * @return bool
     */
    public function has_active_conflict( $service_id, $resource_id, $start_at_utc, $end_at_utc, $exclude_booking_id = 0 );

    /**
     * Count overlapping active bookings for a service/resource window.
     *
     * @param int    $service_id Service ID.
     * @param int    $resource_id Resource ID, or 0 for any booking of the service.
     * @param string $start_at_utc Start UTC datetime.
     * @param string $end_at_utc End UTC datetime.
     * @param int    $exclude_booking_id Booking ID to exclude.
     * @return int
     */
    public function count_active_resource_conflicts( $service_id, $resource_id, $start_at_utc, $end_at_utc, $exclude_booking_id = 0 );

    /**
     * Count overlapping active bookings for a staff window.
     *
     * @param int    $staff_id Staff ID.
     * @param string $start_at_utc Start UTC datetime.
     * @param string $end_at_utc End UTC datetime.
     * @param int    $exclude_booking_id Booking ID to exclude.
     * @return int
     */
    public function count_active_staff_conflicts( $staff_id, $start_at_utc, $end_at_utc, $exclude_booking_id = 0 );

    /**
     * Insert booking row.
     *
     * @param array<string,mixed> $data Row data.
     * @param array<int,string>   $format Insert format.
     * @return int
     */
    public function insert( array $data, array $format = array() );

    /**
     * Update booking row by ID.
     *
     * @param int                 $booking_id Booking ID.
     * @param array<string,mixed> $data Row data.
     * @param array<int,string>   $format Update format.
     * @param array<int,string>   $where_format Where format.
     * @return bool
     */
    public function update_by_id( $booking_id, array $data, array $format, array $where_format = array( '%d' ) );

    /**
     * Expire pending bookings before timestamp.
     *
     * @param string $now_utc Current UTC datetime.
     * @return void
     */
    public function expire_pending_before( $now_utc );

    /**
     * Get pending bookings whose checkout lock has expired.
     *
     * @param string $now_utc Current UTC datetime.
     * @return array<int,array<string,mixed>>
     */
    public function get_pending_expired_before( $now_utc );

    /**
     * Atomically expire one still-pending booking.
     *
     * @param int    $booking_id Booking ID.
     * @param string $now_utc Current UTC datetime.
     * @return bool True only when the state change was persisted.
     */
    public function expire_pending_by_id( $booking_id, $now_utc );

    /**
     * Get booking rows for a local date.
     *
     * @param string $date_local Local date (Y-m-d).
     * @param int    $staff_id Optional staff ID filter.
     * @param int    $service_id Optional service ID filter.
     * @param string $status Optional lifecycle/status filter.
     * @return array<int,array<string,mixed>>
     */
    public function get_for_local_date( $date_local, $staff_id = 0, $service_id = 0, $status = '' );

    /**
     * Get booking rows for an inclusive local date range.
     *
     * @param string $date_from Local start date (Y-m-d).
     * @param string $date_to Local end date (Y-m-d).
     * @param int    $staff_id Optional staff ID filter.
     * @param int    $service_id Optional service ID filter.
     * @param string $status Optional lifecycle/status filter.
     * @return array<int,array<string,mixed>>
     */
    public function get_for_local_date_range( $date_from, $date_to, $staff_id = 0, $service_id = 0, $status = '', $limit = 0, $offset = 0 );

    /**
     * Count booking rows for an inclusive local date range.
     *
     * @param string $date_from Local start date (Y-m-d).
     * @param string $date_to Local end date (Y-m-d).
     * @param int    $staff_id Optional staff ID filter.
     * @param int    $service_id Optional service ID filter.
     * @param string $status Optional lifecycle/status filter.
     * @return int
     */
    public function count_for_local_date_range( $date_from, $date_to, $staff_id = 0, $service_id = 0, $status = '' );

    /**
     * Get booking row by ID.
     *
     * @param int $booking_id Booking ID.
     * @return array<string,mixed>|null
     */
    public function get_by_id( $booking_id );

    /**
     * Resolve booking ID by booking UID and verification token.
     *
     * @param string $booking_uid Booking UID.
     * @param string $verification_token Verification token.
     * @return int
     */
    public function get_id_by_uid_and_verification_token( $booking_uid, $verification_token );

    /**
     * Get rows for privacy exporter.
     *
     * @param string $email_address Email.
     * @param int    $limit Limit.
     * @param int    $offset Offset.
     * @return array<int,array<string,mixed>>
     */
    public function get_for_privacy_export( $email_address, $limit, $offset );

    /**
     * Get booking IDs for privacy eraser.
     *
     * @param string $email_address Email.
     * @param int    $limit Limit.
     * @param int    $offset Offset.
     * @return array<int,mixed>
     */
    public function get_ids_for_privacy_erase( $email_address, $limit, $offset );

    /**
     * Anonymize customer fields: name, email, phone, notes, the customer
     * record link, and the booking's guest rows.
     *
     * @param int    $booking_id Booking ID.
     * @param string $updated_at_utc Update timestamp.
     * @return bool
     */
    public function anonymize_customer( $booking_id, $updated_at_utc );

    /**
     * Anonymize guest rows that carry this email (guests on other people's bookings).
     *
     * @param string $email_address Email.
     * @return int Rows changed.
     */
    public function anonymize_guests_by_email( $email_address );

    /**
     * Count bookings by staff.
     *
     * @param int $staff_id Staff ID.
     * @return int
     */
    public function count_by_staff( $staff_id );

    /**
     * Count bookings by location.
     *
     * @param int $location_id Location ID.
     * @return int
     */
    public function count_by_location( $location_id );
}
