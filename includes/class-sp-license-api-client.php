<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SP_License_API_Client {

    /**
     * Normalize REST response from license server.
     * - Accepts non-200 codes but tries to read JSON body.
     * - If success === false → WP_Error with server message.
     */
    protected static function parse_response( $response ) {
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );

        if ( ! is_array( $data ) ) {
            return new WP_Error(
                'sp_invalid_response',
                __( 'Invalid response from license server.', 'storepilot-pro' )
            );
        }

        // If server explicitly sends success = false, show that message.
        if ( isset( $data['success'] ) && false === $data['success'] ) {
            $message = ! empty( $data['message'] )
                ? $data['message']
                : __( 'License server rejected the request.', 'storepilot-pro' );

            return new WP_Error( 'sp_remote_error', $message );
        }

        // Normal OK response (even if HTTP code is not exactly 200 – but success=true).
        if ( isset( $data['success'] ) && true === $data['success'] ) {
            return $data;
        }

        // Fallback
        return new WP_Error(
            'sp_invalid_response',
            __( 'Invalid response from license server.', 'storepilot-pro' )
        );
    }

    /**
     * Call License Server /activate
     */
    public static function activate_license( $license_key, $secret_key, $domain, $product_slug ) {
        $endpoint = trailingslashit( SP_LICENSE_SERVER_URL ) . 'wp-json/splm/v1/activate';

        $body = array(
            'license_key'  => $license_key,
            'secret_key'   => $secret_key,
            'domain'       => $domain,
            'product_slug' => $product_slug,
        );

        $args = array(
            'method'      => 'POST',
            'headers'     => array(
                'Content-Type' => 'application/json',
            ),
            'body'        => wp_json_encode( $body ),
            'timeout'     => 20,
            'data_format' => 'body',
        );

        $response = wp_remote_post( $endpoint, $args );

        return self::parse_response( $response );
    }

    /**
     * Call License Server /check
     */
    public static function check_license( $license_key, $domain, $product_slug ) {
        $endpoint = trailingslashit( SP_LICENSE_SERVER_URL ) . 'wp-json/splm/v1/check';

        $body = array(
            'license_key'  => $license_key,
            'domain'       => $domain,
            'product_slug' => $product_slug,
        );

        $args = array(
            'method'      => 'POST',
            'headers'     => array(
                'Content-Type' => 'application/json',
            ),
            'body'        => wp_json_encode( $body ),
            'timeout'     => 20,
            'data_format' => 'body',
        );

        $response = wp_remote_post( $endpoint, $args );

        return self::parse_response( $response );
    }

    /**
     * Call License Server /deactivate
     */
    public static function deactivate_license( $license_key, $activation_id ) {
        $endpoint = trailingslashit( SP_LICENSE_SERVER_URL ) . 'wp-json/splm/v1/deactivate';

        $body = array(
            'license_key'   => $license_key,
            'activation_id' => (int) $activation_id,
        );

        $args = array(
            'method'      => 'POST',
            'headers'     => array(
                'Content-Type' => 'application/json',
            ),
            'body'        => wp_json_encode( $body ),
            'timeout'     => 20,
            'data_format' => 'body',
        );

        $response = wp_remote_post( $endpoint, $args );

        return self::parse_response( $response );
    }

    /**
     * Call License Server /domain-change-request
     */
    public static function domain_change_request( $license_key, $current_domain, $new_domain, $contact_number ) {
        $endpoint = trailingslashit( SP_LICENSE_SERVER_URL ) . 'wp-json/splm/v1/domain-change-request';

        $body = array(
            'license_key'    => $license_key,
            'current_domain' => $current_domain,
            'new_domain'     => $new_domain,
            'contact_number' => $contact_number,
        );

        $args = array(
            'method'      => 'POST',
            'headers'     => array(
                'Content-Type' => 'application/json',
            ),
            'body'        => wp_json_encode( $body ),
            'timeout'     => 20,
            'data_format' => 'body',
        );

        $response = wp_remote_post( $endpoint, $args );

        return self::parse_response( $response );
    }
}
