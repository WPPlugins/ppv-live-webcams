<?php
/** Performer-created sessions backed by their native rooms and optional seat reservations. */
declare(strict_types=1);

namespace VideoWhisper\LiveWebcams;

use VideoWhisper\AppointmentBooking\Integration;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class Meeting_Sessions {
	private const META = '_vwppv_meeting_session';
	private const ACTION = 'vwppv_meeting_session';
	private const QUERY = 'vwppv_session';

	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'submit' ) );
		add_action( 'template_redirect', array( self::class, 'open' ), 0 );
		add_action( 'wp_ajax_vwppv_meeting_status', array( self::class, 'heartbeat' ) );
		add_action( 'wp_ajax_nopriv_vwppv_meeting_status', array( self::class, 'heartbeat' ) );
		add_filter( 'videowhisper_appointment_booking_event_link_v1', array( self::class, 'event_link' ), 9, 3 );
		add_filter( 'videowhisper_appointment_booking_session_ready_v1', array( self::class, 'reservation_ready' ), 10, 3 );
		add_filter( 'videowhisper_conference_companion_access_v1', array( self::class, 'conference_access' ), 10, 4 );
		add_action( 'videowhisper_conference_companion_activity_v1', array( self::class, 'host_activity' ), 10, 2 );
	}

	private static function interfaces(): array {
		$options = \VWliveWebcams::getOptions();
		$interfaces = array( 'html5' => __( 'HTML5 Videochat', 'ppv-live-webcams' ) );
		if ( ! empty( $options['webcamAppEnabled'] ) ) {
			$interfaces['webrtc'] = __( 'Webcam WebRTC', 'ppv-live-webcams' );
		}
		if ( function_exists( 'vwconf_create_session_room_v1' ) && vwconf_can_manage() && current_user_can( 'publish_vwconf_meetings' ) ) {
			$interfaces['conference'] = __( 'Video Conference', 'ppv-live-webcams' );
		}
		return $interfaces;
	}

	private static function label( string $type ): string {
		return match ( $type ) {
			'conference' => __( 'Video Conference', 'ppv-live-webcams' ),
			'webrtc' => __( 'Webcam WebRTC', 'ppv-live-webcams' ),
			default => __( 'HTML5 Videochat', 'ppv-live-webcams' ),
		};
	}

	private static function profile( int $id, int $actor ): bool {
		$profile = get_post( $id );
		$options = \VWliveWebcams::getOptions();
		$user = get_userdata( $actor );
		return $profile && $user && 'publish' === $profile->post_status && $profile->post_type === $options['custom_post'] &&
			(int) $profile->post_author === $actor && ! self::room( $id ) &&
			( ! is_multisite() || is_user_member_of_blog( $actor ) ) &&
			! get_user_meta( $actor, 'studioDisabled', true ) &&
			(bool) array_intersect( $user->roles, \VWliveWebcams::getRolesPerformer( $options ) ) &&
			\VWliveWebcams::userEnabled( $user, $options ) && ! \VWliveWebcams::roomSuspended( $id, $options );
	}

	public static function room( int $id ): array {
		$state = get_post_meta( $id, self::META, true );
		return is_array( $state ) ? $state : array();
	}

	private static function booking_ready(): bool {
		return is_callable( array( Integration::class, 'save_session_event_v1' ) ) &&
			Integration::companion_enabled_v1( 'ppv-live-webcams' );
	}

	private static function resource( int $id, array $state ): string {
		return ( 'conference' === $state['interface'] ? 'ppv-conference:' : 'ppv-session:' ) . $id;
	}

	private static function event( int $id, array $state ): ?array {
		return $state['event'] && self::booking_ready()
			? Integration::session_event_summary_v1( $state['event'], self::resource( $id, $state ) ) : null;
	}

	public static function reservation_ready( bool $ready, string $resource, string $event ): bool {
		if ( $ready || ! self::booking_ready() || ! preg_match( '/^ppv-(?:session|conference):([1-9][0-9]*)$/D', $resource, $parts ) ) {
			return $ready;
		}
		$id = (int) $parts[1];
		$room = get_post( $id );
		$state = self::room( $id );
		return $state && $room && 'publish' === $room->post_status && (int) $room->post_author === $state['host'] &&
			$resource === self::resource( $id, $state ) && $event === $state['event'] &&
			self::profile( $state['profile'], $state['host'] );
	}

	public static function url( int $id ): string {
		$state = self::room( $id );
		$params = array( self::QUERY => $id );
		if ( $state && ! $state['listed'] ) {
			$params['meeting_key'] = $state['invite'];
		}
		return add_query_arg( $params, home_url( '/' ) );
	}

	/** Recheck the underlying owner, time window and account on every media bootstrap. */
	public static function access( int $id, array $state, int $actor, ?array $revision = null ): bool {
		$room = get_post( $id );
		$user = $actor ? get_userdata( $actor ) : false;
		if ( ! $room || 'publish' !== $room->post_status || (int) $room->post_author !== $state['host'] ||
			! $user || ! user_can( $user, 'read' ) || ( is_multisite() && ! is_user_member_of_blog( $actor ) ) ||
			! self::profile( $state['profile'], $state['host'] ) ||
			! \VWliveWebcams::userEnabled( $user, \VWliveWebcams::getOptions(), $actor === $state['host'] ? 'Performer' : 'Client' ) ) {
			return false;
		}
		if ( ! $state['event'] ) {
			return ! $state['ends'] || $state['ends'] > time();
		}
		if ( ! self::booking_ready() || ! Integration::event_resource_matches_v1( $state['event'], self::resource( $id, $state ), $state['ceiling'] ) ) {
			return false;
		}
		if ( $revision !== null ) {
			return ! is_wp_error( Integration::event_admission_for_v1( $state['event'], $actor, ...$revision ) );
		}
		if ( get_current_user_id() !== $actor ) {
			return false;
		}
		$seat = Integration::event_seat_v1( $state['event'] );
		return ! is_wp_error( $seat ) && ! is_wp_error( Integration::event_admission_v1(
			$state['event'], $seat['event_revision'], $seat['seat_revision']
		) );
	}

	/** Pin newly issued native app credentials to the reservation revision and a short lifetime. */
	public static function credential( int $id, array $state, int $actor ): array {
		if ( ! self::access( $id, $state, $actor ) ) {
			return array();
		}
		$seat = $state['event'] ? Integration::event_seat_v1( $state['event'] ) : null;
		if ( is_wp_error( $seat ) ) {
			return array();
		}
		$end = $seat['end_utc'] ?? $state['ends'];
		return array( 'room' => $id, 'member' => $actor, 'revision' => $seat ? array( $seat['event_revision'], $seat['seat_revision'] ) : array(),
			'expiry' => min( $end ?: PHP_INT_MAX, time() + 300 ) );
	}

	public static function credential_valid( array $claim ): bool {
		$state = self::room( $claim['room'] );
		return $state && $claim['expiry'] > time() &&
			self::access( $claim['room'], $state, $claim['member'], $claim['revision'] );
	}

	public static function conference_access( bool $allowed, int $id, int $member, ?array $revision ): bool {
		$state = self::room( $id );
		return $allowed || ( $state && 'conference' === $state['interface'] && self::access( $id, $state, $member, $revision ) );
	}

	public static function host_activity( int $id, int $member ): void {
		$state = self::room( $id );
		if ( $state && $state['host'] === $member && (int) get_post_meta( $id, '_vwppv_meeting_started', true ) < time() - 8 ) {
			update_post_meta( $id, '_vwppv_meeting_started', time() );
		}
	}

	public static function webcam_pin( int $id, array $state, int $actor ): array {
		$claim = self::credential( $id, $state, $actor );
		if ( ! $claim ) {
			return array();
		}
		$user = 'VWMeeting_' . substr( hash_hmac( 'sha256', $id . ':' . $actor, wp_salt( 'auth' ) ), 0, 32 );
		$pin = 'vwms.' . bin2hex( random_bytes( 32 ) );
		$claim['user'] = $user;
		return set_transient( 'vwppv_meeting_pin_' . hash( 'sha256', $pin ), $claim, 300 ) ? array( $user, $pin ) : array();
	}

	public static function webcam_auth( string $user, string $pin ): ?bool {
		if ( ! str_starts_with( $pin, 'vwms.' ) ) {
			return null;
		}
		$claim = preg_match( '/^vwms\.[a-f0-9]{64}$/D', $pin ) ? get_transient( 'vwppv_meeting_pin_' . hash( 'sha256', $pin ) ) : false;
		return is_array( $claim ) && hash_equals( $claim['user'], $user ) && self::credential_valid( $claim );
	}

	public static function dashboard( int $profile ): string {
		if ( ! self::profile( $profile, get_current_user_id() ) ) {
			return '';
		}
		$pages = self::booking_ready() ? Integration::event_pages_v1() : array();
		$page = (int) get_queried_object_id();
		$request = wp_generate_uuid4();
		self::enqueue();
		ob_start();
		?>
		<section class="ui segment" aria-label="<?php esc_attr_e( 'Meeting sessions', 'ppv-live-webcams' ); ?>">
			<h3><?php esc_html_e( 'Meeting sessions', 'ppv-live-webcams' ); ?></h3>
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only feedback.
			$feedback = sanitize_key( wp_unslash( $_GET['vwppv_meeting_result'] ?? '' ) );
			if ( 'saved' === $feedback ) {
				echo '<p role="status">' . esc_html__( 'Session saved.', 'ppv-live-webcams' ) . '</p>';
			} elseif ( 'ended' === $feedback ) {
				echo '<p role="status">' . esc_html__( 'Session ended or canceled.', 'ppv-live-webcams' ) . '</p>';
			} elseif ( 'seat_canceled' === $feedback ) {
				echo '<p role="status">' . esc_html__( 'Reservation canceled.', 'ppv-live-webcams' ) . '</p>';
			} elseif ( 'seat_failed' === $feedback ) {
				echo '<p role="alert">' . esc_html__( 'The reservation could not be canceled. Check the current seats and try again.', 'ppv-live-webcams' ) . '</p>';
			} elseif ( 'failed' === $feedback ) {
				echo '<p role="alert">' . esc_html__( 'The session could not be saved. Check the start time, seat count, provider calendar and app settings.', 'ppv-live-webcams' ) . '</p>';
			}
			?>
			<form class="ui form" data-vwppv-session-form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php self::fields( $profile, $page, 'create', $request ); ?>
				<p><label><?php esc_html_e( 'Session title', 'ppv-live-webcams' ); ?> <input name="title" maxlength="160" required></label></p>
				<p><label><?php esc_html_e( 'Interface type', 'ppv-live-webcams' ); ?>
					<select name="interface"><?php foreach ( self::interfaces() as $key => $label ) { ?>
						<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php } ?></select></label></p>
				<p><label><?php esc_html_e( 'Session timing', 'ppv-live-webcams' ); ?>
					<select name="timing"><option value="now"><?php esc_html_e( 'Start now', 'ppv-live-webcams' ); ?></option>
					<?php if ( $pages ) { ?><option value="scheduled"><?php esc_html_e( 'Schedule with reservations', 'ppv-live-webcams' ); ?></option><?php } ?>
					</select></label></p>
				<p><label><?php esc_html_e( 'Duration', 'ppv-live-webcams' ); ?>
					<select name="duration_mode"><option value="unlimited"><?php esc_html_e( 'Unlimited', 'ppv-live-webcams' ); ?></option>
						<option value="fixed"><?php esc_html_e( 'Fixed time', 'ppv-live-webcams' ); ?></option></select></label></p>
				<p><label><?php esc_html_e( 'Minutes for fixed time or a scheduled session', 'ppv-live-webcams' ); ?>
					<input type="number" name="minutes" min="5" max="720" step="5" value="60"></label></p>
				<?php if ( $pages ) { ?>
					<fieldset data-vwppv-schedule>
					<legend><?php esc_html_e( 'Reservations', 'ppv-live-webcams' ); ?></legend>
					<p><label><?php
					/* translators: %s: site time zone. */
					echo esc_html( sprintf( __( 'Scheduled start (%s)', 'ppv-live-webcams' ), wp_timezone_string() ) );
					?> <input type="datetime-local" name="starts" step="300"></label></p>
					<p><label><?php esc_html_e( 'Attendee seats, excluding host', 'ppv-live-webcams' ); ?> <input type="number" name="seats" min="1" max="7" value="1"></label></p>
					<p><label><?php esc_html_e( 'Registration page', 'ppv-live-webcams' ); ?> <select name="registration">
						<?php foreach ( $pages as $id => $title ) { ?><option value="<?php echo esc_attr( (string) $id ); ?>"><?php echo esc_html( $title ); ?></option><?php } ?>
					</select></label></p>
					<p><label><input type="checkbox" name="listed" value="1"> <?php esc_html_e( 'List this scheduled session on the site', 'ppv-live-webcams' ); ?></label></p>
					<p><?php esc_html_e( 'Reservations are free and use a fixed time window. HTML5 Videochat and Webcam WebRTC support one booked attendee per session.', 'ppv-live-webcams' ); ?></p>
					</fieldset>
				<?php } else { ?>
					<p><?php esc_html_e( 'To offer reservations, configure Appointment Booking and publish an event registration page.', 'ppv-live-webcams' ); ?></p>
				<?php } ?>
				<button class="ui primary button" type="submit"><?php esc_html_e( 'Create session', 'ppv-live-webcams' ); ?></button>
			</form>
			<?php foreach ( self::find( $profile, false ) as $post ) {
				$state = self::room( $post->ID );
				$event = self::event( $post->ID, $state );
				echo '<article><h4>' . esc_html( $state['title'] ) . '</h4>';
				echo '<p>' . esc_html( self::label( $state['interface'] ) . ' · ' . self::timing( $state, $event, $post->ID ) ) . '</p>';
				if ( $event ? $event['open'] && $event['end_utc'] > time() : ! $state['event'] && ( ! $state['ends'] || $state['ends'] > time() ) ) {
					echo '<p><a href="' . esc_url( self::url( $post->ID ) ) . '">' . esc_html__( 'Open session', 'ppv-live-webcams' ) . '</a></p>';
					if ( $event ) {
						echo '<p><a href="' . esc_url( Integration::event_url_v1( $state['event'], $state['page'] ) ) . '">' . esc_html__( 'Registration link', 'ppv-live-webcams' ) . '</a></p>';
						self::seat_list( $profile, $page, $post->ID, $state, $event );
						if ( $event['start_utc'] > time() ) {
							self::edit_form( $profile, $page, $post->ID, $event, $state['ceiling'] );
						}
					} else {
						echo '<p><label>' . esc_html__( 'Invitation link', 'ppv-live-webcams' ) . ' <input type="url" readonly value="' .
							esc_url( self::url( $post->ID ) ) . '"></label></p>';
					}
					?>
					<?php if ( self::access( $post->ID, $state, get_current_user_id() ) ) { ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php self::fields( $profile, $page, 'start', (string) $post->ID ); ?>
						<button class="ui primary button" type="submit"><?php esc_html_e( 'Go live', 'ppv-live-webcams' ); ?></button>
					</form>
					<?php } ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php self::fields( $profile, $page, 'end', (string) $post->ID ); ?>
						<input type="hidden" name="event_revision" value="<?php echo esc_attr( (string) ( $event['revision'] ?? 0 ) ); ?>">
						<button class="ui button" type="submit"><?php esc_html_e( 'End or cancel session', 'ppv-live-webcams' ); ?></button>
					</form>
					<?php
				}
				echo '</article>';
			} ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	private static function fields( int $profile, int $page, string $operation, string $ref ): void {
		foreach ( array( 'action' => self::ACTION, 'profile' => $profile, 'page' => $page, 'operation' => $operation, 'ref' => $ref ) as $key => $value ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $key ), esc_attr( (string) $value ) );
		}
		wp_nonce_field( self::ACTION . ':' . $operation . ':' . $profile . ':' . $page . ':' . $ref, '_wpnonce', false );
	}

	private static function seat_list( int $profile, int $page, int $id, array $state, array $event ): void {
		if ( ! is_callable( array( Integration::class, 'session_event_attendees_v1' ) ) || get_current_user_id() !== $state['host'] ) {
			return;
		}
		$attendees = Integration::session_event_attendees_v1( $state['event'], self::resource( $id, $state ) );
		?>
		<details><summary><?php
			/* translators: 1: reserved seats, 2: attendee capacity. */
			echo esc_html( sprintf( __( 'Manage seats (%1$d of %2$d reserved)', 'ppv-live-webcams' ), $event['capacity'] - $event['available'], $event['capacity'] ) );
			?></summary>
			<?php if ( ! $attendees ) { ?>
				<p><?php esc_html_e( 'No confirmed reservations yet.', 'ppv-live-webcams' ); ?></p>
			<?php } ?>
			<ul><?php foreach ( $attendees as $seat ) {
				$attendee = get_userdata( (int) $seat['attendee'] );
				if ( ! $attendee ) {
					continue;
				}
				?>
				<li><?php echo esc_html( $attendee->display_name ); ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php self::fields( $profile, $page, 'cancel_seat', $id . ':' . $attendee->ID . ':' . (int) $seat['revision'] ); ?>
						<input type="hidden" name="event_revision" value="<?php echo esc_attr( (string) $event['revision'] ); ?>">
						<button class="ui button" type="submit"><?php esc_html_e( 'Cancel reservation', 'ppv-live-webcams' ); ?></button>
					</form>
				</li>
			<?php } ?></ul>
		</details>
		<?php
	}

	private static function edit_form( int $profile, int $page, int $id, array $event, int $ceiling ): void {
		$zone = new \DateTimeZone( $event['timezone'] );
		?>
		<details><summary><?php esc_html_e( 'Edit schedule', 'ppv-live-webcams' ); ?></summary>
			<form class="ui form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php self::fields( $profile, $page, 'edit', (string) $id ); ?>
				<input type="hidden" name="event_revision" value="<?php echo esc_attr( (string) $event['revision'] ); ?>">
				<p><label><?php
				/* translators: %s: event time zone. */
				echo esc_html( sprintf( __( 'Scheduled start (%s)', 'ppv-live-webcams' ), $event['timezone'] ) );
				?> <input type="datetime-local" name="starts" step="300" required value="<?php echo esc_attr( wp_date( 'Y-m-d\TH:i', $event['start_utc'], $zone ) ); ?>"></label></p>
				<p><label><?php esc_html_e( 'Duration in minutes', 'ppv-live-webcams' ); ?>
					<input type="number" name="minutes" min="5" max="720" step="5" required value="<?php echo esc_attr( (string) intdiv( $event['end_utc'] - $event['start_utc'], MINUTE_IN_SECONDS ) ); ?>"></label></p>
				<p><label><?php esc_html_e( 'Attendee seats, excluding host', 'ppv-live-webcams' ); ?>
					<input type="number" name="seats" min="1" max="<?php echo esc_attr( (string) $ceiling ); ?>" required value="<?php echo esc_attr( (string) $event['capacity'] ); ?>"></label></p>
				<button class="ui button" type="submit"><?php esc_html_e( 'Save schedule', 'ppv-live-webcams' ); ?></button>
			</form>
		</details>
		<?php
	}

	public static function submit(): never {
		if ( ! self::posted() || ! is_user_logged_in() ) {
			wp_die( esc_html__( 'Sign in to manage meeting sessions.', 'ppv-live-webcams' ), '', array( 'response' => 403 ) );
		}
		$profile = absint( self::input( 'profile' ) );
		$page = absint( self::input( 'page' ) );
		$operation = self::input( 'operation' );
		$ref = self::input( 'ref' );
		check_admin_referer( self::ACTION . ':' . $operation . ':' . $profile . ':' . $page . ':' . $ref );
		if ( ! self::profile( $profile, get_current_user_id() ) ) {
			wp_die( esc_html__( 'You cannot manage sessions for this performer profile.', 'ppv-live-webcams' ), '', array( 'response' => 403 ) );
		}
		if ( 'start' === $operation ) {
			$id = absint( $ref );
			$state = self::room( $id );
			if ( $state && $profile === $state['profile'] && get_current_user_id() === $state['host'] && self::access( $id, $state, $state['host'] ) ) {
				update_post_meta( $id, '_vwppv_meeting_started', time() );
				wp_safe_redirect( self::url( $id ) );
				exit;
			}
		}
		$result = match ( $operation ) {
			'create' => self::create( $profile, $ref ) ? 'saved' : 'failed',
			'edit', 'end' => self::update( $profile, absint( $ref ), 'end' === $operation ) ? ( 'end' === $operation ? 'ended' : 'saved' ) : 'failed',
			'cancel_seat' => self::cancel_seat( $profile, $ref ) ? 'seat_canceled' : 'seat_failed',
			default => 'failed',
		};
		$target = get_post( $page );
		$options = \VWliveWebcams::getOptions();
		$dashboard = $target && 'publish' === $target->post_status && ! $target->post_password &&
			( has_shortcode( $target->post_content, 'videowhisper_webcams_performer' ) ||
				$target->ID === (int) ( $options['p_videowhisper_webcams_performer'] ?? 0 ) );
		$url = $dashboard ? get_permalink( $target ) : get_permalink( $profile );
		wp_safe_redirect( add_query_arg( array( 'selectWebcam' => $profile, 'vwppv_meetings' => '1', 'vwppv_meeting_result' => $result ), $url ) );
		exit;
	}

	private static function input( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The handler verifies its scoped nonce before applying form values.
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	private static function posted(): bool {
		return isset( $_SERVER['REQUEST_METHOD'] ) && 'post' === sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) );
	}

	private static function create( int $profile, string $ref ): bool {
		$title = self::input( 'title' );
		$type = self::input( 'interface' );
		$timing = self::input( 'timing' );
		$mode = self::input( 'duration_mode' );
		$minutes = (int) self::input( 'minutes' );
		$scheduled = 'scheduled' === $timing;
		$timed = $scheduled || 'fixed' === $mode;
		if ( ! wp_is_uuid( $ref, 4 ) || '' === $title || strlen( $title ) > 160 || ! isset( self::interfaces()[ $type ] ) ||
			! in_array( $timing, array( 'now', 'scheduled' ), true ) || ! in_array( $mode, array( 'unlimited', 'fixed' ), true ) ||
			( $timed && ( $minutes < 5 || $minutes > 720 || $minutes % 5 ) ) ) {
			return false;
		}
		$host = get_current_user_id();
		$page = absint( self::input( 'registration' ) );
		if ( $scheduled && ( ! self::booking_ready() || ! Integration::event_url_v1( $ref, $page ) ) ) {
			return false;
		}
		global $wpdb;
		$lock = hash( 'sha256', $wpdb->posts . ':vwppv-session:' . $ref );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Serialize repeated submits of this form.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,2)', $lock ) ) ) {
			return false;
		}
		try {
			$existing = get_posts( array( 'post_type' => array( \VWliveWebcams::getOptions()['custom_post'], 'vwconf_meeting' ),
				'post_status' => array( 'draft', 'publish' ), 'author' => $host, 'meta_key' => '_vwppv_meeting_request',
				'meta_value' => $ref, 'numberposts' => 1, 'vwconf_booking_query' => true ) );
			if ( $existing ) {
				$id = $existing[0]->ID;
				$state = self::room( $id );
				if ( ! $state || $state['profile'] !== $profile || $state['interface'] !== $type ) {
					return false;
				}
				if ( 'publish' === $existing[0]->post_status ) {
					return true;
				}
			} else {
				$ends = ! $scheduled && $timed ? time() + $minutes * MINUTE_IN_SECONDS : 0;
				$slug = 'vw-session-' . bin2hex( random_bytes( 16 ) );
				$id = 'conference' === $type ? vwconf_create_session_room_v1( $title, $slug, $scheduled ? null : $ends ) :
					self::create_videochat( $slug, $host, $type );
				if ( ! $id || is_wp_error( $id ) ) {
					return false;
				}
				$state = array(
					'title' => $title, 'host' => $host, 'profile' => $profile, 'interface' => $type, 'ends' => $ends,
					'event' => $scheduled ? $ref : '', 'page' => $scheduled ? $page : 0, 'ceiling' => 1,
					'listed' => $scheduled && '1' === self::input( 'listed' ), 'invite' => bin2hex( random_bytes( 24 ) ),
				);
				if ( ! add_post_meta( $id, self::META, $state, true ) || ! add_post_meta( $id, '_vwppv_meeting_profile', $profile, true ) ||
					! add_post_meta( $id, '_vwppv_meeting_request', $ref, true ) ) {
					wp_trash_post( $id );
					return false;
				}
			}
			if ( $state['event'] && ! self::event( $id, $state ) ) {
				if ( 'conference' === $type ) {
					$state['ceiling'] = vwconf_prepare_session_booking_v1( $id, $ref, $state['page'] );
					if ( ! $state['ceiling'] || ( $state !== self::room( $id ) && ! update_post_meta( $id, self::META, $state ) ) ) {
						return false;
					}
				}
				$saved = Integration::save_session_event_v1( $ref, 0, self::resource( $id, $state ), $state['ceiling'],
					$state['listed'], array( 'title' => $state['title'], 'start' => self::input( 'starts' ),
						'duration' => $minutes, 'capacity' => (int) self::input( 'seats' ) ) );
				if ( is_wp_error( $saved ) ) {
					wp_trash_post( $id );
					return false;
				}
			}
			if ( $state['listed'] ) {
				update_post_meta( $id, '_vwppv_meeting_listed', '1' );
			}
			return (int) wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) ) === $id;
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the form lock.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private static function create_videochat( string $slug, int $host, string $type ): int|WP_Error {
		return wp_insert_post( array(
			'post_title' => $slug, 'post_name' => $slug, 'post_type' => \VWliveWebcams::getOptions()['custom_post'],
			'post_status' => 'draft', 'post_author' => $host,
			'meta_input' => array( 'room_private' => '1', 'roomInterface' => 'webrtc' === $type ? 'webcamapp' : 'html5app',
				'groupParameters' => array( 'cpm' => 0, 'cpm2' => 0, 'cpmv' => 0 ),
				'room_conference' => '1', 'conference_auto' => '1', 'room_slots' => 2, 'requests_disable' => '1',
				'external_rtmp' => '0', 'stream_record' => '0', 'stream_record_all' => '0', 'stream_record_private' => '0',
				'performerUserID' => $host, 'performer' => get_userdata( $host )->user_login, 'groupCPM' => '0' ),
		), true );
	}

	private static function update( int $profile, int $id, bool $end ): bool {
		$state = self::room( $id );
		$post = get_post( $id );
		if ( ! $state || ! $post || $profile !== $state['profile'] || get_current_user_id() !== $state['host'] ||
			(int) $post->post_author !== $state['host'] ) {
			return false;
		}
		if ( $state['event'] ) {
			$fields = $end ? array() : array( 'title' => $state['title'], 'start' => self::input( 'starts' ),
				'duration' => (int) self::input( 'minutes' ), 'capacity' => (int) self::input( 'seats' ) );
			return self::booking_ready() && ! is_wp_error( Integration::save_session_event_v1(
				$state['event'], absint( self::input( 'event_revision' ) ), self::resource( $id, $state ),
				$state['ceiling'], $state['listed'], $fields, $end
			) );
		}
		if ( ! $end ) {
			return false;
		}
		if ( 'conference' === $state['interface'] ) {
			update_post_meta( $id, '_vwconf_session_end', time() );
		}
		$state['ends'] = time();
		update_post_meta( $id, self::META, $state );
		return self::room( $id ) === $state;
	}

	private static function cancel_seat( int $profile, string $ref ): bool {
		if ( ! self::booking_ready() || ! is_callable( array( Integration::class, 'cancel_session_seat_v1' ) ) ||
			! preg_match( '/^([1-9][0-9]*):([1-9][0-9]*):([1-9][0-9]*)$/D', $ref, $parts ) ) {
			return false;
		}
		$id = (int) $parts[1];
		$state = self::room( $id );
		return $state && $state['event'] && $profile === $state['profile'] && get_current_user_id() === $state['host'] &&
			self::reservation_ready( false, self::resource( $id, $state ), $state['event'] ) &&
			true === Integration::cancel_session_seat_v1( $state['event'], self::resource( $id, $state ),
				absint( self::input( 'event_revision' ) ), (int) $parts[2], (int) $parts[3] );
	}

	private static function find( int $profile, bool $public ): array {
		$filter = array();
		if ( $profile ) {
			$filter[] = array( 'key' => '_vwppv_meeting_profile', 'value' => $profile );
		}
		if ( $public ) {
			$filter[] = array( 'key' => '_vwppv_meeting_listed', 'value' => '1' );
		}
		return get_posts( array( 'post_type' => array( \VWliveWebcams::getOptions()['custom_post'], 'vwconf_meeting' ),
			'post_status' => 'publish', 'meta_query' => $filter, 'numberposts' => 25,
			'vwconf_booking_query' => true, 'suppress_filters' => false ) );
	}

	private static function timing( array $state, ?array $event, int $id ): string {
		$now = time();
		if ( $event && $event['open'] && $event['start_utc'] > $now ) {
			/* translators: %s: time remaining until the session opens. */
			return sprintf( __( 'Starts in %s', 'ppv-live-webcams' ), human_time_diff( $now, $event['start_utc'] ) );
		}
		if ( $event && $event['open'] && $event['end_utc'] > $now ) {
			return (int) get_post_meta( $id, '_vwppv_meeting_started', true ) >= $now - 15
				? __( 'Live now', 'ppv-live-webcams' ) : __( 'Waiting for the host', 'ppv-live-webcams' );
		}
		if ( ! $state['event'] && ! $state['ends'] ) {
			return __( 'Unlimited duration', 'ppv-live-webcams' );
		}
		if ( ! $state['event'] && $state['ends'] > $now ) {
			/* translators: %s: time remaining until the instant session ends. */
			return sprintf( __( 'Ends in %s', 'ppv-live-webcams' ), human_time_diff( $now, $state['ends'] ) );
		}
		return __( 'Ended or unavailable', 'ppv-live-webcams' );
	}

	public static function listings( int $profile = 0 ): string {
		if ( ! self::booking_ready() ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public filter.
		$type = isset( $_GET['vwppv_meeting_type'] ) && is_string( $_GET['vwppv_meeting_type'] ) ? sanitize_key( wp_unslash( $_GET['vwppv_meeting_type'] ) ) : '';
		$filters = array( 'html5', 'webrtc', 'conference' );
		$type = in_array( $type, $filters, true ) ? $type : '';
		$cards = '';
		$available_types = array();
		foreach ( self::find( $profile, true ) as $post ) {
			$state = self::room( $post->ID );
			if ( ! $state || ! $state['listed'] || ( $profile && $profile !== $state['profile'] ) ||
				! self::profile( $state['profile'], $state['host'] ) ) {
				continue;
			}
			$event = self::event( $post->ID, $state );
			if ( ! $event || ! $event['open'] || $event['end_utc'] <= time() ) {
				continue;
			}
			$available_types[ $state['interface'] ] = true;
			if ( $type && $state['interface'] !== $type ) {
				continue;
			}
			/* translators: 1: remaining seats, 2: total attendee seats. */
			$seats = sprintf( __( '%1$d of %2$d seats available', 'ppv-live-webcams' ), $event['available'], $event['capacity'] );
			$minutes = intdiv( $event['end_utc'] - $event['start_utc'], MINUTE_IN_SECONDS );
			/* translators: %s: scheduled duration in minutes. */
			$duration = sprintf( _n( '%s minute', '%s minutes', $minutes, 'ppv-live-webcams' ), number_format_i18n( $minutes ) );
			$cards .= '<article class="ui segment"><h3><a href="' . esc_url( self::url( $post->ID ) ) . '">' . esc_html( $event['title'] ) . '</a></h3>';
			$cards .= '<p>' . esc_html( implode( ' · ', array( self::label( $state['interface'] ), self::timing( $state, $event, $post->ID ),
				$duration, $seats, __( 'Free reservation', 'ppv-live-webcams' ) ) ) ) . '</p>';
			$cards .= '<p><time datetime="' . esc_attr( gmdate( DATE_ATOM, $event['start_utc'] ) ) . '">' .
				esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) . ' T', $event['start_utc'],
					new \DateTimeZone( $event['timezone'] ) ) ) . '</time></p></article>';
		}
		if ( ! $available_types ) {
			return '';
		}
		$nav = '<nav aria-label="' . esc_attr__( 'Filter meeting sessions', 'ppv-live-webcams' ) . '">';
		$nav .= '<a class="ui button" href="' . esc_url( remove_query_arg( 'vwppv_meeting_type' ) ) . '">' . esc_html__( 'All sessions', 'ppv-live-webcams' ) . '</a>';
		foreach ( array_keys( $available_types ) as $filter ) {
			$nav .= '<a class="ui button" href="' . esc_url( add_query_arg( 'vwppv_meeting_type', $filter ) ) . '">' . esc_html( self::label( $filter ) ) . '</a>';
		}
		$nav .= '</nav>';
		return '<section class="vwppv-meeting-listings"><h2>' . esc_html__( 'Videochat sessions and conferences', 'ppv-live-webcams' ) . '</h2>' .
			$nav . ( $cards ?: '<p>' . esc_html__( 'No sessions of this type are available.', 'ppv-live-webcams' ) . '</p>' ) . '</section>';
	}

	public static function event_link( string $url, string $occurrence, int $site ): string {
		if ( $url || get_current_blog_id() !== $site ) {
			return $url;
		}
		$posts = get_posts( array( 'post_type' => array( \VWliveWebcams::getOptions()['custom_post'], 'vwconf_meeting' ),
			'post_status' => 'publish', 'meta_key' => '_vwppv_meeting_request', 'meta_value' => $occurrence,
			'numberposts' => 1, 'vwconf_booking_query' => true ) );
		foreach ( $posts as $post ) {
			$state = self::room( $post->ID );
			if ( $state && $occurrence === $state['event'] && self::event( $post->ID, $state ) ) {
				return self::url( $post->ID );
			}
		}
		return $url;
	}

	public static function open(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only lobby and app bootstrap.
		$query = isset( $_GET[ self::QUERY ] ) && is_string( $_GET[ self::QUERY ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::QUERY ] ) ) : '';
		if ( ! ctype_digit( $query ) ) {
			$post = is_singular() ? get_queried_object() : null;
			if ( $post instanceof WP_Post && 'page' === $post->post_type &&
				( has_shortcode( $post->post_content, 'videowhisper_webcams_performer' ) ||
					$post->ID === (int) ( get_option( 'VWliveWebcamsOptions', array() )['p_videowhisper_webcams_performer'] ?? 0 ) ) ) {
				self::private_headers();
			} elseif ( $post instanceof WP_Post && 'vwconf_meeting' !== $post->post_type && self::room( $post->ID ) ) {
				self::private_headers();
				wp_safe_redirect( add_query_arg( self::QUERY, $post->ID, home_url( '/' ) ) );
				exit;
			}
			return;
		}
		$id = (int) $query;
		$state = self::room( $id );
		self::private_headers();
		if ( ! $state || 'publish' !== get_post_status( $id ) ) {
			wp_die( esc_html__( 'Session unavailable.', 'ppv-live-webcams' ), '', array( 'response' => 404 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A private session link is a read-only capability.
		$key = isset( $_GET['meeting_key'] ) && is_string( $_GET['meeting_key'] ) ? sanitize_text_field( wp_unslash( $_GET['meeting_key'] ) ) : '';
		if ( ! $state['listed'] && get_current_user_id() !== $state['host'] &&
			! hash_equals( $state['invite'], $key ) ) {
			wp_die( esc_html__( 'Session unavailable.', 'ppv-live-webcams' ), '', array( 'response' => 404 ) );
		}
		$allowed = self::access( $id, $state, get_current_user_id() );
		if ( $allowed && 'conference' === $state['interface'] && function_exists( 'vwconf_app' ) ) {
			vwconf_app( get_post( $id ) );
		}
		$event = self::event( $id, $state );
		$registration = $event && $event['open'] && $event['start_utc'] > time()
			? Integration::event_url_v1( $state['event'], $state['page'] ) : '';
		$app = '';
		if ( $allowed && 'conference' !== $state['interface'] ) {
			$app = 'webrtc' === $state['interface']
				? \VWliveWebcams::webcamAppShortcode( array( 'room' => get_post_field( 'post_title', $id ), 'view' => 'CallChat' ) )
				: \VWliveWebcams::videowhisper_cam_app( array( 'webcam_id' => $id, 'height' => '85vh' ) );
			self::enqueue();
		}
		if ( ! $app && ! $state['listed'] && get_current_user_id() !== $state['host'] && ! $registration && ! is_user_logged_in() ) {
			status_header( 403 );
		}
		?><!doctype html><html <?php language_attributes(); ?>><head><meta charset="<?php bloginfo( 'charset' ); ?>">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<title><?php echo esc_html( $state['title'] ); ?></title><?php wp_head(); ?></head><body>
		<?php if ( $app ) { ?>
			<div id="vwppv-meeting-lease" data-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
				data-room="<?php echo esc_attr( (string) $id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( self::ACTION . ':' . $id ) ); ?>"
				data-target="<?php echo esc_url( self::url( $id ) ); ?>"></div>
			<?php
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Native videochat app renderer.
			echo $app;
			?>
		<?php } else { ?>
			<main><h1><?php echo esc_html( $state['title'] ); ?></h1><p><?php echo esc_html( self::label( $state['interface'] ) . ' · ' . self::timing( $state, $event, $id ) ); ?></p>
			<?php if ( ! is_user_logged_in() ) { ?><p><a href="<?php echo esc_url( wp_login_url( self::url( $id ) ) ); ?>"><?php esc_html_e( 'Sign in', 'ppv-live-webcams' ); ?></a></p><?php } ?>
			<?php if ( $registration ) { ?><p><a href="<?php echo esc_url( $registration ); ?>"><?php esc_html_e( 'View reservations', 'ppv-live-webcams' ); ?></a></p>
			<?php } elseif ( $event && $event['open'] && $event['end_utc'] > time() ) { ?><p><?php esc_html_e( 'Sign in with the account that holds this reservation.', 'ppv-live-webcams' ); ?></p><?php } ?>
			</main>
		<?php } wp_footer(); ?></body></html><?php
		exit;
	}

	public static function heartbeat(): never {
		nocache_headers();
		$id = absint( self::input( 'room' ) );
		$state = self::room( $id );
		$allowed = self::posted() && wp_verify_nonce( self::input( 'nonce' ), self::ACTION . ':' . $id ) &&
			$state && self::access( $id, $state, get_current_user_id() );
		if ( ! $allowed ) {
			wp_send_json_error( null, 403 );
		}
		self::host_activity( $id, get_current_user_id() );
		wp_send_json_success();
	}

	private static function private_headers(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'Cache-Control: private, no-store, max-age=0' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
	}

	private static function enqueue(): void {
		wp_enqueue_script( 'vwppv-meeting-lease', plugins_url( 'static/meeting-session.js', dirname( __DIR__ ) . '/ppv-live-webcams.php' ), array(), '1', true );
	}
}
