<?php
/**
 * Plugin runtime orchestrator.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Core;

use SEBookingPro\Admin\AdminApp;
use SEBookingPro\Domain\Services\BookingService;
use SEBookingPro\Domain\Services\EmailService;
use SEBookingPro\Domain\Services\SettingsService;
use SEBookingPro\Extensions\PaymentProviderRegistry;
use SEBookingPro\Extensions\PaymentService;
use SEBookingPro\Frontend\Shortcodes;
use SEBookingPro\Frontend\LocationStep;
use SEBookingPro\Infrastructure\Database\Schema;
use SEBookingPro\Infrastructure\Database\Migrator;
use SEBookingPro\Rest\ApiRouter;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Plugin {
    /**
     * Singleton instance.
     *
     * @var Plugin|null
     */
    private static $instance = null;

    /**
     * Booking service.
     *
     * @var BookingService
     */
    private $booking_service;

    /**
     * Settings service.
     *
     * @var SettingsService
     */
    private $settings_service;

    /** @var PaymentProviderRegistry */
    private $payment_providers;

    /** @var PaymentService */
    private $payment_service;

    /**
     * Email service.
     *
     * @var EmailService
     */
    private $email_service;

    /** @var AdminApp */
    private $admin_app;



    /**
     * Get singleton.
     *
     * @return Plugin
     */
    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Boot plugin modules.
     *
     * @return void
     */
    public function boot() {
        add_filter( 'cron_schedules', array( __CLASS__, 'register_cron_schedules' ) );
        add_action( 'init', array( __CLASS__, 'register_capabilities' ) );

        Schema::maybe_upgrade();

        $this->settings_service = new SettingsService();
        $this->email_service    = new EmailService( $this->settings_service );
        $this->booking_service  = new BookingService( $this->settings_service, $this->email_service );
        $this->payment_service  = new PaymentService( $this->booking_service );
        $this->payment_providers = new PaymentProviderRegistry();
        $this->payment_providers->bootstrap();
        $this->booking_service->set_payment_providers( $this->payment_providers );

        new ApiRouter( $this->booking_service, $this->settings_service, $this->payment_providers );
        new Shortcodes( $this->settings_service, $this->booking_service, $this->payment_providers );
        new LocationStep();
        $this->admin_app = new AdminApp( $this->settings_service, $this->booking_service, $this->email_service );

        add_action( 'se_booking_pro_expire_pending_bookings', array( $this->booking_service, 'expire_pending_bookings' ) );
        add_action( 'init', array( __CLASS__, 'ensure_cron' ) );

        add_filter( 'wp_privacy_personal_data_exporters', array( $this->booking_service, 'register_exporter' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( $this->booking_service, 'register_eraser' ) );

        /**
         * Fires once the core services are running. Extensions such as the
         * Pro add-on hook here to register their own features.
         *
         * @param Plugin $plugin Core plugin instance.
         */
        do_action( 'se_booking_pro_loaded', $this );
    }

    /**
     * Get the core payment-provider registry for extension integrations.
     *
     * @return PaymentProviderRegistry
     */
    public function payment_providers() {
        return $this->payment_providers;
    }

    /**
     * Get the core payment authority (event log, confirm paid, refunds).
     *
     * @return PaymentService
     */
    public function payments() {
        return $this->payment_service;
    }

    /**
     * Get the booking service.
     *
     * @return BookingService
     */
    public function bookings() {
        return $this->booking_service;
    }

    /**
     * Get the email service (booking emails for extension integrations).
     *
     * @return EmailService
     */
    public function email() {
        return $this->email_service;
    }

    /**
     * Get the admin app (shared admin helpers for extension screens).
     *
     * @return AdminApp
     */
    public function admin() {
        return $this->admin_app;
    }

    /**
     * Get the settings service.
     *
     * @return SettingsService
     */
    public function settings() {
        return $this->settings_service;
    }

    /**
     * Register cron schedules.
     *
     * @param array<string,mixed> $schedules Existing schedules.
     * @return array<string,mixed>
     */
    public static function register_cron_schedules( $schedules ) {
        $schedules['se_booking_pro_five_minutes'] = array(
            'interval' => 5 * MINUTE_IN_SECONDS,
            'display'  => __( 'Every 5 Minutes (SE Booking)', 'se-booking' ),
        );
        $schedules['se_booking_pro_six_hours'] = array(
            'interval' => 6 * HOUR_IN_SECONDS,
            'display'  => __( 'Every 6 Hours (SE Booking)', 'se-booking' ),
        );
        return $schedules;
    }

    /**
     * Ensure cron event exists.
     *
     * @return void
     */
    public static function ensure_cron() {
        if ( ! wp_next_scheduled( 'se_booking_pro_expire_pending_bookings' ) ) {
            wp_schedule_event( time(), 'se_booking_pro_five_minutes', 'se_booking_pro_expire_pending_bookings' );
        }
    }



    /**
     * Register plugin capabilities.
     *
     * @return void
     */
    public static function register_capabilities() {
        $roles = array( 'administrator', 'editor' );
        foreach ( $roles as $role_name ) {
            $role = get_role( $role_name );
            if ( $role instanceof \WP_Role ) {
                $role->add_cap( 'manage_se_booking_bookings' );
            }
        }
    }
}
