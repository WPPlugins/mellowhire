<?php
/**
 * Plugin Name: mellowhire
 * Plugin URI: https://mellowhire.com/features/wordpress
 * Description: Sync mellowhire jobs to WordPress and receive applications on your own site.
 * Version: 1.3.5
 * Requires at least: 6.1
 * Requires PHP: 7.4
 * Author: mellowhire
 * Author URI: https://mellowhire.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: mellowhire
 */

defined( 'ABSPATH' ) || exit;

function mellowhire_legacy_active() {
    $legacy = 'creativehire/creativehire.php';
    return in_array( $legacy, (array) get_option( 'active_plugins', [] ), true )
        || ( is_multisite() && isset( get_site_option( 'active_sitewide_plugins', [] )[ $legacy ] ) );
}

function mellowhire_load() {
    if ( ! defined( 'CREATIVEHIRE_VERSION' ) ) {
        define( 'CREATIVEHIRE_VERSION', '1.3.5' );
        define( 'CREATIVEHIRE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
        define( 'CREATIVEHIRE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
    }

    require_once CREATIVEHIRE_PLUGIN_DIR . 'includes/class-creativehire-settings.php';
    require_once CREATIVEHIRE_PLUGIN_DIR . 'includes/class-creativehire-cpt.php';
    require_once CREATIVEHIRE_PLUGIN_DIR . 'includes/class-creativehire-sync.php';
    require_once CREATIVEHIRE_PLUGIN_DIR . 'includes/class-creativehire-webhook.php';
    require_once CREATIVEHIRE_PLUGIN_DIR . 'includes/class-creativehire-form.php';
}

$mellowhire_bundled_translations = __DIR__ . '/includes/load-bundled-translations.php';
if ( is_file( $mellowhire_bundled_translations ) ) {
    require_once $mellowhire_bundled_translations;
}

function mellowhire_init() {
    if ( mellowhire_legacy_active() ) {
        return;
    }

    mellowhire_load();
    CreativeHire_Settings::init();
    CreativeHire_CPT::init();
    CreativeHire_Sync::init();
    CreativeHire_Webhook::init();
    CreativeHire_Form::init();
    add_action( 'enqueue_block_editor_assets', 'mellowhire_enqueue_jobs_variation' );
}
add_action( 'plugins_loaded', 'mellowhire_init' );

function mellowhire_enqueue_jobs_variation() {
    wp_enqueue_script(
        'mellowhire-jobs-variation',
        CREATIVEHIRE_PLUGIN_URL . 'assets/js/mellowhire-jobs.js',
        [ 'wp-blocks', 'wp-dom-ready', 'wp-element' ],
        CREATIVEHIRE_VERSION,
        true
    );

    wp_localize_script( 'mellowhire-jobs-variation', 'mellowhireJobs', [
        'postType'    => CreativeHire_CPT::POST_TYPE,
        'icon'        => CREATIVEHIRE_PLUGIN_URL . 'assets/mellowhire-mark.svg',
        'title'       => __( 'mellowhire Jobs', 'mellowhire' ),
        'description' => __( 'List published jobs and open applications from mellowhire.', 'mellowhire' ),
        'empty'       => __( 'There are no open positions right now.', 'mellowhire' ),
    ] );
}

function mellowhire_activate() {
    if ( mellowhire_legacy_active() || class_exists( 'CreativeHire_Settings', false ) ) {
        wp_die(
            esc_html__( 'Deactivate the previous mellowhire plugin first. Then activate this version and run Sync now under Settings → mellowhire.', 'mellowhire' ),
            esc_html__( 'Switch to mellowhire', 'mellowhire' ),
            [ 'back_link' => true ]
        );
    }

    mellowhire_load();
    CreativeHire_CPT::register_post_type();
    add_filter( 'cron_schedules', [ CreativeHire_Sync::class, 'add_cron_schedules' ] );
    CreativeHire_Sync::schedule_cron();
    CreativeHire_CPT::refresh_rewrite_rules( true );
}
register_activation_hook( __FILE__, 'mellowhire_activate' );

function mellowhire_deactivate() {
    if ( mellowhire_legacy_active() ) {
        return;
    }

    mellowhire_load();
    CreativeHire_Sync::unschedule_cron();
    unregister_post_type( CreativeHire_CPT::POST_TYPE );
    flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'mellowhire_deactivate' );
