<?php
// VideoWhisper WebRTC Webcam Streaming App Integration for PPV Live Webcams
// Integrates the Webcam-Streaming-WebRTC React application with WordPress
// https://github.com/videowhisper/Webcam-Streaming-WebRTC 
// Adapted for the ppv-live-webcams plugin's performer/room/billing system

namespace VideoWhisper\LiveWebcams;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

trait WebcamApp {

	static function webcamAppMediaText() {
		return array(
			'Join a private call' => __( 'Join a private call', 'ppv-live-webcams' ),
			'Call ended' => __( 'Call ended', 'ppv-live-webcams' ),
			'Choose how you participate. You can receive the other participant’s media and use text chat.' => __( 'Choose how you participate. You can receive the other participant’s media and use text chat.', 'ppv-live-webcams' ),
			'Your participation' => __( 'Your participation', 'ppv-live-webcams' ),
			'Video and microphone + chat' => __( 'Video and microphone + chat', 'ppv-live-webcams' ),
			'Microphone + chat' => __( 'Microphone + chat', 'ppv-live-webcams' ),
			'Text chat only' => __( 'Text chat only', 'ppv-live-webcams' ),
			'No camera or microphone permission is needed.' => __( 'No camera or microphone permission is needed.', 'ppv-live-webcams' ),
			'Only microphone permission will be requested.' => __( 'Only microphone permission will be requested.', 'ppv-live-webcams' ),
			'Camera and microphone permission will be requested.' => __( 'Camera and microphone permission will be requested.', 'ppv-live-webcams' ),
			'Join call' => __( 'Join call', 'ppv-live-webcams' ),
			'Rejoin call' => __( 'Rejoin call', 'ppv-live-webcams' ),
			'Enable sound' => __( 'Enable sound', 'ppv-live-webcams' ),
			'Retry microphone/camera' => __( 'Retry microphone/camera', 'ppv-live-webcams' ),
			'End call' => __( 'End call', 'ppv-live-webcams' ),
			'Default microphone' => __( 'Default microphone', 'ppv-live-webcams' ),
			'Microphone' => __( 'Microphone', 'ppv-live-webcams' ),
			'Voice call' => __( 'Voice call', 'ppv-live-webcams' ),
			'Text conversation' => __( 'Text conversation', 'ppv-live-webcams' ),
			'Video call' => __( 'Video call', 'ppv-live-webcams' ),
			'Waiting for another participant to join this private room.' => __( 'Waiting for another participant to join this private room.', 'ppv-live-webcams' ),
			'The other participant is connected. Media may be off; use the conversation below.' => __( 'The other participant is connected. Media may be off; use the conversation below.', 'ppv-live-webcams' ),
		);
	}

	/**
	 * Setup webcam app - register AJAX handlers and shortcode
	 */
	static function webcamAppSetup() {
		add_action( 'wp_ajax_vmls_webcamapp_config', array( 'VWliveWebcams', 'webcamAppConfigAjax' ) );
		add_action( 'wp_ajax_nopriv_vmls_webcamapp_config', array( 'VWliveWebcams', 'webcamAppConfigAjax' ) );
		add_action( 'wp_ajax_vmls_webcamapp_login', array( 'VWliveWebcams', 'webcamAppLoginAjax' ) );
		add_action( 'wp_ajax_nopriv_vmls_webcamapp_login', array( 'VWliveWebcams', 'webcamAppLoginAjax' ) );
		add_action( 'wp_ajax_vmls_webcamapp_snapshot', array( 'VWliveWebcams', 'webcamAppSnapshotAjax' ) );
		add_action( 'wp_ajax_nopriv_vmls_webcamapp_snapshot', array( 'VWliveWebcams', 'webcamAppSnapshotAjax' ) );
		// Register a PPV-specific shortcode to avoid collisions with other VideoWhisper plugins.
		add_shortcode( 'videowhisper_ppv_webcam_app', array( 'VWliveWebcams', 'webcamAppShortcode' ) );

		// Keep legacy shortcode only when another plugin has not already registered it.
		if ( ! shortcode_exists( 'videowhisper_webcam_app' ) ) {
			add_shortcode( 'videowhisper_webcam_app', array( 'VWliveWebcams', 'webcamAppShortcode' ) );
		}
		add_filter( 'script_loader_tag', array( 'VWliveWebcams', 'webcamAppModuleScript' ), 10, 3 );
	}

	/**
	 * Convert webcam app script to ES module
	 */
	static function webcamAppModuleScript( $tag, $handle, $src ) {
		if ( 'vw-webcamapp' === $handle && strpos( $tag, 'src=' ) !== false ) {
			// Only add type="module" to scripts with src attribute (external scripts, not inline)
			$tag = str_replace( '<script ', '<script type="module" ', $tag );
		}
		return $tag;
	}

	static function webcamAppResolveView( $postID, $isPerformer, $requestedView = '' ) {
		$requestedView = sanitize_text_field( (string) $requestedView );
		$allowedViews  = array( 'BroadcastChat', 'PlayChat', 'CallChat', 'RandomChat', 'Broadcast', 'Play', 'Chat' );

		if ( $requestedView && in_array( $requestedView, $allowedViews, true ) ) {
			return $requestedView;
		}

		$roomView = '';
		if ( $postID ) {
			$groupParameters = get_post_meta( $postID, 'groupParameters', true );
			if ( is_array( $groupParameters ) && ! empty( $groupParameters['webcamAppView'] ) ) {
				$roomView = sanitize_text_field( (string) $groupParameters['webcamAppView'] );
			}

			if ( ! $roomView ) {
				$roomView = sanitize_text_field( (string) get_post_meta( $postID, 'webcamAppView', true ) );
			}
		}

		if ( in_array( $roomView, array( 'BroadcastChat', 'PlayChat', 'CallChat', 'RandomChat' ), true ) ) {
			if ( 'BroadcastChat' === $roomView ) {
				return $isPerformer ? 'BroadcastChat' : 'PlayChat';
			}

			return $roomView;
		}

		return $isPerformer ? 'BroadcastChat' : 'PlayChat';
	}

	/**
	 * Admin-Ajax Config Handler - returns app configuration
	 * Uses admin-ajax.php for proper WordPress session/authentication support
	 */
	static function webcamAppConfigAjax() {
		// accessed by app to get configuration via admin-ajax.php
		$options = self::getOptions();

		// Branding config included in all responses (even deny) so app can apply styling
		$plugin_url     = dirname( plugin_dir_url( __FILE__ ) );
		$brandingConfig = array(
			'watermarkImage' => $plugin_url . '/static/webcamapp/' . ( $options['webcamAppWatermarkImage'] ?? 'watermark.png' ),
			'watermarkUrl'   => $options['webcamAppWatermarkUrl'] ?? 'https://consult.videowhisper.com',
			'demoMode'       => false,
			'customCSS'      => wp_strip_all_tags( html_entity_decode( stripslashes( $options['webcamAppCSS'] ?? '' ) ) ),
			'development'    => (bool) ( $options['webcamAppDevelopment'] ?? false ),
		);

		if ( ! $options['webcamAppEnabled'] ) {
			header( 'Content-Type: application/json' );
			echo wp_json_encode( array_merge( array( 'deny' => __( 'Webcam App is disabled', 'ppv-live-webcams' ) ), $brandingConfig ) );
			wp_die();
		}

		// Get parameters from $_GET
		$room    = sanitize_text_field( $_GET['room'] ?? '' );
		$view    = sanitize_text_field( $_GET['view'] ?? '' );
		$username = sanitize_text_field( $_GET['username'] ?? '' );

		// Get user ID and current user (admin-ajax.php has full session access)
		$userID = get_current_user_id();
		$currentUser = wp_get_current_user();

		$postID = 0;

		// Check if user is room owner/performer
		$isPerformer = false;
		if ( $room ) {
			global $wpdb;
			$postID = $wpdb->get_var( $wpdb->prepare( 
				"SELECT ID FROM $wpdb->posts WHERE post_title = %s AND post_type = %s LIMIT 1",
				$room,
				$options['custom_post']
			) );
			if ( $postID && $currentUser->ID == get_post_field( 'post_author', $postID ) ) {
				$isPerformer = true;
			}
		}

		$meeting = $postID ? Meeting_Sessions::room( (int) $postID ) : array();
		if ( $meeting ) {
			$credentials = 'webrtc' === $meeting['interface'] ? Meeting_Sessions::webcam_pin( (int) $postID, $meeting, $userID ) : array();
			if ( ! $credentials || ! empty( $_GET['call_id'] ) ) {
				wp_send_json( array( 'deny' => __( 'A current session reservation or invitation is required.', 'ppv-live-webcams' ) ), 403 );
			}
			// A browser may renew only its own current session credential.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request selector after the signed-in member's room access check.
			if ( isset( $_GET['meeting_auth'] ) && is_string( $_GET['meeting_auth'] ) && '1' === sanitize_key( wp_unslash( $_GET['meeting_auth'] ) ) ) {
				wp_send_json( array( 'vwsAuth' => array(
					'account' => $options['vwsAccount'] ?? '',
					'pin' => $credentials[1],
				) ) );
			}
			$view = 'CallChat';
		} else {
			$view = self::webcamAppResolveView( $postID, $isPerformer, $view );
		}
		
		// Validate BroadcastChat view - check broadcast permissions and room ownership
		if ( $view === 'BroadcastChat' || $view === 'Broadcast' ) {
			if ( ! self::canUserBroadcast( $currentUser ) ) {
				$msg = $userID ? __( 'You do not have permission to broadcast', 'ppv-live-webcams' ) : __( 'You must be logged in to broadcast', 'ppv-live-webcams' );
				header( 'Content-Type: application/json' );
				echo wp_json_encode( array_merge( array( 'deny' => $msg ), $brandingConfig ) );
				wp_die();
			}
			// If post-based channels are enabled and a room is specified, only the owner (performer) may broadcast in it
			if ( $room && $options['postChannels'] && ! $isPerformer ) {
				header( 'Content-Type: application/json' );
				echo wp_json_encode( array_merge( array( 'deny' => __( 'You can only broadcast in your own room', 'ppv-live-webcams' ) ), $brandingConfig ) );
				wp_die();
			}
		}

		// Adjust username for preview/playback when owner uses Play view
		if ( ! $username ) {
			if ( $userID ) {
				// Logged-in user
				$username = $currentUser->user_login;
			} else {
				// Guest user: check for existing cookie first
				$cookieUsername = isset( $_COOKIE['vw_guest_username'] ) ? sanitize_text_field( $_COOKIE['vw_guest_username'] ) : '';
				
				if ( $cookieUsername && preg_match( '/^Guest(\d{5})$/', $cookieUsername, $matches ) ) {
					// Valid cookie with Guest[PIN] format - reuse it
					$username = $cookieUsername;
				} else {
					// Generate new guest username with embedded PIN
					$guestPin = wp_rand( 10000, 99999 );
					$username = 'Guest' . $guestPin;
					
					// Set cookie for 24 hours (86400 seconds)
					setcookie( 'vw_guest_username', $username, time() + 86400, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
				}
			}
		}

		// Use a distinct, unique identity when the performer previews/tests their own room in a playback view.
		// A static suffix would still collide with itself across multiple preview tabs, so add a random component.
		if ( $isPerformer && in_array( $view, array( 'PlayChat', 'Play' ), true ) ) {
			$username = $username . '_view' . wp_rand( 1000, 9999 );
		}

		// Get PIN (for logged-in users from user meta, for guests extracted from username)
		if ( $meeting ) {
			list( $username, $pin ) = $credentials;
		} elseif ( $userID ) {
			$pin = self::getUserPin( $userID, $username );
		} else {
			// Guest: extract PIN from username (Guest12345 -> 12345)
			if ( preg_match( '/^Guest(\d{5})/', $username, $matches ) ) {
				$pin = $matches[1];
			} else {
				$pin = ''; // Fallback if username format is unexpected
			}
		}

		$mediaMode = sanitize_key( wp_unslash( $_GET['media'] ?? 'video' ) );
		$allowedMedia = array( 'video', 'audio', 'text' );
		if ( $postID && self::is_true( get_post_meta( $postID, 'room_audio', true ) ) ) { $allowedMedia = array( 'audio', 'text' ); }
		if ( $postID && self::is_true( get_post_meta( $postID, 'room_text', true ) ) ) { $allowedMedia = array( 'text' ); }
		if ( ! in_array( $mediaMode, $allowedMedia, true ) ) { $mediaMode = $allowedMedia[0]; }
		$callID = absint( $_GET['call_id'] ?? 0 );
		$channel = $room;
		if ( $callID ) {
			$table = $wpdb->prefix . 'vw_vmls_private';
			$call = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id=%d AND rid=%d AND status=0", $callID, $postID ) );
			$meta = $call ? unserialize( $call->meta, array( 'allowed_classes' => false ) ) : array();
			$open = $call && ! $call->cid && 'free' === ( $meta['callBilling'] ?? '' );
			if ( ! $call || ( ! $open && ! in_array( $userID, array( (int) $call->pid, (int) $call->cid ), true ) ) || empty( self::privateTerms( $call, $options )['free'] ) ) {
				wp_send_json( array( 'deny' => __( 'This call is unavailable. Paid calls use the HTML5 Videochat interface.', 'ppv-live-webcams' ) ) );
			}
			$channel = 'pc_' . substr( hash_hmac( 'sha256', get_current_blog_id() . ':' . $callID, wp_salt( 'auth' ) ), 0, 40 );
			$mediaMode = in_array( $meta['callType'] ?? '', $allowedMedia, true ) ? $meta['callType'] : $mediaMode;
		}
		// Build config
		$snapshotTimeout  = max( 0, (int) ( $options['webcamAppSnapshotTimeout'] ?? 2000 ) );
		$snapshotInterval = max( 0, (int) ( $options['webcamAppSnapshotInterval'] ?? 20000 ) );
		$snapshotMaxWidth = max( 0, (int) ( $options['webcamAppSnapshotMaxWidth'] ?? 0 ) );
		$snapshotMaxHeight = max( 0, (int) ( $options['webcamAppSnapshotMaxHeight'] ?? 0 ) );
		$snapshotQuality  = (float) ( $options['webcamAppSnapshotQuality'] ?? 0.9 );
		if ( $snapshotQuality < 0.1 || $snapshotQuality > 1.0 ) {
			$snapshotQuality = 0.9;
		}

		// Exit button URL: broadcaster returns to their performer dashboard, viewer returns to the webcams list.
		// Only set when enabled in settings and the target page is configured, so the app hides the button otherwise.
		$exitUrl = '';
		if ( $options['webcamAppShowExitButton'] ?? true ) {
			if ( 'BroadcastChat' === $view || 'Broadcast' === $view ) {
				if ( ! empty( $options['p_videowhisper_webcams_performer'] ) ) {
					$exitUrl = get_permalink( $options['p_videowhisper_webcams_performer'] ) ?: '';
				}
			} elseif ( ! empty( $options['p_videowhisper_webcams'] ) ) {
				$exitUrl = get_permalink( $options['p_videowhisper_webcams'] ) ?: '';
			}
		}

		$config = array(
			// Keep both keys for compatibility with app views that still build share links from channel.
			'channel'             => $channel,
			'room'                => $channel,
			'username'            => $username,
			'view'                => $view,
			'configLock'          => array( 'channel', 'room', 'view' ),
			'media'               => array( 'mode' => $mediaMode, 'allowedModes' => $allowedMedia, 'allowInvite' => ! $callID && ! $meeting ),
			'text'                => self::webcamAppMediaText(),
			'enableGET'           => ! $meeting,
			'showURL'             => ! $meeting && (bool) ( $options['webcamAppShowURL'] ?? true ),
			'exitUrl'             => $exitUrl,

			'videowhisperServer' => array(
				'socket'         => $options['vwsSocket'] ?? '',
				'authentication' => 'pin',
				'account'        => $options['vwsAccount'] ?? '',
				'user'           => $username,
				'pin'            => $pin,
			),

			'stream' => array(
				'width'         => (int) ( $options['webcamAppStreamWidth'] ?? 640 ),
				'height'        => (int) ( $options['webcamAppStreamHeight'] ?? 360 ),
				'frameRate'     => (int) ( $options['webcamAppStreamFramerate'] ?? 15 ),
				'videoBitrate'  => (int) ( $options['webcamAppStreamVideoBitrate'] ?? 750 ),
				'audioBitrate'  => (int) ( $options['webcamAppStreamAudioBitrate'] ?? 32 ),
			),

			'snapshots' => array(
				'enabled'   => ! $meeting && ! empty( $options['webcamAppSnapshotsEnabled'] ),
				'url'       => admin_url( 'admin-ajax.php?action=vmls_webcamapp_snapshot' ),
				'timeout'   => $snapshotTimeout,
				'interval'  => $snapshotInterval,
				'maxWidth'  => $snapshotMaxWidth,
				'maxHeight' => $snapshotMaxHeight,
				'quality'   => $snapshotQuality,
			),

			'watermarkImage' => $plugin_url . '/static/webcamapp/' . ( $options['webcamAppWatermarkImage'] ?? 'watermark.png' ),
			'watermarkUrl'   => $options['webcamAppWatermarkUrl'] ?? 'https://consult.videowhisper.com',
			'demoMode'       => false,
			'customCSS'      => wp_strip_all_tags( html_entity_decode( stripslashes( $options['webcamAppCSS'] ?? '' ) ) ),
			'development'    => (bool) ( $options['webcamAppDevelopment'] ?? false ),
		);

		// Send raw JSON (not wrapped in success/data structure)
		header( 'Content-Type: application/json' );
		if ( $meeting ) {
			$config['videowhisperServer']['credentialsURL'] = add_query_arg( array(
				'action' => 'vmls_webcamapp_config',
				'room' => $room,
				'meeting_auth' => '1',
			), admin_url( 'admin-ajax.php' ) );
		}
		// The current bundled mixed app still reads the old spelling. New app inputs normalize this mirror.
		$config['stream'] = \VideoWhisper_Streaming_Properties_V1::for_legacy_client( $config['stream'] );
		echo wp_json_encode( $config );
		wp_die(); // Prevent WordPress from adding extra output
	}

	/**
	 * Login validation AJAX handler - validates PIN authentication
	 * Called by VideoWhisper streaming server during peer login
	 */
	static function webcamAppLoginAjax() {
		$options = self::getOptions();

		// VideoWhisper server may call loginURL with either GET or POST params.
		$token = self::webcamAppRequestParam( 'token' );
		$user  = self::webcamAppRequestParam( 'user' );
		$pin   = self::webcamAppRequestParam( 'pin' );
		$room  = self::webcamAppRequestParam( 'room' );

		if ( empty( $options['vwsToken'] ) || '' === $token || ! hash_equals( (string) $options['vwsToken'], (string) $token ) ) {
			wp_send_json( array( 'login' => false, 'error' => __( 'Invalid token', 'ppv-live-webcams' ), 'message' => __( 'Invalid token', 'ppv-live-webcams' ) ) );
			return;
		}

		if ( self::h5SocketLoginValid( $user, $pin ) ) {
			wp_send_json( array( 'login' => true, 'site' => trailingslashit( home_url() ) ) );
			return;
		}
		$meeting = Meeting_Sessions::webcam_auth( $user, $pin );
		if ( $meeting !== null ) {
			wp_send_json( array( 'login' => $meeting && ! empty( $options['webcamAppEnabled'] ), 'site' => trailingslashit( home_url() ) ) );
		}

		if ( ! $options['webcamAppEnabled'] ) {
			wp_send_json_error( array( 'message' => __( 'Webcam App is disabled', 'ppv-live-webcams' ), 'login' => false ), 403 );
			return;
		}

		if ( '' === $user || '' === $pin ) {
			wp_send_json( array( 'login' => false, 'error' => __( 'Missing authentication parameters', 'ppv-live-webcams' ), 'message' => __( 'Missing authentication parameters', 'ppv-live-webcams' ) ) );
			return;
		}

		// Validate PIN
		$valid = self::validateUserPin( $user, $pin );

		if ( $valid ) {
			// Check if this is a performer in their own room
			$isPerformer = false;
			if ( $room ) {
				global $wpdb;
				$postID = $wpdb->get_var( $wpdb->prepare( 
					"SELECT ID FROM $wpdb->posts WHERE post_title = %s AND post_type = %s LIMIT 1",
					$room,
					$options['custom_post']
				) );
				
				// Get performer from username or user meta
				$cleanUsername = preg_replace( '/_view\d*$/', '', $user );
				$performer = get_user_by( 'login', $cleanUsername );
				
				// Check if performer is room owner
				if ( $postID && $performer && $performer->ID == get_post_field( 'post_author', $postID ) ) {
					$isPerformer = true;
				}
			}

			$response = array(
				'login'  => true,
				'site' => trailingslashit( home_url() ),
				'performer' => $isPerformer,
				'limits' => array(
					'maxResolutionHeight' => (int) ( $options['webcamAppMaxResolutionHeight'] ?? 1080 ),
					'maxBitrate'          => (int) ( $options['webcamAppMaxBitrate'] ?? 3500 ),
					'maxAudioBitrate'     => (int) ( $options['webcamAppMaxAudioBitrate'] ?? 128 ),
				),
			);
		} else {
			$response = array( 'login' => false, 'error' => __( 'Invalid PIN', 'ppv-live-webcams' ), 'message' => __( 'Invalid PIN', 'ppv-live-webcams' ) );
		}

		wp_send_json( $response );
	}

	/**
	 * Snapshot upload handler for Webcam App BroadcastChat.
	 */
	static function webcamAppSnapshotAjax() {
		$options = self::getOptions();

		if ( empty( $options['webcamAppEnabled'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Webcam App is disabled', 'ppv-live-webcams' ) ), 403 );
			return;
		}

		if ( empty( $options['webcamAppSnapshotsEnabled'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Snapshots are disabled', 'ppv-live-webcams' ) ), 403 );
			return;
		}

		$current_user_id = get_current_user_id();
		if ( ! $current_user_id ) {
			wp_send_json_error( array( 'message' => __( 'You must be logged in to upload snapshots', 'ppv-live-webcams' ) ), 403 );
			return;
		}

		$room = self::webcamAppRequestParam( 'room' );
		if ( '' === $room ) {
			$room = self::webcamAppRequestParam( 'channel' );
		}

		$user = self::webcamAppRequestParam( 'user' );
		$pin  = self::webcamAppRequestParam( 'pin' );

		$raw_data = '';
		if ( isset( $_POST['data'] ) ) {
			$raw_data = trim( (string) wp_unslash( $_POST['data'] ) );
		}

		if ( '' === $room || '' === $user || '' === $pin || '' === $raw_data ) {
			wp_send_json_error( array( 'message' => __( 'Missing snapshot parameters', 'ppv-live-webcams' ) ), 400 );
			return;
		}

		$clean_user = preg_replace( '/_view\d*$/', '', $user );
		$wp_user    = get_user_by( 'login', $clean_user );

		if ( ! $wp_user || (int) $wp_user->ID !== (int) $current_user_id ) {
			wp_send_json_error( array( 'message' => __( 'User does not match logged account', 'ppv-live-webcams' ) ), 403 );
			return;
		}

		if ( ! self::validateUserPin( $user, $pin ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid PIN', 'ppv-live-webcams' ) ), 403 );
			return;
		}

		global $wpdb;
		$postID = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM $wpdb->posts WHERE post_title = %s AND post_type = %s LIMIT 1",
				$room,
				$options['custom_post']
			)
		);

		if ( ! $postID ) {
			wp_send_json_error( array( 'message' => __( 'Room not found', 'ppv-live-webcams' ) ), 404 );
			return;
		}

		$post_author = (int) get_post_field( 'post_author', $postID );
		if ( $post_author !== (int) $current_user_id ) {
			wp_send_json_error( array( 'message' => __( 'Only room owner can upload snapshots', 'ppv-live-webcams' ) ), 403 );
			return;
		}

		$base64_data = $raw_data;
		if ( false !== strpos( $base64_data, ',' ) ) {
			$base64_data = substr( $base64_data, strpos( $base64_data, ',' ) + 1 );
		}

		$base64_data = str_replace( ' ', '+', $base64_data );
		$decoded     = base64_decode( $base64_data, true );

		if ( false === $decoded || strlen( $decoded ) < 64 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid snapshot payload', 'ppv-live-webcams' ) ), 400 );
			return;
		}

		$source_image = @imagecreatefromstring( $decoded );
		if ( ! $source_image ) {
			wp_send_json_error( array( 'message' => __( 'Invalid image data', 'ppv-live-webcams' ) ), 400 );
			return;
		}

		$room_name = sanitize_file_name( $room );
		$base_dir  = rtrim( (string) $options['uploadsPath'], '/\\' );
		$room_dir  = $base_dir . '/' . $room_name;
		$snap_dir  = $room_dir . '/_snapshots';
		$thumb_dir = $base_dir . '/_thumbs';

		if ( ! self::webcamAppEnsureDir( $base_dir ) || ! self::webcamAppEnsureDir( $room_dir ) || ! self::webcamAppEnsureDir( $snap_dir ) || ! self::webcamAppEnsureDir( $thumb_dir ) ) {
			imagedestroy( $source_image );
			wp_send_json_error( array( 'message' => __( 'Could not prepare snapshot directories', 'ppv-live-webcams' ) ), 500 );
			return;
		}

		if ( ! empty( $options['saveSnapshots'] ) ) {
			$snapshot_filename = $snap_dir . '/' . (int) $current_user_id . '_' . time() . '.jpg';
		} else {
			$snapshot_filename = $snap_dir . '/' . (int) $current_user_id . '_' . sanitize_file_name( $clean_user ) . '.jpg';
		}

		$stored = imagejpeg( $source_image, $snapshot_filename, 95 );
		imagedestroy( $source_image );

		if ( ! $stored || ! file_exists( $snapshot_filename ) || filesize( $snapshot_filename ) < 64 ) {
			wp_send_json_error( array( 'message' => __( 'Failed to save snapshot', 'ppv-live-webcams' ) ), 500 );
			return;
		}

		$thumb_width  = max( 32, (int) ( $options['thumbWidth'] ?? 240 ) );
		$thumb_height = max( 32, (int) ( $options['thumbHeight'] ?? 180 ) );
		$thumb_file   = $thumb_dir . '/' . $room_name . '.jpg';

		if ( ! self::webcamAppCreateCroppedThumb( $snapshot_filename, $thumb_file, $thumb_width, $thumb_height ) ) {
			wp_send_json_error( array( 'message' => __( 'Failed to generate thumbnail', 'ppv-live-webcams' ) ), 500 );
			return;
		}

		$pic_type = ( file_exists( $thumb_file ) && filesize( $thumb_file ) > 1000 ) ? 1 : 2;

		update_post_meta( $postID, 'edate', time() );
		update_post_meta( $postID, 'snapshotDate', time() );
		update_post_meta( $postID, 'vw_lastSnapshot', $snapshot_filename );
		update_post_meta( $postID, 'snapshot', $snapshot_filename );
		update_post_meta( $postID, 'hasPicture', $pic_type );
		update_post_meta( $postID, 'hasSnapshot', 1 );
		update_post_meta( $postID, 'thumbSnapshot', $thumb_file );
		update_post_meta( $postID, 'hasThumb', 1 );

		self::moderateSnapshot( $snapshot_filename, $postID, $options );
		self::updateViewers( $postID, $room_name, $options );

		wp_send_json_success(
			array(
				'message'      => __( 'Snapshot saved', 'ppv-live-webcams' ),
				'snapshotPath' => $snapshot_filename,
				'thumbPath'    => $thumb_file,
				'width'        => (int) self::webcamAppRequestParam( 'width', 0 ),
				'height'       => (int) self::webcamAppRequestParam( 'height', 0 ),
			)
		);
	}

	/**
	 * Ensure a filesystem directory exists.
	 */
	static function webcamAppEnsureDir( $path ) {
		if ( file_exists( $path ) ) {
			return is_dir( $path );
		}

		if ( function_exists( 'wp_mkdir_p' ) ) {
			return wp_mkdir_p( $path );
		}

		return mkdir( $path, 0755, true );
	}

	/**
	 * Create a center-cropped listing thumbnail from a snapshot.
	 */
	static function webcamAppCreateCroppedThumb( $source_file, $thumb_file, $thumb_width, $thumb_height ) {
		$raw = @file_get_contents( $source_file );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return false;
		}

		$src = @imagecreatefromstring( $raw );
		if ( ! $src ) {
			return false;
		}

		$src_w = imagesx( $src );
		$src_h = imagesy( $src );

		if ( $src_w < 1 || $src_h < 1 || $thumb_width < 1 || $thumb_height < 1 ) {
			imagedestroy( $src );
			return false;
		}

		$target_ratio = $thumb_width / $thumb_height;
		$src_ratio    = $src_w / $src_h;

		if ( $src_ratio > $target_ratio ) {
			$crop_h = $src_h;
			$crop_w = (int) round( $src_h * $target_ratio );
			$crop_x = (int) round( ( $src_w - $crop_w ) / 2 );
			$crop_y = 0;
		} else {
			$crop_w = $src_w;
			$crop_h = (int) round( $src_w / $target_ratio );
			$crop_x = 0;
			$crop_y = (int) round( ( $src_h - $crop_h ) / 2 );
		}

		$dest = imagecreatetruecolor( $thumb_width, $thumb_height );
		if ( ! $dest ) {
			imagedestroy( $src );
			return false;
		}

		imagecopyresampled( $dest, $src, 0, 0, $crop_x, $crop_y, $thumb_width, $thumb_height, $crop_w, $crop_h );
		$result = imagejpeg( $dest, $thumb_file, 95 );

		imagedestroy( $dest );
		imagedestroy( $src );

		return $result && file_exists( $thumb_file ) && filesize( $thumb_file ) > 64;
	}

	/**
	 * Get a request parameter from GET or POST for loginURL compatibility.
	 */
	static function webcamAppRequestParam( $key, $default = '' ) {
		if ( isset( $_POST[ $key ] ) ) {
			return sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
		}

		if ( isset( $_GET[ $key ] ) ) {
			return sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
		}

		if ( isset( $_REQUEST[ $key ] ) ) {
			return sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) );
		}

		$payload = self::webcamAppRequestJson();
		if ( is_array( $payload ) && array_key_exists( $key, $payload ) ) {
			return sanitize_text_field( (string) $payload[ $key ] );
		}

		return $default;
	}

	/**
	 * Decode a JSON request body for loginURL compatibility with the Node server.
	 */
	static function webcamAppRequestJson() {
		static $payload = null;
		static $parsed = false;

		if ( $parsed ) {
			return $payload;
		}

		$parsed = true;
		$raw = file_get_contents( 'php://input' );
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			$payload = array();
			return $payload;
		}

		$decoded = json_decode( wp_unslash( $raw ), true );
		$payload = is_array( $decoded ) ? $decoded : array();

		return $payload;
	}

	/**
	 * Get or generate user PIN
	 * Only for logged-in users (guests have PIN embedded in username)
	 */
	static function getUserPin( $userID, $username = '' ) {
		if ( ! $userID ) {
			return ''; // Guests don't use this function
		}

		// Logged-in user: use user meta
		$pin = get_user_meta( $userID, 'vw_webcamapp_pin', true );

		if ( ! $pin ) {
			// Generate new PIN
			$pin = wp_rand( 10000, 99999 );
			update_user_meta( $userID, 'vw_webcamapp_pin', $pin );
		}

		return $pin;
	}

	/**
	 * Validate user PIN
	 * For logged-in users: checks user meta
	 * For guests: validates PIN embedded in username (Guest12345)
	 */
	static function validateUserPin( $username, $pin ) {
		// Strip _view<random digits> suffix if present (used for performer preview, see webcamAppConfigAjax)
		$cleanUsername = preg_replace( '/_view\d*$/', '', $username );
		
		// Try to get user by username (for logged-in users)
		$user = get_user_by( 'login', $cleanUsername );

		if ( $user ) {
			// Logged-in user: check user meta
			$storedPin = get_user_meta( $user->ID, 'vw_webcamapp_pin', true );
			return '' !== (string) $storedPin && hash_equals( (string) $storedPin, (string) $pin );
		} else {
			// Guest user: extract PIN from username (Guest12345 -> 12345)
			if ( preg_match( '/^Guest(\d{5})$/', $cleanUsername, $matches ) ) {
				$embeddedPin = $matches[1];
				return hash_equals( (string) $embeddedPin, (string) $pin );
			}
			
			return false; // Invalid username format
		}
	}

	/**
	 * Check if user has broadcast permissions
	 * For ppv-live-webcams, performers with the right role can broadcast
	 */
	static function canUserBroadcast( $user ) {
		// Not logged in - guests cannot broadcast
		if ( ! $user || ! $user->ID ) {
			return false;
		}
		
		$options = self::getOptions();
		
		// Check against performer roles
		$performerRoles = self::getRolesPerformer( $options );
		
		// User must have performer role
		if ( $user->roles && is_array( $user->roles ) ) {
			foreach ( $user->roles as $role ) {
				if ( in_array( $role, $performerRoles ) ) {
					return true;
				}
			}
		}
		
		return false;
	}

	/**
	 * Webcam App shortcode
	 * [videowhisper_webcam_app room="myroom" view="BroadcastChat"]
	 */
	static function webcamAppShortcode( $atts ) {
		$options = self::getOptions();

		if ( ! $options['webcamAppEnabled'] ) {
			/* translators: %s: link to the plugin settings page */
			return '<div class="ui segment red">' . sprintf( esc_html__( 'Webcam App is disabled. Enable it in %s.', 'ppv-live-webcams' ), '<a href="' . esc_url( admin_url( 'admin.php?page=live-webcams&tab=webcamapp' ) ) . '">' . esc_html__( 'settings', 'ppv-live-webcams' ) . '</a>' ) . '</div>';
		}

		// Parse attributes
		$atts = shortcode_atts(
			array(
				'room' => '',
				'media' => 'video',
				'call_id' => 0,
				'view' => '', // Empty: config endpoint determines view based on ownership
			),
			$atts,
			'videowhisper_webcam_app'
		);

		$room = sanitize_text_field( $atts['room'] );
		$view = sanitize_text_field( $atts['view'] );

		// Build config URL - use admin-ajax.php for proper authentication/session support
		$configUrl = admin_url( 'admin-ajax.php' );
		$configUrl = add_query_arg(
			array(
				'action' => 'vmls_webcamapp_config',
				'media' => sanitize_key( $atts['media'] ),
				'call_id' => absint( $atts['call_id'] ),
				'room'   => $room,
				'view'   => $view,
			),
			$configUrl
		);

		// Enqueue assets
		$plugin_url  = plugin_dir_url( __FILE__ );
		$plugin_path = plugin_dir_path( __FILE__ );

		// Look for hashed assets from build
		$cssFile = self::webcamAppFindAsset( dirname( $plugin_path ) . '/static/webcamapp/index-*.css', 'webcamapp.css' );
		$jsFile  = self::webcamAppFindAsset( dirname( $plugin_path ) . '/static/webcamapp/index-*.js', 'webcamapp.js' );

		// Enqueue CSS
		self::videochatEnqueueWebrtc( dirname( $plugin_url ) . '/static/webcamapp/' . $cssFile, dirname( $plugin_url ) . '/static/webcamapp/' . $jsFile, 'vw-webcamapp' );

		// Enqueue main JS as module
		// Main script is enqueued by the provider contract above.

		// Use wp_add_inline_script to inject config BEFORE the module loads
		$configData = 'window.videowhisperConfig = { configUrl: ' . wp_json_encode( $configUrl ) . ' };' . "\n" . 'window.videowhisperConfig.extensions = ' . wp_json_encode( \VWS_Videochat_Host_V1::config( self::videochatContext( 'webrtc', 'root' ) ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '; document.cookie = "webcamapp=DoNotCache";';
		wp_add_inline_script( 'vw-webcamapp', $configData, 'before' );

		// Custom CSS
		$customCSS = wp_strip_all_tags( html_entity_decode( stripslashes( $options['webcamAppCSS'] ?? '' ) ) );

		// Build HTML output
		$htmlCode = '<!--VideoWhisper.com - Webcam Streaming WebRTC App-->' . "\n";
		/* translators: %s: link to VideoWhisper.com */
		$htmlCode .= '<noscript>' . sprintf( esc_html__( 'You need to enable JavaScript to run this app. For more details see %s.', 'ppv-live-webcams' ), '<a href="https://videowhisper.com/">VideoWhisper.com</a>' ) . '</noscript>' . "\n";
		$htmlCode .= '<div id="root"></div>' . "\n";
		$htmlCode .= '<style>' . "\n";
		$htmlCode .= '#root {' . "\n";
		$htmlCode .= '	position: fixed !important;' . "\n";
		$htmlCode .= '	top: 0 !important;' . "\n";
		$htmlCode .= '	left: 0 !important;' . "\n";
		$htmlCode .= '	width: 100vw !important;' . "\n";
		$htmlCode .= '	height: 100vh !important;' . "\n";
		$htmlCode .= '	min-height: 100vh !important;' . "\n";
		$htmlCode .= '	z-index: 999999 !important;' . "\n";
		$htmlCode .= '	background-color: #000;' . "\n";
		$htmlCode .= '	display: block;' . "\n";
		$htmlCode .= '	margin: 0 !important;' . "\n";
		$htmlCode .= '	padding: 0 !important;' . "\n";
		$htmlCode .= '}' . "\n";
		$htmlCode .= 'body.webcamapp-active {' . "\n";
		$htmlCode .= '	overflow: hidden !important;' . "\n";
		$htmlCode .= '}' . "\n";
		$htmlCode .= $customCSS . "\n";
		$htmlCode .= '</style>' . "\n";
		$htmlCode .= '<script>' . "\n";
		$htmlCode .= 'document.body.classList.add("webcamapp-active");' . "\n";
		$htmlCode .= '</script>' . "\n";

		return $htmlCode;
	}

	/**
	 * Locate hashed build assets if available.
	 */
	static function webcamAppFindAsset( $globPattern, $defaultFile ) {
		$matches = glob( $globPattern );
		if ( $matches ) {
			usort(
				$matches,
				function ( $a, $b ) {
					return filemtime( $b ) <=> filemtime( $a );
				}
			);
			return basename( $matches[0] );
		}

		return $defaultFile;
	}

	/**
	 * Get all build asset files for debugging/admin.
	 */
	static function webcamAppGetBuildInfo() {
		$plugin_path = dirname( plugin_dir_path( __FILE__ ) );
		$assets_dir  = $plugin_path . '/static/webcamapp/';

		$info = array(
			'assets_path'   => $assets_dir,
			'assets_url'    => plugin_dir_url( __FILE__ ) . '../static/webcamapp/',
			'exists'        => is_dir( $assets_dir ),
			'files'         => array(),
			'chunks_found'  => array(),
			'main_js'       => null,
			'main_css'      => null,
		);

		if ( $info['exists'] ) {
			$files = glob( $assets_dir . '*' );
			foreach ( $files as $file ) {
				if ( is_file( $file ) ) {
					$name              = basename( $file );
					$info['files'][]   = $name;
					$info['main_js']   = ( preg_match( '/^index-.*\.js$/', $name ) ) ? $name : $info['main_js'];
					$info['main_css']  = ( preg_match( '/^index-.*\.css$/', $name ) ) ? $name : $info['main_css'];
					if ( preg_match( '/^[a-z]+-[A-Z0-9]+\.js$/', $name ) && $name !== $info['main_js'] ) {
						$info['chunks_found'][] = $name;
					}
				}
			}
		}

		return $info;
	}

	/**
	 * Default options for Webcam App
	 */
	static function webcamAppDefaults() {
		return array(
			'webcamAppEnabled'            => 0,
			'webcamAppDefaultView'        => 'BroadcastChat',
			'webcamAppShowURL'            => 1,
			'webcamAppShowExitButton'     => 1,
			'webcamAppSnapshotsEnabled'   => 1,
			'webcamAppSnapshotTimeout'    => 2000,
			'webcamAppSnapshotInterval'   => 20000,
			'webcamAppSnapshotMaxWidth'   => 0,
			'webcamAppSnapshotMaxHeight'  => 0,
			'webcamAppSnapshotQuality'    => 0.9,
			'webcamAppStreamWidth'        => 640,
			'webcamAppStreamHeight'       => 360,
			'webcamAppStreamFramerate'    => 15,
			'webcamAppStreamVideoBitrate' => 750,
			'webcamAppStreamAudioBitrate' => 32,
			'webcamAppMaxResolutionHeight' => 1080,
			'webcamAppMaxBitrate'         => 3500,
			'webcamAppMaxAudioBitrate'    => 128,
			'webcamAppDevelopment'        => 0,
			'webcamAppCSS'                => '',
			'webcamAppWatermarkImage'     => 'watermark.png',
			'webcamAppWatermarkUrl'       => 'https://consult.videowhisper.com',
		);
	}

	/**
	 * Render Webcam App settings tab in admin
	 */
	static function webcamAppOptions( $active_tab ) {
        self::streamingSecuritySettings( 'login' );
		$optionsDefault = self::adminOptionsDefault();
		$options        = array_merge( $optionsDefault, self::getOptions() );
		$currentUser    = wp_get_current_user();
		$currentUserPin = ( $currentUser && $currentUser->ID ) ? self::getUserPin( $currentUser->ID ) : '';
		$planProps      = \VideoWhisper_Streaming_Properties_V1::normalize( ! empty( $options['vwsPlanProperties'] ) ? json_decode( $options['vwsPlanProperties'], true ) : array() );
		$hasPlanLimits  = is_array( $planProps ) && ! empty( $options['vwsAccountToken'] );
		$streamLimits   = array(
			'width'        => $hasPlanLimits && ! empty( $planProps['width'] ) ? intval( $planProps['width'] ) : 1920,
			'height'       => $hasPlanLimits && ! empty( $planProps['height'] ) ? intval( $planProps['height'] ) : 1080,
			'frameRate'    => $hasPlanLimits && ! empty( $planProps['frameRate'] ) ? intval( $planProps['frameRate'] ) : 60,
			'bitrate'      => $hasPlanLimits && ! empty( $planProps['bitrate'] ) ? intval( $planProps['bitrate'] ) : 10000,
			'audioBitrate' => $hasPlanLimits && ! empty( $planProps['audioBitrate'] ) ? intval( $planProps['audioBitrate'] ) : 320,
		);

		if ( $active_tab !== 'webcamapp' ) {
			return;
		}

		?>
<h3><?php esc_html_e( 'Webcam App Integration', 'ppv-live-webcams' ); ?></h3>
<p><?php esc_html_e( 'Direct calls let each participant choose video with chat, microphone with chat, or text only before joining. Text participation requests no devices. Use media=audio or media=text in the app shortcode to select a starting mode. The Simple Webcam App does not bill private calls; paid calls use the HTML5 app.', 'ppv-live-webcams' ); ?></p>
<p><?php esc_html_e( 'Configures the WebRTC Webcam Streaming App - a modern React-based app for real-time webcam broadcasting and chat. Performers can use this via the Simple Broadcast group mode.', 'ppv-live-webcams' ); ?>
<br><?php esc_html_e( 'Requires VideoWhisper WebRTC Server configured with socket address and account credentials (Server tab).', 'ppv-live-webcams' ); ?>
<br><a href="https://consult.videowhisper.com" target="_blank"><?php esc_html_e( 'Consult VideoWhisper', 'ppv-live-webcams' ); ?></a></p>

<h4><?php esc_html_e( 'Enable Webcam App', 'ppv-live-webcams' ); ?></h4>
<select name="webcamAppEnabled" id="webcamAppEnabled">
	<option value="1" <?php selected( $options['webcamAppEnabled'] ?? 0, 1 ); ?>><?php esc_html_e( 'Enabled', 'ppv-live-webcams' ); ?></option>
	<option value="0" <?php selected( $options['webcamAppEnabled'] ?? 0, 0 ); ?>><?php esc_html_e( 'Disabled', 'ppv-live-webcams' ); ?></option>
</select>
<br><?php esc_html_e( 'Enable the WebRTC Webcam Streaming App. When enabled, performers can select Simple Broadcast mode to use this interface.', 'ppv-live-webcams' ); ?>

<h3><?php esc_html_e( 'VideoWhisper Server Configuration', 'ppv-live-webcams' ); ?></h3>

<h4><?php esc_html_e( 'Login Validation URL', 'ppv-live-webcams' ); ?></h4>
<?php $loginValidationUrl = admin_url( 'admin-ajax.php?action=vmls_webcamapp_login' ); ?>
<div style="display: flex; gap: 8px; align-items: center; max-width: 960px;">
	<input type="text" id="vmlsWebcamAppLoginUrl" readonly value="<?php echo esc_attr( $loginValidationUrl ); ?>" style="flex: 1; font-family: monospace;" onclick="this.select();" />
	<button type="button" class="button" id="vmlsWebcamAppLoginUrlCopy"><?php esc_html_e( 'Copy', 'ppv-live-webcams' ); ?></button>
</div>
<script>
(function() {
	var input = document.getElementById('vmlsWebcamAppLoginUrl');
	var button = document.getElementById('vmlsWebcamAppLoginUrlCopy');
	if (!input || !button) return;

	var textCopy = '<?php echo esc_js( __( 'Copy', 'ppv-live-webcams' ) ); ?>';
	var textCopied = '<?php echo esc_js( __( 'Copied', 'ppv-live-webcams' ) ); ?>';
	var textManual = '<?php echo esc_js( __( 'Copy manually', 'ppv-live-webcams' ) ); ?>';

	function setButtonText(value) {
		button.textContent = value;
		setTimeout(function() {
			button.textContent = textCopy;
		}, 1200);
	}

	function copyFallback() {
		input.focus();
		input.select();
		try {
			if (document.execCommand('copy')) {
				setButtonText(textCopied);
			} else {
				setButtonText(textManual);
			}
		} catch (e) {
			setButtonText(textManual);
		}
	}

	button.addEventListener('click', function() {
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(input.value).then(function() {
				setButtonText(textCopied);
			}).catch(function() {
				copyFallback();
			});
			return;
		}

		copyFallback();
	});
})();
</script>
<br><?php esc_html_e( 'Connected accounts configure this URL automatically. For manual setup, configure it in your VideoWhisper Server account settings as the', 'ppv-live-webcams' ); ?> <strong>loginURL</strong>. <?php esc_html_e( 'The server calls this endpoint to validate user PIN authentication.', 'ppv-live-webcams' ); ?>
<br><?php esc_html_e( 'Receives:', 'ppv-live-webcams' ); ?> <code>token</code>, <code>user</code>, <code>pin</code> &mdash; <?php esc_html_e( 'returns login validation response.', 'ppv-live-webcams' ); ?>

<h4><?php esc_html_e( 'Show URL Sharing', 'ppv-live-webcams' ); ?></h4>
<select name="webcamAppShowURL" id="webcamAppShowURL">
	<option value="1" <?php selected( $options['webcamAppShowURL'] ?? 1, 1 ); ?>><?php esc_html_e( 'Yes', 'ppv-live-webcams' ); ?></option>
	<option value="0" <?php selected( $options['webcamAppShowURL'] ?? 1, 0 ); ?>><?php esc_html_e( 'No', 'ppv-live-webcams' ); ?></option>
</select>
<br><?php esc_html_e( 'Show URL copy buttons in the app for easy room sharing.', 'ppv-live-webcams' ); ?>

<h4><?php esc_html_e( 'Show Exit Button', 'ppv-live-webcams' ); ?></h4>
<select name="webcamAppShowExitButton" id="webcamAppShowExitButton">
	<option value="1" <?php selected( $options['webcamAppShowExitButton'] ?? 1, 1 ); ?>><?php esc_html_e( 'Yes', 'ppv-live-webcams' ); ?></option>
	<option value="0" <?php selected( $options['webcamAppShowExitButton'] ?? 1, 0 ); ?>><?php esc_html_e( 'No', 'ppv-live-webcams' ); ?></option>
</select>
<br><?php esc_html_e( 'Show a door/exit button in the app. Broadcasters return to the performer dashboard page, viewers return to the webcams list page (configured in the Pages tab). Hidden automatically if the corresponding page is not set.', 'ppv-live-webcams' ); ?>

<h3><?php esc_html_e( 'Snapshots', 'ppv-live-webcams' ); ?></h3>

<h4><?php esc_html_e( 'Enable BroadcastChat Snapshots', 'ppv-live-webcams' ); ?></h4>
<select name="webcamAppSnapshotsEnabled" id="webcamAppSnapshotsEnabled">
	<option value="1" <?php selected( $options['webcamAppSnapshotsEnabled'] ?? 1, 1 ); ?>><?php esc_html_e( 'Enabled', 'ppv-live-webcams' ); ?></option>
	<option value="0" <?php selected( $options['webcamAppSnapshotsEnabled'] ?? 1, 0 ); ?>><?php esc_html_e( 'Disabled', 'ppv-live-webcams' ); ?></option>
</select>
<br><?php esc_html_e( 'When enabled, BroadcastChat sends camera snapshots to update room thumbnails and live activity.', 'ppv-live-webcams' ); ?>

<h4><?php esc_html_e( 'Initial Snapshot Timeout (ms)', 'ppv-live-webcams' ); ?></h4>
<input type="number" name="webcamAppSnapshotTimeout" id="webcamAppSnapshotTimeout" value="<?php echo esc_attr( $options['webcamAppSnapshotTimeout'] ?? 2000 ); ?>" min="0" max="600000" step="100" />
<br><?php esc_html_e( 'Delay before first snapshot after stream goes live.', 'ppv-live-webcams' ); ?>

<h4><?php esc_html_e( 'Snapshot Interval (ms)', 'ppv-live-webcams' ); ?></h4>
<input type="number" name="webcamAppSnapshotInterval" id="webcamAppSnapshotInterval" value="<?php echo esc_attr( $options['webcamAppSnapshotInterval'] ?? 20000 ); ?>" min="0" max="600000" step="100" />
<br><?php esc_html_e( 'Interval between additional snapshots. Use 0 to disable repeated snapshots.', 'ppv-live-webcams' ); ?>

<h4><?php esc_html_e( 'Snapshot Max Width (px)', 'ppv-live-webcams' ); ?></h4>
<input type="number" name="webcamAppSnapshotMaxWidth" id="webcamAppSnapshotMaxWidth" value="<?php echo esc_attr( $options['webcamAppSnapshotMaxWidth'] ?? 0 ); ?>" min="0" max="4096" />
<br><?php esc_html_e( 'Optional browser-side max width before upload. 0 keeps camera width.', 'ppv-live-webcams' ); ?>

<h4><?php esc_html_e( 'Snapshot Max Height (px)', 'ppv-live-webcams' ); ?></h4>
<input type="number" name="webcamAppSnapshotMaxHeight" id="webcamAppSnapshotMaxHeight" value="<?php echo esc_attr( $options['webcamAppSnapshotMaxHeight'] ?? 0 ); ?>" min="0" max="4096" />
<br><?php esc_html_e( 'Optional browser-side max height before upload. 0 keeps camera height.', 'ppv-live-webcams' ); ?>

<h4><?php esc_html_e( 'Snapshot JPEG Quality', 'ppv-live-webcams' ); ?></h4>
<input type="number" name="webcamAppSnapshotQuality" id="webcamAppSnapshotQuality" value="<?php echo esc_attr( $options['webcamAppSnapshotQuality'] ?? 0.9 ); ?>" min="0.1" max="1" step="0.05" />
<br><?php esc_html_e( 'Browser-side JPEG quality used before upload (0.1 - 1.0).', 'ppv-live-webcams' ); ?>

<h3><?php esc_html_e( 'Branding', 'ppv-live-webcams' ); ?></h3>

<h4><?php esc_html_e( 'Watermark Image', 'ppv-live-webcams' ); ?></h4>
<input type="text" name="webcamAppWatermarkImage" id="webcamAppWatermarkImage" value="<?php echo esc_attr( $options['webcamAppWatermarkImage'] ?? 'watermark.png' ); ?>" style="width: 100%;" />
<br><?php esc_html_e( 'Filename of the watermark image placed in the app\'s', 'ppv-live-webcams' ); ?> <code>static/webcamapp/</code> <?php esc_html_e( 'folder, or a full URL to an accessible image.', 'ppv-live-webcams' ); ?>

<h4><?php esc_html_e( 'Watermark Link URL', 'ppv-live-webcams' ); ?></h4>
<input type="text" name="webcamAppWatermarkUrl" id="webcamAppWatermarkUrl" value="<?php echo esc_attr( $options['webcamAppWatermarkUrl'] ?? 'https://consult.videowhisper.com' ); ?>" style="width: 100%;" />
<br><?php esc_html_e( 'URL opened when the watermark image is clicked. Leave empty to disable the link.', 'ppv-live-webcams' ); ?>

<h3><?php esc_html_e( 'Stream Settings', 'ppv-live-webcams' ); ?></h3>

	<h4><?php esc_html_e( 'Stream Width', 'ppv-live-webcams' ); ?></h4>
	<input type="number" name="webcamAppStreamWidth" id="webcamAppStreamWidth" value="<?php echo esc_attr( $options['webcamAppStreamWidth'] ?? 640 ); ?>" min="320" max="<?php echo esc_attr( $streamLimits['width'] ); ?>" />
	<br><?php esc_html_e( 'Default: 640 pixels.', 'ppv-live-webcams' ); ?> <?php echo $hasPlanLimits ? esc_html( sprintf( /* translators: 1: maximum value, 2: unit (pixels, fps or kbps) */ __( 'Connected plan maximum: %1$s %2$s.', 'ppv-live-webcams' ), $streamLimits['width'], 'pixels' ) ) : esc_html__( 'Connect a VideoWhisper account to show plan maximums.', 'ppv-live-webcams' ); ?>

	<h4><?php esc_html_e( 'Stream Height', 'ppv-live-webcams' ); ?></h4>
	<input type="number" name="webcamAppStreamHeight" id="webcamAppStreamHeight" value="<?php echo esc_attr( $options['webcamAppStreamHeight'] ?? 360 ); ?>" min="240" max="<?php echo esc_attr( $streamLimits['height'] ); ?>" />
	<br><?php esc_html_e( 'Default: 360 pixels.', 'ppv-live-webcams' ); ?> <?php echo $hasPlanLimits ? esc_html( sprintf( /* translators: 1: maximum value, 2: unit (pixels, fps or kbps) */ __( 'Connected plan maximum: %1$s %2$s.', 'ppv-live-webcams' ), $streamLimits['height'], 'pixels' ) ) : esc_html__( 'Connect a VideoWhisper account to show plan maximums.', 'ppv-live-webcams' ); ?>

	<h4><?php esc_html_e( 'Frame Rate (fps)', 'ppv-live-webcams' ); ?></h4>
	<input type="number" name="webcamAppStreamFramerate" id="webcamAppStreamFramerate" value="<?php echo esc_attr( $options['webcamAppStreamFramerate'] ?? 15 ); ?>" min="10" max="<?php echo esc_attr( $streamLimits['frameRate'] ); ?>" />
	<br><?php esc_html_e( 'Default: 15 fps.', 'ppv-live-webcams' ); ?> <?php echo $hasPlanLimits ? esc_html( sprintf( /* translators: 1: maximum value, 2: unit (pixels, fps or kbps) */ __( 'Connected plan maximum: %1$s %2$s.', 'ppv-live-webcams' ), $streamLimits['frameRate'], 'fps' ) ) : esc_html__( 'Connect a VideoWhisper account to show plan maximums.', 'ppv-live-webcams' ); ?>

	<h4><?php esc_html_e( 'Video Bitrate (kbps)', 'ppv-live-webcams' ); ?></h4>
	<input type="number" name="webcamAppStreamVideoBitrate" id="webcamAppStreamVideoBitrate" value="<?php echo esc_attr( $options['webcamAppStreamVideoBitrate'] ?? 750 ); ?>" min="100" max="<?php echo esc_attr( $streamLimits['bitrate'] ); ?>" />
	<br><?php esc_html_e( 'Default: 750 kbps.', 'ppv-live-webcams' ); ?> <?php echo $hasPlanLimits ? esc_html( sprintf( /* translators: 1: maximum value, 2: unit (pixels, fps or kbps) */ __( 'Connected plan maximum: %1$s %2$s.', 'ppv-live-webcams' ), $streamLimits['bitrate'], 'kbps' ) ) : esc_html__( 'Connect a VideoWhisper account to show plan maximums.', 'ppv-live-webcams' ); ?>

	<h4><?php esc_html_e( 'Audio Bitrate (kbps)', 'ppv-live-webcams' ); ?></h4>
	<input type="number" name="webcamAppStreamAudioBitrate" id="webcamAppStreamAudioBitrate" value="<?php echo esc_attr( $options['webcamAppStreamAudioBitrate'] ?? 32 ); ?>" min="16" max="<?php echo esc_attr( $streamLimits['audioBitrate'] ); ?>" />
	<br><?php esc_html_e( 'Default: 32 kbps.', 'ppv-live-webcams' ); ?> <?php echo $hasPlanLimits ? esc_html( sprintf( /* translators: 1: maximum value, 2: unit (pixels, fps or kbps) */ __( 'Connected plan maximum: %1$s %2$s.', 'ppv-live-webcams' ), $streamLimits['audioBitrate'], 'kbps' ) ) : esc_html__( 'Connect a VideoWhisper account to show plan maximums.', 'ppv-live-webcams' ); ?>

<h3><?php esc_html_e( 'Advanced', 'ppv-live-webcams' ); ?></h3>

<h4><?php esc_html_e( 'Development Mode', 'ppv-live-webcams' ); ?></h4>
<select name="webcamAppDevelopment" id="webcamAppDevelopment">
	<option value="1" <?php selected( $options['webcamAppDevelopment'] ?? 0, 1 ); ?>><?php esc_html_e( 'Enabled', 'ppv-live-webcams' ); ?></option>
	<option value="0" <?php selected( $options['webcamAppDevelopment'] ?? 0, 0 ); ?>><?php esc_html_e( 'Disabled', 'ppv-live-webcams' ); ?></option>
</select>
<br><?php esc_html_e( 'Enable verbose console logging and troubleshooting features in the app.', 'ppv-live-webcams' ); ?>

<h4><?php esc_html_e( 'Custom CSS', 'ppv-live-webcams' ); ?></h4>
<textarea name="webcamAppCSS" id="webcamAppCSS" rows="5" cols="80" style="width: 100%; max-width: 600px;"><?php echo esc_textarea( $options['webcamAppCSS'] ?? '' ); ?></textarea>
<br><?php esc_html_e( 'Custom CSS applied to the webcam app interface.', 'ppv-live-webcams' ); ?>

<h4><?php esc_html_e( 'Endpoints', 'ppv-live-webcams' ); ?></h4>
<ul>
	<li><?php esc_html_e( 'Config:', 'ppv-live-webcams' ); ?> <code><?php echo esc_html( admin_url( 'admin-ajax.php?action=vmls_webcamapp_config' ) ); ?></code></li>
	<li><?php esc_html_e( 'Login:', 'ppv-live-webcams' ); ?> <code><?php echo esc_html( admin_url( 'admin-ajax.php?action=vmls_webcamapp_login' ) ); ?></code></li>
	<li><?php esc_html_e( 'Snapshot:', 'ppv-live-webcams' ); ?> <code><?php echo esc_html( admin_url( 'admin-ajax.php?action=vmls_webcamapp_snapshot' ) ); ?></code></li>
</ul>

<h3><?php esc_html_e( 'Troubleshooting', 'ppv-live-webcams' ); ?></h3>
		<?php if ( $currentUser && $currentUser->ID ) : ?>
			<p><?php esc_html_e( 'Compare the current admin account below with the values shown by the browser app config and what the VideoWhisper server sends to the loginURL endpoint.', 'ppv-live-webcams' ); ?></p>
			<ul>
				<li><?php esc_html_e( 'Current admin user:', 'ppv-live-webcams' ); ?> <code><?php echo esc_html( $currentUser->user_login ); ?></code></li>
				<li><?php esc_html_e( 'Current admin Webcam App PIN:', 'ppv-live-webcams' ); ?> <code><?php echo esc_html( $currentUserPin ); ?></code></li>
				<li><?php esc_html_e( 'Expected app auth pair for this user:', 'ppv-live-webcams' ); ?> <code><?php echo esc_html( $currentUser->user_login ); ?></code> / <code><?php echo esc_html( $currentUserPin ); ?></code></li>
				<li><?php esc_html_e( 'Owner preview note:', 'ppv-live-webcams' ); ?> <code><?php echo esc_html( $currentUser->user_login . '_view####' ); ?></code> <?php esc_html_e( '(random 4-digit suffix) is accepted for Play view and validated against the same PIN after stripping the suffix.', 'ppv-live-webcams' ); ?></li>
				<li><?php esc_html_e( 'LoginURL request support:', 'ppv-live-webcams' ); ?> <?php esc_html_e( 'this endpoint now accepts GET or POST parameters for token, user, pin, and room.', 'ppv-live-webcams' ); ?></li>
				<li><?php esc_html_e( 'Node server request format:', 'ppv-live-webcams' ); ?> <?php esc_html_e( 'videowhisper-webrtc sends a JSON POST body with account, token, user, and pin when validating the socket connection.', 'ppv-live-webcams' ); ?></li>
			</ul>
		<?php else : ?>
			<p><?php esc_html_e( 'No logged-in admin user is available to inspect a stored Webcam App PIN.', 'ppv-live-webcams' ); ?></p>
		<?php endif; ?>

<h4><?php esc_html_e( 'Shortcode', 'ppv-live-webcams' ); ?></h4>
<code>[videowhisper_ppv_webcam_app room="roomname" view="BroadcastChat"]</code>
<br><?php esc_html_e( 'Embed the webcam app on any post or page. Performers are automatically placed in BroadcastChat view, viewers in PlayChat.', 'ppv-live-webcams' ); ?>
<br><?php esc_html_e( 'Legacy alias [videowhisper_webcam_app] is only used when no other plugin already registered that shortcode.', 'ppv-live-webcams' ); ?>

		<?php
	}
}
