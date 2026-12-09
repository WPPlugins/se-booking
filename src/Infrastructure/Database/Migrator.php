<?php
/**
 * Database schema migrations.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Infrastructure\Database;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Additive schema migrations for the plugin's own tables.
 *
 * Runs only from Schema::maybe_upgrade() (activation / version bump). It
 * inspects and alters the plugin's custom tables ({prefix}se_booking_*) and
 * backfills their data, for which WordPress offers no API, so $wpdb is used
 * directly and nothing is cached. Table and column names are bound with %i;
 * the per-line phpcs:ignore comments refer to this note.
 */
class Migrator {
    /**
     * Schema migration option key.
     */
    public const SCHEMA_MIGRATION_OPTION = 'se_booking_pro_schema_migration_version';

    /**
     * Latest schema migration version.
     */
    public const SCHEMA_MIGRATION_VERSION = '3.1.0';

    /**
     * Run additive schema migrations for existing installs.
     *
     * @return void
     */
    public static function maybe_migrate_schema() {
        $installed = (string) get_option( self::SCHEMA_MIGRATION_OPTION, '' );
        if ( '' === $installed ) {
            $installed = '0.0.0';
        }

        if ( version_compare( $installed, self::SCHEMA_MIGRATION_VERSION, '<' ) ) {
            if ( version_compare( $installed, '3.0.0', '<' ) ) {
                self::migrate_schema_3_0_0();
            }
            if ( version_compare( $installed, '3.1.0', '<' ) ) {
                self::migrate_schema_3_1_0();
            }
            $installed = self::SCHEMA_MIGRATION_VERSION;
        }

        update_option( self::SCHEMA_MIGRATION_OPTION, $installed, false );
    }

    /**
     * Add universal booking schema extensions.
     *
     * @return void
     */
    private static function migrate_schema_3_0_0() {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $services        = $wpdb->prefix . 'se_booking_services';
        $bookings        = $wpdb->prefix . 'se_booking_bookings';
        $participants    = $wpdb->prefix . 'se_booking_guests';
        $staff           = $wpdb->prefix . 'se_booking_staff';
        $locations       = $wpdb->prefix . 'se_booking_locations';
        $customers       = $wpdb->prefix . 'se_booking_customers';

        // Ensure new universal tables exist on upgrades where dbDelta might not have run yet.
        dbDelta(
            "CREATE TABLE {$staff} (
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
            ) {$charset_collate};"
        );

        dbDelta(
            "CREATE TABLE {$locations} (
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
            ) {$charset_collate};"
        );

        dbDelta(
            "CREATE TABLE {$customers} (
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
            ) {$charset_collate};"
        );

        // Services table extensions.
        self::add_column_if_missing( $services, 'duration_minutes', "SMALLINT UNSIGNED NOT NULL DEFAULT 30" );
        self::add_column_if_missing( $services, 'price', "DECIMAL(10,2) NOT NULL DEFAULT 0.00" );
        self::add_column_if_missing( $services, 'booking_type', "VARCHAR(32) NOT NULL DEFAULT 'appointment'" );
        self::add_column_if_missing( $services, 'capacity', "INT UNSIGNED NOT NULL DEFAULT 1" );
        self::add_column_if_missing( $services, 'requires_guests', "TINYINT(1) NOT NULL DEFAULT 0" );
        self::add_column_if_missing( $services, 'max_guests', "INT UNSIGNED NOT NULL DEFAULT 0" );
        self::add_column_if_missing( $services, 'location_id', "BIGINT UNSIGNED NULL" );
        self::add_index_if_missing( $services, 'idx_booking_type_enabled', array( 'booking_type', 'is_enabled' ) );
        self::add_index_if_missing( $services, 'idx_location_enabled', array( 'location_id', 'is_enabled' ) );
        self::add_index_if_missing( $services, 'idx_requires_guests', array( 'requires_guests' ) );

        // Bookings table extensions.
        self::add_column_if_missing( $bookings, 'booking_uid', "VARCHAR(64) NULL" );
        self::add_column_if_missing( $bookings, 'staff_id', "BIGINT UNSIGNED NULL" );
        self::add_column_if_missing( $bookings, 'location_id', "BIGINT UNSIGNED NULL" );
        self::add_column_if_missing( $bookings, 'customer_id', "BIGINT UNSIGNED NULL" );
        self::add_column_if_missing( $bookings, 'booking_date', "DATE NULL" );
        self::add_column_if_missing( $bookings, 'start_time', "TIME NULL" );
        self::add_column_if_missing( $bookings, 'end_time', "TIME NULL" );
        self::add_column_if_missing( $bookings, 'guests_count', "INT UNSIGNED NOT NULL DEFAULT 0" );
        self::add_column_if_missing( $bookings, 'lifecycle_status', "VARCHAR(20) NOT NULL DEFAULT 'pending'" );
        self::add_column_if_missing( $bookings, 'payment_status', "VARCHAR(20) NOT NULL DEFAULT 'pending'" );
        self::add_column_if_missing( $bookings, 'payment_method', "VARCHAR(32) NOT NULL DEFAULT ''" );
        self::add_column_if_missing( $bookings, 'notes', "TEXT NULL" );
        self::add_column_if_missing( $bookings, 'verification_token', "VARCHAR(64) NULL" );
        self::add_index_if_missing( $bookings, 'idx_booking_uid', array( 'booking_uid' ), true );
        self::add_index_if_missing( $bookings, 'idx_verification_token', array( 'verification_token' ) );
        self::add_index_if_missing( $bookings, 'idx_booking_date_start', array( 'booking_date', 'start_time' ) );
        self::add_index_if_missing( $bookings, 'idx_staff_window', array( 'staff_id', 'booking_date', 'start_time', 'end_time' ) );
        self::add_index_if_missing( $bookings, 'idx_location_window', array( 'location_id', 'booking_date', 'start_time', 'end_time' ) );
        self::add_index_if_missing( $bookings, 'idx_lifecycle_status', array( 'lifecycle_status', 'booking_date' ) );
        self::add_index_if_missing( $bookings, 'idx_payment_status', array( 'payment_status', 'status' ) );
        self::add_index_if_missing( $bookings, 'idx_customer', array( 'customer_id' ) );
        self::add_index_if_missing( $bookings, 'idx_customer_email', array( 'customer_email' ) );

        self::backfill_customers_from_bookings( $customers, $bookings );
        self::backfill_bookings_universal_fields( $bookings, $customers );
    }

    /**
     * Add immutable financial snapshot storage for newly created bookings.
     * Existing bookings intentionally retain a NULL snapshot.
     *
     * @return void
     */
    private static function migrate_schema_3_1_0() {
        global $wpdb;

        self::add_column_if_missing( $wpdb->prefix . 'se_booking_bookings', 'financial_snapshot', 'LONGTEXT NULL' );
    }

    /**
     * Backfill customers table from existing booking records.
     *
     * @param string $customers_table Customers table name.
     * @param string $bookings_table Bookings table name.
     * @return void
     */
    private static function backfill_customers_from_bookings( $customers_table, $bookings_table ) {
        global $wpdb;

        if ( ! self::table_exists( $customers_table ) || ! self::table_exists( $bookings_table ) ) {
            return;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off data migration on the plugin's custom tables, see class docblock.
        $wpdb->query(
            $wpdb->prepare(
                "INSERT INTO %i
            (name, email, phone, created_at_utc, updated_at_utc, last_booking_at_utc, total_bookings)
            SELECT
                COALESCE(NULLIF(MAX(customer_name), ''), 'Customer') AS name,
                customer_email AS email,
                NULLIF(MAX(customer_phone), '') AS phone,
                MIN(created_at_utc) AS created_at_utc,
                MAX(updated_at_utc) AS updated_at_utc,
                MAX(start_at_utc) AS last_booking_at_utc,
                COUNT(*) AS total_bookings
            FROM %i
            WHERE customer_email IS NOT NULL
                AND customer_email <> ''
            GROUP BY customer_email
            ON DUPLICATE KEY UPDATE
                name = VALUES(name),
                phone = VALUES(phone),
                updated_at_utc = VALUES(updated_at_utc),
                last_booking_at_utc = VALUES(last_booking_at_utc),
                total_bookings = VALUES(total_bookings)",
                $customers_table,
                $bookings_table
            )
        );
    }

    /**
     * Backfill additive booking fields for universal model.
     *
     * @param string $bookings_table Bookings table name.
     * @param string $customers_table Customers table name.
     * @return void
     */
    private static function backfill_bookings_universal_fields( $bookings_table, $customers_table ) {
        global $wpdb;

        if ( ! self::table_exists( $bookings_table ) ) {
            return;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off data migration on the plugin's custom tables, see class docblock.
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET booking_uid = CONCAT('BKU-', LPAD(id, 10, '0')) WHERE booking_uid IS NULL OR booking_uid = ''", $bookings_table ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off data migration on the plugin's custom tables, see class docblock.
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET verification_token = MD5(CONCAT('se-booking|', id, '|', COALESCE(updated_at_utc, created_at_utc, ''))) WHERE verification_token IS NULL OR verification_token = ''", $bookings_table ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off data migration on the plugin's custom tables, see class docblock.
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET booking_date = DATE(start_at_utc) WHERE booking_date IS NULL AND start_at_utc IS NOT NULL", $bookings_table ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off data migration on the plugin's custom tables, see class docblock.
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET start_time = TIME(start_at_utc) WHERE start_time IS NULL AND start_at_utc IS NOT NULL", $bookings_table ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off data migration on the plugin's custom tables, see class docblock.
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET end_time = TIME(end_at_utc) WHERE end_time IS NULL AND end_at_utc IS NOT NULL", $bookings_table ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off data migration on the plugin's custom tables, see class docblock.
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET guests_count = participants_count WHERE (guests_count IS NULL OR guests_count = 0) AND participants_count > 0", $bookings_table ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off data migration on the plugin's custom tables, see class docblock.
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET lifecycle_status = status WHERE status IS NOT NULL AND status <> ''", $bookings_table ) );

        if ( self::table_exists( $customers_table ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off data migration on the plugin's custom tables, see class docblock.
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE %i b
                    INNER JOIN %i c ON c.email = b.customer_email
                    SET b.customer_id = c.id
                    WHERE (b.customer_id IS NULL OR b.customer_id = 0)
                        AND b.customer_email IS NOT NULL
                        AND b.customer_email <> ''",
                    $bookings_table,
                    $customers_table
                )
            );
        }
    }

    /**
     * Add a column when missing.
     *
     * @param string $table Table name.
     * @param string $column Column name.
     * @param string $definition SQL definition.
     * @return void
     */
    private static function add_column_if_missing( $table, $column, $definition ) {
        global $wpdb;

        if ( self::column_exists( $table, $column ) ) {
            return;
        }

        // $definition is a column type literal supplied by this class (e.g. 'LONGTEXT NULL'); it cannot be a placeholder.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- additive migration of the plugin's own table, see class docblock.
        $wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN %i {$definition}", $table, $column ) );
    }

    /**
     * Add an index when missing.
     *
     * @param string            $table Table name.
     * @param string            $index_name Index name.
     * @param array<int,string> $columns Indexed columns.
     * @param bool              $unique Whether index is unique.
     * @return void
     */
    private static function add_index_if_missing( $table, $index_name, array $columns, $unique = false ) {
        global $wpdb;

        if ( self::index_exists( $table, $index_name ) || empty( $columns ) ) {
            return;
        }

        $columns_sql = implode(
            ', ',
            array_map(
                array( __CLASS__, 'quote_identifier' ),
                $columns
            )
        );
        $type = $unique ? 'UNIQUE INDEX' : 'INDEX';

        // $type is one of two literals above; $columns_sql is a list of backtick-quoted identifiers built by quote_identifier().
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- additive migration of the plugin's own table, see class docblock.
        $wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD {$type} %i ({$columns_sql})", $table, $index_name ) );
    }

    /**
     * Check if a table column exists.
     *
     * @param string $table Table name.
     * @param string $column Column name.
     * @return bool
     */
    private static function column_exists( $table, $column ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema introspection during migration, see class docblock.
        return (bool) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s LIMIT 1',
                $table,
                $column
            )
        );
    }

    /**
     * Check if an index exists.
     *
     * @param string $table Table name.
     * @param string $index_name Index name.
     * @return bool
     */
    private static function index_exists( $table, $index_name ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema introspection during migration, see class docblock.
        return (bool) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = %s LIMIT 1',
                $table,
                $index_name
            )
        );
    }

    /**
     * Quote SQL identifier.
     *
     * @param string $identifier Identifier.
     * @return string
     */
    private static function quote_identifier( $identifier ) {
        return '`' . str_replace( '`', '', (string) $identifier ) . '`';
    }


    /**
     * Check if table exists.
     *
     * @param string $table Table name.
     * @return bool
     */
    private static function table_exists( $table ) {
        global $wpdb;

        $like = $wpdb->esc_like( $table );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema introspection during migration, see class docblock.
        return (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) ) === $table;
    }

}
