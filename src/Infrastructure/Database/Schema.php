<?php
/**
 * Database schema manager.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Infrastructure\Database;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Creates and upgrades the plugin's own tables.
 *
 * Runs on activation and on a schema version bump. Tables are created with
 * dbDelta(); the few direct $wpdb calls below seed / normalise rows in the
 * plugin's custom tables ({prefix}se_booking_*), for which WordPress offers no
 * API, so nothing is cached. The per-line phpcs:ignore comments refer to this note.
 */
class Schema {
    /**
     * Current schema version.
     */
    public const VERSION = '3.1.0';

    /**
     * Create or update plugin tables.
     *
     * @return void
     */
    public static function create_tables() {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate   = $wpdb->get_charset_collate();
        $services          = $wpdb->prefix . 'se_booking_services';
        $resources         = $wpdb->prefix . 'se_booking_service_resources';
        $hours             = $wpdb->prefix . 'se_booking_service_hours';
        $closures          = $wpdb->prefix . 'se_booking_service_closures';
        $special_pricing   = $wpdb->prefix . 'se_booking_special_pricing';
        $bookings          = $wpdb->prefix . 'se_booking_bookings';
        $participants      = $wpdb->prefix . 'se_booking_guests';
        $payment_events    = $wpdb->prefix . 'se_booking_payment_events';
        $email_templates   = $wpdb->prefix . 'se_booking_email_templates';
        $staff             = $wpdb->prefix . 'se_booking_staff';
        $locations         = $wpdb->prefix . 'se_booking_locations';
        $customers         = $wpdb->prefix . 'se_booking_customers';

        $sql_services = "CREATE TABLE {$services} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(190) NOT NULL,
            slug VARCHAR(190) NOT NULL,
            description TEXT NULL,
            is_enabled TINYINT(1) NOT NULL DEFAULT 1,
            resource_count INT UNSIGNED NOT NULL DEFAULT 1,
            slot_interval_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 30,
            min_participants INT UNSIGNED NOT NULL DEFAULT 1,
            max_participants INT UNSIGNED NOT NULL DEFAULT 1,
            price_type VARCHAR(32) NOT NULL DEFAULT 'per_slot',
            base_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            participant_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            timezone VARCHAR(100) NOT NULL DEFAULT 'UTC',
            duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 30,
            price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            booking_type VARCHAR(32) NOT NULL DEFAULT 'appointment',
            capacity INT UNSIGNED NOT NULL DEFAULT 1,
            requires_guests TINYINT(1) NOT NULL DEFAULT 0,
            max_guests INT UNSIGNED NOT NULL DEFAULT 0,
            location_id BIGINT UNSIGNED NOT NULL,
            created_at_utc DATETIME NOT NULL,
            updated_at_utc DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_slug (slug),
            KEY idx_enabled (is_enabled),
            KEY idx_booking_type_enabled (booking_type, is_enabled),
            KEY idx_location_enabled (location_id, is_enabled),
            KEY idx_requires_guests (requires_guests)
        ) {$charset_collate};";

        $sql_resources = "CREATE TABLE {$resources} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            service_id BIGINT UNSIGNED NOT NULL,
            label VARCHAR(190) NOT NULL,
            sort_order INT UNSIGNED NOT NULL DEFAULT 0,
            is_enabled TINYINT(1) NOT NULL DEFAULT 1,
            created_at_utc DATETIME NOT NULL,
            updated_at_utc DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_service_enabled (service_id, is_enabled),
            KEY idx_sort_order (service_id, sort_order)
        ) {$charset_collate};";

        $sql_hours = "CREATE TABLE {$hours} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            service_id BIGINT UNSIGNED NOT NULL,
            weekday TINYINT UNSIGNED NOT NULL,
            open_time_local TIME NULL,
            close_time_local TIME NULL,
            is_closed TINYINT(1) NOT NULL DEFAULT 0,
            created_at_utc DATETIME NOT NULL,
            updated_at_utc DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_service_weekday (service_id, weekday)
        ) {$charset_collate};";

        $sql_closures = "CREATE TABLE {$closures} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            service_id BIGINT UNSIGNED NULL,
            closure_date_local DATE NOT NULL,
            is_full_day TINYINT(1) NOT NULL DEFAULT 1,
            closed_from_local TIME NULL,
            closed_to_local TIME NULL,
            reason VARCHAR(255) NOT NULL,
            created_at_utc DATETIME NOT NULL,
            updated_at_utc DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_service_date (service_id, closure_date_local),
            KEY idx_date (closure_date_local)
        ) {$charset_collate};";

        $sql_special_pricing = "CREATE TABLE {$special_pricing} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            service_id BIGINT UNSIGNED NULL,
            special_date_local DATE NOT NULL,
            adjustment_type VARCHAR(20) NOT NULL DEFAULT 'override_total',
            adjustment_value DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            note VARCHAR(255) NULL,
            is_enabled TINYINT(1) NOT NULL DEFAULT 1,
            created_at_utc DATETIME NOT NULL,
            updated_at_utc DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_date_enabled (special_date_local, is_enabled),
            KEY idx_service_date_enabled (service_id, special_date_local, is_enabled)
        ) {$charset_collate};";

        $sql_bookings = "CREATE TABLE {$bookings} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            booking_number VARCHAR(50) NOT NULL,
            booking_uid VARCHAR(64) NULL,
            service_id BIGINT UNSIGNED NOT NULL,
            resource_id BIGINT UNSIGNED NOT NULL,
            staff_id BIGINT UNSIGNED NULL,
            location_id BIGINT UNSIGNED NULL,
            customer_id BIGINT UNSIGNED NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            lifecycle_status VARCHAR(20) NOT NULL DEFAULT 'pending',
            customer_name VARCHAR(190) NULL,
            customer_email VARCHAR(190) NOT NULL,
            customer_phone VARCHAR(60) NULL,
            participants_count INT UNSIGNED NOT NULL DEFAULT 1,
            guests_count INT UNSIGNED NOT NULL DEFAULT 0,
            booking_date DATE NULL,
            start_time TIME NULL,
            end_time TIME NULL,
            start_at_utc DATETIME NOT NULL,
            end_at_utc DATETIME NOT NULL,
            display_timezone VARCHAR(100) NOT NULL DEFAULT 'UTC',
            subtotal DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            currency VARCHAR(10) NOT NULL DEFAULT 'USD',
            financial_snapshot LONGTEXT NULL,
            payment_status VARCHAR(20) NOT NULL DEFAULT 'pending',
            payment_method VARCHAR(32) NOT NULL DEFAULT '',
            notes TEXT NULL,
            lock_expires_at_utc DATETIME NULL,
            paypal_order_id VARCHAR(64) NULL,
            paypal_capture_id VARCHAR(64) NULL,
            verification_token VARCHAR(64) NULL,
            qr_token VARCHAR(64) NULL,
            checkin_status TINYINT(1) NOT NULL DEFAULT 0,
            checkin_at_utc DATETIME NULL,
            created_at_utc DATETIME NOT NULL,
            updated_at_utc DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_booking_number (booking_number),
            UNIQUE KEY idx_booking_uid (booking_uid),
            UNIQUE KEY idx_qr_token (qr_token),
            KEY idx_service_resource_window (service_id, resource_id, start_at_utc, end_at_utc),
            KEY idx_status_lock (status, lock_expires_at_utc),
            KEY idx_service_start (service_id, start_at_utc),
            KEY idx_paypal_order (paypal_order_id),
            KEY idx_verification_token (verification_token),
            KEY idx_booking_date_start (booking_date, start_time),
            KEY idx_staff_window (staff_id, booking_date, start_time, end_time),
            KEY idx_location_window (location_id, booking_date, start_time, end_time),
            KEY idx_lifecycle_status (lifecycle_status, booking_date),
            KEY idx_payment_status (payment_status, status),
            KEY idx_customer (customer_id),
            KEY idx_customer_email (customer_email)
        ) {$charset_collate};";

        $sql_participants = "CREATE TABLE {$participants} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            booking_id BIGINT UNSIGNED NOT NULL,
            full_name VARCHAR(190) NOT NULL,
            email VARCHAR(190) NULL,
            phone VARCHAR(60) NULL,
            created_at_utc DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_booking (booking_id)
        ) {$charset_collate};";

        $sql_payment_events = "CREATE TABLE {$payment_events} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            booking_id BIGINT UNSIGNED NULL,
            provider VARCHAR(30) NOT NULL,
            event_type VARCHAR(60) NOT NULL,
            provider_event_id VARCHAR(100) NULL,
            payload_json LONGTEXT NULL,
            created_at_utc DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_provider_event (provider, provider_event_id),
            KEY idx_booking (booking_id)
        ) {$charset_collate};";

        $sql_email_templates = "CREATE TABLE {$email_templates} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            template_key VARCHAR(80) NOT NULL,
            is_enabled TINYINT(1) NOT NULL DEFAULT 1,
            subject VARCHAR(255) NOT NULL,
            body_html LONGTEXT NOT NULL,
            updated_at_utc DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_template_key (template_key)
        ) {$charset_collate};";

        $sql_staff = "CREATE TABLE {$staff} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(190) NOT NULL,
            email VARCHAR(190) NOT NULL,
            phone VARCHAR(60) NULL,
            role VARCHAR(60) NULL,
            services LONGTEXT NULL,
            availability_json LONGTEXT NULL,
            created_at_utc DATETIME NOT NULL,
            updated_at_utc DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_email (email),
            KEY idx_role (role)
        ) {$charset_collate};";

        $sql_locations = "CREATE TABLE {$locations} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(190) NOT NULL,
            address VARCHAR(255) NULL,
            city VARCHAR(100) NULL,
            country VARCHAR(100) NULL,
            timezone VARCHAR(100) NOT NULL DEFAULT 'UTC',
            created_at_utc DATETIME NOT NULL,
            updated_at_utc DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_name (name),
            KEY idx_city_country (city, country)
        ) {$charset_collate};";

        $sql_customers = "CREATE TABLE {$customers} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(190) NOT NULL,
            email VARCHAR(190) NOT NULL,
            phone VARCHAR(60) NULL,
            created_at_utc DATETIME NOT NULL,
            updated_at_utc DATETIME NOT NULL,
            last_booking_at_utc DATETIME NULL,
            total_bookings INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY idx_email (email),
            KEY idx_phone (phone)
        ) {$charset_collate};";

        // Create locations before services so existing services can be normalized
        // before dbDelta enforces the required service relationship.
        dbDelta( $sql_locations );
        $default_location_id = self::ensure_default_location( $locations );
        self::normalize_service_locations( $services, $locations, $default_location_id );

        dbDelta( $sql_services );
        dbDelta( $sql_resources );
        dbDelta( $sql_hours );
        dbDelta( $sql_closures );
        dbDelta( $sql_special_pricing );
        dbDelta( $sql_bookings );
        dbDelta( $sql_participants );
        dbDelta( $sql_payment_events );
        dbDelta( $sql_email_templates );
        dbDelta( $sql_staff );
        dbDelta( $sql_customers );

        update_option( 'se_booking_pro_settings_db_version', self::VERSION, false );
    }

    /**
     * Apply schema upgrades if needed.
     *
     * @return void
     */
    public static function maybe_upgrade() {
        $installed = (string) get_option( 'se_booking_pro_settings_db_version', '' );
        if ( version_compare( $installed, self::VERSION, '<' ) ) {
            self::create_tables();
        }

        Migrator::maybe_migrate_schema();
    }

    /**
     * Ensure the development/default location exists before service data is enforced.
     *
     * @param string $locations Locations table name.
     * @return int Location ID.
     */
    private static function ensure_default_location( $locations ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- install-time seeding of the plugin's custom tables, see class docblock.
        $location_id = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM %i WHERE name = %s ORDER BY id ASC LIMIT 1",
                $locations,
                'Default Location'
            )
        );
        if ( $location_id > 0 ) {
            return $location_id;
        }

        $now      = gmdate( 'Y-m-d H:i:s' );
        $timezone = wp_timezone_string() ? wp_timezone_string() : 'UTC';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- install-time seeding of the plugin's custom tables, see class docblock.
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
     * Assign invalid service locations to the safe default location.
     *
     * @param string $services Services table name.
     * @param string $locations Locations table name.
     * @param int    $default_location_id Default location ID.
     * @return void
     */
    private static function normalize_service_locations( $services, $locations, $default_location_id ) {
        global $wpdb;

        if ( $default_location_id <= 0 || ! self::table_exists( $services ) ) {
            return;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- install-time seeding of the plugin's custom tables, see class docblock.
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
     * Check whether a table exists.
     *
     * @param string $table Table name.
     * @return bool
     */
    private static function table_exists( $table ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema introspection during install, see class docblock.
        return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
    }
}
