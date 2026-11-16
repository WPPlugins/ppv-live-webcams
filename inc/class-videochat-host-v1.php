<?php
/** Shared, additive videochat host contract. Keep the three host copies identical. */
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'VWS_Videochat_Host_V1', false ) ) {
final class VWS_Videochat_Host_V1 {

	private static $hosts = array();
	private static $selected = array();

	private static function label( $context, $key ) {
		$labels = call_user_func( $context['labels_callback'] );
		return $labels[ $key ];
	}

	public static function register( $context ) {
		self::$hosts[ $context['host_slug'] ] = $context;
	}

	/** Defaults only: callers overlay stored values afterwards. No option writes. */
	public static function defaults( $defaults, $context ) {
		$filtered = apply_filters( 'videowhisper_videochat_defaults_v1', $defaults, $context );
		if ( ! is_array( $filtered ) ) {
			return $defaults;
		}
		foreach ( $defaults as $key => $value ) {
			if ( array_key_exists( $key, $filtered ) && gettype( $value ) === gettype( $filtered[ $key ] ) ) {
				$defaults[ $key ] = $filtered[ $key ];
			}
		}
		return $defaults;
	}

	private static function namespaced( $id ) {
		return is_string( $id ) && (bool) preg_match( '/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/D', $id );
	}

	public static function tabs( $context ) {
		$tabs = apply_filters( 'videowhisper_videochat_settings_tabs_v1', array(), $context );
		$valid = array();
		foreach ( is_array( $tabs ) ? $tabs : array() as $id => $tab ) {
			if ( self::namespaced( $id ) && is_array( $tab ) && is_string( $tab['label'] ?? null ) && current_user_can( 'manage_options' ) && current_user_can( $tab['capability'] ?? 'manage_options' ) ) {
				$valid[ $id ] = $tab;
			}
		}
		return $valid;
	}

	public static function schema( $context, $tab ) {
		$fields = apply_filters( 'videowhisper_videochat_settings_schema_v1', array(), $context );
		$valid = array();
		foreach ( is_array( $fields ) ? $fields : array() as $id => $field ) {
			if ( ! self::namespaced( $id ) || ! is_array( $field ) || ( $field['tab'] ?? '' ) !== $tab || ! is_string( $field['label'] ?? null ) ) {
				continue;
			}
			if ( in_array( $field['type'] ?? '', array( 'string', 'integer', 'number', 'boolean', 'select' ), true ) && current_user_can( 'manage_options' ) && current_user_can( $field['capability'] ?? 'manage_options' ) ) {
				$valid[ $id ] = $field;
			}
		}
		return $valid;
	}

	private static function option_name( $context ) {
		return 'vw_videochat_extensions_' . $context['host_slug'];
	}

	public static function values( $context, $tab ) {
		$stored = get_option( self::option_name( $context ), array() );
		$values = array();
		foreach ( self::schema( $context, $tab ) as $id => $field ) {
			$values[ $id ] = is_array( $stored ) && array_key_exists( $id, $stored ) ? $stored[ $id ] : ( $field['default'] ?? '' );
		}
		return $values;
	}

	/** Validate the complete submission before writing; preserve other tabs/providers. */
	public static function save( $context, $tab, $input, $nonce ) {
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, 'vw_videochat_v1:' . $context['host_slug'] . ':' . $tab ) || ! in_array( $tab, $context['settings_tabs'], true ) && ! isset( self::tabs( $context )[ $tab ] ) ) {
			return new WP_Error( 'videochat_forbidden', self::label( $context, 'denied' ) );
		}
		$schema = self::schema( $context, $tab );
		if ( ! is_array( $input ) || array_diff_key( $input, $schema ) ) {
			return new WP_Error( 'videochat_fields', self::label( $context, 'invalid' ) );
		}
		$next = array();
		foreach ( $input as $id => $raw ) {
			$field = $schema[ $id ];
			if ( ! is_scalar( $raw ) || is_bool( $raw ) ) {
				return new WP_Error( 'videochat_shape', self::label( $context, 'invalid' ) );
			}
			$type = $field['type'];
			if ( 'boolean' === $type ) {
				if ( ! in_array( (string) $raw, array( '0', '1' ), true ) ) {
					return new WP_Error( 'videochat_boolean', self::label( $context, 'invalid' ) );
				}
				$value = '1' === (string) $raw;
			} elseif ( 'integer' === $type || 'number' === $type ) {
				if ( ! is_numeric( $raw ) || ! is_finite( (float) $raw ) || ( 'integer' === $type && (float) $raw !== (float) (int) $raw ) || (float) $raw < ( $field['min'] ?? -PHP_INT_MAX ) || (float) $raw > ( $field['max'] ?? PHP_INT_MAX ) ) {
					return new WP_Error( 'videochat_range', self::label( $context, 'invalid' ) );
				}
				$value = 'integer' === $type ? (int) $raw : (float) $raw;
			} else {
				$value = sanitize_text_field( (string) $raw );
				if ( strlen( $value ) > ( $field['max_length'] ?? 1000 ) || ( 'select' === $type && ! array_key_exists( $value, $field['choices'] ?? array() ) ) ) {
					return new WP_Error( 'videochat_value', self::label( $context, 'invalid' ) );
				}
			}
			if ( isset( $field['sanitize_callback'] ) && is_callable( $field['sanitize_callback'] ) ) {
				$value = call_user_func( $field['sanitize_callback'], $value, $context );
			}
			// Extension sanitizers must still satisfy the declared storage schema.
			$valid_type = 'boolean' === $type ? is_bool( $value ) : ( 'integer' === $type ? is_int( $value ) : ( 'number' === $type ? is_int( $value ) || is_float( $value ) : is_string( $value ) ) );
			if ( ! $valid_type || ( in_array( $type, array( 'integer', 'number' ), true ) && ( ! is_finite( (float) $value ) || $value < ( $field['min'] ?? -PHP_INT_MAX ) || $value > ( $field['max'] ?? PHP_INT_MAX ) ) ) || ( is_string( $value ) && ( strlen( $value ) > ( $field['max_length'] ?? 1000 ) || sanitize_text_field( $value ) !== $value ) ) || ( 'select' === $type && ! array_key_exists( $value, $field['choices'] ?? array() ) ) ) {
				return new WP_Error( 'videochat_sanitizer', self::label( $context, 'invalid' ) );
			}
			if ( ! is_scalar( $value ) || isset( $field['validate_callback'] ) && ( ! is_callable( $field['validate_callback'] ) || true !== call_user_func( $field['validate_callback'], $value, $context ) ) ) {
				return new WP_Error( 'videochat_validation', self::label( $context, 'invalid' ) );
			}
			$next[ $id ] = $value;
		}
		$stored = get_option( self::option_name( $context ), array() );
		update_option( self::option_name( $context ), array_replace( is_array( $stored ) ? $stored : array(), $next ), false );
		return true;
	}

	public static function handle_save() {
		$slug = isset( $_POST['host'] ) && is_string( $_POST['host'] ) ? sanitize_key( wp_unslash( $_POST['host'] ) ) : '';
		$context = self::$hosts[ $slug ] ?? null;
		if ( ! $context ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		$tab = isset( $_POST['tab'] ) && is_string( $_POST['tab'] ) ? sanitize_text_field( wp_unslash( $_POST['tab'] ) ) : '';
		$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, 'vw_videochat_v1:' . $context['host_slug'] . ':' . $tab ) ) {
			wp_die( esc_html( self::label( $context, 'denied' ) ), '', array( 'response' => 403 ) );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- save() rejects unknown keys/shapes and sanitizes each value by its registered type before any write.
		$result = self::save( $context, $tab, wp_unslash( $_POST['videochat_fields'] ?? array() ), $nonce );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => $context['settings_page'], 'tab' => $tab ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function nav( $context, $active ) {
		foreach ( self::tabs( $context ) as $id => $tab ) {
			echo '<a class="nav-tab ' . ( $active === $id ? 'nav-tab-active' : '' ) . '" href="' . esc_url( add_query_arg( array( 'page' => $context['settings_page'], 'tab' => $id ), admin_url( 'admin.php' ) ) ) . '">' . esc_html( $tab['label'] ) . '</a>';
		}
	}

	/** Separate form/nonce avoids forwarding extension POSTs into legacy option saves. */
	public static function section( $context, $tab ) {
		if ( ! current_user_can( 'manage_options' ) || ! in_array( $tab, $context['settings_tabs'], true ) && ! isset( self::tabs( $context )[ $tab ] ) ) {
			return;
		}
		$fields = self::schema( $context, $tab );
		$values = self::values( $context, $tab );
		if ( $fields ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><h2>' . esc_html( self::label( $context, 'settings' ) ) . '</h2><input type="hidden" name="action" value="vw_videochat_settings_v1"><input type="hidden" name="host" value="' . esc_attr( $context['host_slug'] ) . '"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
			wp_nonce_field( 'vw_videochat_v1:' . $context['host_slug'] . ':' . $tab );
			foreach ( $fields as $id => $field ) {
				echo '<p><label for="vwvc-' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label> ';
				$name = 'videochat_fields[' . $id . ']';
				if ( 'select' === $field['type'] || 'boolean' === $field['type'] ) {
					$choices = 'boolean' === $field['type'] ? array( '0' => self::label( $context, 'no' ), '1' => self::label( $context, 'yes' ) ) : ( $field['choices'] ?? array() );
					echo '<select id="vwvc-' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
					foreach ( $choices as $value => $label ) {
						echo '<option value="' . esc_attr( $value ) . '" ' . selected( (string) ( 'boolean' === $field['type'] ? (int) $values[ $id ] : $values[ $id ] ), (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
					}
					echo '</select>';
				} else {
					echo '<input id="vwvc-' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" type="text" value="' . esc_attr( $values[ $id ] ) . '">';
				}
				echo '</p>';
			}
			submit_button();
			echo '</form>';
		}
		do_action( 'videowhisper_videochat_settings_section_v1', $context, $tab, $values );
	}

	/** Extensions cannot replace host auth, room, billing, permission or media policy. */
	public static function config( $context ) {
		$value = apply_filters( 'videowhisper_videochat_app_config_v1', array(), $context );
		if ( ! is_array( $value ) ) {
			return array();
		}
		$value = array_filter( $value, function ( $key ) { return self::namespaced( $key ); }, ARRAY_FILTER_USE_KEY );
		$json = wp_json_encode( $value );
		return is_string( $json ) && strlen( $json ) <= 16384 ? json_decode( $json, true ) : array();
	}

	/** Resolve a local, compatible provider atomically; invalid manifests fall back. */
	public static function assets( $context, $builtin ) {
		$key = $context['host_slug'] . ':' . $context['app_family'];
		if ( isset( self::$selected[ $key ] ) ) {
			return self::$selected[ $key ];
		}
		$providers = apply_filters( 'videowhisper_videochat_app_providers_v1', array(), $context );
		$providers = is_array( $providers ) ? array_filter( $providers, 'is_array' ) : array();
		uasort( $providers, function ( $a, $b ) { return (int) ( $b['priority'] ?? 0 ) <=> (int) ( $a['priority'] ?? 0 ); } );
		foreach ( $providers as $id => $provider ) {
			if ( ! self::namespaced( $id ) ) {
				continue;
			}
			$provider = apply_filters( 'videowhisper_videochat_app_assets_v1', $provider, $context, $id );
			if ( ! is_array( $provider ) || ( $provider['contract'] ?? null ) !== 1 || ( $provider['family'] ?? '' ) !== $context['app_family'] || ! isset( $provider['hosts'][ $context['host_slug'] ] ) ) {
				continue;
			}
			$range = $provider['hosts'][ $context['host_slug'] ];
			if ( ! is_array( $range ) || empty( $range['min'] ) || ! is_string( $range['min'] ) || isset( $range['max'] ) && ! is_string( $range['max'] ) || version_compare( $context['host_version'], $range['min'], '<' ) || ! empty( $range['max'] ) && version_compare( $context['host_version'], $range['max'], '>' ) ) {
				continue;
			}
			$assets = self::manifest( $provider, $context );
			if ( $assets ) {
				$assets['provider'] = $id;
				return self::$selected[ $key ] = $assets;
			}
		}
		$builtin['provider'] = 'builtin';
		return self::$selected[ $key ] = $builtin;
	}

	private static function manifest( $provider, $context ) {
		if ( ! is_array( $provider ) || empty( $provider['plugin_file'] ) || ! is_string( $provider['plugin_file'] ) || ! is_file( $provider['plugin_file'] ) || empty( $provider['scripts'] ) || ! is_array( $provider['scripts'] ) || ! is_array( $provider['styles'] ?? array() ) || ( $provider['format'] ?? '' ) !== ( 'webrtc' === $context['app_family'] ? 'module' : 'classic' ) ) {
			return false;
		}
		// A provider is an installed local plugin, never an arbitrary remote runtime.
		if ( ! str_starts_with( wp_normalize_path( $provider['plugin_file'] ), wp_normalize_path( WP_PLUGIN_DIR ) . '/' ) || str_contains( wp_normalize_path( $provider['plugin_file'] ), '/../' ) || 'php' !== pathinfo( $provider['plugin_file'], PATHINFO_EXTENSION ) || ( 'webrtc' === $context['app_family'] && count( $provider['scripts'] ) !== 1 ) ) {
			return false;
		}
		$root = realpath( dirname( $provider['plugin_file'] ) );
		$assets = array( 'scripts' => array(), 'styles' => array(), 'format' => $provider['format'] );
		foreach ( array( 'scripts' => 'js', 'styles' => 'css' ) as $kind => $extension ) {
			foreach ( $provider[ $kind ] ?? array() as $relative => $sha256 ) {
				if ( ! is_string( $relative ) || ! preg_match( '/^[a-zA-Z0-9_\/-][a-zA-Z0-9_.\/-]*\.' . $extension . '$/D', $relative ) || str_contains( $relative, '..' ) || '/' === $relative[0] || ! is_string( $sha256 ) || ! preg_match( '/^[a-f0-9]{64}$/D', $sha256 ) ) {
					return false;
				}
				$file = realpath( $root . '/' . $relative );
				if ( ! $file || ! str_starts_with( $file, $root . DIRECTORY_SEPARATOR ) || ! is_file( $file ) || ! hash_equals( $sha256, hash_file( 'sha256', $file ) ) ) {
					return false;
				}
				$assets[ $kind ][] = array( 'url' => plugins_url( $relative, $provider['plugin_file'] ), 'version' => substr( $sha256, 0, 16 ) );
			}
		}
		return $assets;
	}

	public static function enqueue( $context, $builtin, $handle ) {
		$assets = self::assets( $context, $builtin );
		foreach ( array( 'styles', 'scripts' ) as $kind ) {
			$previous = array();
			$count = count( $assets[ $kind ] );
			foreach ( $assets[ $kind ] as $i => $asset ) {
				$name = $i === $count - 1 ? $handle : $handle . '-' . $kind . '-' . $i;
				if ( 'styles' === $kind ) {
					wp_enqueue_style( $name, $asset['url'], $previous, $asset['version'] );
				} else {
					wp_enqueue_script( $name, $asset['url'], $previous, $asset['version'], true );
				}
				$previous = array( $name );
			}
		}
		do_action( 'videowhisper_videochat_app_enqueued_v1', $context, $assets['provider'], $handle );
		return $assets['provider'];
	}
}
add_action( 'admin_post_vw_videochat_settings_v1', array( 'VWS_Videochat_Host_V1', 'handle_save' ) );
}
