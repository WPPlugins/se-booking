<?php
/**
 * Location step of the booking form. When a site has more than one location,
 * customers pick the location first and then see only its services.
 * With a single location the step is left out and the form starts at Service.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Frontend;

use SEBookingPro\Infrastructure\Repositories\WpdbLocationRepository;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class LocationStep {
    /** Booking form step / panel number of the location step (before Service, 2). */
    const WIZARD_STEP = 1;

    /** @var WpdbLocationRepository */
    private $locations;

    /** @var bool|null */
    private $enabled = null;

    public function __construct() {
        $this->locations = new WpdbLocationRepository();

        add_filter( 'se_booking_pro_frontend_bootstrap', array( $this, 'frontend_bootstrap' ) );
        add_action( 'se_booking_pro_frontend_booking_form_step_labels', array( $this, 'render_step_label' ) );
        add_action( 'se_booking_pro_frontend_booking_form_before_service', array( $this, 'render_step_panel' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 20 );
    }

    /**
     * Whether the booking form asks for a location (more than one location exists).
     *
     * @return bool
     */
    private function enabled() {
        if ( null === $this->enabled ) {
            $this->enabled = count( (array) $this->locations->listAll() ) > 1;
        }
        return $this->enabled;
    }

    /**
     * Location step strings, under bootstrap extensions.locations.
     *
     * @param array<string,mixed> $data Frontend bootstrap data.
     * @return array<string,mixed>
     */
    public function frontend_bootstrap( $data ) {
        $data = is_array( $data ) ? $data : array();
        if ( ! $this->enabled() ) {
            return $data;
        }
        $data['extensions']              = isset( $data['extensions'] ) && is_array( $data['extensions'] ) ? $data['extensions'] : array();
        $data['extensions']['locations'] = array(
            'strings' => array(
                'locationRequired' => __( 'Please select a location to continue.', 'se-booking' ),
                'noLocations'      => __( 'No locations configured yet.', 'se-booking' ),
                'noServices'       => __( 'No services match the selected location.', 'se-booking' ),
            ),
        );
        return $data;
    }

    /**
     * Step indicator entry for the location step.
     *
     * @return void
     */
    public function render_step_label() {
        if ( ! $this->enabled() ) {
            return;
        }
        printf(
            '<span class="se-booking-step is-current" data-step="%1$d" data-label="%2$s">%3$s</span>' . "\n",
            (int) self::WIZARD_STEP,
            esc_attr__( 'Location', 'se-booking' ),
            esc_html__( 'Location', 'se-booking' )
        );
    }

    /**
     * Location step panel; assets/js/location-step.js renders the cards.
     *
     * @return void
     */
    public function render_step_panel() {
        if ( ! $this->enabled() ) {
            return;
        }
        ?>
            <section class="se-booking-stage" data-panel="<?php echo esc_attr( (string) self::WIZARD_STEP ); ?>" hidden>
                <div class="se-booking-panel-head">
                    <h3><?php esc_html_e( 'Select Location', 'se-booking' ); ?></h3>
                    <p><?php esc_html_e( 'Choose the branch or venue where the booking should take place.', 'se-booking' ); ?></p>
                </div>
                <div id="se_booking_locations" class="se-booking-card-grid"></div>
                <div class="se-booking-nav">
                    <button type="button" class="se-booking-btn se-booking-btn-primary" id="se_booking_to_services"><?php esc_html_e( 'Continue to Services', 'se-booking' ); ?></button>
                </div>
            </section>
        <?php
    }

    /**
     * Location step script and card styles on pages that show the booking form.
     *
     * @return void
     */
    public function enqueue_assets() {
        if ( ! wp_script_is( 'se-booking-pro-frontend', 'enqueued' ) || ! $this->enabled() ) {
            return;
        }
        wp_enqueue_style(
            'se-booking-location-step',
            SE_BOOKING_PRO_URL . 'assets/css/location-step.css',
            array( 'se-booking-pro-frontend' ),
            SE_BOOKING_PRO_VERSION
        );
        wp_enqueue_script(
            'se-booking-location-step',
            SE_BOOKING_PRO_URL . 'assets/js/location-step.js',
            array( 'se-booking-pro-frontend' ),
            SE_BOOKING_PRO_VERSION,
            true
        );
    }
}
