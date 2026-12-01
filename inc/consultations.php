<?php
namespace VideoWhisper\LiveWebcams;

defined( 'ABSPATH' ) || exit;

trait Consultations {

	static function voiceConsultationIni() {
		$ini = "\n[Voice consultations]\n";
		foreach ( self::voiceConsultationPreset() as $key => $value ) {
			$ini .= $key . '=' . ( is_string( $value ) ? '"' . $value . '"' : $value ) . "\n";
		}
		return $ini;
	}

	static function consultationAdminHelp( $section ) {
		echo '<div class="notice notice-info inline"><h3>' . esc_html__( 'Voice consultations and billing reliability', 'ppv-live-webcams' ) . '</h3>';
		if ( 'group' === $section ) {
			echo '<p>' . esc_html__( 'Add the voice consultation preset, then let the provider select it when going live. It keeps the public waiting area text-only and enables private microphone calls with text chat. Recording, snapshots, gifts and public microphone publishing are disabled for this preset. Existing rooms and prices are retained.', 'ppv-live-webcams' ) . '</p><p><button class="button" name="addVoiceConsultationPreset" value="1">' . esc_html__( 'Add voice consultation preset', 'ppv-live-webcams' ) . '</button></p>';
		}
		echo '<p>' . esc_html__( 'Recommended starting values: 5-second active call updates, 15-second anonymous visitor updates, 30-second free introduction, 10-second settlement delay, 120-second abandoned-session cleanup and 60-second online timeout. New private sessions close without extending usage after a 30-second status gap. Keep two-way private publishing enabled for voice consultations. Automatic balance limits require five minutes of credit to start and two minutes of additional credit to continue. Saved values are not changed automatically.', 'ppv-live-webcams' ) . '</p>';
		echo '<p>' . esc_html__( 'Set the Audio Only and Text Only private rates below. New calls retain their rate, grace period, provider fee, commission and wallet even if settings change. Grace time is free; the remaining time is charged proportionally. Wallet balance and pending balance differ while a call awaits settlement.', 'ppv-live-webcams' ) . '</p>';
		echo '<p>' . esc_html__( 'The HTML5 app reports presence through WordPress HTTP requests. Time is approximate and does not prove audible media. Browser suspension, network delays and other wallet spending can affect available funds. Faster polling increases server load and does not create an atomic wallet reservation. The signaling server cannot forcibly terminate established peer-to-peer media.', 'ppv-live-webcams' ) . '</p>';
		echo '<p>' . esc_html__( 'Private settlement is claimed once. If any wallet operation fails or its outcome is unknown, the invoice is held and later legs are stopped. Held invoices are retained and are never automatically retried; compare their recorded wallet legs with the wallet ledger before making a correction. Group billing remains on the legacy settlement path.', 'ppv-live-webcams' ) . '</p></div>';
		if ( 'billing' === $section && current_user_can( 'manage_options' ) ) {
			global $wpdb;
			$table = $wpdb->prefix . 'vw_vmls_private';
			$held = $wpdb->get_results( $wpdb->prepare( 'SELECT id,meta FROM %i WHERE status=3 ORDER BY id DESC LIMIT 20', $table ) );
			if ( $held ) {
				echo '<h4>' . esc_html__( 'Private invoices requiring reconciliation', 'ppv-live-webcams' ) . '</h4><ul>';
				foreach ( $held as $row ) {
					$meta = unserialize( $row->meta, array( 'allowed_classes' => false ) );
					/* translators: 1: invoice ID, 2: recorded wallet operation states */
					echo '<li>' . esc_html( sprintf( __( 'Invoice #%1$d: %2$s', 'ppv-live-webcams' ), $row->id, wp_json_encode( $meta['billingLegs'] ?? array() ) ) ) . '</li>';
				}
				echo '</ul>';
			}
		}
	}

	static function voiceConsultationPreset() {
		return array( 'description' => 'Private voice consultations with optional text chat. No public microphone, snapshots or recording.', 'consultation' => 1, 'room_audio' => 1, 'room_text' => 0, 'group_disabled' => 0, 'requests_disable' => 0, 'calls_only' => 0, 'room_private' => 0, 'room_conference' => 0, 'external_rtmp' => 0, 'stream_record' => 0, 'stream_record_all' => 0, 'stream_record_private' => 0, 'gifts' => 0, 'goals_panel' => 0, 'cpm' => 0 );
	}

	static function advisorRoomPreset() {
		return array_replace( self::voiceConsultationPreset(), array(
			'description' => '',
			'advisor_recipe' => true,
			'roomInterface' => 'html5app',
			'room_private' => false,
			'room_random' => 0,
			'conference_auto' => 0,
			'2way' => 0,
			'voyeur' => 0,
			'vw_presentationMode' => 0,
		) );
	}

	static function advisorGoLiveOptions( $options ) {
		$mode = Site_Setup::active_consultation_mode();
		if ( ! $mode ) {
			return $options;
		}
		$modes = self::prepare_configured_options( $options )['groupModes'];
		if ( ! array_key_exists( $mode, $modes ) ) {
			$preset = self::advisorRoomPreset();
			if ( Site_Setup::EXPERT_MODE === $mode ) {
				$preset['expert_recipe'] = true;
			}
			$options['groupModes'] = $modes + array( $mode => $preset );
		}
		return $options;
	}

	static function recipeRoomModeLabel( $key ) {
		if ( Site_Setup::EXPERT_MODE === $key ) {
			return __( 'Live Experts', 'ppv-live-webcams' );
		}
		return Site_Setup::ADVISOR_MODE === $key ? __( 'Psychic Readings', 'ppv-live-webcams' ) : $key;
	}

	static function roomModeDescription( $parameters ) {
		if ( ! empty( $parameters['expert_recipe'] ) ) {
			return esc_html__( 'Offer booked sessions and optional instant private consultations.', 'ppv-live-webcams' );
		}
		return ! empty( $parameters['advisor_recipe'] )
			? esc_html__( 'Wait in text chat and accept private voice or text readings.', 'ppv-live-webcams' )
			: stripslashes( $parameters['description'] ?? '' );
	}

	static function consultationEnabled( $postID ) {
		$mode = get_post_meta( $postID, 'groupParameters', true );
		return is_array( $mode ) && ! empty( $mode['consultation'] );
	}

	/** Freeze terms for new sessions only. Existing rows retain their stored tariff. */
	static function snapshotPrivateTerms( $meta, $postID, $options ) {
		if ( isset( $meta['billingTermsV1'] ) ) { return $meta; }
		$type = $meta['callType'] ?? '';
		if ( ! in_array( $type, array( 'audio', 'text' ), true ) ) {
			$type = self::is_true( get_post_meta( $postID, 'room_text', true ) ) ? 'text' : ( self::is_true( get_post_meta( $postID, 'room_audio', true ) ) ? 'audio' : '' );
		}
		$mode = $meta['callMode'] ?? '';
		$free = in_array( $mode, array( 'free', 'free-audio', 'free-text' ), true );
		$rate = $free ? 0 : ( isset( $meta['clientCPM'] ) && ! empty( $meta['callType'] ) ? $meta['clientCPM'] : self::clientCPM( '', $options, $postID, $type ) );
		$meta['callType'] = $type ?: 'video';
		$meta['clientCPM'] = max( 0, round( (float) $rate, 2 ) );
		$meta['billingTermsV1'] = array( 'rate' => $meta['clientCPM'], 'grace' => max( 0, (int) $options['ppvGraceTime'] ), 'performerRate' => max( 0, (float) $options['ppvPerformerPPM'] ), 'ratio' => self::performerRatio( '', $options, $postID ), 'wallet' => $options['wallet'] ?: 'MicroPayments', 'free' => $free );
		return $meta;
	}

	static function privateTerms( $session, $options = null ) {
		$options = $options ?: self::getOptions();
		$meta = ! empty( $session->meta ) ? unserialize( $session->meta, array( 'allowed_classes' => false ) ) : array();
		$meta = is_array( $meta ) ? $meta : array();
		if ( isset( $meta['billingTermsV1'] ) && is_array( $meta['billingTermsV1'] ) ) { return $meta['billingTermsV1']; }
		$type = in_array( $meta['callType'] ?? '', array( 'audio', 'text' ), true ) ? $meta['callType'] : '';
		return array( 'rate' => isset( $meta['clientCPM'] ) ? max( 0, (float) $meta['clientCPM'] ) : self::clientCPM( $session->room, $options, $session->rid ?? 0, $type ), 'grace' => max( 0, (int) $options['ppvGraceTime'] ), 'performerRate' => max( 0, (float) $options['ppvPerformerPPM'] ), 'ratio' => self::performerRatio( $session->room, $options, $session->rid ?? 0 ), 'wallet' => $options['wallet'] ?: 'MicroPayments', 'free' => in_array( $meta['callMode'] ?? '', array( 'free', 'free-audio', 'free-text' ), true ) );
	}

	static function privatePresenceExpired( $session, $now ) {
		if ( ! $session || ! $session->psdate || ! $session->csdate ) { return false; }
		$meta = unserialize( $session->meta, array( 'allowed_classes' => false ) );
		if ( empty( $meta['billingTermsV1'] ) || $now - min( $session->pedate, $session->cedate ) <= 30 ) { return false; }
		global $wpdb;
		$table = $wpdb->prefix . 'vw_vmls_private';
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET status=1 WHERE id=%d AND status=0', $table, $session->id ) );
		$actions = $wpdb->prefix . 'vw_vmls_actions';
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status=7 WHERE room_id=%d AND action='privateRequest' AND status<7 AND ((user_id=%d AND target_id=%d) OR (user_id=%d AND target_id=%d))", $actions, $session->rid, $session->pid, $session->cid, $session->cid, $session->pid ) );
		return true;
	}

	static function privatePairAccepted( $roomID, $userID, $peerID ) {
		global $wpdb;
		$table = $wpdb->prefix . 'vw_vmls_actions';
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE room_id=%d AND action='privateRequest' AND answer=1 AND status BETWEEN 3 AND 5 AND ((user_id=%d AND target_id=%d) OR (user_id=%d AND target_id=%d)) LIMIT 1", $table, $roomID, $userID, $peerID, $peerID, $userID ) );
	}

	/** Match the public request minimum, even when the displayed controls are bypassed. */
	static function privateRequestFunded( $client, $postID, $options ) {
		$terms = self::snapshotPrivateTerms( array(), $postID, $options )['billingTermsV1'];
		if ( $terms['free'] || $terms['rate'] <= 0 ) {
			return true;
		}
		$options['wallet'] = $terms['wallet'];
		$minimum = max( 0.01, self::balanceLimit( $terms['rate'], 5, $options['ppvMinimum'], $options ) );
		return $client > 0 && self::balance( $client, true, $options ) >= $minimum;
	}

	/** Close the durable call and its exact invitation without extending billable presence. */
	static function closeUnfundedPrivateSession( $session ) {
		global $wpdb;
		$table = $wpdb->prefix . 'vw_vmls_actions';
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status=7 WHERE room_id=%d AND action='privateRequest' AND status<7 AND ((user_id=%d AND target_id=%d) OR (user_id=%d AND target_id=%d))",
			$table, $session->rid, $session->pid, $session->cid, $session->cid, $session->pid ) );
		$table = $wpdb->prefix . 'vw_vmls_private';
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET status=1 WHERE id=%d AND status=0', $table, $session->id ) );
	}

	static function privateSessionFunded( $session, $client, $options, $heartbeat = 0, $performer = false ) {
		$terms = self::privateTerms( $session, $options );
		if ( $terms['free'] || $terms['rate'] <= 0 ) {
			return true;
		}
		$options['wallet'] = $terms['wallet'];
		$minimum = max( 0.01, self::balanceLimit( $terms['rate'], 2, $options['ppvMinInShow'], $options ) );
		if ( $heartbeat ) {
			$session = clone $session;
			if ( $performer ) {
				$session->psdate = $session->psdate ?: $heartbeat;
				$session->pedate = $heartbeat;
			} else {
				$session->csdate = $session->csdate ?: $heartbeat;
				$session->cedate = $heartbeat;
			}
		}
		return $client > 0 && self::balance( $client, false, $options ) >= (float) self::privateCharge( $session ) + $minimum;
	}

	static function privateCharge( $session, $performer = false ) {
		if ( ! $session || empty( $session->pedate ) || empty( $session->cedate ) ) { return 0; }
		$terms = self::privateTerms( $session );
		if ( ! empty( $terms['free'] ) ) { return 0; }
		$seconds = max( 0, min( $session->pedate, $session->cedate ) - max( $session->psdate, $session->csdate ) - $terms['grace'] );
		return number_format( $seconds * ( $performer ? $terms['performerRate'] : $terms['rate'] ) / 60, 2, '.', '' );
	}

	/** One claim per invoice. An interrupted/unknown wallet leg stays held, never replayed. */
	static function billPrivateSession( $session, $complete = true, $uid = 0 ) {
		if ( ! $session ) { return 0; }
		if ( ! $complete || ! $session || (int) $session->status !== 1 ) { return self::billPrivateSessionUnlocked( $session, $complete, $uid ); }
		global $wpdb;
		$key = 'vmls-bill-' . hash( 'sha256', get_current_blog_id() . ':' . $session->id );
		$key = substr( $key, 0, 64 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $key ) ) ) { return 0; }
		try {
			$table = $wpdb->prefix . 'vw_vmls_private';
			$fresh = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d AND status=1', $table, $session->id ) );
			return $fresh ? self::billPrivateSessionUnlocked( $fresh, true, $uid ) : 0;
		} finally { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); }
	}

	static function settlePrivateLegs( $session, $meta, $legs, $options ) {
		global $wpdb;
		$table = $wpdb->prefix . 'vw_vmls_private';
		$meta['billingState'] = 'settling';
		$meta['billingLegs'] = array();
		// Persist the claim before invoking any provider. A crash leaves an actionable held invoice.
		if ( 1 !== $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status=3, meta=%s WHERE id=%d AND status=1', $table, serialize( $meta ), $session->id ) ) ) { return false; }
		$options['billingStrictWallet'] = true;
		foreach ( $legs as $leg ) {
			if ( 0.0 === (float) $leg['amount'] ) { continue; }
			$meta['billingLegs'][ $leg['ref'] ] = 'submitted';
			if ( false === $wpdb->update( $table, array( 'meta' => serialize( $meta ) ), array( 'id' => $session->id ), array( '%s' ), array( '%d' ) ) ) { return false; }
			try { $confirmed = self::transaction( $leg['ref'], $leg['uid'], $leg['amount'], $leg['entry'], $session->id, null, $options ); }
			catch ( \Throwable $error ) { $confirmed = false; }
			$meta['billingLegs'][ $leg['ref'] ] = true === $confirmed ? 'confirmed' : 'unconfirmed';
			if ( true !== $confirmed ) {
				$meta['billingState'] = 'held';
				$wpdb->update( $table, array( 'meta' => serialize( $meta ) ), array( 'id' => $session->id ), array( '%s' ), array( '%d' ) );
				return false;
			}
		}
		$meta['billingState'] = 'settled';
		return 1 === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status=2, meta=%s WHERE id=%d AND status=3', $table, serialize( $meta ), $session->id ) );
	}

	static function consultationRoom( $room, $postID, $options ) {
		$reading = ! empty( $room['advisorReading'] );
		if ( ! $reading && ! self::consultationEnabled( $postID ) ) { return $room; }
		$room['consultation'] = true;
		if ( ! $reading ) {
			$room['audioOnly'] = true;
		}
		$room['tips'] = false;
		$room['snapshot'] = '';
		$room['videoOffline'] = '';
		foreach ( array( 'panelFiles', 'panelPresentation', 'goals', 'gifts', 'record', 'recordAll', 'recordPrivate' ) as $key ) { $room[ $key ] = false; }
		// A provider waits privately until a request is accepted; no public microphone.
		if ( empty( $room['privateUID'] ) ) { $room['screen'] = 'TextScreen'; }
		$room['consultationRate'] = $room['sessionRate'] ?? self::clientCPM( '', $options, $postID, 'audio' );
		$room['consultationUnit'] = $room['consultationUnit'] ?? (string) $options['currencypm'];
		$room['consultationGrace'] = $room['sessionGrace'] ?? (int) $options['ppvGraceTime'];
		return $room;
	}

	static function consultationText() {
		return array(
			'Voice consultation' => __( 'Voice consultation', 'ppv-live-webcams' ),
			'Request voice consultation' => __( 'Request voice consultation', 'ppv-live-webcams' ),
			'End call' => __( 'End call', 'ppv-live-webcams' ),
			'Start microphone' => __( 'Start microphone', 'ppv-live-webcams' ),
			'Stop microphone' => __( 'Stop microphone', 'ppv-live-webcams' ),
			'Mute microphone' => __( 'Mute microphone', 'ppv-live-webcams' ),
			'Unmute microphone' => __( 'Unmute microphone', 'ppv-live-webcams' ),
			'Billing connection delayed. End the call if this continues.' => __( 'Billing connection delayed. End the call if this continues.', 'ppv-live-webcams' ),
			'Waiting for consultation' => __( 'Waiting for consultation', 'ppv-live-webcams' ),
			'Rate' => __( 'Rate', 'ppv-live-webcams' ),
			'Free introduction (seconds)' => __( 'Free introduction (seconds)', 'ppv-live-webcams' ),
		);
	}
}
