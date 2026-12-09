<?php
/**
 * Addon-facing, normalized booking read API.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Extensions;

use SEBookingPro\Domain\Repositories\BookingRepositoryInterface;
use SEBookingPro\Domain\Repositories\CustomerRepositoryInterface;
use SEBookingPro\Domain\Repositories\LocationRepositoryInterface;
use SEBookingPro\Domain\Repositories\PaymentEventRepositoryInterface;
use SEBookingPro\Domain\Repositories\ServiceRepositoryInterface;
use SEBookingPro\Domain\Repositories\StaffRepositoryInterface;
use SEBookingPro\Infrastructure\Repositories\WpdbBookingRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbCustomerRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbLocationRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbPaymentEventRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbServiceRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbStaffRepository;
use SEBookingPro\Support\TimezoneDisplay;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Provides stable projections without exposing raw booking or provider rows.
 */
class BookingDataService {
    /** @var BookingRepositoryInterface */
    private $bookings;

    /** @var ServiceRepositoryInterface */
    private $services;

    /** @var LocationRepositoryInterface */
    private $locations;

    /** @var CustomerRepositoryInterface */
    private $customers;

    /** @var StaffRepositoryInterface */
    private $staff;

    /** @var PaymentEventRepositoryInterface */
    private $payment_events;

    /**
     * @param BookingRepositoryInterface|null      $bookings Booking repository.
     * @param ServiceRepositoryInterface|null      $services Service repository.
     * @param LocationRepositoryInterface|null     $locations Location repository.
     * @param CustomerRepositoryInterface|null     $customers Customer repository.
     * @param StaffRepositoryInterface|null        $staff Staff repository.
     * @param PaymentEventRepositoryInterface|null $payment_events Payment event repository.
     */
    public function __construct(
        BookingRepositoryInterface $bookings = null,
        ServiceRepositoryInterface $services = null,
        LocationRepositoryInterface $locations = null,
        CustomerRepositoryInterface $customers = null,
        StaffRepositoryInterface $staff = null,
        PaymentEventRepositoryInterface $payment_events = null
    ) {
        $this->bookings       = $bookings ?: new WpdbBookingRepository();
        $this->services       = $services ?: new WpdbServiceRepository();
        $this->locations      = $locations ?: new WpdbLocationRepository();
        $this->customers      = $customers ?: new WpdbCustomerRepository();
        $this->staff          = $staff ?: new WpdbStaffRepository();
        $this->payment_events = $payment_events ?: new WpdbPaymentEventRepository();
    }

    /**
     * Get a normalized booking snapshot.
     *
     * @param int $id Booking ID.
     * @return array<string,mixed>|null
     */
    public function get_booking_snapshot( $id ) {
        $booking = $this->bookings->get_by_id( (int) $id );
        if ( ! is_array( $booking ) ) {
            return null;
        }

        $service_id  = (int) ( $booking['service_id'] ?? 0 );
        $location_id = (int) ( $booking['location_id'] ?? 0 );
        $customer_id = (int) ( $booking['customer_id'] ?? 0 );
        $staff_id    = (int) ( $booking['staff_id'] ?? 0 );
        $location_snapshot = $this->get_location_snapshot( $location_id );
        $location_timezone = (string) ( $booking['location_timezone'] ?? ( $location_snapshot['timezone'] ?? '' ) );
        $display_timezone = (string) ( $booking['display_timezone'] ?? $location_timezone );

        return array(
            'contract_version' => 1,
            'id'               => (int) ( $booking['id'] ?? 0 ),
            'booking_number'   => (string) ( $booking['booking_number'] ?? '' ),
            'booking_uid'      => (string) ( $booking['booking_uid'] ?? '' ),
            'status'           => sanitize_key( (string) ( $booking['status'] ?? '' ) ),
            'lifecycle_status' => sanitize_key( (string) ( $booking['lifecycle_status'] ?? ( $booking['status'] ?? '' ) ) ),
            'payment'          => array(
                'status' => sanitize_key( (string) ( $booking['payment_status'] ?? '' ) ),
                'method' => sanitize_key( (string) ( $booking['payment_method'] ?? '' ) ),
                'status_label' => 'not_required' === sanitize_key( (string) ( $booking['payment_status'] ?? '' ) ) ? __( 'Not required', 'se-booking' ) : sanitize_key( (string) ( $booking['payment_status'] ?? '' ) ),
                'method_label' => 'no_payment_required' === sanitize_key( (string) ( $booking['payment_method'] ?? '' ) ) ? __( 'Not required', 'se-booking' ) : sanitize_key( (string) ( $booking['payment_method'] ?? '' ) ),
            ),
            'schedule'         => array(
                'date_local'      => $this->nullable_string( $booking['booking_date'] ?? null ),
                'start_time_local'=> $this->nullable_string( $booking['start_time'] ?? null ),
                'end_time_local'  => $this->nullable_string( $booking['end_time'] ?? null ),
                'start_at_utc'    => $this->nullable_string( $booking['start_at_utc'] ?? null ),
                'end_at_utc'      => $this->nullable_string( $booking['end_at_utc'] ?? null ),
                'display_timezone'=> $this->nullable_string( $display_timezone ),
				'display_timezone_label' => TimezoneDisplay::label( $display_timezone ),
            ),
            'participants'     => array(
                'count'      => (int) ( $booking['participants_count'] ?? 0 ),
                'guests_count'=> (int) ( $booking['guests_count'] ?? 0 ),
            ),
            'financial_snapshot' => $this->financial_snapshot_from_row( $booking ),
            'legacy_financial'   => array(
                'subtotal' => $this->decimal_string( $booking['subtotal'] ?? null ),
                'total'    => $this->decimal_string( $booking['total'] ?? null ),
                'currency' => $this->nullable_string( $booking['currency'] ?? null ),
            ),
            'service'  => $this->get_service_snapshot( $service_id ),
            'location' => $location_snapshot,
            'customer' => $this->booking_customer_snapshot( $booking, $customer_id ),
            'staff'    => $this->staff_snapshot( $staff_id ),
            'created_at_utc' => $this->nullable_string( $booking['created_at_utc'] ?? null ),
            'updated_at_utc' => $this->nullable_string( $booking['updated_at_utc'] ?? null ),
        );
    }

    /**
     * Get the frozen financial snapshot for a booking, if one was stored.
     *
     * @param int $id Booking ID.
     * @return array<string,mixed>|null
     */
    public function get_financial_snapshot( $id ) {
        $booking = $this->bookings->get_by_id( (int) $id );
        return is_array( $booking ) ? $this->financial_snapshot_from_row( $booking ) : null;
    }

    /**
     * Get a normalized service snapshot or a stable missing projection.
     *
     * @param int $id Service ID.
     * @return array<string,mixed>
     */
    public function get_service_snapshot( $id ) {
        $id  = (int) $id;
        $row = $id > 0 ? $this->services->get_by_id( $id ) : null;
        if ( ! is_array( $row ) ) {
            return $this->missing_entity( 'service', $id );
        }

        return array(
            'contract_version' => 1,
            'entity'           => 'service',
            'id'               => (int) ( $row['id'] ?? $id ),
            'exists'           => true,
            'name'             => $this->nullable_string( $row['name'] ?? null ),
            'slug'             => $this->nullable_string( $row['slug'] ?? null ),
            'location_id'      => (int) ( $row['location_id'] ?? 0 ),
            'pricing'          => array(
                'price_type'        => $this->nullable_string( $row['price_type'] ?? null ),
                'base_price'        => $this->decimal_string( $row['base_price'] ?? null ),
                'participant_price' => $this->decimal_string( $row['participant_price'] ?? null ),
            ),
        );
    }

    /**
     * Get a normalized location snapshot or a stable missing projection.
     *
     * @param int $id Location ID.
     * @return array<string,mixed>
     */
    public function get_location_snapshot( $id ) {
        $id  = (int) $id;
        $row = $id > 0 ? $this->locations->findById( $id ) : null;
        if ( ! is_array( $row ) ) {
            return $this->missing_entity( 'location', $id );
        }

        return array(
            'contract_version' => 1,
            'entity'           => 'location',
            'id'               => (int) ( $row['id'] ?? $id ),
            'exists'           => true,
            'name'             => $this->nullable_string( $row['name'] ?? null ),
            'address'          => $this->nullable_string( $row['address'] ?? null ),
            'city'             => $this->nullable_string( $row['city'] ?? null ),
            'country'          => $this->nullable_string( $row['country'] ?? null ),
            'timezone'         => $this->nullable_string( $row['timezone'] ?? null ),
			'timezone_label'     => TimezoneDisplay::label( (string) ( $row['timezone'] ?? '' ) ),
        );
    }

    /**
     * Get a normalized customer snapshot or a stable missing projection.
     *
     * @param int $id Customer ID.
     * @return array<string,mixed>
     */
    public function get_customer_snapshot( $id ) {
        $id  = (int) $id;
        $row = $id > 0 ? $this->customers->findById( $id ) : null;
        return $this->customer_snapshot( $id, $row );
    }

    /**
     * Get provider-safe payment event metadata for a booking.
     *
     * @param int $booking_id Booking ID.
     * @return array<int,array<string,mixed>>
     */
    public function get_payment_events( $booking_id ) {
        $events = $this->payment_events->get_for_booking( (int) $booking_id );
        $result = array();
        foreach ( $events as $event ) {
            if ( ! is_array( $event ) ) {
                continue;
            }
            $result[] = array(
                'contract_version' => 1,
                'id'               => (int) ( $event['id'] ?? 0 ),
                'booking_id'       => (int) ( $event['booking_id'] ?? 0 ),
                'provider'         => sanitize_key( (string) ( $event['provider'] ?? '' ) ),
                'event_type'       => sanitize_key( (string) ( $event['event_type'] ?? '' ) ),
                'provider_event_id'=> $this->nullable_string( $event['provider_event_id'] ?? null ),
                'created_at_utc'   => $this->nullable_string( $event['created_at_utc'] ?? null ),
            );
        }
        return $result;
    }

    /** @return array<string,mixed> */
    private function booking_customer_snapshot( array $booking, $customer_id ) {
        $row = (int) $customer_id > 0 ? $this->customers->findById( (int) $customer_id ) : null;
        if ( is_array( $row ) ) {
            return $this->customer_snapshot( $customer_id, $row );
        }

        $snapshot = $this->missing_entity( 'customer', (int) $customer_id );
        $snapshot['historical_identity'] = array(
            'name'  => $this->nullable_string( $booking['customer_name'] ?? null ),
            'email' => $this->nullable_string( $booking['customer_email'] ?? null ),
        );
        return $snapshot;
    }

    /** @return array<string,mixed> */
    private function customer_snapshot( $id, $row ) {
        if ( ! is_array( $row ) ) {
            return $this->missing_entity( 'customer', (int) $id );
        }
        return array(
            'contract_version' => 1,
            'entity'           => 'customer',
            'id'               => (int) ( $row['id'] ?? $id ),
            'exists'           => true,
            'name'             => $this->nullable_string( $row['name'] ?? null ),
            'email'            => $this->nullable_string( $row['email'] ?? null ),
            'phone'            => $this->nullable_string( $row['phone'] ?? null ),
        );
    }

    /** @return array<string,mixed> */
    private function staff_snapshot( $id ) {
        $id  = (int) $id;
        $row = $id > 0 ? $this->staff->findById( $id ) : null;
        if ( ! is_array( $row ) ) {
            return $this->missing_entity( 'staff', $id );
        }
        return array(
            'contract_version' => 1,
            'entity'           => 'staff',
            'id'               => (int) ( $row['id'] ?? $id ),
            'exists'           => true,
            'name'             => $this->nullable_string( $row['name'] ?? null ),
            'email'            => $this->nullable_string( $row['email'] ?? null ),
            'phone'            => $this->nullable_string( $row['phone'] ?? null ),
            'role'             => $this->nullable_string( $row['role'] ?? null ),
        );
    }

    /** @return array<string,mixed> */
    private function missing_entity( $entity, $id ) {
        return array(
            'contract_version' => 1,
            'entity'           => $entity,
            'id'               => (int) $id,
            'exists'           => false,
        );
    }

    /** @return array<string,mixed>|null */
    private function financial_snapshot_from_row( array $booking ) {
        $value = $booking['financial_snapshot'] ?? null;
        if ( ! is_string( $value ) || '' === $value ) {
            return null;
        }
        $snapshot = json_decode( $value, true );
        return is_array( $snapshot ) ? $snapshot : null;
    }

    /** @return string|null */
    private function nullable_string( $value ) {
        if ( null === $value || '' === (string) $value ) {
            return null;
        }
        return sanitize_text_field( (string) $value );
    }

    /** @return string|null */
    private function decimal_string( $value ) {
        if ( null === $value || '' === (string) $value ) {
            return null;
        }
        $value = (string) $value;
        if ( ! preg_match( '/^(-?)(\d+)(?:\.(\d{1,2}))?$/', $value, $matches ) ) {
            return null;
        }
        return ( '-' === $matches[1] ? '-' : '' ) . $matches[2] . '.' . str_pad( isset( $matches[3] ) ? $matches[3] : '', 2, '0' );
    }
}
