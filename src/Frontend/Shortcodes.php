<?php
/**
 * Frontend shortcode and assets handler.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Frontend;

use SEBookingPro\Domain\Services\BookingService;
use SEBookingPro\Domain\Services\SettingsService;
use SEBookingPro\Extensions\PaymentProviderRegistry;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Shortcodes {
    /**
     * Settings service.
     *
     * @var SettingsService
     */
    private $settings;

    /**
     * Booking service.
     *
     * @var BookingService
     */
    private $bookings;

    /** @var PaymentProviderRegistry */
    private $payment_providers;

    /**
     * Constructor.
     *
     * @param SettingsService $settings Settings.
     * @param BookingService  $bookings Bookings.
     * @param PaymentProviderRegistry|null $payment_providers Payment providers.
     */
    public function __construct( SettingsService $settings, BookingService $bookings, PaymentProviderRegistry $payment_providers = null ) {
        $this->settings = $settings;
        $this->bookings = $bookings;
        $this->payment_providers = $payment_providers;

        add_shortcode( 'se_booking', array( $this, 'render_shortcode' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
    }

    /**
     * Enqueue frontend files when shortcode exists.
     *
     * @return void
     */
    public function enqueue_assets() {
        if ( ! is_singular() ) {
            return;
        }

        global $post;
        if ( ! $post instanceof \WP_Post ) {
            return;
        }
        if ( ! has_shortcode( $post->post_content, 'se_booking' ) ) {
            return;
        }

        wp_enqueue_style(
            'se-booking-pro-frontend',
            SE_BOOKING_PRO_URL . 'assets/css/frontend.css',
            array(),
            SE_BOOKING_PRO_VERSION
        );
        wp_enqueue_style(
            'se-booking-pro-core-frontend',
            SE_BOOKING_PRO_URL . 'assets/css/core-frontend.css',
            array( 'se-booking-pro-frontend' ),
            SE_BOOKING_PRO_VERSION
        );
        wp_enqueue_script(
            'se-booking-pro-frontend',
            SE_BOOKING_PRO_URL . 'assets/js/frontend.js',
            array(),
            SE_BOOKING_PRO_VERSION,
            true
        );

        $services                = $this->bookings->availability()->get_enabled_services();
        $locations               = $this->bookings->availability()->get_locations();
        $branding                = $this->settings->get_branding_settings();
        $payment_settings        = $this->settings->get_payment_settings();
        $payment_methods         = $this->payment_providers ? $this->public_payment_methods( $this->payment_providers->get_available_methods( array( 'surface' => 'frontend' ) ) ) : array();
        $pay_at_location_enabled = ! empty( $payment_settings['enable_pay_at_location'] );
        if ( $pay_at_location_enabled ) {
            $payment_methods[] = array( 'id' => 'pay_at_location', 'label' => __( 'Pay at Location', 'se-booking' ), 'supports' => array( 'offline' ), 'client_config' => array() );
        }
        if ( empty( $payment_methods ) ) {
            $payment_methods[] = array( 'id' => 'manual', 'label' => __( 'Reserve Now', 'se-booking' ), 'supports' => array( 'manual' ), 'client_config' => array() );
        }
        $default_payment_method  = (string) ( $payment_methods[0]['id'] ?? 'manual' );

        wp_add_inline_style(
            'se-booking-pro-frontend',
            sprintf(
                '.se-booking-app{--se-booking-primary:%1$s;--se-booking-secondary:%2$s;}',
                esc_html( (string) ( $branding['primary_color'] ?? '#2747e0' ) ),
                esc_html( (string) ( $branding['secondary_color'] ?? '#1a33b0' ) )
            )
        );

        $bootstrap = array(
                'restUrl'               => esc_url_raw( rest_url( 'se-booking/v1' ) ),
                'nonce'                 => wp_create_nonce( 'wp_rest' ),
                'isLoggedIn'            => is_user_logged_in() ? 1 : 0,
                'services'              => $services,
                'locations'             => $locations,
                'branding'              => $branding,
                'currency'              => (string) $payment_settings['currency'],
                'payAtLocationEnabled'  => $pay_at_location_enabled ? 1 : 0,
                'defaultPaymentMethod'  => $default_payment_method,
                'paymentMethods'        => $payment_methods,
                'extensions'            => array(),
                'strings'               => array(
                    'loading'              => __( 'Loading...', 'se-booking' ),
                    'error'                => __( 'Request failed.', 'se-booking' ),
                    'serviceRequired'      => __( 'Please select a service.', 'se-booking' ),
                    'staffAny'             => __( 'Any available staff', 'se-booking' ),
                    'staffAnyDescription'  => __( 'SE Booking will assign any staff member available for your selected slot.', 'se-booking' ),
                    'dateRequired'         => __( 'Please choose a booking date.', 'se-booking' ),
                    'slotRequired'         => __( 'Please choose an available time slot.', 'se-booking' ),
                    'customerNameRequired' => __( 'Customer name is required.', 'se-booking' ),
                    'customerEmailRequired'=> __( 'A valid customer email is required.', 'se-booking' ),
                    'customerPhoneRequired'=> __( 'A valid phone number is required.', 'se-booking' ),
                    'availabilityFailed'   => __( 'Unable to fetch availability.', 'se-booking' ),
                    'staffFailed'          => __( 'Unable to load staff availability.', 'se-booking' ),
                    'bookingFailed'        => __( 'Unable to create booking.', 'se-booking' ),
                    'paymentFailed'        => __( 'Payment failed.', 'se-booking' ),
                    'paymentCancelled'     => __( 'Payment was cancelled.', 'se-booking' ),
                    'noServices'           => __( 'No services are available for booking yet.', 'se-booking' ),
                    'noSlots'              => __( 'No time slots are available for the selected date.', 'se-booking' ),
                    'durationLabel'        => __( 'Duration', 'se-booking' ),
                    'priceFromLabel'       => __( 'From', 'se-booking' ),
                    'labelLocation'        => __( 'Location', 'se-booking' ),
                    'labelService'         => __( 'Service', 'se-booking' ),
                    'labelStaff'           => __( 'Staff', 'se-booking' ),
                    'labelDate'            => __( 'Date', 'se-booking' ),
                    'labelTime'            => __( 'Time', 'se-booking' ),
                    'labelCustomer'        => __( 'Customer', 'se-booking' ),
                    'labelTotal'           => __( 'Total', 'se-booking' ),
                    'slotAvailableLabel'   => __( 'Available', 'se-booking' ),
                    'slotUnavailableLabel' => __( 'Unavailable', 'se-booking' ),
                    'continueToPayment'    => __( 'Continue', 'se-booking' ),
                    'payNowLabel'          => __( 'Pay Now', 'se-booking' ),
                    'payAtLocationLabel'   => __( 'Pay at Location', 'se-booking' ),
                    'manualLabel'          => __( 'Reserve Now', 'se-booking' ),
                    'reserveBooking'       => __( 'Reserve Booking', 'se-booking' ),
                    'pendingStatus'        => __( 'pending', 'se-booking' ),
                    'confirmedStatus'      => __( 'confirmed', 'se-booking' ),
                    'manualPendingMessage' => __( 'Your booking is pending. Please complete payment or contact the business before the lock expires.', 'se-booking' ),
                    'payAtLocationHelp'    => __( 'Your booking will be confirmed now and payment will be collected at the location.', 'se-booking' ),
                    'manualPendingHelp'    => __( 'Your booking will stay pending until payment is completed.', 'se-booking' ),
                    /* translators: %s: formatted booking total. */
                    'noPaymentRequired'    => __( 'No payment is required for this booking. Total: %s.', 'se-booking' ),
                    'confirmationHelp'     => __( 'Keep your booking number for check-in and support.', 'se-booking' ),
                    'bookingSummaryTitle'  => __( 'Booking Summary', 'se-booking' ),
                    'changeSelectionLabel' => __( 'Change selection', 'se-booking' ),
                    'bookAnotherLabel'     => __( 'Book Another Slot', 'se-booking' ),
                ),
            );
        $filtered_bootstrap = apply_filters( 'se_booking_pro_frontend_bootstrap', $bootstrap, array( 'surface' => 'booking_form' ) );
        if ( is_array( $filtered_bootstrap ) && isset( $filtered_bootstrap['extensions'] ) && is_array( $filtered_bootstrap['extensions'] ) ) {
            $bootstrap['extensions'] = $this->public_json_data( $filtered_bootstrap['extensions'] );
        }
        wp_localize_script( 'se-booking-pro-frontend', 'seBookingBooking', $bootstrap );
    }

    /**
     * Render booking shortcode.
     *
     * @return string
     */
    public function render_shortcode() {
        $branding  = $this->settings->get_branding_settings();
        $services  = $this->bookings->availability()->get_enabled_services();
		

        ob_start();
        $template = SE_BOOKING_PRO_DIR . 'templates/frontend/booking-form.php';
        if ( file_exists( $template ) ) {
            include $template;
        }

        return (string) ob_get_clean();
    }

    /** @return array<int,array<string,mixed>> */
    private function public_payment_methods( array $methods ) {
        $safe = array();
        foreach ( $methods as $method ) {
            if ( ! is_array( $method ) ) { continue; }
            $id = sanitize_key( (string) ( $method['id'] ?? '' ) );
            if ( '' === $id ) { continue; }
            $supports = array();
            foreach ( (array) ( $method['supports'] ?? array() ) as $support ) {
                $support = sanitize_key( (string) $support );
                if ( '' !== $support ) { $supports[] = $support; }
            }
            $safe[] = array(
                'id'            => $id,
                'label'         => sanitize_text_field( (string) ( $method['label'] ?? $id ) ),
                'supports'      => array_values( array_unique( $supports ) ),
                'client_config' => $this->public_json_data( is_array( $method['client_config'] ?? null ) ? $method['client_config'] : array() ),
            );
        }
        return $safe;
    }

    /** @return array<string,mixed> */
    private function public_json_data( array $data ) {
        $safe = array();
        foreach ( $data as $key => $value ) {
            $key = sanitize_key( (string) $key );
            if ( '' === $key || false !== strpos( $key, 'secret' ) || false !== strpos( $key, 'token' ) || false !== strpos( $key, 'password' ) ) { continue; }
            if ( is_scalar( $value ) ) { $safe[ $key ] = sanitize_text_field( (string) $value ); }
            elseif ( is_array( $value ) ) { $safe[ $key ] = $this->public_json_data( $value ); }
        }
        return $safe;
    }
}
