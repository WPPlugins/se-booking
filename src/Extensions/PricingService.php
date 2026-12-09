<?php
/**
 * Canonical pricing quote service.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Extensions;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Builds the core's deterministic, serializable pricing quote.
 */
class PricingService {
    /**
     * Calculate a canonical quote from an already validated booking context.
     *
     * Monetary arithmetic is performed in integer minor units. Decimal strings
     * are the public representation of all financial amounts.
     *
     * @param array<string,mixed> $context Validated booking/pricing context.
     * @return array<string,mixed>|WP_Error
     */
    public function quote( array $context ) {
        $source  = sanitize_key( (string) ( $context['source'] ?? 'preview' ) );
        $context = apply_filters( 'se_booking_pro_pricing_context', $context, $source );
        if ( ! is_array( $context ) ) {
            return new WP_Error( 'invalid_pricing_context', __( 'Pricing context is invalid.', 'se-booking' ) );
        }

        $service = isset( $context['service'] ) && is_array( $context['service'] ) ? $context['service'] : array();
        if ( empty( $service ) || empty( $service['id'] ) ) {
            return new WP_Error( 'invalid_pricing_context', __( 'A valid service is required for pricing.', 'se-booking' ) );
        }

        $currency = (string) ( $context['currency'] ?? '' );
        if ( '' === $currency ) {
            return new WP_Error( 'invalid_pricing_context', __( 'A currency is required for pricing.', 'se-booking' ) );
        }

        $lines = $this->subtotal_lines( $context );
        if ( is_wp_error( $lines ) ) {
            return $lines;
        }
        $subtotal_minor = 0;
        foreach ( $lines as $line ) {
            $subtotal_minor += (int) $this->decimal_to_minor( $line['amount'] );
        }
        $total_minor = $subtotal_minor;

        $filtered_lines = apply_filters( 'se_booking_pro_pricing_base_lines', $lines, $context );
        if ( ! is_array( $filtered_lines ) || ! $this->core_lines_are_unchanged( $lines, $filtered_lines ) ) {
            return new WP_Error( 'invalid_pricing_lines', __( 'Pricing lines are invalid.', 'se-booking' ) );
        }

        $extension_total = 0;
        foreach ( $filtered_lines as $index => $line ) {
            if ( $index < count( $lines ) ) {
                continue;
            }
            $minor = $this->validate_extension_line( $line );
            if ( null === $minor ) {
                return new WP_Error( 'invalid_pricing_lines', __( 'Pricing lines are invalid.', 'se-booking' ) );
            }
            $extension_total += $minor;
        }
        $total_minor = max( 0, $total_minor + $extension_total );

        $quote = array(
            'contract_version' => 1,
            'currency'         => $currency,
            'minor_unit'       => 2,
            'lines'            => array_values( $filtered_lines ),
            'amounts'          => array(
                'base_subtotal'     => $this->minor_to_decimal( $subtotal_minor ),
                'pre_discount_total' => $this->minor_to_decimal( $total_minor ),
                'discount_total'    => '0.00',
                'taxable_total'     => $this->minor_to_decimal( $total_minor ),
                'tax_total'         => '0.00',
                'grand_total'       => $this->minor_to_decimal( $total_minor ),
            ),
            'display'          => array(
                'tax_mode'  => 'none',
                'tax_label' => '',
                'currency'  => $currency,
            ),
            'extensions'       => array(),
        );

        $discounted_quote = apply_filters( 'se_booking_pro_pricing_apply_discounts', $quote, $context );
        if ( ! is_array( $discounted_quote ) || ! $this->valid_discount_stage_quote( $quote, $discounted_quote ) ) {
            return new WP_Error( 'invalid_pricing_discount', __( 'Pricing discount is invalid.', 'se-booking' ) );
        }
        $quote = $discounted_quote;

        $taxed_quote = apply_filters( 'se_booking_pro_pricing_apply_taxes', $quote, $context );
        if ( ! is_array( $taxed_quote ) || ! $this->valid_tax_stage_quote( $quote, $taxed_quote ) ) {
            return new WP_Error( 'invalid_pricing_tax', __( 'Pricing tax is invalid.', 'se-booking' ) );
        }
        $quote = $taxed_quote;

        $core_quote = $quote;
        $quote      = apply_filters( 'se_booking_pro_pricing_quote', $quote, $context );
        if ( ! is_array( $quote ) || ! $this->valid_quote( $quote ) || ! $this->quote_core_is_unchanged( $core_quote, $quote ) ) {
            return new WP_Error( 'invalid_pricing_quote', __( 'Pricing quote is invalid.', 'se-booking' ) );
        }

        $quote['fingerprint'] = $this->fingerprint( $quote, $context );
        do_action( 'se_booking_pro_pricing_quote_created', $quote, $context );

        return $quote;
    }

    /**
     * Lines that make up the core subtotal (`base_subtotal`) of a quote.
     *
     * The core charges the service's base price per slot (line `base`).
     * Extensions that price a booking differently (for example per participant)
     * change or extend these lines through `se_booking_pro_pricing_subtotal_lines`;
     * later stages cannot change them. Also used for the prices shown with
     * availability slots.
     *
     * @param array<string,mixed> $context Pricing context: `service`, `slot_count`, `participants_count`, `source`, ...
     * @return array<int,array<string,mixed>>|WP_Error
     */
    public function subtotal_lines( array $context ) {
        $service = isset( $context['service'] ) && is_array( $context['service'] ) ? $context['service'] : array();
        if ( empty( $service ) || empty( $service['id'] ) ) {
            return new WP_Error( 'invalid_pricing_context', __( 'A valid service is required for pricing.', 'se-booking' ) );
        }

        $slot_count = max( 1, (int) ( $context['slot_count'] ?? 0 ) );
        $base_price = $this->decimal_to_minor( $service['base_price'] ?? '0.00' );
        if ( null === $base_price ) {
            return new WP_Error( 'invalid_pricing_amount', __( 'Service pricing is invalid.', 'se-booking' ) );
        }

        $lines = array(
            $this->line( 'base', 'charge', __( 'Service', 'se-booking' ), $base_price * $slot_count ),
        );

        /**
         * Lines of the core subtotal. The first line must stay the `base` charge
         * (its amount may change); appended lines must be `charge` lines with a
         * non-negative decimal `amount`, a `label` and a `metadata` array. Their sum
         * is `base_subtotal`; they come before any `se_booking_pro_pricing_base_lines`
         * addition and cannot be changed afterwards.
         *
         * @param array<int,array<string,mixed>> $lines   Core: the `base` line (base price x slots).
         * @param array<string,mixed>            $context Pricing context.
         */
        $filtered = apply_filters( 'se_booking_pro_pricing_subtotal_lines', $lines, $context );
        if ( ! is_array( $filtered ) || empty( $filtered ) ) {
            return new WP_Error( 'invalid_pricing_lines', __( 'Pricing lines are invalid.', 'se-booking' ) );
        }
        $filtered = array_values( $filtered );
        if ( ! is_array( $filtered[0] ) || 'base' !== ( $filtered[0]['key'] ?? '' ) ) {
            return new WP_Error( 'invalid_pricing_lines', __( 'Pricing lines are invalid.', 'se-booking' ) );
        }
        foreach ( $filtered as $line ) {
            $minor = $this->validate_extension_line( $line );
            if ( null === $minor || $minor < 0 || 'charge' !== $line['type'] ) {
                return new WP_Error( 'invalid_pricing_lines', __( 'Pricing lines are invalid.', 'se-booking' ) );
            }
        }

        return $filtered;
    }

    /** @return array<string,mixed> */
    private function line( $key, $type, $label, $minor, array $metadata = array() ) {
        return array( 'key' => $key, 'type' => $type, 'label' => $label, 'amount' => $this->minor_to_decimal( $minor ), 'metadata' => $metadata );
    }

    /** @return int|null */
    private function decimal_to_minor( $value ) {
        $value = is_string( $value ) || is_int( $value ) ? (string) $value : sprintf( '%.2F', $value );
        if ( ! preg_match( '/^(-?)(\d+)(?:\.(\d{1,2}))?$/', $value, $matches ) ) {
            return null;
        }
        $minor = (int) $matches[2] * 100 + (int) str_pad( isset( $matches[3] ) ? $matches[3] : '', 2, '0' );
        return '-' === $matches[1] ? -$minor : $minor;
    }

    /** @return string */
    private function minor_to_decimal( $minor ) {
        $negative = (int) $minor < 0;
        $minor    = abs( (int) $minor );
        return ( $negative ? '-' : '' ) . (string) intdiv( $minor, 100 ) . '.' . str_pad( (string) ( $minor % 100 ), 2, '0', STR_PAD_LEFT );
    }

    /** @return bool */
    private function core_lines_are_unchanged( array $core_lines, array $lines ) {
        if ( count( $lines ) < count( $core_lines ) ) {
            return false;
        }
        foreach ( $core_lines as $index => $core_line ) {
            if ( ! isset( $lines[ $index ] ) || $lines[ $index ] !== $core_line ) {
                return false;
            }
        }
        return true;
    }

    /** @return int|null */
    private function validate_extension_line( $line ) {
        if ( ! is_array( $line ) || empty( $line['key'] ) || ! in_array( $line['type'] ?? '', array( 'charge', 'adjustment' ), true ) || ! isset( $line['label'] ) || ! isset( $line['amount'] ) || ! isset( $line['metadata'] ) || ! is_array( $line['metadata'] ) ) {
            return null;
        }
        return $this->decimal_to_minor( $line['amount'] );
    }

    /** @return bool */
    private function valid_discount_stage_quote( array $before, array $after ) {
        if ( ! $this->valid_quote( $after ) || ! $this->core_lines_are_unchanged( $before['lines'], $after['lines'] ) ) {
            return false;
        }
        foreach ( array( 'contract_version', 'currency', 'minor_unit' ) as $key ) {
            if ( $before[ $key ] !== $after[ $key ] ) {
                return false;
            }
        }
        foreach ( array( 'base_subtotal', 'pre_discount_total' ) as $key ) {
            if ( $before['amounts'][ $key ] !== $after['amounts'][ $key ] ) {
                return false;
            }
        }
        $line_total = $this->validate_added_lines( $before['lines'], $after['lines'] );
        if ( null === $line_total ) {
            return false;
        }
        $pre_discount = $this->decimal_to_minor( $after['amounts']['pre_discount_total'] );
        $discount     = $this->decimal_to_minor( $after['amounts']['discount_total'] );
        $taxable      = $this->decimal_to_minor( $after['amounts']['taxable_total'] );
        $tax          = $this->decimal_to_minor( $after['amounts']['tax_total'] );
        $grand        = $this->decimal_to_minor( $after['amounts']['grand_total'] );
        return null !== $pre_discount && null !== $discount && null !== $taxable && null !== $tax && null !== $grand
            && $discount <= 0 && 0 === $tax && $line_total === $discount
            && $taxable === max( 0, $pre_discount + $discount )
            && $grand === $taxable;
    }

    /** @return bool */
    private function valid_tax_stage_quote( array $before, array $after ) {
        if ( ! $this->valid_quote( $after ) || ! $this->core_lines_are_unchanged( $before['lines'], $after['lines'] ) ) {
            return false;
        }
        foreach ( array( 'contract_version', 'currency', 'minor_unit' ) as $key ) {
            if ( $before[ $key ] !== $after[ $key ] ) {
                return false;
            }
        }
        foreach ( array( 'base_subtotal', 'pre_discount_total', 'discount_total', 'taxable_total' ) as $key ) {
            if ( $before['amounts'][ $key ] !== $after['amounts'][ $key ] ) {
                return false;
            }
        }
        $line_total = $this->validate_added_lines( $before['lines'], $after['lines'] );
        if ( null === $line_total ) {
            return false;
        }
        $taxable = $this->decimal_to_minor( $after['amounts']['taxable_total'] );
        $tax     = $this->decimal_to_minor( $after['amounts']['tax_total'] );
        $grand   = $this->decimal_to_minor( $after['amounts']['grand_total'] );
        return null !== $taxable && null !== $tax && null !== $grand && $tax >= 0 && $line_total === $tax && $grand === $taxable + $tax;
    }

    /** @return int|null */
    private function validate_added_lines( array $before, array $after ) {
        if ( count( $after ) < count( $before ) ) {
            return null;
        }
        $total = 0;
        for ( $index = count( $before ); $index < count( $after ); $index++ ) {
            $minor = $this->validate_extension_line( $after[ $index ] );
            if ( null === $minor ) {
                return null;
            }
            $total += $minor;
        }
        return $total;
    }

    /** @return bool */
    private function valid_quote( array $quote ) {
        if ( 1 !== (int) ( $quote['contract_version'] ?? 0 ) || ! is_string( $quote['currency'] ?? null ) || 2 !== (int) ( $quote['minor_unit'] ?? 0 ) || ! is_array( $quote['lines'] ?? null ) || ! is_array( $quote['amounts'] ?? null ) || ! is_array( $quote['display'] ?? null ) || ! is_array( $quote['extensions'] ?? null ) ) {
            return false;
        }
        foreach ( array( 'base_subtotal', 'pre_discount_total', 'discount_total', 'taxable_total', 'tax_total', 'grand_total' ) as $key ) {
            if ( ! isset( $quote['amounts'][ $key ] ) || ! is_string( $quote['amounts'][ $key ] ) || ! preg_match( '/^-?\d+\.\d{2}$/', $quote['amounts'][ $key ] ) ) {
                return false;
            }
        }
        return true;
    }

    /** @return bool */
    private function quote_core_is_unchanged( array $core_quote, array $quote ) {
        foreach ( array( 'contract_version', 'currency', 'minor_unit', 'lines', 'amounts' ) as $key ) {
            if ( ! array_key_exists( $key, $quote ) || $core_quote[ $key ] !== $quote[ $key ] ) {
                return false;
            }
        }
        return true;
    }

    /** @return string */
    private function fingerprint( array $quote, array $context ) {
        $fingerprint_context = array(
            'service_id'         => (int) ( $context['service_id'] ?? ( $context['service']['id'] ?? 0 ) ),
            'location_id'        => (int) ( $context['location_id'] ?? 0 ),
            'date_local'         => (string) ( $context['date_local'] ?? '' ),
            'slot_count'         => (int) ( $context['slot_count'] ?? 0 ),
            'participants_count' => (int) ( $context['participants_count'] ?? 0 ),
            'guests_count'       => (int) ( $context['guests_count'] ?? 0 ),
            'source'             => (string) ( $context['source'] ?? '' ),
        );
        unset( $quote['fingerprint'] );
        return hash_hmac( 'sha256', (string) wp_json_encode( array( 'quote' => $quote, 'context' => $fingerprint_context ) ), wp_salt( 'auth' ) );
    }
}
