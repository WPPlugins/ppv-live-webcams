<?php
namespace VideoWhisper\LiveWebcams;

defined( 'ABSPATH' ) || exit;

final class Advisor_Requests {

	const QUERY = 'vwppv_reading';
	const PENDING = 'vwppv_request';
	const MANAGED = 'advisorManagedRequest';
	const MANAGED_CLOSED = 8;
	const ADVISOR_ACTION = 'vwppv_advisor_action';
	const WAIT = 120;

	public static function is_room( $room ) {
		$mode = get_post_meta( $room, 'groupParameters', true );
		if ( ! is_array( $mode ) || empty( $mode['advisor_recipe'] ) ) {
			return false;
		}
		$key = get_post_meta( $room, 'groupMode', true );
		return Site_Setup::ADVISOR_MODE === $key || ( Site_Setup::EXPERT_MODE === $key && ! empty( $mode['expert_recipe'] ) );
	}

	public static function is_expert( $room ) {
		return Site_Setup::EXPERT_MODE === get_post_meta( $room, 'groupMode', true ) && self::is_room( $room );
	}

	public static function channels() {
		return array( 'audio' => __( 'Talk Now', 'ppv-live-webcams' ), 'text' => __( 'Chat Now', 'ppv-live-webcams' ) );
	}

	public static function url( $room, $channel ) {
		return add_query_arg( self::QUERY, $channel, get_permalink( $room ) );
	}

	public static function query( $key ) {
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
	}

	private static function field( $key ) {
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	private static function provider( $room, $options ) {
		$id = (int) get_post_meta( $room, 'performerUserID', true );
		$user = $id ? get_userdata( $id ) : false;
		return $user && \VWliveWebcams::isPerformer( $id, $room ) && array_intersect( $user->roles, \VWliveWebcams::getRolesPerformer( $options ) ) && \VWliveWebcams::userEnabled( $user, $options ) ? $user : false;
	}

	private static function can_visit( $post, $client, $options, $check_browser = true ) {
		$room = $post->ID;
		if ( 'publish' !== $post->post_status || $options['custom_post'] !== $post->post_type || ( $check_browser && post_password_required( $post ) ) || \VWliveWebcams::roomSuspended( $room, $options ) || \VWliveWebcams::is_true( get_post_meta( $room, 'room_private', true ) ) || \VWliveWebcams::is_true( get_post_meta( $room, 'calls_only', true ) ) ) {
			return false;
		}
		$locations = array_merge( get_post_meta( $room, 'vw_banCountries', false ), ! empty( $options['geoIP'] ) ? explode( ',', $options['geoBlocking'] ) : array() );
		$locations = array_filter( array_map( 'trim', array_filter( $locations, 'is_string' ) ) );
		if ( $check_browser && $locations && array_intersect( $locations, (array) \VWliveWebcams::detectLocation( 'all' ) ) ) {
			return false;
		}
		$ip = $check_browser ? \VWliveWebcams::get_ip_address() : null;
		foreach ( (array) get_post_meta( $room, 'bans', true ) as $ban ) {
			if ( ! empty( $ban['expires'] ) && (int) $ban['expires'] >= time() && ( ( $ip && $ip === ( $ban['ip'] ?? null ) ) || ( $client->ID && $client->ID === (int) ( $ban['uid'] ?? 0 ) ) ) ) {
				return false;
			}
		}
		if ( ! $client->ID ) {
			return true;
		}
		$keys = array_merge( $client->roles, array( $client->ID, $client->user_login, $client->user_nicename, $client->user_email ) );
		$access = get_post_meta( $room, 'vw_accessList', true );
		$group = get_post_meta( $room, 'buddypressGroup', true );
		return ! \VWliveWebcams::isPerformer( $client->ID, $room ) && ! \VWliveWebcams::isModerator( $client->ID, $options, $client )
			&& ! array_intersect( $client->roles, array_map( 'trim', explode( ',', $options['roleRestricted'] ) ) )
			&& ( 'list' !== $options['canWatch'] || \VWliveWebcams::inList( $keys, $options['watchList'] ) )
			&& ( ! $access || \VWliveWebcams::inList( $keys, $access ) )
			&& ( ! $group || ! function_exists( 'groups_is_user_member' ) || groups_is_user_member( $client->ID, $group ) );
	}

	private static function rates( $room, $options ) {
		$rates = array();
		if ( self::is_expert( $room ) && '1' !== get_post_meta( $room, Site_Setup::INSTANT, true ) ) {
			return $rates;
		}
		if ( (int) $options['webrtc'] <= 2 || \VWliveWebcams::is_true( get_post_meta( $room, 'requests_disable', true ) ) || ! \VWliveWebcams::webcamOnline( $room ) || \VWliveWebcams::is_true( get_post_meta( $room, 'privateShow', true ) ) ) {
			return $rates;
		}
		if ( ! empty( $options['modeAudio'] ) && ! empty( $options['private2Way'] ) && ! \VWliveWebcams::is_true( get_post_meta( $room, 'room_text', true ) ) ) {
			$rates['audio'] = \VWliveWebcams::clientCPM( '', $options, $room, 'audio' );
		}
		if ( ! empty( $options['modeText'] ) ) {
			$rates['text'] = \VWliveWebcams::clientCPM( '', $options, $room, 'text' );
		}
		return array_filter( $rates, static function ( $rate ) { return is_finite( (float) $rate ) && $rate > 0; } );
	}

	public static function actions( $post, $options ) {
		return self::presentation( $post, $options )['actions'];
	}

	/** Apply current Paid Videochat access rules to a booked client. */
	public static function allows_scheduled_client_v1( $post, $options ) {
		return self::is_expert( $post->ID ) && self::provider( $post->ID, $options ) &&
			self::can_visit( $post, wp_get_current_user(), $options );
	}

	public static function presentation( $post, $options ) {
		$provider = self::provider( $post->ID, $options );
		if ( ! $provider || ! self::is_room( $post->ID ) || ! self::can_visit( $post, wp_get_current_user(), $options ) ) {
			return array( 'actions' => array(), 'status' => '' );
		}
		$actions = array();
		if ( self::is_expert( $post->ID ) ) {
			$bookings = Expert_Booking::links( $post->ID, $provider->ID );
			if ( null === $bookings ) {
				$page = Site_Setup::booking_page( absint( get_post_meta( $post->ID, Site_Setup::BOOKING_PAGE, true ) ) );
				if ( $page ) {
					$actions['booking'] = array( 'label' => __( 'Book a Session', 'ppv-live-webcams' ), 'url' => get_permalink( $page ) );
				}
			} elseif ( $bookings ) {
				$free = array_intersect_key( $bookings, array( 'text' => true, 'audio' => true, 'video' => true ) );
				if ( $free ) {
					$actions['booking'] = array( 'label' => __( 'Book a Session', 'ppv-live-webcams' ), 'url' => reset( $free ) );
				}
				if ( isset( $bookings['text'], $bookings['audio'] ) ) {
					$actions['booking_audio'] = array( 'label' => __( 'Book an audio session', 'ppv-live-webcams' ), 'url' => $bookings['audio'] );
				}
				if ( isset( $bookings['video'] ) ) {
					if ( 1 === count( $free ) ) {
						$actions['booking']['label'] = __( 'Book a video call', 'ppv-live-webcams' );
					} else {
						$actions['booking_video'] = array( 'label' => __( 'Book a video call', 'ppv-live-webcams' ), 'url' => $bookings['video'] );
					}
				}
				$paid = array(
					'paid_video' => __( 'Book a paid video call', 'ppv-live-webcams' ),
					'paid_audio' => __( 'Book a paid audio call', 'ppv-live-webcams' ),
					'paid_text' => __( 'Book a paid text chat', 'ppv-live-webcams' ),
				);
				foreach ( $paid as $channel => $label ) {
					if ( isset( $bookings[ $channel ] ) ) {
						$actions[ 'booking_' . $channel ] = array( 'label' => $label, 'url' => $bookings[ $channel ] );
					}
				}
			}
		}
		$status = self::availability( $post->ID, $provider->ID );
		$rates = 'available' === $status ? self::rates( $post->ID, $options ) : array();
		if ( ( 'available' === $status && ! $rates ) || ( 'appointment' === $status && ! $actions ) ) {
			$status = $actions ? 'appointment' : 'unavailable';
		}
		foreach ( $rates as $channel => $rate ) {
			$actions[ $channel ] = array( 'label' => self::channels()[ $channel ], 'url' => self::url( $post->ID, $channel ), 'rate' => $rate, 'unit' => $options['currencypm'] );
		}
		return array( 'actions' => $actions, 'status' => $status );
	}

	public static function availability_label( $status ) {
		return array(
			'available' => __( 'Available now', 'ppv-live-webcams' ),
			'busy' => __( 'Busy', 'ppv-live-webcams' ),
			'offline' => __( 'Offline', 'ppv-live-webcams' ),
			'appointment' => __( 'By appointment', 'ppv-live-webcams' ),
			'unavailable' => __( 'Unavailable', 'ppv-live-webcams' ),
		)[ $status ] ?? '';
	}

	public static function availability_html( $status ) {
		$label = self::availability_label( $status );
		return $label ? '<span class="videowhisperReadingAvailability" data-consultation-status="' . esc_attr( $status ) . '">' . esc_html( $label ) . '</span> ' : '';
	}

	public static function directory_card( $post, $url, $reading, $category, $summary ) {
		$title = trim( (string) get_post_meta( $post->ID, 'vw_roomLabel', true ) ) ?: get_the_title( $post );
		$profile = add_query_arg( 'view', 'content', $url );
		$thumbnail = get_the_post_thumbnail( $post, 'thumbnail', array( 'alt' => '', 'class' => 'vwppv-consultation-photo' ) );
		ob_start();
		?>
		<article class="vwppv-consultation-card">
			<div class="vwppv-consultation-portrait" aria-hidden="true">
				<?php if ( $thumbnail ) : ?>
					<?php echo wp_kses_post( $thumbnail ); ?>
				<?php else : ?>
					<?php echo esc_html( wp_html_excerpt( wp_strip_all_tags( $title ), 1, '' ) ); ?>
				<?php endif; ?>
			</div>
			<div class="vwppv-consultation-details">
				<h3><a href="<?php echo esc_url( $profile ); ?>"><?php echo esc_html( $title ); ?></a></h3>
				<?php if ( $category ) : ?><p class="vwppv-consultation-category"><?php echo esc_html( $category ); ?></p><?php endif; ?>
				<?php if ( $summary ) : ?><p><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $summary ), 22 ) ); ?></p><?php endif; ?>
				<?php echo wp_kses_post( self::availability_html( $reading['status'] ) ); ?>
				<?php if ( $reading['actions'] ) : ?>
					<div class="vwppv-consultation-actions"><?php echo wp_kses_post( self::links( $reading['actions'], 'vwppv-consultation-action', true ) ); ?></div>
				<?php endif; ?>
			</div>
		</article>
		<?php
		return ob_get_clean();
	}

	private static function availability( $room, $provider ) {
		if ( self::is_expert( $room ) && '1' !== get_post_meta( $room, Site_Setup::INSTANT, true ) ) {
			return 'appointment';
		}
		if ( \VWliveWebcams::is_true( get_post_meta( $room, 'privateShow', true ) ) || self::managed_open( $provider ) || self::legacy_busy( $provider ) ) {
			return 'busy';
		}
		return \VWliveWebcams::webcamOnline( $room ) ? 'available' : 'offline';
	}

	private static function legacy_busy( $provider ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE target_id=%d AND action=%s AND status<7 AND (status<2 OR answer=1) AND mdate>%d LIMIT 1', $wpdb->prefix . 'vw_vmls_actions', $provider, 'privateRequest', time() - self::WAIT ) );
	}

	public static function links( $actions, $class = 'ui button', $show_rate = false ) {
		$html = '';
		foreach ( $actions as $channel => $action ) {
			$html .= '<a class="' . esc_attr( $class ) . '" data-reading-channel="' . esc_attr( $channel ) . '" href="' . esc_url( $action['url'] ) . '">' . esc_html( $action['label'] );
			if ( $show_rate && isset( $action['rate'] ) ) {
				/* translators: 1: amount per minute, 2: configured rate unit (such as tokens per minute). */
				$html .= ' <small>' . esc_html( sprintf( __( '%1$s %2$s', 'ppv-live-webcams' ), number_format_i18n( $action['rate'], 2 ), $action['unit'] ) ) . '</small>';
			}
			$html .= '</a> ';
		}
		return $html;
	}

	private static function quote( $post, $channel, $client, $options ) {
		$room = $post->ID;
		$provider = self::provider( $room, $options );
		$rate = self::rates( $room, $options )[ $channel ] ?? 0;
		if ( ! $provider || ! $rate || ! self::can_visit( $post, $client, $options ) ) {
			return null;
		}
		$meta = \VWliveWebcams::snapshotPrivateTerms( array( 'callType' => $channel, 'callMode' => 'paid-' . $channel, 'callBilling' => 'paid', 'callApp' => 'html5app', 'clientCPM' => $rate ), $room, $options );
		$managed = self::managed_terms( $room, $client->ID, $provider->ID, $channel, $meta['billingTermsV1'] );
		if ( $managed && true === apply_filters( 'videowhisper_ppv_managed_advisor_available_v1', false, $managed ) ) {
			$meta['callApp'] = 'managed-webcamapp';
		}
		return array(
			'room' => $room, 'provider' => $provider->ID, 'client' => $client->ID,
			'meta' => $meta, 'unit' => (string) $options['currencypm'], 'currency' => (string) $options['currency'],
			'minimum' => round( (float) \VWliveWebcams::balanceLimit( $rate, 5, $options['ppvMinimum'], $options ), 2 ),
		);
	}

	private static function managed_terms( $room, $payer, $provider, $channel, $terms ) {
		if ( 'audio' !== $channel || ! $payer || ! has_filter( 'videowhisper_ppv_managed_advisor_offer_v1' ) || 'MicroPayments' !== $terms['wallet'] || $terms['performerRate'] || $terms['rate'] <= 0 || $terms['rate'] > 99999999.99 || $terms['grace'] > 300 || $terms['ratio'] < 0 || $terms['ratio'] > 1 ) {
			return array();
		}
		return array(
			'site_id' => get_current_blog_id(),
			'room_id' => (int) $room,
			'payer_id' => (int) $payer,
			'provider_id' => (int) $provider,
			'channel' => $channel,
			'rate_micros_per_minute' => (int) round( $terms['rate'] * 1000000 ),
			'grace_ms' => $terms['grace'] * 1000,
			'provider_bps' => (int) round( $terms['ratio'] * 10000 ),
			'wallet' => $terms['wallet'],
		);
	}

	private static function signature( $quote, $expires ) {
		return hash_hmac( 'sha256', wp_json_encode( array( get_current_blog_id(), wp_get_session_token(), $quote, $expires ) ), wp_salt( 'nonce' ) );
	}

	private static function has_funds( $client, $wallet, $minimum, $options ) {
		$balances = \VWliveWebcams::walletBalances( $client, '', $options );
		if ( ! isset( $balances[ $wallet ] ) || ! is_numeric( $balances[ $wallet ] ) || (float) $balances[ $wallet ] <= 0 ) {
			return false;
		}
		$options['wallet'] = $wallet;
		$balance = \VWliveWebcams::balance( $client, true, $options );
		return $balance > 0 && $balance >= $minimum;
	}

	public static function render( $post, $channel, $options ) {
		if ( ! self::is_room( $post->ID ) || ! isset( self::channels()[ $channel ] ) ) {
			return self::unavailable();
		}
		$client = wp_get_current_user();
		$quote = self::quote( $post, $channel, $client, $options );
		if ( ! $quote ) {
			return self::unavailable();
		}
		if ( 'busy' === self::availability( $post->ID, $quote['provider'] ) ) {
			return '<p class="ui message" role="status">' . esc_html__( 'This provider is busy. Check their profile for availability and other ways to book.', 'ppv-live-webcams' ) . ' <a href="' . esc_url( add_query_arg( 'view', 'content', get_permalink( $post ) ) ) . '">' . esc_html__( 'View profile', 'ppv-live-webcams' ) . '</a></p>';
		}
		Site_Setup::enqueue_ui();
		$terms = $quote['meta']['billingTermsV1'];
		$expert = self::is_expert( $post->ID );
		$expires = time() + 10 * MINUTE_IN_SECONDS;
		$url = self::url( $post->ID, $channel );
		ob_start();
		?>
		<section class="ui segment vwppv-reading-quote" aria-labelledby="vwppv-reading-heading">
			<h2 id="vwppv-reading-heading"><?php echo esc_html( self::channels()[ $channel ] ); ?></h2>
			<?php if ( 'changed' === self::query( 'reading_status' ) ) : ?>
				<p role="status"><?php esc_html_e( 'The previous quote could not be confirmed. Review the current terms before requesting the reading.', 'ppv-live-webcams' ); ?></p>
			<?php endif; ?>
			<p><?php
			/* translators: %s: advisor display name. */
			$role = __( 'Advisor: %s', 'ppv-live-webcams' );
			if ( $expert ) {
				/* translators: %s: expert display name. */
				$role = __( 'Expert: %s', 'ppv-live-webcams' );
			}
			echo esc_html( sprintf( $role, get_the_title( $post ) ) );
			?></p>
			<p class="vwppv-quote-rate"><?php
			/* translators: 1: amount per minute, 2: configured rate unit (such as tokens per minute). */
			echo esc_html( sprintf( __( 'Rate: %1$s %2$s', 'ppv-live-webcams' ), number_format_i18n( $terms['rate'], 2 ), $quote['unit'] ) );
			?></p>
			<p><?php
			/* translators: %s: wallet name. */
			echo esc_html( sprintf( __( 'Wallet: %s', 'ppv-live-webcams' ), $terms['wallet'] ) );
			?></p>
			<?php if ( $quote['minimum'] > 0 ) : ?>
				<p><?php
				/* translators: 1: required starting balance, 2: currency or credit unit. */
				echo esc_html( sprintf( __( 'Minimum balance to start: %1$s %2$s', 'ppv-live-webcams' ), number_format_i18n( $quote['minimum'], 2 ), $quote['currency'] ) );
				?></p>
			<?php endif; ?>
			<?php if ( $terms['grace'] > 0 ) : ?>
				<p><?php
				/* translators: %d: number of free seconds. */
				echo esc_html( sprintf( _n( 'The first %d second is free.', 'The first %d seconds are free.', $terms['grace'], 'ppv-live-webcams' ), $terms['grace'] ) );
				?></p>
			<?php endif; ?>
			<p><?php echo $expert ? esc_html__( 'Charges are prorated to the second while both participants are in the private consultation.', 'ppv-live-webcams' ) : esc_html__( 'Charges are prorated to the second while both participants are in the private reading.', 'ppv-live-webcams' ); ?></p>
			<?php if ( 'managed-webcamapp' === $quote['meta']['callApp'] ) : ?>
				<p><?php echo $expert ? esc_html__( 'Join this consultation in Webcam App after the expert accepts.', 'ppv-live-webcams' ) : esc_html__( 'Join this reading in Webcam App after the advisor accepts.', 'ppv-live-webcams' ); ?></p>
			<?php endif; ?>
			<?php if ( ! $client->ID ) : ?>
				<a class="vwppv-quote-primary" href="<?php echo esc_url( wp_login_url( $url ) ); ?>"><?php esc_html_e( 'Sign in to continue', 'ppv-live-webcams' ); ?></a>
			<?php elseif ( ! self::has_funds( $client->ID, $terms['wallet'], $quote['minimum'], $options ) ) : ?>
				<p><?php esc_html_e( 'Add enough credit to the configured wallet, then return here and review the reading again.', 'ppv-live-webcams' ); ?></p>
				<?php if ( (int) $options['balancePage'] > 0 && ( $wallet_url = get_permalink( (int) $options['balancePage'] ) ) ) : ?>
					<a class="vwppv-quote-primary" target="_blank" rel="noopener" href="<?php echo esc_url( $wallet_url ); ?>"><?php esc_html_e( 'Open wallet in a new tab', 'ppv-live-webcams' ); ?></a>
					<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Check balance again', 'ppv-live-webcams' ); ?></a>
				<?php endif; ?>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( $url ); ?>">
					<?php wp_nonce_field( self::QUERY . $post->ID ); ?>
					<input type="hidden" name="reading_expires" value="<?php echo esc_attr( $expires ); ?>">
					<input type="hidden" name="reading_offer" value="<?php echo esc_attr( self::signature( $quote, $expires ) ); ?>">
					<button class="vwppv-quote-primary" type="submit"><?php echo $expert ? esc_html__( 'Confirm rate and request consultation', 'ppv-live-webcams' ) : esc_html__( 'Confirm rate and request reading', 'ppv-live-webcams' ); ?></button>
				</form>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( get_permalink( $post ) ); ?>"><?php echo $expert ? esc_html__( 'Back to the expert', 'ppv-live-webcams' ) : esc_html__( 'Back to the advisor', 'ppv-live-webcams' ); ?></a></p>
		</section>
		<?php
		return ob_get_clean();
	}

	public static function unavailable() {
		return '<p class="ui message">' . esc_html__( 'This reading is unavailable. Check the advisor’s status and try again.', 'ppv-live-webcams' ) . '</p>';
	}

	private static function pending_url( $room, $action ) {
		return add_query_arg( self::PENDING, $action, get_permalink( $room ) );
	}

	public static function action_meta( $action ) {
		$meta = $action && $action->meta ? unserialize( $action->meta, array( 'allowed_classes' => false ) ) : null;
		return is_array( $meta ) && 1 === ( $meta['advisor_request_v1'] ?? null ) && ! empty( $meta['advisor_session'] ) ? $meta : array();
	}

	private static function managed_meta( $action ) {
		$meta = $action && self::MANAGED === $action->action && $action->meta ? unserialize( $action->meta, array( 'allowed_classes' => false ) ) : null;
		if ( ! is_array( $meta ) || 1 !== ( $meta['advisor_managed_v1'] ?? null ) ) {
			return array();
		}
		if ( empty( $meta['session'] ) && ! empty( $meta['url'] ) ) {
			parse_str( (string) wp_parse_url( $meta['url'], PHP_URL_QUERY ), $query );
			if ( is_string( $query['vwppm'] ?? null ) && preg_match( '/^pc_[a-f0-9]{32}$/D', $query['vwppm'] ) ) {
				$meta['session'] = $query['vwppm'];
			}
		}
		return $meta;
	}

	public static function session_meta( $private ) {
		$meta = $private && $private->meta ? unserialize( $private->meta, array( 'allowed_classes' => false ) ) : null;
		return is_array( $meta ) && 1 === ( $meta['advisor_reading'] ?? null ) ? $meta : array();
	}

	private static function pending( $room, $client ) {
		global $wpdb;
		$action = absint( self::query( self::PENDING ) );
		if ( ! $action || ! $client ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d AND room_id=%d AND user_id=%d AND action IN (%s,%s)', $wpdb->prefix . 'vw_vmls_actions', $action, $room, $client, 'privateRequest', self::MANAGED ) );
	}

	public static function waiting( $room ) {
		$action = self::pending( $room, get_current_user_id() );
		$status = self::request_status( $action );
		if ( null === $status ) {
			return self::unavailable();
		}
		if ( '' === $status ) {
			return '';
		}
		if ( ! empty( $status['url'] ) ) {
			return self::join_link( $status['url'], $status['message'] );
		}
		if ( is_string( $status ) ) {
			return '<p class="ui message" role="status">' . esc_html( $status ) . '</p>';
		}
		$url = add_query_arg( array( 'action' => 'vwppv_reading_status', 'room' => $room, self::PENDING => $action->id ), admin_url( 'admin-ajax.php' ) );
		ob_start();
		?>
		<div class="ui message" id="vwppv-reading-waiting" data-status-url="<?php echo esc_url( $url ); ?>">
			<p role="status"><?php echo esc_html( $status['message'] ?? ( self::is_expert( $room ) ? __( 'Consultation requested. Stay here while the expert responds.', 'ppv-live-webcams' ) : __( 'Reading requested. Stay here while the advisor responds.', 'ppv-live-webcams' ) ) ); ?></p>
			<?php if ( false === $status ) : ?>
			<form method="post" action="<?php echo esc_url( self::pending_url( $room, $action->id ) ); ?>">
				<?php wp_nonce_field( self::PENDING . $action->id, '_wpnonce', false ); ?>
				<input name="cancel_reading" type="hidden" value="1">
				<button class="ui button" type="submit"><?php esc_html_e( 'Cancel request', 'ppv-live-webcams' ); ?></button>
			</form>
			<?php endif; ?>
		</div>
		<?php
		wp_print_inline_script_tag( <<<'JS'
(() => {
	const notice = document.getElementById('vwppv-reading-waiting');
	async function refresh() {
		try {
			const response = await fetch(notice.dataset.statusUrl, { cache: 'no-store' });
			if (response.ok) {
				const { data } = await response.json();
				if (data && typeof data === 'object') {
					notice.querySelector('form')?.remove();
					if (data.url) {
						const link = document.createElement('a');
						link.href = data.url;
						link.className = 'ui primary button';
						link.textContent = data.message;
						notice.querySelector('[role="status"]').replaceChildren(link);
						return;
					}
					notice.querySelector('[role="status"]').textContent = data.message;
				}
				if (typeof data === 'string') {
					notice.querySelector('[role="status"]').textContent = data;
					notice.querySelector('form')?.remove();
					if (!data) notice.remove();
					return;
				}
			} else if (response.status < 500) {
				return;
			}
		} catch (error) {
			// Try again when the connection recovers.
		}
		setTimeout(refresh, 5000);
	}
	setTimeout(refresh, 5000);
})();
JS
		);
		return ob_get_clean();
	}

	public static function status_ajax() {
		$action = self::pending( absint( self::query( 'room' ) ), get_current_user_id() );
		$status = self::request_status( $action );
		if ( null === $status ) {
			wp_send_json_error( null, 404 );
		}
		wp_send_json_success( $status );
	}

	private static function request_status( $action ) {
		$managed = self::managed_meta( $action );
		if ( ! $managed && ! self::action_meta( $action ) ) {
			return null;
		}
		$expert = self::is_expert( $action->room_id );
		$ended = $expert ? __( 'This consultation request has ended.', 'ppv-live-webcams' ) : __( 'This reading request has ended.', 'ppv-live-webcams' );
		if ( (int) $action->status === 2 && ! (int) $action->answer ) {
			return $expert ? __( 'The expert declined this consultation.', 'ppv-live-webcams' ) : __( 'The advisor declined this reading.', 'ppv-live-webcams' );
		}
		if ( $managed && ( self::MANAGED_CLOSED === (int) $action->status || self::managed_terminal( $action, $managed ) ) ) {
			return ! empty( $managed['url'] ) && in_array( $managed['terminal'] ?? '', array( 'settled', 'released' ), true )
				? array( 'url' => $managed['url'], 'message' => __( 'View consultation receipt', 'ppv-live-webcams' ) )
				: $ended;
		}
		if ( $managed && 3 === (int) $action->status && ( self::managed_tracked( $managed ) || (int) $managed['expires'] > time() ) ) {
			return array( 'url' => $managed['url'], 'message' => self::join_label( $expert ) );
		}
		if ( (int) $action->status >= 7 || ( $managed ? (int) $managed['expires'] <= time() && ! ( 1 === (int) $action->status && self::managed_tracked( $managed ) ) : self::expired( $action ) ) ) {
			return $ended;
		}
		if ( $managed && 1 === (int) $action->status ) {
			return array( 'message' => $expert ? __( 'The expert accepted. The consultation link is being prepared.', 'ppv-live-webcams' ) : __( 'The advisor accepted. The voice reading link is being prepared.', 'ppv-live-webcams' ) );
		}
		return (int) $action->status >= 3 ? '' : false;
	}

	private static function join_label( $expert ) {
		return $expert ? __( 'Join paid voice consultation', 'ppv-live-webcams' ) : __( 'Join paid voice reading', 'ppv-live-webcams' );
	}

	private static function join_link( $url, $label ) {
		return '<p><a class="ui primary button" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p>';
	}

	public static function managed_waiting( $room ) {
		return (bool) self::managed_meta( self::pending( $room, get_current_user_id() ) );
	}

	public static function advisor_inbox( $room, $options ) {
		$provider = self::provider( $room, $options );
		if ( ! has_filter( 'videowhisper_ppv_managed_advisor_offer_v1' ) || ! $provider || get_current_user_id() !== $provider->ID ) {
			return '';
		}
		$html = self::managed_inbox_html( $provider->ID, $room );
		$url = add_query_arg( array( 'action' => 'vwppv_advisor_inbox', 'room' => $room ), admin_url( 'admin-ajax.php' ) );
		ob_start();
		?>
		<section id="vwppv-advisor-inbox" class="ui segment" aria-live="polite" data-status-url="<?php echo esc_url( $url ); ?>"<?php echo $html ? '' : ' hidden'; ?>>
			<?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- managed_inbox_html() escapes its data and includes a nonce-protected form. ?>
		</section>
		<?php
		wp_print_inline_script_tag( <<<'JS'
(() => {
	const inbox = document.getElementById('vwppv-advisor-inbox');
	let previous;
	async function refresh() {
		try {
			const response = await fetch(inbox.dataset.statusUrl, { cache: 'no-store' });
			if (response.ok) {
				const { data } = await response.json();
				if (typeof data === 'string' && previous !== data) {
					inbox.innerHTML = data;
					inbox.hidden = !data;
					previous = data;
				}
			} else if (response.status < 500) {
				return;
			}
		} catch (error) {
			// Try again when the connection recovers.
		}
		setTimeout(refresh, 5000);
	}
	setTimeout(refresh, 5000);
})();
JS
		);
		return ob_get_clean();
	}

	public static function inbox_ajax() {
		$room = absint( self::query( 'room' ) );
		$provider = self::provider( $room, \VWliveWebcams::getOptions() );
		if ( ! $room || ! self::is_room( $room ) || ! $provider || get_current_user_id() !== $provider->ID ) {
			wp_send_json_error( null, 404 );
		}
		wp_send_json_success( self::managed_inbox_html( $provider->ID, $room ) );
	}

	private static function managed_inbox_html( $provider, $room ) {
		$action = self::managed_open( $provider, $room );
		$meta = self::managed_meta( $action );
		if ( ! $meta ) {
			global $wpdb;
			$recent = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE room_id=%d AND target_id=%d AND action=%s AND status=%d ORDER BY id DESC LIMIT 10', $wpdb->prefix . 'vw_vmls_actions', $room, $provider, self::MANAGED, self::MANAGED_CLOSED ) );
			foreach ( $recent as $completed ) {
				$receipt = self::managed_meta( $completed );
				if ( ! empty( $receipt['url'] ) && in_array( $receipt['terminal'] ?? '', array( 'settled', 'released' ), true ) ) {
					return self::join_link( $receipt['url'], __( 'View latest consultation receipt', 'ppv-live-webcams' ) );
				}
			}
			return '';
		}
		$expert = self::is_expert( $room );
		if ( 3 === (int) $action->status ) {
			return self::join_link( $meta['url'], self::join_label( $expert ) );
		}
		$client = get_userdata( $action->user_id );
		if ( ! $client ) {
			return '';
		}
		$accepted = 1 === (int) $action->status;
		ob_start();
		?>
		<h2><?php echo $expert ? esc_html__( 'Paid voice consultation request', 'ppv-live-webcams' ) : esc_html__( 'Paid voice reading request', 'ppv-live-webcams' ); ?></h2>
		<p><?php
		/* translators: %s: client display name. */
		$requested = __( '%s requested a voice reading.', 'ppv-live-webcams' );
		if ( $expert ) {
			/* translators: %s: client display name. */
			$requested = __( '%s requested a voice consultation.', 'ppv-live-webcams' );
		}
		echo esc_html( sprintf( $requested, $client->display_name ) );
		?></p>
		<p><?php
		/* translators: 1: amount per minute, 2: configured rate unit (such as tokens per minute). */
		echo esc_html( sprintf( __( 'Rate: %1$s %2$s', 'ppv-live-webcams' ), number_format_i18n( $meta['terms']['rate'], 2 ), $meta['unit'] ) );
		?></p>
		<form method="post" action="<?php echo esc_url( add_query_arg( self::ADVISOR_ACTION, $action->id, get_permalink( $room ) ) ); ?>">
			<?php wp_nonce_field( self::ADVISOR_ACTION . $action->id, '_wpnonce', false ); ?>
			<?php if ( $accepted ) : ?>
				<p role="status"><?php esc_html_e( 'The voice reading link is still being prepared.', 'ppv-live-webcams' ); ?></p>
				<button class="ui primary button" name="reading_decision" value="accept"><?php esc_html_e( 'Retry preparing the reading', 'ppv-live-webcams' ); ?></button>
			<?php else : ?>
				<button class="ui primary button" name="reading_decision" value="accept"><?php echo $expert ? esc_html__( 'Accept consultation', 'ppv-live-webcams' ) : esc_html__( 'Accept reading', 'ppv-live-webcams' ); ?></button>
				<button class="ui button" name="reading_decision" value="decline"><?php echo $expert ? esc_html__( 'Decline consultation', 'ppv-live-webcams' ) : esc_html__( 'Decline reading', 'ppv-live-webcams' ); ?></button>
			<?php endif; ?>
		</form>
		<?php
		return ob_get_clean();
	}

	public static function dispatch() {
		$channel = self::query( self::QUERY );
		$pending = self::query( self::PENDING );
		$advisor = self::query( self::ADVISOR_ACTION );
		if ( ! is_singular() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post || ! self::is_room( $post->ID ) ) {
			return;
		}
		if ( '' === $channel && '' === $pending && '' === $advisor ) {
			if ( has_filter( 'videowhisper_ppv_managed_advisor_offer_v1' ) && get_current_user_id() && get_current_user_id() === (int) get_post_meta( $post->ID, 'performerUserID', true ) ) {
				self::no_cache();
			}
			return;
		}
		self::no_cache();
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return;
		}
		$nonce = self::field( '_wpnonce' );
		if ( $advisor ) {
			$id = absint( $advisor );
			$decision = self::field( 'reading_decision' );
			if ( $id && wp_verify_nonce( $nonce, self::ADVISOR_ACTION . $id ) && in_array( $decision, array( 'accept', 'decline' ), true ) ) {
				self::managed_answer( $post, $id, $decision );
			}
			wp_safe_redirect( get_permalink( $post ), 303 );
			exit;
		}
		if ( $pending ) {
			$action = self::pending( $post->ID, get_current_user_id() );
			if ( $action && self::field( 'cancel_reading' ) && wp_verify_nonce( $nonce, self::PENDING . $action->id ) ) {
				if ( self::managed_meta( $action ) ) {
					if ( 0 === (int) $action->status ) {
						self::change_managed( $action, 7, 0 );
					}
				} elseif ( self::action_meta( $action ) ) {
					self::close_pending( $action );
				}
			}
			wp_safe_redirect( self::pending_url( $post->ID, absint( $pending ) ), 303 );
			exit;
		}
		$offer = self::field( 'reading_offer' );
		$expires = self::field( 'reading_expires' );
		$url = self::url( $post->ID, $channel );
		if ( is_user_logged_in() && isset( self::channels()[ $channel ] ) && wp_verify_nonce( $nonce, self::QUERY . $post->ID ) && preg_match( '/^[a-f0-9]{64}$/D', $offer ) && ctype_digit( $expires ) && (int) $expires >= time() ) {
			$action = self::request( $post, $channel, $offer, (int) $expires );
			if ( $action ) {
				wp_safe_redirect( self::pending_url( $post->ID, $action ), 303 );
				exit;
			}
		}
		wp_safe_redirect( add_query_arg( 'reading_status', 'changed', $url ), 303 );
		exit;
	}

	private static function no_cache() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
	}

	private static function request( $post, $channel, $offer, $expires ) {
		global $wpdb;
		$options = \VWliveWebcams::getOptions();
		$client = wp_get_current_user();
		$provider = self::provider( $post->ID, $options );
		if ( ! $provider || ! self::can_visit( $post, $client, $options ) ) {
			return 0;
		}
		$lock = self::provider_lock( $provider->ID );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return 0;
		}
		try {
			$table = $wpdb->prefix . 'vw_vmls_actions';
			$now = time();
			$recent = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE room_id=%d AND user_id=%d AND target_id=%d AND action IN (%s,%s) AND (mdate >= %d OR status<3)', $table, $post->ID, $client->ID, $provider->ID, 'privateRequest', self::MANAGED, $now - 15 * MINUTE_IN_SECONDS ) );
			foreach ( $recent as $action ) {
				$meta = self::managed_meta( $action ) ?: self::action_meta( $action );
				if ( 'privateRequest' === $action->action && self::expired( $action, $meta ) ) {
					self::close_pending( $action );
				}
				if ( $offer === ( $meta['offer'] ?? '' ) ) {
					return (int) $action->id;
				}
			}
			$quote = self::quote( $post, $channel, $client, $options );
			if ( ! $quote || $quote['provider'] !== $provider->ID || ! hash_equals( self::signature( $quote, $expires ), $offer ) || ! self::has_funds( $client->ID, $quote['meta']['billingTermsV1']['wallet'], $quote['minimum'], $options ) ) {
				return 0;
			}
			$other = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE rid=%d AND pid=%d AND cid=%d AND status=0 LIMIT 1', $wpdb->prefix . 'vw_vmls_private', $post->ID, $provider->ID, $client->ID ) );
			if ( $other || self::legacy_busy( $provider->ID ) || self::managed_open( $provider->ID ) ) {
				return 0;
			}
			return 'managed-webcamapp' === $quote['meta']['callApp'] ? self::insert_managed( $quote, $offer, $now ) : self::insert( $post, $provider, $client, $quote, $offer, $options, $now );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private static function provider_lock( $provider ) {
		global $wpdb;
		return 'ppv-reading-' . substr( hash( 'sha256', DB_NAME . ':' . $wpdb->prefix . ':' . $provider ), 0, 40 );
	}

	private static function insert_managed( $quote, $offer, $now ) {
		global $wpdb;
		$meta = array(
			'advisor_managed_v1' => 1, 'offer' => $offer, 'expires' => $now + self::WAIT,
			'terms' => $quote['meta']['billingTermsV1'], 'minimum' => $quote['minimum'], 'unit' => $quote['unit'],
		);
		$ok = $wpdb->insert( $wpdb->prefix . 'vw_vmls_actions', array(
			'user_id' => $quote['client'], 'target_id' => $quote['provider'], 'room_id' => $quote['room'],
			'action' => self::MANAGED, 'mdate' => $now, 'status' => 0, 'answer' => 0, 'meta' => serialize( $meta ),
		) );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	private static function managed_open( $provider, $room = 0 ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE target_id=%d AND (%d=0 OR room_id=%d) AND action=%s AND status IN (0,1,3) ORDER BY id DESC', $wpdb->prefix . 'vw_vmls_actions', $provider, $room, $room, self::MANAGED ) );
		foreach ( $rows as $action ) {
			$meta = self::managed_meta( $action );
			if ( $meta && ! self::managed_terminal( $action, $meta ) && ( $meta['expires'] > time() || ( (int) $action->status > 0 && self::managed_tracked( $meta ) ) ) ) {
				return $action;
			}
		}
		return null;
	}

	private static function operation_id( $id ) {
		return 'ppv-advisor-' . get_current_blog_id() . '-' . (int) $id;
	}

	private static function managed_context( $action, $meta ) {
		$context = array(
			'site_id' => get_current_blog_id(), 'room_id' => (int) $action->room_id,
			'payer_id' => (int) $action->user_id, 'provider_id' => (int) $action->target_id,
			'operation_id' => self::operation_id( $action->id ),
		);
		if ( ! empty( $meta['session'] ) ) {
			$context['session'] = $meta['session'];
		}
		return $context;
	}

	private static function managed_tracked( $meta ) {
		return ! empty( $meta['tracked'] ) || has_filter( 'videowhisper_ppv_managed_advisor_state_v1' );
	}

	private static function managed_terminal( $action, &$meta ) {
		if ( ! in_array( (int) $action->status, array( 1, 3 ), true ) || ! self::managed_tracked( $meta ) ) {
			return false;
		}
		$context = self::managed_context( $action, $meta );
		$report = apply_filters( 'videowhisper_ppv_managed_advisor_state_v1', null, $context );
		return self::apply_managed_terminal( $action, $meta, $report );
	}

	public static function managed_closed( $report ) {
		global $wpdb;
		if ( ! is_array( $report ) || ! is_string( $report['operation_id'] ?? null ) || ! preg_match( '/^ppv-advisor-(\d+)-(\d+)$/D', $report['operation_id'], $ids ) || get_current_blog_id() !== (int) $ids[1] ) {
			return;
		}
		$action = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d AND action=%s AND status IN (1,3)', $wpdb->prefix . 'vw_vmls_actions', $ids[2], self::MANAGED ) );
		$meta = self::managed_meta( $action );
		if ( $meta ) {
			self::apply_managed_terminal( $action, $meta, $report );
		}
	}

	private static function apply_managed_terminal( $action, &$meta, $report ) {
		if ( ! is_array( $report ) || 'ended' !== ( $report['state'] ?? '' ) || ! in_array( $report['outcome'] ?? '', array( 'settled', 'released', 'unfunded' ), true ) || ! is_string( $report['session'] ?? null ) || ! preg_match( '/^pc_[a-f0-9]{32}$/D', $report['session'] ) ) {
			return false;
		}
		foreach ( self::managed_context( $action, $meta ) as $key => $value ) {
			if ( ( $report[ $key ] ?? null ) !== $value ) {
				return false;
			}
		}
		$meta['terminal'] = $report['outcome'];
		$meta['session'] = $report['session'];
		self::change_managed( $action, self::MANAGED_CLOSED, 1, $meta );
		return true;
	}

	private static function change_managed( $action, $status, $answer, $meta = null ) {
		global $wpdb;
		$update = array( 'status' => $status, 'answer' => $answer, 'mdate' => time() );
		if ( null !== $meta ) {
			$update['meta'] = serialize( $meta );
		}
		return 1 === $wpdb->update( $wpdb->prefix . 'vw_vmls_actions', $update, array( 'id' => $action->id, 'action' => self::MANAGED, 'status' => $action->status ) );
	}

	private static function managed_answer( $post, $id, $decision ) {
		global $wpdb;
		$options = \VWliveWebcams::getOptions();
		$provider = self::provider( $post->ID, $options );
		if ( ! $provider || $provider->ID !== get_current_user_id() ) {
			return;
		}
		$lock = self::provider_lock( $provider->ID );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return;
		}
		try {
			$action = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d AND room_id=%d AND target_id=%d AND action=%s', $wpdb->prefix . 'vw_vmls_actions', $id, $post->ID, $provider->ID, self::MANAGED ) );
			$meta = self::managed_meta( $action );
			if ( ! $meta || ! in_array( (int) $action->status, array( 0, 1 ), true ) || ( $meta['expires'] <= time() && ! ( 1 === (int) $action->status && self::managed_tracked( $meta ) ) ) || self::managed_terminal( $action, $meta ) ) {
				return;
			}
			if ( 'decline' === $decision ) {
				if ( 0 === (int) $action->status ) {
					self::change_managed( $action, 2, 0 );
				}
				return;
			}
			$client = get_userdata( $action->user_id );
			$terms = self::managed_terms( $post->ID, (int) $action->user_id, $provider->ID, 'audio', $meta['terms'] );
			if ( ! $client || ! $terms || ! self::can_visit( $post, $client, $options, false ) || ! isset( self::rates( $post->ID, $options )['audio'] ) || ! self::has_funds( $client->ID, $terms['wallet'], $meta['minimum'], $options ) || true !== apply_filters( 'videowhisper_ppv_managed_advisor_available_v1', false, $terms ) ) {
				return;
			}
			if ( 0 === (int) $action->status ) {
				$meta['expires'] = time() + 5 * MINUTE_IN_SECONDS;
				$meta['tracked'] = (bool) has_filter( 'videowhisper_ppv_managed_advisor_state_v1' );
				if ( ! self::change_managed( $action, 1, 1, $meta ) ) {
					return;
				}
				$action->status = 1;
			}
			$terms['operation_id'] = self::operation_id( $id );
			$result = apply_filters( 'videowhisper_ppv_managed_advisor_offer_v1', null, $terms );
			$url = is_array( $result ) && is_string( $result['url'] ?? null ) ? self::managed_url( $result['url'] ) : '';
			if ( $url ) {
				$meta['url'] = $url;
				if ( is_string( $result['session'] ?? null ) && preg_match( '/^pc_[a-f0-9]{32}$/D', $result['session'] ) ) {
					$meta['session'] = $result['session'];
					$meta['tracked'] = (bool) has_filter( 'videowhisper_ppv_managed_advisor_state_v1' );
				}
				$meta['expires'] = min( time() + 10 * MINUTE_IN_SECONDS, intdiv( (int) ( $result['expires_at'] ?? PHP_INT_MAX ), 1000 ) );
				self::change_managed( $action, 3, 1, $meta );
			}
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private static function managed_url( $url ) {
		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		$link = wp_parse_url( $url );
		$home = wp_parse_url( home_url( '/' ) );
		return $link && $home && isset( $link['host'], $link['scheme'] ) && ! isset( $link['user'] ) && ! isset( $link['pass'] )
			&& strtolower( $link['host'] ) === strtolower( $home['host'] ) && $link['scheme'] === $home['scheme']
			&& ( $link['port'] ?? null ) === ( $home['port'] ?? null ) && str_starts_with( $link['path'] ?? '/', $home['path'] ?? '/' ) ? $url : '';
	}

	private static function insert( $post, $provider, $client, $quote, $offer, $options, $now ) {
		global $wpdb;
		$meta = $quote['meta'] + array( 'advisor_reading' => 1, 'advisor_unit' => $quote['unit'], 'time' => $now );
		$performer = \VWliveWebcams::performerName( $provider, $options );
		$client_name = \VWliveWebcams::clientName( $client, $options );
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return 0;
		}
		$private = $wpdb->insert( $wpdb->prefix . 'vw_vmls_private', array(
			'call' => 0, 'performer' => $performer, 'pid' => $provider->ID, 'client' => $client_name, 'cid' => $client->ID,
			'rid' => $post->ID, 'room' => $post->post_title, 'status' => 0, 'meta' => serialize( $meta ),
			'ps' => 0, 'cs' => 0, 'psdate' => 0, 'pedate' => 0, 'csdate' => 0, 'cedate' => $now,
		) );
		$session = $wpdb->insert_id;
		if ( $private ) {
			$channel = $meta['callType'];
			/* translators: 1: customer name, 2: Talk Now or Chat Now. */
			$label = sprintf( __( '%1$s requested %2$s', 'ppv-live-webcams' ), $client_name, self::channels()[ $channel ] );
			$action = $wpdb->insert( $wpdb->prefix . 'vw_vmls_actions', array(
				'user_id' => $client->ID, 'room_id' => $post->ID, 'target_id' => $provider->ID, 'action' => 'privateRequest', 'mdate' => $now, 'status' => 0, 'answer' => 0,
				'meta' => serialize( array( 'userName' => $label, 'advisor_request_v1' => 1, 'advisor_session' => $session, 'channel' => $channel, 'offer' => $offer, 'expires' => $now + self::WAIT, 'minimum' => $quote['minimum'], 'unit' => $quote['unit'] ) ),
			) );
			$id = $wpdb->insert_id;
			if ( $action && false !== $wpdb->query( 'COMMIT' ) ) {
				return (int) $id;
			}
		}
		$wpdb->query( 'ROLLBACK' );
		return 0;
	}

	public static function expired( $action, $meta = null ) {
		$meta = $meta ?? self::action_meta( $action );
		return $meta && (int) $action->status < 3 && time() >= (int) $meta['expires'];
	}

	public static function has_session( $action, $meta, $options, $check_balance = false ) {
		global $wpdb;
		$private = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d AND rid=%d AND pid=%d AND cid=%d AND status=0', $wpdb->prefix . 'vw_vmls_private', $meta['advisor_session'], $action->room_id, $action->target_id, $action->user_id ) );
		if ( ! self::session_meta( $private ) ) {
			return null;
		}
		$terms = \VWliveWebcams::privateTerms( $private, $options );
		return $check_balance && ! self::has_funds( $private->cid, $terms['wallet'], $meta['minimum'], $options ) ? null : $terms;
	}

	public static function can_accept( $action, $options ) {
		$meta = self::action_meta( $action );
		$post = get_post( $action->room_id );
		$client = get_userdata( $action->user_id );
		$provider = self::provider( $action->room_id, $options );
		return $post && $client && $provider && (int) $action->target_id === $provider->ID && self::is_room( $post->ID )
			&& isset( self::rates( $post->ID, $options )[ $meta['channel'] ] ) && ! self::expired( $action, $meta )
			&& self::can_visit( $post, $client, $options, false ) && self::has_session( $action, $meta, $options, true );
	}

	public static function close_pending( $action ) {
		global $wpdb;
		$meta = self::action_meta( $action );
		if ( $meta && 1 === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status=7, mdate=%d WHERE id=%d AND status<3', $wpdb->prefix . 'vw_vmls_actions', time(), $action->id ) ) ) {
			self::close_unstarted_session( $meta );
		}
	}

	public static function close_unstarted_session( $meta ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET status=1 WHERE id=%d AND status=0 AND psdate=0 AND csdate=0', $wpdb->prefix . 'vw_vmls_private', $meta['advisor_session'] ) );
	}

	public static function has_open_request( $room, $client ) {
		if ( ! $client ) {
			return false;
		}
		global $wpdb;
		$actions = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE room_id=%d AND user_id=%d AND action=%s AND status<7 AND (status<2 OR answer=1) ORDER BY id DESC', $wpdb->prefix . 'vw_vmls_actions', $room, $client, 'privateRequest' ) );
		foreach ( $actions as $action ) {
			$meta = self::action_meta( $action );
			if ( $meta && ! self::expired( $action, $meta ) ) {
				return true;
			}
		}
		return false;
	}

	public static function waiting_peer( $room, $uid, $peer ) {
		global $wpdb;
		$private = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE rid=%d AND status=0 AND ((pid=%d AND cid=%d) OR (pid=%d AND cid=%d)) ORDER BY id DESC LIMIT 1', $wpdb->prefix . 'vw_vmls_private', $room, $uid, $peer, $peer, $uid ) );
		return self::session_meta( $private ) && ! \VWliveWebcams::privatePairAccepted( $room, $uid, $peer );
	}
}
