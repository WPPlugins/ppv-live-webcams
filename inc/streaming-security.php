<?php
namespace VideoWhisper\LiveWebcams;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Migration for accounts already connected by the site's administrator. */
trait StreamingSecurity {
    static function streamingSecurityConfig() {
        return array(
            'option' => 'VWliveWebcamsOptions', 'state' => 'vmls_streaming_security_202610',
            'action' => 'vmls_streaming_security', 'client' => 'ppv-live-webcams',
            'label' => 'PPV Live Webcams', 'page' => 'live-webcams&tab=videowhisper',
            'save_handler' => 'vmls_vws_remote_save', 'stream' => 'vmls_stream', 'notify' => 'vmls_notify',
        );
    }

    static function streamingSecurityProperties() {
        $properties = array( 'loginURL' => admin_url( 'admin-ajax.php?action=vmls_webcamapp_login' ) );
        
        $config = self::streamingSecurityConfig();
        foreach ( array( 'streamUrl' => 'stream', 'notifyUrl' => 'notify' ) as $key => $field ) {
            if ( $config[ $field ] ) { $properties[ $key ] = admin_url( 'admin-ajax.php?action=' . $config[ $field ] ); }
        }
        return $properties;
    }

    static function streamingSecurityHooks() {
        add_action( 'admin_init', array( __CLASS__, 'streamingSecurityAdminInit' ) );
        add_action( 'admin_notices', array( __CLASS__, 'streamingSecurityNotice' ) );
        $config = self::streamingSecurityConfig();
        add_action( 'wp_ajax_' . $config['action'], array( __CLASS__, 'streamingSecurityAjax' ) );
    }

    static function streamingSecurityState() {
        $config = self::streamingSecurityConfig();
        $state = get_option( $config['state'], array() );
        $state = is_array( $state ) ? $state : array();
        // Drop obsolete acknowledgement fields from earlier local update builds.
        if ( isset( $state['legacy_token'] ) || isset( $state['rotation_ack'] ) ) {
            unset( $state['legacy_token'], $state['rotation_ack'] );
            update_option( $config['state'], $state, false );
        }
        return $state;
    }

    static function streamingSecurityAdminInit() {
        if ( ! current_user_can( 'manage_options' ) || wp_doing_ajax() || wp_doing_cron() ) { return; }
        $config = self::streamingSecurityConfig();
        // Action handlers validate their own POST nonce before any remote work.
        if ( ( $_REQUEST['action'] ?? '' ) === $config['action'] ) { return; }
        self::streamingSecuritySync();
    }

    /** Send only derived callbacks; never trust request-supplied callback URLs. */
    static function streamingSecuritySync( $force = false, $allow_replace = false ) {
        if ( ! current_user_can( 'manage_options' ) ) { return array(); }
        $config = self::streamingSecurityConfig();
        $options = self::getOptions();
        $state = self::streamingSecurityState();
        if ( empty( $options['vwsToken'] ) ) { return $state; }
        $properties = self::streamingSecurityProperties();
        $remote = untrailingslashit( $options['vwsRemoteURL'] ?? '' );
        if ( ! $remote ) { $remote = 'https://consult.videowhisper.com'; }
        $target = hash( 'sha256', wp_json_encode( array( $remote, $options['vwsAccount'] ?? '', $options['vwsToken'], $options['vwsAccountToken'] ?? '', (int) ( $options['vwsContactId'] ?? 0 ), $properties ) ) );
        if ( ( $state['target'] ?? '' ) === $target && ! $force ) {
            if ( time() - ( $state['attempted'] ?? 0 ) < ( 'confirmed' === ( $state['status'] ?? '' ) ? 5 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS ) ) { return $state; }
        }
        $lock = $config['state'] . '_lock';
        $started = (int) get_option( $lock, 0 );
        if ( $started && $started < time() - 120 ) { delete_option( $lock ); }
        if ( ! add_option( $lock, time(), '', false ) ) { return $state; }
        try {
            $state['target'] = $target;
            $state['attempted'] = time();
            $state['updated'] = array();
            $state['pushed'] = array();
            $state['retrieved'] = array();
            $state['missing'] = array_keys( $properties );
            $state['status'] = 'manual';
            if ( empty( $options['vwsAccountToken'] ) || empty( $options['vwsContactId'] ) ) { return self::streamingSecurityStore( $state ); }
            if ( ! hash_equals( (string) $options['vwsToken'], (string) $options['vwsAccountToken'] ) ) {
                $state['status'] = 'token_mismatch';
                return self::streamingSecurityStore( $state );
            }
            if ( 'https' !== wp_parse_url( $remote, PHP_URL_SCHEME ) && 'local' !== wp_get_environment_type() ) {
                $state['status'] = 'https_required';
                return self::streamingSecurityStore( $state );
            }
            $payload = array(
                'token' => $options['vwsAccountToken'], 'client_plugin' => $config['client'],
                'client_site_url' => home_url(), 'client_site' => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
            );
            $read = self::streamingSecurityRequest( $remote, 'settings', $payload );
            if ( is_wp_error( $read ) || ! isset( $read['settings'] ) || ! is_array( $read['settings'] ) ) {
                $state['status'] = 'unavailable';
                return self::streamingSecurityStore( $state );
            }
            $settings = $read['settings'];
            $state['retrieved'] = array_values( array_filter( array_keys( $settings ), static function ( $key ) { return is_string( $key ) && preg_match( '/^[A-Za-z][A-Za-z0-9_]{0,63}$/', $key ); } ) );
            if ( ! empty( $settings['vwsAccount'] ) && $settings['vwsAccount'] !== ( $options['vwsAccount'] ?? '' ) ) {
                $state['status'] = 'account_mismatch';
                return self::streamingSecurityStore( $state );
            }
            $fingerprints = is_array( $read['callback_fingerprints'] ?? null ) ? $read['callback_fingerprints'] : array();
            $all_confirmed = true;
            foreach ( $properties as $key => $value ) {
                $matches = ( isset( $settings[ $key ] ) && $settings[ $key ] === $value ) || ( isset( $fingerprints[ $key ] ) && hash( 'sha256', $value ) === $fingerprints[ $key ] );
                if ( ! $matches ) { $all_confirmed = false; }
            }
            if ( $all_confirmed && ! $allow_replace ) {
                $state['updated'] = array_keys( $properties ); $state['missing'] = array(); $state['status'] = 'confirmed';
                return self::streamingSecurityStore( $state );
            }
            if ( ! $allow_replace ) {
                // Existing stream/notify callbacks identify the app/site that owns this account.
                foreach ( array( 'streamUrl' => $config['stream'], 'notifyUrl' => $config['notify'] ) as $key => $action ) {
                    if ( ! $action ) { continue; }
                    $expected = $action ? admin_url( 'admin-ajax.php?action=' . $action ) : '';
                    if ( ! empty( $settings[ $key ] ) && $settings[ $key ] !== $expected ) {
                        $state['status'] = 'shared';
                        return self::streamingSecurityStore( $state );
                    }
                }
                foreach ( $properties as $key => $value ) {
                    // Broadcast may replace only its known legacy token-only inventory URL.
                    $legacy = 'restreamURL' === $key && ( $settings[ $key ] ?? '' ) === admin_url( 'admin-ajax.php?action=vwls_restream' );
                    if ( ( ! empty( $settings[ $key ] ) && $settings[ $key ] !== $value && ! $legacy ) || ( isset( $fingerprints[ $key ] ) && $fingerprints[ $key ] !== hash( 'sha256', $value ) && ! $legacy ) ) {
                        $state['status'] = 'shared';
                        return self::streamingSecurityStore( $state );
                    }
                }
                // Do not let two active plugins on this site silently overwrite one validator.
                foreach ( array( 'VWliveStreaming' => 'VWliveStreamingOptions', 'VWliveWebcams' => 'VWliveWebcamsOptions', 'VWvideoChat' => 'VWvideoChatOptions' ) as $class => $option_key ) {
                    $other = get_option( $option_key, array() );
                    $other_remote = untrailingslashit( $other['vwsRemoteURL'] ?? '' ) ?: 'https://consult.videowhisper.com';
                    if ( ( $state['manual_selection'] ?? '' ) !== $target && $other_remote === $remote && $option_key !== $config['option'] && class_exists( $class ) && ! empty( $other['vwsToken'] ) && hash_equals( (string) $options['vwsToken'], (string) $other['vwsToken'] ) ) {
                        $state['status'] = 'shared';
                        return self::streamingSecurityStore( $state );
                    }
                }
            }
            // Public callbacks can migrate even when an older CRM cannot safely accept private URLs.
            $push_properties = $properties;
            $private_blocked = isset( $properties['restreamURL'] ) && true !== ( $read['private_callback_push'] ?? false );
            if ( $private_blocked ) { unset( $push_properties['restreamURL'] ); }
            $payload['properties'] = $push_properties;
            $result = self::streamingSecurityRequest( $remote, 'push', $payload );
            $state['status'] = 'unavailable';
            if ( ! is_wp_error( $result ) ) {
                foreach ( $properties as $key => $value ) {
                    if ( isset( $push_properties[ $key ], $result['updated'][ $key ] ) && $value === $result['updated'][ $key ] ) { $state['pushed'][] = $key; }
                    if ( ( isset( $push_properties[ $key ], $result['updated'][ $key ] ) && $value === $result['updated'][ $key ] ) || ( 'restreamURL' === $key && ( ( isset( $settings[ $key ] ) && $value === $settings[ $key ] ) || ( isset( $fingerprints[ $key ] ) && hash( 'sha256', $value ) === $fingerprints[ $key ] ) ) ) ) { $state['updated'][] = $key; }
                }
                $state['missing'] = array_values( array_diff( array_keys( $properties ), $state['updated'] ) );
                $state['status'] = ! $state['missing'] ? 'confirmed' : ( $private_blocked ? 'provider_upgrade' : 'partial' );
            }
            if ( $allow_replace && in_array( 'loginURL', $state['pushed'], true ) ) {
                $state['manual_selection'] = $target;
                self::streamingSecurityInvalidateOtherSelections( $options );
            }
            return self::streamingSecurityStore( $state );
        } finally { delete_option( $lock ); }
    }

    static function streamingSecurityRequest( $remote, $endpoint, $payload ) {
        $response = wp_safe_remote_post( $remote . '/wp-json/video-live-support/v1/remote/' . $endpoint, array(
            'timeout' => 8, 'redirection' => 0,
            'headers' => array( 'Content-Type' => 'application/json; charset=UTF-8' ), 'body' => wp_json_encode( $payload ),
        ) );
        if ( is_wp_error( $response ) ) { return new \WP_Error( 'callback_sync', __( 'CRM unavailable.', 'ppv-live-webcams' ) ); }
        $code = wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        // Never persist/echo remote error bodies, which may contain credentials.
        return $code >= 200 && $code < 300 && is_array( $body ) ? $body : new \WP_Error( 'callback_sync', __( 'CRM rejected the request.', 'ppv-live-webcams' ) );
    }

    static function streamingSecurityStore( $state ) {
        $config = self::streamingSecurityConfig();
        update_option( $config['state'], $state, false );
        return $state;
    }

    static function streamingSecurityMessage( $state ) {
        if ( 'provider_upgrade' === ( $state['status'] ?? '' ) && ! self::streamingSecurityNeedsAction( $state ) ) {
            return __( 'Login callbacks are configured. Private restream callback setup can be completed in Restream settings when you add a source.', 'ppv-live-webcams' );
        }
        switch ( $state['status'] ?? '' ) {
            case 'confirmed': return __( 'Callback URLs are up to date.', 'ppv-live-webcams' );
            case 'partial': return sprintf( /* translators: %s: comma-separated list of property names or settings reported by the CRM */ __( 'CRM did not confirm: %s. Ask the provider to allow these exact property names in Remote Connect accepted properties, then retry; alternatively have the provider copy the generated URLs from plugin settings and reload account configuration.', 'ppv-live-webcams' ), implode( ', ', $state['missing'] ) );
            case 'shared': return __( 'This account is configured for another plugin/site, or its shared callback selection could not be confirmed. This may prevent the features of this plugin from working. Use Update Settings or Sync Account in the VideoWhisper settings for this plugin to apply its callbacks. Automatic updates leave the existing selection unchanged.', 'ppv-live-webcams' );
            case 'provider_upgrade': return sprintf( /* translators: %s: comma-separated list of property names or settings reported by the CRM */ __( 'Callback settings still need attention: %s. For private restream setup, ask the provider to update its CRM or configure the Restream URL from these settings directly. Allow any other missing callback properties, then check callbacks again.', 'ppv-live-webcams' ), implode( ', ', $state['missing'] ) );
            case 'account_mismatch': return __( 'The CRM returned a different account name. Reconnect/reselect the intended account before applying callbacks.', 'ppv-live-webcams' );
            case 'token_mismatch': return __( 'The local streaming token and connected-account token differ. Reconnect/reselect the account to import its current token, then retry callback setup.', 'ppv-live-webcams' );
            case 'https_required': return __( 'Automatic callback setup requires an HTTPS CRM URL. Correct the connection URL or ask the provider to configure callbacks manually.', 'ppv-live-webcams' );
            case 'manual': return __( 'This account uses manual configuration. Connected accounts can update callbacks automatically; manual accounts can use the URLs provided in these settings.', 'ppv-live-webcams' );
            case 'unavailable': return __( 'Callback setup could not be verified. Check the connection and retry. If it still fails, ask the provider to check the account callbacks and reload account configuration.', 'ppv-live-webcams' );
            default: return __( 'Callback setup has not been checked. Use Update Settings in the VideoWhisper section for a connected account, or configure the supplied URLs manually.', 'ppv-live-webcams' );
        }
    }

    static function streamingSecurityAjax() {
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_send_json_error( __( 'POST required.', 'ppv-live-webcams' ), 405 ); }
        check_ajax_referer( 'vws_remote_connect', '_wpnonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( __( 'Permission denied.', 'ppv-live-webcams' ), 403 ); }
        if ( 'sync' === ( $_POST['operation'] ?? '' ) ) { self::streamingSecurityImportAccount(); return; }
        $state = self::streamingSecuritySync( ! empty( $_POST['force'] ), ! empty( $_POST['apply_callbacks'] ) );
        $response = array( 'updated' => array_fill_keys( $state['updated'] ?? array(), true ), 'message' => self::streamingSecurityMessage( $state ), 'needs_action' => self::streamingSecurityNeedsAction( $state ), 'retrieved_keys' => $state['retrieved'] ?? array(), 'imported_keys' => array(), 'pushed_properties' => $state['pushed'] ?? array() );
        if ( self::streamingSecurityNeedsAction( $state ) ) { $response['warning'] = self::streamingSecurityMessage( $state ); }
        wp_send_json( $response );
    }

    /** Refresh the account through the configured CRM, then reuse its existing import handler. */
    static function streamingSecurityImportAccount() {
        $config = self::streamingSecurityConfig();
        $options = self::getOptions();
        if ( empty( $options['vwsAccountToken'] ) || empty( $options['vwsContactId'] ) ) { wp_send_json_error( array( 'message' => __( 'Connect an account before syncing.', 'ppv-live-webcams' ) ), 400 ); }
        $remote = untrailingslashit( $options['vwsRemoteURL'] ?? '' );
        if ( ! $remote ) { $remote = 'https://consult.videowhisper.com'; }
        if ( 'https' !== wp_parse_url( $remote, PHP_URL_SCHEME ) && 'local' !== wp_get_environment_type() ) { wp_send_json_error( array( 'message' => __( 'Use an HTTPS CRM URL before syncing.', 'ppv-live-webcams' ) ), 400 ); }
        $payload = array( 'token' => $options['vwsAccountToken'], 'client_plugin' => $config['client'], 'client_site_url' => home_url(), 'client_site' => (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
        if ( ! empty( $options['vwsRemoteToken'] ) ) { $payload['contact_id'] = (int) $options['vwsContactId']; $payload['remote_token'] = $options['vwsRemoteToken']; }
        $read = self::streamingSecurityRequest( $remote, 'settings', $payload );
        if ( is_wp_error( $read ) || empty( $read['settings'] ) || ! is_array( $read['settings'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Account settings could not be retrieved. Check the connection or sign in again, then retry.', 'ppv-live-webcams' ) ), 502 );
        }
        // These values came from the configured CRM, not from browser-supplied settings.
        $_POST = array( '_wpnonce' => $_POST['_wpnonce'] ?? '' );
        $_POST['settings'] = wp_slash( wp_json_encode( $read['settings'] ) );
        $_POST['token'] = wp_slash( $options['vwsAccountToken'] );
        $_POST['contact_id'] = (int) $options['vwsContactId'];
        $_POST['sync_time'] = (int) ( $read['sync_time'] ?? time() );
        if ( isset( $read['remote_token_expires'] ) ) { $_POST['remote_token_expires'] = (int) $read['remote_token_expires']; }
        if ( ! empty( $read['account'] ) ) { $_POST['account_info'] = wp_slash( wp_json_encode( $read['account'] ) ); }
        $_POST['selected_app'] = $options['videoCallApp'] ?? 'html5videochat';
        $handler = $config['save_handler'];
        self::$handler();
    }

    static function streamingSecurityInvalidateOtherSelections( $options ) {
        foreach ( array( 'VWliveStreaming', 'VWliveWebcams', 'VWvideoChat' ) as $class ) {
            if ( __CLASS__ === $class || ! class_exists( $class ) || ! method_exists( $class, 'streamingSecurityConfig' ) ) { continue; }
            $other_config = $class::streamingSecurityConfig();
            $other_options = get_option( $other_config['option'], array() );
            $other_remote = untrailingslashit( $other_options['vwsRemoteURL'] ?? '' ) ?: 'https://consult.videowhisper.com';
            $remote = untrailingslashit( $options['vwsRemoteURL'] ?? '' ) ?: 'https://consult.videowhisper.com';
            if ( $other_remote !== $remote || empty( $other_options['vwsToken'] ) || ! hash_equals( (string) $options['vwsToken'], (string) $other_options['vwsToken'] ) ) { continue; }
            $other = $class::streamingSecurityState();
            $other['status'] = 'shared'; $other['missing'] = array( 'loginURL' );
            $other['attempted'] = time(); $other['updated'] = array(); $other['pushed'] = array();
            unset( $other['manual_selection'] );
            update_option( $other_config['state'], $other, false );
        }
    }

    /** Only actionable setup failures produce notices; manual/healthy setups stay quiet. */
    static function streamingSecurityNeedsAction( $state ) {
        if ( ! in_array( $state['status'] ?? '', array( 'partial', 'shared', 'provider_upgrade', 'account_mismatch', 'token_mismatch', 'https_required', 'unavailable' ), true ) ) { return false; }
        if ( ( $state['missing'] ?? array() ) === array( 'restreamURL' ) && method_exists( __CLASS__, 'restreamCallbackURL' ) ) {
            $options = self::getOptions();
            // A private inventory callback is not required until a published source exists.
            $sources = get_posts( array( 'post_type' => $options['custom_post'] ?? 'channel', 'post_status' => 'publish', 'posts_per_page' => 1,
                'fields' => 'ids', 'meta_key' => 'vw_ipCamera', 'meta_value' => '', 'meta_compare' => '!=', 'no_found_rows' => true ) );
            if ( ! $sources ) { return false; }
        }
        return true;
    }

    static function streamingSecurityNotice() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $config = self::streamingSecurityConfig();
        $options = self::getOptions();
        if ( empty( $options['vwsToken'] ) ) { return; }
        $state = self::streamingSecurityState();
        if ( ! self::streamingSecurityNeedsAction( $state ) ) { return; }
        $screen = get_current_screen();
        $on_settings = isset( $_GET['page'] ) && sanitize_text_field( wp_unslash( $_GET['page'] ) ) === strtok( $config['page'], '&' );
        $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
        if ( $on_settings && in_array( $tab, array( 'videowhisper', 'webcamapp', 'restream' ), true ) ) { return; }
        if ( ! $on_settings && ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) ) { return; }
        echo '<div class="notice notice-warning vw-streaming-security-notice"><p><strong>' . esc_html( $config['label'] ) . ' — ' . esc_html__( 'Callback setup needs attention', 'ppv-live-webcams' ) . '</strong></p><p>' . esc_html( self::streamingSecurityMessage( $state ) ) . '</p><p><a href="' . esc_url( admin_url( 'admin.php?page=' . $config['page'] . '#vws-account-actions' ) ) . '">' . esc_html__( 'Open connection settings', 'ppv-live-webcams' ) . '</a></p></div>';
    }

    /** Inline status in the relevant settings section, without nesting another form. */
    static function streamingSecuritySettings( $section = 'connection' ) {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $options = self::getOptions();
        if ( empty( $options['vwsToken'] ) ) { return; }
        $config = self::streamingSecurityConfig();
        $state = self::streamingSecurityState();
        $id = $config['action'] . '-' . sanitize_key( $section );
        $attention = self::streamingSecurityNeedsAction( $state );
        echo '<div class="vw-streaming-callback-settings" id="' . esc_attr( $id ) . '"><h4>' . esc_html__( 'Streaming callbacks', 'ppv-live-webcams' ) . '</h4><p class="vw-streaming-callback-status' . ( $attention ? ' notice notice-warning inline' : '' ) . '" role="status">' . esc_html( self::streamingSecurityMessage( $state ) ) . '</p>';
        $settings_page = strtok( $config['page'], '&' );
        echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . $settings_page . '&tab=webcamapp' ) ) . '">' . esc_html__( 'Login validation settings', 'ppv-live-webcams' ) . '</a>';
        if ( method_exists( __CLASS__, 'restreamCallbackURL' ) ) {
            echo ' &middot; <a href="' . esc_url( admin_url( 'admin.php?page=' . $settings_page . '&tab=restream' ) ) . '">' . esc_html__( 'Restream settings', 'ppv-live-webcams' ) . '</a>';
        }
        echo '</p>';
        if ( ! empty( $options['vwsAccountToken'] ) && ! empty( $options['vwsContactId'] ) ) {
            if ( 'connection' !== $section ) {
                echo '<p><button type="button" class="button vw-streaming-callback-update">' . esc_html__( 'Apply this plugin configuration', 'ppv-live-webcams' ) . '</button></p><p class="description">' . esc_html__( 'Replaces callback URLs for the connected account with this plugin configuration. Other plugins/sites sharing the account may need their callbacks selected again when reused.', 'ppv-live-webcams' ) . '</p>';
            }
            $request = array( 'panelId' => $id, 'section' => $section, 'url' => admin_url( 'admin-ajax.php' ), 'action' => $config['action'], 'nonce' => wp_create_nonce( 'vws_remote_connect' ),
                'labels' => array( 'attention' => __( 'The callback update needs attention. See the status above.', 'ppv-live-webcams' ), 'error' => __( 'The operation could not be completed. Reload this page and retry, or reconnect the account.', 'ppv-live-webcams' ),
                    'working' => __( 'Updating…', 'ppv-live-webcams' ), 'applied' => __( 'Callback update completed. Local server settings were not imported.', 'ppv-live-webcams' ),
                    'synced' => __( 'Account settings imported and callback update completed. Reload the page to view imported values.', 'ppv-live-webcams' ),
                    'retrieved' => __( 'Retrieved', 'ppv-live-webcams' ), 'imported' => __( 'Imported locally', 'ppv-live-webcams' ), 'pushed' => __( 'Pushed to CRM', 'ppv-live-webcams' ),
                    'none' => __( 'none', 'ppv-live-webcams' ), 'settings' => __( 'settings', 'ppv-live-webcams' ), 'names' => __( 'Show setting names', 'ppv-live-webcams' ) ) );
            $handle = $config['action'] . '-settings';
            wp_enqueue_script( $handle, plugin_dir_url( dirname( __FILE__ ) ) . 'static/admin/streaming-settings.js', array(), (string) filemtime( dirname( __DIR__ ) . '/static/admin/streaming-settings.js' ), true );
            wp_add_inline_script( $handle, 'window.vwStreamingSettings=window.vwStreamingSettings||[];window.vwStreamingSettings.push(' . wp_json_encode( $request, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ');', 'before' );
        }
        echo '</div>';
    }
}
