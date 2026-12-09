<?php
/**
 * Registry for core and addon payment providers.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Extensions;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PaymentProviderRegistry {
    /** @var array<string,PaymentProviderInterface> */
    private $providers = array();

    /** @var bool */
    private $bootstrapped = false;

    /**
     * Register a provider. Provider IDs are permanent public identifiers.
     *
     * @return true|WP_Error
     */
    public function register( PaymentProviderInterface $provider ) {
        $id = sanitize_key( $provider->get_id() );
        if ( '' === $id || $id !== $provider->get_id() ) {
            return new WP_Error( 'invalid_payment_provider', __( 'Payment provider ID is invalid.', 'se-booking' ) );
        }
        if ( isset( $this->providers[ $id ] ) ) {
            return new WP_Error( 'duplicate_payment_provider', __( 'Payment provider ID is already registered.', 'se-booking' ) );
        }
        $this->providers[ $id ] = $provider;
        return true;
    }

    /** @return void */
    public function bootstrap() {
        if ( $this->bootstrapped ) {
            return;
        }
        $this->bootstrapped = true;
        $providers = apply_filters( 'se_booking_pro_payment_providers', $this->providers, $this );
        if ( ! is_array( $providers ) ) {
            return;
        }
        foreach ( $providers as $provider ) {
            if ( ! $provider instanceof PaymentProviderInterface ) {
                continue;
            }
            $id = sanitize_key( $provider->get_id() );
            if ( isset( $this->providers[ $id ] ) && $this->providers[ $id ] === $provider ) {
                continue;
            }
            // register() deliberately retains the original provider on a collision.
            $this->register( $provider );
        }
    }

    /** @return PaymentProviderInterface|null */
    public function get( $id ) {
        $this->bootstrap();
        $id = sanitize_key( (string) $id );
        return $this->providers[ $id ] ?? null;
    }

    /** @return array<string,PaymentProviderInterface> */
    public function all() {
        $this->bootstrap();
        return $this->providers;
    }

    /** Register provider-owned REST routes after core routes are registered. */
    public function register_routes( $namespace ) {
        $this->bootstrap();
        foreach ( $this->providers as $provider ) {
            $provider->register_routes( (string) $namespace );
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function get_available_methods( array $context = array() ) {
        $this->bootstrap();
        $methods = array();
        foreach ( $this->providers as $provider ) {
            if ( ! $provider->is_available( $context ) ) {
                continue;
            }
            $method = $provider->get_public_method( $context );
            if ( is_array( $method ) ) {
                $methods[] = $method;
            }
        }
        $methods = apply_filters( 'se_booking_pro_payment_methods', $methods, $context );
        // Payment providers are never applicable to a server-validated zero quote.
        // Keep this generic so addon-provided providers receive the same rule.
        if ( self::is_zero_total_context( $context ) ) {
            return array();
        }
        return is_array( $methods ) ? array_values( $methods ) : array();
    }

    /** @return bool */
    public static function is_zero_total_context( array $context ) {
        $financial = isset( $context['financial'] ) && is_array( $context['financial'] ) ? $context['financial'] : $context;
        if ( isset( $financial['booking'] ) && is_array( $financial['booking'] ) ) {
            $financial = $financial['booking'];
        }
        if ( isset( $financial['quote'] ) && is_array( $financial['quote'] ) ) {
            $financial = $financial['quote'];
        }
        if ( isset( $financial['amounts'] ) && is_array( $financial['amounts'] ) ) {
            return '0.00' === (string) ( $financial['amounts']['grand_total'] ?? '' );
        }
        return isset( $financial['total'] ) && 0.0 === (float) $financial['total'];
    }
}
