<?php
/**
 * Locations screen: add, edit and delete the places where bookings take place.
 * Each service belongs to one location; when a site has more than one, the
 * booking form starts with a location step (see Frontend\LocationStep).
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Admin;

use SEBookingPro\Domain\Services\SettingsService;
use SEBookingPro\Infrastructure\Repositories\WpdbBookingRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbLocationRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbServiceRepository;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class LocationsPage {
    const PAGE_SLUG = 'se-booking-pro-locations';

    /** @var AdminApp */
    private $admin;

    /** @var SettingsService */
    private $settings;

    /** @var WpdbLocationRepository */
    private $locations;

    /** @var WpdbBookingRepository */
    private $booking_repository;

    /** @var WpdbServiceRepository */
    private $service_repository;

    /**
     * @param AdminApp        $admin    Admin app (notices, capability checks).
     * @param SettingsService $settings Settings (table names).
     */
    public function __construct( AdminApp $admin, SettingsService $settings ) {
        $this->admin              = $admin;
        $this->settings           = $settings;
        $this->locations          = new WpdbLocationRepository();
        $this->booking_repository = new WpdbBookingRepository();
        $this->service_repository = new WpdbServiceRepository();

        add_action( 'admin_post_se_booking_pro_save_location', array( $this, 'handle_save_location' ) );
        add_action( 'admin_post_se_booking_pro_delete_location', array( $this, 'handle_delete_location' ) );
    }

    /**
     * All locations, oldest first.
     *
     * @return array<int,array<string,mixed>>
     */
    public function all() {
        return (array) $this->locations->listAll();
    }

    /**
     * One location by ID.
     *
     * @param int $location_id Location ID.
     * @return array<string,mixed>|null
     */
    public function find( $location_id ) {
        $row = $this->locations->findById( (int) $location_id );
        return is_array( $row ) ? $row : null;
    }

    /**
     * Location picker for the service form.
     *
     * @param array<string,mixed> $service Service being edited (empty when adding).
     * @return void
     */
    public function render_service_location_field( array $service ) {
        $rows     = $this->all();
        $selected = (int) ( $service['location_id'] ?? 0 );
        if ( $selected <= 0 && ! empty( $rows ) ) {
            $selected = (int) ( $rows[0]['id'] ?? 0 );
        }
        ?>
                        <p>
                            <label for="se-booking-service-location"><?php esc_html_e( 'Location', 'se-booking' ); ?></label><br />
                            <select id="se-booking-service-location" name="location_id" required>
                                <?php if ( empty( $rows ) ) : ?>
                                    <option value=""><?php esc_html_e( 'Add a location first', 'se-booking' ); ?></option>
                                <?php endif; ?>
                                <?php foreach ( $rows as $location ) : ?>
                                    <option value="<?php echo esc_attr( (string) ( $location['id'] ?? 0 ) ); ?>" <?php selected( $selected, (int) ( $location['id'] ?? 0 ) ); ?>><?php echo esc_html( (string) ( $location['name'] ?? '' ) ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ); ?>"><?php esc_html_e( 'Manage locations', 'se-booking' ); ?></a>
                        </p>
        <?php
    }

    /**
     * Render the Locations screen.
     *
     * @return void
     */
    public function render_page() {
        $this->admin->assert_capability( 'manage_se_booking_bookings' );
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only: selects the row shown in the form and filters the list; capability checked above.
        $location_id = isset( $_GET['location_id'] ) ? absint( wp_unslash( $_GET['location_id'] ) ) : 0;
        $search      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : '';
        // phpcs:enable

        $edit_location = $location_id > 0 ? $this->find( $location_id ) : null;
        if ( ! is_array( $edit_location ) ) {
            $edit_location = array(
                'id'       => 0,
                'name'     => '',
                'address'  => '',
                'city'     => '',
                'country'  => '',
                'timezone' => (string) wp_timezone_string(),
            );
        }
        $edit_timezone = in_array( (string) ( $edit_location['timezone'] ?? '' ), timezone_identifiers_list(), true ) ? (string) $edit_location['timezone'] : 'UTC';

        $rows = $this->all();
        if ( '' !== $search ) {
            $needle = strtolower( $search );
            $rows   = array_values(
                array_filter(
                    $rows,
                    static function ( $row ) use ( $needle ) {
                        $haystack = strtolower( implode( ' ', array( (string) ( $row['name'] ?? '' ), (string) ( $row['address'] ?? '' ), (string) ( $row['city'] ?? '' ), (string) ( $row['country'] ?? '' ), (string) ( $row['timezone'] ?? '' ) ) ) );
                        return false !== strpos( $haystack, $needle );
                    }
                )
            );
        }
        $page_url = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
        ?>
        <div class="wrap se-booking-admin-wrap" id="se-booking-locations-app" data-page="locations">
            <h1><?php esc_html_e( 'Locations', 'se-booking' ); ?></h1>
            <p class="se-booking-subtle-intro"><?php esc_html_e( 'Add each branch or venue where you take bookings. Every service belongs to one location, and availability uses that location\'s timezone. With more than one location, customers choose a location first in the booking form.', 'se-booking' ); ?></p>
            <?php $this->admin->render_notice(); ?>
            <div class="se-booking-grid-2">
                <section class="se-booking-panel">
                    <h2><?php echo ! empty( $edit_location['id'] ) ? esc_html__( 'Edit Location', 'se-booking' ) : esc_html__( 'Add Location', 'se-booking' ); ?></h2>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <?php wp_nonce_field( 'se_booking_pro_save_location' ); ?>
                        <input type="hidden" name="action" value="se_booking_pro_save_location" />
                        <input type="hidden" name="location_id" value="<?php echo esc_attr( (string) ( $edit_location['id'] ?? 0 ) ); ?>" />
                        <p><label><?php esc_html_e( 'Name', 'se-booking' ); ?><br /><input type="text" class="regular-text" name="name" value="<?php echo esc_attr( (string) ( $edit_location['name'] ?? '' ) ); ?>" required /></label></p>
                        <p><label><?php esc_html_e( 'Address', 'se-booking' ); ?><br /><input type="text" class="large-text" name="address" value="<?php echo esc_attr( (string) ( $edit_location['address'] ?? '' ) ); ?>" /></label></p>
                        <p><label><?php esc_html_e( 'City', 'se-booking' ); ?><br /><input type="text" class="regular-text" name="city" value="<?php echo esc_attr( (string) ( $edit_location['city'] ?? '' ) ); ?>" /></label></p>
                        <p><label><?php esc_html_e( 'Country', 'se-booking' ); ?><br /><input type="text" class="regular-text" name="country" value="<?php echo esc_attr( (string) ( $edit_location['country'] ?? '' ) ); ?>" /></label></p>
                        <p>
                            <label><?php esc_html_e( 'Timezone', 'se-booking' ); ?><br />
                                <select name="timezone" class="regular-text">
                                    <?php foreach ( timezone_identifiers_list() as $timezone_id ) : ?>
                                        <option value="<?php echo esc_attr( (string) $timezone_id ); ?>" <?php selected( $edit_timezone, (string) $timezone_id ); ?>><?php echo esc_html( (string) $timezone_id ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        </p>
                        <?php submit_button( ! empty( $edit_location['id'] ) ? __( 'Update Location', 'se-booking' ) : __( 'Save Location', 'se-booking' ) ); ?>
                        <?php if ( ! empty( $edit_location['id'] ) ) : ?>
                            <p><a class="button button-secondary" href="<?php echo esc_url( $page_url ); ?>"><?php esc_html_e( 'Cancel Edit', 'se-booking' ); ?></a></p>
                        <?php endif; ?>
                    </form>
                </section>

                <section class="se-booking-panel">
                    <h2><?php esc_html_e( 'All Locations', 'se-booking' ); ?></h2>
                    <form method="get" class="se-booking-inline-form">
                        <input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>" />
                        <label><?php esc_html_e( 'Search', 'se-booking' ); ?> <input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" /></label>
                        <button type="submit" class="button button-secondary"><?php esc_html_e( 'Filter', 'se-booking' ); ?></button>
                        <a class="button button-link" href="<?php echo esc_url( $page_url ); ?>"><?php esc_html_e( 'Reset', 'se-booking' ); ?></a>
                    </form>
                    <div class="se-booking-table-wrap">
                        <table class="se-booking-table">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e( 'Name', 'se-booking' ); ?></th>
                                    <th><?php esc_html_e( 'Address', 'se-booking' ); ?></th>
                                    <th><?php esc_html_e( 'City', 'se-booking' ); ?></th>
                                    <th><?php esc_html_e( 'Country', 'se-booking' ); ?></th>
                                    <th><?php esc_html_e( 'Timezone', 'se-booking' ); ?></th>
                                </tr>
                            </thead>
                            <tbody id="se-booking-locations-body">
                                <?php if ( empty( $rows ) ) : ?>
                                    <tr><td colspan="5"><?php esc_html_e( 'No locations found.', 'se-booking' ); ?></td></tr>
                                <?php else : ?>
                                    <?php foreach ( $rows as $row ) : ?>
                                        <?php
                                        $row_id     = (int) ( $row['id'] ?? 0 );
                                        $edit_url   = add_query_arg( array( 'location_id' => $row_id ), $page_url );
                                        $delete_url = wp_nonce_url(
                                            add_query_arg(
                                                array(
                                                    'action'      => 'se_booking_pro_delete_location',
                                                    'location_id' => $row_id,
                                                ),
                                                admin_url( 'admin-post.php' )
                                            ),
                                            'se_booking_pro_delete_location_' . $row_id
                                        );
                                        ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo esc_html( (string) ( $row['name'] ?? '' ) ); ?></strong>
                                                <div class="row-actions">
                                                    <span><a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'se-booking' ); ?></a> | </span>
                                                    <span><a href="<?php echo esc_url( $delete_url ); ?>" data-se-booking-confirm="<?php echo esc_attr__( 'Delete this location?', 'se-booking' ); ?>"><?php esc_html_e( 'Delete', 'se-booking' ); ?></a></span>
                                                </div>
                                            </td>
                                            <td><?php echo esc_html( (string) ( $row['address'] ?? '' ) ); ?></td>
                                            <td><?php echo esc_html( (string) ( $row['city'] ?? '' ) ); ?></td>
                                            <td><?php echo esc_html( (string) ( $row['country'] ?? '' ) ); ?></td>
                                            <td><?php echo esc_html( (string) ( $row['timezone'] ?? '' ) ); ?></td>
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

    /**
     * Save (add or update) a location. Services at the location follow its timezone.
     *
     * @return void
     */
    public function handle_save_location() {
        $this->admin->assert_capability( 'manage_se_booking_bookings' );
        check_admin_referer( 'se_booking_pro_save_location' );

        global $wpdb;

        $tables      = $this->settings->tables();
        $location_id = isset( $_POST['location_id'] ) ? absint( wp_unslash( $_POST['location_id'] ) ) : 0;
        $name        = sanitize_text_field( wp_unslash( (string) ( $_POST['name'] ?? '' ) ) );
        $address     = sanitize_text_field( wp_unslash( (string) ( $_POST['address'] ?? '' ) ) );
        $city        = sanitize_text_field( wp_unslash( (string) ( $_POST['city'] ?? '' ) ) );
        $country     = sanitize_text_field( wp_unslash( (string) ( $_POST['country'] ?? '' ) ) );
        $timezone    = sanitize_text_field( wp_unslash( (string) ( $_POST['timezone'] ?? 'UTC' ) ) );

        if ( '' === $name ) {
            $this->admin->redirect_with_notice( self::PAGE_SLUG, 'location_invalid', 'error', array( 'location_id' => $location_id ) );
        }
        if ( ! in_array( $timezone, timezone_identifiers_list(), true ) ) {
            $timezone = 'UTC';
        }

        $now  = gmdate( 'Y-m-d H:i:s' );
        $data = array(
            'name'           => $name,
            'address'        => $address,
            'city'           => $city,
            'country'        => $country,
            'timezone'       => $timezone,
            'updated_at_utc' => $now,
        );

        if ( $location_id > 0 ) {
            if ( ! is_array( $this->find( $location_id ) ) || ! $this->locations->update( $location_id, $data, array( '%s', '%s', '%s', '%s', '%s', '%s' ), array( '%d' ) ) ) {
                $this->admin->redirect_with_notice( self::PAGE_SLUG, 'location_save_failed', 'error', array( 'location_id' => $location_id ) );
            }
        } else {
            $data['created_at_utc'] = $now;
            $location_id            = (int) $this->locations->create( $data, array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' ) );
            if ( $location_id <= 0 ) {
                $this->admin->redirect_with_notice( self::PAGE_SLUG, 'location_save_failed', 'error' );
            }
        }

        // Services follow their location's timezone.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own custom tables (no WordPress API); admin screens must show current data.
        $wpdb->query(
            $wpdb->prepare(
                'UPDATE %i SET timezone = %s, updated_at_utc = %s WHERE location_id = %d',
                $tables['services'],
                $timezone,
                $now,
                $location_id
            )
        );

        $this->admin->redirect_with_notice( self::PAGE_SLUG, 'location_saved', 'success' );
    }

    /**
     * Delete a location that has no services and no bookings.
     *
     * @return void
     */
    public function handle_delete_location() {
        $this->admin->assert_capability( 'manage_se_booking_bookings' );
        $location_id = isset( $_GET['location_id'] ) ? absint( wp_unslash( $_GET['location_id'] ) ) : 0;
        check_admin_referer( 'se_booking_pro_delete_location_' . $location_id );

        if ( $location_id <= 0 ) {
            $this->admin->redirect_with_notice( self::PAGE_SLUG, 'location_invalid', 'error' );
        }
        if ( $this->booking_repository->count_by_location( $location_id ) > 0 ) {
            $this->admin->redirect_with_notice( self::PAGE_SLUG, 'location_delete_has_bookings', 'error', array( 'location_id' => $location_id ) );
        }
        if ( $this->service_repository->count_by_location( $location_id ) > 0 ) {
            $this->admin->redirect_with_notice( self::PAGE_SLUG, 'location_delete_has_services', 'error', array( 'location_id' => $location_id ) );
        }

        $ok = $this->locations->delete( $location_id );
        $this->admin->redirect_with_notice( self::PAGE_SLUG, $ok ? 'location_deleted' : 'location_delete_failed', $ok ? 'success' : 'error' );
    }
}
