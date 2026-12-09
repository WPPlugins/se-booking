<?php
/**
 * Admin application pages and handlers.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Admin;

use SEBookingPro\Domain\Services\BookingService;
use SEBookingPro\Domain\Services\EmailService; 
use SEBookingPro\Domain\Services\SettingsService;
use SEBookingPro\Extensions\BookingDataService;
use SEBookingPro\Infrastructure\Repositories\WpdbBookingRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbCustomerRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbLocationRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbServiceRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbStaffRepository;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AdminApp {

    private $settings;
    private $bookings;
    private $email;
    private $staff_repository;
    private $location_repository;
    private $customer_repository;
    private $booking_repository;
    private $service_repository;
    private $booking_data;
    private $locations_page;

    public function __construct( SettingsService $settings, BookingService $bookings, EmailService $email ) {
        $this->settings = $settings;
        $this->bookings = $bookings;
        $this->email    = $email;
        $this->staff_repository    = new WpdbStaffRepository();
        $this->location_repository = new WpdbLocationRepository();
        $this->customer_repository = new WpdbCustomerRepository();
        $this->booking_repository  = new WpdbBookingRepository();
        $this->service_repository  = new WpdbServiceRepository();
        $this->booking_data        = new BookingDataService();
        $this->locations_page      = new LocationsPage( $this, $settings );

        add_action( 'admin_menu', array( $this, 'register_menu' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

        add_action( 'admin_post_se_booking_pro_save_service', array( $this, 'handle_save_service' ) );
        add_action( 'admin_post_se_booking_pro_delete_service', array( $this, 'handle_delete_service' ) );
        add_action( 'admin_post_se_booking_pro_cancel_booking', array( $this, 'handle_cancel_booking' ) );
        add_action( 'admin_post_se_booking_pro_save_email_sender_settings', array( $this, 'handle_save_email_sender_settings' ) );
        add_action( 'admin_post_se_booking_pro_save_staff', array( $this, 'handle_save_staff' ) );
        add_action( 'admin_post_se_booking_pro_delete_staff', array( $this, 'handle_delete_staff' ) );
		add_action( 'admin_post_se_booking_pro_mark_checkout', array( $this, 'handle_mark_checkout' ) );
		add_action( 'admin_post_se_booking_pro_mark_payment_paid', array( $this, 'handle_mark_payment_paid' ) );
		add_action( 'admin_post_se_booking_pro_mark_payment_failed', array( $this, 'handle_mark_payment_failed' ) );
    }

    public function register_menu() {
        $cap = 'manage_se_booking_bookings';

        add_menu_page( __( 'SE Booking', 'se-booking' ), __( 'SE Booking', 'se-booking' ), $cap, 'se-booking-pro-dashboard', array( $this, 'render_dashboard_page' ), 'dashicons-calendar-alt', 56 );
        add_submenu_page( 'se-booking-pro-dashboard', __( 'Dashboard', 'se-booking' ), __( 'Dashboard', 'se-booking' ), $cap, 'se-booking-pro-dashboard', array( $this, 'render_dashboard_page' ) );
        add_submenu_page( 'se-booking-pro-dashboard', __( 'Bookings', 'se-booking' ), __( 'Bookings', 'se-booking' ), $cap, 'se-booking-pro-bookings', array( $this, 'render_bookings_page' ) );
        add_submenu_page( 'se-booking-pro-dashboard', __( 'Services', 'se-booking' ), __( 'Services', 'se-booking' ), $cap, 'se-booking-pro-services', array( $this, 'render_services_page' ) );
        add_submenu_page( 'se-booking-pro-dashboard', __( 'Staff', 'se-booking' ), __( 'Staff', 'se-booking' ), $cap, 'se-booking-pro-staff', array( $this, 'render_staff_page' ) );
        add_submenu_page( 'se-booking-pro-dashboard', __( 'Locations', 'se-booking' ), __( 'Locations', 'se-booking' ), $cap, LocationsPage::PAGE_SLUG, array( $this->locations_page, 'render_page' ) );
        add_submenu_page( 'se-booking-pro-dashboard', __( 'Customers', 'se-booking' ), __( 'Customers', 'se-booking' ), $cap, 'se-booking-pro-customers', array( $this, 'render_customers_page' ) );
        add_submenu_page( 'se-booking-pro-dashboard', __( 'Branding', 'se-booking' ), __( 'Branding', 'se-booking' ), $cap, 'se-booking-pro-branding', array( $this, 'render_branding_page' ) );
        add_submenu_page( 'se-booking-pro-dashboard', __( 'Payments', 'se-booking' ), __( 'Payments', 'se-booking' ), $cap, 'se-booking-pro-payments', array( $this, 'render_payments_page' ) );
        add_submenu_page( 'se-booking-pro-dashboard', __( 'Emails', 'se-booking' ), __( 'Emails', 'se-booking' ), $cap, 'se-booking-pro-emails', array( $this, 'render_emails_page' ) );
        add_submenu_page( 'se-booking-pro-dashboard', __( 'Settings', 'se-booking' ), __( 'Settings', 'se-booking' ), $cap, 'se-booking-pro-settings', array( $this, 'render_settings_page' ) );
        add_submenu_page( 'se-booking-pro-dashboard', __( 'Add-ons', 'se-booking' ), __( 'Add-ons', 'se-booking' ), 'manage_options', 'se-booking-pro-addons', array( $this, 'render_addons_page' ) );

        foreach ( $this->admin_menu_items() as $item ) {
            add_submenu_page( 'se-booking-pro-dashboard', $item['page_title'], $item['menu_title'], $item['capability'], $item['menu_slug'], $item['callback'], $item['position'] );
        }
    }

    public function register_settings() {
        register_setting( 'se_booking_pro_general_group', 'se_booking_pro_settings_general', array( 'type' => 'array', 'sanitize_callback' => array( $this->settings, 'sanitize_general_settings' ) ) );
        register_setting( 'se_booking_pro_branding_group', 'se_booking_pro_settings_branding', array( 'type' => 'array', 'sanitize_callback' => array( $this->settings, 'sanitize_branding_settings' ) ) );
        register_setting( 'se_booking_pro_paypal_group', SettingsService::PAYMENT_OPTION, array( 'type' => 'array', 'sanitize_callback' => array( $this->settings, 'sanitize_payment_settings' ) ) );
        foreach ( array( 'general_core_configuration', 'payments', 'emails' ) as $screen ) {
            foreach ( $this->admin_settings_sections( $screen ) as $section ) {
                if ( isset( $section['register_callback'] ) && is_callable( $section['register_callback'] ) ) {
                    call_user_func( $section['register_callback'], $this->settings, $screen );
                }
            }
        }
    }

    public function enqueue_assets( $hook ) {
        if ( false === strpos( $hook, 'se-booking' ) ) {
            return;
        }

        $payment_settings  = $this->settings->get_payment_settings();
        $branding_settings = $this->settings->get_branding_settings();
        wp_enqueue_style( 'se-booking-pro-admin', SE_BOOKING_PRO_URL . 'assets/css/admin.css', array(), SE_BOOKING_PRO_VERSION );
        wp_enqueue_script( 'se-booking-pro-admin', SE_BOOKING_PRO_URL . 'assets/js/admin.js', array( 'jquery', 'wp-color-picker' ), SE_BOOKING_PRO_VERSION, true );
        wp_add_inline_style(
            'se-booking-pro-admin',
            sprintf(
                '.se-booking-admin-wrap.se-booking-email-shell{--se-booking-email-primary:%1$s;--se-booking-email-secondary:%2$s;}',
                esc_html( (string) ( $branding_settings['primary_color'] ?? '#2747e0' ) ),
                esc_html( (string) ( $branding_settings['secondary_color'] ?? '#1a33b0' ) )
            )
        );
        wp_localize_script(
            'se-booking-pro-admin',
            'seBookingAdmin',
            array(
                'restUrl'  => untrailingslashit( esc_url_raw( rest_url( 'se-booking/v1' ) ) ),
                'nonce'    => wp_create_nonce( 'wp_rest' ),
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: current admin page slug passed to the admin script, no state change.
                'page'     => isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '',
                'today'    => wp_date( 'Y-m-d' ),
                'currency' => (string) ( $payment_settings['currency'] ?? 'USD' ),
                'strings'  => array(
                    'emptyRows'           => __( 'No records found.', 'se-booking' ),
                    'error'               => __( 'Unable to load data.', 'se-booking' ),
                    'viewDetail'          => __( 'View Detail', 'se-booking' ),
                    'edit'                => __( 'Edit', 'se-booking' ),
                    'configured'          => __( 'Configured', 'se-booking' ),
                    'allUnassigned'       => __( 'All / Unassigned', 'se-booking' ),
                    'statusPending'       => __( 'Pending', 'se-booking' ),
                    'statusConfirmed'     => __( 'Confirmed', 'se-booking' ),
                    'statusCheckedIn'     => __( 'Checked in', 'se-booking' ),
                    'statusInProgress'    => __( 'In progress', 'se-booking' ),
                    'statusCompleted'     => __( 'Completed', 'se-booking' ),
                    'statusCancelled'     => __( 'Cancelled', 'se-booking' ),
                    'statusExpired'       => __( 'Expired', 'se-booking' ),
                    'allStaff'            => __( 'All Staff', 'se-booking' ),
                    'chartRevenueLabel'   => __( 'Revenue', 'se-booking' ),
                ),
            )
        );
        wp_enqueue_style( 'wp-color-picker' );
        wp_enqueue_media();
    }

    public function render_dashboard_page() {
        $this->assert_capability( 'manage_se_booking_bookings' );
        global $wpdb;
        $tables = $this->settings->tables();
        $today  = gmdate( 'Y-m-d' );
        $payment_settings = $this->settings->get_payment_settings();

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- dashboard statistics from the plugin's own custom tables (no WordPress API), must be current.
        $confirmed_today  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'confirmed' AND DATE(created_at_utc) = %s", $tables['bookings'], $today ) );
        $revenue_today    = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(total),0) FROM %i WHERE status = 'confirmed' AND DATE(created_at_utc) = %s", $tables['bookings'], $today ) );
        $revenue_total    = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(total),0) FROM %i WHERE status = 'confirmed'", $tables['bookings'] ) );
        $pending_count    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'pending'", $tables['bookings'] ) );
        $checked_in_today = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE checkin_status = 1 AND DATE(checkin_at_utc) = %s", $tables['bookings'], $today ) );
        $range_from       = gmdate( 'Y-m-d', strtotime( '-6 days' ) );

        $trend_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT DATE(start_at_utc) AS report_date,
                        COUNT(*) AS total_bookings,
                        SUM(CASE WHEN status = 'confirmed' THEN total ELSE 0 END) AS total_revenue
                 FROM %i
                 WHERE DATE(start_at_utc) BETWEEN %s AND %s
                 GROUP BY DATE(start_at_utc)
                 ORDER BY DATE(start_at_utc) ASC",
                $tables['bookings'],
                $range_from,
                $today
            ),
            ARRAY_A
        );
        $status_rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS total_count FROM %i GROUP BY status", $tables['bookings'] ), ARRAY_A );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        $trend_map = array();
        if ( is_array( $trend_rows ) ) {
            foreach ( $trend_rows as $trend_row ) {
                $trend_map[ (string) $trend_row['report_date'] ] = array(
                    'total_bookings' => (int) $trend_row['total_bookings'],
                    'total_revenue'  => (float) $trend_row['total_revenue'],
                );
            }
        }

        $trend_days = array();
        $max_revenue = 0.0;
        for ( $index = 6; $index >= 0; $index-- ) {
            $date_key = gmdate( 'Y-m-d', strtotime( '-' . $index . ' days' ) );
            $points   = $trend_map[ $date_key ] ?? array(
                'total_bookings' => 0,
                'total_revenue'  => 0.0,
            );
            $max_revenue  = max( $max_revenue, (float) $points['total_revenue'] );
            $trend_days[] = array(
                'date'           => $date_key,
                'label'          => gmdate( 'D', strtotime( $date_key . ' UTC' ) ),
                'total_bookings' => (int) $points['total_bookings'],
                'total_revenue'  => (float) $points['total_revenue'],
            );
        }

        $status_totals = array(
            'confirmed' => 0,
            'pending'   => 0,
            'cancelled' => 0,
            'expired'   => 0,
        );
        if ( is_array( $status_rows ) ) {
            foreach ( $status_rows as $status_row ) {
                $status_key = sanitize_key( (string) ( $status_row['status'] ?? '' ) );
                if ( isset( $status_totals[ $status_key ] ) ) {
                    $status_totals[ $status_key ] = (int) $status_row['total_count'];
                }
            }
        }
        $status_total_all = max( 1, array_sum( $status_totals ) );
        $today_payload    = $this->bookings->get_today_bookings( $today );
        $today_rows       = isset( $today_payload['bookings'] ) && is_array( $today_payload['bookings'] ) ? $today_payload['bookings'] : array();
        ?>
        <div class="wrap se-booking-admin-wrap" id="se-booking-dashboard-app" data-page="dashboard">
            <h1><?php esc_html_e( 'SE Booking Dashboard', 'se-booking' ); ?></h1>
            <p class="se-booking-subtle-intro"><?php esc_html_e( 'Hybrid WordPress dashboard with live REST data, card KPIs, and booking analytics.', 'se-booking' ); ?></p>
            <?php $this->render_notice(); ?>
            <div class="se-booking-cards">
                <div class="se-booking-card"><h3><?php esc_html_e( 'Confirmed Today', 'se-booking' ); ?></h3><p data-kpi="confirmed_today"><?php echo esc_html( (string) $confirmed_today ); ?></p></div>
                <div class="se-booking-card"><h3><?php esc_html_e( 'Revenue Today', 'se-booking' ); ?></h3><p data-kpi="revenue_today"><?php echo esc_html( number_format_i18n( $revenue_today, 2 ) . ' ' . (string) $payment_settings['currency'] ); ?></p></div>
                <div class="se-booking-card"><h3><?php esc_html_e( 'Total Confirmed Revenue', 'se-booking' ); ?></h3><p data-kpi="revenue_total"><?php echo esc_html( number_format_i18n( $revenue_total, 2 ) . ' ' . (string) $payment_settings['currency'] ); ?></p></div>
                <div class="se-booking-card"><h3><?php esc_html_e( 'Pending Locks', 'se-booking' ); ?></h3><p data-kpi="pending_count"><?php echo esc_html( (string) $pending_count ); ?></p></div>
                <div class="se-booking-card"><h3><?php esc_html_e( 'Checked-In Today', 'se-booking' ); ?></h3><p data-kpi="checked_in_today"><?php echo esc_html( (string) $checked_in_today ); ?></p></div>
                <div class="se-booking-card"><h3><?php esc_html_e( 'Services / Staff', 'se-booking' ); ?></h3><p><span data-kpi="services_count">-</span> / <span data-kpi="staff_count">-</span></p></div>
            </div>

            <div class="se-booking-grid-2 se-booking-grid-dashboard">
                <section class="se-booking-panel">
                    <h2><?php esc_html_e( '7-Day Revenue Trend', 'se-booking' ); ?></h2>
                                        <div class="se-booking-bars-chart">
                        <?php foreach ( $trend_days as $point ) : ?>
                            <?php
                            $revenue_height = $max_revenue > 0 ? max( 4, (int) round( ( (float) $point['total_revenue'] / $max_revenue ) * 100 ) ) : 4;
                            ?>
                            <div class="se-booking-bar-item">
                                <div class="se-booking-bar-track">
                                    <span class="se-booking-bar se-booking-bar-revenue" data-se-booking-height="<?php echo esc_attr( (string) $revenue_height ); ?>"></span>
                                </div>
                                <small><?php echo esc_html( (string) $point['label'] ); ?></small>
                                <strong><?php echo esc_html( number_format_i18n( (float) $point['total_revenue'], 2 ) ); ?></strong>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section class="se-booking-panel">
                    <h2><?php esc_html_e( 'Booking Status Mix', 'se-booking' ); ?></h2>
                                        <ul class="se-booking-kpi-list">
                        <?php foreach ( $status_totals as $status_key => $status_count ) : ?>
                            <?php $share = (int) round( ( $status_count / $status_total_all ) * 100 ); ?>
                            <li>
                                <span class="se-booking-kpi-label"><?php echo esc_html( ucwords( $status_key ) ); ?></span>
                                <span class="se-booking-kpi-value"><?php echo esc_html( (string) $status_count ); ?></span>
                                <span class="se-booking-kpi-bar"><i data-se-booking-width="<?php echo esc_attr( (string) $share ); ?>"></i></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            </div>

            <section class="se-booking-panel">
                <div class="se-booking-inline-form se-booking-inline-form-spread">
                    <h2><?php esc_html_e( 'Today Bookings', 'se-booking' ); ?></h2>
                    <a class="button button-secondary" href="<?php echo esc_url( add_query_arg( array( 'page' => 'se-booking-pro-bookings' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Open Bookings Module', 'se-booking' ); ?></a>
                </div>
                <div class="se-booking-table-wrap">
                    <table class="se-booking-table se-booking-table-compact">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Booking', 'se-booking' ); ?></th>
                                <th><?php esc_html_e( 'Service / Location', 'se-booking' ); ?></th>
                                <th><?php esc_html_e( 'Customer', 'se-booking' ); ?></th>
                                <th><?php esc_html_e( 'Time', 'se-booking' ); ?></th>
                                <th><?php esc_html_e( 'Status', 'se-booking' ); ?></th>
                            </tr>
                        </thead>
                        <tbody id="se-booking-dashboard-today-body">
                            <?php if ( empty( $today_rows ) ) : ?>
                                <tr><td colspan="5"><?php esc_html_e( 'No bookings today.', 'se-booking' ); ?></td></tr>
                            <?php else : ?>
                                <?php foreach ( $today_rows as $booking_row ) : ?>
                                    <tr>
                                        <td><?php echo esc_html( (string) ( $booking_row['booking_number'] ?? '' ) ); ?></td>
                                        <td><?php echo esc_html( (string) ( $booking_row['service_name'] ?? '' ) ); ?><br><small><?php echo esc_html( (string) ( $booking_row['location_name'] ?? '-' ) ); ?></small></td>
                                        <td><?php echo esc_html( (string) ( $booking_row['customer_name'] ?? '' ) ); ?></td>
                                        <td><?php echo esc_html( substr( (string) ( $booking_row['start_time'] ?? '' ), 0, 5 ) . ' - ' . substr( (string) ( $booking_row['end_time'] ?? '' ), 0, 5 ) ); ?><br><small><?php echo esc_html( (string) ( $booking_row['timezone_label'] ?? '' ) ); ?></small></td>
                                        <td><span class="se-booking-badge"><?php echo esc_html( (string) ( $booking_row['lifecycle_status'] ?? $booking_row['status'] ?? '' ) ); ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <?php
    }
	
	public function format_se_booking_label( $value ) {
		$value = trim( (string) $value );

		if ( '' === $value ) {
			return '-';
		}

		if ( 'not_required' === strtolower( $value ) || 'no_payment_required' === strtolower( $value ) ) {
			return __( 'Not required', 'se-booking' );
		}
		return ucfirst( strtolower( str_replace( '_', ' ', $value ) ) );
	}

	private function format_se_booking_checkin_label( array $row ) {
		$lifecycle = (string) ( $row['lifecycle_status'] ?? $row['status'] ?? '' );

		if ( array_key_exists( 'checkin_status', $row ) ) {
			return 1 === (int) $row['checkin_status']
				? __( 'Checked In', 'se-booking' )
				: __( 'Not Checked In', 'se-booking' );
		}

		if ( in_array( $lifecycle, array( 'checked_in', 'in_progress', 'completed' ), true ) ) {
			return __( 'Checked In', 'se-booking' );
		}

		return __( 'Not Checked In', 'se-booking' );
	}

    public function render_bookings_page() {
        $this->assert_capability( 'manage_se_booking_bookings' );
        $today = wp_date( 'Y-m-d' );
        $month_start = wp_date( 'Y-m-01' );
        $month_end   = wp_date( 'Y-m-t' );
        $rows  = $this->bookings->get_today_bookings( $month_start, 0, 0, '', $month_end, 1, 20 );
        $rows  = isset( $rows['bookings'] ) && is_array( $rows['bookings'] ) ? $rows['bookings'] : array();
        ?>
        <div class="wrap se-booking-admin-wrap" id="se-booking-bookings-app" data-page="bookings">
            <h1><?php esc_html_e( 'Bookings', 'se-booking' ); ?></h1>
            <p class="se-booking-subtle-intro"><?php esc_html_e( 'Use live filters and REST-loaded records for daily booking operations.', 'se-booking' ); ?></p>
            <?php $this->render_notice(); ?>
            <form class="se-booking-panel se-booking-inline-form" id="se-booking-bookings-filter">
                <label><?php esc_html_e( 'Month', 'se-booking' ); ?> <input type="month" id="se_booking_bookings_month" value="<?php echo esc_attr( substr( $today, 0, 7 ) ); ?>" /></label>
                <label><?php esc_html_e( 'Day', 'se-booking' ); ?> <input type="date" id="se_booking_bookings_date" value="<?php echo esc_attr( $today ); ?>" /></label>
                <label><input type="checkbox" id="se_booking_bookings_day_filter" /> <?php esc_html_e( 'Filter by selected day', 'se-booking' ); ?></label>
                <label><?php esc_html_e( 'Staff', 'se-booking' ); ?>
                    <select id="se_booking_bookings_staff">
                        <option value="0"><?php esc_html_e( 'All Staff', 'se-booking' ); ?></option>
                    </select>
                </label>
                <button type="submit" class="button button-primary"><?php esc_html_e( 'Load', 'se-booking' ); ?></button>
            </form>
            <div class="se-booking-table-wrap">
                <table class="se-booking-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Booking', 'se-booking' ); ?></th>
                            <th><?php esc_html_e( 'Service', 'se-booking' ); ?></th>
                            <th><?php esc_html_e( 'Location', 'se-booking' ); ?></th>
                            <th><?php esc_html_e( 'Resource/Staff', 'se-booking' ); ?></th>
                            <th><?php esc_html_e( 'Date/Time', 'se-booking' ); ?></th>
                            <th><?php esc_html_e( 'Status', 'se-booking' ); ?></th>
                            <th><?php esc_html_e( 'Actions/Details', 'se-booking' ); ?></th>
                        </tr>
                    </thead>
                    <tbody id="se-booking-bookings-body">
                        <?php if ( empty( $rows ) ) : ?>
                            <tr><td colspan="7"><?php esc_html_e( 'No bookings found for the selected filter.', 'se-booking' ); ?></td></tr>
                        <?php else : ?>
                            <?php foreach ( $rows as $row ) : ?>
                                <tr>
                                    <td><?php echo esc_html( (string) ( $row['booking_number'] ?? '' ) ); ?></td>
                                    <td><?php echo esc_html( (string) ( $row['service_name'] ?? '' ) ); ?></td>
                                    <td><?php echo esc_html( (string) ( $row['location_name'] ?? '-' ) ); ?></td>
                                    <td><?php echo esc_html( (string) ( $row['resource_label'] ?? $row['staff_name'] ?? '' ) ); ?></td>
                                    <td><?php echo esc_html( (string) ( $row['booking_date'] ?? '' ) . ' ' . substr( (string) ( $row['start_time'] ?? '' ), 0, 5 ) . ' - ' . substr( (string) ( $row['end_time'] ?? '' ), 0, 5 ) ); ?><br><small><?php echo esc_html( (string) ( $row['timezone_label'] ?? '' ) ); ?></small></td>
                                    <td><span class="se-booking-badge"><?php echo esc_html( (string) ( $row['lifecycle_status'] ?? $row['status'] ?? '' ) ); ?></span></td>
                                    <td><details><summary><?php esc_html_e( 'View details', 'se-booking' ); ?></summary><p><strong><?php esc_html_e( 'Customer:', 'se-booking' ); ?></strong> <?php echo esc_html( (string) ( $row['customer_name'] ?? '' ) . ( ! empty( $row['customer_email'] ) ? ' (' . $row['customer_email'] . ')' : '' ) ); ?><br><strong><?php esc_html_e( 'Location:', 'se-booking' ); ?></strong> <?php echo esc_html( (string) ( $row['location_name'] ?? '-' ) ); ?><br><strong><?php esc_html_e( 'Booking Time:', 'se-booking' ); ?></strong> <?php echo esc_html( (string) ( $row['booking_date'] ?? '-' ) . ' ' . substr( (string) ( $row['start_time'] ?? '' ), 0, 5 ) . ' - ' . substr( (string) ( $row['end_time'] ?? '' ), 0, 5 ) . ' (' . (string) ( $row['timezone_label'] ?? '' ) . ')' ); ?><br><strong><?php esc_html_e( 'Amount:', 'se-booking' ); ?></strong> <?php echo esc_html( number_format_i18n( (float) ( $row['total'] ?? 0 ), 2 ) . ' ' . (string) ( $row['currency'] ?? '' ) ); ?><br><?php echo wp_kses_post( $this->admin_financial_rows_html( (int) ( $row['id'] ?? 0 ), 'bookings_list' ) ); ?><strong><?php esc_html_e( 'Payment:', 'se-booking' ); ?></strong> <?php echo esc_html( $this->format_se_booking_label( $row['payment_status'] ?? '' ) . ' / ' . $this->format_se_booking_label( $row['payment_method'] ?? '' ) ); ?><br><strong><?php esc_html_e( 'Check-In:', 'se-booking' ); ?></strong> <?php echo esc_html( $this->format_se_booking_checkin_label( $row ) ); ?></p>-</details></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="se-booking-pagination" id="se-booking-bookings-pagination" aria-live="polite"></div>
        </div>
        <?php
    }

    public function render_staff_page() {
        $this->assert_capability( 'manage_se_booking_bookings' );
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view filters on an admin screen, capability checked above.
        $staff_id       = isset( $_GET['staff_id'] ) ? absint( wp_unslash( $_GET['staff_id'] ) ) : 0;
        $search         = isset( $_GET['s'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['s'] ) ) : '';
        $service_filter = isset( $_GET['service_id'] ) ? absint( wp_unslash( $_GET['service_id'] ) ) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $services       = $this->service_repository->get_enabled_ordered_by_name();
        $service_map    = array();
        foreach ( (array) $services as $service_row ) {
            $service_map[ (int) ( $service_row['id'] ?? 0 ) ] = sanitize_text_field( (string) ( $service_row['name'] ?? '' ) );
        }

        $edit_staff = $staff_id > 0 ? $this->staff_repository->findById( $staff_id ) : null;
        if ( ! is_array( $edit_staff ) ) {
            $edit_staff = array(
                'id'                => 0,
                'name'              => '',
                'email'             => '',
                'phone'             => '',
                'role'              => '',
                'services'          => '',
                'availability_json' => '',
            );
        }
        $selected_service_ids = $this->parse_int_id_list( $edit_staff['services'] ?? '' );

        $rows = $this->bookings->availability()->get_staff();
		
        if ( '' !== $search ) {
            $search_l = strtolower( $search );
            $rows     = array_values(
                array_filter(
                    $rows,
                    static function ( $row ) use ( $search_l ) {
                        $haystack = strtolower(
                            trim(
                                (string) ( $row['name'] ?? '' ) . ' ' .
                                (string) ( $row['email'] ?? '' ) . ' ' .
                                (string) ( $row['phone'] ?? '' ) . ' ' .
                                (string) ( $row['role'] ?? '' )
                            )
                        );
                        return false !== strpos( $haystack, $search_l );
                    }
                )
            );
        }
        if ( $service_filter > 0 ) {
            $rows = array_values(
                array_filter(
                    $rows,
                    function ( $row ) use ( $service_filter ) {
                        return in_array( $service_filter, $this->parse_int_id_list( $row['services'] ?? '' ), true );
                    }
                )
            );
        }

        ?>
        <div class="wrap se-booking-admin-wrap" id="se-booking-staff-app" data-page="staff">
            <h1><?php esc_html_e( 'Staff', 'se-booking' ); ?></h1>
            <p class="se-booking-subtle-intro"><?php esc_html_e( 'Create, edit, and assign staff members with service mapping and JSON availability schedules.', 'se-booking' ); ?></p>
            <?php $this->render_notice(); ?>
            <div class="se-booking-grid-2">
                <section class="se-booking-panel">
                    <h2><?php echo ! empty( $edit_staff['id'] ) ? esc_html__( 'Edit Staff Member', 'se-booking' ) : esc_html__( 'Add Staff Member', 'se-booking' ); ?></h2>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <?php wp_nonce_field( 'se_booking_pro_save_staff' ); ?>
                        <input type="hidden" name="action" value="se_booking_pro_save_staff" />
                        <input type="hidden" name="staff_id" value="<?php echo esc_attr( (string) ( $edit_staff['id'] ?? 0 ) ); ?>" />
                        <p><label><?php esc_html_e( 'Full Name', 'se-booking' ); ?> <input type="text" class="regular-text" name="name" value="<?php echo esc_attr( (string) ( $edit_staff['name'] ?? '' ) ); ?>" required /></label></p>
                        <p><label><?php esc_html_e( 'Email', 'se-booking' ); ?> <input type="email" class="regular-text" name="email" value="<?php echo esc_attr( (string) ( $edit_staff['email'] ?? '' ) ); ?>" required /></label></p>
                        <p><label><?php esc_html_e( 'Phone', 'se-booking' ); ?> <input type="text" class="regular-text" name="phone" value="<?php echo esc_attr( (string) ( $edit_staff['phone'] ?? '' ) ); ?>" /></label></p>
                        <p><label><?php esc_html_e( 'Role', 'se-booking' ); ?> <input type="text" class="regular-text" name="role" value="<?php echo esc_attr( (string) ( $edit_staff['role'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Coach, Specialist, Reception, etc.', 'se-booking' ); ?>" /></label></p>
                        <p>
                            <label><?php esc_html_e( 'Assigned Services', 'se-booking' ); ?></label><br />
                            <select name="services[]" multiple size="8" class="se-booking-staff-services-select">
                                <?php foreach ( (array) $services as $service_row ) : ?>
                                    <?php $service_row_id = (int) ( $service_row['id'] ?? 0 ); ?>
                                    <option value="<?php echo esc_attr( (string) $service_row_id ); ?>" <?php selected( in_array( $service_row_id, $selected_service_ids, true ) ); ?>><?php echo esc_html( (string) ( $service_row['name'] ?? '' ) ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </p>
                        <p>
                            <label><?php esc_html_e( 'Availability JSON', 'se-booking' ); ?></label>
                            <textarea name="availability_json" rows="9" class="large-text code" placeholder='{"monday":{"start":"09:00","end":"17:00","breaks":[{"start":"12:00","end":"13:00"}]},"tuesday":{"is_off":true}}'><?php echo esc_textarea( (string) ( $edit_staff['availability_json'] ?? '' ) ); ?></textarea>
                        </p>
                        <?php submit_button( ! empty( $edit_staff['id'] ) ? __( 'Update Staff', 'se-booking' ) : __( 'Save Staff', 'se-booking' ) ); ?>
                        <?php if ( ! empty( $edit_staff['id'] ) ) : ?>
                            <p>
                                <a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=se-booking-pro-staff' ) ); ?>">
                                    <?php esc_html_e( 'Cancel Edit', 'se-booking' ); ?>
                                </a>
                            </p>
                        <?php endif; ?>
                    </form>
                </section>

                <section class="se-booking-panel">
                    <h2><?php esc_html_e( 'Staff Directory', 'se-booking' ); ?></h2>
                    <form method="get" class="se-booking-inline-form">
                        <input type="hidden" name="page" value="se-booking-pro-staff" />
                        <label><?php esc_html_e( 'Search', 'se-booking' ); ?> <input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" /></label>
                        <label><?php esc_html_e( 'Service', 'se-booking' ); ?>
                            <select name="service_id">
                                <option value="0"><?php esc_html_e( 'All Services', 'se-booking' ); ?></option>
                                <?php foreach ( (array) $services as $service_row ) : ?>
                                    <option value="<?php echo esc_attr( (string) (int) $service_row['id'] ); ?>" <?php selected( (int) $service_filter, (int) $service_row['id'] ); ?>><?php echo esc_html( (string) $service_row['name'] ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button type="submit" class="button button-secondary"><?php esc_html_e( 'Filter', 'se-booking' ); ?></button>
                        <a class="button button-link" href="<?php echo esc_url( add_query_arg( array( 'page' => 'se-booking-pro-staff' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Reset', 'se-booking' ); ?></a>
                    </form>
                    <div class="se-booking-table-wrap">
                        <table class="se-booking-table">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e( 'Name', 'se-booking' ); ?></th>
                                    <th><?php esc_html_e( 'Email', 'se-booking' ); ?></th>
                                    <th><?php esc_html_e( 'Phone', 'se-booking' ); ?></th>
                                    <th><?php esc_html_e( 'Role', 'se-booking' ); ?></th>
                                    <th><?php esc_html_e( 'Services', 'se-booking' ); ?></th>
                                </tr>
                            </thead>
                            <tbody id="se-booking-staff-body">
                                <?php if ( empty( $rows ) ) : ?>
                                    <tr><td colspan="5"><?php esc_html_e( 'No staff records found.', 'se-booking' ); ?></td></tr>
                                <?php else : ?>
                                    <?php foreach ( $rows as $row ) : ?>
                                        <?php
                                        $row_services  = $this->parse_int_id_list( $row['services'] ?? '' );
                                        $service_names = array();
                                        foreach ( $row_services as $service_id ) {
                                            if ( isset( $service_map[ $service_id ] ) && '' !== $service_map[ $service_id ] ) {
                                                $service_names[] = $service_map[ $service_id ];
                                            }
                                        }
                                        $edit_url = add_query_arg(
                                            array(
                                                'page'     => 'se-booking-pro-staff',
                                                'staff_id' => (int) ( $row['id'] ?? 0 ),
                                            ),
                                            admin_url( 'admin.php' )
                                        );
                                        $delete_url = wp_nonce_url(
                                            add_query_arg(
                                                array(
                                                    'action'   => 'se_booking_pro_delete_staff',
                                                    'staff_id' => (int) ( $row['id'] ?? 0 ),
                                                ),
                                                admin_url( 'admin-post.php' )
                                            ),
                                            'se_booking_pro_delete_staff_' . (int) ( $row['id'] ?? 0 )
                                        );
                                        ?>
                                        <tr>
                                            <td>
                                                <?php echo esc_html( (string) ( $row['name'] ?? '' ) ); ?>
                                                <div class="row-actions">
                                                    <span><a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'se-booking' ); ?></a> | </span>
                                                    <span><a href="<?php echo esc_url( $delete_url ); ?>" data-se-booking-confirm="<?php echo esc_attr__( 'Delete this staff member?', 'se-booking' ); ?>"><?php esc_html_e( 'Delete', 'se-booking' ); ?></a></span>
                                                </div>
                                            </td>
                                            <td><?php echo esc_html( (string) ( $row['email'] ?? '' ) ); ?></td>
                                            <td><?php echo esc_html( (string) ( $row['phone'] ?? '' ) ); ?></td>
                                            <td><?php echo esc_html( (string) ( $row['role'] ?? '' ) ); ?></td>
                                            <td><?php echo esc_html( empty( $service_names ) ? __( 'All / Unassigned', 'se-booking' ) : implode( ', ', $service_names ) ); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>
        <?php
    }

    public function render_customers_page() {
        $this->assert_capability( 'manage_se_booking_bookings' );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view (customer detail), capability checked above.
        $customer_id = isset( $_GET['customer_id'] ) ? absint( wp_unslash( $_GET['customer_id'] ) ) : 0;
        if ( $customer_id > 0 ) {
            $customer = $this->customer_repository->findById( $customer_id );
            if ( ! is_array( $customer ) ) {
                ?>
                <div class="wrap se-booking-admin-wrap">
                    <h1><?php esc_html_e( 'Customer Not Found', 'se-booking' ); ?></h1>
                    <p><a class="button button-secondary" href="<?php echo esc_url( add_query_arg( array( 'page' => 'se-booking-pro-customers' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Back to Customers', 'se-booking' ); ?></a></p>
                </div>
                <?php
                return;
            }

            ?>
            <div class="wrap se-booking-admin-wrap" id="se-booking-customer-detail-app" data-page="customer-detail" data-customer-id="<?php echo esc_attr( (string) $customer_id ); ?>">
                <h1><?php esc_html_e( 'Customer Detail', 'se-booking' ); ?></h1>
                <p><a class="button button-secondary" href="<?php echo esc_url( add_query_arg( array( 'page' => 'se-booking-pro-customers' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Back to Customers', 'se-booking' ); ?></a></p>
                <div class="se-booking-cards">
                    <div class="se-booking-card"><h3><?php esc_html_e( 'Name', 'se-booking' ); ?></h3><p><?php echo esc_html( (string) ( $customer['name'] ?? '' ) ); ?></p></div>
                    <div class="se-booking-card"><h3><?php esc_html_e( 'Email', 'se-booking' ); ?></h3><p><?php echo esc_html( (string) ( $customer['email'] ?? '' ) ); ?></p></div>
                    <div class="se-booking-card"><h3><?php esc_html_e( 'Phone', 'se-booking' ); ?></h3><p><?php echo esc_html( (string) ( $customer['phone'] ?? '' ) ); ?></p></div>
                    <div class="se-booking-card"><h3><?php esc_html_e( 'Total Bookings', 'se-booking' ); ?></h3><p><?php echo esc_html( (string) ( (int) ( $customer['total_bookings'] ?? 0 ) ) ); ?></p></div>
                </div>

                <?php
                /**
                 * Customer detail screen, after the summary cards. Extensions
                 * print their own panels here (escaped markup).
                 *
                 * @param array<string,mixed> $customer    Customer row.
                 * @param int                 $customer_id Customer ID.
                 */
                do_action( 'se_booking_pro_admin_customer_detail', $customer, $customer_id );
                ?>
            </div>
            <?php
            return;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view filters on an admin screen, capability checked above.
        $search    = isset( $_GET['q'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['q'] ) ) : '';
        $date_from = isset( $_GET['date_from'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['date_from'] ) ) : '';
        $date_to   = isset( $_GET['date_to'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['date_to'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $customer_page = $this->bookings->get_customers_page( $date_from, $date_to, $search, 1, 20 );
        $rows          = isset( $customer_page['customers'] ) && is_array( $customer_page['customers'] ) ? $customer_page['customers'] : array();
        ?>
        <div class="wrap se-booking-admin-wrap" id="se-booking-customers-app" data-page="customers">
            <h1><?php esc_html_e( 'Customers', 'se-booking' ); ?></h1>
            <p class="se-booking-subtle-intro"><?php esc_html_e( 'Search customers and open their detail pages.', 'se-booking' ); ?></p>
            <form method="get" class="se-booking-panel se-booking-inline-form" id="se-booking-customers-filter">
                <input type="hidden" name="page" value="se-booking-pro-customers" />
                <label><?php esc_html_e( 'Search', 'se-booking' ); ?> <input type="search" id="se_booking_customers_q" name="q" value="<?php echo esc_attr( $search ); ?>" /></label>
                <label><?php esc_html_e( 'From', 'se-booking' ); ?> <input type="date" id="se_booking_customers_from" name="date_from" value="<?php echo esc_attr( $date_from ); ?>" /></label>
                <label><?php esc_html_e( 'To', 'se-booking' ); ?> <input type="date" id="se_booking_customers_to" name="date_to" value="<?php echo esc_attr( $date_to ); ?>" /></label>
                <button type="submit" class="button button-primary"><?php esc_html_e( 'Filter', 'se-booking' ); ?></button>
                <a class="button button-link" href="<?php echo esc_url( add_query_arg( array( 'page' => 'se-booking-pro-customers' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Reset', 'se-booking' ); ?></a>
            </form>
            <div class="se-booking-table-wrap">
                <table class="se-booking-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Name', 'se-booking' ); ?></th>
                            <th><?php esc_html_e( 'Email', 'se-booking' ); ?></th>
                            <th><?php esc_html_e( 'Phone', 'se-booking' ); ?></th>
                            <th><?php esc_html_e( 'Total Bookings', 'se-booking' ); ?></th>
                            <th><?php esc_html_e( 'Last Booking (UTC)', 'se-booking' ); ?></th>
                            <th><?php esc_html_e( 'Actions', 'se-booking' ); ?></th>
                        </tr>
                    </thead>
                    <tbody id="se-booking-customers-body">
                        <?php if ( empty( $rows ) ) : ?>
                            <tr><td colspan="6"><?php esc_html_e( 'No customers found.', 'se-booking' ); ?></td></tr>
                        <?php else : ?>
                            <?php foreach ( $rows as $row ) : ?>
                                <?php
                                $view_url = add_query_arg(
                                    array(
                                        'page'        => 'se-booking-pro-customers',
                                        'customer_id' => (int) ( $row['id'] ?? 0 ),
                                    ),
                                    admin_url( 'admin.php' )
                                );
                                ?>
                                <tr>
                                    <td><?php echo esc_html( (string) ( $row['name'] ?? '' ) ); ?></td>
                                    <td><?php echo esc_html( (string) ( $row['email'] ?? '' ) ); ?></td>
                                    <td><?php echo esc_html( (string) ( $row['phone'] ?? '' ) ); ?></td>
                                    <td><?php echo esc_html( (string) ( $row['total_bookings'] ?? 0 ) ); ?></td>
                                    <td><?php echo esc_html( (string) ( $row['last_booking_at_utc'] ?? '' ) ); ?></td>
                                    <td><a href="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'View Detail', 'se-booking' ); ?></a></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="se-booking-pagination" id="se-booking-customers-pagination" aria-live="polite"></div>
        </div>
        <?php
    }

    /**
     * Sanitize submitted form fields for extensions: keys with sanitize_key(),
     * text values with sanitize_text_field(), nested arrays recursively.
     *
     * @param mixed $input Unslashed form input.
     * @return array<string,mixed>
     */
    private function sanitize_form_input( $input ) {
        $clean = array();
        foreach ( is_array( $input ) ? $input : array() as $key => $value ) {
            $key = is_int( $key ) ? $key : sanitize_key( (string) $key );
            if ( '' === $key ) {
                continue;
            }
            if ( is_array( $value ) ) {
                $clean[ $key ] = $this->sanitize_form_input( $value );
            } elseif ( is_scalar( $value ) ) {
                $clean[ $key ] = sanitize_text_field( (string) $value );
            }
        }
        return $clean;
    }

    public function render_services_page() {
        $this->assert_capability( 'manage_se_booking_bookings' );
        global $wpdb;
        $tables   = $this->settings->tables();
        $locations_table = $wpdb->prefix . 'se_booking_locations';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom tables (no WordPress API); admin screens must show current data.
        $services = $wpdb->get_results( $wpdb->prepare( "SELECT s.*, l.name AS location_name FROM %i s LEFT JOIN %i l ON l.id = s.location_id ORDER BY s.name ASC", $tables['services'], $locations_table ), ARRAY_A );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: selects the service shown in the edit form, capability checked above.
        $edit_id  = isset( $_GET['service_id'] ) ? absint( wp_unslash( $_GET['service_id'] ) ) : 0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom tables (no WordPress API); admin screens must show current data.
        $editing  = $edit_id > 0 ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d LIMIT 1", $tables['services'], $edit_id ), ARRAY_A ) : array();
        $service  = is_array( $editing ) ? $editing : array();
        $hours    = $edit_id > 0 ? $this->get_service_hours( $edit_id ) : $this->default_hours();
        ?>
        <div class="wrap se-booking-admin-wrap">
            <h1><?php esc_html_e( 'Services', 'se-booking' ); ?></h1>
            <?php $this->render_notice(); ?>
            <div class="se-booking-grid-2">
                <div class="se-booking-panel">
                    <h2><?php echo $edit_id > 0 ? esc_html__( 'Edit Service', 'se-booking' ) : esc_html__( 'Add Service', 'se-booking' ); ?></h2>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <?php wp_nonce_field( 'se_booking_pro_save_service' ); ?>
                        <input type="hidden" name="action" value="se_booking_pro_save_service" />
                        <input type="hidden" name="service_id" value="<?php echo esc_attr( (string) ( $service['id'] ?? 0 ) ); ?>" />
                        <p><input type="text" name="name" class="regular-text" value="<?php echo esc_attr( (string) ( $service['name'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Service name', 'se-booking' ); ?>" required /></p>
                        <?php $this->locations_page->render_service_location_field( $service ); ?>
                        <?php
                        /**
                         * Extra service form fields, printed after the name. Save them with
                         * `se_booking_pro_service_save_data`.
                         *
                         * @param array<string,mixed> $service Service row being edited (empty when adding).
                         */
                        do_action( 'se_booking_pro_service_form_fields', $service );
                        ?>
                        <p><input type="text" name="slug" class="regular-text" value="<?php echo esc_attr( (string) ( $service['slug'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'service-slug', 'se-booking' ); ?>" required /></p>
                        <p><textarea name="description" rows="3" class="large-text"><?php echo esc_textarea( (string) ( $service['description'] ?? '' ) ); ?></textarea></p>
                        <p><label><?php esc_html_e( 'Interval', 'se-booking' ); ?><select name="slot_interval_minutes"><option value="15" <?php selected( 15, (int) ( $service['slot_interval_minutes'] ?? 30 ) ); ?>>15</option><option value="30" <?php selected( 30, (int) ( $service['slot_interval_minutes'] ?? 30 ) ); ?>>30</option><option value="60" <?php selected( 60, (int) ( $service['slot_interval_minutes'] ?? 30 ) ); ?>>60</option></select></label><label><?php esc_html_e( 'Duration', 'se-booking' ); ?><select name="duration_minutes"><option value="15" <?php selected( 15, (int) ( $service['duration_minutes'] ?? 30 ) ); ?>>15</option><option value="30" <?php selected( 30, (int) ( $service['duration_minutes'] ?? 30 ) ); ?>>30</option><option value="60" <?php selected( 60, (int) ( $service['duration_minutes'] ?? 30 ) ); ?>>60</option></select></label></p>
							<p>
								<label>
									<?php esc_html_e( 'Price type', 'se-booking' ); ?>
									<select name="price_type" class="se-booking-price-type">
										<option value="per_slot" selected><?php esc_html_e( 'Per Slot', 'se-booking' ); ?></option>
									</select>
								</label>
							</p>

							<p class="se-booking-slot-price-row">
								<label>
									<?php esc_html_e( 'Slot price', 'se-booking' ); ?>
									<input type="number" class="small-text" name="base_price" min="0" step="0.01" value="<?php echo esc_attr( (string) ( $service['base_price'] ?? 0 ) ); ?>" />
								</label>
							</p>
                        <p><label><input type="checkbox" name="is_enabled" value="1" <?php checked( 1, (int) ( $service['is_enabled'] ?? 1 ) ); ?> /> <?php esc_html_e( 'Enabled', 'se-booking' ); ?></label></p>
                        <h3><?php esc_html_e( 'Weekly Hours', 'se-booking' ); ?></h3>
                        <table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Day', 'se-booking' ); ?></th><th><?php esc_html_e( 'Closed', 'se-booking' ); ?></th><th><?php esc_html_e( 'Open', 'se-booking' ); ?></th><th><?php esc_html_e( 'Close', 'se-booking' ); ?></th></tr></thead><tbody>
                            <?php foreach ( $this->weekday_labels() as $weekday => $label ) : ?>
                                <?php $h = $hours[ $weekday ]; ?>
                                <tr><td><?php echo esc_html( $label ); ?></td><td><input type="checkbox" name="hours[<?php echo esc_attr( (string) $weekday ); ?>][is_closed]" value="1" <?php checked( 1, (int) $h['is_closed'] ); ?> /></td><td><input type="time" name="hours[<?php echo esc_attr( (string) $weekday ); ?>][open]" value="<?php echo esc_attr( (string) $h['open'] ); ?>" /></td><td><input type="time" name="hours[<?php echo esc_attr( (string) $weekday ); ?>][close]" value="<?php echo esc_attr( (string) $h['close'] ); ?>" /></td></tr>
                            <?php endforeach; ?>
                        </tbody></table>
                        <?php submit_button( $edit_id > 0 ? __( 'Update Service', 'se-booking' ) : __( 'Save Service', 'se-booking' ) ); ?>
                        <?php if ( $edit_id > 0 ) : ?>
                            <p>
                                <a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=se-booking-pro-services' ) ); ?>">
                                    <?php esc_html_e( 'Cancel Edit', 'se-booking' ); ?>
                                </a>
                            </p>
                        <?php endif; ?>
                    </form>
                </div>
                <div class="se-booking-panel">
                    <h2><?php esc_html_e( 'Configured Services', 'se-booking' ); ?></h2>
                    <table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Service', 'se-booking' ); ?></th><th><?php esc_html_e( 'Location', 'se-booking' ); ?></th><th><?php esc_html_e( 'Status', 'se-booking' ); ?></th></tr></thead><tbody>
                    <?php if ( empty( $services ) ) : ?>
                        <tr><td colspan="3"><?php esc_html_e( 'No services found.', 'se-booking' ); ?></td></tr>
                    <?php else : foreach ( $services as $item ) : ?>
                        <?php $edit_url = add_query_arg( array( 'page' => 'se-booking-pro-services', 'service_id' => (int) $item['id'] ), admin_url( 'admin.php' ) ); ?>
                        <?php $del_url  = wp_nonce_url( add_query_arg( array( 'action' => 'se_booking_pro_delete_service', 'service_id' => (int) $item['id'] ), admin_url( 'admin-post.php' ) ), 'se_booking_pro_delete_service_' . (int) $item['id'] ); ?>
                        <tr><td><strong><?php echo esc_html( (string) $item['name'] ); ?></strong><div class="row-actions"><span><a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'se-booking' ); ?></a></span> | <span><a href="<?php echo esc_url( $del_url ); ?>" data-se-booking-confirm="<?php echo esc_attr__( 'Delete this service?', 'se-booking' ); ?>"><?php esc_html_e( 'Delete', 'se-booking' ); ?></a></span></div></td><td><?php echo esc_html( (string) ( $item['location_name'] ?? '' ) ); ?></td><td><?php echo ! empty( $item['is_enabled'] ) ? esc_html__( 'Enabled', 'se-booking' ) : esc_html__( 'Disabled', 'se-booking' ); ?></td></tr>
                    <?php endforeach; endif; ?>
                    </tbody></table>
                </div>
            </div>
        </div>
        <?php
    }

    public function render_branding_page() {
        $this->assert_capability( 'manage_se_booking_bookings' );
        $branding = $this->settings->get_branding_settings();
        ?>
        <div class="wrap se-booking-admin-wrap"><h1><?php esc_html_e( 'White-Label Branding', 'se-booking' ); ?></h1><form method="post" action="options.php"><?php settings_fields( 'se_booking_pro_branding_group' ); ?><table class="form-table">
            <tr><th><?php esc_html_e( 'Primary Color', 'se-booking' ); ?></th><td><input type="text" class="se-booking-color-field" name="se_booking_pro_settings_branding[primary_color]" value="<?php echo esc_attr( (string) $branding['primary_color'] ); ?>" /></td></tr>
            <tr><th><?php esc_html_e( 'Secondary Color', 'se-booking' ); ?></th><td><input type="text" class="se-booking-color-field" name="se_booking_pro_settings_branding[secondary_color]" value="<?php echo esc_attr( (string) $branding['secondary_color'] ); ?>" /></td></tr>
            <tr><th><?php esc_html_e( 'Button Style', 'se-booking' ); ?></th><td><select name="se_booking_pro_settings_branding[button_style]"><option value="solid" <?php selected( 'solid', (string) $branding['button_style'] ); ?>><?php esc_html_e( 'Solid', 'se-booking' ); ?></option><option value="outline" <?php selected( 'outline', (string) $branding['button_style'] ); ?>><?php esc_html_e( 'Outline', 'se-booking' ); ?></option><option value="soft" <?php selected( 'soft', (string) $branding['button_style'] ); ?>><?php esc_html_e( 'Soft', 'se-booking' ); ?></option></select></td></tr>
            <tr><th><?php esc_html_e( 'Layout', 'se-booking' ); ?></th><td><select name="se_booking_pro_settings_branding[layout_style]"><option value="classic" <?php selected( 'classic', (string) $branding['layout_style'] ); ?>><?php esc_html_e( 'Classic', 'se-booking' ); ?></option><option value="compact" <?php selected( 'compact', (string) $branding['layout_style'] ); ?>><?php esc_html_e( 'Compact', 'se-booking' ); ?></option><option value="spacious" <?php selected( 'spacious', (string) $branding['layout_style'] ); ?>><?php esc_html_e( 'Spacious', 'se-booking' ); ?></option></select></td></tr>
        </table><?php submit_button( __( 'Save Branding', 'se-booking' ) ); ?></form></div>
        <?php
    }

    public function render_payments_page() {
        $this->assert_capability( 'manage_se_booking_bookings' );
        $payment_settings = $this->settings->get_payment_settings();
        ?>
        <div class="wrap se-booking-admin-wrap">
            <h1><?php esc_html_e( 'Payments Settings', 'se-booking' ); ?></h1>
            <?php $this->render_notice(); ?>
            <form method="post" action="options.php">
                <?php settings_fields( 'se_booking_pro_paypal_group' ); ?>
                <table class="form-table">
                    <tr>
                        <th><?php esc_html_e( 'Currency', 'se-booking' ); ?></th>
                        <td><input type="text" maxlength="3" name="<?php echo esc_attr( SettingsService::PAYMENT_OPTION ); ?>[currency]" value="<?php echo esc_attr( (string) $payment_settings['currency'] ); ?>" /></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Enable Pay at Location', 'se-booking' ); ?></th>
                        <td>
                            <label>
                                <input type="hidden" name="<?php echo esc_attr( SettingsService::PAYMENT_OPTION ); ?>[enable_pay_at_location]" value="0" />
                                <input type="checkbox" name="<?php echo esc_attr( SettingsService::PAYMENT_OPTION ); ?>[enable_pay_at_location]" value="1" <?php checked( 1, (int) ( $payment_settings['enable_pay_at_location'] ?? 0 ) ); ?> />
                                <?php esc_html_e( 'Allow customers to confirm booking and pay onsite.', 'se-booking' ); ?>
                            </label>
                        </td>
                    </tr>
                </table>
                <?php submit_button( __( 'Save Payment Settings', 'se-booking' ) ); ?>
            </form>
            <?php $this->render_admin_settings_sections( 'payments' ); ?>
        </div>
        <?php
    }

    public function render_emails_page() {
        $this->assert_capability( 'manage_se_booking_bookings' );
        $email_sender = $this->settings->get_email_sender_settings();
        ?>
        <div class="wrap se-booking-admin-wrap se-booking-email-shell">
            <h1><?php esc_html_e( 'Emails', 'se-booking' ); ?></h1>
            <p class="se-booking-subtle-intro"><?php esc_html_e( 'Booking emails are sent automatically with the sender details below.', 'se-booking' ); ?></p>
            <?php $this->render_notice(); ?>

            <section class="se-booking-panel">
                <h2><?php esc_html_e( 'Emails Sent', 'se-booking' ); ?></h2>
                <ul>
                    <li><?php esc_html_e( 'Booking confirmation, to the customer', 'se-booking' ); ?></li>
                    <li><?php esc_html_e( 'Booking cancellation, to the customer', 'se-booking' ); ?></li>
                    <li><?php esc_html_e( 'New booking notification, to the site admin email', 'se-booking' ); ?></li>
                    <li><?php esc_html_e( 'Booking notification, to the assigned staff member', 'se-booking' ); ?></li>
                </ul>
            </section>

            <?php $this->render_admin_settings_sections( 'emails' ); ?>

            <section class="se-booking-panel">
                <h2><?php esc_html_e( 'Email Sender Settings', 'se-booking' ); ?></h2>
                <p class="description"><?php esc_html_e( 'These details apply to emails sent by SE Booking. Existing values are used until this form is saved.', 'se-booking' ); ?></p>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <?php wp_nonce_field( 'se_booking_pro_save_email_sender_settings' ); ?>
                    <input type="hidden" name="action" value="se_booking_pro_save_email_sender_settings" />
                    <table class="form-table">
                        <tr><th><label for="se-booking-from-name"><?php esc_html_e( 'From Name', 'se-booking' ); ?></label></th><td><input id="se-booking-from-name" type="text" class="regular-text" maxlength="150" name="email_sender[from_name]" value="<?php echo esc_attr( $email_sender['from_name'] ); ?>" required /></td></tr>
                        <tr><th><label for="se-booking-from-email"><?php esc_html_e( 'From Email', 'se-booking' ); ?></label></th><td><input id="se-booking-from-email" type="email" class="regular-text" maxlength="254" name="email_sender[from_email]" value="<?php echo esc_attr( $email_sender['from_email'] ); ?>" required /></td></tr>
                        <tr><th><label for="se-booking-reply-name"><?php esc_html_e( 'Reply-To Name', 'se-booking' ); ?></label></th><td><input id="se-booking-reply-name" type="text" class="regular-text" maxlength="150" name="email_sender[reply_to_name]" value="<?php echo esc_attr( $email_sender['reply_to_name'] ); ?>" required /></td></tr>
                        <tr><th><label for="se-booking-reply-email"><?php esc_html_e( 'Reply-To Email', 'se-booking' ); ?></label></th><td><input id="se-booking-reply-email" type="email" class="regular-text" maxlength="254" name="email_sender[reply_to_email]" value="<?php echo esc_attr( $email_sender['reply_to_email'] ); ?>" required /></td></tr>
                    </table>
                    <?php submit_button( __( 'Save Email Sender Settings', 'se-booking' ) ); ?>
                </form>
            </section>
        </div>
        <?php
    }

    public function render_settings_page() {
        $this->assert_capability( 'manage_se_booking_bookings' );
        $general = $this->settings->get_general_settings();
        ?>
        <div class="wrap se-booking-admin-wrap">
            <h1><?php esc_html_e( 'General Settings', 'se-booking' ); ?></h1>
            <p class="se-booking-subtle-intro"><?php esc_html_e( 'Configure global behavior for all booking flows and copy production-ready shortcode snippets.', 'se-booking' ); ?></p>
            <?php $this->render_notice(); ?>

            <div class="se-booking-settings-layout">
                <section class="se-booking-panel">
                    <h2><?php esc_html_e( 'Core Configuration', 'se-booking' ); ?></h2>
                    <form method="post" action="options.php">
                        <?php settings_fields( 'se_booking_pro_general_group' ); ?>
                        <table class="form-table">
                            <tr>
                                <th><?php esc_html_e( 'Timezone', 'se-booking' ); ?></th>
                                <td>
                                    <select class="regular-text" name="se_booking_pro_settings_general[timezone]">
                                        <?php foreach ( timezone_identifiers_list() as $timezone_id ) : ?>
                                            <option value="<?php echo esc_attr( (string) $timezone_id ); ?>" <?php selected( (string) $general['timezone'], (string) $timezone_id ); ?>><?php echo esc_html( (string) $timezone_id ); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="description"><?php esc_html_e( 'Select the default site timezone. Booking windows, availability, and lock calculations use the timezone of the booking location.', 'se-booking' ); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th><?php esc_html_e( 'Pending Lock (minutes)', 'se-booking' ); ?></th>
                                <td>
                                    <input type="number" class="small-text" name="se_booking_pro_settings_general[lock_duration_min]" value="<?php echo esc_attr( (string) $general['lock_duration_min'] ); ?>" min="1" />
                                    <p class="description"><?php esc_html_e( 'How long a pending booking stays reserved before auto-expiry.', 'se-booking' ); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th><?php esc_html_e( 'Rate Limit / Minute', 'se-booking' ); ?></th>
                                <td>
                                    <input type="number" class="small-text" name="se_booking_pro_settings_general[rate_limit_max]" value="<?php echo esc_attr( (string) $general['rate_limit_max'] ); ?>" min="1" />
                                    <p class="description"><?php esc_html_e( 'Maximum requests per minute for public booking endpoints.', 'se-booking' ); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th><?php esc_html_e( 'Delete Data On Uninstall', 'se-booking' ); ?></th>
                                <td>
                                    <label><input type="checkbox" name="se_booking_pro_settings_general[delete_data_on_uninstall]" value="1" <?php checked( 1, (int) $general['delete_data_on_uninstall'] ); ?> /> <?php esc_html_e( 'Enable hard delete on uninstall', 'se-booking' ); ?></label>
                                    <p class="description"><?php esc_html_e( 'When enabled, all plugin tables/options are removed during uninstall.', 'se-booking' ); ?></p>
                                </td>
                            </tr>
                        </table>
                        <?php submit_button( __( 'Save Settings', 'se-booking' ) ); ?>
                    </form>
                </section>


                <?php $this->render_admin_settings_sections( 'general_core_configuration' ); ?>

                <aside class="se-booking-panel se-booking-shortcodes-panel">
                    <h2><?php esc_html_e( 'Shortcode Reference', 'se-booking' ); ?></h2>
                    <p><?php esc_html_e( 'Copy and paste these snippets into any WordPress page, block, or classic editor.', 'se-booking' ); ?></p>

                    <div class="se-booking-shortcode-grid">
                        <article class="se-booking-shortcode-card">
                            <h3><?php esc_html_e( 'Universal Booking Form', 'se-booking' ); ?></h3>
                            <code>[se_booking]</code>
                            <p><?php esc_html_e( 'Renders the full multi-step booking experience with live availability and checkout.', 'se-booking' ); ?></p>
                            <button type="button" class="button button-secondary se-booking-copy-shortcode" data-copy="[se_booking]" data-copied-label="<?php esc_attr_e( 'Copied', 'se-booking' ); ?>"><?php esc_html_e( 'Copy Shortcode', 'se-booking' ); ?></button>
                        </article>
						<?php foreach ( $this->admin_shortcode_cards() as $card ) : ?>
						<article class="se-booking-shortcode-card">
							<h3><?php echo esc_html( $card['title'] ); ?></h3>
							<code><?php echo esc_html( $card['shortcode'] ); ?></code>
							<p><?php echo esc_html( $card['description'] ); ?></p>
							<button type="button" class="button button-secondary se-booking-copy-shortcode" data-copy="<?php echo esc_attr( $card['shortcode'] ); ?>" data-copied-label="<?php esc_attr_e( 'Copied', 'se-booking' ); ?>"><?php esc_html_e( 'Copy Shortcode', 'se-booking' ); ?></button>
						</article>
						<?php endforeach; ?>
                    </div>

                    <h3><?php esc_html_e( 'Implementation Notes', 'se-booking' ); ?></h3>
                    <ul class="se-booking-help-list">
                        <li><?php esc_html_e( 'Create one dedicated booking page and place only the booking shortcode inside it.', 'se-booking' ); ?></li>
                        <li><?php esc_html_e( 'Configure services and business hours before publishing the booking page.', 'se-booking' ); ?></li>
                        <li><?php esc_html_e( 'Use the Branding page to white-label the frontend and align with your client brand.', 'se-booking' ); ?></li>
                    </ul>
                </aside>
            </div>
        </div>
        <?php
    }


    public function handle_save_staff() {
        $this->assert_capability( 'manage_se_booking_bookings' );
        check_admin_referer( 'se_booking_pro_save_staff' );

        $staff_id   = isset( $_POST['staff_id'] ) ? absint( wp_unslash( $_POST['staff_id'] ) ) : 0;
        $name = sanitize_text_field(
			wp_unslash( (string) ( $_POST['name'] ?? '' ) )
		);
        $email = sanitize_email(
			wp_unslash( (string) ( $_POST['email'] ?? '' ) )
		);
        $phone = sanitize_text_field(
			wp_unslash( (string) ( $_POST['phone'] ?? '' ) )
		);
        $role = sanitize_text_field(
			wp_unslash( (string) ( $_POST['role'] ?? '' ) )
		);
        $services   = isset( $_POST['services'] ) && is_array( $_POST['services'] ) ? array_map( 'absint', wp_unslash( $_POST['services'] ) ) : array();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON payload; decoded and validated field by field in sanitize_availability_json().
        $raw_avail  = isset( $_POST['availability_json'] ) ? wp_unslash( $_POST['availability_json'] ): '';

        if ( '' === $name || '' === $email || ! is_email( $email ) ) {
            $this->redirect_with_notice( 'se-booking-pro-staff', 'staff_invalid', 'error', array( 'staff_id' => $staff_id ) );
        }

        $existing = $this->staff_repository->findByEmail( $email );
        if ( is_array( $existing ) && (int) $existing['id'] !== (int) $staff_id ) {
            $this->redirect_with_notice( 'se-booking-pro-staff', 'staff_email_exists', 'error', array( 'staff_id' => $staff_id ) );
        }

        $service_ids       = array_values( array_unique( array_map( 'absint', (array) $services ) ) );
        $service_ids       = array_values( array_filter( $service_ids ) );
        $services_json     = empty( $service_ids ) ? '' : wp_json_encode( $service_ids );
        $availability_json = $this->sanitize_availability_json( $raw_avail );
        if ( false === $availability_json ) {
            $this->redirect_with_notice( 'se-booking-pro-staff', 'staff_availability_invalid', 'error', array( 'staff_id' => $staff_id ) );
        }

        $now  = gmdate( 'Y-m-d H:i:s' );
        $data = array(
            'name'              => $name,
            'email'             => $email,
            'phone'             => $phone,
            'role'              => $role,
            'services'          => $services_json,
            'availability_json' => $availability_json,
            'updated_at_utc'    => $now,
        );

        if ( $staff_id > 0 ) {
            $ok = $this->staff_repository->update(
                $staff_id,
                $data,
                array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' ),
                array( '%d' )
            );
            if ( ! $ok ) {
                $this->redirect_with_notice( 'se-booking-pro-staff', 'staff_save_failed', 'error', array( 'staff_id' => $staff_id ) );
            }
        } else {
            $data['created_at_utc'] = $now;
            $staff_id               = $this->staff_repository->create(
                $data,
                array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
            );
            if ( $staff_id <= 0 ) {
                $this->redirect_with_notice( 'se-booking-pro-staff', 'staff_save_failed', 'error' );
            }
        }

        $this->redirect_with_notice( 'se-booking-pro-staff', 'staff_saved', 'success' );
    }

    public function handle_delete_staff() {
        $this->assert_capability( 'manage_se_booking_bookings' );
        $staff_id = isset( $_GET['staff_id'] ) ? absint( wp_unslash( $_GET['staff_id'] ) ) : 0;
        check_admin_referer( 'se_booking_pro_delete_staff_' . $staff_id );

        if ( $staff_id <= 0 ) {
            $this->redirect_with_notice( 'se-booking-pro-staff', 'staff_invalid', 'error' );
        }

        if ( $this->booking_repository->count_by_staff( $staff_id ) > 0 ) {
            $this->redirect_with_notice( 'se-booking-pro-staff', 'staff_delete_has_bookings', 'error', array( 'staff_id' => $staff_id ) );
        }

        $ok = $this->staff_repository->delete( $staff_id );
        $this->redirect_with_notice( 'se-booking-pro-staff', $ok ? 'staff_deleted' : 'staff_delete_failed', $ok ? 'success' : 'error' );
    }


    public function handle_save_service() {
        $this->assert_capability( 'manage_se_booking_bookings' );
        check_admin_referer( 'se_booking_pro_save_service' );
        global $wpdb;
        $tables     = $this->settings->tables();
        $service_id = isset( $_POST['service_id'] ) ? absint( wp_unslash( $_POST['service_id'] ) ) : 0;
        $name = sanitize_text_field(
			wp_unslash( (string) ( $_POST['name'] ?? '' ) )
		);
        $slug = sanitize_title(
			wp_unslash( (string) ( $_POST['slug'] ?? '' ) )
		);
        if ( '' === $name || '' === $slug ) {
            $this->redirect_with_notice( 'se-booking-pro-services', 'service_invalid', 'error' );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom tables (no WordPress API); admin screens must show current data.
        $exists_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE slug = %s LIMIT 1", $tables['services'], $slug ) );
        if ( $exists_id > 0 && $exists_id !== $service_id ) {
            $this->redirect_with_notice( 'se-booking-pro-services', 'service_slug_exists', 'error', array( 'service_id' => $service_id ) );
        }
        $interval = intval( wp_unslash( $_POST['slot_interval_minutes'] ?? 30 ) );
        if ( ! in_array( $interval, array( 15, 30, 60 ), true ) ) {
            $interval = 30;
        }
		$duration = intval( wp_unslash( $_POST['duration_minutes'] ?? 30 ) );
		if ( ! in_array( $duration, array( 15, 30, 60 ), true ) ) {
			$duration = 30;
		}
		$base_price = max( 0, floatval( wp_unslash( $_POST['base_price'] ?? 0 ) ) );
        $data = array(
            'name'                  => $name,
            'slug'                  => $slug,
            'description' => sanitize_textarea_field(
				wp_unslash( (string) ( $_POST['description'] ?? '' ) )
			),
            'is_enabled'            => ! empty( $_POST['is_enabled'] ) ? 1 : 0,
            'slot_interval_minutes' => $interval,
			'base_price'            => $base_price,
			'price'                 => $base_price,
			'duration_minutes'      => $duration,
            'updated_at_utc'        => gmdate( 'Y-m-d H:i:s' ),
        );
        // New services take one booking per slot, for one person, priced per
        // slot. Existing services keep their stored capacity and group settings.
        if ( $service_id <= 0 ) {
            $data += array(
                'resource_count'    => 1,
                'min_participants'  => 1,
                'max_participants'  => 1,
                'price_type'        => 'per_slot',
                'participant_price' => 0,
                'booking_type'      => 'appointment',
                'capacity'          => 1,
                'requires_guests'   => 0,
                'max_guests'        => 0,
            );
        }
        // The service is offered at the chosen location and uses its timezone.
        $location_id = isset( $_POST['location_id'] ) ? absint( wp_unslash( $_POST['location_id'] ) ) : 0;
        $location    = $location_id > 0 ? $this->locations_page->find( $location_id ) : null;
        if ( ! is_array( $location ) ) {
            $this->redirect_with_notice( 'se-booking-pro-services', 'service_location_invalid', 'error', array( 'service_id' => $service_id ) );
        }
        $location_timezone   = sanitize_text_field( (string) ( $location['timezone'] ?? 'UTC' ) );
        $data['location_id'] = (int) $location['id'];
        $data['timezone']    = in_array( $location_timezone, timezone_identifiers_list(), true ) ? $location_timezone : 'UTC';
        /**
         * Service row about to be saved from the Services screen.
         *
         * @param array<string,mixed> $data       Column => value (services table columns only).
         * @param array<string,mixed> $input      Submitted form fields, each sanitized with sanitize_text_field().
         * @param int                 $service_id Service ID, 0 when adding.
         * @return array<string,mixed>|WP_Error A WP_Error rejects the save with the "invalid service" notice.
         */
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked at the top of this handler.
        $input = $this->sanitize_form_input( wp_unslash( $_POST ) );
        $data  = apply_filters( 'se_booking_pro_service_save_data', $data, $input, $service_id );
        if ( ! is_array( $data ) ) {
            $this->redirect_with_notice( 'se-booking-pro-services', 'service_invalid', 'error', array( 'service_id' => $service_id ) );
        }
        $is_new = $service_id <= 0;
        if ( ! $is_new ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom tables (no WordPress API); admin screens must show current data.
            $wpdb->update( $tables['services'], $data, array( 'id' => $service_id ) );
        } else {
            $data['created_at_utc'] = gmdate( 'Y-m-d H:i:s' );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom tables (no WordPress API); admin screens must show current data.
            $wpdb->insert( $tables['services'], $data ); 
            $service_id = (int) $wpdb->insert_id;
            $this->add_default_resource( $service_id );
        }
        /**
         * A service was saved from the Services screen (row written, before its
         * weekly hours). Extensions update their own per-service rows here.
         *
         * @param int                 $service_id Service ID.
         * @param array<string,mixed> $data       Saved columns.
         * @param bool                $is_new     True when the service was added.
         */
        do_action( 'se_booking_pro_service_saved', $service_id, $data, $is_new );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- per-weekday array; every value is validated by normalize_time() / cast in upsert_service_hours().
        $hours = isset( $_POST['hours'] ) && is_array( $_POST['hours'] ) ? wp_unslash( $_POST['hours'] ) : array();
        if ( ! $this->upsert_service_hours( $service_id, $hours ) ) {
            $this->redirect_with_notice( 'se-booking-pro-services', 'service_hours_invalid', 'error', array( 'service_id' => $service_id ) );
        }
        $this->redirect_with_notice( 'se-booking-pro-services', 'service_saved', 'success' );
    }

    public function handle_delete_service() {
        $this->assert_capability( 'manage_se_booking_bookings' );
        $service_id = isset( $_GET['service_id'] ) ? absint( wp_unslash( $_GET['service_id'] ) ) : 0;
        check_admin_referer( 'se_booking_pro_delete_service_' . $service_id );
        global $wpdb;
        $tables = $this->settings->tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom tables (no WordPress API); admin screens must show current data.
        $count  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE service_id = %d", $tables['bookings'], $service_id ) );
        if ( $count > 0 ) {
            $this->redirect_with_notice( 'se-booking-pro-services', 'service_delete_has_bookings', 'error' );
        }
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- removes the deleted service's rows from the plugin's own custom tables (no WordPress API).
        $wpdb->delete( $tables['hours'], array( 'service_id' => $service_id ), array( '%d' ) );
        $wpdb->delete( $tables['resources'], array( 'service_id' => $service_id ), array( '%d' ) );
        $wpdb->delete( $tables['services'], array( 'id' => $service_id ), array( '%d' ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        /**
         * A service was deleted from the Services screen (it had no bookings).
         * Extensions remove their own per-service data here.
         *
         * @param int $service_id Deleted service ID.
         */
        do_action( 'se_booking_pro_service_deleted', $service_id );
        $this->redirect_with_notice( 'se-booking-pro-services', 'service_deleted', 'success' );
    }

    public function handle_cancel_booking() {
        $this->assert_capability( 'manage_se_booking_bookings' );
        $booking_id = isset( $_GET['booking_id'] ) ? absint( wp_unslash( $_GET['booking_id'] ) ) : 0;
        check_admin_referer( 'se_booking_pro_cancel_booking_' . $booking_id );
        $ok = $this->bookings->cancel_booking( $booking_id );
        $this->redirect_with_notice( 'se-booking-pro-bookings', $ok ? 'booking_cancelled' : 'booking_cancel_failed', $ok ? 'success' : 'error' );
    }
	
	public function handle_mark_payment_paid() {
		$this->assert_capability( 'manage_se_booking_bookings' );

		$booking_id = isset( $_GET['booking_id'] ) ? absint( wp_unslash( $_GET['booking_id'] ) ) : 0;
		check_admin_referer( 'se_booking_pro_mark_payment_paid_' . $booking_id );

		$this->bookings->mark_payment_paid( $booking_id, 'pay_at_location' );

		$this->redirect_with_notice( 'se-booking-pro-bookings', 'payment_marked_paid', 'success' );
	}

	public function handle_mark_payment_failed() {
		$this->assert_capability( 'manage_se_booking_bookings' );

		$booking_id = isset( $_GET['booking_id'] ) ? absint( wp_unslash( $_GET['booking_id'] ) ) : 0;
		check_admin_referer( 'se_booking_pro_mark_payment_failed_' . $booking_id );

		$this->bookings->mark_payment_failed( $booking_id );

		$this->redirect_with_notice( 'se-booking-pro-bookings', 'payment_marked_failed', 'success' );
	}

    public function handle_save_email_sender_settings() {
        $this->assert_capability( 'manage_se_booking_bookings' );
        check_admin_referer( 'se_booking_pro_save_email_sender_settings' );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated and sanitized field by field in SettingsService::sanitize_email_sender_settings() (it rejects control characters, so they must not be stripped first).
        $input = isset( $_POST['email_sender'] ) && is_array( $_POST['email_sender'] ) ? wp_unslash( $_POST['email_sender'] ) : array();
        $settings = $this->settings->sanitize_email_sender_settings( $input );
        if ( is_wp_error( $settings ) ) {
            $this->redirect_with_notice( 'se-booking-pro-emails', 'email_sender_invalid', 'error' );
        }
        update_option( SettingsService::EMAIL_SENDER_OPTION, $settings, false );
        $this->redirect_with_notice( 'se-booking-pro-emails', 'email_sender_saved', 'success' );
    }

    /**
     * Give a new service the resource its bookings are made at.
     *
     * @param int $service_id Service ID.
     * @return void
     */
    private function add_default_resource( $service_id ) {
        if ( $service_id <= 0 ) {
            return;
        }
        global $wpdb;
        $table = $this->settings->tables()['resources'];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom tables (no WordPress API); admin screens must show current data.
        if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE service_id = %d", $table, $service_id ) ) > 0 ) {
            return;
        }
        $now = gmdate( 'Y-m-d H:i:s' );
        /* translators: %d: resource number */
        $wpdb->insert( $table, array( 'service_id' => $service_id, 'label' => sprintf( __( 'Resource %d', 'se-booking' ), 1 ), 'sort_order' => 1, 'is_enabled' => 1, 'created_at_utc' => $now, 'updated_at_utc' => $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom tables (no WordPress API); admin screens must show current data.
    }

    private function upsert_service_hours( $service_id, $hours ) {
        global $wpdb;
        $table = $this->settings->tables()['hours'];
        for ( $weekday = 0; $weekday <= 6; $weekday++ ) {
            $row    = isset( $hours[ $weekday ] ) && is_array( $hours[ $weekday ] ) ? $hours[ $weekday ] : array();
            $closed = ! empty( $row['is_closed'] ) ? 1 : 0;
            $open   = $this->normalize_time( (string) ( $row['open'] ?? '' ) );
            $close  = $this->normalize_time( (string) ( $row['close'] ?? '' ) );
            if ( ! $closed && ( '' === $open || '' === $close || $open >= $close ) ) {
                return false;
            }
            if ( $closed ) {
                $open = null;
                $close = null;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom tables (no WordPress API); admin screens must show current data.
            $existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE service_id = %d AND weekday = %d LIMIT 1", $table, $service_id, $weekday ) );
            $data = array( 'service_id' => $service_id, 'weekday' => $weekday, 'open_time_local' => $open, 'close_time_local' => $close, 'is_closed' => $closed, 'updated_at_utc' => gmdate( 'Y-m-d H:i:s' ) );
            if ( $existing ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom tables (no WordPress API); admin screens must show current data.
                $wpdb->update( $table, $data, array( 'id' => (int) $existing ), array( '%d', '%d', '%s', '%s', '%d', '%s' ), array( '%d' ) );
            } else {
                $data['created_at_utc'] = gmdate( 'Y-m-d H:i:s' );
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom tables (no WordPress API); admin screens must show current data.
                $wpdb->insert( $table, $data, array( '%d', '%d', '%s', '%s', '%d', '%s', '%s' ) );
            }
        }
        return true;
    }

    private function get_service_hours( $service_id ) {
        global $wpdb;
        $table = $this->settings->tables()['hours'];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom tables (no WordPress API); admin screens must show current data.
        $rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE service_id = %d", $table, $service_id ), ARRAY_A );
        $rows  = is_array( $rows ) ? $rows : array();
        $hours = $this->default_hours();
        foreach ( $rows as $row ) {
            $weekday = (int) $row['weekday'];
            if ( $weekday < 0 || $weekday > 6 ) {
                continue;
            }
            $hours[ $weekday ] = array( 'is_closed' => ! empty( $row['is_closed'] ) ? 1 : 0, 'open' => empty( $row['open_time_local'] ) ? '09:00' : substr( (string) $row['open_time_local'], 0, 5 ), 'close' => empty( $row['close_time_local'] ) ? '18:00' : substr( (string) $row['close_time_local'], 0, 5 ) );
        }
        return $hours;
    }

    private function default_hours() {
        $hours = array();
        for ( $i = 0; $i <= 6; $i++ ) {
            $hours[ $i ] = array( 'is_closed' => 0, 'open' => '09:00', 'close' => '18:00' );
        }
        return $hours;
    }

    private function weekday_labels() {
        return array( 0 => __( 'Sunday', 'se-booking' ), 1 => __( 'Monday', 'se-booking' ), 2 => __( 'Tuesday', 'se-booking' ), 3 => __( 'Wednesday', 'se-booking' ), 4 => __( 'Thursday', 'se-booking' ), 5 => __( 'Friday', 'se-booking' ), 6 => __( 'Saturday', 'se-booking' ) );
    }

    private function normalize_time( $value ) {
        $value = trim( (string) $value );
        if ( '' === $value ) {
            return '';
        }
        if ( preg_match( '/^\d{2}:\d{2}$/', $value ) ) {
            return $value . ':00';
        }
        if ( preg_match( '/^\d{2}:\d{2}:\d{2}$/', $value ) ) {
            return $value;
        }
        return '';
    }

    /**
     * Parse service IDs stored as JSON/csv/string.
     *
     * @param mixed $raw Raw value.
     * @return array<int,int>
     */
    private function parse_int_id_list( $raw ) {
        if ( is_array( $raw ) ) {
            $values = $raw;
        } else {
            $decoded = json_decode( (string) $raw, true );
            if ( is_array( $decoded ) ) {
                $values = $decoded;
            } else {
                $csv    = str_replace( array( '[', ']', '"', '\'' ), '', (string) $raw );
                $values = array_map( 'trim', explode( ',', $csv ) );
            }
        }

        $ids = array_values( array_unique( array_map( 'absint', (array) $values ) ) );
        return array_values( array_filter( $ids ) );
    }

    /**
     * Validate and sanitize availability JSON payload.
     *
     * @param string $raw Raw JSON input.
     * @return string|false
     */
    private function sanitize_availability_json( $raw ) {
		$raw = trim( (string) $raw );

		if ( '' === $raw ) {
			return '';
		}

		$decoded = json_decode( $raw, true );

		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			return false;
		}

		$json = wp_json_encode( $decoded );

		return is_string( $json ) ? $json : false;
	}

    /**
     * Render the add-on catalog.
     *
     * Addons provide local state through the generic
     * `se_booking_pro_addon_integrations` filter. Each descriptor is keyed by
     * catalog identifier and may provide a `configure_url_callback`.
     *
     * @return void
     */
    public function render_addons_page() {
        $this->assert_capability( 'manage_options' );
        $catalog      = $this->get_addons_catalog();
        $integrations = $this->addon_integrations();
        ?>
        <div class="wrap se-booking-admin-wrap se-booking-addons-wrap">
            <h1><?php esc_html_e( 'SE Booking Add-ons', 'se-booking' ); ?></h1>
            <p class="se-booking-subtle-intro"><?php esc_html_e( 'Extend SE Booking with officially supported add-ons.', 'se-booking' ); ?></p>
            <?php if ( false === $catalog ) : ?>
                <div class="notice notice-warning"><p><?php esc_html_e( 'The add-on catalog is temporarily unavailable and no cached catalog data is available.', 'se-booking' ); ?></p></div>
            <?php elseif ( empty( $catalog ) ) : ?>
                <div class="notice notice-info"><p><?php esc_html_e( 'No add-ons are currently available.', 'se-booking' ); ?></p></div>
            <?php else : ?>
                <div class="se-booking-cards se-booking-addon-cards">
                    <?php foreach ( $catalog as $addon ) : ?>
                        <?php $this->render_addon_card( $addon, $integrations[ $addon['identifier'] ] ?? array() ); ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Add-on catalog shipped with the plugin. No remote requests are made;
     * extensions can adjust the list with the `se_booking_pro_addons_catalog` filter.
     *
     * @return array<int,array<string,mixed>>|false
     */
    private function get_addons_catalog() {
        $site = 'https://sebookingpro.stridedge.com/';
        $rows = array(
            array(
                'identifier'       => 'se-booking-pro',
                'plugin_basename'  => 'se-booking-pro/se-booking-pro.php',
                'title'            => __( 'SE Booking Pro', 'se-booking' ),
                'description'      => __( 'Take online payments and run the front desk: online checkout, QR check-in, resources, group bookings and reports.', 'se-booking' ),
                'features'         => array(
                    __( 'Online checkout with payment status tracking', 'se-booking' ),
                    __( 'QR codes on every booking and a front-desk scanner page', 'se-booking' ),
                    __( 'Bookable resources and group bookings', 'se-booking' ),
                    __( 'Calendar views, closures and date-based special pricing', 'se-booking' ),
                    __( 'Reports, reminders, reschedule links, email template editor and customer booking history', 'se-booking' ),
                ),
                'details_url'      => $site . 'features/',
                'purchase_url'     => $site . 'pricing/',
            ),
            array(
                'identifier'       => 'se-booking-coupon-addon',
                'plugin_basename'  => 'se-booking-coupon-addon/se-booking-coupon-addon.php',
                'title'            => __( 'Coupon Add-on', 'se-booking' ),
                'description'      => __( 'Percentage or fixed-amount discount codes with dates, service targeting and usage tracking. Requires SE Booking Pro.', 'se-booking' ),
                'features'         => array(),
                'details_url'      => $site . 'addons/se-booking-pro-coupon-addon/',
                'purchase_url'     => $site . 'se-booking-coupon-addon-pricing/',
            ),
            array(
                'identifier'       => 'se-booking-tax-addon',
                'plugin_basename'  => 'se-booking-tax-addon/se-booking-tax-addon.php',
                'title'            => __( 'Tax Add-on', 'se-booking' ),
                'description'      => __( 'Location-aware tax rates with custom labels such as VAT, GST or Sales Tax. Requires SE Booking Pro.', 'se-booking' ),
                'features'         => array(),
                'details_url'      => $site . 'addons/se-booking-pro-tax-addon/',
                'purchase_url'     => $site . 'se-booking-tax-addon-pricing/',
            ),
        );

        return $this->normalize_addons_catalog( apply_filters( 'se_booking_pro_addons_catalog', $rows ) );
    }

    /**
     * Normalize public catalog data before rendering or caching it.
     *
     * @param mixed $data Decoded API data.
     * @return array<int,array<string,mixed>>|false
     */
    private function normalize_addons_catalog( $data ) {
        $rows = is_array( $data ) && isset( $data['addons'] ) && is_array( $data['addons'] ) ? $data['addons'] : $data;
        if ( ! is_array( $rows ) ) {
            return false;
        }

        $catalog = array();
        foreach ( $rows as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }
            $identifier = sanitize_title( (string) ( $row['identifier'] ?? '' ) );
            if ( '' === $identifier ) {
                continue;
            }
            $features = isset( $row['features'] ) && is_array( $row['features'] ) ? $row['features'] : array();
            $features = array_values( array_filter( array_map( 'sanitize_text_field', $features ), 'strlen' ) );
            $catalog[] = array(
                'identifier'       => $identifier,
                'plugin_basename'  => $this->sanitize_plugin_basename( $row['plugin_basename'] ?? '' ),
                'title'            => sanitize_text_field( (string) ( $row['title'] ?? '' ) ),
                'description'      => sanitize_textarea_field( (string) ( $row['description'] ?? '' ) ),
                'icon_url'         => esc_url_raw( (string) ( $row['icon_url'] ?? '' ) ),
                'features'         => $features,
                'details_url'      => esc_url_raw( (string) ( $row['details_url'] ?? '' ) ),
                'purchase_url'     => esc_url_raw( (string) ( $row['purchase_url'] ?? '' ) ),
            );
        }
        return $catalog;
    }

    /**
     * Render one catalog card and resolve its action from local state.
     *
     * @param array<string,mixed> $addon       Catalog row.
     * @param array<string,mixed> $integration Local addon integration.
     * @return void
     */
    private function render_addon_card( array $addon, array $integration ) {
        $basename = $addon['plugin_basename'];
        $state    = $this->addon_installation_state( $basename );
        ?>
        <article class="se-booking-card se-booking-addon-card">
            <?php if ( '' !== $addon['icon_url'] ) : ?>
                <div class="se-booking-addon-icon-wrap"><img class="se-booking-addon-icon" src="<?php echo esc_url( $addon['icon_url'] ); ?>" alt=""></div>
            <?php endif; ?>
            <div class="se-booking-addon-main">
                <h2><?php echo esc_html( $addon['title'] ); ?></h2>
                <?php if ( '' !== $addon['description'] ) : ?><p class="se-booking-addon-description"><?php echo esc_html( $addon['description'] ); ?></p><?php endif; ?>
            </div>
            <?php if ( ! empty( $addon['features'] ) ) : ?>
                <section class="se-booking-addon-features" aria-labelledby="se-booking-addon-features-<?php echo esc_attr( $addon['identifier'] ); ?>">
                    <h3 id="se-booking-addon-features-<?php echo esc_attr( $addon['identifier'] ); ?>"><?php esc_html_e( 'Key Features', 'se-booking' ); ?></h3>
                    <ul>
                        <?php foreach ( $addon['features'] as $feature ) : ?><li><span class="se-booking-addon-feature-icon" aria-hidden="true">✓</span><span><?php echo esc_html( $feature ); ?></span></li><?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
            <div class="se-booking-addon-actions">
                <?php if ( ! $state['installed'] ) : ?>
                    <?php if ( '' !== $addon['details_url'] ) : ?><a class="button" href="<?php echo esc_url( $addon['details_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View Details', 'se-booking' ); ?></a><?php endif; ?>
                    <?php if ( '' !== $addon['purchase_url'] ) : ?><a class="button button-primary" href="<?php echo esc_url( $addon['purchase_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Purchase Add-on', 'se-booking' ); ?></a><?php endif; ?>
                <?php elseif ( ! $state['active'] ) : ?>
                    <?php if ( current_user_can( 'activate_plugins' ) ) : ?><a class="button button-primary" href="<?php echo esc_url( $this->addon_activation_url( $basename ) ); ?>"><?php esc_html_e( 'Activate', 'se-booking' ); ?></a><?php else : ?><span class="description"><?php esc_html_e( 'You do not have permission to activate plugins.', 'se-booking' ); ?></span><?php endif; ?>
                <?php else : ?>
                    <?php $configure_url = $this->addon_integration_url( $integration, 'configure_url_callback', $addon ); ?>
                    <?php if ( '' !== $configure_url ) : ?><a class="button button-primary" href="<?php echo esc_url( $configure_url ); ?>"><?php esc_html_e( 'Configure', 'se-booking' ); ?></a><?php endif; ?>
                <?php endif; ?>
            </div>
        </article>
        <?php
    }

    /** @return array<string,array<string,mixed>> */
    private function addon_integrations() {
        $registered = apply_filters( 'se_booking_pro_addon_integrations', array() );
        $integrations = array();
        foreach ( is_array( $registered ) ? $registered : array() as $key => $descriptor ) {
            if ( ! is_array( $descriptor ) ) {
                continue;
            }
            $identifier = sanitize_title( (string) ( $descriptor['identifier'] ?? $key ) );
            if ( '' !== $identifier ) {
                $integrations[ $identifier ] = $descriptor;
            }
        }
        return $integrations;
    }

    private function addon_integration_url( array $integration, $key, array $addon ) {
        $value = $integration[ $key ] ?? '';
        try {
            if ( is_callable( $value ) ) {
                $value = call_user_func( $value, $addon );
            }
        } catch ( \Throwable $exception ) {
            return '';
        }
        return esc_url_raw( is_scalar( $value ) ? (string) $value : '' );
    }

    private function addon_installation_state( $basename ) {
        if ( '' === $basename ) {
            return array( 'installed' => false, 'active' => false );
        }
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $plugins  = function_exists( 'get_plugins' ) ? get_plugins() : array();
        $installed = isset( $plugins[ $basename ] );
        return array(
            'installed' => $installed,
            'active'    => $installed && function_exists( 'is_plugin_active' ) && is_plugin_active( $basename ),
        );
    }

    private function addon_activation_url( $basename ) {
        return wp_nonce_url(
            add_query_arg( array( 'action' => 'activate', 'plugin' => $basename ), admin_url( 'plugins.php' ) ),
            'activate-plugin_' . $basename
        );
    }

    private function sanitize_plugin_basename( $basename ) {
        $basename = trim( sanitize_text_field( (string) $basename ) );
        if ( '' === $basename || false !== strpos( $basename, '..' ) || 0 === strpos( $basename, '/' ) || false !== strpos( $basename, '\\' ) ) {
            return '';
        }
        return $basename;
    }

    /** @return array<int,array<string,mixed>> */
    private function admin_menu_items() {
        $items = apply_filters( 'se_booking_pro_admin_menu_items', array() );
        $safe  = array();
        foreach ( is_array( $items ) ? $items : array() as $item ) {
            if ( ! is_array( $item ) || 'se-booking-pro-dashboard' !== (string) ( $item['parent_slug'] ?? 'se-booking-pro-dashboard' ) || ! is_callable( $item['callback'] ?? null ) ) { continue; }
            $slug = sanitize_key( (string) ( $item['menu_slug'] ?? '' ) );
            $capability = sanitize_key( (string) ( $item['capability'] ?? '' ) );
            if ( '' === $slug || '' === $capability ) { continue; }
            $safe[] = array(
                'page_title' => sanitize_text_field( (string) ( $item['page_title'] ?? $slug ) ),
                'menu_title' => sanitize_text_field( (string) ( $item['menu_title'] ?? $item['page_title'] ?? $slug ) ),
                'capability' => $capability,
                'menu_slug'  => $slug,
                'callback'   => $item['callback'],
                'position'   => isset( $item['position'] ) && is_numeric( $item['position'] ) ? max( 0, (int) $item['position'] ) : null,
            );
        }
        // Insert positioned items in ascending order, so each position is the
        // item's final index in the submenu; items without one go last, in order.
        $keys = array_keys( $safe );
        usort(
            $keys,
            static function ( $a, $b ) use ( $safe ) {
                $pa = null === $safe[ $a ]['position'] ? PHP_INT_MAX : $safe[ $a ]['position'];
                $pb = null === $safe[ $b ]['position'] ? PHP_INT_MAX : $safe[ $b ]['position'];
                return $pa === $pb ? $a - $b : ( $pa < $pb ? -1 : 1 );
            }
        );
        $sorted = array();
        foreach ( $keys as $key ) {
            $sorted[] = $safe[ $key ];
        }
        return $sorted;
    }

    /** @return array<int,array<string,string>> */
    private function admin_shortcode_cards() {
        /**
         * Extra cards for the Settings screen's shortcode reference.
         *
         * @param array<int,array<string,string>> $cards Cards with title, shortcode and description.
         */
        $cards = apply_filters( 'se_booking_pro_admin_shortcode_cards', array() );
        $safe  = array();
        foreach ( is_array( $cards ) ? $cards : array() as $card ) {
            if ( ! is_array( $card ) || '' === trim( (string) ( $card['shortcode'] ?? '' ) ) ) { continue; }
            $safe[] = array(
                'title'       => sanitize_text_field( (string) ( $card['title'] ?? '' ) ),
                'shortcode'   => sanitize_text_field( (string) $card['shortcode'] ),
                'description' => sanitize_text_field( (string) ( $card['description'] ?? '' ) ),
            );
        }
        return $safe;
    }

    /** @return array<int,array<string,mixed>> */
    private function admin_settings_sections( $screen ) {
        $screen = sanitize_key( (string) $screen );
        $sections = apply_filters( 'se_booking_pro_admin_settings_sections', array(), $screen, $this->settings );
        $safe = array();
        foreach ( is_array( $sections ) ? $sections : array() as $section ) {
            if ( ! is_array( $section ) || ! is_callable( $section['callback'] ?? null ) ) { continue; }
            $id = sanitize_key( (string) ( $section['id'] ?? '' ) );
            if ( '' === $id ) { continue; }
            $safe[] = array(
                'id'                => $id,
                'title'             => sanitize_text_field( (string) ( $section['title'] ?? $id ) ),
                'callback'          => $section['callback'],
                'register_callback' => isset( $section['register_callback'] ) && is_callable( $section['register_callback'] ) ? $section['register_callback'] : null,
            );
        }
        return $safe;
    }

    /** @return void */
    private function render_admin_settings_sections( $screen ) {
        foreach ( $this->admin_settings_sections( $screen ) as $section ) {
            echo '<section class="se-booking-panel se-booking-addon-settings" data-section="' . esc_attr( $section['id'] ) . '">';
            echo '<h2>' . esc_html( $section['title'] ) . '</h2>';
            call_user_func( $section['callback'], $this->settings, sanitize_key( (string) $screen ) );
            echo '</section>';
        }
    }

    /** @return string */
    private function admin_financial_rows_html( $booking_id, $surface ) {
        $snapshot = $this->booking_data->get_booking_snapshot( (int) $booking_id );
        if ( ! is_array( $snapshot ) ) { return ''; }
        $financial = isset( $snapshot['financial_snapshot'] ) && is_array( $snapshot['financial_snapshot'] ) ? $snapshot['financial_snapshot'] : null;
        if ( ! is_array( $financial ) ) { return ''; }
        $currency = (string) ( $financial['currency'] ?? $snapshot['legacy_financial']['currency'] ?? '' );
        $rows = array();
        foreach ( (array) ( $financial['lines'] ?? array() ) as $line ) {
            if ( is_array( $line ) && isset( $line['label'], $line['amount'] ) ) {
                $rows[] = array( 'label' => (string) $line['label'], 'value' => (string) $line['amount'] . ' ' . $currency );
            }
        }
        $rows[] = array( 'label' => __( 'Grand Total', 'se-booking' ), 'value' => (string) ( $financial['amounts']['grand_total'] ?? '' ) . ' ' . $currency );
        $rows = apply_filters( 'se_booking_pro_admin_booking_financial_rows', $rows, $snapshot, sanitize_key( (string) $surface ) );
        $html = '';
        foreach ( is_array( $rows ) ? $rows : array() as $row ) {
            if ( ! is_array( $row ) || ! isset( $row['label'], $row['value'] ) ) { continue; }
            $html .= '<strong>' . esc_html( sanitize_text_field( (string) $row['label'] ) ) . ':</strong> ' . esc_html( sanitize_text_field( (string) $row['value'] ) ) . '<br>';
        }
        return $html;
    }

    /**
     * Redirect to an SE Booking admin page with a `se_booking_notice` message, then exit.
     *
     * @param string               $page   Page slug.
     * @param string               $notice Notice key (see se_booking_pro_admin_notice_messages).
     * @param string               $type   success|warning|error|info.
     * @param array<string,mixed>  $extra  Extra query args.
     * @return void
     */
    public function redirect_with_notice( $page, $notice, $type = 'success', $extra = array() ) {
        $args = array_merge( array( 'page' => $page, 'se_booking_notice' => $notice, 'se_booking_notice_type' => $type ), $extra );
        wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
        exit;
    }

    /**
     * Print the notice named by the `se_booking_notice` query arg, if any.
     *
     * @return void
     */
    public function render_notice() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: picks which whitelisted notice to display after a redirect, no state change.
        $key = isset( $_GET['se_booking_notice'] ) ? sanitize_key( (string) wp_unslash( $_GET['se_booking_notice'] ) ) : '';
        if ( '' === $key ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: notice style, whitelisted below, no state change.
        $type = isset( $_GET['se_booking_notice_type'] ) ? sanitize_key( (string) wp_unslash( $_GET['se_booking_notice_type'] ) ) : 'success';
        if ( ! in_array( $type, array( 'success', 'warning', 'error', 'info' ), true ) ) {
            $type = 'success';
        }
        $messages = array(
            'service_saved'               => __( 'Service saved successfully.', 'se-booking' ),
            'service_deleted'             => __( 'Service deleted successfully.', 'se-booking' ),
            'service_invalid'             => __( 'Invalid service input.', 'se-booking' ),
            'service_slug_exists'         => __( 'Service slug already exists.', 'se-booking' ),
            'service_hours_invalid'       => __( 'Service hours are invalid.', 'se-booking' ),
            'service_delete_has_bookings' => __( 'Cannot delete service with existing bookings.', 'se-booking' ),
            'booking_cancelled'           => __( 'Booking cancelled successfully.', 'se-booking' ),
            'booking_cancel_failed'       => __( 'Unable to cancel booking.', 'se-booking' ),
            'email_sender_saved'          => __( 'Email sender settings saved.', 'se-booking' ),
            'email_sender_invalid'       => __( 'Email sender settings were not saved. Enter valid non-empty names and email addresses without header characters.', 'se-booking' ),
            'staff_saved'                 => __( 'Staff member saved successfully.', 'se-booking' ),
            'staff_deleted'               => __( 'Staff member deleted successfully.', 'se-booking' ),
            'staff_invalid'               => __( 'Staff input is invalid.', 'se-booking' ),
            'staff_email_exists'          => __( 'A staff member with this email already exists.', 'se-booking' ),
            'staff_save_failed'           => __( 'Unable to save staff member.', 'se-booking' ),
            'staff_delete_failed'         => __( 'Unable to delete staff member.', 'se-booking' ),
            'staff_delete_has_bookings'   => __( 'Cannot delete staff member with existing bookings.', 'se-booking' ),
            'staff_availability_invalid'  => __( 'Availability JSON is invalid.', 'se-booking' ), 
            'location_saved'              => __( 'Location saved successfully.', 'se-booking' ),
            'location_invalid'            => __( 'Location input is invalid.', 'se-booking' ),
            'location_save_failed'        => __( 'Unable to save location.', 'se-booking' ),
            'location_deleted'            => __( 'Location deleted successfully.', 'se-booking' ),
            'location_delete_failed'      => __( 'Unable to delete location.', 'se-booking' ),
            'location_delete_has_bookings' => __( 'Cannot delete a location with existing bookings.', 'se-booking' ),
            'location_delete_has_services' => __( 'Cannot delete a location while services are assigned to it.', 'se-booking' ),
            'service_location_invalid'    => __( 'Select a valid location for the service. Add one under Locations first.', 'se-booking' ),
        );
        /**
         * Notice messages shown on SE Booking admin screens, keyed by the
         * `se_booking_notice` query arg. Extensions add messages for their own notices.
         *
         * @param array<string,string> $messages Messages.
         */
        $messages = apply_filters( 'se_booking_pro_admin_notice_messages', $messages );
        $message  = is_array( $messages ) && isset( $messages[ $key ] ) ? (string) $messages[ $key ] : __( 'Action completed.', 'se-booking' );
        ?><div class="notice notice-<?php echo esc_attr( $type ); ?> is-dismissible"><p><?php echo esc_html( $message ); ?></p></div><?php
    }

    /**
     * Stop with "Insufficient permissions" unless the current user has $cap.
     *
     * @param string $cap Capability.
     * @return void
     */
    public function assert_capability( $cap ) {
        if ( ! current_user_can( $cap ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'se-booking' ) );
        }
    }		public function handle_mark_checkout() {		$this->assert_capability( 'manage_se_booking_bookings' );		$booking_id = isset( $_GET['booking_id'] ) ? absint( wp_unslash( $_GET['booking_id'] ) ) : 0;		check_admin_referer( 'se_booking_pro_mark_checkout_' . $booking_id );		$result = $this->bookings->transition_lifecycle( $booking_id, 'completed' );		$status = is_wp_error( $result ) ? 'error' : 'success';		$code   = is_wp_error( $result ) ? 'booking_checkout_failed' : 'booking_checked_out';		$this->redirect_with_notice( 'se-booking-pro-bookings', $code, $status );	}
}
