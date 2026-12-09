<?php
/**
 * Activation callback.
 *
 * @package SEBookingPro
 */

namespace SEBookingPro\Core;

use SEBookingPro\Domain\Services\SettingsService;
use SEBookingPro\Infrastructure\Database\Schema;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Activator {
    /**
     * Run plugin activation tasks.
     *
     * @return void
     */
    public static function activate() {
        Schema::create_tables();

        $settings = new SettingsService();
        $settings->seed_defaults();

        Plugin::register_capabilities();
        add_filter( 'cron_schedules', array( '\\SEBookingPro\\Core\\Plugin', 'register_cron_schedules' ) );
        Plugin::ensure_cron();
        remove_filter( 'cron_schedules', array( '\\SEBookingPro\\Core\\Plugin', 'register_cron_schedules' ) );

        flush_rewrite_rules();
    }
}
