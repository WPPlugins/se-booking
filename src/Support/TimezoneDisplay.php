<?php
/**
 * Human-readable timezone display helpers.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Support;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TimezoneDisplay {
    /**
     * Convert an IANA timezone identifier to a concise customer-facing label.
     *
     * @param string $timezone IANA timezone identifier.
     * @return string
     */
    public static function label( $timezone ) {
        $timezone = sanitize_text_field( (string) $timezone );
        if ( '' === $timezone ) {
            return __( 'Local time', 'se-booking' );
        }

        if ( 'UTC' === strtoupper( $timezone ) ) {
            return __( 'UTC time', 'se-booking' );
        }

        $parts = explode( '/', $timezone );
        $name  = str_replace( '_', ' ', (string) end( $parts ) );
        $name  = trim( preg_replace( '/[-]+/', ' ', $name ) );

        return '' !== $name
            /* translators: %s: timezone city name, e.g. "New York". */
            ? sprintf( __( '%s time', 'se-booking' ), $name )
            : __( 'Local time', 'se-booking' );
    }
}
