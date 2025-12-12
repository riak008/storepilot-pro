<?php
/**
 * Simple plugin updater for StorePilot Pro client plugin
 *
 * Usage:
 * 1) Put this file inside your client plugin folder.
 * 2) Edit the $plugin_file variable to match your plugin main file path (folder/file.php).
 * 3) Edit $update_server to point to your server REST endpoint:
 *    e.g. https://impactpointdigital.net/wp-json/splm/v1/plugin-update
 * 4) Include this file from your plugin main file (require_once).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SP_Plugin_Updater {

    protected $plugin_file;
    protected $update_server;

    public function __construct( $plugin_file, $update_server ) {
        $this->plugin_file = $plugin_file; // e.g. storepilot-pro/storepilot-pro.php
        $this->update_server = $update_server; // e.g. https://impactpointdigital.net/wp-json/splm/v1/plugin-update
        add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'check_for_update' ) );
        add_filter( 'plugins_api', array( $this, 'plugin_api_info' ), 10, 3 );
        // optional: allow download of custom packages - not always needed
        add_filter( 'upgrader_pre_download', array( $this, 'maybe_allow_download' ), 10, 4 );
    }

    /**
     * Check server for update metadata and inject into transient
     */
    public function check_for_update( $transient ) {
        if ( empty( $transient ) ) return $transient;

        // If no plugins data yet, return
        if ( ! isset( $transient->checked ) || empty( $transient->checked ) ) {
            return $transient;
        }

        // Build request
        $url = add_query_arg( 'plugin', rawurlencode( $this->plugin_file ), $this->update_server );
        // optionally include current version for server logic
        $current = isset( $transient->checked[ $this->plugin_file ] ) ? $transient->checked[ $this->plugin_file ] : '';

        $response = wp_remote_get( $url, array( 'timeout' => 15 ) );
        if ( is_wp_error( $response ) ) {
            return $transient;
        }

        $body = wp_remote_retrieve_body( $response );
        if ( empty( $body ) ) return $transient;

        $meta = json_decode( $body, true );
        if ( empty( $meta ) || empty( $meta['new_version'] ) ) {
            return $transient;
        }

        // compare versions
        $remote_version = $meta['new_version'];
        if ( version_compare( $remote_version, $current, '>' ) ) {
            // create plugin response object
            $obj = new stdClass();
            $obj->slug = dirname( $this->plugin_file );
            $obj->plugin = $this->plugin_file;
            $obj->new_version = $remote_version;
            $obj->package = $meta['package'];
            $obj->tested = isset( $meta['tested'] ) ? $meta['tested'] : '';
            $obj->last_updated = isset( $meta['last_updated'] ) ? $meta['last_updated'] : '';
            $obj->sections = isset( $meta['sections'] ) ? $meta['sections'] : array();
            // Add entry so WP shows update
            $transient->response[ $this->plugin_file ] = $obj;
        }

        return $transient;
    }

    /**
     * Provide plugin info (API popup)
     */
    public function plugin_api_info( $res, $action, $args ) {
        if ( ! isset( $args->slug ) ) {
            return $res;
        }

        if ( $args->slug !== dirname( $this->plugin_file ) ) {
            return $res;
        }

        // request server metadata
        $url = add_query_arg( 'plugin', rawurlencode( $this->plugin_file ), $this->update_server );
        $response = wp_remote_get( $url, array( 'timeout' => 15 ) );
        if ( is_wp_error( $response ) ) {
            return $res;
        }
        $meta = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( empty( $meta ) ) return $res;

        $info = new stdClass();
        $info->name = isset( $meta['name'] ) ? $meta['name'] : $args->slug;
        $info->slug = dirname( $this->plugin_file );
        $info->version = $meta['new_version'];
        $info->tested = isset( $meta['tested'] ) ? $meta['tested'] : '';
        $info->requires = isset( $meta['requires'] ) ? $meta['requires'] : '';
        $info->last_updated = isset( $meta['last_updated'] ) ? $meta['last_updated'] : '';
        $info->sections = isset( $meta['sections'] ) ? $meta['sections'] : array();
        $info->download_link = isset( $meta['package'] ) ? $meta['package'] : '';

        return $info;
    }

    /**
     * Optional: allow downloading from remote package (no auth)
     * This filter can be used to add custom headers or bypass checks.
     */
    public function maybe_allow_download( $reply, $package, $upgrader, $hook_extra ) {
        // If package is our server package, allow
        if ( strpos( $package, 'splm-updates' ) !== false ) {
            // let WP handle normally
            return $reply;
        }
        return $reply;
    }
}

/**
 * === USAGE: Edit values below ===
 *
 * $plugin_file: plugin folder/file.php (the plugin's main file relative path inside plugins dir)
 * $update_server: server REST endpoint (without plugin param) e.g. https://impactpointdigital.net/wp-json/splm/v1/plugin-update
 *
 * Then include this file from your plugin main file: require_once __DIR__ . '/sp-plugin-updates.php';
 * and instantiate:
 * new SP_Plugin_Updater( 'storepilot-pro/storepilot-pro.php', 'https://impactpointdigital.net/wp-json/splm/v1/plugin-update' );
 */

if ( ! function_exists( 'sp_init_plugin_updater' ) ) {
    function sp_init_plugin_updater() {
        // TODO: EDIT these two values to match your plugin & server
        $plugin_file = 'storepilot-pro/storepilot-pro.php'; // <-- change this to your plugin main file relative path
        $update_server = 'https://impactpointdigital.net/wp-json/splm/v1/plugin-update'; // <-- change to your server endpoint

        new SP_Plugin_Updater( $plugin_file, $update_server );
    }
    add_action( 'init', 'sp_init_plugin_updater' );
}
