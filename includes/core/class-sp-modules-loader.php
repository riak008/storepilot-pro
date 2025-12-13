<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * StorePilot Pro – Modules Loader
 *
 * Responsible for loading all feature modules
 * based on license status and feature toggles.
 */
class SP_Modules_Loader {

    /**
     * Registered modules list
     *
     * key => class file
     */
    protected static $modules = array(
        'checkout_ux' => 'class-sp-module-checkout-ux.php',
        // future modules will be added here
        // 'courier_hub' => 'class-sp-module-courier-hub.php',
    );

    /**
     * Boot loader
     */
    public static function init() {

        // License must be valid
        if ( ! function_exists( 'sp_is_license_valid' ) || ! sp_is_license_valid() ) {
            return;
        }

        foreach ( self::$modules as $feature_key => $file ) {

            // Feature toggle must be enabled
            if ( ! function_exists( 'sp_is_feature_enabled' ) || ! sp_is_feature_enabled( $feature_key ) ) {
                continue;
            }

            $path = SP_PLUGIN_DIR . 'includes/modules/' . $file;

            if ( file_exists( $path ) ) {
                require_once $path;

                // Build class name dynamically
                $class = 'SP_Module_' . str_replace( ' ', '_', ucwords( str_replace( '-', ' ', $feature_key ) ) );

                if ( class_exists( $class ) ) {
                    new $class();
                }
            }
        }
    }
}
