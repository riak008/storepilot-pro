<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Get main site domain (without protocol)
 */
function sp_get_site_domain() {
    $home_url = home_url();
    $parsed   = wp_parse_url( $home_url );

    if ( ! empty( $parsed['host'] ) ) {
        return $parsed['host'];
    }

    return $home_url;
}

/**
 * Get license data from options
 */
function sp_get_license_data() {
    $data = get_option( 'sp_license_data', array() );

    $defaults = array(
        'license_key'    => '',
        'secret_key'     => '',
        'activation_id'  => '',
        'status'         => '',
        'expires_at'     => '',
        'last_checked'   => '',
        'package_name'   => '',
        'primary_domain' => '',
        'category'       => '',  // NEW
        'max_domains'    => 0,   // NEW
    );

    return wp_parse_args( $data, $defaults );
}

/**
 * Update license data option
 */
function sp_update_license_data( $data ) {
    $defaults = array(
        'license_key'    => '',
        'secret_key'     => '',
        'activation_id'  => '',
        'status'         => '',
        'expires_at'     => '',
        'last_checked'   => '',
        'package_name'   => '',
        'primary_domain' => '',
        'category'       => '',  // NEW
        'max_domains'    => 0,   // NEW
    );

    $data = wp_parse_args( $data, $defaults );

    update_option( 'sp_license_data', $data );
}

/**
 * Simple check: is license active & not expired?
 */
function sp_is_license_valid() {
    $data = sp_get_license_data();

    if ( empty( $data['license_key'] ) || empty( $data['secret_key'] ) ) {
        return false;
    }

    if ( ! empty( $data['status'] ) && 'active' !== $data['status'] ) {
        return false;
    }

    if ( ! empty( $data['expires_at'] ) ) {
        $expires_ts = strtotime( $data['expires_at'] );
        if ( $expires_ts && $expires_ts < time() ) {
            return false;
        }
    }

    return true;
}
