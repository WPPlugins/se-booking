<?php
/**
 * Settings and table helper service.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Domain\Services;

use SEBookingPro\Domain\Repositories\ServiceHoursRepositoryInterface;
use SEBookingPro\Domain\Repositories\ServiceRepositoryInterface;
use SEBookingPro\Domain\Repositories\ServiceResourceRepositoryInterface;
use SEBookingPro\Infrastructure\Repositories\WpdbServiceHoursRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbServiceRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbServiceResourceRepository;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SettingsService {
    /**
     * Option storing the global email sender settings.
     *
     * @var string
     */
    const EMAIL_SENDER_OPTION = 'se_booking_pro_email_sender_settings';

    /**
     * Option storing payment settings (currency, Pay at Location, and keys
     * owned by payment add-ons). The name predates the provider system and is
     * kept so existing sites keep their data.
     *
     * @var string
     */
    const PAYMENT_OPTION = 'se_booking_pro_settings_paypal';

    /**
     * Service repository.
     *
     * @var ServiceRepositoryInterface
     */
    private $services;

    /**
     * Service-resource repository.
     *
     * @var ServiceResourceRepositoryInterface
     */
    private $resources;

    /**
     * Service-hours repository.
     *
     * @var ServiceHoursRepositoryInterface
     */
    private $hours;

    /**
     * Constructor.
     *
     * @param ServiceRepositoryInterface|null         $services Service repository.
     * @param ServiceResourceRepositoryInterface|null $resources Resource repository.
     * @param ServiceHoursRepositoryInterface|null    $hours Hours repository.
     */
    public function __construct(
        ServiceRepositoryInterface $services = null,
        ServiceResourceRepositoryInterface $resources = null,
        ServiceHoursRepositoryInterface $hours = null
    ) {
        $this->services        = $services ?: new WpdbServiceRepository();
        $this->resources       = $resources ?: new WpdbServiceResourceRepository();
        $this->hours           = $hours ?: new WpdbServiceHoursRepository();
    }

    /**
     * Get table names.
     *
     * @return array<string,string>
     */
    public function tables() {
        global $wpdb;

        return array(
            'services'        => $wpdb->prefix . 'se_booking_services',
            'resources'       => $wpdb->prefix . 'se_booking_service_resources',
            'hours'           => $wpdb->prefix . 'se_booking_service_hours',
            'closures'        => $wpdb->prefix . 'se_booking_service_closures',
            'special_pricing' => $wpdb->prefix . 'se_booking_special_pricing',
            'bookings'        => $wpdb->prefix . 'se_booking_bookings',
            'participants'    => $wpdb->prefix . 'se_booking_guests',
            'payment_events'  => $wpdb->prefix . 'se_booking_payment_events',
            'email_templates' => $wpdb->prefix . 'se_booking_email_templates',
        );
    }

    /**
     * Seed default options, location and service.
     *
     * @return void
     */
    public function seed_defaults() {
        if ( false === get_option( 'se_booking_pro_settings_general', false ) ) {
            add_option(
                'se_booking_pro_settings_general',
                array(
                    'timezone'                 => wp_timezone_string() ? wp_timezone_string() : 'UTC',
                    'lock_duration_min'        => 15,
                    'rate_limit_max'           => 15,
                    'delete_data_on_uninstall' => 0,
                ),
                '',
                false
            );
        }

        if ( false === get_option( 'se_booking_pro_settings_branding', false ) ) {
            add_option(
                'se_booking_pro_settings_branding',
                array(
                    'primary_color'   => '#2747e0',
                    'secondary_color' => '#1a33b0',
                    'button_style'    => 'solid',
                    'layout_style'    => 'classic',
                ),
                '',
                false
            );
        }

        if ( false === get_option( self::PAYMENT_OPTION, false ) ) {
            add_option(
                self::PAYMENT_OPTION,
                array(
                    'currency'               => 'USD',
                    'enable_pay_at_location' => 1,
                ),
                '',
                false
            );
        }

        $default_location_id = $this->ensure_default_location();
        $this->normalize_service_locations( $default_location_id );
        $this->seed_default_service( $default_location_id );
    }

    /**
     * Get general settings.
     *
     * @return array<string,mixed>
     */
    public function get_general_settings() {
        $settings = get_option( 'se_booking_pro_settings_general', array() );
        if ( ! is_array( $settings ) ) {
            $settings = array();
        }

        $tz_name = sanitize_text_field( (string) ( $settings['timezone'] ?? '' ) );
        if ( '' === $tz_name || ! in_array( $tz_name, timezone_identifiers_list(), true ) ) {
            $wp_tz  = wp_timezone();
            $tz_name = $wp_tz instanceof \DateTimeZone ? $wp_tz->getName() : 'UTC';
        }

        return array(
            'timezone'                 => $tz_name,
            'lock_duration_min'        => max( 1, (int) ( $settings['lock_duration_min'] ?? 15 ) ),
            'rate_limit_max'           => max( 1, (int) ( $settings['rate_limit_max'] ?? 15 ) ),
            'delete_data_on_uninstall' => empty( $settings['delete_data_on_uninstall'] ) ? 0 : 1,
        );
    }

    /**
     * Sanitize general settings.
     *
     * @param array<string,mixed> $input Input.
     * @return array<string,mixed>
     */
    public function sanitize_general_settings( $input ) {
        $timezone = sanitize_text_field( (string) ( $input['timezone'] ?? '' ) );
        if ( '' === $timezone || ! in_array( $timezone, timezone_identifiers_list(), true ) ) {
            $timezone = wp_timezone_string() ? wp_timezone_string() : 'UTC';
        }

        return array(
            'timezone'                 => $timezone,
            'lock_duration_min'        => max( 1, (int) ( $input['lock_duration_min'] ?? 15 ) ),
            'rate_limit_max'           => max( 1, (int) ( $input['rate_limit_max'] ?? 15 ) ),
            'delete_data_on_uninstall' => empty( $input['delete_data_on_uninstall'] ) ? 0 : 1,
        );
    }

    /**
     * Get branding settings.
     *
     * @return array<string,mixed>
     */
    public function get_branding_settings() {
        $settings = get_option( 'se_booking_pro_settings_branding', array() );
        if ( ! is_array( $settings ) ) {
            $settings = array();
        }

        return array(
            'primary_color'      => $this->sanitize_hex_color_or_default( $settings['primary_color'] ?? '#2747e0', '#2747e0' ),
            'secondary_color'    => $this->sanitize_hex_color_or_default( $settings['secondary_color'] ?? '#1a33b0', '#1a33b0' ),
            'button_style'       => in_array( (string) ( $settings['button_style'] ?? '' ), array( 'solid', 'outline', 'soft' ), true ) ? (string) $settings['button_style'] : 'solid',
            'layout_style'       => in_array( (string) ( $settings['layout_style'] ?? '' ), array( 'classic', 'compact', 'spacious' ), true ) ? (string) $settings['layout_style'] : 'classic',
        );
    }

    /**
     * Sanitize branding settings.
     *
     * @param array<string,mixed> $input Input.
     * @return array<string,mixed>
     */
    public function sanitize_branding_settings( $input ) {
        return array(
            'primary_color'      => $this->sanitize_hex_color_or_default( $input['primary_color'] ?? '#2747e0', '#2747e0' ),
            'secondary_color'    => $this->sanitize_hex_color_or_default( $input['secondary_color'] ?? '#1a33b0', '#1a33b0' ),
            'button_style'       => in_array( (string) ( $input['button_style'] ?? '' ), array( 'solid', 'outline', 'soft' ), true ) ? (string) $input['button_style'] : 'solid',
            'layout_style'       => in_array( (string) ( $input['layout_style'] ?? '' ), array( 'classic', 'compact', 'spacious' ), true ) ? (string) $input['layout_style'] : 'classic',
        );
    }

    /**
     * Get payment settings: currency and Pay at Location.
     *
     * Keys owned by payment add-ons (stored in the same option) are returned
     * unchanged so their owners can read them.
     *
     * @return array<string,mixed>
     */
    public function get_payment_settings() {
        $settings = get_option( self::PAYMENT_OPTION, array() );
        if ( ! is_array( $settings ) ) {
            $settings = array();
        }

        $settings['currency']               = $this->sanitize_currency( $settings['currency'] ?? 'USD' );
        $settings['enable_pay_at_location'] = empty( $settings['enable_pay_at_location'] ) ? 0 : 1;

        return $settings;
    }

    /**
     * Sanitize the payment settings option.
     *
     * Only currency and enable_pay_at_location are owned here, and each is only
     * changed when the submitted form contains it. Every other stored key
     * (payment add-on credentials and the like) is preserved, never wiped;
     * add-ons sanitize their own submitted keys through the
     * `se_booking_pro_payment_settings_sanitize` filter.
     *
     * @param array<string,mixed> $input Input.
     * @return array<string,mixed>
     */
    public function sanitize_payment_settings( $input ) {
        $input  = is_array( $input ) ? $input : array();
        $stored = get_option( self::PAYMENT_OPTION, array() );
        $clean  = is_array( $stored ) ? $stored : array();

        if ( array_key_exists( 'currency', $input ) ) {
            $clean['currency'] = $this->sanitize_currency( $input['currency'] );
        } else {
            $clean['currency'] = $this->sanitize_currency( $clean['currency'] ?? 'USD' );
        }
        if ( array_key_exists( 'enable_pay_at_location', $input ) ) {
            $clean['enable_pay_at_location'] = empty( $input['enable_pay_at_location'] ) ? 0 : 1;
        } else {
            $clean['enable_pay_at_location'] = empty( $clean['enable_pay_at_location'] ) ? 0 : 1;
        }

        /**
         * Sanitize payment add-on keys stored in the payment settings option.
         *
         * @param array<string,mixed> $clean Sanitized value so far (stored keys preserved).
         * @param array<string,mixed> $input Raw submitted values.
         */
        $filtered = apply_filters( 'se_booking_pro_payment_settings_sanitize', $clean, $input );

        return is_array( $filtered ) ? $filtered : $clean;
    }

    /**
     * Normalize a three-letter currency code.
     *
     * @param mixed $value Raw value.
     * @return string
     */
    private function sanitize_currency( $value ) {
        $currency = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $value ) );
        return 3 === strlen( $currency ) ? $currency : 'USD';
    }

    /**
     * Seed the default service (one booking per slot, one person) and its resource.
     *
     * @return void
     */
    private function seed_default_service( $location_id ) {
        $exists = $this->services->count_all();
        if ( $exists > 0 ) {
            return;
        }

        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom table (no WordPress API); one-off default-data setup, nothing to cache.
        $location_timezone = (string) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT timezone FROM %i WHERE id = %d LIMIT 1",
                $wpdb->prefix . 'se_booking_locations',
                (int) $location_id
            )
        );
        if ( ! in_array( $location_timezone, timezone_identifiers_list(), true ) ) {
            $location_timezone = $this->get_general_settings()['timezone'];
        }

        $now = gmdate( 'Y-m-d H:i:s' );
        $service_id = $this->services->insert(
            array(
                'name'                  => 'Default Service',
                'slug'                  => 'default-service',
                'description'           => 'Example service. Edit or replace it under SE Booking > Services.',
                'is_enabled'            => 1,
                'resource_count'        => 1,
                'slot_interval_minutes' => 30,
                'min_participants'      => 1,
                'max_participants'      => 1,
                'price_type'            => 'per_slot',
                'base_price'            => 25.00,
                'participant_price'     => 0.00,
                'location_id'           => (int) $location_id,
                'timezone'              => $location_timezone,
                'created_at_utc'        => $now,
                'updated_at_utc'        => $now,
            ),
            array( '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%f', '%f', '%d', '%s', '%s', '%s' )
        );
        if ( $service_id <= 0 ) {
            return;
        }

        $this->resources->insert(
            array(
                'service_id'     => $service_id,
                'label'          => 'Resource 1',
                'sort_order'     => 1,
                'is_enabled'     => 1,
                'created_at_utc' => $now,
                'updated_at_utc' => $now,
            ),
            array( '%d', '%s', '%d', '%d', '%s', '%s' )
        );

        for ( $weekday = 0; $weekday <= 6; $weekday++ ) {
            $this->hours->insert(
                array(
                    'service_id'      => $service_id,
                    'weekday'         => $weekday,
                    'open_time_local' => '09:00:00',
                    'close_time_local'=> '18:00:00',
                    'is_closed'       => 0,
                    'created_at_utc'  => $now,
                    'updated_at_utc'  => $now,
                ),
                array( '%d', '%d', '%s', '%s', '%d', '%s', '%s' )
            );
        }
    }

    /**
     * Get global email sender settings, falling back to the legacy defaults.
     *
     * @return array<string,string>
     */
    public function get_email_sender_settings() {
        $defaults = array(
            'from_name'       => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
            'from_email'      => sanitize_email( get_option( 'admin_email' ) ),
            'reply_to_name'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
            'reply_to_email'  => sanitize_email( get_option( 'admin_email' ) ),
        );
        $saved = get_option( self::EMAIL_SENDER_OPTION, array() );
        if ( ! is_array( $saved ) ) {
            return $defaults;
        }

        $settings = array();
        foreach ( array( 'from_name', 'reply_to_name' ) as $key ) {
            $value = $this->sanitize_email_sender_name( $saved[ $key ] ?? '' );
            $settings[ $key ] = '' !== $value ? $value : $defaults[ $key ];
        }
        foreach ( array( 'from_email', 'reply_to_email' ) as $key ) {
            $value = $this->sanitize_email_sender_email( $saved[ $key ] ?? '' );
            $settings[ $key ] = '' !== $value ? $value : $defaults[ $key ];
        }

        return $settings;
    }

    /**
     * Validate and sanitize global email sender settings.
     *
     * @param mixed $input Submitted settings.
     * @return array<string,string>|\WP_Error
     */
    public function sanitize_email_sender_settings( $input ) {
        $input = is_array( $input ) ? $input : array();
        $settings = array(
            'from_name'      => $this->sanitize_email_sender_name( $input['from_name'] ?? '' ),
            'from_email'     => $this->sanitize_email_sender_email( $input['from_email'] ?? '' ),
            'reply_to_name'  => $this->sanitize_email_sender_name( $input['reply_to_name'] ?? '' ),
            'reply_to_email' => $this->sanitize_email_sender_email( $input['reply_to_email'] ?? '' ),
        );
        $errors = array();
        foreach ( array( 'from_name' => __( 'From Name', 'se-booking' ), 'reply_to_name' => __( 'Reply-To Name', 'se-booking' ) ) as $key => $label ) {
            if ( '' === $settings[ $key ] ) {
                /* translators: %s: settings field label, e.g. "From Name". */
                $errors[] = sprintf( __( '%s must be a valid non-empty name of 150 characters or fewer.', 'se-booking' ), $label );
            }
        }
        foreach ( array( 'from_email' => __( 'From Email', 'se-booking' ), 'reply_to_email' => __( 'Reply-To Email', 'se-booking' ) ) as $key => $label ) {
            if ( '' === $settings[ $key ] ) {
                /* translators: %s: settings field label, e.g. "From Email". */
                $errors[] = sprintf( __( '%s must be a valid email address of 254 characters or fewer.', 'se-booking' ), $label );
            }
        }
        return empty( $errors ) ? $settings : new \WP_Error( 'invalid_email_sender_settings', implode( ' ', $errors ) );
    }

    /** @param mixed $value @return string */
    private function sanitize_email_sender_name( $value ) {
        $value = (string) $value;
        $length = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
        if ( preg_match( '/[\x00-\x1F\x7F]/', $value ) || $length > 150 ) {
            return '';
        }
        return trim( sanitize_text_field( $value ) );
    }

    /** @param mixed $value @return string */
    private function sanitize_email_sender_email( $value ) {
        $value = (string) $value;
        if ( preg_match( '/[\x00-\x1F\x7F]/', $value ) || strlen( $value ) > 254 ) {
            return '';
        }
        $value = sanitize_email( trim( $value ) );
        return is_email( $value ) ? $value : '';
    }

    /**
     * Ensure a location exists: the primary (lowest ID) one, or a new
     * "Default Location" on a fresh install. A renamed primary location is kept.
     *
     * @return int Location ID.
     */
    private function ensure_default_location() {
        global $wpdb;

        $locations = $wpdb->prefix . 'se_booking_locations';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom table (no WordPress API); one-off default-data setup, nothing to cache.
        $location_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i ORDER BY id ASC LIMIT 1', $locations ) );
        if ( $location_id > 0 ) {
            return $location_id;
        }

        $now      = gmdate( 'Y-m-d H:i:s' );
        $timezone = $this->get_general_settings()['timezone'];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom table (no WordPress API); one-off default-data setup, nothing to cache.
        $wpdb->insert(
            $locations,
            array(
                'name'           => 'Default Location',
                'address'        => '',
                'city'           => '',
                'country'        => '',
                'timezone'       => $timezone,
                'created_at_utc' => $now,
                'updated_at_utc' => $now,
            ),
            array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
        );

        return (int) $wpdb->insert_id;
    }

    /**
     * Normalize services that do not reference an existing location.
     *
     * @param int $default_location_id Default location ID.
     * @return void
     */
    private function normalize_service_locations( $default_location_id ) {
        global $wpdb;

        if ( $default_location_id <= 0 ) {
            return;
        }

        $services  = $wpdb->prefix . 'se_booking_services';
        $locations = $wpdb->prefix . 'se_booking_locations';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom table (no WordPress API); one-off default-data setup, nothing to cache.
        $wpdb->query(
            $wpdb->prepare(
                'UPDATE %i AS s
                LEFT JOIN %i AS l ON l.id = s.location_id
                SET s.location_id = %d
                WHERE s.location_id IS NULL OR s.location_id <= 0 OR l.id IS NULL',
                $services,
                $locations,
                (int) $default_location_id
            )
        );
    }

    /**
     * Sanitize hex color with fallback.
     *
     * @param string $value Value.
     * @param string $fallback Default.
     * @return string
     */
    private function sanitize_hex_color_or_default( $value, $fallback ) {
        $sanitized = sanitize_hex_color( (string) $value );
        return $sanitized ? $sanitized : $fallback;
    }
}
