<?php
/**
 * Uninstall callback.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Core;


if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Uninstaller {
    /**
     * Run uninstall cleanup.
     *
     * @return void
     */
    public static function run() {

        delete_option( \SEBookingPro\Domain\Services\SettingsService::EMAIL_SENDER_OPTION );

        $settings = get_option( 'se_booking_pro_settings_general', array() );
        $delete   = is_array( $settings ) && ! empty( $settings['delete_data_on_uninstall'] );

        if ( ! $delete ) {
            return;
        }

        global $wpdb;

        $tables = array(
            $wpdb->prefix . 'se_booking_services',
            $wpdb->prefix . 'se_booking_service_resources',
            $wpdb->prefix . 'se_booking_service_hours',
            $wpdb->prefix . 'se_booking_service_closures',
            $wpdb->prefix . 'se_booking_special_pricing',
            $wpdb->prefix . 'se_booking_bookings',
            $wpdb->prefix . 'se_booking_guests',
            $wpdb->prefix . 'se_booking_payment_events',
            $wpdb->prefix . 'se_booking_email_templates',
            $wpdb->prefix . 'se_booking_staff',
            $wpdb->prefix . 'se_booking_locations',
            $wpdb->prefix . 'se_booking_customers',
        );

        foreach ( $tables as $table ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall drops the plugin's own custom tables (only when "delete data on uninstall" is enabled).
            $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
        }
		
		$option_name = 'se_booking_pro_scanner_page_id';
		$page_id     = (int) get_option( $option_name, 0 );

		if ( $page_id > 0 ) {
			$post = get_post( $page_id );

			if ( $post instanceof \WP_Post ) {
				$is_generated = (int) get_post_meta( $page_id, '_se_booking_pro_generated_page', true );

				if (
					$is_generated === 1 &&
					$post->post_type === 'page' &&
					$post->post_name === 'se-booking-scan'
				) {
					wp_delete_post( $page_id, true );
				}
			}
		}
		
		delete_option( $option_name );
		
		$option_name2 = 'se_booking_pro_reschedule_page_id';
		$page_id2     = (int) get_option( $option_name2, 0 );

		if ( $page_id2 > 0 ) {
			$post2 = get_post( $page_id2 );

			if ( $post2 instanceof \WP_Post ) {
				$is_generated2 = (int) get_post_meta( $page_id2, '_se_booking_pro_generated_page', true );

				if (
					$is_generated2 === 1 &&
					$post2->post_type === 'page' &&
					$post2->post_name === 'se-booking-reschedule'
				) {
					wp_delete_post( $page_id2, true );
				}
			}
		}
 
		delete_option( $option_name2 );

        delete_option( 'se_booking_pro_settings_general' );
        delete_option( 'se_booking_pro_settings_branding' );
        delete_option( 'se_booking_pro_settings_paypal' );
        delete_option( 'se_booking_pro_settings_db_version' );
        delete_option( 'se_booking_pro_schema_migration_version' );
    }
}
