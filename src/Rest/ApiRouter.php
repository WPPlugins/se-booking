<?php
/**
 * REST API route registrar.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Rest;

use SEBookingPro\Domain\Services\BookingService;
use SEBookingPro\Domain\Services\SettingsService;
use SEBookingPro\Extensions\PaymentProviderRegistry;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ApiRouter {
    /**
     * Booking service.
     *
     * @var BookingService
     */
    private $bookings;

    /** @var PaymentProviderRegistry */
    private $payment_providers;

    /**
     * Settings service.
     *
     * @var SettingsService
     */
    private $settings;

    /**
     * Constructor.
     *
     * @param BookingService  $bookings Booking service.
     * @param SettingsService $settings Settings service.
     * @param PaymentProviderRegistry|null $payment_providers Payment provider registry.
     */
    public function __construct( BookingService $bookings, SettingsService $settings, PaymentProviderRegistry $payment_providers = null ) {
        $this->bookings = $bookings;
        $this->settings = $settings;
        $this->payment_providers = $payment_providers;

        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    /**
     * Register all REST endpoints.
     *
     * @return void
     */
    public function register_routes() {
        $namespace = 'se-booking/v1';
        register_rest_route(
            $namespace,
            '/services',
            array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'get_services' ),
                'permission_callback' => array( $this, 'public_permission' ),
            )
        );

        register_rest_route(
            $namespace,
            '/staff',
            array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'get_staff' ),
                'permission_callback' => array( $this, 'public_permission' ),
            )
        );

        register_rest_route(
            $namespace,
            '/locations',
            array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'get_locations' ),
                'permission_callback' => array( $this, 'staff_permission' ),
            )
        );

        register_rest_route(
            $namespace,
            '/customers',
            array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'get_customers' ),
                'permission_callback' => array( $this, 'staff_permission' ),
            )
        );

        register_rest_route(
            $namespace,
            '/availability',
            array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'get_availability' ),
                'permission_callback' => array( $this, 'public_permission' ),
            )
        );

        register_rest_route(
            $namespace,
            '/book',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'post_book' ),
                'permission_callback' => array( $this, 'public_permission' ),
            )
        );

        register_rest_route(
            $namespace,
            '/checkin',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'post_checkin' ),
                'permission_callback' => array( $this, 'staff_permission' ),
            )
        );

        register_rest_route(
            $namespace,
            '/complete',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'post_complete' ),
                'permission_callback' => array( $this, 'staff_permission' ),
            )
        );

        register_rest_route(
            $namespace,
            '/cancel',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'post_cancel' ),
                'permission_callback' => array( $this, 'staff_permission' ),
            )
        );

        register_rest_route(
            $namespace,
            '/today-bookings',
            array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'get_today_bookings' ),
                'permission_callback' => array( $this, 'staff_permission' ),
            )
        );

        register_rest_route(
            $namespace,
            '/availability',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'post_availability' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            $namespace,
            '/bookings/preview',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'post_booking_preview' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            $namespace,
            '/bookings/create',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'post_booking_create' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            $namespace,
            '/bookings/(?P<id>\d+)/cancel',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'post_booking_cancel' ),
                'permission_callback' => static function () {
                    return current_user_can( 'manage_se_booking_bookings' );
                },
            )
        );

        register_rest_route(
            $namespace,
            '/payment/mark-paid',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'post_payment_mark_paid' ),
                'permission_callback' => static function () {
                    return current_user_can( 'manage_se_booking_bookings' );
                },
            )
        );

        register_rest_route(
            $namespace,
            '/payment/mark-failed',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'post_payment_mark_failed' ),
                'permission_callback' => static function () {
                    return current_user_can( 'manage_se_booking_bookings' );
                },
            )
        );

        register_rest_route(
            $namespace,
            '/payment/refund',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'post_payment_refund' ),
                'permission_callback' => static function () {
                    return current_user_can( 'manage_se_booking_bookings' );
                },
            )
        );

        if ( $this->payment_providers ) {
            $this->payment_providers->register_routes( $namespace );
        }
    }

    /**
     * Return enabled services.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public function get_services( WP_REST_Request $request ) {
        $services = $this->bookings->availability()->get_enabled_services();
        return $this->respond_success(
            array( 'services' => $services ),
            200
        );
    }

    /**
     * Return staff list.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public function get_staff( WP_REST_Request $request ) {
        $service_id = intval( $request->get_param( 'service_id' ) );
        $date_local = sanitize_text_field( (string) $request->get_param( 'date' ) );

        $staff = $this->bookings->availability()->get_staff( $service_id, $date_local );

        // Visitors choosing a staff member only see public profile fields:
        // contact details and schedules stay with users who manage bookings.
        if ( ! current_user_can( 'manage_se_booking_bookings' ) ) {
            $staff = array_map(
                static function ( $row ) {
                    return array(
                        'id'   => (int) ( $row['id'] ?? 0 ),
                        'name' => (string) ( $row['name'] ?? '' ),
                        'role' => (string) ( $row['role'] ?? '' ),
                    );
                },
                (array) $staff
            );
        }

        return $this->respond_success(
            array( 'staff' => $staff ),
            200
        );
    }

    /**
     * Return locations list.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public function get_locations( WP_REST_Request $request ) {
        $date_local = sanitize_text_field( (string) $request->get_param( 'date' ) );
        $locations  = $this->bookings->availability()->get_locations( $date_local );

        return $this->respond_success(
            array( 'locations' => $locations ),
            200
        );
    }

    /**
     * Return customers list.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public function get_customers( WP_REST_Request $request ) {
        $date_from = sanitize_text_field( (string) $request->get_param( 'date_from' ) );
        $date_to   = sanitize_text_field( (string) $request->get_param( 'date_to' ) );
        $search    = sanitize_text_field( (string) $request->get_param( 'q' ) );
        $page_param = $request->get_param( 'page' );
        if ( null === $page_param || '' === $page_param ) {
            return $this->respond_success(
                array( 'customers' => $this->bookings->get_customers( $date_from, $date_to, $search ) ),
                200
            );
        }
        $page      = max( 1, intval( $page_param ) );
        $per_page  = max( 1, min( 100, intval( $request->get_param( 'per_page' ) ?: 20 ) ) );
        $result    = $this->bookings->get_customers_page( $date_from, $date_to, $search, $page, $per_page );

        return $this->respond_success(
            $result,
            200
        );
    }

    /**
     * Availability slot endpoint (phase 6 API).
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public function get_availability( WP_REST_Request $request ) {
        $service_id   = intval( $request->get_param( 'service_id' ) );
        $date_local   = sanitize_text_field( (string) $request->get_param( 'date' ) );
        $staff_id     = intval( $request->get_param( 'staff_id' ) );
        $location_id  = intval( $request->get_param( 'location_id' ) );

        if ( $service_id <= 0 ) {
            return $this->respond_error(
                'invalid_service',
                __( 'Service ID is required.', 'se-booking' ),
                422
            );
        }
        if ( '' === $date_local ) {
            return $this->respond_error(
                'invalid_date',
                __( 'Date is required.', 'se-booking' ),
                422
            );
        }

        $payload = $this->filter_booking_request(
            array(
                'service_id'  => $service_id,
                'date'        => $date_local,
                'staff_id'    => $staff_id,
                'location_id' => $location_id,
            ),
            $request,
            'availability'
        );
        if ( is_wp_error( $payload ) ) {
            return $this->respond_wp_error( $payload, 422 );
        }
        // Party size: 1 in the core; extensions may add `participants` to the request data.
        $participants = max( 1, (int) ( $payload['participants'] ?? 1 ) );

        $result = $this->bookings->generate_slots(
            $service_id,
            $date_local,
            $participants,
            $staff_id,
            $location_id
        );

        if ( is_wp_error( $result ) ) {
            return $this->respond_wp_error( $result, 422 );
        }

        return $this->respond_success(
            array( 'availability' => $result ),
            200
        );
    }

    /**
     * Book endpoint (phase 6 API).
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public function post_book( WP_REST_Request $request ) {
        $contact_validation = $this->validate_booking_contacts( $request->get_param( 'customer_phone' ) );
        if ( is_wp_error( $contact_validation ) ) {
            return $this->respond_wp_error( $contact_validation, 422 );
        }

        $payload = array(
            'service_id'         => intval( $request->get_param( 'service_id' ) ),
            'resource_id'        => intval( $request->get_param( 'resource_id' ) ),
            'staff_id'           => intval( $request->get_param( 'staff_id' ) ),
            'location_id'        => intval( $request->get_param( 'location_id' ) ),
            'date'               => sanitize_text_field( (string) $request->get_param( 'date' ) ),
            'start_time'         => sanitize_text_field( (string) $request->get_param( 'start_time' ) ),
            'end_time'           => sanitize_text_field( (string) $request->get_param( 'end_time' ) ),
            'customer_name'      => sanitize_text_field( (string) $request->get_param( 'customer_name' ) ),
            'customer_email'     => sanitize_email( (string) $request->get_param( 'customer_email' ) ),
            'customer_phone'     => sanitize_text_field( (string) $request->get_param( 'customer_phone' ) ),
            'notes'              => sanitize_textarea_field( (string) $request->get_param( 'notes' ) ),
            'payment_method'     => sanitize_text_field( (string) $request->get_param( 'payment_method' ) ),
        );
        $payload = $this->filter_booking_request( $payload, $request, 'book' );
        if ( is_wp_error( $payload ) ) {
            return $this->respond_wp_error( $payload, 422 );
        }

        $result = $this->bookings->create_pending_booking( $payload );
        if ( is_wp_error( $result ) ) {
            return $this->respond_wp_error( $result, 422 );
        }

        $result = $this->created_booking_response( $result );
        return $this->respond_success(
            $this->filter_rest_response( array( 'booking' => $result, 'financial' => $result['financial'] ?? null ), 'bookings_create', $request, array( 'surface' => 'public_booking_create' ) ),
            201
        );
    }

    /**
     * Check-in endpoint (phase 6 API).
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public function post_checkin( WP_REST_Request $request ) {
        return $this->staff_lifecycle_response( $request, 'staff_checkin' );
    }

    /**
     * Complete endpoint (phase 6 API).
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public function post_complete( WP_REST_Request $request ) {
        return $this->staff_lifecycle_response( $request, 'staff_complete' );
    }

    /**
     * Staff cancel endpoint.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public function post_cancel( WP_REST_Request $request ) {
        return $this->staff_lifecycle_response( $request, 'staff_cancel' );
    }

    /**
     * Resolve the booking a staff request refers to and run a lifecycle action on it.
     *
     * @param WP_REST_Request $request Request.
     * @param string          $method  BookingService method: staff_checkin, staff_complete or staff_cancel.
     * @return WP_REST_Response
     */
    private function staff_lifecycle_response( WP_REST_Request $request, $method ) {
        $booking = $this->staff_booking_from_request( $request );
        if ( null === $booking ) {
            return $this->respond_error(
                'invalid_token',
                __( 'Booking UID and verification token are required.', 'se-booking' ),
                422
            );
        }

        $result = $this->bookings->$method( is_array( $booking ) ? (int) ( $booking['id'] ?? 0 ) : 0 );
        if ( is_wp_error( $result ) ) {
            return $this->respond_wp_error( $result, 409 );
        }

        return $this->respond_success(
            is_array( $result ) ? $result : array(),
            200
        );
    }
	
    /**
     * Today bookings endpoint (phase 6 API).
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public function get_today_bookings( WP_REST_Request $request ) {
        $date_local = sanitize_text_field( (string) ( $request->get_param( 'date_from' ) ?: $request->get_param( 'date' ) ) );
        $date_to    = sanitize_text_field( (string) $request->get_param( 'date_to' ) );
        $staff_id   = intval( $request->get_param( 'staff_id' ) );
        $service_id = intval( $request->get_param( 'service_id' ) );
        $status     = sanitize_key( (string) $request->get_param( 'status' ) );
        $page_param = $request->get_param( 'page' );
        $page       = null === $page_param || '' === $page_param ? 0 : max( 1, intval( $page_param ) );
        $per_page   = max( 1, min( 100, intval( $request->get_param( 'per_page' ) ?: 20 ) ) );

        $result = $this->bookings->get_today_bookings( $date_local, $staff_id, $service_id, $status, $date_to, $page, $per_page );

        // Keep the Admin Bookings API contract numeric even if a repository or
        // extension supplies a string value for this database flag.
        if ( isset( $result['bookings'] ) && is_array( $result['bookings'] ) ) {
            foreach ( $result['bookings'] as &$booking ) {
                if ( is_array( $booking ) ) {
                    $booking['checkin_status'] = isset( $booking['checkin_status'] ) ? (int) $booking['checkin_status'] : 0;
                }
            }
            unset( $booking );
        }

        return $this->respond_success(
            $result,
            200
        );
    }

    /**
     * Availability endpoint.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function post_availability( WP_REST_Request $request ) {
        $result = $this->bookings->availability()->resource_statuses(
            (int) $request->get_param( 'service_id' ),
            sanitize_text_field( (string) $request->get_param( 'date' ) ),
            sanitize_text_field( (string) $request->get_param( 'start_time' ) ),
            sanitize_text_field( (string) $request->get_param( 'end_time' ) )
        );

        if ( is_wp_error( $result ) ) {
            $result->add_data( array( 'status' => 422 ) );
            return $result;
        }

        $result['financial'] = isset( $result['quote'] ) && is_array( $result['quote'] ) ? $result['quote'] : array();
        $result = $this->filter_rest_response( $result, 'bookings_preview', $request, array( 'surface' => 'public_booking_preview' ) );
        return new WP_REST_Response( $result );
    }

    /**
     * Pricing preview endpoint.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function post_booking_preview( WP_REST_Request $request ) {
        $payload = $this->filter_booking_request(
            array(
                'service_id'         => (int) $request->get_param( 'service_id' ),
				'location_id'        => (int) $request->get_param( 'location_id' ),
                'date'               => sanitize_text_field( (string) $request->get_param( 'date' ) ),
                'start_time'         => sanitize_text_field( (string) $request->get_param( 'start_time' ) ),
                'end_time'           => sanitize_text_field( (string) $request->get_param( 'end_time' ) ),
            ),
            $request,
            'bookings_preview'
        );
        if ( is_wp_error( $payload ) ) {
            $payload->add_data( array( 'status' => 422 ) );
            return $payload;
        }

        $result = $this->bookings->preview_pricing( $payload );

        if ( is_wp_error( $result ) ) {
            $result->add_data( array( 'status' => 422 ) );
            return $result;
        }

        return new WP_REST_Response( $result );
    }

    /**
     * Create pending booking endpoint.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function post_booking_create( WP_REST_Request $request ) {
        $contact_validation = $this->validate_booking_contacts( $request->get_param( 'customer_phone' ) );
        if ( is_wp_error( $contact_validation ) ) {
            $contact_validation->add_data( array( 'status' => 422 ) );
            return $contact_validation;
        }

        $payload = array(
            'service_id'         => (int) $request->get_param( 'service_id' ),
            'resource_id'        => (int) $request->get_param( 'resource_id' ),
			'location_id'        => (int) $request->get_param( 'location_id' ),
            'date'               => sanitize_text_field( (string) $request->get_param( 'date' ) ),
            'start_time'         => sanitize_text_field( (string) $request->get_param( 'start_time' ) ),
            'end_time'           => sanitize_text_field( (string) $request->get_param( 'end_time' ) ),
            'customer_name'      => sanitize_text_field( (string) $request->get_param( 'customer_name' ) ),
            'customer_email'     => sanitize_email( (string) $request->get_param( 'customer_email' ) ),
            'customer_phone'     => sanitize_text_field( (string) $request->get_param( 'customer_phone' ) ),
            'payment_method'     => sanitize_text_field( (string) $request->get_param( 'payment_method' ) ),
        );
        $payload = $this->filter_booking_request( $payload, $request, 'bookings_create' );
        if ( is_wp_error( $payload ) ) {
            $payload->add_data( array( 'status' => 422 ) );
            return $payload;
        }

        $result = $this->bookings->create_pending_booking( $payload );
        if ( is_wp_error( $result ) ) {
            $result->add_data( array( 'status' => 422 ) );
            return $result;
        }

        $result = $this->created_booking_response( $result );
        return new WP_REST_Response( $this->filter_rest_response( $result, 'bookings_create', $request, array( 'surface' => 'public_booking_create' ) ), 201 );
    }

    /**
     * Cancel booking endpoint.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function post_booking_cancel( WP_REST_Request $request ) {
        $ok = $this->bookings->cancel_booking( (int) $request['id'] );
        if ( ! $ok ) {
            return new WP_Error( 'cancel_failed', __( 'Unable to cancel booking.', 'se-booking' ), array( 'status' => 500 ) );
        }

        return new WP_REST_Response( array( 'success' => true ) );
    }

    /**
     * Mark a booking payment as paid.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public function post_payment_mark_paid( WP_REST_Request $request ) {
        $booking_id = (int) $request->get_param( 'booking_id' );
        if ( $booking_id <= 0 ) {
            return $this->respond_error(
                'invalid_booking',
                __( 'Booking ID is required.', 'se-booking' ),
                422
            );
        }

        $method = sanitize_key( (string) $request->get_param( 'payment_method' ) );
        $result = $this->bookings->mark_payment_paid( $booking_id, $method );
        if ( is_wp_error( $result ) ) {
            return $this->respond_wp_error( $result, 422 );
        }

        $booking = $this->bookings->get_booking( $booking_id );
        return $this->respond_success(
            array( 'booking' => $booking ),
            200
        );
    }

    /**
     * Mark a booking payment as failed.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public function post_payment_mark_failed( WP_REST_Request $request ) {
        $booking_id = (int) $request->get_param( 'booking_id' );
        if ( $booking_id <= 0 ) {
            return $this->respond_error( 'invalid_booking', __( 'Booking ID is required.', 'se-booking' ), 422 );
        }

        $result = $this->bookings->mark_payment_failed( $booking_id );
        if ( is_wp_error( $result ) ) {
            return $this->respond_wp_error( $result, 422 );
        }

        return $this->respond_success( array( 'booking' => $this->bookings->get_booking( $booking_id ) ), 200 );
    }

    /**
     * Mark a booking payment as refunded.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public function post_payment_refund( WP_REST_Request $request ) {
        $booking_id = (int) $request->get_param( 'booking_id' );
        if ( $booking_id <= 0 ) {
            return $this->respond_error(
                'invalid_booking',
                __( 'Booking ID is required.', 'se-booking' ),
                422
            );
        }

        $result = $this->bookings->mark_payment_refunded( $booking_id );
        if ( is_wp_error( $result ) ) {
            return $this->respond_wp_error( $result, 422 );
        }

        $booking = $this->bookings->get_booking( $booking_id );
        return $this->respond_success(
            array( 'booking' => $booking ),
            200
        );
    }
    /**
     * Permission callback for public endpoints.
     *
     * @param WP_REST_Request $request Request.
     * @return true|WP_Error
     */
    public function public_permission( WP_REST_Request $request ) {
        $nonce = $this->extract_nonce( $request );
        if ( '' === $nonce ) {
            // Keep old clients functional while supporting nonce validation when provided.
            return true;
        }

        if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            return new WP_Error(
                'forbidden',
                __( 'Invalid security nonce.', 'se-booking' ),
                array( 'status' => 403 )
            );
        }

        return true;
    }

    /**
     * Permission callback for staff endpoints.
     *
     * @param WP_REST_Request $request Request.
     * @return true|WP_Error
     */
    public function staff_permission( WP_REST_Request $request ) {
        $nonce = $this->extract_nonce( $request );
        if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            return new WP_Error(
                'forbidden',
                __( 'Valid security nonce is required.', 'se-booking' ),
                array( 'status' => 403 )
            );
        }

        if ( ! is_user_logged_in() || ! current_user_can( 'manage_se_booking_bookings' ) ) {
            return new WP_Error(
                'forbidden',
                __( 'You do not have permission for this action.', 'se-booking' ),
                array( 'status' => 403 )
            );
        }

        return true;
    }

    /**
     * Resolve the booking a staff lifecycle request refers to.
     *
     * Core understands `booking_uid` + `verification_token`. Extensions may resolve
     * other booking references first.
     *
     * @param WP_REST_Request $request Request.
     * @return array<string,mixed>|false|null Booking, false when not found, null when the request names no booking.
     */
    private function staff_booking_from_request( WP_REST_Request $request ) {
        /**
         * Resolve the booking for a staff check-in / complete / cancel request.
         * Return a booking array, false for "not found", or null to let core
         * use `booking_uid` + `verification_token`.
         *
         * @param array<string,mixed>|false|null $booking Booking.
         * @param WP_REST_Request                $request Request.
         */
        $booking = apply_filters( 'se_booking_pro_staff_booking_lookup', null, $request );
        if ( null !== $booking ) {
            return is_array( $booking ) ? $booking : false;
        }

        $booking_uid        = sanitize_text_field( (string) $request->get_param( 'booking_uid' ) );
        $verification_token = sanitize_text_field( (string) $request->get_param( 'verification_token' ) );
        if ( '' === $booking_uid || '' === $verification_token ) {
            return null;
        }

        $booking = $this->bookings->get_booking_by_credentials( $booking_uid, $verification_token );
        return is_array( $booking ) ? $booking : false;
    }

    /**
     * Validate the booking customer's contact fields.
     *
     * @param mixed $customer_phone Customer phone.
     * @return true|WP_Error
     */
    private function validate_booking_contacts( $customer_phone ) {
        if ( ! $this->is_valid_booking_phone( $customer_phone ) ) {
            return new WP_Error( 'invalid_customer_phone', __( 'A valid phone number is required.', 'se-booking' ) );
        }

        return true;
    }

    /**
     * Let extensions add their own request fields to booking request data.
     *
     * @param array<string,mixed> $payload   Core request data.
     * @param WP_REST_Request     $request   Request.
     * @param string              $route_key `availability`, `bookings_preview`, `book` or `bookings_create`.
     * @return array<string,mixed>|WP_Error
     */
    private function filter_booking_request( array $payload, WP_REST_Request $request, $route_key ) {
        /**
         * Booking request data built from a REST request, before availability,
         * pricing or booking runs. Add your own sanitized keys (core keys cannot
         * be changed) or return a WP_Error to reject the request (HTTP 422).
         *
         * @param array<string,mixed> $payload   Core request data.
         * @param WP_REST_Request     $request   Request.
         * @param string              $route_key `availability` (GET /availability), `bookings_preview` (POST /bookings/preview), `book` (POST /book) or `bookings_create` (POST /bookings/create).
         */
        $filtered = apply_filters( 'se_booking_pro_booking_request', $payload, $request, (string) $route_key );
        if ( is_wp_error( $filtered ) ) {
            return $filtered;
        }
        foreach ( is_array( $filtered ) ? $filtered : array() as $key => $value ) {
            if ( is_string( $key ) && ! array_key_exists( $key, $payload ) ) {
                $payload[ $key ] = $value;
            }
        }

        return $payload;
    }

    /**
     * Validate a phone number using the accepted display format.
     *
     * @param mixed $phone Phone number.
     * @return bool
     */
    private function is_valid_booking_phone( $phone ) {
        $phone = trim( (string) $phone );
        if ( '' === $phone || ! preg_match( '/^(?:\+?[0-9]|\()[0-9()\s.-]*$/', $phone ) ) {
            return false;
        }

        preg_match_all( '/\d/', $phone, $digits );
        return count( $digits[0] ) >= 7 && count( $digits[0] ) <= 15;
    }

    /**
     * Extract nonce from headers or request body/query.
     *
     * @param WP_REST_Request $request Request.
     * @return string
     */
    private function extract_nonce( WP_REST_Request $request ) {
        $nonce = sanitize_text_field( (string) $request->get_header( 'X-WP-Nonce' ) );
        if ( '' !== $nonce ) {
            return $nonce;
        }

        return sanitize_text_field( (string) $request->get_param( 'nonce' ) );
    }

    /**
     * Build consistent success response payload.
     *
     * @param array<string,mixed> $data Data payload.
     * @param int                 $status HTTP status code.
     * @return WP_REST_Response
     */
    private function respond_success( array $data, $status = 200 ) {
        $payload = array(
            'success' => true,
            'data'    => $data,
            'error'   => null,
        );

        return new WP_REST_Response( $payload, (int) $status );
    }

    /**
     * Attach the frozen financial projection to a newly created booking response.
     *
     * @param array<string,mixed> $result Creation result.
     * @return array<string,mixed>
     */
    private function created_booking_response( array $result ) {
        $booking = $this->bookings->get_booking( (int) ( $result['booking_id'] ?? 0 ) );
        $financial = is_array( $booking ) && isset( $booking['financial_snapshot'] ) && is_array( $booking['financial_snapshot'] )
            ? $booking['financial_snapshot']
            : null;
        $result['financial'] = $financial;
		if ( is_array( $booking ) ) {
			foreach ( array( 'location_id', 'location_name', 'location_timezone', 'display_timezone', 'timezone_label', 'booking_date', 'start_time', 'end_time' ) as $key ) {
				if ( array_key_exists( $key, $booking ) ) {
					$result[ $key ] = $booking[ $key ];
				}
			}
		}
        return $result;
    }

    /**
     * Apply the public REST extension projection without permitting core data to be overwritten.
     *
     * Addons may return JSON-safe public fields under the `extensions` key only.
     *
     * @param array<string,mixed> $data Response data.
     * @param string $route_key Stable route key.
     * @param WP_REST_Request $request Request.
     * @param array<string,mixed> $context Public rendering context.
     * @return array<string,mixed>
     */
    private function filter_rest_response( array $data, $route_key, WP_REST_Request $request, array $context = array() ) {
        $data['extensions'] = array();
        $filter_data = $data;
        unset( $filter_data['checkout_token'] );
        if ( isset( $filter_data['booking'] ) && is_array( $filter_data['booking'] ) ) {
            unset( $filter_data['booking']['checkout_token'] );
        }
        $filtered = apply_filters( 'se_booking_pro_rest_response', $filter_data, sanitize_key( (string) $route_key ), $request, $context );
        if ( is_array( $filtered ) && isset( $filtered['extensions'] ) && is_array( $filtered['extensions'] ) ) {
            $data['extensions'] = $this->public_rest_data( $filtered['extensions'] );
        }
        return $data;
    }

    /** @return array<string,mixed> */
    private function public_rest_data( array $data ) {
        $safe = array();
        foreach ( $data as $key => $value ) {
            $key = sanitize_key( (string) $key );
            if ( '' === $key || preg_match( '/(secret|token|password|customer|email|phone|payload|metadata)/', $key ) ) { continue; }
            if ( is_scalar( $value ) ) { $safe[ $key ] = sanitize_text_field( (string) $value ); }
            elseif ( is_array( $value ) ) { $safe[ $key ] = $this->public_rest_data( $value ); }
        }
        return $safe;
    }

    /**
     * Build consistent error response payload.
     *
     * @param string $code Error code.
     * @param string $message Error message.
     * @param int    $status HTTP status code.
     * @param array<string,mixed> $details Error details.
     * @return WP_REST_Response
     */
    private function respond_error( $code, $message, $status = 400, array $details = array() ) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'data'    => null,
                'error'   => array(
                    'code'    => sanitize_key( (string) $code ),
                    'message' => (string) $message,
                    'details' => $details,
                ),
            ),
            (int) $status
        );
    }

    /**
     * Convert WP_Error into consistent error response payload.
     *
     * @param WP_Error $error WP error.
     * @param int      $fallback_status Fallback status code.
     * @return WP_REST_Response
     */
    private function respond_wp_error( WP_Error $error, $fallback_status = 400 ) {
        $data   = $error->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : (int) $fallback_status;

        return $this->respond_error(
            (string) $error->get_error_code(),
            (string) $error->get_error_message(),
            $status,
            is_array( $data ) ? $data : array()
        );
    }
}
