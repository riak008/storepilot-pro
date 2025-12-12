<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Simple update-checker that queries server REST API and injects update into WP update system.
 * This is a minimal implementation — you can replace with plugin-update-checker library later.
 */
class SP_Pro_Update_Checker {

    protected static $server_endpoint = 'https://impactpointdigital.net/wp-json/splm/v1/releases?plugin_slug=storepilot-pro';
    protected static $download_endpoint = 'https://impactpointdigital.net/wp-json/splm/v1/releases/download';

    public static function init() {
        add_filter( 'site_transient_update_plugins', array( __CLASS__, 'check_for_update' ) );
        add_filter( 'plugins_api', array( __CLASS__, 'plugins_api_info' ), 10, 3 );
    }

    public static function check_for_update( $transient ) {
        if ( empty( $transient->checked ) ) {
            return $transient;
        }

        $response = wp_remote_get( self::$server_endpoint, array( 'timeout' => 15 ) );
        if ( is_wp_error( $response ) ) {
            return $transient;
        }

        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );
        if ( empty( $data ) || ! is_array( $data ) ) {
            return $transient;
        }

        // data[0] is latest release (server returns ordered list)
        $latest = $data[0];
        if ( empty( $latest['version'] ) ) {
            return $transient;
        }

        $plugin_file = 'storepilot-pro/storepilot-pro.php'; // CHANGE to your plugin main plugin file path relative to plugins/
        $current_version = '';
        if ( isset( $transient->checked[ $plugin_file ] ) ) {
            $current_version = $transient->checked[ $plugin_file ];
        } else {
            // fallback try to read plugin data
            $pd = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_file );
            $current_version = $pd['Version'] ?? '';
        }

        if ( version_compare( $latest['version'], $current_version, '>' ) ) {
            // prepare package (download) url
            $package = $latest['download_url'];
            // If release is restricted, we may need to pass license key as parameter — fetch from options if stored on client
            $license_key = get_option( 'sp_pro_license_key', '' );
            $domain = home_url();

            if ( ! empty( $license_key ) ) {
                $package = add_query_arg( array( 'release_id' => $latest['id'], 'license_key' => $license_key, 'domain' => rawurlencode( $domain ) ), rtrim( $latest['download_url'], '?' ) );
            } else {
                // try public download (if server published as public)
                $package = add_query_arg( array( 'release_id' => $latest['id'] ), rtrim( $latest['download_url'], '?' ) );
            }

            $obj = new stdClass();
            $obj->slug = 'storepilot-pro';
            $obj->plugin = $plugin_file;
            $obj->new_version = $latest['version'];
            $obj->url = home_url();
            $obj->package = $package;
            $transient->response[ $plugin_file ] = $obj;
        }

        return $transient;
    }

    /**
     * Provide plugin info on "View details" in WP update dialog
     */
    public static function plugins_api_info( $res, $action, $args ) {
        if ( isset( $args->slug ) && $args->slug === 'storepilot-pro' ) {
            $response = wp_remote_get( self::$server_endpoint, array( 'timeout' => 15 ) );
            if ( is_wp_error( $response ) ) {
                return $res;
            }
            $data = json_decode( wp_remote_retrieve_body( $response ), true );
            if ( empty( $data ) || ! is_array( $data ) ) {
                return $res;
            }
            $latest = $data[0];

            $info = new stdClass();
            $info->name = 'StorePilot Pro';
            $info->slug = 'storepilot-pro';
            $info->version = $latest['version'];
            $info->tested = get_bloginfo( 'version' );
            $info->requires = '5.0';
            $info->sections = array(
                'changelog' => $latest['changelog'] ?? '',
            );
            $info->download_link = $latest['download_url'];
            return $info;
        }
        return $res;
    }
}

SP_Pro_Update_Checker::init();
