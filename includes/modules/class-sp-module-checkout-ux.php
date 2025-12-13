<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * StorePilot Pro – Checkout & Admin UX Module
 * Feature key: checkout_ux
 */
class SP_Module_Checkout_UX {

    public function __construct() {

        // License + feature gate
        if ( ! function_exists( 'sp_is_license_valid' ) || ! sp_is_license_valid() ) {
            return;
        }

        if ( ! function_exists( 'sp_is_feature_enabled' ) || ! sp_is_feature_enabled( 'checkout_ux' ) ) {
            return;
        }

        // Init hooks
        $this->init();
    }

    protected function init() {

        // Frontend checkout hooks (later)
        // add_filter(...)
        // add_action(...)

        // Admin order hooks (later)
        // add_action(...)
    }
}
