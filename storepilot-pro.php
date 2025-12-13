<?php
/**
 * Plugin Name: StorePilot Pro
 * Description: Smart WooCommerce business management plugin with license-based activation.
 * Version: 1.0.2
 * Author: Impact Point Digital
 * Author URI: https://impactpointdigital.net
 * Text Domain: storepilot-pro
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * IMPORTANT:
 * এখানে তোমার License Server সাইটের আসল URL বসানো আছে।
 * এই সাইটেই storepilot-license-manager প্লাগিন ইনস্টল করা আছে।
 */
if ( ! defined( 'SP_LICENSE_SERVER_URL' ) ) {
    define( 'SP_LICENSE_SERVER_URL', 'https://impactpointdigital.net' );
}

/**
 * License Server-এর product slug
 * (storepilot-license-manager প্লাগিনে আমরা যেটা ব্যবহার করেছি: storepilot-pro)
 */
if ( ! defined( 'SP_PRODUCT_SLUG' ) ) {
    define( 'SP_PRODUCT_SLUG', 'storepilot-pro' );
}

define( 'SP_PLUGIN_FILE', __FILE__ );
define( 'SP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Required files
 */
require_once SP_PLUGIN_DIR . 'includes/helpers.php';
require_once SP_PLUGIN_DIR . 'includes/class-sp-license-api-client.php';
require_once SP_PLUGIN_DIR . 'includes/class-sp-license-settings.php';
require_once SP_PLUGIN_DIR . 'sp-plugin-updates.php';
require_once SP_PLUGIN_DIR . 'includes/class-sp-pro-update-checker.php';
require_once SP_PLUGIN_DIR . 'includes/core/class-sp-feature-gate.php';

// Modules loader
require_once SP_PLUGIN_DIR . 'includes/core/class-sp-modules-loader.php';
add_action( 'plugins_loaded', array( 'SP_Modules_Loader', 'init' ), 20 );


// HARD ADMIN MENU GATE: block everything if license inactive
add_action( 'admin_init', function () {

    if ( ! sp_is_license_valid() ) {

        // Allow license-related pages always
        $allowed_pages = array(
            'storepilot-pro',
            'storepilot-pro-license',
            'storepilot-pro-features',
        );

        if ( isset( $_GET['page'] ) && in_array( $_GET['page'], $allowed_pages, true ) ) {
            return;
        }

        // Block all other StorePilot admin access
        if ( isset( $_GET['page'] ) && strpos( $_GET['page'], 'storepilot' ) !== false ) {
            wp_die(
                __( 'Please activate your StorePilot Pro license to access this feature.', 'storepilot-pro' ),
                __( 'License Required', 'storepilot-pro' ),
                array( 'response' => 403 )
            );
        }
    }

} );

/**
 * Init plugin
 */
function sp_init_plugin() {
    // License settings page (admin)
    if ( is_admin() ) {
        $settings = new SP_License_Settings();
        add_action( 'admin_menu', array( $settings, 'register_menu' ) );
        add_action( 'admin_notices', 'sp_admin_license_notice' );
    }

    // Schedule daily license check (cron)
    if ( ! wp_next_scheduled( 'sp_daily_license_check' ) ) {
        wp_schedule_event( time(), 'daily', 'sp_daily_license_check' );
    }
}
add_action( 'plugins_loaded', 'sp_init_plugin' );

// Initialize feature flags option (only once)
add_action( 'admin_init', function () {
    if ( get_option( 'sp_pro_feature_flags', null ) === null ) {
        update_option( 'sp_pro_feature_flags', array() );
    }
});

/**
 * Cron callback for daily license check
 */
function sp_cron_daily_license_check() {
    $license_data = sp_get_license_data();

    if ( empty( $license_data['license_key'] ) || empty( $license_data['secret_key'] ) ) {
        return;
    }

    $domain = sp_get_site_domain();

    $response = SP_License_API_Client::check_license(
        $license_data['license_key'],
        $domain,
        SP_PRODUCT_SLUG
    );

    if ( is_wp_error( $response ) ) {
        return;
    }

    if ( isset( $response['success'] ) && $response['success'] && ! empty( $response['data'] ) ) {
        $data = $response['data'];

        $license_data['status']       = isset( $data['status'] ) ? $data['status'] : 'unknown';
        $license_data['expires_at']   = isset( $data['expires_at'] ) ? $data['expires_at'] : '';
        $license_data['last_checked'] = current_time( 'mysql' );

        sp_update_license_data( $license_data );
    }
}
add_action( 'sp_daily_license_check', 'sp_cron_daily_license_check' );

/**
 * Deactivation hook – clear cron
 */
function sp_deactivate_plugin() {
    $timestamp = wp_next_scheduled( 'sp_daily_license_check' );
    if ( $timestamp ) {
        wp_unschedule_event( $timestamp, 'sp_daily_license_check' );
    }
}
register_deactivation_hook( __FILE__, 'sp_deactivate_plugin' );

/**
 * Admin notice – license missing/invalid হলে দেখাবে (only admins)
 */
function sp_admin_license_notice() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $screen = get_current_screen();
    if ( ! $screen ) {
        return;
    }

    $license_data = sp_get_license_data();

    if ( empty( $license_data['license_key'] ) || empty( $license_data['secret_key'] ) ) {
        echo '<div class="notice notice-warning"><p>' .
            esc_html__( 'StorePilot Pro is not activated. Please enter your license key.', 'storepilot-pro' ) .
            '</p></div>';
        return;
    }

    if ( ! sp_is_license_valid() ) {
        echo '<div class="notice notice-error"><p>' .
            esc_html__( 'Your StorePilot Pro license is inactive or expired. Some features may be disabled.', 'storepilot-pro' ) .
            '</p></div>';
    }
}

