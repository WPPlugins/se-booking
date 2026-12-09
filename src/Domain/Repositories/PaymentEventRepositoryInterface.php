<?php
/**
 * Payment event repository contract.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Domain\Repositories;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

interface PaymentEventRepositoryInterface {
    /**
     * Insert payment event row.
     *
     * @param array<string,mixed> $data Row data.
     * @param array<int,string>   $format Insert format.
     * @return int
     */
    public function insert( array $data, array $format = array() );

    /**
     * Find an event by provider and immutable provider event ID.
     *
     * @param string $provider Provider ID.
     * @param string $provider_event_id Provider event ID.
     * @return array<string,mixed>|null
     */
    public function find_by_provider_event_id( $provider, $provider_event_id );

    /**
     * Get safe payment-event metadata for one booking.
     *
     * Provider payloads are deliberately excluded from this addon-facing read.
     *
     * @param int $booking_id Booking ID.
     * @return array<int,array<string,mixed>>
     */
    public function get_for_booking( $booking_id );
}

