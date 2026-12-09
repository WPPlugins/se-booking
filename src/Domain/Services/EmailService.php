<?php
/**
 * Booking email sending service.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Domain\Services;

use SEBookingPro\Domain\Repositories\LocationRepositoryInterface;
use SEBookingPro\Domain\Repositories\ServiceRepositoryInterface;
use SEBookingPro\Domain\Repositories\ServiceResourceRepositoryInterface;
use SEBookingPro\Domain\Repositories\StaffRepositoryInterface;
use SEBookingPro\Infrastructure\Repositories\WpdbLocationRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbServiceRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbServiceResourceRepository;
use SEBookingPro\Infrastructure\Repositories\WpdbStaffRepository;
use SEBookingPro\Extensions\BookingDataService;
use SEBookingPro\Support\TimezoneDisplay;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EmailService {
    /**
     * Settings service.
     *
     * @var SettingsService
     */
    private $settings;

    /**
     * Service repository.
     *
     * @var ServiceRepositoryInterface
     */
    private $services;

    /**
     * Resource repository.
     *
     * @var ServiceResourceRepositoryInterface
     */
    private $resources;

    /**
     * Location repository.
     *
     * @var LocationRepositoryInterface
     */
    private $locations;

    /**
     * Staff repository.
     *
     * @var StaffRepositoryInterface
     */
    private $staff;

    /** @var BookingDataService */
    private $booking_data;

    /**
     * Constructor.
     *
     * @param SettingsService                         $settings Settings service.
     * @param ServiceRepositoryInterface|null         $services Service repository.
     * @param ServiceResourceRepositoryInterface|null $resources Resource repository.
     * @param LocationRepositoryInterface|null        $locations Location repository.
     * @param StaffRepositoryInterface|null           $staff Staff repository.
     */
    public function __construct(
        SettingsService $settings,
        ServiceRepositoryInterface $services = null,
        ServiceResourceRepositoryInterface $resources = null,
        LocationRepositoryInterface $locations = null,
        StaffRepositoryInterface $staff = null,
        BookingDataService $booking_data = null
    ) {
        $this->settings  = $settings;
        $this->services  = $services ?: new WpdbServiceRepository();
        $this->resources = $resources ?: new WpdbServiceResourceRepository();
        $this->locations = $locations ?: new WpdbLocationRepository();
        $this->staff     = $staff ?: new WpdbStaffRepository();
        $this->booking_data = $booking_data ?: new BookingDataService();
    }

    /**
     * Built-in email content, used unless an extension supplies a template
     * through `se_booking_pro_email_template`.
     *
     * @return array<string,array<string,string>>
     */
    private function built_in_templates() {
        return array(
            'booking_confirmed'          => array(
                'subject' => 'Booking #{{booking_number}} Confirmed',
                'body'    => '<h2>Booking Confirmed</h2><p>Hello {{customer_name}},</p><p>Your booking <strong>#{{booking_number}}</strong> is confirmed.</p><p>{{booking_summary}}</p><p>Total: {{amount}}</p><p>Map: <a href="{{map_link}}">{{map_link}}</a></p>',
            ),
            'booking_cancelled'          => array(
                'subject' => 'Booking #{{booking_number}} Cancelled',
                'body'    => '<h2>Booking Cancelled</h2><p>Hello {{customer_name}},</p><p>Your booking #{{booking_number}} has been cancelled.</p><p>{{booking_summary}}</p>',
            ),
            'admin_new_booking'          => array(
                'subject' => 'New Confirmed Booking #{{booking_number}}',
                'body'    => '<h2>New Confirmed Booking</h2><p>{{booking_summary}}</p><p>Customer: {{customer_name}} ({{customer_email}})</p><p>Total: {{amount}}</p>',
            ),
            'staff_booking_notification' => array(
                'subject' => 'Staff Alert: Booking #{{booking_number}}',
                'body'    => '<h2>Assigned Booking</h2><p>You have a new booking assignment.</p><p>{{booking_summary}}</p><p>Customer: {{customer_name}} ({{customer_email}})</p><p>Map: <a href="{{map_link}}">{{map_link}}</a></p>',
            ),
        );
    }

    /**
     * Resolve the subject and body of one email: an extension template when
     * one is supplied, otherwise the built-in content.
     *
     * @param string              $key     Email key.
     * @param array<string,mixed> $booking Booking.
     * @return array<string,mixed>|null `subject`, `body`, `enabled`; null when there is nothing to send.
     */
    private function resolve_template( $key, array $booking ) {
        /**
         * Supply the content of a booking email. Return null to use the
         * built-in content, or an array with `subject`, `body` (HTML with
         * `{{tags}}`) and optional `enabled` (false suppresses the email).
         *
         * @param array<string,mixed>|null $template Template, null by default.
         * @param string                   $key      Email key, e.g. booking_confirmed.
         * @param array<string,mixed>      $booking  Booking.
         */
        $template = apply_filters( 'se_booking_pro_email_template', null, $key, $booking );
        if ( is_array( $template ) ) {
            return array(
                'subject' => (string) ( $template['subject'] ?? '' ),
                'body'    => (string) ( $template['body'] ?? '' ),
                'enabled' => ! array_key_exists( 'enabled', $template ) || ! empty( $template['enabled'] ),
            );
        }

        $built_in = $this->built_in_templates();
        if ( ! isset( $built_in[ $key ] ) ) {
            return null;
        }

        return array(
            'subject' => $built_in[ $key ]['subject'],
            'body'    => $built_in[ $key ]['body'],
            'enabled' => true,
        );
    }

    /**
     * Render and send one booking email, then notify channel integrations.
     *
     * The content comes from `se_booking_pro_email_template` or the built-in
     * content; a key with neither, or a disabled template, sends nothing.
     *
     * @param string                   $key             Email key, e.g. booking_confirmed.
     * @param array<string,mixed>      $booking         Booking.
     * @param string                   $recipient       Recipient email address.
     * @param string                   $channel_event   Channel notification event; empty for none.
     * @param array<string,mixed>|null $channel_context Channel context after `mail_sent`; null for `map_link`.
     * @return bool Whether the email was sent.
     */
    public function send_booking_email( $key, array $booking, $recipient, $channel_event = '', $channel_context = null ) {
        $key = sanitize_key( (string) $key );
        $tpl = $this->resolve_template( $key, $booking );
        if ( null === $tpl || ! $tpl['enabled'] ) {
            return false;
        }

        $map_link   = $this->map_link_from_booking( $booking );
        $extra_tags = $this->extension_tag_values( $booking, $key );
        $subject    = $this->replace_tags( $tpl['subject'], $booking, $map_link, $extra_tags );
        $body       = $this->replace_tags( $tpl['body'], $booking, $map_link, $extra_tags );
        $body       = $this->append_booking_blocks( $body, $booking, $key );

        $sent = wp_mail(
            sanitize_email( (string) $recipient ),
            $subject,
            $body,
            $this->email_headers( $key )
        );

        if ( '' !== (string) $channel_event ) {
            $this->dispatch_channel_hooks(
                (string) $channel_event,
                $booking,
                array_merge(
                    array( 'mail_sent' => ! empty( $sent ) ),
                    is_array( $channel_context ) ? $channel_context : array( 'map_link' => $map_link )
                )
            );
        }

        return ! empty( $sent );
    }

    /**
     * Send booking confirmation email.
     *
     * @param array<string,mixed> $booking Booking.
     * @return bool
     */
    public function send_booking_confirmation( array $booking ) {
        return $this->send_booking_email( 'booking_confirmed', $booking, (string) ( $booking['customer_email'] ?? '' ), 'booking_confirmed' );
    }

    /**
     * Send cancellation email.
     *
     * @param array<string,mixed> $booking Booking.
     * @return bool
     */
    public function send_booking_cancellation( array $booking ) {
        return $this->send_booking_email( 'booking_cancelled', $booking, (string) ( $booking['customer_email'] ?? '' ), 'booking_cancelled' );
    }

    /**
     * Send admin notification.
     *
     * @param array<string,mixed> $booking Booking.
     * @return bool
     */
    public function send_admin_notification( array $booking ) {
        return $this->send_booking_email( 'admin_new_booking', $booking, (string) get_option( 'admin_email' ) );
    }

    /**
     * Send staff notification.
     *
     * @param array<string,mixed> $booking Booking.
     * @return bool
     */
    public function send_staff_notification( array $booking ) {
        $staff_email = $this->staff_email_from_booking( $booking );
        if ( '' === $staff_email ) {
            return false;
        }

        return $this->send_booking_email( 'staff_booking_notification', $booking, $staff_email, 'staff_notification', array( 'recipient' => $staff_email ) );
    }

    /**
     * Build headers for Core plugin email delivery.
     *
     * @param string $event Email event key.
     * @return array<int,string>
     */
    private function email_headers( $event ) {
        $sender = $this->settings->get_email_sender_settings();
        $headers = array(
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . $sender['from_name'] . ' <' . $sender['from_email'] . '>',
            'Reply-To: ' . $sender['reply_to_name'] . ' <' . $sender['reply_to_email'] . '>',
        );
        return apply_filters( 'se_booking_pro_email_headers', $headers, sanitize_key( (string) $event ), $sender );
    }

    /**
     * Return available template tags.
     *
     * @return array<int,string>
     */
    public function tags() {
        $tags = array(
            '{{booking_number}}',
            '{{customer_name}}',
            '{{customer_email}}',
            '{{amount}}',
            '{{booking_summary}}',
            '{{map_link}}',
        );

        /**
         * Template tags listed on the Emails screen. Extensions add the tags
         * they fill through `se_booking_pro_email_tag_values`.
         *
         * @param array<int,string> $tags Tags such as `{{booking_number}}`.
         */
        $tags = apply_filters( 'se_booking_pro_email_tags', $tags );

        return is_array( $tags ) ? array_values( array_filter( $tags, 'is_string' ) ) : array();
    }

    /**
     * Build booking summary HTML snippet.
     *
     * @param array<string,mixed> $booking Booking.
     * @return string
     */
    private function booking_summary_html( array $booking, $template_key = '' ) {
        $context = $this->booking_context( $booking );

        $summary  = '<ul>';
        $summary .= '<li><strong>' . esc_html__( 'Booking Number', 'se-booking' ) . ':</strong> ' . esc_html( (string) $booking['booking_number'] ) . '</li>';
        $summary .= '<li><strong>' . esc_html__( 'Service', 'se-booking' ) . ':</strong> ' . esc_html( $context['service_name'] ) . '</li>';
        $summary .= '<li><strong>' . esc_html__( 'Resource', 'se-booking' ) . ':</strong> ' . esc_html( $context['resource_label'] ) . '</li>';
		$summary .= '<li><strong>' . esc_html__( 'Location', 'se-booking' ) . ':</strong> ' . esc_html( $context['location_name'] ) . '</li>';
		$summary .= '<li><strong>' . esc_html__( 'Booking Date', 'se-booking' ) . ':</strong> ' . esc_html( $context['booking_date'] ) . '</li>';
		$summary .= '<li><strong>' . esc_html__( 'Booking Time', 'se-booking' ) . ':</strong> ' . esc_html( $context['booking_time'] ) . '</li>';
		$summary .= '<li><strong>' . esc_html__( 'Timezone', 'se-booking' ) . ':</strong> ' . esc_html( $context['timezone_label'] ) . '</li>';
        $summary .= '<li><strong>' . esc_html__( 'Status', 'se-booking' ) . ':</strong> ' . esc_html( (string) $booking['status'] ) . '</li>';
        $payment_status = sanitize_key( (string) ( $booking['payment_status'] ?? '' ) );
        $payment_method = sanitize_key( (string) ( $booking['payment_method'] ?? '' ) );
        if ( 'not_required' === $payment_status || 'no_payment_required' === $payment_method ) {
            $summary .= '<li><strong>' . esc_html__( 'Payment', 'se-booking' ) . ':</strong> ' . esc_html__( 'Not required', 'se-booking' ) . '</li>';
        }
        $summary .= $this->email_financial_rows_html( $booking, $template_key );
        $summary .= '</ul>';

        return $summary;
    }

    /**
     * Build financial rows from the stored booking snapshot for email output.
     *
     * @param array<string,mixed> $booking Booking.
     * @param string              $template_key Email template key.
     * @return string
     */
    private function email_financial_rows_html( array $booking, $template_key = '' ) {
        $booking_id = (int) ( $booking['id'] ?? 0 );
        $snapshot   = $booking_id > 0 ? $this->booking_data->get_booking_snapshot( $booking_id ) : null;
        if ( ! is_array( $snapshot ) ) {
            $snapshot = array(
                'contract_version'   => 1,
                'financial_snapshot' => null,
                'legacy_financial'   => array(
                    'subtotal' => isset( $booking['subtotal'] ) ? (string) $booking['subtotal'] : null,
                    'total'    => isset( $booking['total'] ) ? (string) $booking['total'] : null,
                    'currency' => isset( $booking['currency'] ) ? (string) $booking['currency'] : null,
                ),
            );
        }

        $financial = isset( $snapshot['financial_snapshot'] ) && is_array( $snapshot['financial_snapshot'] ) ? $snapshot['financial_snapshot'] : null;
        $currency  = (string) ( $financial['currency'] ?? $snapshot['legacy_financial']['currency'] ?? $booking['currency'] ?? '' );
        $rows      = array();

        if ( is_array( $financial ) ) {
            foreach ( (array) ( $financial['lines'] ?? array() ) as $line ) {
                if ( is_array( $line ) && isset( $line['label'], $line['amount'] ) ) {
                    $rows[] = array(
                        'label' => (string) $line['label'],
                        'value' => (string) $line['amount'] . ( '' !== $currency ? ' ' . $currency : '' ),
                    );
                }
            }

            if ( isset( $financial['amounts']['grand_total'] ) ) {
                $rows[] = array(
                    'label' => __( 'Grand Total', 'se-booking' ),
                    'value' => (string) $financial['amounts']['grand_total'] . ( '' !== $currency ? ' ' . $currency : '' ),
                );
            }
        } else {
            $legacy = isset( $snapshot['legacy_financial'] ) && is_array( $snapshot['legacy_financial'] ) ? $snapshot['legacy_financial'] : array();
            if ( isset( $legacy['subtotal'] ) && '' !== (string) $legacy['subtotal'] ) {
                $rows[] = array(
                    'label' => __( 'Subtotal', 'se-booking' ),
                    'value' => (string) $legacy['subtotal'] . ( '' !== $currency ? ' ' . $currency : '' ),
                );
            }
            if ( isset( $legacy['total'] ) && '' !== (string) $legacy['total'] ) {
                $rows[] = array(
                    'label' => __( 'Total', 'se-booking' ),
                    'value' => (string) $legacy['total'] . ( '' !== $currency ? ' ' . $currency : '' ),
                );
            }
        }

        $rows = apply_filters( 'se_booking_pro_email_financial_rows', $rows, $snapshot, sanitize_key( (string) $template_key ) );

        $html = '';
        foreach ( is_array( $rows ) ? $rows : array() as $row ) {
            if ( ! is_array( $row ) || ! isset( $row['label'], $row['value'] ) ) {
                continue;
            }
            $html .= '<li><strong>' . esc_html( sanitize_text_field( (string) $row['label'] ) ) . ':</strong> ' . esc_html( sanitize_text_field( (string) $row['value'] ) ) . '</li>';
        }

        return $html;
    }

    /**
     * Resolve the stored amount label while preserving legacy bookings.
     *
     * @param array<string,mixed> $booking Booking.
     * @return string
     */
    private function stored_amount_label( array $booking ) {
        $booking_id = (int) ( $booking['id'] ?? 0 );
        $snapshot   = $booking_id > 0 ? $this->booking_data->get_booking_snapshot( $booking_id ) : null;
        $financial  = is_array( $snapshot ) && is_array( $snapshot['financial_snapshot'] ?? null ) ? $snapshot['financial_snapshot'] : null;
        $currency   = (string) ( $financial['currency'] ?? $snapshot['legacy_financial']['currency'] ?? $booking['currency'] ?? '' );
        $amount     = (string) ( $financial['amounts']['grand_total'] ?? $snapshot['legacy_financial']['total'] ?? $booking['total'] ?? '' );

        return trim( $amount . ( '' !== $currency ? ' ' . $currency : '' ) );
    }

    /**
     * Replace template tags.
     *
     * @param string              $content Content.
     * @param array<string,mixed> $booking Booking.
     * @param string              $map_link Map URL.
     * @param array<string,string> $extra_tags Extension tag values (core tags win).
     * @param string              $template_key Template key.
     * @return string
     */
    private function replace_tags( $content, array $booking, $map_link, array $extra_tags = array(), $template_key = '' ) {
        $values = array(
            '{{booking_number}}'  => esc_html( (string) ( $booking['booking_number'] ?? '' ) ),
            '{{customer_name}}'   => esc_html( (string) ( $booking['customer_name'] ?? '' ) ),
            '{{customer_email}}'  => esc_html( (string) ( $booking['customer_email'] ?? '' ) ),
            '{{amount}}'          => esc_html( $this->stored_amount_label( $booking ) ),
            '{{booking_summary}}' => $this->booking_summary_html( $booking, $template_key ),
            '{{map_link}}'        => esc_url( $map_link ),
        ) + $extra_tags;

        return strtr( $this->strip_unfilled_tags( (string) $content, $values ), $values );
    }

    /**
     * Remove template tags nobody fills (for example a tag from an extension
     * that is no longer active), together with the paragraph that holds them,
     * so stored templates never show raw `{{tags}}` or empty links.
     *
     * @param string               $content Template content (before replacement).
     * @param array<string,string> $values  Filled tag values.
     * @return string
     */
    private function strip_unfilled_tags( $content, array $values ) {
        if ( ! preg_match_all( '/\{\{[a-z0-9_]+\}\}/', $content, $matches ) ) {
            return $content;
        }

        $unfilled = array_diff( array_unique( $matches[0] ), array_keys( $values ) );
        foreach ( $unfilled as $tag ) {
            $content = (string) preg_replace( '#<p\b[^>]*>(?:(?!</p>).)*?' . preg_quote( $tag, '#' ) . '.*?</p>#is', '', $content );
            $content = str_replace( $tag, '', $content );
        }

        return $content;
    }

    /**
     * Extension-provided template tag values for one email.
     *
     * @param array<string,mixed> $booking Booking.
     * @param string              $template_key Template key.
     * @return array<string,string>
     */
    private function extension_tag_values( array $booking, $template_key ) {
        /**
         * Values for extension template tags, keyed by tag (`{{my_tag}}`).
         * Values are inserted as given, so escape them for HTML. Core tags
         * cannot be overridden.
         *
         * @param array<string,string> $values       Tag values.
         * @param array<string,mixed>  $booking      Booking.
         * @param string               $template_key Template key, e.g. booking_confirmed.
         */
        $values = apply_filters( 'se_booking_pro_email_tag_values', array(), $booking, sanitize_key( (string) $template_key ) );
        $safe   = array();
        foreach ( is_array( $values ) ? $values : array() as $tag => $value ) {
            if ( is_string( $tag ) && preg_match( '/^\{\{[a-z0-9_]+\}\}$/', $tag ) && is_scalar( $value ) ) {
                $safe[ $tag ] = (string) $value;
            }
        }
        return $safe;
    }

    /**
     * Append extension HTML blocks after the template body.
     *
     * @param string              $body Email body.
     * @param array<string,mixed> $booking Booking.
     * @param string              $template_key Template key.
     * @return string
     */
    private function append_booking_blocks( $body, array $booking, $template_key ) {
        /**
         * HTML blocks appended, in order, after the body of a booking email.
         * Each block is passed through wp_kses_post().
         *
         * @param array<int,string>   $blocks       HTML blocks.
         * @param array<string,mixed> $booking      Booking.
         * @param string              $template_key Template key, e.g. booking_confirmed.
         */
        $blocks = apply_filters( 'se_booking_pro_email_booking_blocks', array(), $booking, sanitize_key( (string) $template_key ) );
        $html   = '';
        foreach ( is_array( $blocks ) ? $blocks : array() as $block ) {
            if ( is_string( $block ) && '' !== trim( $block ) ) {
                $html .= wp_kses_post( $block );
            }
        }

        return (string) $body . $html;
    }

    /**
     * Resolve service/resource labels for a booking.
     *
     * @param array<string,mixed> $booking Booking.
     * @return array<string,string>
     */
    private function booking_context( array $booking ) {
        $service_name  = $this->services->get_name_by_id( (int) $booking['service_id'] );
        $resource_name = $this->resources->get_label_by_id( (int) $booking['resource_id'] );
		$location_name = sanitize_text_field( (string) ( $booking['location_name'] ?? '' ) );
		$location_timezone = sanitize_text_field( (string) ( $booking['location_timezone'] ?? '' ) );
		if ( '' === $location_name || '' === $location_timezone ) {
			$location = $this->locations->findById( (int) ( $booking['location_id'] ?? 0 ) );
			if ( is_array( $location ) ) {
				$location_name = '' !== $location_name ? $location_name : sanitize_text_field( (string) ( $location['name'] ?? '' ) );
				$location_timezone = '' !== $location_timezone ? $location_timezone : sanitize_text_field( (string) ( $location['timezone'] ?? '' ) );
			}
		}
		$timezone = sanitize_text_field( (string) ( $booking['display_timezone'] ?? $location_timezone ) );
		$window = $this->booking_display_window( $booking, $timezone );

        return array(
            'service_name'   => null !== $service_name ? $service_name : __( 'Service', 'se-booking' ),
            'resource_label' => null !== $resource_name ? $resource_name : __( 'Resource', 'se-booking' ),
			'location_name'   => '' !== $location_name ? $location_name : __( 'Location', 'se-booking' ),
			'booking_date'    => $window['date'],
			'booking_time'    => $window['time'],
			'timezone_label'  => TimezoneDisplay::label( $timezone ),
        );
    }

	/**
	 * Resolve customer-facing booking date/time from stored local fields.
	 *
	 * @param array<string,mixed> $booking Booking.
	 * @param string              $timezone Booking display timezone.
	 * @return array<string,string>
	 */
	private function booking_display_window( array $booking, $timezone ) {
		$date = sanitize_text_field( (string) ( $booking['booking_date'] ?? '' ) );
		$start = substr( sanitize_text_field( (string) ( $booking['start_time'] ?? '' ) ), 0, 5 );
		$end = substr( sanitize_text_field( (string) ( $booking['end_time'] ?? '' ) ), 0, 5 );
		if ( '' !== $date && '' !== $start && '' !== $end ) {
			return array( 'date' => $date, 'time' => $start . ' - ' . $end );
		}

		try {
			$tz = new \DateTimeZone( (string) $timezone );
			$start_at = new \DateTimeImmutable( (string) ( $booking['start_at_utc'] ?? '' ), new \DateTimeZone( 'UTC' ) );
			$end_at = new \DateTimeImmutable( (string) ( $booking['end_at_utc'] ?? '' ), new \DateTimeZone( 'UTC' ) );
			return array(
				'date' => $start_at->setTimezone( $tz )->format( 'Y-m-d' ),
				'time' => $start_at->setTimezone( $tz )->format( 'H:i' ) . ' - ' . $end_at->setTimezone( $tz )->format( 'H:i' ),
			);
		} catch ( \Exception $e ) {
			return array( 'date' => '-', 'time' => '-' );
		}
	}

    /**
     * Resolve map URL for booking location.
     *
     * @param array<string,mixed> $booking Booking.
     * @return string
     */
    private function map_link_from_booking( array $booking ) {
        $location_id = (int) ( $booking['location_id'] ?? 0 );
        if ( $location_id <= 0 ) {
            return '';
        }

        $location = $this->locations->findById( $location_id );
        if ( ! is_array( $location ) ) {
            return '';
        }

        $parts = array_filter(
            array(
                sanitize_text_field( (string) ( $location['name'] ?? '' ) ),
                sanitize_text_field( (string) ( $location['address'] ?? '' ) ),
                sanitize_text_field( (string) ( $location['city'] ?? '' ) ),
                sanitize_text_field( (string) ( $location['country'] ?? '' ) ),
            )
        );

        if ( empty( $parts ) ) {
            return '';
        }

        return 'https://maps.google.com/?q=' . rawurlencode( implode( ', ', $parts ) );
    }

    /**
     * Resolve staff email from booking.
     *
     * @param array<string,mixed> $booking Booking.
     * @return string
     */
    private function staff_email_from_booking( array $booking ) {
        $staff_id = (int) ( $booking['staff_id'] ?? 0 );
        if ( $staff_id <= 0 ) {
            return '';
        }

        $staff = $this->staff->findById( $staff_id );
        if ( ! is_array( $staff ) ) {
            return '';
        }

        return sanitize_email( (string) ( $staff['email'] ?? '' ) );
    }

    /**
     * Dispatch integration hooks for external channels.
     *
     * @param string              $event Event key.
     * @param array<string,mixed> $booking Booking.
     * @param array<string,mixed> $context Context payload.
     * @return void
     */
    private function dispatch_channel_hooks( $event, array $booking, array $context = array() ) {
        $event = sanitize_key( (string) $event );
        if ( '' === $event ) {
            return;
        }

        $payload = array(
            'event'   => $event,
            'booking' => $booking,
            'context' => $context,
        );

        $payload = apply_filters( 'se_booking_pro_notification_payload', $payload, $event, $booking, $context );

        do_action( 'se_booking_pro_sms_notification', $payload, $event, $booking, $context );
        do_action( 'se_booking_pro_whatsapp_notification', $payload, $event, $booking, $context );
        do_action( 'se_booking_pro_otp_notification', $payload, $event, $booking, $context );
        do_action( 'se_booking_pro_notification_event', $event, $payload, $booking, $context );
    }
}
