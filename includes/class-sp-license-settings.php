<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SP_License_Settings {

    /**
     * Register main and submenu pages.
     */
    public function register_menu() {

        // Always show main menu
        add_menu_page(
            __( 'StorePilot Pro', 'storepilot-pro' ),
            __( 'StorePilot Pro', 'storepilot-pro' ),
            'manage_options',
            'storepilot-pro',
            array( $this, 'render_main_page' ),
            'dashicons-admin-generic',
            56
        );

        // Always show License menu
        add_submenu_page(
            'storepilot-pro',
            __( 'License', 'storepilot-pro' ),
            __( 'License', 'storepilot-pro' ),
            'manage_options',
            'storepilot-pro-license',
            array( $this, 'render_license_page' )
        );

        // 🔒 Show other menus ONLY if license is valid
        if ( function_exists( 'sp_is_license_valid' ) && sp_is_license_valid() ) {

            add_submenu_page(
                'storepilot-pro',
                __( 'Features', 'storepilot-pro' ),
                __( 'Features', 'storepilot-pro' ),
                'manage_options',
                'storepilot-pro-features',
                array( $this, 'render_features_page' )
            );

            // future menus will come here
            // Settings, Courier, Reports, etc.
        }

        // Handle feature toggle save
        add_action( 'admin_init', array( $this, 'save_feature_settings' ) );
    }

    /**
     * Render the main dashboard page.
     */
    public function render_main_page() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'StorePilot Pro', 'storepilot-pro' ); ?></h1>
            <p><?php esc_html_e( 'Welcome to StorePilot Pro. Manage plugin settings and modules from here.', 'storepilot-pro' ); ?></p>
            <p><?php esc_html_e( 'Go to the License page to activate your license.', 'storepilot-pro' ); ?></p>
        </div>
        <?php
    }

    /**
     * Render the license settings page.
     */
    public function render_license_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $message = '';
        $error   = '';

        // Deactivate license
        if ( isset( $_POST['sp_deactivate_license'] ) && check_admin_referer( 'sp_deactivate_license_action', 'sp_deactivate_license_nonce' ) ) {
            $license_data = sp_get_license_data();

            if ( ! empty( $license_data['license_key'] ) && ! empty( $license_data['activation_id'] ) ) {
                $result = SP_License_API_Client::deactivate_license(
                    $license_data['license_key'],
                    $license_data['activation_id']
                );

                if ( is_wp_error( $result ) ) {
                    $error = $result->get_error_message();
                } else {
                    $data                  = sp_get_license_data();
                    $data['status']        = 'deactivated';
                    $data['activation_id'] = '';
                    $data['last_checked']  = current_time( 'mysql' );
                    sp_update_license_data( $data );

                    $message = __( 'License deactivated successfully.', 'storepilot-pro' );
                }
            } else {
                $error = __( 'No active license found to deactivate.', 'storepilot-pro' );
            }
        }

        // Save & Activate license
        if ( isset( $_POST['sp_save_license'] ) && check_admin_referer( 'sp_save_license_action', 'sp_save_license_nonce' ) ) {
            $license_key = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';
            $secret_key  = isset( $_POST['secret_key'] ) ? sanitize_text_field( wp_unslash( $_POST['secret_key'] ) ) : '';

            if ( empty( $license_key ) || empty( $secret_key ) ) {
                $error = __( 'License key and Secret key are required.', 'storepilot-pro' );
            } else {
                $domain   = sp_get_site_domain();
                $response = SP_License_API_Client::activate_license(
                    $license_key,
                    $secret_key,
                    $domain,
                    SP_PRODUCT_SLUG
                );

                if ( is_wp_error( $response ) ) {
                    // Show full server message (with support info)
                    $error = $response->get_error_message();

                    // Try to update local status from error text
                    $license_data  = sp_get_license_data();
                    $mapped_status = $this->map_status_from_error_message( $error );
                    if ( $mapped_status ) {
                        $license_data['status']       = $mapped_status;
                        $license_data['last_checked'] = current_time( 'mysql' );
                        sp_update_license_data( $license_data );
                    }
                } else {
                    if ( isset( $response['success'] ) && $response['success'] && ! empty( $response['data'] ) ) {
                        $data = $response['data'];

                        // Activate success – save extended data
                        $license_data = array(
                            'license_key'    => $license_key,
                            'secret_key'     => $secret_key,
                            'activation_id'  => isset( $data['activation_id'] ) ? $data['activation_id'] : '',
                            'status'         => isset( $data['status'] ) ? $data['status'] : 'active',
                            'expires_at'     => isset( $data['expires_at'] ) ? $data['expires_at'] : '',
                            'last_checked'   => current_time( 'mysql' ),
                            'package_name'   => isset( $data['package_name'] ) ? $data['package_name'] : '',
                            'primary_domain' => isset( $data['domain'] ) ? $data['domain'] : '',
                            'category'       => isset( $data['category'] ) ? $data['category'] : '',
                            'max_domains'    => isset( $data['max_domains'] ) ? (int) $data['max_domains'] : 0,
                        );

                        sp_update_license_data( $license_data );

                        $message = __( 'License activated successfully.', 'storepilot-pro' );
                    } else {
                        if ( isset( $response['message'] ) ) {
                            $error = $response['message'];
                        } else {
                            $error = __( 'Could not activate license. Please try again.', 'storepilot-pro' );
                        }
                    }
                }
            }
        }

        // Refresh Status (manual check)
        if ( isset( $_POST['sp_refresh_status'] ) && check_admin_referer( 'sp_refresh_status_action', 'sp_refresh_status_nonce' ) ) {
            $license_data = sp_get_license_data();

            if ( empty( $license_data['license_key'] ) ) {
                $error = __( 'No license key found to refresh.', 'storepilot-pro' );
            } else {
                $domain   = sp_get_site_domain();
                $response = SP_License_API_Client::check_license(
                    $license_data['license_key'],
                    $domain,
                    SP_PRODUCT_SLUG
                );

                if ( is_wp_error( $response ) ) {
                    // Show full server message (with support info)
                    $error = $response->get_error_message();

                    // Map error → local status (expired/cancelled/blocked/etc.)
                    $license_data  = sp_get_license_data();
                    $mapped_status = $this->map_status_from_error_message( $error );
                    if ( $mapped_status ) {
                        $license_data['status']       = $mapped_status;
                        $license_data['last_checked'] = current_time( 'mysql' );
                        sp_update_license_data( $license_data );
                    }
                } else {
                    if ( isset( $response['success'] ) && $response['success'] && ! empty( $response['data'] ) ) {
                        $data          = $response['data'];
                        $license_data = sp_get_license_data();

                        // If reseller → domain specific status
                        if ( isset( $data['category'] ) && 'reseller' === $data['category'] && isset( $data['status'] ) ) {
                            $license_data['status'] = $data['status']; // domain-specific
                        } else {
                            $license_data['status'] = isset( $data['status'] ) ? $data['status'] : $license_data['status'];
                        }

                        $license_data['expires_at']     = isset( $data['expires_at'] ) ? $data['expires_at'] : ( isset( $license_data['expires_at'] ) ? $license_data['expires_at'] : '' );
                        $license_data['package_name']   = isset( $data['package_name'] ) ? $data['package_name'] : ( isset( $license_data['package_name'] ) ? $license_data['package_name'] : '' );
                        $license_data['primary_domain'] = isset( $data['domain'] ) ? $data['domain'] : ( isset( $license_data['primary_domain'] ) ? $license_data['primary_domain'] : '' );
                        $license_data['category']       = isset( $data['category'] ) ? $data['category'] : ( isset( $license_data['category'] ) ? $license_data['category'] : '' );
                        $license_data['max_domains']    = isset( $data['max_domains'] ) ? (int) $data['max_domains'] : ( isset( $license_data['max_domains'] ) ? $license_data['max_domains'] : 0 );
                        $license_data['last_checked']   = current_time( 'mysql' );

                        sp_update_license_data( $license_data );

                        $message = __( 'License status refreshed successfully.', 'storepilot-pro' );
                    } else {
                        if ( isset( $response['message'] ) ) {
                            $error = $response['message'];
                        } else {
                            $error = __( 'Could not refresh license status. Please try again.', 'storepilot-pro' );
                        }
                    }
                }
            }
        }

        // Domain change request
        if ( isset( $_POST['sp_domain_change_request'] ) && check_admin_referer( 'sp_domain_change_request_action', 'sp_domain_change_request_nonce' ) ) {
            $license_data = sp_get_license_data();

            $current_domain = isset( $_POST['sp_current_domain'] ) ? sanitize_text_field( wp_unslash( $_POST['sp_current_domain'] ) ) : '';
            $new_domain     = isset( $_POST['sp_new_domain'] ) ? sanitize_text_field( wp_unslash( $_POST['sp_new_domain'] ) ) : '';
            $contact_number = isset( $_POST['sp_contact_number'] ) ? sanitize_text_field( wp_unslash( $_POST['sp_contact_number'] ) ) : '';

            if ( empty( $license_data['license_key'] ) ) {
                $error = __( 'No license key found for domain change request.', 'storepilot-pro' );
            } elseif ( empty( $current_domain ) || empty( $new_domain ) ) {
                $error = __( 'Current and new domain are required.', 'storepilot-pro' );
            } else {
                $response = SP_License_API_Client::domain_change_request(
                    $license_data['license_key'],
                    $current_domain,
                    $new_domain,
                    $contact_number
                );

                if ( is_wp_error( $response ) ) {
                    $error = $response->get_error_message();
                } else {
                    if ( isset( $response['success'] ) && $response['success'] ) {
                        $message = __( 'Domain change request submitted successfully. Admin will review your request.', 'storepilot-pro' );
                    } else {
                        if ( isset( $response['message'] ) ) {
                            $error = $response['message'];
                        } else {
                            $error = __( 'Could not submit domain change request. Please try again.', 'storepilot-pro' );
                        }
                    }
                }
            }
        }

        $license_data = sp_get_license_data();

        // CSS for status & layout
        ?>
        <style>
            .sp-license-status-badge {
                display:inline-block;
                padding:3px 8px;
                border-radius:4px;
                font-weight:600;
                font-size:13px;
            }
            .sp-license-status-active {
                background:#e5f8ea;
                color:#1b7f3b;
                border:1px solid #8ad4a5;
            }
            .sp-license-status-expired,
            .sp-license-status-cancelled,
            .sp-license-status-blocked {
                background:#fdecea;
                color:#b3261e;
                border:1px solid #f5a9a4;
            }
            .sp-license-input-copy-wrapper {
                display:flex;
                gap:8px;
                max-width:500px;
            }
            .sp-license-input-copy-wrapper input {
                flex:1;
            }
            .sp-license-domain-request-box {
                margin-top:25px;
                padding:15px;
                border:1px solid #ccd0d4;
                background:#f9fafb;
                max-width:650px;
            }
            .sp-license-domain-request-box h2 {
                margin-top:0;
            }
        </style>

        <div class="wrap">
            <h1><?php esc_html_e( 'StorePilot Pro License', 'storepilot-pro' ); ?></h1>

            <?php if ( ! empty( $message ) ) : ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php echo wp_kses_post( $message ); ?></p>
                </div>
            <?php endif; ?>

            <?php if ( ! empty( $error ) ) : ?>
                <div class="notice notice-error is-dismissible">
                    <p><?php echo wp_kses_post( $error ); ?></p>
                </div>
            <?php endif; ?>

            <form method="post">
                <?php wp_nonce_field( 'sp_save_license_action', 'sp_save_license_nonce' ); ?>

                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="license_key"><?php esc_html_e( 'License Key', 'storepilot-pro' ); ?></label>
                        </th>
                        <td>
                            <div class="sp-license-input-copy-wrapper">
                                <input type="text" name="license_key" id="license_key" class="regular-text"
                                         value="<?php echo esc_attr( isset( $license_data['license_key'] ) ? $license_data['license_key'] : '' ); ?>" />
                                <button type="button" class="button sp-copy-btn" data-target="license_key">
                                    <?php esc_html_e( 'Copy', 'storepilot-pro' ); ?>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="secret_key"><?php esc_html_e( 'Secret Key', 'storepilot-pro' ); ?></label>
                        </th>
                        <td>
                            <div class="sp-license-input-copy-wrapper">
                                <input type="password" name="secret_key" id="secret_key" class="regular-text"
                                         value="<?php echo esc_attr( isset( $license_data['secret_key'] ) ? $license_data['secret_key'] : '' ); ?>" />
                                <button type="button" class="button sp-copy-btn" data-target="secret_key">
                                    <?php esc_html_e( 'Copy', 'storepilot-pro' ); ?>
                                </button>
                            </div>
                        </td>
                    </tr>
                </table>

            <p class="submit">
                <button type="submit" name="sp_save_license" class="button button-primary">
                    <?php esc_html_e( 'Save & Activate License', 'storepilot-pro' ); ?>
                </button>
            </p>
            </form>

            <hr>

            <h2><?php esc_html_e( 'License Status', 'storepilot-pro' ); ?></h2>

            <?php
            $status            = isset( $license_data['status'] ) ? $license_data['status'] : '';
            $status_label      = $status ? $status : __( 'unknown', 'storepilot-pro' );
            $status_css_class = 'sp-license-status-badge ';

            if ( 'active' === $status ) {
                $status_css_class .= 'sp-license-status-active';
            } elseif ( in_array( $status, array( 'expired', 'cancelled', 'blocked', 'inactive', 'deactivated', 'error' ), true ) ) {
                $status_css_class .= 'sp-license-status-blocked';
            } else {
                $status_css_class .= 'sp-license-status-blocked';
            }

            // Determine if this is a reseller license (client side)
            // Prefer explicit category, fallback to max_domains > 1.
            $is_reseller = false;
            if ( ! empty( $license_data['category'] ) && 'reseller' === strtolower( $license_data['category'] ) ) {
                $is_reseller = true;
            } elseif ( ! empty( $license_data['max_domains'] ) && (int) $license_data['max_domains'] > 1 ) {
                $is_reseller = true;
            }
            ?>

            <table class="form-table">
                <tr>
                    <th><?php esc_html_e( 'Status', 'storepilot-pro' ); ?></th>
                    <td>
                        <span class="<?php echo esc_attr( $status_css_class ); ?>">
                            <?php echo esc_html( ucfirst( $status_label ) ); ?>
                        </span>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Plan', 'storepilot-pro' ); ?></th>
                    <td><?php echo esc_html( isset( $license_data['package_name'] ) ? $license_data['package_name'] : '' ); ?></td>
                </tr>

                <?php if ( ! $is_reseller ) : ?>
                <tr>
                    <th><?php esc_html_e( 'Active Domain', 'storepilot-pro' ); ?></th>
                    <td><?php echo esc_html( isset( $license_data['primary_domain'] ) ? $license_data['primary_domain'] : '' ); ?></td>
                </tr>
                <?php endif; ?>

                <tr>
                    <th><?php esc_html_e( 'Expires At', 'storepilot-pro' ); ?></th>
                    <td><?php echo esc_html( isset( $license_data['expires_at'] ) ? $license_data['expires_at'] : '' ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Last Checked', 'storepilot-pro' ); ?></th>
                    <td><?php echo esc_html( isset( $license_data['last_checked'] ) ? $license_data['last_checked'] : '' ); ?></td>
                </tr>
            </table>

            <?php
            // Show countdown block if expires_at present and status active
            $expires_at_raw = ! empty( $license_data['expires_at'] ) ? $license_data['expires_at'] : '';
            $license_status  = isset( $license_data['status'] ) ? $license_data['status'] : '';
            ?>
            <?php if ( ! empty( $expires_at_raw ) && 'active' === $license_status ) : ?>
                <div id="sp-license-countdown" style="margin-top:18px; padding:12px; border:1px solid #e1e1e1; display:inline-block; border-radius:6px;">
                    <strong><?php esc_html_e( 'License Expires In:', 'storepilot-pro' ); ?></strong>
                    <div id="sp-countdown-timer" style="font-size:16px; margin-top:6px;">Calculating...</div>
                    <div id="sp-countdown-expire" style="font-size:12px; color:#666; margin-top:6px;">
                        <?php esc_html_e( 'Expires at (local):', 'storepilot-pro' ); ?> <span id="sp-countdown-expire-text"></span>
                    </div>
                </div>
            <?php elseif ( empty( $expires_at_raw ) ) : ?>
                <div style="margin-top:18px; padding:12px; border:1px solid #e1e1e1; display:inline-block; border-radius:6px;">
                    <strong><?php esc_html_e( 'This is a Lifetime license — no expiry.', 'storepilot-pro' ); ?></strong>
                </div>
            <?php endif; ?>

            <?php if ( ! empty( $expires_at_raw ) && 'active' !== $license_status ) : ?>
                <div style="margin-top:12px;">
                    <strong style="color:#b3261e;"><?php esc_html_e( 'License Expired or Inactive', 'storepilot-pro' ); ?></strong>
                    <p>
                        <a class="button button-primary" href="<?php echo esc_url( trailingslashit( SP_LICENSE_SERVER_URL ) . 'step/store-pilot-pro-checkout/?email=' . urlencode( isset( $license_data['license_key'] ) ? $license_data['license_key'] : '' ) ); ?>">
                            <?php esc_html_e( 'Renew Now', 'storepilot-pro' ); ?>
                        </a>
                    </p>
                </div>
            <?php endif; ?>

            <script>
            (function(){
                // If there's an expiry timestamp (UTC Y-m-d H:i:s), convert to JS Date in UTC and show countdown in user's local timezone.
                var expiresAt = "<?php echo esc_js( $expires_at_raw ); ?>";
                if ( expiresAt ) {
                    // assume expiresAt is 'Y-m-d H:i:s' in UTC — convert to ISO string with Z
                    var iso = expiresAt.replace(' ', 'T') + 'Z';
                    var expireDate = new Date(iso);

                    // Display local expire string
                    var expireText = expireDate.toLocaleString();
                    var expireTextEl = document.getElementById('sp-countdown-expire-text');
                    if ( expireTextEl ) {
                        expireTextEl.textContent = expireText;
                    }

                    var timerEl = document.getElementById('sp-countdown-timer');
                    if ( timerEl ) {
                        function updateTimer() {
                            var now = new Date();
                            var diff = expireDate.getTime() - now.getTime();
                            if ( diff <= 0 ) {
                                timerEl.textContent = 'License Expired';
                                // show Renew Now button if not already shown
                                // replace content with Renew button
                                var parent = timerEl.parentNode;
                                // append Renew button
                                var link = document.createElement('a');
                                link.className = 'button button-primary';
                                link.href = '<?php echo esc_js( trailingslashit( SP_LICENSE_SERVER_URL ) . "step/store-pilot-pro-checkout/?email=" . urlencode( isset( $license_data['license_key'] ) ? $license_data['license_key'] : '' ) ); ?>';
                                link.textContent = 'Renew Now';
                                var br = document.createElement('div');
                                br.style.marginTop = '8px';
                                br.appendChild(link);
                                if (!parent.querySelector('.sp-renew-btn')) {
                                    link.classList.add('sp-renew-btn');
                                    parent.appendChild(br);
                                }
                                clearInterval(window.spCountdownInterval);
                                return;
                            }
                            var seconds = Math.floor( (diff/1000) % 60 );
                            var minutes = Math.floor( (diff/1000/60) % 60 );
                            var hours   = Math.floor( (diff/(1000*60*60)) % 24 );
                            var days    = Math.floor( diff/(1000*60*60*24) );

                            timerEl.textContent = days + ' Days : ' + hours + ' Hours : ' + minutes + ' Minutes : ' + seconds + ' Seconds';
                        }
                        updateTimer();
                        window.spCountdownInterval = setInterval(updateTimer, 1000);
                    }
                }
            })();
            </script>

            <form method="post" style="margin-top:10px; display:inline-block;">
                <?php wp_nonce_field( 'sp_refresh_status_action', 'sp_refresh_status_nonce' ); ?>
                <button type="submit" name="sp_refresh_status" class="button">
                    <?php esc_html_e( 'Refresh Status', 'storepilot-pro' ); ?>
                </button>
            </form>

            <?php if ( ! empty( $license_data['license_key'] ) && ! empty( $license_data['activation_id'] ) ) : ?>
                <form method="post" style="margin-top:10px; display:inline-block; margin-left:10px;">
                    <?php wp_nonce_field( 'sp_deactivate_license_action', 'sp_deactivate_license_nonce' ); ?>
                    <button type="submit" name="sp_deactivate_license" class="button button-secondary">
                        <?php esc_html_e( 'Deactivate License', 'storepilot-pro' ); ?>
                    </button>
                </form>
            <?php endif; ?>

            <?php
            // Domain change request section – only if license exists
            $current_domain_for_request = ! empty( $license_data['primary_domain'] )
                ? $license_data['primary_domain']
                : sp_get_site_domain();
            ?>
            <?php if ( ! empty( $license_data['license_key'] ) ) : ?>
                <div class="sp-license-domain-request-box">
                    <h2><?php esc_html_e( 'Domain Change Request', 'storepilot-pro' ); ?></h2>
                    <p><?php esc_html_e( 'If you need to move your license to a new domain, you can request a domain reset from the admin.', 'storepilot-pro' ); ?></p>

                    <form method="post">
                        <?php wp_nonce_field( 'sp_domain_change_request_action', 'sp_domain_change_request_nonce' ); ?>

                        <table class="form-table">
                            <tr>
                                <th><label for="sp_current_domain"><?php esc_html_e( 'Current Domain', 'storepilot-pro' ); ?></label></th>
                                <td>
                                    <input type="text" id="sp_current_domain" name="sp_current_domain" class="regular-text"
                                             value="<?php echo esc_attr( $current_domain_for_request ); ?>" />
                                </td>
                            </tr>
                            <tr>
                                <th><label for="sp_new_domain"><?php esc_html_e( 'New Domain', 'storepilot-pro' ); ?></label></th>
                                <td>
                                    <input type="text" id="sp_new_domain" name="sp_new_domain" class="regular-text"
                                             placeholder="newdomain.com or https://newdomain.com" />
                                </td>
                            </tr>
                            <tr>
                                <th><label for="sp_contact_number"><?php esc_html_e( 'Contact Number (WhatsApp)', 'storepilot-pro' ); ?></label></th>
                                <td>
                                    <input type="text" id="sp_contact_number" name="sp_contact_number" class="regular-text"
                                             placeholder="+8801XXXXXXXXX" />
                                </td>
                            </tr>
                        </table>

                        <p class="submit">
                            <button type="submit" name="sp_domain_change_request" class="button button-secondary">
                                <?php esc_html_e( 'Request Domain Change', 'storepilot-pro' ); ?>
                            </button>
                        </p>
                    </form>

                    <p style="font-size:13px; color:#555; margin-top:10px;">
                        <?php
                        printf(
                            esc_html__( 'Note: Your request will be reviewed by the admin. You can also contact support directly at Phone: %1$s, Email: %2$s.', 'storepilot-pro' ),
                            esc_html( SPLM_SUPPORT_PHONE ),
                            esc_html( SPLM_SUPPORT_EMAIL )
                        );
                        ?>
                    </p>
                </div>
            <?php endif; ?>
        </div>

        <script>
        (function() {
            function copyToClipboard(selector) {
                var input = document.getElementById(selector);
                if (!input) return;

                var value = input.value;
                if (!value) return;

                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(value).then(function() {
                        alert('Copied successfully.');
                    }).catch(function() {
                        fallbackCopy(input);
                    });
                } else {
                    fallbackCopy(input);
                }
            }

            function fallbackCopy(input) {
                input.select();
                input.setSelectionRange(0, 99999);
                try {
                    document.execCommand('copy');
                    alert('Copied successfully.');
                } catch (e) {
                    alert('Could not copy. Please select and copy manually.');
                }
            }

            var buttons = document.querySelectorAll('.sp-copy-btn');
            buttons.forEach(function(btn) {
                btn.addEventListener('click', function() {
                    var target = btn.getAttribute('data-target');
                    if (target) {
                        copyToClipboard(target);
                    }
                });
            });
        })();
        </script>
        <?php
    }

    /**
     * Render Feature Toggle Page
     */
    public function render_features_page() {

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // Extra safety: license must be active
        if ( ! function_exists( 'sp_is_license_valid' ) || ! sp_is_license_valid() ) {
            echo '<div class="notice notice-error"><p>' .
                esc_html__( 'Please activate your license to manage features.', 'storepilot-pro' ) .
                '</p></div>';
            return;
        }

        $features = array(
            'checkout_ux'      => __( 'Checkout & Admin UX', 'storepilot-pro' ),
            'courier_hub'      => __( 'Courier Hub', 'storepilot-pro' ),
            'incomplete_orders' => __( 'Incomplete Orders', 'storepilot-pro' ),
            'risk_engine'      => __( 'Risk Engine', 'storepilot-pro' ),
            'invoice_manager'  => __( 'Invoice & Labels', 'storepilot-pro' ),
            'dashboard_reports' => __( 'Dashboard & Reports', 'storepilot-pro' ),
        );

        $options = get_option( 'sp_pro_feature_flags', array() );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'StorePilot Pro – Feature Management', 'storepilot-pro' ); ?></h1>

            <form method="post">
                <?php wp_nonce_field( 'sp_save_features_action', 'sp_save_features_nonce' ); ?>

                <table class="form-table">
                    <?php foreach ( $features as $key => $label ) : ?>
                        <tr>
                            <th scope="row"><?php echo esc_html( $label ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox"
                                             name="sp_features[<?php echo esc_attr( $key ); ?>]"
                                             value="1"
                                             <?php checked( ! empty( $options[ $key ] ) ); ?> />
                                    <?php esc_html_e( 'Enable', 'storepilot-pro' ); ?>
                                </label>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>

                <?php submit_button( __( 'Save Features', 'storepilot-pro' ) ); ?>
            </form>
        </div>
        <?php
    }

    /**
     * Save feature toggle settings
     */
    public function save_feature_settings() {

        if ( ! isset( $_POST['sp_save_features_nonce'] ) ) {
            return;
        }

        if ( ! wp_verify_nonce( $_POST['sp_save_features_nonce'], 'sp_save_features_action' ) ) {
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $features = isset( $_POST['sp_features'] ) ? (array) $_POST['sp_features'] : array();
        $clean    = array();

        foreach ( $features as $key => $value ) {
            $clean[ sanitize_key( $key ) ] = 1;
        }

        update_option( 'sp_pro_feature_flags', $clean );
    }

    /**
     * Map server error message → local status string
     * so that UI status badge matches real condition.
     */
    protected function map_status_from_error_message( $message ) {
        if ( empty( $message ) ) {
            return '';
        }

        // Strip tags & lowercase for easier matching
        $plain = strtolower( wp_strip_all_tags( (string) $message ) );

        // --- Per-domain messages (highest priority) ---

        // "This license has been cancelled for this domain..."
        if ( false !== strpos( $plain, 'has been cancelled for this domain' ) ) {
            return 'cancelled';
        }

        // "This license is blocked for this domain..."
        if ( false !== strpos( $plain, 'is blocked for this domain' ) ) {
            return 'blocked';
        }

        // --- Global / old messages ---

        // License level cancelled
        if ( false !== strpos( $plain, 'has been cancelled' ) ) {
            return 'cancelled';
        }

        // Old style: "temporarily blocked"
        if ( false !== strpos( $plain, 'temporarily blocked' ) ) {
            return 'blocked';
        }

        if ( false !== strpos( $plain, 'has expired' ) ) {
            return 'expired';
        }

        if ( false !== strpos( $plain, 'is not active' ) ) {
            return 'inactive';
        }

        if ( false !== strpos( $plain, 'locked to another domain' ) ) {
            // domain lock error
            return 'error';
        }

        if ( false !== strpos( $plain, 'active on another domain' ) ) {
            return 'error';
        }

        if ( false !== strpos( $plain, 'activation not found' ) ) {
            return 'error';
        }

        if ( false !== strpos( $plain, 'license not found' ) ) {
            return 'error';
        }

        return '';
    }
}