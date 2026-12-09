<?php
/**
 * Booking lifecycle service.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Domain\Services;

use SEBookingPro\Domain\Repositories\BookingRepositoryInterface;
use SEBookingPro\Domain\Repositories\CustomerRepositoryInterface;
use SEBookingPro\Extensions\PaymentProviderRegistry;
use SEBookingPro\Extensions\PricingService;
use SEBookingPro\Infrastructure\Repositories\WpdbBookingRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbCustomerRepository;
use SEBookingPro\Support\TimezoneDisplay;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BookingService {
    /**
     * Settings.
     *
     * @var SettingsService
     */
    private $settings;

    /**
     * Availability service.
     *
     * @var AvailabilityService
     */
    private $availability;

    /**
     * Email service.
     *
     * @var EmailService
     */
    private $email;

    /**
     * Booking repository.
     *
     * @var BookingRepositoryInterface
     */
    private $booking_repository;

    /**
     * Canonical pricing quote service.
     *
     * @var PricingService
     */
    private $pricing;

    /**
     * Customer repository.
     *
     * @var CustomerRepositoryInterface
     */
    private $customer_repository;

    /**
     * Payment provider registry, set once the core has built it.
     *
     * @var PaymentProviderRegistry|null
     */
    private $payment_providers = null;

    /**
     * Constructor.
     *
     * @param SettingsService $settings Settings.
     * @param EmailService    $email Email.
     * @param AvailabilityService|null                  $availability Availability service.
     * @param BookingRepositoryInterface|null           $booking_repository Booking repository.
     * @param CustomerRepositoryInterface|null          $customer_repository Customer repository.
     * @param PricingService|null                        $pricing Pricing service.
     */
    public function __construct(
        SettingsService $settings,
        EmailService $email,
        AvailabilityService $availability = null,
        BookingRepositoryInterface $booking_repository = null,
        CustomerRepositoryInterface $customer_repository = null,
        PricingService $pricing = null
    ) {
        $this->settings                   = $settings;
        $this->booking_repository         = $booking_repository ?: new WpdbBookingRepository();
        $this->pricing                    = $pricing ?: new PricingService();
        $this->customer_repository        = $customer_repository ?: new WpdbCustomerRepository();
        $this->availability               = $availability ?: new AvailabilityService( $settings, null, null, null, $this->booking_repository );
        $this->email                      = $email;
    }

    /**
     * Attach the payment provider registry used to resolve payment methods.
     *
     * @param PaymentProviderRegistry $payment_providers Registry.
     * @return void
     */
    public function set_payment_providers( PaymentProviderRegistry $payment_providers ) {
        $this->payment_providers = $payment_providers;
    }

    /**
     * Get availability service.
     *
     * @return AvailabilityService
     */
    public function availability() {
        return $this->availability;
    }

    /**
     * Generate available slots for a service/date.
     *
     * @param int    $service_id Service ID.
     * @param string $date_local Local date.
     * @param int    $participants Participants count.
     * @param int    $staff_id Staff ID.
     * @param int    $location_id Location ID.
     * @return array<string,mixed>|WP_Error
     */
    public function generate_slots( $service_id, $date_local, $participants = 1, $staff_id = 0, $location_id = 0 ) {
        return $this->availability->generate_slots( $service_id, $date_local, $participants, $staff_id, $location_id );
    }

    /**
     * Preview booking pricing.
     *
     * @param array<string,mixed> $payload Request payload.
     * @return array<string,mixed>|WP_Error
     */
    public function preview_pricing( array $payload ) {
        $service_id = (int) ( $payload['service_id'] ?? 0 );
		$location_id = (int) ( $payload['location_id'] ?? 0 );

        $window = $this->availability->validate_window(
            $service_id,
            (string) ( $payload['date'] ?? '' ),
            (string) ( $payload['start_time'] ?? '' ),
            (string) ( $payload['end_time'] ?? '' )
        );
        if ( is_wp_error( $window ) ) {
            return $window;
        }

        $service = $window['service'];
		$service_location_id = (int) ( $service['location_id'] ?? 0 );
		if ( $service_location_id <= 0 ) {
			return new WP_Error( 'invalid_service_location', __( 'Service is not assigned to a valid location.', 'se-booking' ) );
		}
		if ( $location_id > 0 && $location_id !== $service_location_id ) {
			return new WP_Error( 'invalid_location', __( 'Selected location does not match service.', 'se-booking' ) );
		}
		$location_id = $service_location_id;
        $party = $this->availability->resolve_participants( $service, $payload, 'preview' );
        if ( is_wp_error( $party ) ) {
            return $party;
        }
        $participants = (int) $party['participants_count'];

        $payment_settings = $this->settings->get_payment_settings();
        $quote = $this->pricing->quote(
            array(
                'service'            => $service,
                'service_id'         => $service_id,
				'location_id'        => $location_id,
                'date_local'         => (string) $window['date_local'],
                'slot_count'         => (int) $window['slot_count'],
                'participants_count' => $participants,
                'guests_count'       => (int) $party['guests_count'],
                'currency'           => (string) $payment_settings['currency'],
                'source'             => 'preview',
                'extensions'         => array(),
            )
        );
        if ( is_wp_error( $quote ) ) {
            return $quote;
        }

        $result = array(
            'service_id'         => $service_id,
            'slot_count'         => (int) $window['slot_count'],
            'participants_count' => $participants,
            'base_price'         => (float) $service['base_price'],
            'subtotal'           => (float) $quote['amounts']['base_subtotal'],
            'total'              => (float) $quote['amounts']['grand_total'],
            'currency'           => (string) $quote['currency'],
            'quote'              => $quote,
            'window'             => $window,
        );

        /**
         * Add fields to a pricing preview (POST /bookings/preview). Only new keys
         * are kept; the core fields and the quote cannot be changed here.
         *
         * @param array<string,mixed> $result Preview result.
         * @param array<string,mixed> $quote  Canonical quote.
         */
        $filtered = apply_filters( 'se_booking_pro_pricing_preview', $result, $quote );
        if ( is_array( $filtered ) ) {
            foreach ( $filtered as $key => $value ) {
                if ( is_string( $key ) && ! array_key_exists( $key, $result ) ) {
                    $result[ $key ] = $value;
                }
            }
        }

        return $result;
    }

    /**
     * Create pending booking with lock.
     *
     * @param array<string,mixed> $payload Input payload.
     * @return array<string,mixed>|WP_Error
     */
    public function create_pending_booking( array $payload ) {
        if ( ! $this->rate_limit_allows() ) {
            return new WP_Error( 'rate_limited', __( 'Too many attempts. Please wait and try again.', 'se-booking' ) );
        }

        $service_id       = (int) ( $payload['service_id'] ?? 0 );
        $resource_id      = (int) ( $payload['resource_id'] ?? 0 );
        $staff_id         = (int) ( $payload['staff_id'] ?? 0 );
        $location_id      = (int) ( $payload['location_id'] ?? 0 );
        $customer_name    = sanitize_text_field( (string) ( $payload['customer_name'] ?? '' ) );
        $customer_email   = sanitize_email( (string) ( $payload['customer_email'] ?? '' ) );
        $customer_phone   = sanitize_text_field( (string) ( $payload['customer_phone'] ?? '' ) );
        $notes            = sanitize_textarea_field( (string) ( $payload['notes'] ?? '' ) );
        $payment_method   = sanitize_key( (string) ( $payload['payment_method'] ?? '' ) );

        if ( '' === $customer_name ) {
            return new WP_Error( 'name_required', __( 'Customer name is required.', 'se-booking' ) );
        }
        if ( '' === $customer_email || ! is_email( $customer_email ) ) {
            return new WP_Error( 'email_required', __( 'Valid customer email is required.', 'se-booking' ) );
        }

        $window = $this->availability->validate_window(
            $service_id,
            (string) ( $payload['date'] ?? '' ),
            (string) ( $payload['start_time'] ?? '' ),
            (string) ( $payload['end_time'] ?? '' )
        );
        if ( is_wp_error( $window ) ) {
            return $window;
        }

        $service = $window['service'];
		$service_location_id = (int) ( $service['location_id'] ?? 0 );
		if ( $service_location_id <= 0 ) {
			return new WP_Error( 'invalid_service_location', __( 'Service is not assigned to a valid location.', 'se-booking' ) );
		}
        $party = $this->availability->resolve_participants( $service, $payload, 'create' );
        if ( is_wp_error( $party ) ) {
            return $party;
        }
        $participants_cnt = (int) $party['participants_count'];
        $guests_count     = (int) $party['guests_count'];

        $availability = $this->availability->check_availability(
            $service_id,
            $resource_id,
            (string) ( $payload['date'] ?? '' ),
            (string) ( $payload['start_time'] ?? '' ),
            (string) ( $payload['end_time'] ?? '' ),
            $participants_cnt,
            $staff_id
        );
        if ( is_wp_error( $availability ) ) {
            return $availability;
        }

        $window = $availability['window'];
        $service = $window['service'];
        if ( $resource_id <= 0 ) {
            $resource_id = (int) $availability['resource_id'];
        }

        if ( $location_id > 0 && $service_location_id !== $location_id ) {
            return new WP_Error( 'invalid_location', __( 'Selected location does not match service.', 'se-booking' ) );
        }
		$location_id = $service_location_id;

        if ( $staff_id <= 0 ) {
            $staff_id = $this->resolve_booking_staff_id(
                $service_id,
                (string) $window['date_local'],
                (string) $window['start_time_local'],
                (string) $window['end_time_local'],
                (string) $window['start_at_utc'],
                (string) $window['end_at_utc']
            );

            if ( is_wp_error( $staff_id ) ) {
                return $staff_id;
            }
        }

        $payment_settings = $this->settings->get_payment_settings();
        $quote = $this->pricing->quote(
            array(
                'service'            => $service,
                'service_id'         => $service_id,
				'location_id'        => $location_id,
                'date_local'         => (string) $window['date_local'],
                'slot_count'         => (int) $window['slot_count'],
                'participants_count' => $participants_cnt,
                'guests_count'       => $guests_count,
                'currency'           => (string) $payment_settings['currency'],
                'source'             => 'create',
                'extensions'         => array(),
            )
        );
        if ( is_wp_error( $quote ) ) {
            return $quote;
        }

        $booking_number = $this->generate_booking_number();
        $booking_uid    = $this->generate_booking_uid();
        $verify_token   = $this->generate_verification_token();
        $now            = gmdate( 'Y-m-d H:i:s' );
        $general        = $this->settings->get_general_settings();
        $lock_expires   = gmdate( 'Y-m-d H:i:s', time() + ( (int) $general['lock_duration_min'] * MINUTE_IN_SECONDS ) );
        $customer_id    = $this->resolve_customer_id( $customer_name, $customer_email, $customer_phone, $now );
        $is_no_payment_required = '0.00' === (string) ( $quote['amounts']['grand_total'] ?? '' );
        $payment_method         = $is_no_payment_required ? 'no_payment_required' : $this->normalize_payment_method( $payment_method );
        $is_pay_at_location     = ! $is_no_payment_required && 'pay_at_location' === $payment_method;
        $initial_status         = ( $is_pay_at_location || $is_no_payment_required ) ? 'confirmed' : 'pending';
        $lock_expires_value     = ( $is_pay_at_location || $is_no_payment_required ) ? '' : $lock_expires;
        $this->booking_repository->begin_transaction();

        try {
            $free_resources = $this->availability->available_resource_ids(
                $service,
                $window,
                array(
                    'source'      => 'lock',
                    'resource_id' => $resource_id,
                    'staff_id'    => $staff_id,
                )
            );

            if ( is_wp_error( $free_resources ) || ! in_array( $resource_id, $free_resources, true ) ) {
                $this->booking_repository->rollback();
                return is_wp_error( $free_resources ) ? $free_resources : new WP_Error( 'slot_unavailable', __( 'This time became unavailable during checkout.', 'se-booking' ) );
            }

            if ( $staff_id > 0 ) {
                $staff_conflicts = $this->booking_repository->count_active_staff_conflicts(
                    $staff_id,
                    (string) $window['start_at_utc'],
                    (string) $window['end_at_utc']
                );
                if ( $staff_conflicts > 0 ) {
                    $this->booking_repository->rollback();
                    return new WP_Error( 'staff_unavailable', __( 'Staff became unavailable during checkout.', 'se-booking' ) );
                }
            }

            $financial_snapshot = $this->build_financial_snapshot(
                $quote,
                array(
                    'service_id'         => $service_id,
                    'location_id'        => $location_id > 0 ? $location_id : 0,
                    'date_local'         => (string) $window['date_local'],
                    'slot_count'         => (int) $window['slot_count'],
                    'participants_count' => $participants_cnt,
                    'guests_count'       => $guests_count,
                    'source'             => 'create',
                    'created_at_utc'     => $now,
                )
            );
            if ( is_wp_error( $financial_snapshot ) ) {
                $this->booking_repository->rollback();
                return $financial_snapshot;
            }

            $insert_data = array(
                    'booking_number'      => $booking_number,
                    'booking_uid'         => $booking_uid,
                    'service_id'          => $service_id,
                    'resource_id'         => $resource_id,
                    'staff_id'            => $staff_id > 0 ? $staff_id : 0,
                    'location_id'         => $location_id > 0 ? $location_id : 0,
                    'customer_id'         => $customer_id > 0 ? $customer_id : 0,
                    'status'              => $initial_status,
                    'lifecycle_status'    => $initial_status,
                    'customer_name'       => $customer_name,
                    'customer_email'      => $customer_email,
                    'customer_phone'      => $customer_phone,
                    'participants_count'  => $participants_cnt,
                    'guests_count'       => $guests_count,
                    'booking_date'        => (string) $window['date_local'],
                    'start_time'          => (string) $window['start_time_local'] . ':00',
                    'end_time'            => (string) $window['end_time_local'] . ':00',
                    'start_at_utc'        => (string) $window['start_at_utc'],
                    'end_at_utc'          => (string) $window['end_at_utc'],
                    'display_timezone'    => (string) $window['display_timezone'],
                    'subtotal'            => (float) $quote['amounts']['base_subtotal'],
                    'total'               => (float) $quote['amounts']['grand_total'],
                    'currency'            => (string) $quote['currency'],
                    'financial_snapshot'  => $financial_snapshot,
                    'payment_status'      => $is_no_payment_required ? 'not_required' : 'pending',
                    'payment_method'      => $payment_method,
                    'notes'               => $notes,
                    'verification_token'  => $verify_token,
                    'lock_expires_at_utc' => $lock_expires_value,
                    'created_at_utc'      => $now,
                    'updated_at_utc'      => $now,
            );
            $insert_format = array( '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%f', '%f', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' );

            /**
             * Add extension-owned columns to a new booking row before it is inserted.
             * Only new keys with scalar values are kept; core columns cannot be changed.
             *
             * @param array<string,mixed> $insert_data Booking row.
             * @param array<string,mixed> $context     Creation context.
             */
            $filtered_insert = apply_filters(
                'se_booking_pro_booking_insert_data',
                $insert_data,
                array(
                    'source'         => 'create_pending_booking',
                    'payment_method' => $payment_method,
                )
            );
            foreach ( is_array( $filtered_insert ) ? $filtered_insert : array() as $column => $value ) {
                $column = sanitize_key( (string) $column );
                if ( '' === $column || 'id' === $column || array_key_exists( $column, $insert_data ) || ! is_scalar( $value ) ) {
                    continue;
                }
                $insert_data[ $column ] = (string) $value;
                $insert_format[]        = '%s';
            }

            $booking_id = $this->booking_repository->insert( $insert_data, $insert_format );

            if ( $booking_id <= 0 ) {
                $this->booking_repository->rollback();
                return new WP_Error( 'create_failed', __( 'Failed to create booking.', 'se-booking' ) );
            }

            /**
             * A booking row was inserted, inside the creation transaction (before
             * the customer stats, commit, `se_booking_pro_booking_created` and
             * the emails). Store rows that belong to the booking here.
             *
             * @param int                 $booking_id  New booking ID.
             * @param array<string,mixed> $insert_data Inserted row.
             * @param array<string,mixed> $context     `source`, `participants` (resolve_participants() result), `payload` (request data), `now_utc`.
             */
            do_action(
                'se_booking_pro_booking_inserted',
                (int) $booking_id,
                $insert_data,
                array(
                    'source'       => 'create_pending_booking',
                    'participants' => $party,
                    'payload'      => $payload,
                    'now_utc'      => $now,
                )
            );
			$this->sync_customer_booking_stats( $customer_id, $customer_email );
            $this->booking_repository->commit();

            $created_snapshot = $this->get_booking( (int) $booking_id );
            if ( is_array( $created_snapshot ) ) {
                do_action(
                    'se_booking_pro_booking_created',
                    $created_snapshot,
                    $quote,
                    array(
                        'source'       => 'create_pending_booking',
                        'booking_id'   => (int) $booking_id,
                        'created_at_utc' => (string) ( $created_snapshot['created_at_utc'] ?? $now ),
                    )
                );
            }

            $checkout_token = ( $is_pay_at_location || $is_no_payment_required ) ? '' : $this->issue_checkout_token( $booking_id, (string) $lock_expires );

            if ( $is_pay_at_location || $is_no_payment_required ) {
                $fresh = $this->get_booking( (int) $booking_id );
                if ( $fresh ) {
                    $this->email->send_booking_confirmation( $fresh );
                    $this->email->send_admin_notification( $fresh );
                    $this->email->send_staff_notification( $fresh );
                    $this->dispatch_lifecycle_hooks( 'confirmed', $fresh, array( 'source' => $is_no_payment_required ? 'no_payment_required' : 'pay_at_location' ) );
                }
            }

            return array(
                'booking_id'          => $booking_id,
                'booking_number'      => $booking_number,
                'booking_uid'         => $booking_uid,
                'staff_id'            => $staff_id > 0 ? $staff_id : 0,
                'status'              => $initial_status,
                'lifecycle_status'    => $initial_status,
                'payment_status'      => $is_no_payment_required ? 'not_required' : 'pending',
                'payment_method'      => $payment_method,
                'total'               => (float) $quote['amounts']['grand_total'],
                'currency'            => (string) $quote['currency'],
                'lock_expires_at_utc' => $lock_expires_value,
                'checkout_token'      => $checkout_token,
            );
        } catch ( \Throwable $e ) {
            $this->booking_repository->rollback();
            return new WP_Error( 'unexpected_error', __( 'Unexpected booking error occurred.', 'se-booking' ) );
        }
    }

    /**
     * Cancel booking.
     *
     * @param int $booking_id Booking ID.
     * @return bool
     */
    public function cancel_booking( $booking_id ) {
        $booking = $this->get_booking( (int) $booking_id );
        if ( ! $booking ) {
            return false;
        }

        if ( 'cancelled' === (string) $booking['status'] ) {
            return true;
        }

        $updated = $this->booking_repository->update_by_id(
            (int) $booking_id,
            array(
                'status'              => 'cancelled',
                'lifecycle_status'    => 'cancelled',
                'lock_expires_at_utc' => null,
                'updated_at_utc'      => gmdate( 'Y-m-d H:i:s' ),
            ),
            array( '%s', '%s', '%s', '%s' ),
            array( '%d' )
        );

        if ( ! $updated ) {
            return false;
        }

        $this->clear_checkout_token( (int) $booking_id );

        $fresh = $this->get_booking( (int) $booking_id );
        if ( $fresh ) {
            $this->email->send_booking_cancellation( $fresh );
            $this->dispatch_lifecycle_hooks( 'cancelled', $fresh, array( 'source' => 'cancel_booking' ), $booking, true );
        }

        return true;
    }

    /**
     * Expire pending bookings with expired locks.
     *
     * @return void
     */
    public function expire_pending_bookings() {
        $now = gmdate( 'Y-m-d H:i:s' );
        foreach ( $this->booking_repository->get_pending_expired_before( $now ) as $before ) {
            if ( ! is_array( $before ) || empty( $before['id'] ) ) {
                continue;
            }
            $before_snapshot = $this->get_booking( (int) $before['id'] );
            if ( ! is_array( $before_snapshot ) ) {
                continue;
            }
            if ( ! $this->booking_repository->expire_pending_by_id( (int) $before['id'], $now ) ) {
                continue;
            }
            $this->clear_checkout_token( (int) $before['id'] );
            $after = $this->get_booking( (int) $before['id'] );
            if ( is_array( $after ) ) {
                $this->dispatch_lifecycle_hooks( 'expired', $after, array( 'source' => 'pending_expiration' ), $before_snapshot, true );
            }
        }
    }

    /**
     * Mark booking payment as paid.
     *
     * @param int    $booking_id Booking ID.
     * @param string $payment_method Method source.
     * @return true|WP_Error
     */
    public function mark_payment_paid( $booking_id, $payment_method = 'pay_at_location' ) {
        $booking = $this->get_booking( (int) $booking_id );
        if ( ! is_array( $booking ) ) {
            return new WP_Error( 'booking_not_found', __( 'Booking not found.', 'se-booking' ) );
        }
		if ( $this->is_zero_total_booking( $booking ) ) {
			return new WP_Error( 'payment_not_required', __( 'Payment is not required for this booking.', 'se-booking' ) );
		}

        $current_payment_status = sanitize_key( (string) ( $booking['payment_status'] ?? 'pending' ) );
        if ( 'paid' === $current_payment_status ) {
            return true;
        }
        if ( 'refunded' === $current_payment_status ) {
            return new WP_Error( 'already_refunded', __( 'Refunded booking cannot be marked paid.', 'se-booking' ) );
        }

        $method = $this->normalize_payment_method( $payment_method );
        $data   = array(
            'payment_status' => 'paid',
            'payment_method' => $method,
            'updated_at_utc' => gmdate( 'Y-m-d H:i:s' ),
        );
        $format = array( '%s', '%s', '%s' );

        $current_status = sanitize_key( (string) ( $booking['status'] ?? 'pending' ) );
        if ( 'pending' === $current_status ) {
            $data['status']              = 'confirmed';
            $data['lifecycle_status']    = 'confirmed';
            $data['lock_expires_at_utc'] = '';
            $format[] = '%s';
            $format[] = '%s';
            $format[] = '%s';
        }

        $updated = $this->booking_repository->update_by_id(
            (int) $booking_id,
            $data,
            $format,
            array( '%d' )
        );
        if ( ! $updated ) {
            return new WP_Error( 'update_failed', __( 'Unable to update payment status.', 'se-booking' ) );
        }

        if ( 'pending' === $current_status ) {
            $this->clear_checkout_token( (int) $booking_id );
            $fresh = $this->get_booking( (int) $booking_id );
            if ( $fresh ) {
                $this->email->send_booking_confirmation( $fresh );
                $this->email->send_admin_notification( $fresh );
                $this->email->send_staff_notification( $fresh );
                $this->dispatch_lifecycle_hooks( 'confirmed', $fresh, array( 'source' => 'payment_mark_paid' ), $booking, true );
            }
        }

        return true;
    }

    /**
     * Mark booking payment as refunded.
     *
     * @param int $booking_id Booking ID.
     * @return true|WP_Error
     */
    public function mark_payment_refunded( $booking_id ) {
        $booking = $this->get_booking( (int) $booking_id );
        if ( ! is_array( $booking ) ) {
            return new WP_Error( 'booking_not_found', __( 'Booking not found.', 'se-booking' ) );
        }
        if ( $this->is_zero_total_booking( $booking ) ) {
            return new WP_Error( 'payment_not_required', __( 'Payment is not required for this booking.', 'se-booking' ) );
        }

        $current_payment_status = sanitize_key( (string) ( $booking['payment_status'] ?? 'pending' ) );
        if ( 'refunded' === $current_payment_status ) {
            return true;
        }

        $updated = $this->booking_repository->update_by_id(
            (int) $booking_id,
            array(
                'payment_status'      => 'refunded',
                'status'              => 'cancelled',
                'lifecycle_status'    => 'cancelled',
                'lock_expires_at_utc' => '',
                'updated_at_utc'      => gmdate( 'Y-m-d H:i:s' ),
            ),
            array( '%s', '%s', '%s', '%s', '%s' ),
            array( '%d' )
        );
        if ( ! $updated ) {
            return new WP_Error( 'update_failed', __( 'Unable to mark booking refunded.', 'se-booking' ) );
        }

        $this->clear_checkout_token( (int) $booking_id );

        $fresh = $this->get_booking( (int) $booking_id );
        if ( $fresh ) {
            $this->email->send_booking_cancellation( $fresh );
            $this->dispatch_lifecycle_hooks( 'cancelled', $fresh, array( 'source' => 'payment_refunded' ), $booking, true );
        }

        return true;
    }

    /**
     * Get booking by ID.
     *
     * @param int $booking_id ID.
     * @return array<string,mixed>|null
     */
    public function get_booking( $booking_id ) {
		$booking = $this->booking_repository->get_by_id( $booking_id );

		if ( ! is_array( $booking ) ) {
			return null;
		}

		global $wpdb;

		$service_table = $wpdb->prefix . 'se_booking_services';
		$staff_table   = $wpdb->prefix . 'se_booking_staff';
		$location_table = $wpdb->prefix . 'se_booking_locations';

		$service_name = '';

		if ( ! empty( $booking['service_id'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom table (no WordPress API); booking data must be read fresh.
			$service = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT name FROM %i WHERE id = %d LIMIT 1",
					$service_table,
					(int) $booking['service_id']
				),
				ARRAY_A
			);

			if ( is_array( $service ) ) {
				$service_name = (string) ( $service['name'] ?? '' );
			}
		}

		$staff_name = 'N/A';
		$location_name = '';
		$location_timezone = '';

		if ( ! empty( $booking['location_id'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom table (no WordPress API); booking data must be read fresh.
			$location = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT name, timezone FROM %i WHERE id = %d LIMIT 1",
					$location_table,
					(int) $booking['location_id']
				),
				ARRAY_A
			);
			if ( is_array( $location ) ) {
				$location_name     = (string) ( $location['name'] ?? '' );
				$location_timezone = (string) ( $location['timezone'] ?? '' );
			}
		}

		if ( ! empty( $booking['staff_id'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom table (no WordPress API); booking data must be read fresh.
			$found_staff_name = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT name FROM %i WHERE id = %d LIMIT 1",
					$staff_table,
					(int) $booking['staff_id']
				)
			);

			if ( ! empty( $found_staff_name ) ) {
				$staff_name = (string) $found_staff_name;
			}
		}

		$booking['id']                 = (int) $booking['id'];
		$booking['service_id']         = (int) $booking['service_id'];
		$booking['resource_id']        = (int) $booking['resource_id'];
		$booking['staff_id']           = isset( $booking['staff_id'] ) ? (int) $booking['staff_id'] : 0;
		$booking['location_id']        = isset( $booking['location_id'] ) ? (int) $booking['location_id'] : 0;
		$booking['customer_id']        = isset( $booking['customer_id'] ) ? (int) $booking['customer_id'] : 0;
		$booking['participants_count'] = isset( $booking['participants_count'] ) ? (int) $booking['participants_count'] : 0;
		$booking['guests_count']      = isset( $booking['guests_count'] ) ? (int) $booking['guests_count'] : (int) $booking['participants_count'];
		$booking['total']              = isset( $booking['total'] ) ? (float) $booking['total'] : 0;
		$booking['subtotal']           = isset( $booking['subtotal'] ) ? (float) $booking['subtotal'] : 0;
		$booking['checkin_status']     = isset( $booking['checkin_status'] ) ? (int) $booking['checkin_status'] : 0;
		$booking['lifecycle_status']   = ! empty( $booking['lifecycle_status'] ) ? sanitize_key( (string) $booking['lifecycle_status'] ) : sanitize_key( (string) ( $booking['status'] ?? '' ) );
		$booking['payment_status']     = sanitize_key( (string) ( $booking['payment_status'] ?? '' ) );
		$booking['payment_method']     = sanitize_key( (string) ( $booking['payment_method'] ?? '' ) );
		$booking['payment_status_label'] = 'not_required' === $booking['payment_status'] ? __( 'Not required', 'se-booking' ) : ucfirst( strtolower( str_replace( '_', ' ', $booking['payment_status'] ) ) );
		$booking['payment_method_label'] = 'no_payment_required' === $booking['payment_method'] ? __( 'Not required', 'se-booking' ) : ucfirst( strtolower( str_replace( '_', ' ', $booking['payment_method'] ) ) );
		$booking['payment_actions_allowed'] = ! $this->is_zero_total_booking( $booking );
		$booking['booking_uid']        = (string) ( $booking['booking_uid'] ?? '' );
		$booking['verification_token'] = (string) ( $booking['verification_token'] ?? '' );
		$booking['financial_snapshot'] = $this->decode_financial_snapshot( $booking['financial_snapshot'] ?? null );

		$booking['service_name']             = $service_name;
		$booking['staff_name']               = $staff_name;
		$booking['location_name']            = $location_name;
		$booking['location_timezone']        = $location_timezone;
		$booking['timezone_label']           = TimezoneDisplay::label( (string) ( $booking['display_timezone'] ?? $location_timezone ) );

		/**
		 * A booking as returned by BookingService::get_booking() (REST responses,
		 * emails, admin screens). Add read-only data; do not change stored columns.
		 *
		 * @param array<string,mixed> $booking    Booking row with labels.
		 * @param int                 $booking_id Booking ID.
		 */
		$filtered = apply_filters( 'se_booking_pro_get_booking', $booking, (int) $booking['id'] );

		return is_array( $filtered ) ? $filtered : $booking;
	}

    /**
     * Build the immutable, core-owned financial history stored with a booking.
     *
     * @param array<string,mixed> $quote Canonical pricing quote.
     * @param array<string,mixed> $booking_context Creation context.
     * @return string|WP_Error JSON snapshot or error.
     */
    private function build_financial_snapshot( array $quote, array $booking_context ) {
        $snapshot = array(
            'snapshot_version' => 1,
            'contract_version' => (int) ( $quote['contract_version'] ?? 0 ),
            'currency'         => (string) ( $quote['currency'] ?? '' ),
            'minor_unit'       => (int) ( $quote['minor_unit'] ?? 2 ),
            'lines'            => isset( $quote['lines'] ) && is_array( $quote['lines'] ) ? $quote['lines'] : array(),
            'amounts'          => isset( $quote['amounts'] ) && is_array( $quote['amounts'] ) ? $quote['amounts'] : array(),
            'display'          => isset( $quote['display'] ) && is_array( $quote['display'] ) ? $quote['display'] : array(),
            'extensions'       => isset( $quote['extensions'] ) && is_array( $quote['extensions'] ) ? $quote['extensions'] : array(),
            'addons'           => $this->financial_snapshot_addons( $quote['extensions'] ?? array() ),
            'fingerprint'      => (string) ( $quote['fingerprint'] ?? '' ),
            'metadata'         => array(
                'core' => array(
                    'service_id'         => (int) ( $booking_context['service_id'] ?? 0 ),
                    'location_id'        => (int) ( $booking_context['location_id'] ?? 0 ),
                    'date_local'         => (string) ( $booking_context['date_local'] ?? '' ),
                    'slot_count'         => (int) ( $booking_context['slot_count'] ?? 0 ),
                    'participants_count' => (int) ( $booking_context['participants_count'] ?? 0 ),
                    'guests_count'       => (int) ( $booking_context['guests_count'] ?? 0 ),
                    'source'             => (string) ( $booking_context['source'] ?? 'create' ),
                    'quoted_at_utc'      => (string) ( $booking_context['created_at_utc'] ?? '' ),
                ),
            ),
        );

        $core_snapshot = $snapshot;
        $snapshot      = apply_filters( 'se_booking_pro_booking_financial_snapshot', $snapshot, $quote, $booking_context );
        if ( ! is_array( $snapshot ) || ! $this->financial_snapshot_core_is_unchanged( $core_snapshot, $snapshot ) || ! $this->financial_snapshot_metadata_is_valid( $core_snapshot, $snapshot ) ) {
            return new WP_Error( 'invalid_financial_snapshot', __( 'Financial snapshot is invalid.', 'se-booking' ) );
        }

        $encoded = wp_json_encode( $snapshot );
        if ( ! is_string( $encoded ) || '' === $encoded ) {
            return new WP_Error( 'financial_snapshot_encode_failed', __( 'Financial snapshot could not be saved.', 'se-booking' ) );
        }

        return $encoded;
    }

    /**
     * Extract future addon identifiers and versions from quote extension data.
     *
     * @param mixed $extensions Quote extensions.
     * @return array<int,array<string,string>>
     */
    private function financial_snapshot_addons( $extensions ) {
        if ( ! is_array( $extensions ) ) {
            return array();
        }

        $addons = array();
        foreach ( $extensions as $identifier => $extension ) {
            if ( ! is_string( $identifier ) || '' === $identifier ) {
                continue;
            }
            $version = '';
            if ( is_array( $extension ) && isset( $extension['version'] ) && is_scalar( $extension['version'] ) ) {
                $version = sanitize_text_field( (string) $extension['version'] );
            }
            $addons[] = array(
                'identifier' => sanitize_text_field( $identifier ),
                'version'    => $version,
            );
        }

        return $addons;
    }

    /**
     * Core historical values cannot be changed by the snapshot filter.
     *
     * @param array<string,mixed> $core_snapshot Core snapshot.
     * @param array<string,mixed> $snapshot Filtered snapshot.
     * @return bool
     */
    private function financial_snapshot_core_is_unchanged( array $core_snapshot, array $snapshot ) {
        if ( array_diff_key( $snapshot, $core_snapshot ) || array_diff_key( $core_snapshot, $snapshot ) ) {
            return false;
        }
        foreach ( array( 'snapshot_version', 'contract_version', 'currency', 'minor_unit', 'lines', 'amounts', 'display', 'extensions', 'addons', 'fingerprint' ) as $key ) {
            if ( ! array_key_exists( $key, $snapshot ) || $core_snapshot[ $key ] !== $snapshot[ $key ] ) {
                return false;
            }
        }
        return true;
    }

    /**
     * The filter may add only namespaced metadata without changing core facts.
     *
     * @param array<string,mixed> $core_snapshot Core snapshot.
     * @param array<string,mixed> $snapshot Filtered snapshot.
     * @return bool
     */
    private function financial_snapshot_metadata_is_valid( array $core_snapshot, array $snapshot ) {
        if ( ! isset( $snapshot['metadata'] ) || ! is_array( $snapshot['metadata'] ) || ! isset( $snapshot['metadata']['core'] ) || $core_snapshot['metadata']['core'] !== $snapshot['metadata']['core'] ) {
            return false;
        }

        foreach ( $snapshot['metadata'] as $key => $value ) {
            if ( 'core' === $key ) {
                continue;
            }
            if ( ! is_string( $key ) || ( false === strpos( $key, ':' ) && 0 !== strpos( $key, 'se_booking_pro_' ) ) || ! is_array( $value ) ) {
                return false;
            }
        }
        return true;
    }

    /**
     * Decode a stored snapshot without recalculating historical prices.
     *
     * @param mixed $value Stored JSON value.
     * @return array<string,mixed>|null
     */
    private function decode_financial_snapshot( $value ) {
        if ( ! is_string( $value ) || '' === $value ) {
            return null;
        }

        $snapshot = json_decode( $value, true );
        return is_array( $snapshot ) ? $snapshot : null;
    }

    /**
     * Move a booking to a new date/time slot.
     *
     * Provider-neutral building block for extensions (for example a customer
     * self-service flow). The new slot is checked like a new booking, excluding
     * this booking's own occupancy, plus the staff member's other bookings. On
     * success the booking keeps its ID, status, payment and price; the customer,
     * admin and staff emails are sent and a lifecycle event is dispatched.
     * Callers decide who may move which booking.
     *
     * @param int                 $booking_id Booking ID.
     * @param array<string,mixed> $slot       date (Y-m-d), start_time, end_time (H:i), optional resource_id.
     * @param array<string,mixed> $args       event (lifecycle event key, default 'moved'), context (lifecycle context), notify (bool, default true).
     * @return array<string,mixed>|WP_Error Updated booking.
     */
    public function move_booking( $booking_id, array $slot, array $args = array() ) {
        $booking = $this->get_booking( (int) $booking_id );
        if ( ! is_array( $booking ) ) {
            return new WP_Error( 'booking_not_found', __( 'Booking not found.', 'se-booking' ) );
        }

        $service_id    = (int) $booking['service_id'];
        $resource_id   = (int) ( $slot['resource_id'] ?? 0 );
        $staff_id      = (int) $booking['staff_id'];
        $location_id   = (int) $booking['location_id'];
        $date_local    = sanitize_text_field( (string) ( $slot['date'] ?? '' ) );
        $start_time    = sanitize_text_field( (string) ( $slot['start_time'] ?? '' ) );
        $end_time      = sanitize_text_field( (string) ( $slot['end_time'] ?? '' ) );
        $participants  = max( 1, (int) $booking['participants_count'] );

        $availability = $this->availability->check_availability(
            $service_id,
            $resource_id,
            $date_local,
            $start_time,
            $end_time,
            $participants,
            $staff_id,
            (int) $booking['id']
        );
        if ( is_wp_error( $availability ) ) {
            return $availability;
        }

        $window = $availability['window'];
        if ( $resource_id <= 0 ) {
            $resource_id = (int) $availability['resource_id'];
        }
        if ( $staff_id <= 0 ) {
            $staff_id = $this->resolve_booking_staff_id(
                $service_id,
                (string) $window['date_local'],
                (string) $window['start_time_local'],
                (string) $window['end_time_local'],
                (string) $window['start_at_utc'],
                (string) $window['end_at_utc']
            );

            if ( is_wp_error( $staff_id ) ) {
                return $staff_id;
            }
        }

        if ( $staff_id > 0 && $this->booking_repository->count_active_staff_conflicts(
            $staff_id,
            (string) $window['start_at_utc'],
            (string) $window['end_at_utc'],
            (int) $booking['id']
        ) > 0 ) {
            return new WP_Error( 'staff_unavailable', __( 'Selected staff member is unavailable for this time.', 'se-booking' ) );
        }

        $now = gmdate( 'Y-m-d H:i:s' );
        $updated = $this->booking_repository->update_by_id(
            (int) $booking['id'],
            array(
                'resource_id'       => $resource_id,
                'staff_id'          => $staff_id > 0 ? $staff_id : 0,
                'location_id'       => $location_id > 0 ? $location_id : 0,
                'booking_date'      => (string) $window['date_local'],
                'start_time'        => (string) $window['start_time_local'] . ':00',
                'end_time'          => (string) $window['end_time_local'] . ':00',
                'start_at_utc'      => (string) $window['start_at_utc'],
                'end_at_utc'        => (string) $window['end_at_utc'],
                'display_timezone'  => (string) $window['display_timezone'],
                'updated_at_utc'    => $now,
            ),
            array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
        );

        if ( ! $updated ) {
            return new WP_Error( 'move_failed', __( 'Unable to move booking.', 'se-booking' ) );
        }

        $fresh = $this->get_booking( (int) $booking['id'] );
        if ( ! is_array( $fresh ) ) {
            return new WP_Error( 'move_failed', __( 'Unable to load the moved booking.', 'se-booking' ) );
        }

        if ( ! isset( $args['notify'] ) || ! empty( $args['notify'] ) ) {
            $this->email->send_booking_confirmation( $fresh );
            $this->email->send_admin_notification( $fresh );
            $this->email->send_staff_notification( $fresh );
        }
        $event   = isset( $args['event'] ) ? (string) $args['event'] : 'moved';
        $context = isset( $args['context'] ) && is_array( $args['context'] ) ? $args['context'] : array();
        $this->dispatch_lifecycle_hooks( $event, $fresh, $context );

        return $fresh;
    }

    /**
     * Get bookings for a local date.
     *
     * @param string $date_local Local date (Y-m-d).
     * @param int    $staff_id Optional staff ID filter.
     * @param int    $service_id Optional service ID filter.
     * @param string $status Optional lifecycle/status filter.
     * @return array<string,mixed>
     */
    public function get_today_bookings( $date_local = '', $staff_id = 0, $service_id = 0, $status = '', $date_to = '', $page = 0, $per_page = 20 ) {
        $date_local = sanitize_text_field( (string) $date_local );
        $date_to    = sanitize_text_field( (string) $date_to );
        $service_id = (int) $service_id;
        $status     = sanitize_key( (string) $status );
        if ( '' === $date_local || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_local ) ) {
            $date_local = wp_date( 'Y-m-d' );
        }
        if ( '' === $date_to || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_to ) || $date_to < $date_local ) {
            $date_to = $date_local;
        }

        $page     = (int) $page;
        $per_page = max( 1, min( 100, (int) $per_page ) );
        $total    = 0;
        $pages    = 0;
        $offset   = 0;
        if ( $page > 0 ) {
            $total = $this->booking_repository->count_for_local_date_range( $date_local, $date_to, (int) $staff_id, $service_id, $status );
            $pages = $total > 0 ? (int) ceil( $total / $per_page ) : 0;
            $page  = $pages > 0 ? min( $page, $pages ) : 1;
            $offset = ( $page - 1 ) * $per_page;
        }

        $rows = $this->booking_repository->get_for_local_date_range(
            $date_local,
            $date_to,
            (int) $staff_id,
            $service_id,
            $status,
            $page > 0 ? $per_page : 0,
            $offset
        );

        foreach ( $rows as &$row ) {
            $row['id']               = (int) ( $row['id'] ?? 0 );
            $row['service_id']       = (int) ( $row['service_id'] ?? 0 );
            $row['resource_id']      = isset( $row['resource_id'] ) ? (int) $row['resource_id'] : 0;
            $row['staff_id']         = isset( $row['staff_id'] ) ? (int) $row['staff_id'] : 0;
            $row['location_id']      = isset( $row['location_id'] ) ? (int) $row['location_id'] : 0;
            $row['total']            = isset( $row['total'] ) ? (float) $row['total'] : 0.0;
            $row['checkin_status']   = isset( $row['checkin_status'] ) ? (int) $row['checkin_status'] : 0;
            $row['booking_number']   = sanitize_text_field( (string) ( $row['booking_number'] ?? '' ) );
            $row['booking_uid']      = sanitize_text_field( (string) ( $row['booking_uid'] ?? '' ) );
            $row['service_name']     = sanitize_text_field( (string) ( $row['service_name'] ?? '' ) );
            $row['resource_label']   = sanitize_text_field( (string) ( $row['resource_label'] ?? '' ) );
            $row['staff_name']       = sanitize_text_field( (string) ( $row['staff_name'] ?? '' ) );
			$row['location_name']    = sanitize_text_field( (string) ( $row['location_name'] ?? '' ) );
			$row['location_timezone'] = sanitize_text_field( (string) ( $row['location_timezone'] ?? '' ) );
			$row['display_timezone']  = sanitize_text_field( (string) ( $row['display_timezone'] ?? '' ) );
			$row['timezone_label']    = TimezoneDisplay::label( (string) ( $row['display_timezone'] ?: $row['location_timezone'] ) );
            $row['customer_name']    = sanitize_text_field( (string) ( $row['customer_name'] ?? '' ) );
            $row['customer_email']   = sanitize_email( (string) ( $row['customer_email'] ?? '' ) );
            $row['status']           = sanitize_key( (string) ( $row['status'] ?? '' ) );
            $row['lifecycle_status'] = sanitize_key( (string) ( $row['lifecycle_status'] ?? $row['status'] ?? '' ) );
            $row['payment_status']   = sanitize_key( (string) ( $row['payment_status'] ?? '' ) );
			$row['payment_method']   = sanitize_key( (string) ( $row['payment_method'] ?? '' ) );
			$row['payment_actions_allowed'] = ! $this->is_zero_total_booking( $row );
            $row['currency']         = sanitize_text_field( (string) ( $row['currency'] ?? '' ) );
            $row['booking_date']     = sanitize_text_field( (string) ( $row['booking_date'] ?? '' ) );
            $row['start_time']       = sanitize_text_field( (string) ( $row['start_time'] ?? '' ) );
            $row['end_time']         = sanitize_text_field( (string) ( $row['end_time'] ?? '' ) );
        }

        $result = array(
            'date'       => $date_local,
            'date_to'    => $date_to,
            'staff_id'   => (int) $staff_id,
            'service_id' => $service_id,
            'status'     => $status,
            'bookings'   => $rows,
        );
        if ( $page > 0 ) {
            $result['pagination'] = array(
                'page'        => $page,
                'per_page'    => $per_page,
                'total'       => $total,
                'total_pages' => $pages,
            );
        }

        return $result;
    }

    /**
     * Resolve a concrete staff assignment for bookings created with "any available staff".
     *
     * Allow a service/date with no eligible staff records.
     *
     * @param int    $service_id Service ID.
     * @param string $date_local Local booking date.
     * @param string $start_time_local Local slot start.
     * @param string $end_time_local Local slot end.
     * @param string $start_at_utc UTC slot start.
     * @param string $end_at_utc UTC slot end.
     * @return int|WP_Error
     */
    private function resolve_booking_staff_id( $service_id, $date_local, $start_time_local, $end_time_local, $start_at_utc, $end_at_utc ) {
        $staff_rows = $this->availability->get_staff( (int) $service_id, (string) $date_local );

        if ( empty( $staff_rows ) ) {
            return 0;
        }

        foreach ( $staff_rows as $staff_row ) {
            $candidate_staff_id = (int) ( $staff_row['id'] ?? 0 );
            if ( $candidate_staff_id <= 0 ) {
                continue;
            }

            if ( $this->availability->is_staff_available(
                $candidate_staff_id,
                (int) $service_id,
                (string) $date_local,
                (string) $start_time_local,
                (string) $end_time_local,
                (string) $start_at_utc,
                (string) $end_at_utc
            ) ) {
                return $candidate_staff_id;
            }
        }

        return new WP_Error(
            'staff_unavailable',
            __( 'No staff member is available for this time.', 'se-booking' )
        );
    }

    /**
     * Get customer list with optional date range and search filters.
     *
     * @param string $date_from Start date (Y-m-d).
     * @param string $date_to End date (Y-m-d).
     * @param string $search Search term.
     * @return array<int,array<string,mixed>>
     */
    public function get_customers( $date_from = '', $date_to = '', $search = '' ) {
        $date_from = sanitize_text_field( (string) $date_from );
        $date_to   = sanitize_text_field( (string) $date_to );
        $search    = sanitize_text_field( (string) $search );

        if (
            '' !== $date_from &&
            '' !== $date_to &&
            preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_from ) &&
            preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_to )
        ) {
            $rows = $this->customer_repository->listByDateRange( $date_from, $date_to );
        } else {
            $rows = $this->customer_repository->listAll();
        }

        foreach ( $rows as &$row ) {
            $row['id']                 = (int) ( $row['id'] ?? 0 );
            $row['name']               = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
            $row['email']              = sanitize_email( (string) ( $row['email'] ?? '' ) );
            $row['phone']              = sanitize_text_field( (string) ( $row['phone'] ?? '' ) );
            $row['total_bookings']     = isset( $row['total_bookings'] ) ? (int) $row['total_bookings'] : 0;
            $row['last_booking_at_utc'] = sanitize_text_field( (string) ( $row['last_booking_at_utc'] ?? '' ) );
        }

        if ( '' === $search ) {
            return $rows;
        }

        $search_l = strtolower( $search );
        return array_values(
            array_filter(
                $rows,
                static function ( $row ) use ( $search_l ) {
                    $haystack = strtolower(
                        trim(
                            (string) ( $row['name'] ?? '' ) . ' ' .
                            (string) ( $row['email'] ?? '' ) . ' ' .
                            (string) ( $row['phone'] ?? '' )
                        )
                    );
                    return false !== strpos( $haystack, $search_l );
                }
            )
        );
    }

    /**
     * Get one page of customers with database-level filters and count.
     *
     * @param string $date_from Start date (Y-m-d).
     * @param string $date_to End date (Y-m-d).
     * @param string $search Search term.
     * @param int    $page Page number.
     * @param int    $per_page Rows per page.
     * @return array<string,mixed>
     */
    public function get_customers_page( $date_from = '', $date_to = '', $search = '', $page = 1, $per_page = 20 ) {
        $date_from = sanitize_text_field( (string) $date_from );
        $date_to   = sanitize_text_field( (string) $date_to );
        $search    = sanitize_text_field( (string) $search );
        $page      = max( 1, (int) $page );
        $per_page  = max( 1, min( 100, (int) $per_page ) );

        $requested_page = $page;
        $result = $this->customer_repository->listPaginated( $date_from, $date_to, $search, $per_page, ( $requested_page - 1 ) * $per_page );
        $total  = (int) ( $result['total'] ?? 0 );
        $pages  = $total > 0 ? (int) ceil( $total / $per_page ) : 0;
        $page   = $pages > 0 ? min( $page, $pages ) : 1;
        if ( $page !== $requested_page ) {
            $result = $this->customer_repository->listPaginated( $date_from, $date_to, $search, $per_page, ( $page - 1 ) * $per_page );
        }

        $rows = isset( $result['rows'] ) && is_array( $result['rows'] ) ? $result['rows'] : array();
        foreach ( $rows as &$row ) {
            $row['id']                  = (int) ( $row['id'] ?? 0 );
            $row['name']                = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
            $row['email']               = sanitize_email( (string) ( $row['email'] ?? '' ) );
            $row['phone']               = sanitize_text_field( (string) ( $row['phone'] ?? '' ) );
            $row['total_bookings']      = isset( $row['total_bookings'] ) ? (int) $row['total_bookings'] : 0;
            $row['last_booking_at_utc'] = sanitize_text_field( (string) ( $row['last_booking_at_utc'] ?? '' ) );
        }

        return array(
            'customers'  => $rows,
            'pagination' => array(
                'page'        => $page,
                'per_page'    => $per_page,
                'total'       => $total,
                'total_pages' => $pages,
            ),
        );
    }

    /**
     * Validate checkout token for booking payment actions.
     *
     * @param int    $booking_id Booking ID.
     * @param string $token Checkout token.
     * @return bool
     */
    public function validate_checkout_token( $booking_id, $token ) {
        $token = sanitize_text_field( (string) $token );
        if ( '' === $token || (int) $booking_id <= 0 ) {
            return false;
        }

        $stored_hash = get_transient( 'se_booking_pro_checkout_' . (int) $booking_id );
        if ( ! is_string( $stored_hash ) || '' === $stored_hash ) {
            return false;
        }

        return hash_equals( $stored_hash, wp_hash( $token ) );
    }

    /**
     * Get booking by its public UID and verification token.
     *
     * @param string $booking_uid        Booking UID.
     * @param string $verification_token Verification token.
     * @return array<string,mixed>|null
     */
    public function get_booking_by_credentials( $booking_uid, $verification_token ) {
        $booking_uid        = sanitize_text_field( (string) $booking_uid );
        $verification_token = sanitize_text_field( (string) $verification_token );
        if ( '' === $booking_uid || '' === $verification_token ) {
            return null;
        }

        $booking_id = (int) $this->booking_repository->get_id_by_uid_and_verification_token( $booking_uid, $verification_token );
        return $booking_id > 0 ? $this->get_booking( $booking_id ) : null;
    }

    /**
     * Transition booking lifecycle state.
     *
     * @param int    $booking_id Booking ID.
     * @param string $target_state Target lifecycle state.
     * @return true|WP_Error
     */
    public function transition_lifecycle( $booking_id, $target_state ) {
        $booking = $this->get_booking( (int) $booking_id );
        if ( ! is_array( $booking ) ) {
            return new WP_Error( 'booking_not_found', __( 'Booking not found.', 'se-booking' ) );
        }

        $target_state  = sanitize_key( (string) $target_state );
        $current_state = sanitize_key( (string) ( $booking['lifecycle_status'] ?? $booking['status'] ?? 'pending' ) );

        $allowed = array(
			'pending'    => array( 'confirmed', 'cancelled' ),
			'confirmed'  => array( 'checked_in', 'cancelled' ),
			'checked_in' => array( 'completed', 'cancelled' ),
			'completed'  => array(),
			'cancelled'  => array(),
		);

        if ( $current_state === $target_state ) {
            return true;
        }

        if ( ! isset( $allowed[ $current_state ] ) || ! in_array( $target_state, $allowed[ $current_state ], true ) ) {
            return new WP_Error( 'invalid_transition', __( 'Invalid lifecycle transition.', 'se-booking' ) );
        }

        $now  = gmdate( 'Y-m-d H:i:s' );
        $data = array(
            'lifecycle_status' => $target_state,
            'updated_at_utc'   => $now,
        );
        $format = array( '%s', '%s' );

        if ( 'confirmed' === $target_state ) {
            $data['status'] = 'confirmed';
            $format[] = '%s';
        }

        if ( 'checked_in' === $target_state ) {
            $data['checkin_status'] = 1;
            $data['checkin_at_utc'] = $now;
            $format[] = '%d';
            $format[] = '%s';
        }

        if ( 'cancelled' === $target_state ) {
            $data['status']              = 'cancelled';
            $data['lock_expires_at_utc'] = null;
            $format[] = '%s';
            $format[] = '%s';
        }

        $updated = $this->booking_repository->update_by_id(
            (int) $booking_id,
            $data,
            $format,
            array( '%d' )
        );
        if ( ! $updated ) {
            return new WP_Error( 'transition_failed', __( 'Unable to update booking lifecycle.', 'se-booking' ) );
        }

        if ( 'cancelled' === $target_state ) {
            $this->clear_checkout_token( (int) $booking_id );
        }

        $fresh = $this->get_booking( (int) $booking_id );
        if ( $fresh ) {
            if ( 'cancelled' === $target_state ) {
                $this->email->send_booking_cancellation( $fresh );
            }
            $this->dispatch_lifecycle_hooks( $target_state, $fresh, array( 'source' => 'lifecycle_transition' ), $booking, true );
        }

        return true;
    }

    /**
     * Register privacy exporter.
     *
     * @param array<string,mixed> $exporters Exporters.
     * @return array<string,mixed>
     */
    public function register_exporter( $exporters ) {
        $exporters['se-booking-bookings'] = array(
            'exporter_friendly_name' => __( 'SE Booking Bookings', 'se-booking' ),
            'callback'               => array( $this, 'privacy_exporter' ),
        );

        return $exporters;
    }

    /**
     * Register privacy eraser.
     *
     * @param array<string,mixed> $erasers Erasers.
     * @return array<string,mixed>
     */
    public function register_eraser( $erasers ) {
        $erasers['se-booking-bookings'] = array(
            'eraser_friendly_name' => __( 'SE Booking Bookings', 'se-booking' ),
            'callback'             => array( $this, 'privacy_eraser' ),
        );

        return $erasers;
    }

    /**
     * Privacy exporter callback.
     *
     * @param string $email_address Email.
     * @param int    $page Page.
     * @return array<string,mixed>
     */
    public function privacy_exporter( $email_address, $page = 1 ) {
        $limit  = 50;
        $offset = ( max( 1, (int) $page ) - 1 ) * $limit;

        $rows = $this->booking_repository->get_for_privacy_export( $email_address, $limit, $offset );

        $data = array();
        if ( 1 === max( 1, (int) $page ) ) {
            $customer = $this->customer_repository->findByEmail( $email_address );
            if ( is_array( $customer ) ) {
                $data[] = array(
                    'group_id'    => 'se_booking_customer',
                    'group_label' => __( 'Booking Customer Record', 'se-booking' ),
                    'item_id'     => 'se-booking-customer-' . (int) $customer['id'],
                    'data'        => array(
                        array( 'name' => __( 'Name', 'se-booking' ), 'value' => (string) ( $customer['name'] ?? '' ) ),
                        array( 'name' => __( 'Email', 'se-booking' ), 'value' => (string) ( $customer['email'] ?? '' ) ),
                        array( 'name' => __( 'Phone', 'se-booking' ), 'value' => (string) ( $customer['phone'] ?? '' ) ),
                        array( 'name' => __( 'Total Bookings', 'se-booking' ), 'value' => (string) ( $customer['total_bookings'] ?? '' ) ),
                        array( 'name' => __( 'Created (UTC)', 'se-booking' ), 'value' => (string) ( $customer['created_at_utc'] ?? '' ) ),
                    ),
                );
            }
        }
        if ( is_array( $rows ) ) {
            foreach ( $rows as $row ) {
                $timezone = sanitize_text_field( (string) ( $row['display_timezone'] ?? $row['location_timezone'] ?? '' ) );
                $date      = sanitize_text_field( (string) ( $row['booking_date'] ?? '' ) );
                $start     = substr( sanitize_text_field( (string) ( $row['start_time'] ?? '' ) ), 0, 5 );
                $end       = substr( sanitize_text_field( (string) ( $row['end_time'] ?? '' ) ), 0, 5 );
                $data[] = array(
                    'group_id'    => 'se_booking_bookings',
                    'group_label' => __( 'Bookings', 'se-booking' ),
                    'item_id'     => 'se-booking-booking-' . (int) $row['id'],
                    'data'        => array(
                        array( 'name' => __( 'Booking Number', 'se-booking' ), 'value' => $row['booking_number'] ),
                        array( 'name' => __( 'Name', 'se-booking' ), 'value' => (string) ( $row['customer_name'] ?? '' ) ),
                        array( 'name' => __( 'Phone', 'se-booking' ), 'value' => (string) ( $row['customer_phone'] ?? '' ) ),
                        array( 'name' => __( 'Notes', 'se-booking' ), 'value' => (string) ( $row['notes'] ?? '' ) ),
                        array( 'name' => __( 'Status', 'se-booking' ), 'value' => $row['status'] ),
                        array( 'name' => __( 'Location', 'se-booking' ), 'value' => $row['location_name'] ?? '' ),
                        array( 'name' => __( 'Booking Date', 'se-booking' ), 'value' => $date ),
                        array( 'name' => __( 'Booking Time', 'se-booking' ), 'value' => trim( $start . ' - ' . $end ) ),
                        array( 'name' => __( 'Timezone', 'se-booking' ), 'value' => TimezoneDisplay::label( $timezone ) ),
                        array( 'name' => __( 'Start (UTC)', 'se-booking' ), 'value' => $row['start_at_utc'] ),
                        array( 'name' => __( 'End (UTC)', 'se-booking' ), 'value' => $row['end_at_utc'] ),
                        array( 'name' => __( 'Amount', 'se-booking' ), 'value' => $row['total'] . ' ' . $row['currency'] ),
                    ),
                );
            }
        }

        return array(
            'data' => $data,
            'done' => count( (array) $rows ) < $limit,
        );
    }

    /**
     * Privacy eraser callback.
     *
     * @param string $email_address Email.
     * @param int    $page Page.
     * @return array<string,mixed>
     */
    public function privacy_eraser( $email_address, $page = 1 ) {
        unset( $page );
        $limit = 50;

        // Always read from offset 0: each pass anonymizes the rows it found, so
        // they stop matching the email and the next pass gets the next batch.
        // Paging with an offset would skip past rows that were never erased.
        $ids = $this->booking_repository->get_ids_for_privacy_erase( $email_address, $limit, 0 );

        foreach ( $ids as $id ) {
            $this->booking_repository->anonymize_customer( (int) $id, gmdate( 'Y-m-d H:i:s' ) );
        }

        $done    = count( $ids ) < $limit;
        $removed = ! empty( $ids );
        if ( $done ) {
            // Last pass: the customer record (Customers screen) and any guest
            // rows on other people's bookings that carry this email.
            $removed = $this->customer_repository->deleteByEmail( $email_address ) > 0 || $removed;
            $removed = $this->booking_repository->anonymize_guests_by_email( $email_address ) > 0 || $removed;
        }

        return array(
            'items_removed'  => $removed,
            'items_retained' => false,
            'messages'       => array(),
            'done'           => $done,
        );
    }

    /**
     * Build local date/time values from booking row.
     *
     * @param array<string,mixed> $booking Booking row.
     * @return array<string,string>
     */
    private function booking_local_window( array $booking ) {
        $date_local  = (string) ( $booking['booking_date'] ?? '' );
        $start_local = (string) ( $booking['start_time'] ?? '' );
        $end_local   = (string) ( $booking['end_time'] ?? '' );

        if ( '' !== $date_local && '' !== $start_local && '' !== $end_local ) {
            return array(
                'date'       => $date_local,
                'start_time' => substr( $start_local, 0, 5 ),
                'end_time'   => substr( $end_local, 0, 5 ),
            );
        }

		$tz_name = (string) ( $booking['display_timezone'] ?? ( $booking['location_timezone'] ?? 'UTC' ) );
        try {
            $tz = new \DateTimeZone( $tz_name );
        } catch ( \Exception $e ) {
            $tz = new \DateTimeZone( 'UTC' );
        }

        try {
            $start = new \DateTimeImmutable( (string) $booking['start_at_utc'], new \DateTimeZone( 'UTC' ) );
            $end   = new \DateTimeImmutable( (string) $booking['end_at_utc'], new \DateTimeZone( 'UTC' ) );
        } catch ( \Exception $e ) {
            return array(
                'date'       => gmdate( 'Y-m-d' ),
                'start_time' => '00:00',
                'end_time'   => '00:00',
            );
        }

        return array(
            'date'       => $start->setTimezone( $tz )->format( 'Y-m-d' ),
            'start_time' => $start->setTimezone( $tz )->format( 'H:i' ),
            'end_time'   => $end->setTimezone( $tz )->format( 'H:i' ),
        );
    }

    /**
     * Upsert customer record by email and return customer ID.
     *
     * @param string $name Customer name.
     * @param string $email Customer email.
     * @param string $phone Customer phone.
     * @param string $now_utc Current UTC timestamp.
     * @return int
     */
    private function resolve_customer_id( $name, $email, $phone, $now_utc ) {
        if ( '' === (string) $email ) {
            return 0;
        }

        $existing = $this->customer_repository->findByEmail( (string) $email );
        if ( is_array( $existing ) ) {
            // Each booking keeps the name and phone it was made with. The shared
            // customer record is only changed by the customer themselves (logged
            // in with that email) or by staff; anyone else can only fill in
            // details that are still empty, never replace them.
            $current_user = wp_get_current_user();
            $is_owner     = is_user_logged_in() && '' !== (string) $current_user->user_email && 0 === strcasecmp( (string) $current_user->user_email, (string) $email );
            $may_replace  = $is_owner || current_user_can( 'manage_se_booking_bookings' );
            $name         = sanitize_text_field( (string) $name );
            $phone        = sanitize_text_field( (string) $phone );
            $changes      = array();
            if ( '' !== $name && ( $may_replace || '' === trim( (string) ( $existing['name'] ?? '' ) ) ) ) {
                $changes['name'] = $name;
            }
            if ( '' !== $phone && ( $may_replace || '' === trim( (string) ( $existing['phone'] ?? '' ) ) ) ) {
                $changes['phone'] = $phone;
            }
            if ( $changes ) {
                $changes['updated_at_utc'] = $now_utc;
                $this->customer_repository->update(
                    (int) $existing['id'],
                    $changes,
                    array_fill( 0, count( $changes ), '%s' ),
                    array( '%d' )
                );
            }

            return (int) $existing['id'];
        }

        return $this->customer_repository->create(
            array(
                'name'             => sanitize_text_field( (string) $name ),
                'email'            => sanitize_email( (string) $email ),
                'phone'            => sanitize_text_field( (string) $phone ),
                'created_at_utc'   => $now_utc,
                'updated_at_utc'   => $now_utc,
                'last_booking_at_utc' => $now_utc,
                'total_bookings'   => 0,
            ),
            array( '%s', '%s', '%s', '%s', '%s', '%s', '%d' )
        );
    }
	
	private function sync_customer_booking_stats( $customer_id, $email ) {
		global $wpdb;

		$customer_id = (int) $customer_id;
		$email       = sanitize_email( (string) $email );

		if ( $customer_id <= 0 && '' === $email ) {
			return;
		}

		$bookings_table  = $wpdb->prefix . 'se_booking_bookings';
		$customers_table = $wpdb->prefix . 'se_booking_customers';

		if ( $customer_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom table (no WordPress API); booking data must be read fresh.
			$stats = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COUNT(*) AS total_bookings, MAX(start_at_utc) AS last_booking_at_utc
					FROM %i
					WHERE customer_id = %d OR customer_email = %s",
					$bookings_table,
					$customer_id,
					$email
				),
				ARRAY_A
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom table (no WordPress API); booking data must be read fresh.
			$wpdb->update(
				$customers_table,
				array(
					'total_bookings'      => (int) ( $stats['total_bookings'] ?? 0 ),
					'last_booking_at_utc' => sanitize_text_field( (string) ( $stats['last_booking_at_utc'] ?? '' ) ),
					'updated_at_utc'      => gmdate( 'Y-m-d H:i:s' ),
				),
				array( 'id' => $customer_id ),
				array( '%d', '%s', '%s' ),
				array( '%d' )
			);
		}
	}

    /**
     * Generate unique booking number.
     *
     * @return string
     */
    private function generate_booking_number() {
        return 'BKP-' . gmdate( 'Ymd' ) . '-' . wp_rand( 100000, 999999 );
    }

    /**
     * Generate public booking UID.
     *
     * @return string
     */
    private function generate_booking_uid() {
        return 'BKU-' . gmdate( 'YmdHis' ) . '-' . wp_rand( 1000, 9999 );
    }

    /**
     * Generate booking verification token.
     *
     * @return string
     */
    private function generate_verification_token() {
        try {
            return bin2hex( random_bytes( 16 ) );
        } catch ( \Throwable $e ) {
            return substr( wp_hash( wp_generate_uuid4() . '|' . wp_rand( 1000, 9999 ) ), 0, 32 );
        }
    }

    /**
     * Create and store checkout token until lock expires.
     *
     * @param int    $booking_id Booking ID.
     * @param string $lock_expires_utc Lock expiry datetime (UTC).
     * @return string
     */
    private function issue_checkout_token( $booking_id, $lock_expires_utc ) {
        $token = wp_hash( wp_generate_uuid4() . '|' . (int) $booking_id . '|' . wp_rand( 1000, 9999 ) );
        $token = preg_replace( '/[^a-zA-Z0-9]/', '', (string) $token );
        $token = substr( (string) $token, 0, 64 );

        if ( '' === $token ) {
            $token = wp_generate_password( 48, false, false );
        }

        $expires = strtotime( (string) $lock_expires_utc . ' UTC' );
        $ttl     = $expires ? max( 60, $expires - time() ) : ( 15 * MINUTE_IN_SECONDS );

        set_transient( 'se_booking_pro_checkout_' . (int) $booking_id, wp_hash( $token ), $ttl );
        return $token;
    }

    /**
     * Remove stored checkout token.
     *
     * @param int $booking_id Booking ID.
     * @return void
     */
    private function clear_checkout_token( $booking_id ) {
        delete_transient( 'se_booking_pro_checkout_' . (int) $booking_id );
    }

    /**
     * Determine if a pending booking lock is still active.
     *
     * @param array<string,mixed> $booking Booking row.
     * @return bool
     */
    private function is_pending_lock_active( array $booking ) {
        if ( 'pending' !== (string) ( $booking['status'] ?? '' ) ) {
            return true;
        }

        $lock = (string) ( $booking['lock_expires_at_utc'] ?? '' );
        if ( '' === $lock ) {
            return false;
        }

        return strtotime( $lock . ' UTC' ) > time();
    }

    /**
     * Fire a non-transition lifecycle event (an extension's own event)
     * through the same hooks as core events:
     * `se_booking_pro_lifecycle_payload`, `se_booking_pro_booking_lifecycle_event`
     * and `se_booking_pro_google_calendar_sync_event`.
     *
     * @param string              $event   Event key.
     * @param array<string,mixed> $booking Booking (as returned by get_booking()).
     * @param array<string,mixed> $context Context payload.
     * @return void
     */
    public function dispatch_lifecycle_event( $event, array $booking, array $context = array() ) {
        $this->dispatch_lifecycle_hooks( $event, $booking, $context );
    }

    /**
     * Dispatch lifecycle hooks for external integrations.
     *
     * @param string              $event Lifecycle event.
     * @param array<string,mixed> $booking Booking row.
     * @param array<string,mixed> $context Context payload.
     * @return void
     */
    private function dispatch_lifecycle_hooks( $event, array $booking, array $context = array(), array $before_booking = null, $is_transition = false ) {
        $event = sanitize_key( (string) $event );
        if ( '' === $event ) {
            return;
        }

        $payload = array(
            'event'   => $event,
            'booking' => $booking,
            'context' => $context,
        );

        $payload = apply_filters( 'se_booking_pro_lifecycle_payload', $payload, $event, $booking, $context );

        if ( $is_transition && is_array( $before_booking ) ) {
            $occurred_at = (string) ( $booking['updated_at_utc'] ?? gmdate( 'Y-m-d H:i:s' ) );
            $transition_context = array_merge(
                $context,
                array(
                    'booking_id'         => (int) ( $booking['id'] ?? 0 ),
                    'from_lifecycle_state' => sanitize_key( (string) ( $before_booking['lifecycle_status'] ?? $before_booking['status'] ?? '' ) ),
                    'to_lifecycle_state' => $event,
                    'occurred_at_utc'    => $occurred_at,
                    'lifecycle_event_id' => (string) ( $booking['id'] ?? 0 ) . ':' . $event . ':' . $occurred_at,
                )
            );
            do_action( 'se_booking_pro_booking_lifecycle_transitioned', $event, $before_booking, $booking, $transition_context );
        }

        do_action( 'se_booking_pro_booking_lifecycle_event', $event, $booking, $context, $payload );
        do_action( 'se_booking_pro_google_calendar_sync_event', $event, $booking, $context, $payload );
    }

    /**
     * Normalize and resolve effective payment method.
     *
     * Accepts pay_at_location (when enabled), manual, and any payment provider
     * registered with the core registry. Anything else falls back to the first
     * available provider, then pay_at_location, then manual.
     *
     * @param string $method Raw method input.
     * @return string
     */
    private function normalize_payment_method( $method ) {
        $method          = sanitize_key( (string) $method );
        $payment         = $this->settings->get_payment_settings();
        $pay_at_location = ! empty( $payment['enable_pay_at_location'] );
        $fallback        = $pay_at_location ? 'pay_at_location' : 'manual';

        if ( 'manual' === $method ) {
            return 'manual';
        }
        if ( 'pay_at_location' === $method ) {
            if ( $pay_at_location ) {
                return 'pay_at_location';
            }
            $available = $this->available_provider_ids();
            return $available ? $available[0] : 'manual';
        }
        if ( '' !== $method && in_array( $method, $this->registered_provider_ids(), true ) ) {
            return in_array( $method, $this->available_provider_ids(), true ) ? $method : $fallback;
        }

        $available = $this->available_provider_ids();
        return $available ? $available[0] : $fallback;
    }

    /**
     * IDs of every registered payment provider.
     *
     * @return array<int,string>
     */
    private function registered_provider_ids() {
        return $this->payment_providers ? array_keys( $this->payment_providers->all() ) : array();
    }

    /**
     * IDs of payment providers currently offered to customers, in registry order.
     *
     * @return array<int,string>
     */
    private function available_provider_ids() {
        if ( ! $this->payment_providers ) {
            return array();
        }
        $ids = array();
        foreach ( $this->payment_providers->get_available_methods( array( 'surface' => 'booking' ) ) as $descriptor ) {
            $id = is_array( $descriptor ) ? sanitize_key( (string) ( $descriptor['id'] ?? '' ) ) : '';
            if ( '' !== $id && ! in_array( $id, array( 'pay_at_location', 'manual', 'no_payment_required' ), true ) ) {
                $ids[] = $id;
            }
        }
        return array_values( array_unique( $ids ) );
    }

    /**
     * Basic request rate-limiter by source IP.
     *
     * @return bool
     */
    private function rate_limit_allows() {
        $general = $this->settings->get_general_settings();
        $max     = (int) $general['rate_limit_max'];
        $ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
        $key     = 'se_booking_pro_rl_' . md5( $ip );
        $count   = (int) get_transient( $key );

        if ( $count >= $max ) {
            return false;
        }

        set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
        return true;
    }
	
	/**
	 * Staff check-in: confirmed to checked_in.
	 *
	 * @param int $booking_id Booking ID.
	 * @return array<string,mixed>|WP_Error { success, booking }
	 */
	public function staff_checkin( $booking_id ) {
		$booking = $this->get_booking( (int) $booking_id );

		if ( ! is_array( $booking ) || empty( $booking['id'] ) ) {
			return new WP_Error(
				'not_found',
				__( 'Booking not found.', 'se-booking' )
			);
		}

		if ( 'confirmed' !== (string) ( $booking['lifecycle_status'] ?? $booking['status'] ?? '' ) ) {
			return new WP_Error(
				'invalid_status',
				__( 'Only confirmed bookings can be checked in.', 'se-booking' )
			);
		}

		$transition = $this->transition_lifecycle( (int) $booking['id'], 'checked_in' );

		if ( is_wp_error( $transition ) ) {
			return $transition;
		}

		return array(
			'success' => true,
			'booking' => $this->get_booking( (int) $booking['id'] ),
		);
	}

	/**
	 * Staff cancel.
	 *
	 * @param int $booking_id Booking ID.
	 * @return array<string,mixed>|WP_Error { success, booking }
	 */
	public function staff_cancel( $booking_id ) {
		$booking = $this->get_booking( (int) $booking_id );

		if ( ! is_array( $booking ) || empty( $booking['id'] ) ) {
			return new WP_Error(
				'not_found',
				__( 'Booking not found.', 'se-booking' )
			);
		}

		$cancelled = $this->cancel_booking( (int) $booking['id'] );

		if ( ! $cancelled ) {
			return new WP_Error(
				'cancel_failed',
				__( 'Unable to cancel booking.', 'se-booking' )
			);
		}

		return array(
			'success' => true,
			'booking' => $this->get_booking( (int) $booking['id'] ),
		);
	}

	/**
	 * Staff check-out: checked_in to completed.
	 *
	 * @param int $booking_id Booking ID.
	 * @return array<string,mixed>|WP_Error { success, booking }
	 */
	public function staff_complete( $booking_id ) {
		$booking = $this->get_booking( (int) $booking_id );

		if ( ! is_array( $booking ) || empty( $booking['id'] ) ) {
			return new WP_Error(
				'not_found',
				__( 'Booking not found.', 'se-booking' )
			);
		}

		$transition = $this->transition_lifecycle( (int) $booking['id'], 'completed' );

		if ( is_wp_error( $transition ) ) {
			return $transition;
		}

		return array(
			'success' => true,
			'booking' => $this->get_booking( (int) $booking['id'] ),
		);
	}

    public function mark_payment_failed( $booking_id ) {
		$booking = $this->get_booking( (int) $booking_id );

        if ( ! is_array( $booking ) ) {
			return new WP_Error( 'booking_not_found', __( 'Booking not found.', 'se-booking' ) );
        }
        if ( $this->is_zero_total_booking( $booking ) ) {
            return new WP_Error( 'payment_not_required', __( 'Payment is not required for this booking.', 'se-booking' ) );
        }

		$updated = $this->booking_repository->update_by_id(
			(int) $booking_id,
			array(
				'payment_status' => 'failed',
				'updated_at_utc' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s' ),
			array( '%d' )
		);

		if ( ! $updated ) {
			return new WP_Error( 'update_failed', __( 'Unable to update payment status.', 'se-booking' ) );
		}

        return true;
    }

    /** @param array<string,mixed> $booking @return bool */
    public function is_zero_total_booking( array $booking ) {
        $snapshot = isset( $booking['financial_snapshot'] ) && is_array( $booking['financial_snapshot'] ) ? $booking['financial_snapshot'] : array();
        if ( isset( $snapshot['amounts']['grand_total'] ) ) {
            return '0.00' === (string) $snapshot['amounts']['grand_total'];
        }
        return 0.0 === (float) ( $booking['total'] ?? 0 );
    }
}
