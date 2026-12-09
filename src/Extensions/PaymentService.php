<?php
/**
 * Core-owned payment event and confirmation authority.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Extensions;

use SEBookingPro\Domain\Repositories\PaymentEventRepositoryInterface;
use SEBookingPro\Domain\Services\BookingService;
use SEBookingPro\Infrastructure\Repositories\WpdbPaymentEventRepository;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PaymentService {
    /** @var BookingService */
    private $bookings;
    /** @var PaymentEventRepositoryInterface */
    private $events;

    public function __construct( BookingService $bookings, PaymentEventRepositoryInterface $events = null ) {
        $this->bookings = $bookings;
        $this->events   = $events ?: new WpdbPaymentEventRepository();
    }

    /** @return array<string,mixed>|WP_Error */
    public function record_attempt( $provider, $booking_id, $provider_attempt_id, array $metadata = array(), $checkout_token = '' ) {
        $booking = $this->payable_booking( $provider, $booking_id, $checkout_token );
        if ( is_wp_error( $booking ) ) {
            return $booking;
        }
        return $this->record_event( $provider, $booking_id, 'attempt_created', $provider_attempt_id, $metadata );
    }

    /** @return array<string,mixed>|WP_Error */
    public function record_event( $provider, $booking_id, $event_type, $provider_event_id, array $metadata = array() ) {
        $provider          = sanitize_key( (string) $provider );
        $event_type        = sanitize_key( (string) $event_type );
        $provider_event_id = sanitize_text_field( (string) $provider_event_id );
        $booking_id        = (int) $booking_id;
        if ( '' === $provider || '' === $event_type || '' === $provider_event_id ) {
            return new WP_Error( 'invalid_payment_event', __( 'Payment event is invalid.', 'se-booking' ) );
        }
        if ( $this->events->find_by_provider_event_id( $provider, $provider_event_id ) ) {
            return array( 'idempotent' => true, 'booking_id' => $booking_id );
        }
        if ( $booking_id > 0 && ! $this->provider_matches_booking( $provider, $booking_id ) ) {
            return new WP_Error( 'payment_provider_mismatch', __( 'Payment provider does not match this booking.', 'se-booking' ) );
        }
        $event_id = $this->events->insert(
            array(
                'booking_id'        => $booking_id > 0 ? $booking_id : null,
                'provider'          => $provider,
                'event_type'        => $event_type,
                'provider_event_id' => $provider_event_id,
                'payload_json'      => wp_json_encode( $this->sanitize_metadata( $metadata ) ),
                'created_at_utc'    => gmdate( 'Y-m-d H:i:s' ),
            ),
            array( '%d', '%s', '%s', '%s', '%s', '%s' )
        );
        if ( $event_id <= 0 ) {
            return new WP_Error( 'payment_event_not_recorded', __( 'Payment event could not be recorded.', 'se-booking' ) );
        }
        $event = array( 'id' => $event_id, 'booking_id' => $booking_id, 'provider' => $provider, 'event_type' => $event_type, 'provider_event_id' => $provider_event_id );
        do_action( 'se_booking_pro_payment_event_recorded', $event, $booking_id > 0 ? $this->bookings->get_booking( $booking_id ) : null );
        return $event;
    }

    /** @return true|WP_Error */
    public function confirm_paid( $provider, $booking_id, $transaction_id, $amount, $currency, array $metadata = array(), $checkout_token = '' ) {
        $booking = $this->payable_booking( $provider, $booking_id, $checkout_token );
        if ( is_wp_error( $booking ) ) {
            return $booking;
        }
        $stored = $this->stored_amount_and_currency( $booking );
        if ( strtoupper( $stored['currency'] ) !== strtoupper( sanitize_text_field( (string) $currency ) ) || abs( (float) $stored['amount'] - (float) $amount ) > 0.01 ) {
            return new WP_Error( 'payment_amount_mismatch', __( 'Payment amount or currency does not match the booking.', 'se-booking' ) );
        }
        $event = $this->record_event( $provider, $booking_id, 'payment_confirmed', $transaction_id, $metadata );
        if ( is_wp_error( $event ) ) {
            return $event;
        }
        if ( ! empty( $event['idempotent'] ) || 'paid' === sanitize_key( (string) ( $booking['payment_status'] ?? '' ) ) ) {
            return true;
        }
        return $this->bookings->mark_payment_paid( $booking_id, $provider );
    }

    /** @return true|WP_Error */
    public function mark_refunded( $provider, $booking_id, $provider_event_id, array $metadata = array() ) {
        if ( ! $this->provider_matches_booking( $provider, $booking_id ) ) {
            return new WP_Error( 'payment_provider_mismatch', __( 'Payment provider does not match this booking.', 'se-booking' ) );
        }
        $event = $this->record_event( $provider, $booking_id, 'payment_refunded', $provider_event_id, $metadata );
        if ( is_wp_error( $event ) || ! empty( $event['idempotent'] ) ) {
            return is_wp_error( $event ) ? $event : true;
        }
        return $this->bookings->mark_payment_refunded( $booking_id );
    }

    /** @return array<string,mixed>|WP_Error */
    private function payable_booking( $provider, $booking_id, $checkout_token ) {
        $booking_id = (int) $booking_id;
        $booking    = $this->bookings->get_booking( $booking_id );
        if ( ! is_array( $booking ) ) {
            return new WP_Error( 'booking_not_found', __( 'Booking not found.', 'se-booking' ) );
        }
        if ( ! $this->provider_matches_booking( $provider, $booking_id ) || 'cancelled' === sanitize_key( (string) $booking['status'] ) ) {
            return new WP_Error( 'payment_provider_mismatch', __( 'Payment cannot be applied to this booking.', 'se-booking' ) );
        }
        if ( $this->bookings->is_zero_total_booking( $booking ) || 'not_required' === sanitize_key( (string) ( $booking['payment_status'] ?? '' ) ) ) {
            return new WP_Error( 'payment_not_required', __( 'Payment is not required for this booking.', 'se-booking' ) );
        }
        $status = sanitize_key( (string) ( $booking['status'] ?? '' ) );
        if ( ! in_array( $status, array( 'pending', 'confirmed' ), true ) ) {
            return new WP_Error( 'booking_not_payable', __( 'Booking is not payable.', 'se-booking' ) );
        }
        if ( 'pending' === $status && strtotime( (string) ( $booking['lock_expires_at_utc'] ?? '' ) . ' UTC' ) <= time() ) {
            return new WP_Error( 'lock_expired', __( 'Booking lock has expired.', 'se-booking' ) );
        }
        if ( '' !== (string) $checkout_token && ! $this->bookings->validate_checkout_token( $booking_id, $checkout_token ) ) {
            return new WP_Error( 'invalid_checkout_token', __( 'Checkout session is invalid or expired.', 'se-booking' ) );
        }
        return $booking;
    }

    /** @return bool */
    private function provider_matches_booking( $provider, $booking_id ) {
        $booking = $this->bookings->get_booking( (int) $booking_id );
        return is_array( $booking ) && sanitize_key( (string) $provider ) === sanitize_key( (string) ( $booking['payment_method'] ?? '' ) );
    }

    /** @return array{amount:string,currency:string} */
    private function stored_amount_and_currency( array $booking ) {
        $snapshot = $booking['financial_snapshot'] ?? null;
        if ( is_array( $snapshot ) && isset( $snapshot['amounts']['grand_total'], $snapshot['currency'] ) ) {
            return array( 'amount' => (string) $snapshot['amounts']['grand_total'], 'currency' => (string) $snapshot['currency'] );
        }
        return array( 'amount' => (string) ( $booking['total'] ?? '0.00' ), 'currency' => (string) ( $booking['currency'] ?? '' ) );
    }

    /** @return array<string,mixed> */
    private function sanitize_metadata( array $metadata ) {
        $safe = array();
        foreach ( $metadata as $key => $value ) {
            $key = sanitize_key( (string) $key );
            if ( '' === $key || false !== strpos( $key, 'secret' ) || false !== strpos( $key, 'token' ) || false !== strpos( $key, 'authorization' ) ) { continue; }
            if ( is_scalar( $value ) ) { $safe[ $key ] = substr( sanitize_text_field( (string) $value ), 0, 500 ); }
        }
        return $safe;
    }
}
