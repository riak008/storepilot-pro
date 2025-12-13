<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class SP_Feature_Gate
 *
 * Central gate for:
 * - License status validation
 * - Feature enable/disable control
 *
 * IMPORTANT:
 * - Does NOT touch license logic
 * - Only reads existing license state
 */
class SP_Feature_Gate {

    /**
     * Check if license is active
     *
     * @return bool
     */
    public static function is_license_active() {

        if ( ! function_exists( 'sp_is_license_active' ) ) {
            return false;
        }

        return sp_is_license_active();
    }

    /**
     * Check if a feature is enabled AND license is active
     *
     * @param string $feature_key
     * @return bool
     */
    public static function is_feature_enabled( $feature_key ) {

        // Hard stop if license inactive
        if ( ! self::is_license_active() ) {
            return false;
        }

        $options = get_option( 'sp_pro_feature_flags', array() );

        // Default: disabled unless explicitly enabled
        if ( empty( $options[ $feature_key ] ) ) {
            return false;
        }

        return true;
    }
}
