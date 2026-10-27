<?php
namespace VideoWhisper\LiveWebcams;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * VideoWhisper Site Manager AI integration.
 */
trait SiteManagerAI {
	/**
	 * Registers Site Manager integration hooks.
	 *
	 * @return void
	 */
	static function site_manager_ai_hooks() {
		add_filter( 'vwsm_ai_plugin_integrations', array( __CLASS__, 'vwsm_ai_plugin_integrations' ) );
		add_filter( 'vwsm_ai_plugin_option_integrations', array( __CLASS__, 'vwsm_ai_plugin_option_integrations' ) );
		add_filter( 'vwsm_write_rate_limit_mcp_tools', array( __CLASS__, 'vwsm_ai_write_rate_limit_tools' ), 10, 2 );
	}

	/**
	 * Registers PPV Live Webcams plugin context and tools for Site Manager agents.
	 *
	 * @param array $plugins Existing integrations.
	 * @return array
	 */
	static function vwsm_ai_plugin_integrations( $plugins ) {
		$plugins = is_array( $plugins ) ? $plugins : array();

		$plugins['ppv_live_webcams'] = array(
			'slug'         => 'ppv_live_webcams',
			'name'         => __( 'Paid Videochat - PPV Live Webcams', 'ppv-live-webcams' ),
			'description'  => __( 'PaidVideochat platform tools for configuration, performer approval, moderation, and performer room setup.', 'ppv-live-webcams' ),
			'instructions' => self::vwsm_ai_plugin_instructions(),
			'context_callback' => array( __CLASS__, 'vwsm_ai_plugin_context' ),
			'actions'      => array(
				'settings_updated'        => array(
					'name'                => 'ppv_live_webcams_settings_updated',
					'slug'                => 'settings_updated',
					'module'              => 'ppv_live_webcams',
					'description'         => __( 'Notify PPV Live Webcams that named settings changed so it can refresh derived configuration such as rewrite rules and encoded settings.', 'ppv-live-webcams' ),
					'instructions'        => __( 'Call after updating VWliveWebcamsOptions through Site Manager Pro. Include updated setting keys such as custom_post, rolePerformer, roleClient, profileFieldsConfig, recordFieldsConfig, groupModesConfig, or groupModes.', 'ppv-live-webcams' ),
					'pro_required'        => true,
					'capability'          => 'manage_options',
					'permission_callback' => array( __CLASS__, 'vwsm_ai_can_admin' ),
					'inputSchema'         => array(
						'type'       => 'object',
						'properties' => array(
							'settings' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
							'updated_settings' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
						),
					),
					'callback'            => array( __CLASS__, 'vwsm_ai_settings_updated' ),
				),
				'get_status'              => array(
					'name'                => 'ppv_live_webcams_get_status',
					'slug'                => 'get_status',
					'module'              => 'ppv_live_webcams',
					'description'         => __( 'Get PaidVideochat platform status, counters, main admin pages, and configuration instructions.', 'ppv-live-webcams' ),
					'instructions'        => __( 'Use before making site-wide configuration changes. This is admin-only because it exposes platform and approval counters.', 'ppv-live-webcams' ),
					'pro_required'        => true,
					'capability'          => 'manage_options',
					'permission_callback' => array( __CLASS__, 'vwsm_ai_can_admin' ),
					'inputSchema'         => array( 'type' => 'object', 'properties' => new \stdClass() ),
					'read_only'           => true,
					'callback'            => array( __CLASS__, 'vwsm_ai_get_status' ),
				),
				'list_pending_performers' => array(
					'name'                => 'ppv_live_webcams_list_pending_performers',
					'slug'                => 'list_pending_performers',
					'module'              => 'ppv_live_webcams',
					'description'         => __( 'List pending performers/providers with administrative record fields for moderator review.', 'ppv-live-webcams' ),
					'instructions'        => __( 'Moderators may use this with the free Site Manager plugin. Review submitted administrative records before approving, rejecting, or suspending a provider.', 'ppv-live-webcams' ),
					'permission_callback' => array( __CLASS__, 'vwsm_ai_can_moderate' ),
					'inputSchema'         => array(
						'type'       => 'object',
						'properties' => array(
							'per_page' => array( 'type' => 'integer', 'description' => __( 'Maximum records to return. Default 20, max 100.', 'ppv-live-webcams' ) ),
						),
					),
					'read_only'           => true,
					'callback'            => array( __CLASS__, 'vwsm_ai_list_pending_performers' ),
				),
				'approve_user'            => array(
					'name'                => 'ppv_live_webcams_approve_user',
					'slug'                => 'approve_user',
					'module'              => 'ppv_live_webcams',
					'description'         => __( 'Approve a pending performer/provider by user ID or username.', 'ppv-live-webcams' ),
					'permission_callback' => array( __CLASS__, 'vwsm_ai_can_moderate' ),
					'inputSchema'         => self::vwsm_ai_user_action_schema(),
					'callback'            => array( __CLASS__, 'vwsm_ai_approve_user' ),
				),
				'reject_user'             => array(
					'name'                => 'ppv_live_webcams_reject_user',
					'slug'                => 'reject_user',
					'module'              => 'ppv_live_webcams',
					'description'         => __( 'Reject a pending performer/provider by user ID or username with a moderator message.', 'ppv-live-webcams' ),
					'permission_callback' => array( __CLASS__, 'vwsm_ai_can_moderate' ),
					'inputSchema'         => array(
						'type'       => 'object',
						'required'   => array( 'message' ),
						'properties' => array_merge(
							self::vwsm_ai_user_identifier_properties(),
							array(
								'message' => array( 'type' => 'string', 'description' => __( 'Message stored as the rejection reason.', 'ppv-live-webcams' ) ),
							)
						),
					),
					'callback'            => array( __CLASS__, 'vwsm_ai_reject_user' ),
				),
				'set_user_suspended'      => array(
					'name'                => 'ppv_live_webcams_set_user_suspended',
					'slug'                => 'set_user_suspended',
					'module'              => 'ppv_live_webcams',
					'description'         => __( 'Set or clear performer/provider suspended status.', 'ppv-live-webcams' ),
					'permission_callback' => array( __CLASS__, 'vwsm_ai_can_moderate' ),
					'inputSchema'         => array(
						'type'       => 'object',
						'required'   => array( 'suspended' ),
						'properties' => array_merge(
							self::vwsm_ai_user_identifier_properties(),
							array(
								'suspended' => array( 'type' => 'boolean', 'description' => __( 'True to suspend, false to clear suspension.', 'ppv-live-webcams' ) ),
							)
						),
					),
					'callback'            => array( __CLASS__, 'vwsm_ai_set_user_suspended' ),
				),
				'list_my_rooms'           => array(
					'name'                => 'ppv_live_webcams_list_my_rooms',
					'slug'                => 'list_my_rooms',
					'module'              => 'ppv_live_webcams',
					'description'         => __( 'List webcam rooms owned by the current performer.', 'ppv-live-webcams' ),
					'permission_callback' => array( __CLASS__, 'vwsm_ai_can_performer' ),
					'inputSchema'         => array(
						'type'       => 'object',
						'properties' => array(
							'per_page' => array( 'type' => 'integer', 'description' => __( 'Maximum rooms to return. Default 20, max 100.', 'ppv-live-webcams' ) ),
						),
					),
					'read_only'           => true,
					'callback'            => array( __CLASS__, 'vwsm_ai_list_my_rooms' ),
				),
				'get_my_room'             => array(
					'name'                => 'ppv_live_webcams_get_my_room',
					'slug'                => 'get_my_room',
					'module'              => 'ppv_live_webcams',
					'description'         => __( 'Get one webcam room owned by the current performer.', 'ppv-live-webcams' ),
					'permission_callback' => array( __CLASS__, 'vwsm_ai_can_performer' ),
					'inputSchema'         => array(
						'type'       => 'object',
						'required'   => array( 'room' ),
						'properties' => array(
							'room' => array( 'type' => 'string', 'description' => __( 'Room post ID or slug.', 'ppv-live-webcams' ) ),
						),
					),
					'read_only'           => true,
					'callback'            => array( __CLASS__, 'vwsm_ai_get_my_room' ),
				),
				'update_my_room'          => array(
					'name'                => 'ppv_live_webcams_update_my_room',
					'slug'                => 'update_my_room',
					'module'              => 'ppv_live_webcams',
					'description'         => __( 'Update permitted room setup fields and profile custom fields for the current performer.', 'ppv-live-webcams' ),
					'instructions'        => __( 'Use for fields available on the performer room Setup tab: title/content/status, room label/brief, CPM values, group mode, modern mode toggles, and profile fields configured by administrators.', 'ppv-live-webcams' ),
					'permission_callback' => array( __CLASS__, 'vwsm_ai_can_performer' ),
					'inputSchema'         => array(
						'type'       => 'object',
						'required'   => array( 'room' ),
						'properties' => array(
							'room'    => array( 'type' => 'string', 'description' => __( 'Room post ID or slug.', 'ppv-live-webcams' ) ),
							'title'   => array( 'type' => 'string' ),
							'content' => array( 'type' => 'string' ),
							'status'  => array( 'type' => 'string', 'enum' => array( 'draft', 'pending', 'publish', 'private' ) ),
							'meta'    => array( 'type' => 'object', 'description' => __( 'Allowed room custom post metas.', 'ppv-live-webcams' ) ),
						),
					),
					'callback'            => array( __CLASS__, 'vwsm_ai_update_my_room' ),
				),
			),
			'options'      => self::vwsm_ai_plugin_option_integrations( array() ),
		);

		return $plugins;
	}

	/**
	 * Registers whitelisted PPV Live Webcams option metadata for Site Manager Pro.
	 *
	 * @param array $options Existing option integrations.
	 * @return array
	 */
	static function vwsm_ai_plugin_option_integrations( $options ) {
		$options = is_array( $options ) ? $options : array();
		$options['ppv_live_webcams_options'] = array(
			'slug'         => 'ppv_live_webcams_options',
			'plugin'       => 'ppv_live_webcams',
			'option_name'  => 'VWliveWebcamsOptions',
			'pro_required' => true,
			'capability'   => 'manage_options',
			'instructions' => __( 'Main PaidVideochat configuration option. For site-type changes, update the complete option value, then call ppv_live_webcams_settings_updated with changed keys. Customize performer/client/studio role labels, the custom post type slug, profile fields, administrative record fields, pages, and group chat modes from this option.', 'ppv-live-webcams' ),
			'sections'     => self::vwsm_ai_option_sections(),
		);

		return $options;
	}

	/**
	 * Adds PPV write tools to Site Manager write-rate limits.
	 *
	 * @param array $write_tools Write tool names.
	 * @param array $payload Request payload.
	 * @return array
	 */
	static function vwsm_ai_write_rate_limit_tools( $write_tools, $payload ) {
		unset( $payload );
		$write_tools = is_array( $write_tools ) ? $write_tools : array();
		$write_tools = array_merge(
			$write_tools,
			array(
				'ppv_live_webcams_settings_updated',
				'ppv_live_webcams_approve_user',
				'ppv_live_webcams_reject_user',
				'ppv_live_webcams_set_user_suspended',
				'ppv_live_webcams_update_my_room',
			)
		);

		return array_values( array_unique( array_map( 'sanitize_key', $write_tools ) ) );
	}

	/**
	 * Handles settings-updated notifications after agent option changes.
	 *
	 * @param array $arguments Tool arguments.
	 * @return array
	 */
	static function vwsm_ai_settings_updated( $arguments ) {
		$options  = self::getOptions();
		$settings = array_merge(
			(array) ( $arguments['settings'] ?? array() ),
			(array) ( $arguments['updated_settings'] ?? array() )
		);
		$settings = array_values( array_unique( array_filter( array_map( 'sanitize_key', $settings ) ) ) );
		$warnings = array();
		$actions  = array();

		if ( self::vwsm_ai_settings_include_any( $settings, array( 'custom_post', 'room_slug', 'rewrite_slug' ) ) ) {
			self::webcam_post();
			flush_rewrite_rules( false );
			$actions[] = __( 'Refreshed webcam room post type rewrite rules.', 'ppv-live-webcams' );
		}

		foreach ( array( 'profileFieldsConfig' => 'profileFields', 'recordFieldsConfig' => 'recordFields', 'groupModesConfig' => 'groupModes' ) as $config_key => $target_key ) {
			if ( self::vwsm_ai_settings_include_any( $settings, array( $config_key, $target_key ) ) && ! empty( $options[ $config_key ] ) && is_string( $options[ $config_key ] ) ) {
				$parsed = parse_ini_string( $options[ $config_key ], true );
				if ( false !== $parsed ) {
					$options[ $target_key ] = 'groupModes' === $target_key ? self::vwsm_ai_simplify_group_modes( $parsed ) : $parsed;
					update_option( 'VWliveWebcamsOptions', $options, false );
					$actions[] = sprintf( /* translators: 1: configuration key, 2: target option key */ __( 'Parsed %1$s into %2$s.', 'ppv-live-webcams' ), $config_key, $target_key );
				} else {
					$warnings[] = sprintf( /* translators: %s: configuration key */ __( '%s could not be parsed as INI; the previous structured option value was kept.', 'ppv-live-webcams' ), $config_key );
				}
			}
		}

		if ( self::vwsm_ai_settings_include_any( $settings, array( 'groupmodes', 'groupmodesconfig' ) ) ) {
			$options['groupModes'] = self::vwsm_ai_simplify_group_modes( (array) ( $options['groupModes'] ?? array() ) );
			update_option( 'VWliveWebcamsOptions', $options, false );
			$actions[] = __( 'Simplified group chat mode parameters for current HTML5 Videochat and Webcam App integrations.', 'ppv-live-webcams' );
		}

		if ( self::vwsm_ai_settings_include_any( $settings, array( 'profilefieldsconfig', 'recordfieldsconfig', 'groupmodesconfig' ) ) ) {
			$warnings[] = __( 'Configuration text fields should remain valid INI syntax because the admin UI parses them with parse_ini_string().', 'ppv-live-webcams' );
		}

		return array(
			'success'  => true,
			'settings' => $settings,
			'actions'  => $actions,
			'warnings' => $warnings,
			'message'  => empty( $actions ) ? __( 'Settings notification received. No derived updates were required.', 'ppv-live-webcams' ) : implode( ' ', $actions ),
		);
	}

	/**
	 * Returns platform status and agent context.
	 *
	 * @return array
	 */
	static function vwsm_ai_get_status() {
		$options   = self::getOptions();
		$post_type = sanitize_key( (string) ( $options['custom_post'] ?? 'webcam' ) );
		$counts    = wp_count_posts( $post_type );
		$pending   = self::usersPendingApproval();

		return array(
			'name'         => 'PaidVideochat - PPV Live Webcams',
			'instructions' => self::vwsm_ai_plugin_instructions(),
			'main_pages'   => self::vwsm_ai_main_pages( $options ),
			'counters'     => array(
				'rooms_publish'       => isset( $counts->publish ) ? absint( $counts->publish ) : 0,
				'rooms_pending'       => isset( $counts->pending ) ? absint( $counts->pending ) : 0,
				'rooms_draft'         => isset( $counts->draft ) ? absint( $counts->draft ) : 0,
				'pending_performers'  => is_array( $pending ) ? count( $pending ) : 0,
				'performer_accounts'  => self::vwsm_ai_count_users_by_roles( self::getRolesPerformer( $options ) ),
			),
			'roles'        => array(
				'performer'  => (string) ( $options['rolePerformer'] ?? 'performer' ),
				'client'     => (string) ( $options['roleClient'] ?? 'client' ),
				'studio'     => (string) ( $options['roleStudio'] ?? 'studio' ),
				'moderators' => (string) ( $options['roleModerators'] ?? '' ),
			),
			'custom_post'  => $post_type,
			'profile_fields' => array_keys( (array) ( $options['profileFields'] ?? array() ) ),
			'record_fields'  => array_keys( (array) ( $options['recordFields'] ?? array() ) ),
			'group_modes'    => array_keys( (array) ( $options['groupModes'] ?? array() ) ),
		);
	}

	/**
	 * Lists pending performers/providers.
	 *
	 * @param array $arguments Tool arguments.
	 * @return array
	 */
	static function vwsm_ai_list_pending_performers( $arguments ) {
		$options  = self::getOptions();
		$per_page = min( 100, max( 1, absint( $arguments['per_page'] ?? 20 ) ) );
		$users    = array_slice( (array) self::usersPendingApproval(), 0, $per_page );
		$records  = array();

		foreach ( $users as $user ) {
			if ( $user instanceof \WP_User ) {
				$records[] = self::vwsm_ai_user_record( $user, $options );
			}
		}

		return array(
			'users' => $records,
			'count' => count( $records ),
		);
	}

	/**
	 * Approves a performer/provider.
	 *
	 * @param array $arguments Tool arguments.
	 * @return array|\WP_Error
	 */
	static function vwsm_ai_approve_user( $arguments ) {
		$user = self::vwsm_ai_resolve_user( $arguments );
		if ( is_wp_error( $user ) ) {
			return $user;
		}

		update_user_meta( $user->ID, 'vwVerified', 1 );
		update_user_meta( $user->ID, 'vwVerifiedTime', time() );
		delete_user_meta( $user->ID, 'vwVerifiedReason' );

		return array(
			'success' => true,
			'message' => sprintf( /* translators: %s: user login name */ __( 'Approved user %s.', 'ppv-live-webcams' ), $user->user_login ),
			'user'    => self::vwsm_ai_user_record( $user, self::getOptions() ),
		);
	}

	/**
	 * Rejects a performer/provider.
	 *
	 * @param array $arguments Tool arguments.
	 * @return array|\WP_Error
	 */
	static function vwsm_ai_reject_user( $arguments ) {
		$user    = self::vwsm_ai_resolve_user( $arguments );
		$message = sanitize_textarea_field( (string) ( $arguments['message'] ?? '' ) );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		if ( '' === $message ) {
			return self::vwsm_ai_error( 'missing_message', __( 'A rejection message is required.', 'ppv-live-webcams' ), 400 );
		}

		update_user_meta( $user->ID, 'vwVerified', 2 );
		update_user_meta( $user->ID, 'vwVerifiedReason', $message );
		update_user_meta( $user->ID, 'vwVerifiedTime', time() );

		return array(
			'success' => true,
			'message' => sprintf( /* translators: %s: user login name */ __( 'Rejected user %s.', 'ppv-live-webcams' ), $user->user_login ),
			'user'    => self::vwsm_ai_user_record( $user, self::getOptions() ),
		);
	}

	/**
	 * Sets suspended status for a performer/provider.
	 *
	 * @param array $arguments Tool arguments.
	 * @return array|\WP_Error
	 */
	static function vwsm_ai_set_user_suspended( $arguments ) {
		$user      = self::vwsm_ai_resolve_user( $arguments );
		$suspended = ! empty( $arguments['suspended'] );
		if ( is_wp_error( $user ) ) {
			return $user;
		}

		if ( $suspended ) {
			update_user_meta( $user->ID, 'vwSuspended', time() );
			update_user_meta( $user->ID, 'adminSuspended', time() );
		} else {
			delete_user_meta( $user->ID, 'vwSuspended' );
			delete_user_meta( $user->ID, 'adminSuspended' );
		}

		return array(
			'success' => true,
			'message' => $suspended ? sprintf( /* translators: %s: user login name */ __( 'Suspended user %s.', 'ppv-live-webcams' ), $user->user_login ) : sprintf( /* translators: %s: user login name */ __( 'Cleared suspension for user %s.', 'ppv-live-webcams' ), $user->user_login ),
			'user'    => self::vwsm_ai_user_record( $user, self::getOptions() ),
		);
	}

	/**
	 * Lists rooms owned by current performer.
	 *
	 * @param array $arguments Tool arguments.
	 * @return array
	 */
	static function vwsm_ai_list_my_rooms( $arguments ) {
		$options  = self::getOptions();
		$user_id  = get_current_user_id();
		$per_page = min( 100, max( 1, absint( $arguments['per_page'] ?? 20 ) ) );
		$rooms    = self::vwsm_ai_current_user_rooms( $options, $per_page );
		$out      = array();

		foreach ( $rooms as $post ) {
			$out[] = self::vwsm_ai_room_record( $post, $options, $user_id );
		}

		return array(
			'rooms' => $out,
			'count' => count( $out ),
		);
	}

	/**
	 * Gets a room owned by current performer.
	 *
	 * @param array $arguments Tool arguments.
	 * @return array|\WP_Error
	 */
	static function vwsm_ai_get_my_room( $arguments ) {
		$options = self::getOptions();
		$post    = self::vwsm_ai_get_room_post( (string) ( $arguments['room'] ?? '' ), $options );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! self::vwsm_ai_current_user_can_access_room( $post->ID ) ) {
			return self::vwsm_ai_error( 'forbidden_room', __( 'You do not have permission to access that room.', 'ppv-live-webcams' ), 403 );
		}

		return self::vwsm_ai_room_record( $post, $options, get_current_user_id() );
	}

	/**
	 * Updates a room owned by current performer.
	 *
	 * @param array $arguments Tool arguments.
	 * @return array|\WP_Error
	 */
	static function vwsm_ai_update_my_room( $arguments ) {
		$options = self::getOptions();
		$post    = self::vwsm_ai_get_room_post( (string) ( $arguments['room'] ?? '' ), $options );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! self::vwsm_ai_current_user_can_access_room( $post->ID ) ) {
			return self::vwsm_ai_error( 'forbidden_room', __( 'You do not have permission to update that room.', 'ppv-live-webcams' ), 403 );
		}

		$updates = array( 'ID' => $post->ID );
		if ( isset( $arguments['title'] ) ) {
			$updates['post_title'] = sanitize_text_field( (string) $arguments['title'] );
		}
		if ( isset( $arguments['content'] ) ) {
			$updates['post_content'] = wp_kses_post( (string) $arguments['content'] );
		}
		if ( isset( $arguments['status'] ) ) {
			$status = sanitize_key( (string) $arguments['status'] );
			if ( in_array( $status, array( 'draft', 'pending', 'publish', 'private' ), true ) ) {
				$updates['post_status'] = $status;
			}
		}
		if ( count( $updates ) > 1 ) {
			wp_update_post( wp_slash( $updates ), true );
		}

		$meta_updates = self::vwsm_ai_update_room_meta( $post->ID, (array) ( $arguments['meta'] ?? array() ), $options );
		$post         = get_post( $post->ID );

		return array(
			'success'      => true,
			'meta_updated' => $meta_updates,
			'room'         => self::vwsm_ai_room_record( $post, $options, get_current_user_id() ),
		);
	}

	/**
	 * Option admin sections for agents.
	 *
	 * @return array
	 */
	static function vwsm_ai_option_sections() {
		return array(
			array(
				'section'      => 'customize',
				'admin_url'    => admin_url( 'admin.php?page=live-webcams&tab=customize' ),
				'instructions' => __( 'Edit role labels and slugs such as performer/client/studio labels and the room custom post type slug. For a fitness site, map performer to trainer and webcam/room to class.', 'ppv-live-webcams' ),
				'settings'     => array( 'rolePerformer', 'roleClient', 'roleStudio', 'rolePerformers', 'roleModerators', 'custom_post' ),
			),
			array(
				'section'      => 'pages',
				'admin_url'    => admin_url( 'admin.php?page=live-webcams&tab=pages' ),
				'instructions' => __( 'Main plugin pages and shortcodes. Use these when explaining navigation or checking whether required pages exist.', 'ppv-live-webcams' ),
				'settings'     => array( 'p_videowhisper_webcams', 'p_videowhisper_webcams_performer', 'p_videowhisper_webcams_studio', 'p_videowhisper_login', 'p_videowhisper_register' ),
			),
			array(
				'section'      => 'profile',
				'admin_url'    => admin_url( 'admin.php?page=live-webcams&tab=profile' ),
				'instructions' => __( 'Room profile fields shown on webcam/class profiles. For fitness classes, use fields such as fitness objectives, trainer expertise, class style, intensity, equipment, and schedule.', 'ppv-live-webcams' ),
				'settings'     => array( 'profileFieldsConfig', 'profileFields' ),
			),
			array(
				'section'      => 'record',
				'admin_url'    => admin_url( 'admin.php?page=live-webcams&tab=record' ),
				'instructions' => __( 'Administrative record fields used for performer/provider verification and private admin notes. For trainer onboarding, collect certifications, specializations, tax/payout details, and verification notes.', 'ppv-live-webcams' ),
				'settings'     => array( 'recordFieldsConfig', 'recordFields' ),
			),
			array(
				'section'      => 'group',
				'admin_url'    => admin_url( 'admin.php?page=live-webcams&tab=group' ),
				'instructions' => __( 'Group chat modes for HTML5 Videochat and Webcam App. Keep modern parameters such as roomInterface, cpm, 2way, cpm2, voyeur, cpmv, room_private, calls_only, requests_disable, room_conference, conference_auto, room_slots, vw_presentationMode, room_audio, room_text, group_disabled, stream_record, stream_record_private, stream_record_all, and room_random.', 'ppv-live-webcams' ),
				'settings'     => array( 'groupModesConfig', 'groupModes' ),
			),
		);
	}

	/**
	 * Returns plugin-level instructions.
	 *
	 * @return string
	 */
	static function vwsm_ai_plugin_instructions() {
		return __( 'Agents can configure PaidVideochat through the whitelisted VWliveWebcamsOptions option in Site Manager Pro, then call ppv_live_webcams_settings_updated with changed setting keys. Admin use cases include rebranding roles, custom post type slug, profile fields, administrative record fields, pages, and group modes. Moderator use cases include reviewing pending performers/providers, approving, rejecting with a message, and suspending accounts. Performer use cases include listing, reading, and updating their own webcam/class rooms through safe room setup metas.', 'ppv-live-webcams' );
	}

	/**
	 * Returns role-aware plugin context for discovery.
	 *
	 * @return array
	 */
	static function vwsm_ai_plugin_context() {
		$options = self::getOptions();
		$context = array(
			'roles'       => array(
				'performer' => (string) ( $options['rolePerformer'] ?? 'performer' ),
				'client'    => (string) ( $options['roleClient'] ?? 'client' ),
				'studio'    => (string) ( $options['roleStudio'] ?? 'studio' ),
			),
			'custom_post' => sanitize_key( (string) ( $options['custom_post'] ?? 'webcam' ) ),
		);

		if ( self::vwsm_ai_can_admin() ) {
			$context['main_pages'] = self::vwsm_ai_main_pages( $options );
			$context['option_sections'] = self::vwsm_ai_option_sections();
		}

		return $context;
	}

	/**
	 * Current user may perform admin-only PPV actions.
	 *
	 * @return bool
	 */
	static function vwsm_ai_can_admin() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Current user may moderate PPV performer records.
	 *
	 * @return bool
	 */
	static function vwsm_ai_can_moderate() {
		if ( current_user_can( 'manage_options' ) || current_user_can( 'promote_users' ) ) {
			return true;
		}
		return self::isModerator( get_current_user_id(), self::getOptions() );
	}

	/**
	 * Current user may manage performer-owned rooms.
	 *
	 * @return bool
	 */
	static function vwsm_ai_can_performer() {
		$user = wp_get_current_user();
		return $user && $user->exists() && self::any_in_array( self::getRolesPerformer( self::getOptions() ), (array) $user->roles );
	}

	/**
	 * Shared user action schema.
	 *
	 * @return array
	 */
	static function vwsm_ai_user_action_schema() {
		return array(
			'type'       => 'object',
			'properties' => self::vwsm_ai_user_identifier_properties(),
		);
	}

	/**
	 * User identifier schema properties.
	 *
	 * @return array
	 */
	static function vwsm_ai_user_identifier_properties() {
		return array(
			'user_id'  => array( 'type' => 'integer', 'description' => __( 'WordPress user ID.', 'ppv-live-webcams' ) ),
			'username' => array( 'type' => 'string', 'description' => __( 'WordPress username/login.', 'ppv-live-webcams' ) ),
		);
	}

	/**
	 * Resolves a user by ID or username.
	 *
	 * @param array $arguments Arguments.
	 * @return \WP_User|\WP_Error
	 */
	static function vwsm_ai_resolve_user( $arguments ) {
		$user = null;
		if ( ! empty( $arguments['user_id'] ) ) {
			$user = get_user_by( 'id', absint( $arguments['user_id'] ) );
		} elseif ( ! empty( $arguments['username'] ) ) {
			$user = get_user_by( 'login', sanitize_user( (string) $arguments['username'], true ) );
		}
		if ( ! $user instanceof \WP_User ) {
			return self::vwsm_ai_error( 'user_not_found', __( 'User not found. Provide user_id or username.', 'ppv-live-webcams' ), 404 );
		}
		return $user;
	}

	/**
	 * Builds a user moderation record.
	 *
	 * @param \WP_User $user User.
	 * @param array    $options Options.
	 * @return array
	 */
	static function vwsm_ai_user_record( \WP_User $user, array $options ) {
		$record = array();
		foreach ( (array) ( $options['recordFields'] ?? array() ) as $field => $setup ) {
			unset( $setup );
			$key             = 'vwf_' . sanitize_title( $field );
			$record[ $field ] = get_user_meta( $user->ID, $key, true );
		}

		return array(
			'id'                 => $user->ID,
			'username'           => $user->user_login,
			'email'              => $user->user_email,
			'display_name'       => $user->display_name,
			'roles'              => array_values( (array) $user->roles ),
			'updated'            => get_user_meta( $user->ID, 'vwUpdated', true ),
			'verified'           => get_user_meta( $user->ID, 'vwVerified', true ),
			'verified_reason'    => get_user_meta( $user->ID, 'vwVerifiedReason', true ),
			'verified_time'      => get_user_meta( $user->ID, 'vwVerifiedTime', true ),
			'suspended'          => (bool) get_user_meta( $user->ID, 'vwSuspended', true ),
			'admin_suspended'    => (bool) get_user_meta( $user->ID, 'adminSuspended', true ),
			'administrative_record' => $record,
		);
	}

	/**
	 * Returns main admin pages and configured frontend pages.
	 *
	 * @param array $options Options.
	 * @return array
	 */
	static function vwsm_ai_main_pages( array $options ) {
		$pages = array(
			array( 'label' => 'Setup', 'admin_url' => admin_url( 'admin.php?page=live-webcams&tab=setup' ) ),
			array( 'label' => 'Pages', 'admin_url' => admin_url( 'admin.php?page=live-webcams&tab=pages' ) ),
			array( 'label' => 'Customize', 'admin_url' => admin_url( 'admin.php?page=live-webcams&tab=customize' ) ),
			array( 'label' => 'Room Profile Fields', 'admin_url' => admin_url( 'admin.php?page=live-webcams&tab=profile' ) ),
			array( 'label' => 'Administrative Records', 'admin_url' => admin_url( 'admin.php?page=live-webcams&tab=record' ) ),
			array( 'label' => 'Group Chat Modes', 'admin_url' => admin_url( 'admin.php?page=live-webcams&tab=group' ) ),
			array( 'label' => 'Pending Records', 'admin_url' => admin_url( 'admin.php?page=live-webcams-records' ) ),
		);

		foreach ( array( 'p_videowhisper_webcams', 'p_videowhisper_webcams_performer', 'p_videowhisper_webcams_studio', 'p_videowhisper_login', 'p_videowhisper_register' ) as $key ) {
			$page_id = absint( $options[ $key ] ?? 0 );
			if ( $page_id ) {
				$pages[] = array(
					'label' => $key,
					'page_id' => $page_id,
					'url' => get_permalink( $page_id ),
					'edit_url' => get_edit_post_link( $page_id, 'raw' ),
				);
			}
		}

		return $pages;
	}

	/**
	 * Returns current user's rooms.
	 *
	 * @param array $options Options.
	 * @param int   $limit Limit.
	 * @return \WP_Post[]
	 */
	static function vwsm_ai_current_user_rooms( array $options, $limit ) {
		$post_type = sanitize_key( (string) ( $options['custom_post'] ?? 'webcam' ) );
		$user_id   = get_current_user_id();
		$posts     = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'pending', 'draft', 'private' ),
				'posts_per_page' => $limit,
				'author'         => $user_id,
			)
		);
		$by_id = array();
		foreach ( $posts as $post ) {
			$by_id[ $post->ID ] = $post;
		}
		$meta_posts = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'pending', 'draft', 'private' ),
				'posts_per_page' => $limit,
				'meta_key'       => 'performerID',
				'meta_value'     => $user_id,
			)
		);
		foreach ( $meta_posts as $post ) {
			$by_id[ $post->ID ] = $post;
		}

		return array_slice( array_values( $by_id ), 0, $limit );
	}

	/**
	 * Resolves a room post.
	 *
	 * @param string $room Room ID or slug.
	 * @param array  $options Options.
	 * @return \WP_Post|\WP_Error
	 */
	static function vwsm_ai_get_room_post( $room, array $options ) {
		$post_type = sanitize_key( (string) ( $options['custom_post'] ?? 'webcam' ) );
		$room      = trim( $room );
		if ( '' === $room ) {
			return self::vwsm_ai_error( 'missing_room', __( 'Room ID or slug is required.', 'ppv-live-webcams' ), 400 );
		}

		$post = is_numeric( $room ) ? get_post( absint( $room ) ) : get_page_by_path( sanitize_title( $room ), OBJECT, $post_type );
		if ( ! $post || $post_type !== $post->post_type ) {
			return self::vwsm_ai_error( 'room_not_found', __( 'Room not found.', 'ppv-live-webcams' ), 404 );
		}
		return $post;
	}

	/**
	 * Checks current user room access.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	static function vwsm_ai_current_user_can_access_room( $post_id ) {
		$user_id = get_current_user_id();
		return current_user_can( 'edit_post', $post_id ) || self::isPerformer( $user_id, $post_id );
	}

	/**
	 * Builds a room record.
	 *
	 * @param \WP_Post $post Post.
	 * @param array    $options Options.
	 * @param int      $user_id Current user ID.
	 * @return array
	 */
	static function vwsm_ai_room_record( \WP_Post $post, array $options, $user_id ) {
		$meta_keys = self::vwsm_ai_allowed_room_meta_keys( $options );
		$meta      = array();
		foreach ( $meta_keys as $key ) {
			$meta[ $key ] = get_post_meta( $post->ID, $key, true );
		}

		return array(
			'id'        => $post->ID,
			'slug'      => $post->post_name,
			'title'     => $post->post_title,
			'status'    => $post->post_status,
			'author'    => absint( $post->post_author ),
			'owned'     => self::isPerformer( $user_id, $post->ID ),
			'url'       => get_permalink( $post ),
			'edit_url'  => get_edit_post_link( $post->ID, 'raw' ),
			'meta'      => $meta,
			'profile_fields' => array_keys( (array) ( $options['profileFields'] ?? array() ) ),
			'group_modes'    => array_keys( (array) ( $options['groupModes'] ?? array() ) ),
		);
	}

	/**
	 * Updates allowed room metas.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $meta Meta payload.
	 * @param array $options Options.
	 * @return array
	 */
	static function vwsm_ai_update_room_meta( $post_id, array $meta, array $options ) {
		$allowed = array();
		foreach ( self::vwsm_ai_allowed_room_meta_keys( $options ) as $allowed_key ) {
			$allowed[ strtolower( (string) $allowed_key ) ] = $allowed_key;
		}
		$updated = array();
		foreach ( $meta as $key => $value ) {
			$key        = sanitize_text_field( (string) $key );
			$lookup_key = strtolower( $key );
			if ( ! isset( $allowed[ $lookup_key ] ) ) {
				continue;
			}
			$meta_key = $allowed[ $lookup_key ];
			update_post_meta( $post_id, $meta_key, self::vwsm_ai_sanitize_room_meta_value( $meta_key, $value ) );
			$updated[] = $meta_key;
		}

		if ( isset( $meta['groupMode'] ) ) {
			$mode = sanitize_text_field( (string) $meta['groupMode'] );
			if ( isset( $options['groupModes'][ $mode ] ) && is_array( $options['groupModes'][ $mode ] ) ) {
				foreach ( self::vwsm_ai_simplify_group_modes( array( $mode => $options['groupModes'][ $mode ] ) )[ $mode ] as $key => $value ) {
					update_post_meta( $post_id, sanitize_key( $key ), self::vwsm_ai_sanitize_room_meta_value( $key, $value ) );
				}
			}
		}

		return array_values( array_unique( $updated ) );
	}

	/**
	 * Allowed room meta keys agents may manage.
	 *
	 * @param array $options Options.
	 * @return array
	 */
	static function vwsm_ai_allowed_room_meta_keys( array $options ) {
		$keys = array(
			'vw_roomLabel',
			'vw_roomBrief',
			'vw_costPerMinute',
			'vw_costPerMinuteGroup',
			'groupMode',
			'groupCPM',
			'groupParameters',
			'roomInterface',
			'webcamAppView',
			'room_random',
			'requests_disable',
			'room_private',
			'calls_only',
			'group_disabled',
			'room_slots',
			'room_conference',
			'conference_auto',
			'room_audio',
			'room_text',
			'vw_presentationMode',
			'h5v_audio',
			'party',
			'party_reserved',
			'stream_record',
			'stream_record_all',
			'stream_record_private',
		);
		foreach ( (array) ( $options['profileFields'] ?? array() ) as $field => $setup ) {
			unset( $setup );
			$keys[] = 'vwf_' . sanitize_title( $field );
		}

		return array_values( array_unique( $keys ) );
	}

	/**
	 * Sanitizes a room meta value.
	 *
	 * @param string $key Meta key.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	static function vwsm_ai_sanitize_room_meta_value( $key, $value ) {
		if ( is_array( $value ) ) {
			return array_map( 'sanitize_text_field', $value );
		}
		if ( in_array( $key, array( 'vw_costPerMinute', 'vw_costPerMinuteGroup', 'groupCPM', 'cpm', 'cpm2', 'cpmv' ), true ) ) {
			return (string) floatval( $value );
		}
		return is_string( $value ) ? wp_kses_post( $value ) : sanitize_text_field( (string) $value );
	}

	/**
	 * Keeps only modern group mode parameters used by HTML5 Videochat and Webcam App.
	 *
	 * @param array $modes Group modes.
	 * @return array
	 */
	static function vwsm_ai_simplify_group_modes( array $modes ) {
		$allowed = array(
			'enabled',
			'description',
			'roomInterface',
			'webcamAppView',
			'cpm',
			'2way',
			'cpm2',
			'voyeur',
			'cpmv',
			'room_private',
			'calls_only',
			'requests_disable',
			'room_conference',
			'conference_auto',
			'room_slots',
			'vw_presentationMode',
			'room_audio',
			'room_text',
			'group_disabled',
			'stream_record',
			'stream_record_private',
			'stream_record_all',
			'room_random',
		);
		$out = array();
		foreach ( $modes as $mode => $setup ) {
			if ( ! is_array( $setup ) ) {
				continue;
			}
			$out[ sanitize_text_field( (string) $mode ) ] = array_intersect_key( $setup, array_flip( $allowed ) );
		}
		return $out;
	}

	/**
	 * Counts users by any of the supplied roles.
	 *
	 * @param array $roles Roles.
	 * @return int
	 */
	static function vwsm_ai_count_users_by_roles( array $roles ) {
		$roles = array_values( array_filter( array_map( 'sanitize_key', $roles ) ) );
		if ( empty( $roles ) ) {
			return 0;
		}
		$query = new \WP_User_Query(
			array(
				'role__in' => $roles,
				'fields'   => 'ID',
				'number'   => 1,
				'count_total' => true,
			)
		);
		return absint( $query->get_total() );
	}

	/**
	 * Checks whether settings include any names.
	 *
	 * @param array $settings Settings.
	 * @param array $names Names.
	 * @return bool
	 */
	static function vwsm_ai_settings_include_any( array $settings, array $names ) {
		$settings = array_map( 'sanitize_key', $settings );
		foreach ( $names as $name ) {
			if ( in_array( sanitize_key( $name ), $settings, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Builds a WP_Error.
	 *
	 * @param string $code Code.
	 * @param string $message Message.
	 * @param int    $status Status.
	 * @return \WP_Error
	 */
	static function vwsm_ai_error( $code, $message, $status ) {
		return new \WP_Error( sanitize_key( $code ), $message, array( 'status' => absint( $status ) ) );
	}
}
