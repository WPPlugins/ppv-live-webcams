<?php
namespace VideoWhisper\LiveWebcams;

defined( 'ABSPATH' ) || exit;

/** Dedicated marketplace workflow. Managed media is provided by an explicitly qualified host adapter. */
final class Adult_Marketplace {
	const RECIPE = 'adult_marketplace';
	const CONSENT_VERSION = 1;
	const SCHEMA = 'vwppv_adult_schema_v1';
	const ACTION = 'vwppv_adult_action';
	const PAGE = 'vwppv-adult-marketplace';

	public static function register() {
		add_shortcode( 'videowhisper_adult_marketplace', array( self::class, 'directory' ) );
		add_shortcode( 'videowhisper_adult_marketplace_preview', array( self::class, 'preview_directory' ) );
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'submit' ) );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_action( 'template_redirect', array( self::class, 'guard_page' ), 0 );
		add_filter( 'rest_pre_dispatch', array( self::class, 'guard_routes' ), 0, 3 );
		add_action( 'init', array( self::class, 'guard_ajax' ), 0 );
		add_filter( 'wp_sitemaps_post_types', array( self::class, 'guard_sitemaps' ) );
		add_action( 'pre_get_posts', array( self::class, 'guard_public_queries' ) );
		add_filter( 'rest_post_search_query', array( self::class, 'guard_search' ) );
		add_filter( 'pre_do_shortcode_tag', array( self::class, 'guard_shortcodes' ), 10, 2 );
	}

	public static function selected() {
		$state = get_option( Site_Setup::OPTION, array() );
		return self::RECIPE === ( $state['recipe'] ?? '' );
	}

	public static function enforced() {
		return self::selected() && defined( 'VWPPV_ADULT_DEDICATED_SITE' ) && VWPPV_ADULT_DEDICATED_SITE;
	}

	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'vwppv_adult_events';
	}

	private static function install() {
		global $wpdb;
		if ( '1' === get_option( self::SCHEMA ) ) {
			return true;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		$collation = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE $table (
			id bigint unsigned NOT NULL AUTO_INCREMENT,
			record_key varchar(160) NOT NULL,
			revision int unsigned NOT NULL,
			kind varchar(20) NOT NULL,
			record_state varchar(16) NOT NULL DEFAULT '',
			actor bigint unsigned NOT NULL,
			changed_at bigint unsigned NOT NULL,
			payload text NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY record_revision (record_key,revision),
			KEY kind_id (kind,id)
		) $collation;" );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return false;
		}
		update_option( self::SCHEMA, '1', false );
		return true;
	}

	/** One append per record revision. The unique constraint makes stale writes safe across requests. */
	private static function append( $kind, $key, $expected, $payload, $actor ) {
		global $wpdb;
		if ( '1' !== get_option( self::SCHEMA ) || (int) ( self::latest( $key )['revision'] ?? 0 ) !== $expected ) {
			return false;
		}
		$previous = $wpdb->suppress_errors( true );
		try {
			return 1 === $wpdb->insert( self::table(), array(
				'record_key' => $key, 'revision' => $expected + 1, 'kind' => $kind,
				'record_state' => $payload['status'] ?? '', 'actor' => $actor,
				'changed_at' => time(), 'payload' => wp_json_encode( $payload, JSON_THROW_ON_ERROR ),
			), array( '%s', '%d', '%s', '%s', '%d', '%d', '%s' ) );
		} finally {
			$wpdb->suppress_errors( $previous );
		}
	}

	private static function latest( $key ) {
		global $wpdb;
		if ( '1' !== get_option( self::SCHEMA ) ) {
			return array();
		}
		$row = $wpdb->get_row( $wpdb->prepare(
			'SELECT revision,payload FROM %i WHERE record_key=%s ORDER BY revision DESC LIMIT 1', self::table(), $key
		), ARRAY_A );
		return $row ? ( (array) json_decode( $row['payload'], true ) + array( 'revision' => (int) $row['revision'] ) ) : array();
	}

	private static function member( $user ) {
		return $user > 0 && get_userdata( $user ) && ( ! is_multisite() || is_user_member_of_blog( $user ) );
	}

	private static function performer( $user ) {
		$account = self::member( $user ) ? get_userdata( $user ) : false;
		$options = \VWliveWebcams::getOptions();
		return $account && array_intersect( $account->roles, \VWliveWebcams::getRolesPerformer( $options ) );
	}

	private static function moderator() {
		$user = get_current_user_id();
		return self::member( $user ) && ( current_user_can( 'manage_options' ) ||
			\VWliveWebcams::isModerator( $user, \VWliveWebcams::getOptions() ) );
	}

	private static function finance() {
		return self::member( get_current_user_id() ) &&
			( current_user_can( 'manage_options' ) || current_user_can( 'vwppv_reconcile_adult_payouts' ) );
	}

	private static function room( $id ) {
		$post = $id ? get_post( $id ) : null;
		return $post && 'publish' === $post->post_status && '' === $post->post_password &&
			$post->post_type === self::room_type() ? $post : null;
	}

	private static function room_type() {
		return \VWliveWebcams::getOptions()['custom_post'] ?? 'webcam';
	}

	private static function proof_key( $user, $session ) {
		return 'viewer:' . $user . ':' . $session;
	}

	private static function session() {
		$token = wp_get_session_token();
		return $token ? hash_hmac( 'sha256', $token, wp_salt( 'auth' ) ) : '';
	}

	private static function age_policy() {
		$markets = defined( 'VWPPV_ADULT_AGE_MARKETS' ) ? explode( ',', VWPPV_ADULT_AGE_MARKETS ) : array();
		return array_values( array_filter( array_map( 'trim', $markets ), static fn( $v ) => preg_match( '/^[A-Z]{2}$/D', $v ) ) );
	}

	private static function provider() {
		$url = defined( 'VWPPV_ADULT_AGE_START_URL' ) ? VWPPV_ADULT_AGE_START_URL : '';
		$key = defined( 'VWPPV_ADULT_AGE_WEBHOOK_SECRET' ) ? VWPPV_ADULT_AGE_WEBHOOK_SECRET : '';
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? '' ) || empty( $parts['host'] ) ||
			isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) ||
			! is_string( $key ) || strlen( $key ) < 32 || ! self::age_policy() ) {
			return array();
		}
		return array( 'url' => $url, 'secret' => $key );
	}

	public static function viewer() {
		$user = get_current_user_id();
		$session = self::session();
		$proof = self::member( $user ) && $session ? self::latest( self::proof_key( $user, $session ) ) : array();
		return self::provider() && ( $proof['expires'] ?? 0 ) > time() &&
			in_array( $proof['market'] ?? '', self::age_policy(), true );
	}

	public static function routes() {
		register_rest_route( 'vwppv-adult/v1', '/age-result', array(
			'methods' => 'POST', 'permission_callback' => array( self::class, 'signed_result' ),
			'callback' => array( self::class, 'age_result' ),
		) );
	}

	public static function signed_result( $request ) {
		$provider = self::provider();
		$stamp = $request->get_header( 'x-vwppv-age-timestamp' );
		$signature = $request->get_header( 'x-vwppv-age-signature' );
		$body = $request->get_body();
		if ( ! self::selected() || ! $provider || ! $request->is_json_content_type() || strlen( $body ) > 4096 ||
			! preg_match( '/^\d{10}$/D', (string) $stamp ) || abs( time() - (int) $stamp ) > 300 ||
			! preg_match( '/^[a-f0-9]{64}$/D', (string) $signature ) ) {
			return false;
		}
		return hash_equals( hash_hmac( 'sha256', $stamp . '.' . $body, $provider['secret'] ), $signature );
	}

	public static function age_result( $request ) {
		$input = $request->get_json_params();
		$challenge = $input['challenge'] ?? '';
		$market = $input['market'] ?? '';
		$expires = $input['expires_at'] ?? 0;
		if ( ! is_string( $challenge ) || ! preg_match( '/^[a-f0-9]{64}$/D', $challenge ) ||
			( $input['site'] ?? '' ) !== home_url( '/' ) || ! is_bool( $input['eligible'] ?? null ) ||
			! is_string( $market ) || ! preg_match( '/^[A-Z]{2}$/D', $market ) ||
			( $input['eligible'] && ! in_array( $market, self::age_policy(), true ) ) || ! is_int( $expires ) ||
			$expires <= time() || $expires > time() + DAY_IN_SECONDS ) {
			return new \WP_Error( 'vwppv_age_result', __( 'Invalid age assurance result.', 'ppv-live-webcams' ), array( 'status' => 400 ) );
		}
		$key = 'challenge:' . hash( 'sha256', $challenge );
		$record = self::latest( $key );
		if ( 1 !== ( $record['revision'] ?? 0 ) || ( $record['expires'] ?? 0 ) <= time() || ! self::member( $record['user'] ?? 0 ) ||
			! self::append( 'challenge', $key, 1, array( 'status' => 'used' ), 0 ) ) {
			return new \WP_Error( 'vwppv_age_challenge', __( 'Age assurance request is expired or already used.', 'ppv-live-webcams' ), array( 'status' => 409 ) );
		}
		$key = self::proof_key( $record['user'], $record['session'] );
		$prior = self::latest( $key );
		if ( ( $prior['issued'] ?? 0 ) > $record['issued'] || ! self::append( 'viewer', $key, $prior['revision'] ?? 0, array(
			'market' => $market, 'issued' => $record['issued'], 'expires' => $input['eligible'] ? $expires : 0,
		), $record['user'] ) ) {
			return new \WP_Error( 'vwppv_age_save', __( 'Start a fresh age assurance request.', 'ppv-live-webcams' ), array( 'status' => 409 ) );
		}
		if ( ! $input['eligible'] ) {
			do_action( 'videowhisper_ppv_adult_revoke_viewer_v1', $record['user'], $record['session'] );
		}
		return rest_ensure_response( array( 'received' => true ) );
	}

	private static function start_age( $user ) {
		$provider = self::provider();
		$session = self::session();
		if ( ! $provider || ! $session ) {
			return false;
		}
		$challenge = bin2hex( random_bytes( 32 ) );
		if ( ! self::append( 'challenge', 'challenge:' . hash( 'sha256', $challenge ), 0,
			array( 'user' => $user, 'session' => $session, 'issued' => time(), 'expires' => time() + 600 ), $user ) ) {
			return false;
		}
		wp_redirect( add_query_arg( array( 'challenge' => $challenge, 'site' => home_url( '/' ),
			'callback' => rest_url( 'vwppv-adult/v1/age-result' ) ), $provider['url'] ), 303 );
		exit;
	}

	/** This site profile never permits the old room or stream endpoints to issue adult media. */
	public static function guard_page() {
		$post = get_queried_object();
		if ( self::selected() && $post instanceof \WP_Post &&
			has_shortcode( $post->post_content, 'videowhisper_adult_marketplace' ) ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
		}
		if ( self::enforced() && ( is_singular( self::room_type() ) || is_post_type_archive( self::room_type() ) ) ) {
			nocache_headers();
			wp_die( esc_html__( 'Open this room through the approved marketplace directory.', 'ppv-live-webcams' ), '', array( 'response' => 403 ) );
		}
	}

	public static function guard_routes( $response, $server, $request ) {
		if ( self::enforced() ) {
			$type = get_post_type_object( self::room_type() );
			$base = $type && $type->rest_base ? $type->rest_base : self::room_type();
			if ( preg_match( '~^/wp/v2/' . preg_quote( $base, '~' ) . '(?:/|$)~', $request->get_route() ) ) {
				return new \WP_Error( 'vwppv_adult_route', __( 'Use the marketplace directory.', 'ppv-live-webcams' ), array( 'status' => 403 ) );
			}
		}
		return $response;
	}

	public static function guard_ajax() {
		if ( ! self::enforced() || ! wp_doing_ajax() ) {
			return;
		}
		$action = is_string( $_REQUEST['action'] ?? null ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( in_array( $action, array( 'vmls', 'vmls_cams', 'vmls_app', 'vmls_stream', 'vmls_notify',
			'vmls_htmlchat', 'vmls_playlist', 'vmls_webcamapp_config', 'vmls_webcamapp_login', 'vwppv_reading_status' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Use the approved marketplace media route.', 'ppv-live-webcams' ) ), 403 );
		}
	}

	/** Managed adapters must call this before issuing a publish or playback grant. */
	public static function ready_room( $room ) {
		$post = self::room( $room );
		$staff = self::latest( 'coverage' );
		$hold = self::latest( 'suspension:' . $room );
		if ( ! self::enforced() || ! $post || ! self::provider() || ( $staff['expires'] ?? 0 ) <= time() ||
			! empty( $hold['held'] ) ||
			true !== apply_filters( 'videowhisper_ppv_adult_transport_ready_v1', false, $room ) ) {
			return false;
		}
		$people = array_unique( array_merge( array( (int) $post->post_author ), self::latest( 'roster:' . $room )['people'] ?? array() ) );
		foreach ( $people as $person ) {
			$consent = self::latest( 'consent:' . $room . ':' . $person );
			$identity = self::latest( 'approval:' . $person );
			if ( ! self::performer( $person ) || 'approved' !== ( $identity['status'] ?? '' ) ||
				( $identity['expires'] ?? 0 ) <= time() || self::CONSENT_VERSION !== ( $consent['version'] ?? 0 ) ||
				! empty( $consent['withdrawn'] ) ) {
				return false;
			}
		}
		return true;
	}

	public static function admission( $room, $intent ) {
		if ( ! self::ready_room( $room ) ) {
			return false;
		}
		if ( 'view' === $intent ) {
			return self::viewer();
		}
		return 'publish' === $intent && self::participant( self::room( $room ), get_current_user_id() );
	}

	private static function participant( $post, $person ) {
		return $post && ( (int) $post->post_author === $person ||
			in_array( $person, self::latest( 'roster:' . $post->ID )['people'] ?? array(), true ) );
	}

	public static function guard_sitemaps( $types ) {
		if ( self::enforced() ) {
			unset( $types[ self::room_type() ] );
		}
		return $types;
	}

	public static function guard_public_queries( $query ) {
		if ( self::enforced() && ! is_admin() && $query->is_main_query() && ( $query->is_search() || $query->is_feed() ) ) {
			$args = self::guard_search( array( 'post_type' => $query->get( 'post_type' ) ) );
			foreach ( $args as $key => $value ) {
				$query->set( $key, $value );
			}
		}
	}

	public static function guard_search( $args ) {
		if ( ! self::enforced() ) {
			return $args;
		}
		$types = $args['post_type'] ?? array();
		$types = ! $types || 'any' === $types ? get_post_types( array( 'public' => true ) ) : (array) $types;
		$types = array_values( array_diff( $types, array( self::room_type() ) ) );
		if ( ! $types ) {
			$args['post__in'] = array( 0 );
		}
		$args['post_type'] = $types;
		return $args;
	}

	public static function guard_shortcodes( $output, $tag ) {
		if ( self::enforced() && in_array( $tag, array( 'videowhisper_webcams', 'videowhisper_creator_live',
			'videowhisper_cam_calls', 'videowhisper_cam_instant', 'videowhisper_cam_random', 'videowhisper_match',
			'videowhisper_cam_app', 'videowhisper_follow_list', 'videowhisper_videochat', 'videowhisper_camvideo',
			'videowhisper_campreview', 'videowhisper_caminfo', 'videowhisper_camprofile', 'videowhisper_camhls',
			'videowhisper_cammpeg', 'videowhisper_htmlchat', 'videowhisper_cam_webrtc_broadcast',
			'videowhisper_cam_webrtc_playback' ), true ) ) {
			return '<p>' . esc_html__( 'Use the approved marketplace directory.', 'ppv-live-webcams' ) . '</p>';
		}
		return $output;
	}

	private static function field( $key ) {
		return is_string( $_POST[ $key ] ?? null ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	private static function revision( $key ) {
		return (int) ( self::latest( $key )['revision'] ?? 0 );
	}

	private static function reference( $value ) {
		return preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9:_.-]{2,95}$/D', $value );
	}

	public static function submit() {
		$user = get_current_user_id();
		$task = self::field( 'task' );
		if ( ! self::selected() || ! self::member( $user ) ||
			! wp_verify_nonce( self::field( '_wpnonce' ), self::ACTION . ':' . $task ) ) {
			wp_die( esc_html__( 'This action is unavailable.', 'ppv-live-webcams' ), '', array( 'response' => 403 ) );
		}
		$ok = 'install' === $task ? self::install() : self::perform_action( $task, $user );
		if ( ! $ok ) {
			wp_die( esc_html__( 'This action could not be saved. Check the fields, permissions and current record.', 'ppv-live-webcams' ), '', array( 'response' => 409 ) );
		}
		wp_safe_redirect( add_query_arg( 'vwppv_saved', '1', remove_query_arg( 'vwppv_saved', wp_get_referer() ?: home_url( '/' ) ) ), 303 );
		exit;
	}

	private static function perform_action( $task, $user ) {
		$room = absint( self::field( 'room' ) );
		$person = absint( self::field( 'person' ) );
		$state = self::field( 'state' );
		$ref = self::field( 'reference' );
		$detail = self::field( 'detail' );
		$version = absint( self::field( 'revision' ) );
		switch ( $task ) {
			case 'age':
				return self::start_age( $user );
			case 'consent':
				$post = self::room( $room );
				if ( ! $post || ! self::performer( $user ) || ! in_array( $state, array( 'grant', 'withdraw' ), true ) ) {
					return false;
				}
				$key = 'consent:' . $room . ':' . $user;
				$prior = self::latest( $key );
				if ( $version !== ( $prior['revision'] ?? 0 ) ||
					( 'grant' === $state && ( ! self::participant( $post, $user ) || '1' !== self::field( 'confirm' ) ) ) ||
					( 'withdraw' === $state && ( empty( $prior ) || ! empty( $prior['withdrawn'] ) ) ) ) {
					return false;
				}
				$saved = self::append( 'consent', $key, $version, array(
					'room' => $room, 'person' => $user, 'version' => self::CONSENT_VERSION,
					'withdrawn' => 'withdraw' === $state, 'scope' => 'live-only',
				), $user );
				if ( $saved && 'withdraw' === $state ) {
					self::revoke( $room, 'consent_withdrawn' );
				}
				return $saved;
			case 'coverage':
				if ( ! self::moderator() || ! in_array( $state, array( 'open', 'close' ), true ) ||
					! self::append( 'coverage', 'coverage', $version, array(
						'expires' => 'open' === $state ? time() + 2 * HOUR_IN_SECONDS : 0,
					), $user ) ) {
					return false;
				}
				if ( 'close' === $state ) {
					do_action( 'videowhisper_ppv_adult_revoke_marketplace_v1', 'coverage_ended' );
				}
				return true;
			case 'identity':
				if ( ! current_user_can( 'manage_options' ) || ! self::performer( $person ) ||
					! in_array( $state, array( 'approved', 'suspended' ), true ) || ! self::reference( $ref ) ) {
					return false;
				}
				$expires = strtotime( self::field( 'expires' ) . 'T23:59:59Z' );
				if ( 'approved' === $state && ( ! $expires || $expires <= time() || $expires > time() + YEAR_IN_SECONDS ) ) {
					return false;
				}
				if ( ! self::append( 'identity', 'approval:' . $person, $version, array(
					'status' => $state, 'reference' => $ref, 'expires' => 'approved' === $state ? $expires : 0,
				), $user ) ) {
					return false;
				}
				do_action( 'videowhisper_ppv_adult_revoke_person_v1', $person, 'identity_changed' );
				return true;
			case 'roster':
				if ( ! current_user_can( 'manage_options' ) || ! self::room( $room ) ) {
					return false;
				}
				$input = self::field( 'people' );
				if ( '' !== $input && ! preg_match( '/^\d+(?:,\s*\d+){0,7}$/D', $input ) ) {
					return false;
				}
				$people = '' === $input ? array() : array_values( array_unique( array_map( 'absint', explode( ',', $input ) ) ) );
				if ( array_filter( $people, array( self::class, 'performer' ) ) !== $people ||
					! self::append( 'roster', 'roster:' . $room, $version, array( 'people' => $people ), $user ) ) {
					return false;
				}
				self::revoke( $room, 'roster_changed' );
				return true;
			case 'report':
				if ( ! self::room( $room ) || strlen( $detail ) < 4 || strlen( $detail ) > 500 ||
					! self::append( 'report_limit', 'report:' . $user . ':' . intdiv( time(), 60 ), 0, array(), $user ) ) {
					return false;
				}
				return self::append( 'case', 'case:' . wp_generate_uuid4(), 0, array(
					'room' => $room, 'reporter' => $user, 'status' => 'open', 'detail' => $detail,
				), $user );
			case 'moderate':
				$key = self::field( 'record' );
				$case = self::latest( $key );
				if ( ! self::moderator() || ! preg_match( '/^case:[a-f0-9-]{36}$/D', $key ) ||
					empty( $case['room'] ) || $version !== ( $case['revision'] ?? 0 ) || ! in_array( $state, array( 'reviewing', 'held', 'resolved', 'reopened' ), true ) ||
					strlen( $detail ) < 4 || strlen( $detail ) > 500 ) {
					return false;
				}
				$room = (int) $case['room'];
				$hold = 'suspension:' . $room;
				if ( 'held' === $state ) {
					if ( ! self::append( 'suspension', $hold, self::revision( $hold ), array( 'held' => true, 'case' => $key ), $user ) ) {
						return false;
					}
					self::revoke( $room, 'moderator_hold' );
				}
				unset( $case['revision'] );
				$case['status'] = $state;
				$case['decision'] = $detail;
				$case['reviewer'] = $user;
				return self::append( 'case', $key, $version, $case, $user );
			case 'release':
				$key = 'suspension:' . $room;
				return current_user_can( 'manage_options' ) && self::room( $room ) && self::reference( $ref ) &&
					self::append( 'suspension', $key, $version, array( 'held' => false, 'reference' => $ref ), $user );
			case 'reconcile':
				return self::reconcile( $user, absint( self::field( 'payout' ) ), $version, $state, $ref );
		}
		return false;
	}

	private static function revoke( $room, $reason ) {
		do_action( 'videowhisper_ppv_adult_revoke_room_v1', $room, $reason );
	}

	private static function payout( $id ) {
		global $wpdb;
		$record = $id ? $wpdb->get_row( $wpdb->prepare(
			'SELECT id,uid,amount,method,meta FROM %i WHERE id=%d', $wpdb->prefix . 'vw_vmls_payouts', $id
		), ARRAY_A ) : null;
		if ( $record ) {
			$metadata = json_decode( (string) $record['meta'], true );
			$record['currency'] = is_string( $metadata['currency'] ?? null ) ? strtoupper( trim( $metadata['currency'] ) ) : '';
			unset( $record['meta'] );
		}
		return $record;
	}

	private static function reconcile( $user, $payout, $revision, $status, $reference ) {
		$currency = self::field( 'currency' );
		$statement_amount = self::field( 'amount' );
		if ( ! self::finance() || ! self::reference( $reference ) || ! preg_match( '/^[A-Z]{3}$/D', $currency ) ||
			! preg_match( '/^\d{1,6}(?:\.\d{1,2})?$/D', $statement_amount ) ||
			! in_array( $status, array( 'matched', 'exception', 'reversed' ), true ) || ! ( $record = self::payout( $payout ) ) ) {
			return false;
		}
		list( $whole, $fraction ) = array_pad( explode( '.', $statement_amount ), 2, '' );
		$statement_amount = (int) $whole . '.' . str_pad( $fraction, 2, '0' );
		$key = 'payout:' . $payout;
		$prior = self::latest( $key );
		$settled = $prior['settlement_recorded'] ?? ( 'matched' === ( $prior['status'] ?? '' ) );
		if ( (int) ( $prior['revision'] ?? 0 ) !== $revision ||
			( 'matched' === $status && $settled ) || ( 'reversed' === $status && ! $settled ) ||
			( 'exception' !== $status && ( $statement_amount !== $record['amount'] || $currency !== $record['currency'] ) ) ) {
			return false;
		}
		if ( 'matched' === $status ) {
			$unique = 'payment:' . hash( 'sha256', strtolower( $record['method'] . ':' . $reference ) );
			$existing = self::latest( $unique );
			if ( ( $existing['payout'] ?? 0 ) !== $payout &&
				( $existing || ! self::append( 'payment', $unique, 0, array( 'payout' => $payout ), $user ) ) ) {
				return false;
			}
		}
		return self::append( 'payout', $key, $revision, array( 'status' => $status, 'reference' => $reference,
			'payout' => $payout, 'performer' => (int) $record['uid'], 'amount' => $record['amount'],
			'currency' => $currency, 'statement_amount' => $statement_amount,
			'native_currency' => $record['currency'], 'method' => $record['method'],
			'settlement_recorded' => 'matched' === $status || ( 'exception' === $status && $settled ) ), $user );
	}

	public static function menu() {
		if ( self::selected() && ( self::moderator() || self::finance() ) ) {
			add_menu_page( __( 'Adult Marketplace', 'ppv-live-webcams' ), __( 'Adult Marketplace', 'ppv-live-webcams' ),
				'read', self::PAGE, array( self::class, 'screen' ), 'dashicons-shield' );
		}
	}

	private static function fields( $task, $attrs = array() ) {
		printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		wp_nonce_field( self::ACTION . ':' . $task );
		foreach ( array( 'action' => self::ACTION, 'task' => $task ) + $attrs as $name => $value ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
		}
	}

	private static function button( $text ) {
		printf( '<p><button class="button" type="submit">%s</button></p></form>', esc_html( $text ) );
	}

	private static function input( $name, $label, $type = 'text', $value = '' ) {
		printf( '<p><label>%1$s <input type="%2$s" name="%3$s" value="%4$s" required></label></p>',
			esc_html( $label ), esc_attr( $type ), esc_attr( $name ), esc_attr( $value ) );
	}

	private static function select( $name, $label, $choices ) {
		printf( '<p><label>%s <select name="%s">', esc_html( $label ), esc_attr( $name ) );
		foreach ( $choices as $value => $title ) {
			printf( '<option value="%s">%s</option>', esc_attr( $value ), esc_html( $title ) );
		}
		echo '</select></label></p>';
	}

	private static function queue( $kind ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT a.record_key,a.revision,a.actor,a.changed_at,a.payload FROM %i a
			INNER JOIN (SELECT record_key,MAX(revision) AS latest FROM %i WHERE kind=%s GROUP BY record_key) b
			ON a.record_key=b.record_key AND a.revision=b.latest
			ORDER BY CASE WHEN a.record_state=%s THEN 1 ELSE 0 END,a.id DESC LIMIT 50',
			self::table(), self::table(), $kind, 'resolved'
		), ARRAY_A );
	}

	private static function history( $key ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT revision,actor,changed_at,payload FROM %i WHERE record_key=%s ORDER BY revision DESC LIMIT 50',
			self::table(), $key
		), ARRAY_A );
		if ( ! $rows ) {
			return;
		}
		echo '<ol>';
		foreach ( $rows as $row ) {
			$event = json_decode( $row['payload'], true );
			printf( '<li>%s</li>', esc_html( implode( ' · ', array( wp_date( 'Y-m-d H:i', $row['changed_at'] ),
				'#' . $row['actor'], $event['status'] ?? '', $event['reference'] ?? $event['decision'] ?? '',
				isset( $event['statement_amount'] ) ? $event['statement_amount'] . ' ' . $event['currency'] : '' ) ) ) );
		}
		echo '</ol>';
	}

	private static function record_choice( $mode ) {
		// Native selection remains a read-only request. The subsequent form pins the record revision.
		return isset( $_GET[ $mode ] ) && is_string( $_GET[ $mode ] ) ? absint( wp_unslash( $_GET[ $mode ] ) ) : 0;
	}

	public static function screen() {
		if ( ! self::selected() || ( ! self::moderator() && ! self::finance() ) ) {
			wp_die( esc_html__( 'Access denied.', 'ppv-live-webcams' ) );
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Adult Marketplace operations', 'ppv-live-webcams' ) . '</h1>';
		if ( '1' !== get_option( self::SCHEMA ) ) {
			if ( current_user_can( 'manage_options' ) ) {
				self::fields( 'install' );
				self::button( __( 'Initialize private marketplace records', 'ppv-live-webcams' ) );
			}
			echo '</div>';
			return;
		}
		if ( self::moderator() ) {
			self::moderation_screen();
		}
		if ( self::finance() ) {
			self::finance_screen();
		}
		echo '</div>';
	}

	private static function moderation_screen() {
		echo '<h2>' . esc_html__( 'Moderator coverage and reports', 'ppv-live-webcams' ) . '</h2>';
		$coverage = self::latest( 'coverage' );
		$open = ( $coverage['expires'] ?? 0 ) > time();
		self::fields( 'coverage', array( 'state' => $open ? 'close' : 'open', 'revision' => $coverage['revision'] ?? 0 ) );
		self::button( $open ? __( 'End live coverage', 'ppv-live-webcams' ) : __( 'Start a two-hour coverage shift', 'ppv-live-webcams' ) );
		foreach ( self::queue( 'case' ) as $row ) {
			$case = json_decode( $row['payload'], true );
			printf( '<details><summary>%s</summary><p>%s</p><p>%s</p>',
				esc_html( $case['status'] . ' · ' . get_the_title( $case['room'] ) . ' · ' . wp_date( 'Y-m-d H:i', $row['changed_at'] ) ),
				esc_html( $case['detail'] ), esc_html( $case['decision'] ?? '' ) );
			self::fields( 'moderate', array( 'record' => $row['record_key'], 'revision' => $row['revision'] ) );
			self::select( 'state', __( 'Action', 'ppv-live-webcams' ), array(
				'reviewing' => __( 'In review', 'ppv-live-webcams' ), 'held' => __( 'Stop and hold room', 'ppv-live-webcams' ),
				'resolved' => __( 'Resolve case', 'ppv-live-webcams' ), 'reopened' => __( 'Reopen for appeal', 'ppv-live-webcams' ),
			) );
			self::input( 'detail', __( 'Reason', 'ppv-live-webcams' ) );
			self::button( __( 'Save case action', 'ppv-live-webcams' ) );
			self::history( $row['record_key'] );
			echo '</details>';
		}
		if ( current_user_can( 'manage_options' ) ) {
			self::review_screen();
		}
	}

	private static function lookup( $key, $label ) {
		printf( '<form method="get" action="%s"><input type="hidden" name="page" value="%s">', esc_url( admin_url( 'admin.php' ) ), esc_attr( self::PAGE ) );
		self::input( $key, $label, 'number', self::record_choice( $key ) ?: '' );
		self::button( __( 'Open record', 'ppv-live-webcams' ) );
	}

	private static function review_screen() {
		echo '<h2>' . esc_html__( 'Performer and room review', 'ppv-live-webcams' ) . '</h2>';
		self::lookup( 'person', __( 'Performer user ID', 'ppv-live-webcams' ) );
		$person = self::record_choice( 'person' );
		if ( self::performer( $person ) ) {
			$record = self::latest( 'approval:' . $person );
			echo '<p>' . esc_html( ( $record['status'] ?? '' ) . ' ' . ( $record['reference'] ?? '' ) ) . '</p>';
			self::fields( 'identity', array( 'person' => $person, 'revision' => $record['revision'] ?? 0 ) );
			self::select( 'state', __( 'Verification decision', 'ppv-live-webcams' ), array(
				'approved' => __( 'Approve', 'ppv-live-webcams' ), 'suspended' => __( 'Suspend', 'ppv-live-webcams' ),
			) );
			self::input( 'reference', __( 'External verification or case reference', 'ppv-live-webcams' ) );
			self::input( 'expires', __( 'Valid through (UTC)', 'ppv-live-webcams' ), 'date', gmdate( 'Y-m-d', time() + 90 * DAY_IN_SECONDS ) );
			self::button( __( 'Save identity decision', 'ppv-live-webcams' ) );
		}
		self::lookup( 'room', __( 'Room ID', 'ppv-live-webcams' ) );
		$room = self::record_choice( 'room' );
		if ( self::room( $room ) ) {
			$record = self::latest( 'roster:' . $room );
			self::fields( 'roster', array( 'room' => $room, 'revision' => $record['revision'] ?? 0 ) );
			printf( '<p><label>%s <input name="people" value="%s"></label></p>',
				esc_html__( 'Additional performer IDs, comma separated', 'ppv-live-webcams' ),
				esc_attr( implode( ', ', $record['people'] ?? array() ) ) );
			self::button( __( 'Save room roster', 'ppv-live-webcams' ) );
			$hold = self::latest( 'suspension:' . $room );
			if ( ! empty( $hold['held'] ) ) {
				self::fields( 'release', array( 'room' => $room, 'revision' => $hold['revision'] ) );
				self::input( 'reference', __( 'Release review reference', 'ppv-live-webcams' ) );
				self::button( __( 'Release room hold', 'ppv-live-webcams' ) );
			}
		}
	}

	private static function finance_screen() {
		echo '<h2>' . esc_html__( 'Payout reconciliation', 'ppv-live-webcams' ) . '</h2>';
		self::lookup( 'payout', __( 'Native payout ID', 'ppv-live-webcams' ) );
		$payout = self::record_choice( 'payout' );
		if ( $native = self::payout( $payout ) ) {
			$record = self::latest( 'payout:' . $payout );
			printf( '<p>%s</p>', esc_html( trim( $native['amount'] . ' ' . $native['currency'] ) . ' · ' . $native['method'] . ' · ' . ( $record['status'] ?? '' ) ) );
			self::fields( 'reconcile', array( 'payout' => $payout, 'revision' => $record['revision'] ?? 0 ) );
			self::select( 'state', __( 'Statement result', 'ppv-live-webcams' ), array(
				'matched' => __( 'Matched external settlement', 'ppv-live-webcams' ), 'exception' => __( 'Exception', 'ppv-live-webcams' ),
				'reversed' => __( 'Reversed', 'ppv-live-webcams' ),
			) );
			self::input( 'reference', __( 'Payment processor and transaction reference', 'ppv-live-webcams' ) );
			self::input( 'amount', __( 'Amount on settlement statement', 'ppv-live-webcams' ) );
			self::input( 'currency', __( 'Statement currency, for example USD', 'ppv-live-webcams' ), 'text', $record['currency'] ?? $native['currency'] );
			self::button( __( 'Record reconciliation', 'ppv-live-webcams' ) );
			self::history( 'payout:' . $payout );
		}
		foreach ( self::queue( 'payout' ) as $row ) {
			$record = json_decode( $row['payload'], true );
			$url = add_query_arg( array( 'page' => self::PAGE, 'payout' => $record['payout'] ), admin_url( 'admin.php' ) );
			printf( '<p><a href="%s">%s</a> · %s</p>', esc_url( $url ),
				esc_html( '#' . $record['payout'] . ' · ' . $record['amount'] . ' ' . $record['currency'] . ' · ' . $record['method'] ),
				esc_html( $record['status'] . ' · ' . wp_date( 'Y-m-d H:i', $row['changed_at'] ) ) );
		}
	}

	public static function studio_panel( $studio ) {
		if ( ! self::selected() || ! self::member( $studio ) || $studio !== get_current_user_id() ) {
			return '';
		}
		ob_start();
		echo '<section><h3>' . esc_html__( 'Marketplace roster readiness', 'ppv-live-webcams' ) . '</h3><ul>';
		$assigned = get_users( array( 'meta_key' => 'studioID', 'meta_value' => $studio, 'number' => 100 ) );
		$rooms_by_owner = array();
		if ( $assigned ) {
			$rooms = get_posts( array( 'post_type' => self::room_type(), 'post_status' => 'publish',
				'author__in' => wp_list_pluck( $assigned, 'ID' ), 'numberposts' => 200 ) );
			foreach ( $rooms as $room ) {
				$rooms_by_owner[ $room->post_author ][] = $room->ID;
			}
		}
		foreach ( $assigned as $user ) {
			$record = self::latest( 'approval:' . $user->ID );
			$ready = 'approved' === ( $record['status'] ?? '' ) && ( $record['expires'] ?? 0 ) > time();
			$room_ids = $rooms_by_owner[ $user->ID ] ?? array();
			$consented = 0;
			foreach ( $room_ids as $id ) {
				$consent = self::latest( 'consent:' . $id . ':' . $user->ID );
				$consented += self::CONSENT_VERSION === ( $consent['version'] ?? 0 ) && empty( $consent['withdrawn'] ) ? 1 : 0;
			}
			printf( '<li>%s · %s · %s</li>', esc_html( $user->display_name ), esc_html( $ready ?
				__( 'Identity reviewed', 'ppv-live-webcams' ) : __( 'Awaiting identity review', 'ppv-live-webcams' ) ),
				/* translators: 1: Rooms with recorded consent, 2: Rooms on this page. */
				esc_html( sprintf( __( 'Owner consent in %1$d of %2$d rooms', 'ppv-live-webcams' ), $consented, count( $room_ids ) ) ) );
		}
		echo '</ul></section>';
		return ob_get_clean();
	}

	public static function performer_panel() {
		$user = get_current_user_id();
		if ( ! self::selected() || ! self::performer( $user ) ) {
			return '';
		}
		ob_start();
		echo '<section><h3>' . esc_html__( 'Marketplace appearance consent', 'ppv-live-webcams' ) . '</h3>';
		$room = self::record_choice( 'marketplace_room' );
		$post = self::room( $room );
		$record = $post ? self::latest( 'consent:' . $room . ':' . $user ) : array();
		$granted = self::CONSENT_VERSION === ( $record['version'] ?? 0 ) && empty( $record['withdrawn'] );
		if ( ! $post || ( ! self::participant( $post, $user ) && ! $granted ) ) {
			echo '<form method="get">';
			self::input( 'marketplace_room', __( 'Room ID', 'ppv-live-webcams' ), 'number' );
			self::button( __( 'Open consent for room', 'ppv-live-webcams' ) );
		} else {
			echo '<p>' . esc_html( get_the_title( $room ) ) . '</p>';
			self::fields( 'consent', array( 'state' => $granted ? 'withdraw' : 'grant', 'room' => $room,
				'revision' => $record['revision'] ?? 0 ) );
			if ( ! $granted ) {
				echo '<p><label><input type="checkbox" required name="confirm" value="1"> ' .
					esc_html__( 'I consent to my appearance in this room and live delivery to its disclosed eligible audience. This consent covers live delivery only.', 'ppv-live-webcams' ) . '</label></p>';
			}
			self::button( $granted ? __( 'Withdraw consent for this room', 'ppv-live-webcams' ) : __( 'Save my consent', 'ppv-live-webcams' ) );
		}
		echo '</section>';
		return ob_get_clean();
	}

	private static function report_panel() {
		echo '<details><summary>' . esc_html__( 'Report a marketplace room', 'ppv-live-webcams' ) . '</summary>';
		self::fields( 'report' );
		self::input( 'room', __( 'Room ID', 'ppv-live-webcams' ), 'number' );
		self::input( 'detail', __( 'Describe the issue', 'ppv-live-webcams' ) );
		self::button( __( 'Send report', 'ppv-live-webcams' ) );
		echo '</details>';
	}

	/** Public examples are explicitly marked drafts and never issue room or media links. */
	public static function preview_directory( $atts ) {
		if ( self::enforced() ) {
			return '';
		}
		$atts = shortcode_atts( array( 'ids' => '' ), $atts );
		$ids = array_slice( wp_parse_id_list( $atts['ids'] ), 0, 12 );
		$cards = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			$metadata = get_post_meta( $id, '_vwppv_marketplace_preview', true );
			if ( ! $post || $post->post_type !== self::room_type() || 'draft' !== $post->post_status ||
				! is_array( $metadata ) || empty( $metadata['label'] ) || empty( $metadata['status'] ) || empty( $metadata['detail'] ) ||
				! is_string( $metadata['label'] ) || ! is_string( $metadata['status'] ) || ! is_string( $metadata['detail'] ) ) {
				continue;
			}
			$image = get_the_post_thumbnail( $post, 'medium_large', array( 'class' => 'vwppv-marketplace-card__image', 'loading' => 'lazy' ) );
			$cards[] = '<article class="vwppv-marketplace-card">' . wp_kses_post( $image ) .
				'<div class="vwppv-marketplace-card__body"><p class="vwppv-marketplace-card__mode">' . esc_html( $metadata['label'] ) .
				'</p><h3>' . esc_html( $post->post_title ) . '</h3><p><strong>' . esc_html( $metadata['status'] ) .
				'</strong></p><details><summary>' . esc_html__( 'View workflow example', 'ppv-live-webcams' ) .
				'</summary><p>' . esc_html( $metadata['detail'] ) . '</p></details></div></article>';
		}
		if ( ! $cards ) {
			return '';
		}
		Site_Setup::enqueue_ui();
		return '<div class="vwppv-marketplace-directory vwppv-marketplace-directory--preview">' . implode( '', $cards ) . '</div>';
	}

	public static function directory() {
		if ( ! self::selected() ) {
			return '';
		}
		if ( ! is_user_logged_in() ) {
			return '<p><a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' .
				esc_html__( 'Sign in for adult eligibility verification', 'ppv-live-webcams' ) . '</a></p>';
		}
		Site_Setup::enqueue_ui();
		ob_start();
		if ( '1' === get_option( self::SCHEMA ) ) {
			self::report_panel();
		}
		if ( ! self::viewer() ) {
			echo '<p>' . esc_html__( 'Adult eligibility is required before viewing marketplace rooms.', 'ppv-live-webcams' ) . '</p>';
			if ( self::provider() && '1' === get_option( self::SCHEMA ) ) {
				self::fields( 'age' );
				self::button( __( 'Verify eligibility', 'ppv-live-webcams' ) );
			}
			return ob_get_clean();
		}
		$rooms = get_posts( array( 'post_type' => self::room_type(), 'post_status' => 'publish', 'numberposts' => 48 ) );
		echo '<div class="vwppv-marketplace-directory">';
		$visible = 0;
		foreach ( $rooms as $room ) {
			if ( ! self::ready_room( $room->ID ) ) {
				continue;
			}
			// A managed adapter supplies the verified route. Never fall back to a legacy room link.
			$url = apply_filters( 'videowhisper_ppv_adult_managed_room_url_v1', '', $room->ID, get_current_user_id() );
			$url = is_string( $url ) ? wp_validate_redirect( $url, '' ) : '';
			if ( ! $url || get_permalink( $room ) === $url ) {
				continue;
			}
			++$visible;
			printf( '<article class="vwppv-marketplace-card vwppv-marketplace-card__body"><h3>%s</h3><p><a href="%s">%s</a></p>', esc_html( $room->post_title ), esc_url( $url ),
				esc_html__( 'Open room', 'ppv-live-webcams' ) );
			self::fields( 'report', array( 'room' => $room->ID ) );
			self::input( 'detail', __( 'Report a concern', 'ppv-live-webcams' ) );
			self::button( __( 'Send report', 'ppv-live-webcams' ) );
			echo '</article>';
		}
		if ( ! $visible ) {
			echo '<p>' . esc_html__( 'No marketplace rooms are available.', 'ppv-live-webcams' ) . '</p>';
		}
		echo '</div>';
		return ob_get_clean();
	}
}
