<?php
/**
 * Availability and service configuration logic.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Domain\Services;

use SEBookingPro\Domain\Repositories\BookingRepositoryInterface;
use SEBookingPro\Domain\Repositories\LocationRepositoryInterface;
use SEBookingPro\Domain\Repositories\ServiceHoursRepositoryInterface;
use SEBookingPro\Domain\Repositories\ServiceRepositoryInterface;
use SEBookingPro\Domain\Repositories\ServiceResourceRepositoryInterface;
use SEBookingPro\Domain\Repositories\StaffRepositoryInterface;
use SEBookingPro\Extensions\PricingService;
use SEBookingPro\Infrastructure\Repositories\WpdbBookingRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbLocationRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbServiceHoursRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbServiceRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbServiceResourceRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbStaffRepository;
use SEBookingPro\Support\TimezoneDisplay;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AvailabilityService {
    /**
     * Cache TTL for catalog-style reads.
     */
    private const CATALOG_CACHE_TTL = 300;

    /**
     * Cache TTL for slot availability reads.
     */
    private const SLOT_CACHE_TTL = 60;
    /**
     * Settings service.
     *
     * @var SettingsService
     */
    private $settings;

    /**
     * Service repository.
     *
     * @var ServiceRepositoryInterface
     */
    private $services;

    /**
     * Resource repository.
     *
     * @var ServiceResourceRepositoryInterface
     */
    private $resources;

    /**
     * Hours repository.
     *
     * @var ServiceHoursRepositoryInterface
     */
    private $hours;

    /**
     * Booking repository.
     *
     * @var BookingRepositoryInterface
     */
    private $bookings;

    /**
     * Staff repository.
     *
     * @var StaffRepositoryInterface
     */
    private $staff;

    /**
     * Location repository.
     *
     * @var LocationRepositoryInterface
     */
    private $locations;

    /**
     * Constructor.
     *
     * @param SettingsService $settings Settings service.
     * @param ServiceRepositoryInterface|null         $services Service repository.
     * @param ServiceResourceRepositoryInterface|null $resources Resource repository.
     * @param ServiceHoursRepositoryInterface|null    $hours Hours repository.
     * @param BookingRepositoryInterface|null         $bookings Booking repository.
     * @param StaffRepositoryInterface|null           $staff Staff repository.
     * @param LocationRepositoryInterface|null        $locations Location repository.
     */
    public function __construct(
        SettingsService $settings,
        ServiceRepositoryInterface $services = null,
        ServiceResourceRepositoryInterface $resources = null,
        ServiceHoursRepositoryInterface $hours = null,
        BookingRepositoryInterface $bookings = null,
        StaffRepositoryInterface $staff = null,
        LocationRepositoryInterface $locations = null
    ) {
        $this->settings        = $settings;
        $this->services        = $services ?: new WpdbServiceRepository();
        $this->resources       = $resources ?: new WpdbServiceResourceRepository();
        $this->hours           = $hours ?: new WpdbServiceHoursRepository();
        $this->bookings        = $bookings ?: new WpdbBookingRepository();
        $this->staff           = $staff ?: new WpdbStaffRepository();
        $this->locations       = $locations ?: new WpdbLocationRepository();
    }

    /**
     * Get enabled services list.
     *
     * @return array<int,array<string,mixed>>
     */
    public function get_enabled_services() {
		$rows = $this->services->get_enabled_ordered_by_name();
		$services = array_map( array( $this, 'normalize_service' ), $rows );

		return array_values(
			array_filter(
				$services,
				function ( $service ) {
					return ! is_wp_error( $this->service_location_error( $service ) );
				}
			)
		);
	}

    /**
     * Get service by id.
     *
     * @param int $service_id Service ID.
     * @return array<string,mixed>|null
     */
    public function get_service( $service_id ) {
        $row = $this->services->get_by_id( $service_id );

        return is_array( $row ) ? $this->normalize_service( $row ) : null;
    }

    /**
     * Get resources for service.
     *
     * @param int $service_id Service ID.
     * @return array<int,array<string,mixed>>
     */
    public function get_resources( $service_id ) {
		$service_id = (int) $service_id;
		$rows       = $this->resources->get_enabled_by_service_id( $service_id );

		foreach ( $rows as &$row ) {
			$row['id']         = (int) $row['id'];
			$row['service_id'] = (int) $row['service_id'];
			$row['sort_order'] = (int) $row['sort_order'];
			$row['is_enabled'] = (int) $row['is_enabled'];
		}
		unset( $row );

		return $rows;
	}

    /**
     * The resource the core books a service at: its first enabled resource
     * (0 when the service has none).
     *
     * @param int $service_id Service ID.
     * @return int
     */
    public function default_resource_id( $service_id ) {
        $resources = $this->get_resources( $service_id );

        return empty( $resources ) ? 0 : (int) $resources[0]['id'];
    }

    /**
     * Resources of a service that are free for a time window, in the order they
     * are assigned.
     *
     * The core books one booking per time slot and service (capacity 1): the
     * window is free when no active booking of the service overlaps it, and the
     * booking goes to the service's first resource. Extensions that manage
     * several resources per service decide through
     * `se_booking_pro_available_resource_ids`.
     *
     * @param array<string,mixed> $service Normalized service.
     * @param array<string,mixed> $window  Validated window (`validate_window()`), at least `start_at_utc`, `end_at_utc`.
     * @param array<string,mixed> $context `source` (`slots`, `check`, `lock`, `statuses`), `resource_id` (requested, 0 = any), `staff_id`, `exclude_booking_id`.
     * @return array<int,int>|WP_Error Free resource IDs (empty when the window is taken).
     */
    public function available_resource_ids( array $service, array $window, array $context = array() ) {
        $context = array_merge(
            array(
                'source'             => 'check',
                'resource_id'        => 0,
                'staff_id'           => 0,
                'exclude_booking_id' => 0,
            ),
            $context
        );

        /**
         * Free resources of a service for a window. Return null to keep the core
         * rule (one booking per slot), an array of resource IDs in assignment
         * order (empty when the window is taken), or a WP_Error to reject the
         * request with that error. With `source` `lock` the call runs inside the
         * booking transaction, just before the row is inserted.
         *
         * @param array<int,int>|WP_Error|null $resource_ids Default null.
         * @param array<string,mixed>          $service      Normalized service.
         * @param array<string,mixed>          $window       Window: `date_local`, `start_time_local`, `end_time_local`, `start_at_utc`, `end_at_utc`.
         * @param array<string,mixed>          $context      `source`, `resource_id`, `staff_id`, `exclude_booking_id`.
         */
        $resource_ids = apply_filters( 'se_booking_pro_available_resource_ids', null, $service, $window, $context );
        if ( is_wp_error( $resource_ids ) ) {
            return $resource_ids;
        }
        if ( is_array( $resource_ids ) ) {
            return array_values( array_unique( array_map( 'intval', $resource_ids ) ) );
        }

        $service_id = (int) $service['id'];
        if ( 'lock' === $context['source'] ) {
            $taken = (bool) $this->bookings->find_active_conflict_for_update(
                $service_id,
                0,
                gmdate( 'Y-m-d H:i:s' ),
                (string) $window['end_at_utc'],
                (string) $window['start_at_utc']
            );
        } else {
            $taken = $this->bookings->count_active_resource_conflicts(
                $service_id,
                0,
                (string) $window['start_at_utc'],
                (string) $window['end_at_utc'],
                (int) $context['exclude_booking_id']
            ) > 0;
        }

        return $taken ? array() : array( $this->default_resource_id( $service_id ) );
    }

    /**
     * People on a booking. The core books the customer alone: one participant
     * and no separate guests. Extensions that take group bookings read their
     * own request fields and validate them through
     * `se_booking_pro_booking_participants`.
     *
     * @param array<string,mixed> $service Normalized service.
     * @param array<string,mixed> $request Request data (booking payload; `participants_count` for slot listing and availability checks).
     * @param string              $source  `slots`, `check`, `preview` or `create`.
     * @return array<string,mixed>|WP_Error `participants_count`, `guests_count`, `guests` (rows with `full_name`, `email`, `phone`).
     */
    public function resolve_participants( array $service, array $request, $source ) {
        $participants = array(
            'participants_count' => 1,
            'guests_count'       => 1,
            'guests'             => array(),
        );

        /**
         * People on a booking request. Return the array (`participants_count`
         * >= 1, `guests_count`, `guests`) or a WP_Error to reject the request.
         * `guests` rows are passed to `se_booking_pro_booking_inserted` for
         * storage; the core stores only the two counts on the booking.
         *
         * @param array<string,mixed> $participants Core: 1 participant, guests_count 1, no guest rows.
         * @param array<string,mixed> $request      Request data.
         * @param array<string,mixed> $service      Normalized service.
         * @param string              $source       `slots`, `check`, `preview` or `create`.
         */
        $filtered = apply_filters( 'se_booking_pro_booking_participants', $participants, $request, $service, (string) $source );
        if ( is_wp_error( $filtered ) ) {
            return $filtered;
        }
        if ( ! is_array( $filtered ) ) {
            return $participants;
        }

        return array(
            'participants_count' => max( 1, (int) ( $filtered['participants_count'] ?? 1 ) ),
            'guests_count'       => max( 0, (int) ( $filtered['guests_count'] ?? 0 ) ),
            'guests'             => isset( $filtered['guests'] ) && is_array( $filtered['guests'] ) ? array_values( $filtered['guests'] ) : array(),
        );
    }

    /**
     * Get staff list with optional service/date filtering.
     *
     * @param int    $service_id Service ID.
     * @param string $date_local Local date (Y-m-d).
     * @return array<int,array<string,mixed>>
     */
    public function get_staff( $service_id = 0, $date_local = '' ) {
		$service_id = (int) $service_id;
		$date_local = sanitize_text_field( (string) $date_local );

		if ( $service_id > 0 ) {
			$rows = $this->staff->listByService( $service_id );
		} elseif ( '' !== $date_local && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_local ) ) {
			$rows = $this->staff->listByDateRange( $date_local, $date_local );
		} else {
			$rows = $this->staff->listAll();
		}

		foreach ( $rows as &$row ) {
			$row['id']                = (int) ( $row['id'] ?? 0 );
			$row['name']              = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
			$row['email']             = sanitize_email( (string) ( $row['email'] ?? '' ) );
			$row['phone']             = sanitize_text_field( (string) ( $row['phone'] ?? '' ) );
			$row['role']              = sanitize_text_field( (string) ( $row['role'] ?? '' ) );
			$row['services']          = (string) ( $row['services'] ?? '' );
			$row['availability_json'] = (string) ( $row['availability_json'] ?? '' );
		}
		unset( $row );

		return $rows;
	}

    /**
     * Get location list with optional date filtering.
     *
     * @param string $date_local Optional local date filter (Y-m-d).
     * @return array<int,array<string,mixed>>
     */
    public function get_locations( $date_local = '' ) {
		$date_local = sanitize_text_field( (string) $date_local );

		if ( '' !== $date_local && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_local ) ) {
			$rows = $this->locations->listByDateRange( $date_local, $date_local );
		} else {
			$rows = $this->locations->listAll();
		}

		$bookable = $this->bookable_location_ids();
		$rows     = array_values(
			array_filter(
				(array) $rows,
				static function ( $row ) use ( $bookable ) {
					return in_array( (int) ( $row['id'] ?? 0 ), $bookable, true );
				}
			)
		);

		foreach ( $rows as &$row ) {
			$row['id']       = (int) ( $row['id'] ?? 0 );
			$row['name']     = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
			$row['address']  = sanitize_text_field( (string) ( $row['address'] ?? '' ) );
			$row['city']     = sanitize_text_field( (string) ( $row['city'] ?? '' ) );
			$row['country']  = sanitize_text_field( (string) ( $row['country'] ?? '' ) );
			$row['timezone'] = sanitize_text_field( (string) ( $row['timezone'] ?? 'UTC' ) );
			$row['timezone_label'] = TimezoneDisplay::label( $row['timezone'] );
		}
		unset( $row );

		return $rows;
	}

    /**
     * The primary location: the one with the lowest ID (the seeded "Default
     * Location" on new installs). New services are created at it.
     *
     * @return array<string,mixed>|null
     */
    public function primary_location() {
        return $this->locations->findPrimary();
    }

    /**
     * IDs of the locations whose services can be booked.
     *
     * Every saved location is bookable. Extensions can narrow or extend the
     * list through `se_booking_pro_bookable_location_ids`.
     *
     * @return array<int,int>
     */
    public function bookable_location_ids() {
        $ids = array();
        foreach ( (array) $this->locations->listAll() as $row ) {
            $ids[] = (int) ( $row['id'] ?? 0 );
        }

        /**
         * Locations whose services are offered for new bookings.
         *
         * @param array<int,int> $ids Location IDs (default: every location).
         */
        $ids = apply_filters( 'se_booking_pro_bookable_location_ids', $ids );

        return array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
    }

    /**
     * Whether services at a location can be booked.
     *
     * @param int $location_id Location ID.
     * @return bool
     */
    public function is_bookable_location( $location_id ) {
        return in_array( (int) $location_id, $this->bookable_location_ids(), true );
    }

    /**
     * Generate slot list for a service and date.
     *
     * @param int $service_id Service ID.
     * @param string $date_local Local date (Y-m-d).
     * @param int $participants Participants count (see resolve_participants()).
     * @param int $staff_id Staff ID.
     * @param int $location_id Location ID.
     * @return array<string,mixed>|WP_Error
     */
    public function generate_slots( $service_id, $date_local, $participants = 1, $staff_id = 0, $location_id = 0 ) {
        $service = $this->get_service( $service_id );
        if ( ! is_array( $service ) || empty( $service['is_enabled'] ) ) {
            return new WP_Error( 'invalid_service', __( 'Service is invalid or disabled.', 'se-booking' ) );
        }
		$service_location_error = $this->service_location_error( $service );
		if ( is_wp_error( $service_location_error ) ) {
			return $service_location_error;
		}

        $date_local   = sanitize_text_field( (string) $date_local );
        $staff_id     = (int) $staff_id;
        $location_id  = (int) $location_id;
		$service_location_id = (int) $service['location_id'];

        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_local ) ) {
            return new WP_Error( 'invalid_date', __( 'Date must be YYYY-MM-DD.', 'se-booking' ) );
        }

        if ( $location_id > 0 && $service_location_id !== $location_id ) {
            return new WP_Error( 'invalid_location', __( 'Selected location does not match service.', 'se-booking' ) );
        }
		$location_id = $service_location_id;

        $party = $this->resolve_participants( $service, array( 'participants_count' => max( 1, (int) $participants ) ), 'slots' );
        if ( is_wp_error( $party ) ) {
            return $party;
        }
        $participants = (int) $party['participants_count'];

        $hours = $this->get_day_hours( (int) $service['id'], $date_local );
        if ( is_wp_error( $hours ) ) {
            return $hours;
        }

        $closed = $this->is_date_closed( $service, $date_local, 'slots' );
        if ( false !== $closed ) {
            return array(
                'service_id'         => (int) $service['id'],
                'date'               => $date_local,
                'is_full_day_closed' => 1,
                'slots'              => array(),
                'note'               => is_wp_error( $closed ) ? $closed->get_error_message() : __( 'Service is closed on selected date.', 'se-booking' ),
            );
        }

        $interval_minutes = $this->resolve_slot_interval( $service );
        $duration_minutes = $this->resolve_duration_minutes( $service, $interval_minutes );
        $open_minutes     = $this->time_to_minutes( substr( (string) $hours['open_time_local'], 0, 5 ) );
        $close_minutes    = $this->time_to_minutes( substr( (string) $hours['close_time_local'], 0, 5 ) );

        $slots = array();

        for ( $start_minutes = $open_minutes; ( $start_minutes + $duration_minutes ) <= $close_minutes; $start_minutes += $interval_minutes ) {
            $end_minutes = $start_minutes + $duration_minutes;
            $start_hhmm  = $this->minutes_to_hhmm( $start_minutes );
            $end_hhmm    = $this->minutes_to_hhmm( $end_minutes );

            if ( false !== $this->is_slot_blocked( $service, $date_local, $start_hhmm, $end_hhmm, 'slots' ) ) {
                continue;
            }

            $window     = $this->validate_window( (int) $service['id'], $date_local, $start_hhmm, $end_hhmm );
            if ( is_wp_error( $window ) ) {
                continue;
            }

            $available_resources = $this->available_resource_ids(
                $service,
                $window,
                array(
                    'source'   => 'slots',
                    'staff_id' => $staff_id,
                )
            );
            if ( is_wp_error( $available_resources ) ) {
                $available_resources = array();
            }

            $staff_available = true;
            if ( $staff_id > 0 ) {
                $staff_available = $this->is_staff_available(
                    $staff_id,
                    (int) $service['id'],
                    $date_local,
                    $start_hhmm,
                    $end_hhmm,
                    (string) $window['start_at_utc'],
                    (string) $window['end_at_utc']
                );
            } else {
                // "Any available staff": the booking will need one of the service's staff to be free.
                $staff_available = $this->is_any_staff_available( (int) $service['id'], $window );
            }

            $pricing = $this->calculate_slot_pricing(
                $service,
                $date_local,
                $start_hhmm,
                $end_hhmm,
                (int) $window['slot_count'],
                $participants
            );

            $slots[] = array(
                'date'                => $date_local,
                'start_time'          => $start_hhmm,
                'end_time'            => $end_hhmm,
                'start_at_utc'        => (string) $window['start_at_utc'],
                'end_at_utc'          => (string) $window['end_at_utc'],
                'slot_count'          => (int) $window['slot_count'],
                'available_resources' => $available_resources,
                'available'           => ( ! empty( $available_resources ) && $staff_available ) ? 1 : 0,
                'staff_available'     => $staff_available ? 1 : 0,
                'pricing'             => $pricing,
            );
        }

        $result = array(
            'service_id'        => (int) $service['id'],
            'date'              => $date_local,
            'duration_minutes'  => $duration_minutes,
            'interval_minutes'  => $interval_minutes,
            'participants'      => $participants,
            'staff_id'          => $staff_id,
            'location_id'       => $location_id,
            'is_full_day_closed' => 0,
            'slots'             => $slots,
        );

        /**
         * Add data to an open day's availability result. Only new top-level keys
         * are kept; the core keys (including `slots`) cannot be changed here.
         *
         * @param array<string,mixed> $result  Availability result.
         * @param array<string,mixed> $context `service`, `date`, `participants`, `staff_id`, `location_id`.
         */
        $filtered = apply_filters(
            'se_booking_pro_availability_result',
            $result,
            array(
                'service'      => $service,
                'date'         => $date_local,
                'participants' => $participants,
                'staff_id'     => $staff_id,
                'location_id'  => $location_id,
            )
        );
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
     * Validate availability for a specific booking request.
     *
     * @param int $service_id Service ID.
     * @param int $resource_id Resource ID.
     * @param string $date_local Local date.
     * @param string $start_time_local Local start time.
     * @param string $end_time_local Local end time.
     * @param int $participants Participants count (see resolve_participants()).
     * @param int $staff_id Staff ID.
     * @param int $exclude_booking_id Booking to exclude from overlap checks.
     * @return array<string,mixed>|WP_Error
     */
    public function check_availability( $service_id, $resource_id, $date_local, $start_time_local, $end_time_local, $participants = 1, $staff_id = 0, $exclude_booking_id = 0 ) {
        $window = $this->validate_window( $service_id, $date_local, $start_time_local, $end_time_local );
        if ( is_wp_error( $window ) ) {
            return $window;
        }

        $service     = $window['service'];
        $resource_id = (int) $resource_id;
        $staff_id    = (int) $staff_id;

        $party = $this->resolve_participants( $service, array( 'participants_count' => max( 1, (int) $participants ) ), 'check' );
        if ( is_wp_error( $party ) ) {
            return $party;
        }

        $available = $this->available_resource_ids(
            $service,
            $window,
            array(
                'source'             => 'check',
                'resource_id'        => $resource_id,
                'staff_id'           => $staff_id,
                'exclude_booking_id' => (int) $exclude_booking_id,
            )
        );
        if ( is_wp_error( $available ) ) {
            return $available;
        }

        if ( $resource_id > 0 ) {
            $resource_ids = array_map(
                static function ( $resource ) {
                    return (int) ( $resource['id'] ?? 0 );
                },
                $this->get_resources( (int) $service['id'] )
            );
            if ( ! in_array( $resource_id, $resource_ids, true ) ) {
                return new WP_Error( 'invalid_resource', __( 'Selected resource is invalid for this service.', 'se-booking' ) );
            }
            if ( ! in_array( $resource_id, $available, true ) ) {
                return new WP_Error( 'slot_unavailable', __( 'This time is no longer available.', 'se-booking' ) );
            }
        } elseif ( empty( $available ) ) {
            return new WP_Error( 'slot_unavailable', __( 'This time is no longer available.', 'se-booking' ) );
        } else {
            $resource_id = (int) $available[0];
        }

        if ( $staff_id > 0 && ! $this->is_staff_available(
            $staff_id,
            (int) $service['id'],
            (string) $window['date_local'],
            (string) $window['start_time_local'],
            (string) $window['end_time_local'],
            (string) $window['start_at_utc'],
            (string) $window['end_at_utc'],
            (int) $exclude_booking_id
        ) ) {
            return new WP_Error( 'staff_unavailable', __( 'Selected staff member is unavailable for this time.', 'se-booking' ) );
        }
        if ( $staff_id <= 0 && ! $this->is_any_staff_available( (int) $service['id'], $window, (int) $exclude_booking_id ) ) {
            return new WP_Error( 'staff_unavailable', __( 'No staff member is available for this time.', 'se-booking' ) );
        }

        return array(
            'service'       => $service,
            'window'        => $window,
            'staff_id'      => $staff_id,
            'resource_id'   => $resource_id,
            'available'     => true,
        );
    }

    /**
     * Validate booking window and convert to UTC.
     *
     * @param int    $service_id Service ID.
     * @param string $date_local Date in Y-m-d.
     * @param string $start_time_local Start in H:i.
     * @param string $end_time_local End in H:i.
     * @return array<string,mixed>|WP_Error
     */
    public function validate_window( $service_id, $date_local, $start_time_local, $end_time_local ) {
        $service = $this->get_service( $service_id );
        if ( ! $service || empty( $service['is_enabled'] ) ) {
            return new WP_Error( 'invalid_service', __( 'Service is invalid or disabled.', 'se-booking' ) );
        }
		$service_location_error = $this->service_location_error( $service );
		if ( is_wp_error( $service_location_error ) ) {
			return $service_location_error;
		}

        $date_local       = sanitize_text_field( (string) $date_local );
        $start_time_local = sanitize_text_field( (string) $start_time_local );
        $end_time_local   = sanitize_text_field( (string) $end_time_local );

        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_local ) ) {
            return new WP_Error( 'invalid_date', __( 'Date must be YYYY-MM-DD.', 'se-booking' ) );
        }
        if ( ! preg_match( '/^\d{2}:\d{2}$/', $start_time_local ) || ! preg_match( '/^\d{2}:\d{2}$/', $end_time_local ) ) {
            return new WP_Error( 'invalid_time', __( 'Time must be HH:MM.', 'se-booking' ) );
        }

        $interval = (int) $service['slot_interval_minutes'];
        if ( ! in_array( $interval, array( 15, 30, 60 ), true ) ) {
            $interval = 30;
        }

        $start_minutes = $this->time_to_minutes( $start_time_local );
        $end_minutes   = $this->time_to_minutes( $end_time_local );
        if ( $end_minutes <= $start_minutes ) {
            return new WP_Error( 'invalid_window', __( 'End time must be after start time.', 'se-booking' ) );
        }

        $duration = $end_minutes - $start_minutes;
        if ( 0 !== $duration % $interval ) {
            return new WP_Error( 'invalid_interval', __( 'Time range must match service slot interval.', 'se-booking' ) );
        }

        $hours = $this->get_day_hours( (int) $service['id'], $date_local );
        if ( is_wp_error( $hours ) ) {
            return $hours;
        }

        $open_minutes  = $this->time_to_minutes( substr( (string) $hours['open_time_local'], 0, 5 ) );
        $close_minutes = $this->time_to_minutes( substr( (string) $hours['close_time_local'], 0, 5 ) );

        if ( $start_minutes < $open_minutes || $end_minutes > $close_minutes ) {
            return new WP_Error( 'outside_hours', __( 'Selected time is outside service hours.', 'se-booking' ) );
        }

        if ( 0 !== ( $start_minutes - $open_minutes ) % $interval ) {
            return new WP_Error( 'invalid_slot', __( 'Selected start time is not aligned with slot interval.', 'se-booking' ) );
        }

        $closed = $this->is_date_closed( $service, $date_local, 'window' );
        if ( false !== $closed ) {
            return is_wp_error( $closed ) ? $closed : new WP_Error( 'closed_day', __( 'Service is closed on selected date.', 'se-booking' ) );
        }

        $blocked = $this->is_slot_blocked( $service, $date_local, $start_time_local, $end_time_local, 'window' );
        if ( false !== $blocked ) {
            return is_wp_error( $blocked ) ? $blocked : new WP_Error( 'slot_blocked', __( 'Selected time is not available.', 'se-booking' ) );
        }

        $tz_name = (string) $service['timezone'];
        try {
            $tz = new \DateTimeZone( $tz_name );
        } catch ( \Exception $e ) {
            $tz = new \DateTimeZone( 'UTC' );
        }

        $start_local = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $date_local . ' ' . $start_time_local, $tz );
        $end_local   = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $date_local . ' ' . $end_time_local, $tz );
        if ( ! $start_local || ! $end_local ) {
            return new WP_Error( 'invalid_datetime', __( 'Invalid date/time selection.', 'se-booking' ) );
        }
        $now_local = new \DateTimeImmutable( 'now', $tz );
        if ( $start_local < $now_local ) {
            return new WP_Error( 'past_datetime', __( 'Past dates and times are not available for booking.', 'se-booking' ) );
        }
        if ( $start_local->format( 'Y-m-d' ) !== $end_local->format( 'Y-m-d' ) ) {
            return new WP_Error( 'cross_midnight', __( 'Booking cannot cross midnight.', 'se-booking' ) );
        }

        $start_utc = $start_local->setTimezone( new \DateTimeZone( 'UTC' ) );
        $end_utc   = $end_local->setTimezone( new \DateTimeZone( 'UTC' ) );

        return array(
            'service'            => $service,
            'date_local'         => $date_local,
            'start_time_local'   => $start_time_local,
            'end_time_local'     => $end_time_local,
            'interval'           => $interval,
            'slot_count'         => (int) ( $duration / $interval ),
            'start_at_utc'       => $start_utc->format( 'Y-m-d H:i:s' ),
            'end_at_utc'         => $end_utc->format( 'Y-m-d H:i:s' ),
            'display_timezone'   => $tz->getName(),
        );
    }

    /**
     * Get resource statuses for selected window.
     *
     * @param int    $service_id Service ID.
     * @param string $date_local Local date.
     * @param string $start_time_local Local start.
     * @param string $end_time_local Local end.
     * @param int    $staff_id Optional staff ID.
     * @return array<string,mixed>|WP_Error
     */
    public function resource_statuses( $service_id, $date_local, $start_time_local, $end_time_local, $staff_id = 0 ) {
        $window = $this->validate_window( $service_id, $date_local, $start_time_local, $end_time_local );
        if ( is_wp_error( $window ) ) {
            return $window;
        }

        $resources = $this->get_resources( $service_id );
        $free      = $this->available_resource_ids( $window['service'], $window, array( 'source' => 'statuses', 'staff_id' => (int) $staff_id ) );
        if ( is_wp_error( $free ) ) {
            return $free;
        }

        $statuses        = array();
        $available       = array();
        $staff_available = ( (int) $staff_id <= 0 ) ? $this->is_any_staff_available( (int) $service_id, $window ) : $this->is_staff_available(
            (int) $staff_id,
            (int) $service_id,
            (string) $window['date_local'],
            (string) $window['start_time_local'],
            (string) $window['end_time_local'],
            (string) $window['start_at_utc'],
            (string) $window['end_at_utc']
        );

        foreach ( $resources as $resource ) {
            $is_available = in_array( (int) $resource['id'], $free, true );

            if ( $is_available && $staff_available ) {
                $available[] = (int) $resource['id'];
            }

            $statuses[] = array(
                'resource_id'    => (int) $resource['id'],
                'resource_label' => (string) $resource['label'],
                'available'      => $is_available ? 1 : 0,
                'note'           => $is_available
                    ? __( 'Available for selected slot.', 'se-booking' )
                    : __( 'Unavailable for selected slot.', 'se-booking' ),
            );
        }

        return array(
            'window'              => $window,
            'resource_statuses'   => $statuses,
            'available_resources' => $available,
            'staff_available'     => $staff_available ? 1 : 0,
        );
    }

    /**
     * Get daily hours for a service/date.
     *
     * @param int    $service_id Service ID.
     * @param string $date_local Date.
     * @return array<string,mixed>|WP_Error
     */
    private function get_day_hours( $service_id, $date_local ) {
        $weekday = (int) gmdate( 'w', strtotime( $date_local ) );
        $row = $this->hours->get_by_service_and_weekday( $service_id, $weekday );

        if ( ! is_array( $row ) ) {
            return new WP_Error( 'hours_not_configured', __( 'Service hours are not configured for selected day.', 'se-booking' ) );
        }

        if ( ! empty( $row['is_closed'] ) ) {
            return new WP_Error( 'day_closed', __( 'Service is closed on selected day.', 'se-booking' ) );
        }

        return $row;
    }

    /**
     * Whether a whole date is blocked for a service, beyond its weekly hours.
     * The core blocks nothing itself; extensions decide through the filter.
     *
     * @param array<string,mixed> $service    Normalized service.
     * @param string              $date_local Date Y-m-d.
     * @param string              $source     `slots` (slot listing) or `window` (booking validation).
     * @return bool|WP_Error False when open; true or a WP_Error (its message is shown) when closed.
     */
    private function is_date_closed( array $service, $date_local, $source ) {
        /**
         * Close a date for a service. Return true, or a WP_Error whose code and
         * message the core returns, to close it; false leaves it open.
         *
         * @param bool|WP_Error       $closed     Default false.
         * @param string              $date_local Date Y-m-d in the service timezone.
         * @param int                 $service_id Service ID.
         * @param array<string,mixed> $context    `service` (normalized row), `source` (`slots` or `window`).
         */
        $closed = apply_filters( 'se_booking_pro_is_date_closed', false, (string) $date_local, (int) $service['id'], array( 'service' => $service, 'source' => (string) $source ) );

        return is_wp_error( $closed ) ? $closed : (bool) $closed;
    }

    /**
     * Whether a time range on an open date is blocked for a service.
     *
     * @param array<string,mixed> $service    Normalized service.
     * @param string              $date_local Date Y-m-d.
     * @param string              $start_time Start HH:MM.
     * @param string              $end_time   End HH:MM.
     * @param string              $source     `slots` (slot listing) or `window` (booking validation).
     * @return bool|WP_Error False when bookable; true or a WP_Error when blocked.
     */
    private function is_slot_blocked( array $service, $date_local, $start_time, $end_time, $source ) {
        /**
         * Block one slot (time range) of a service. Blocked slots are left out of
         * availability and rejected on booking. Return true, or a WP_Error whose
         * code and message the core returns, to block it.
         *
         * @param bool|WP_Error       $blocked    Default false.
         * @param array<string,mixed> $slot       `date` (Y-m-d), `start_time`, `end_time` (HH:MM, service timezone).
         * @param int                 $service_id Service ID.
         * @param array<string,mixed> $context    `service` (normalized row), `source` (`slots` or `window`).
         */
        $blocked = apply_filters(
            'se_booking_pro_slot_blocked',
            false,
            array(
                'date'       => (string) $date_local,
                'start_time' => (string) $start_time,
                'end_time'   => (string) $end_time,
            ),
            (int) $service['id'],
            array( 'service' => $service, 'source' => (string) $source )
        );

        return is_wp_error( $blocked ) ? $blocked : (bool) $blocked;
    }

    /**
     * Check staff availability for a window.
     *
     * @param int    $staff_id Staff ID.
     * @param int    $service_id Service ID.
     * @param string $date_local Date Y-m-d.
     * @param string $start_time_local Start HH:MM.
     * @param string $end_time_local End HH:MM.
     * @param string $start_at_utc Start UTC datetime.
     * @param string $end_at_utc End UTC datetime.
     * @param int    $exclude_booking_id Booking ID to exclude.
     * @return bool
     */
    public function is_staff_available( $staff_id, $service_id, $date_local, $start_time_local, $end_time_local, $start_at_utc = '', $end_at_utc = '', $exclude_booking_id = 0 ) {
        $staff_id = (int) $staff_id;
        if ( $staff_id <= 0 ) {
            return true;
        }

        $staff = $this->staff->findById( $staff_id );
        if ( ! is_array( $staff ) ) {
            return false;
        }

        if ( ! $this->is_staff_assigned_to_service( $staff, (int) $service_id ) ) {
            return false;
        }

        $start_minutes = $this->time_to_minutes( (string) $start_time_local );
        $end_minutes   = $this->time_to_minutes( (string) $end_time_local );
        if ( ! $this->is_staff_schedule_available( $staff, (string) $date_local, $start_minutes, $end_minutes ) ) {
            return false;
        }

        if ( '' === (string) $start_at_utc || '' === (string) $end_at_utc ) {
            $window = $this->validate_window( (int) $service_id, (string) $date_local, (string) $start_time_local, (string) $end_time_local );
            if ( is_wp_error( $window ) ) {
                return false;
            }
            $start_at_utc = (string) $window['start_at_utc'];
            $end_at_utc   = (string) $window['end_at_utc'];
        }

        return 0 === $this->bookings->count_active_staff_conflicts(
            $staff_id,
            (string) $start_at_utc,
            (string) $end_at_utc,
            (int) $exclude_booking_id
        );
    }

    /**
     * Whether a booking with "any available staff" can get a staff member for a window.
     *
     * Services with no staff assigned are not limited by staff (only by resources). Otherwise at least one
     * assigned staff member must be free, which is the same rule the booking step uses to pick one.
     *
     * @param int                 $service_id         Service ID.
     * @param array<string,mixed> $window             Window from validate_window().
     * @param int                 $exclude_booking_id Booking ID to exclude (rescheduling).
     * @return bool
     */
    public function is_any_staff_available( $service_id, array $window, $exclude_booking_id = 0 ) {
        $staff_rows = $this->get_staff( (int) $service_id, (string) $window['date_local'] );
        if ( empty( $staff_rows ) ) {
            return true;
        }

        foreach ( $staff_rows as $staff_row ) {
            $candidate = (int) ( $staff_row['id'] ?? 0 );
            if ( $candidate > 0 && $this->is_staff_available(
                $candidate,
                (int) $service_id,
                (string) $window['date_local'],
                (string) $window['start_time_local'],
                (string) $window['end_time_local'],
                (string) $window['start_at_utc'],
                (string) $window['end_at_utc'],
                (int) $exclude_booking_id
            ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve slot interval from service config.
     *
     * @param array<string,mixed> $service Service row.
     * @return int
     */
    private function resolve_slot_interval( array $service ) {
        $interval = (int) ( $service['slot_interval_minutes'] ?? 30 );
        if ( ! in_array( $interval, array( 15, 30, 60 ), true ) ) {
            $interval = 30;
        }

        return $interval;
    }

    /**
     * Resolve service duration in minutes.
     *
     * @param array<string,mixed> $service Service row.
     * @param int                 $interval Slot interval.
     * @return int
     */
    private function resolve_duration_minutes( array $service, $interval ) {
        $duration = (int) ( $service['duration_minutes'] ?? 0 );
        if ( $duration <= 0 ) {
            $duration = (int) ( $service['slot_interval_minutes'] ?? 30 );
        }

        if ( $duration <= 0 ) {
            $duration = 30;
        }

        if ( $duration < (int) $interval ) {
            $duration = (int) $interval;
        }

        if ( 0 !== ( $duration % (int) $interval ) ) {
            $duration = ( (int) ceil( $duration / (int) $interval ) ) * (int) $interval;
        }

        return $duration;
    }

    /**
     * Convert minutes to HH:MM.
     *
     * @param int $minutes Minutes.
     * @return string
     */
    private function minutes_to_hhmm( $minutes ) {
        $hours   = (int) floor( $minutes / 60 );
        $mins    = (int) ( $minutes % 60 );
        return sprintf( '%02d:%02d', $hours, $mins );
    }

    /**
     * Calculate the displayed price of one slot.
     *
     * @param array<string,mixed> $service      Service row.
     * @param string              $date_local   Date Y-m-d.
     * @param string              $start_time   Start HH:MM.
     * @param string              $end_time     End HH:MM.
     * @param int                 $slot_count   Slot count.
     * @param int                 $participants Participants count.
     * @return array<string,mixed>
     */
    private function calculate_slot_pricing( array $service, $date_local, $start_time, $end_time, $slot_count, $participants ) {
        // The booking quote's subtotal lines (base price per slot in the core).
        $lines    = ( new PricingService() )->subtotal_lines(
            array(
                'service'            => $service,
                'service_id'         => (int) $service['id'],
                'date_local'         => (string) $date_local,
                'slot_count'         => (int) $slot_count,
                'participants_count' => (int) $participants,
                'source'             => 'slots',
            )
        );
        $subtotal = 0.0;
        if ( ! is_wp_error( $lines ) ) {
            foreach ( $lines as $line ) {
                $subtotal += (float) $line['amount'];
            }
        }

        $subtotal = round( (float) $subtotal, 2 );
        $pricing  = array(
            'subtotal' => $subtotal,
            'total'    => $subtotal,
        );

        /**
         * Adjust the price shown for one slot in availability results. `subtotal`
         * is the base price and cannot change; `total` (number, >= 0) and new keys
         * are kept. Bookings are always priced by the quote pipeline.
         *
         * @param array<string,mixed> $pricing `subtotal`, `total`.
         * @param array<string,mixed> $context `service`, `date`, `start_time`, `end_time`, `slot_count`, `participants`.
         */
        $filtered = apply_filters(
            'se_booking_pro_slot_pricing',
            $pricing,
            array(
                'service'      => $service,
                'date'         => (string) $date_local,
                'start_time'   => (string) $start_time,
                'end_time'     => (string) $end_time,
                'slot_count'   => (int) $slot_count,
                'participants' => (int) $participants,
            )
        );
        if ( is_array( $filtered ) ) {
            if ( isset( $filtered['total'] ) && is_numeric( $filtered['total'] ) ) {
                $pricing['total'] = max( 0, round( (float) $filtered['total'], 2 ) );
            }
            foreach ( $filtered as $key => $value ) {
                if ( is_string( $key ) && ! array_key_exists( $key, $pricing ) ) {
                    $pricing[ $key ] = $value;
                }
            }
        }

        return $pricing;
    }

    /**
     * Check if staff is assigned to service.
     *
     * @param array<string,mixed> $staff Staff row.
     * @param int                 $service_id Service ID.
     * @return bool
     */
    private function is_staff_assigned_to_service( array $staff, $service_id ) {
        $services = $staff['services'] ?? '';
        if ( '' === (string) $services || null === $services ) {
            return true;
        }

        $parsed = array();
        if ( is_array( $services ) ) {
            $parsed = $services;
        } else {
            $json = json_decode( (string) $services, true );
            if ( is_array( $json ) ) {
                $parsed = $json;
            } else {
                $csv = str_replace( array( '[', ']', '"', '\'' ), '', (string) $services );
                $parsed = array_map( 'trim', explode( ',', $csv ) );
            }
        }

        foreach ( $parsed as $item ) {
            if ( (int) $item === (int) $service_id ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate staff schedule JSON for selected window.
     *
     * @param array<string,mixed> $staff Staff row.
     * @param string              $date_local Date Y-m-d.
     * @param int                 $start_minutes Start minutes.
     * @param int                 $end_minutes End minutes.
     * @return bool
     */
    private function is_staff_schedule_available( array $staff, $date_local, $start_minutes, $end_minutes ) {
        $raw = $staff['availability_json'] ?? '';
        if ( '' === (string) $raw || null === $raw ) {
            return true;
        }

        $schedule = json_decode( (string) $raw, true );
        if ( ! is_array( $schedule ) ) {
            return true;
        }

        $weekday       = (int) gmdate( 'w', strtotime( (string) $date_local ) );
        $weekday_names = array( 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday' );
        $day_name      = $weekday_names[ $weekday ] ?? '';
        $day_short     = substr( $day_name, 0, 3 );

        $entry = null;
        if ( isset( $schedule[ $weekday ] ) && is_array( $schedule[ $weekday ] ) ) {
            $entry = $schedule[ $weekday ];
        } elseif ( '' !== $day_name && isset( $schedule[ $day_name ] ) && is_array( $schedule[ $day_name ] ) ) {
            $entry = $schedule[ $day_name ];
        } elseif ( '' !== $day_short && isset( $schedule[ $day_short ] ) && is_array( $schedule[ $day_short ] ) ) {
            $entry = $schedule[ $day_short ];
        } elseif ( isset( $schedule[0] ) && is_array( $schedule[0] ) ) {
            foreach ( $schedule as $row ) {
                if ( ! is_array( $row ) ) {
                    continue;
                }
                $row_day = strtolower( (string) ( $row['day'] ?? $row['weekday'] ?? '' ) );
                if ( (string) $weekday === $row_day || $day_name === $row_day || $day_short === $row_day ) {
                    $entry = $row;
                    break;
                }
            }
        }

        if ( ! is_array( $entry ) ) {
            return true;
        }

        if ( ! empty( $entry['is_off'] ) ) {
            return false;
        }
        if ( array_key_exists( 'enabled', $entry ) && empty( $entry['enabled'] ) ) {
            return false;
        }

        $start_key = (string) ( $entry['start_time'] ?? $entry['start'] ?? $entry['from'] ?? '' );
        $end_key   = (string) ( $entry['end_time'] ?? $entry['end'] ?? $entry['to'] ?? '' );

        if ( '' !== $start_key && '' !== $end_key ) {
            $staff_start = $this->time_to_minutes( substr( $start_key, 0, 5 ) );
            $staff_end   = $this->time_to_minutes( substr( $end_key, 0, 5 ) );
            if ( $start_minutes < $staff_start || $end_minutes > $staff_end ) {
                return false;
            }
        }

        $breaks = $entry['breaks'] ?? $entry['break_times'] ?? array();
        if ( is_array( $breaks ) ) {
            foreach ( $breaks as $break ) {
                if ( ! is_array( $break ) ) {
                    continue;
                }

                $break_start = $this->time_to_minutes( substr( (string) ( $break['start'] ?? $break['from'] ?? '' ), 0, 5 ) );
                $break_end   = $this->time_to_minutes( substr( (string) ( $break['end'] ?? $break['to'] ?? '' ), 0, 5 ) );
                if ( $break_end > $break_start && $start_minutes < $break_end && $end_minutes > $break_start ) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Bump cache version for a runtime cache group.
     *
     * @param string $group Cache group.
     * @return void
     */
    public static function bump_cache_group( $group ) {
        update_option(
            self::cache_version_option_name( $group ),
            gmdate( 'YmdHis' ) . ':' . wp_rand( 1000, 9999 ),
            false
        );
    }

    /**
     * Read a transient-backed runtime cache entry.
     *
     * @param string   $group Cache group.
     * @param array    $parts Cache key parts.
     * @param int      $ttl   Time to live in seconds.
     * @param callable $producer Cache value producer.
     * @return mixed
     */
    private function remember_cache( $group, array $parts, $ttl, callable $producer ) {
        $cache_key = self::build_cache_key( $group, $parts );
        $cached    = get_transient( $cache_key );

        if ( false !== $cached ) {
            return $cached;
        }

        $value = call_user_func( $producer );
        if ( is_wp_error( $value ) ) {
            return $value;
        }

        set_transient( $cache_key, $value, max( 1, (int) $ttl ) );

        return $value;
    }

    /**
     * Build a versioned runtime cache key.
     *
     * @param string $group Cache group.
     * @param array  $parts Cache key parts.
     * @return string
     */
    private static function build_cache_key( $group, array $parts ) {
        $payload = wp_json_encode(
            array(
                'version' => self::cache_group_version( $group ),
                'parts'   => $parts,
            )
        );

        return 'se_booking_pro_cache_' . sanitize_key( (string) $group ) . '_' . md5( (string) $payload );
    }

    /**
     * Get the version option name for a runtime cache group.
     *
     * @param string $group Cache group.
     * @return string
     */
    private static function cache_version_option_name( $group ) {
        return 'se_booking_pro_cache_version_' . sanitize_key( (string) $group );
    }

    /**
     * Get the current version token for a runtime cache group.
     *
     * @param string $group Cache group.
     * @return string
     */
    private static function cache_group_version( $group ) {
        $version = get_option( self::cache_version_option_name( $group ), '1' );

        return is_scalar( $version ) ? (string) $version : '1';
    }

    /**
     * Normalize service row.
     *
     * @param array<string,mixed> $row Row.
     * @return array<string,mixed>
     */
    private function normalize_service( array $row ) {
        $row['id']                    = (int) $row['id'];
        $row['is_enabled']            = (int) $row['is_enabled'];
        $row['resource_count']        = (int) $row['resource_count'];
        $row['slot_interval_minutes'] = (int) $row['slot_interval_minutes'];
        $row['min_participants']      = (int) $row['min_participants'];
        $row['max_participants']      = (int) $row['max_participants'];
        $row['base_price']            = (float) $row['base_price'];
        $row['participant_price']     = (float) $row['participant_price'];
        $row['duration_minutes']      = isset( $row['duration_minutes'] ) ? (int) $row['duration_minutes'] : (int) $row['slot_interval_minutes'];
        $row['capacity']              = isset( $row['capacity'] ) ? (int) $row['capacity'] : (int) $row['max_participants'];
        $row['requires_guests']      = empty( $row['requires_guests'] ) ? 0 : 1;
        $row['max_guests']           = isset( $row['max_guests'] ) ? (int) $row['max_guests'] : 0;
        $row['location_id']           = isset( $row['location_id'] ) ? (int) $row['location_id'] : 0;
		$location = $row['location_id'] > 0 ? $this->locations->findById( $row['location_id'] ) : null;
		if ( is_array( $location ) ) {
			$location_timezone = sanitize_text_field( (string) ( $location['timezone'] ?? '' ) );
			$row['timezone'] = in_array( $location_timezone, timezone_identifiers_list(), true ) ? $location_timezone : 'UTC';
		}
		$row['timezone_label'] = TimezoneDisplay::label( (string) ( $row['timezone'] ?? 'UTC' ) );
        return $row;
    }

	/**
	 * Validate that a service has one existing, bookable location.
	 *
	 * @param array<string,mixed> $service Normalized service.
	 * @return true|WP_Error
	 */
	private function service_location_error( array $service ) {
		$location_id = (int) ( $service['location_id'] ?? 0 );
		if ( $location_id <= 0 || ! is_array( $this->locations->findById( $location_id ) ) ) {
			return new WP_Error( 'invalid_service_location', __( 'Service is not assigned to a valid location.', 'se-booking' ) );
		}
		if ( ! $this->is_bookable_location( $location_id ) ) {
			return new WP_Error( 'service_location_unavailable', __( 'This service is offered at another location and is not available for booking.', 'se-booking' ) );
		}

		return true;
	}

    /**
     * Convert HH:MM into minutes.
     *
     * @param string $time Time.
     * @return int
     */
    private function time_to_minutes( $time ) {
        $parts = explode( ':', $time );
        if ( count( $parts ) < 2 ) {
            return 0;
        }

        return ( (int) $parts[0] * 60 ) + (int) $parts[1];
    }
}
