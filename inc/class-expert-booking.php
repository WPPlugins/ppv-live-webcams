<?php
/** Scheduled Live Experts services in the native Paid Videochat room workflow. */
namespace VideoWhisper\LiveWebcams;

use VideoWhisper\AppointmentBooking\Integration;

defined( 'ABSPATH' ) || exit;

final class Expert_Booking {
	const PAGE = 'vwppv-expert-booking';
	const ACTION = 'vwppv_save_expert_booking';
	const METHODS = array(
		'text' => 'vwabk-live-text', 'audio' => 'vwabk-live-audio', 'video' => 'vwabk-live-video',
		'paid_video' => 'vwabk-rate-video', 'paid_audio' => 'vwabk-rate-audio', 'paid_text' => 'vwabk-rate-text',
	);

	public static function register() {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'save' ) );
		add_filter( 'post_row_actions', array( self::class, 'row_actions' ), 10, 2 );
		add_filter( 'videowhisper_appointment_booking_live_experts_setup_url_v1', array( self::class, 'settings_url' ), 10, 2 );
		add_filter( 'videowhisper_appointment_booking_dashboard_context_v1', array( self::class, 'dashboard_context' ), 10, 5 );
	}

	private static function available() {
		return ( ! is_callable( array( Integration::class, 'companion_enabled_v1' ) ) || Integration::companion_enabled_v1( 'ppv-live-webcams' ) ) &&
			is_callable( array( Integration::class, 'live_experts_room_v1' ) ) &&
			is_callable( array( Integration::class, 'save_live_experts_room_v1' ) ) &&
			is_callable( array( Integration::class, 'live_experts_links_v1' ) );
	}

	private static function frontend_available() {
		return self::available() && is_callable( array( Integration::class, 'dashboard_v1' ) );
	}

	/** Resolve a published dashboard back to the same room and workflow after a form submit. */
	public static function dashboard_context( $previous, $page, $host, $view, $room ) {
		if ( ! self::frontend_available() || 'publish' !== $page->post_status || '' !== $page->post_password ) {
			return $previous;
		}
		$options = get_option( 'VWliveWebcamsOptions', array() );
		$hosts = array(
			'ppv-performer' => 'videowhisper_webcams_performer',
			'ppv-client' => 'videowhisper_webcams_client',
		);
		$matches = static fn( $shortcode ) => has_shortcode( $page->post_content, $shortcode ) ||
			$page->ID === (int) ( $options[ 'p_' . $shortcode ] ?? 0 );
		if ( '' === $host ) {
			return $matches( $hosts['ppv-performer'] ) || $matches( $hosts['ppv-client'] ) ? array() : $previous;
		}
		if ( ! isset( $hosts[ $host ] ) || ! $matches( $hosts[ $host ] ) ) {
			return $previous;
		}
		if ( 'ppv-client' === $host ) {
			return 'account' === $view && ! $room && is_user_logged_in() ? array() : $previous;
		}
		$views = array( 'setup' => 'setup', 'account' => 'appointments', 'calendar' => 'calendar' );
		return isset( $views[ $view ] ) && $room && Integration::live_experts_room_v1( $room )
			? array( 'selectWebcam' => $room, 'vwppv_bookings' => $views[ $view ] )
			: $previous;
	}

	public static function dashboard_view() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects a read-only dashboard view.
		$view = isset( $_GET['vwppv_bookings'] ) && is_string( $_GET['vwppv_bookings'] ) ? sanitize_key( wp_unslash( $_GET['vwppv_bookings'] ) ) : '';
		return in_array( $view, array( 'setup', 'appointments', 'calendar' ), true ) ? $view : '';
	}

	private static function performer_url( $page_id, $room ) {
		$page = $page_id ? get_post( $page_id ) : null;
		$args = $page ? self::dashboard_context( null, $page, 'ppv-performer', 'setup', $room ) : null;
		$url = null !== $args ? get_permalink( $page ) : false;
		return $url ? add_query_arg( $args, $url ) : '';
	}

	public static function performer_dashboard( $room ) {
		if ( ! self::frontend_available() || ! is_singular() || is_preview() || is_feed() ) {
			return array();
		}
		$page_id = get_queried_object_id();
		$url = self::performer_url( $page_id, $room );
		if ( ! $url ) {
			return array();
		}
		$view = self::dashboard_view() ?: 'setup';
		$label = __( 'Scheduled bookings', 'ppv-live-webcams' );
		$views = array(
			'setup' => __( 'Room services', 'ppv-live-webcams' ),
			'appointments' => __( 'Appointments', 'ppv-live-webcams' ),
			'calendar' => __( 'Services and availability', 'ppv-live-webcams' ),
		);
		ob_start();
		?>
		<section class="vwppv-performer-bookings" aria-label="<?php echo esc_attr( $label ); ?>">
			<h3><?php echo esc_html( $label ); ?></h3>
			<nav class="vwppv-booking-links" aria-label="<?php esc_attr_e( 'Booking sections', 'ppv-live-webcams' ); ?>">
			<?php foreach ( $views as $key => $item ) : ?>
				<a class="ui basic button<?php echo $key === $view ? ' active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'vwppv_bookings', $key, $url ) ); ?>" <?php if ( $key === $view ) : ?>aria-current="page"<?php endif; ?>><?php echo esc_html( $item ); ?></a>
			<?php endforeach; ?>
			</nav>
			<?php
			if ( 'setup' === $view ) {
				self::room_fields( $room, Integration::live_experts_room_v1( $room ), $page_id );
			} else {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Booking renders its own authenticated forms and escaped markup.
				echo Integration::dashboard_v1( 'ppv-performer', 'calendar' === $view ? 'calendar' : 'account', $room );
			}
			?>
		</section>
		<?php
		return array( 'url' => $url, 'label' => $label, 'content' => (string) ob_get_clean() );
	}

	public static function client_dashboard() {
		$account = self::frontend_available() ? Integration::dashboard_v1( 'ppv-client', 'account' ) : '';
		if ( '' === $account ) {
			return '';
		}
		return '<section id="vwppv-my-bookings" class="ui segment"><h3>' . esc_html__( 'My Bookings', 'ppv-live-webcams' ) . '</h3>' . $account . '</section>';
	}

	public static function menu() {
		if ( self::available() ) {
			$hook = add_submenu_page( null, __( 'Scheduled bookings', 'ppv-live-webcams' ), __( 'Scheduled bookings', 'ppv-live-webcams' ), 'read', self::PAGE, array( self::class, 'screen' ) );
			if ( $hook ) {
				add_action( 'load-' . $hook, array( self::class, 'require_room_access' ) );
			}
		}
	}

	public static function settings_url( $previous, $room ) {
		if ( ! self::available() ) {
			return $previous;
		}
		if ( $room ) {
			$url = self::owner_url( $room );
			if ( $url ) {
				return $url;
			}
		}
		return current_user_can( 'manage_options' )
			? add_query_arg( 'post_type', \VWliveWebcams::getOptions()['custom_post'] ?? 'webcam', admin_url( 'edit.php' ) )
			: $previous;
	}

	private static function url( $room ) {
		return add_query_arg( array( 'page' => self::PAGE, 'vwppv_room' => $room ), admin_url( 'admin.php' ) );
	}

	public static function owner_url( $room ) {
		return self::available() && Integration::live_experts_room_v1( (int) $room ) ? self::url( $room ) : '';
	}

	public static function row_actions( $actions, $post ) {
		$url = Advisor_Requests::is_expert( $post->ID ) ? self::owner_url( $post->ID ) : '';
		if ( $url ) {
			$actions['vwppv_bookings'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Scheduled bookings', 'ppv-live-webcams' ) . '</a>';
		}
		return $actions;
	}

	/** Null leaves the ordinary published booking page in charge. */
	public static function links( $room, $provider ) {
		if ( is_callable( array( Integration::class, 'live_experts_links_v3' ) ) ) {
			return Integration::live_experts_links_v3( (int) $room, (int) $provider );
		}
		if ( is_callable( array( Integration::class, 'live_experts_links_v2' ) ) ) {
			return Integration::live_experts_links_v2( (int) $room, (int) $provider );
		}
		return self::available() ? Integration::live_experts_links_v1( (int) $room, (int) $provider ) : null;
	}

	private static function room_input() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only room selector. Ownership is checked before rendering.
		return isset( $_GET['vwppv_room'] ) && is_string( $_GET['vwppv_room'] ) ? absint( sanitize_text_field( wp_unslash( $_GET['vwppv_room'] ) ) ) : 0;
	}

	public static function require_room_access() {
		if ( ! self::available() || ! Integration::live_experts_room_v1( self::room_input() ) ) {
			wp_die( esc_html__( 'You cannot manage bookings for this room.', 'ppv-live-webcams' ), '', array( 'response' => 403 ) );
		}
	}

	public static function screen() {
		$room = self::room_input();
		$state = self::available() ? Integration::live_experts_room_v1( $room ) : array();
		if ( ! $state ) {
			wp_die( esc_html__( 'You cannot manage bookings for this room.', 'ppv-live-webcams' ), '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Scheduled bookings', 'ppv-live-webcams' ) . '</h1>';
		self::room_fields( $room, $state );
		echo '</div>';
	}

	private static function room_fields( $room, $state, $dashboard_page = 0 ) {
		$provider = get_userdata( $state['provider'] );
		$links = self::links( $room, $state['provider'] ) ?? array();
		$account = $dashboard_page ? add_query_arg( 'vwppv_bookings', 'appointments', self::performer_url( $dashboard_page, $room ) ) : $state['account'];
		$button = $dashboard_page ? 'ui basic button' : 'button';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only notice reflects the previous request.
		$result = isset( $_GET['vwppv_booking_result'] ) && is_string( $_GET['vwppv_booking_result'] ) ? sanitize_key( wp_unslash( $_GET['vwppv_booking_result'] ) ) : '';
		$notices = array(
			'saved' => __( 'Room booking services saved.', 'ppv-live-webcams' ),
			'stale' => __( 'The room booking settings changed. Review the current selections and save again.', 'ppv-live-webcams' ),
			'bookings' => __( 'Keep services with confirmed appointments. Change them after those appointments end or are canceled.', 'ppv-live-webcams' ),
			'payment' => __( 'Enable native MicroPayments and set a positive Pay Per Minute rate for each paid call. A site administrator must connect the first paid service.', 'ppv-live-webcams' ),
			'failed' => __( 'Booking settings could not be saved. Check the service and page status, then try again.', 'ppv-live-webcams' ),
		);
		?>
		<div class="vwppv-booking-room">
			<p><?php echo esc_html( sprintf(
				/* translators: 1: Room title. 2: Assigned provider display name. */
				__( 'Room: %1$s. Provider: %2$s.', 'ppv-live-webcams' ), get_the_title( $room ), $provider->display_name
			) ); ?></p>
			<p><?php esc_html_e( 'Offer scheduled video calls, audio calls, or text chats from this Live Experts room. Clients choose a time and join from My Bookings.', 'ppv-live-webcams' ); ?></p>
			<?php if ( isset( $notices[ $result ] ) ) : ?>
				<div role="status" class="notice inline <?php echo 'saved' === $result ? 'notice-success ui positive message' : 'notice-error ui negative message'; ?>"><p><strong><?php esc_html_e( 'Paid Videochat:', 'ppv-live-webcams' ); ?></strong> <?php echo esc_html( $notices[ $result ] ); ?></p></div>
			<?php endif; ?>
			<?php if ( $state['locked'] ) : ?>
				<p><?php esc_html_e( 'Another Live Experts room is already connected. This integration supports one connected room per site.', 'ppv-live-webcams' ); ?></p>
			<?php elseif ( ! $state['page'] || ! $state['account'] ) : ?>
				<p><?php esc_html_e( 'Ask the site administrator to publish the Booking and My Bookings pages before connecting services.', 'ppv-live-webcams' ); ?></p>
			<?php else : ?>
				<?php if ( $state['moving'] ) : ?>
					<p><?php esc_html_e( 'Saving connects this room in place of the current room. Its confirmed appointments must end or be canceled first.', 'ppv-live-webcams' ); ?></p>
				<?php endif; ?>
				<form class="ui form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
					<input type="hidden" name="vwppv_room" value="<?php echo esc_attr( (string) $room ); ?>">
					<input type="hidden" name="vwppv_booking_revision" value="<?php echo esc_attr( $state['revision'] ); ?>">
					<?php if ( $dashboard_page ) : ?>
						<input type="hidden" name="vwppv_booking_dashboard" value="<?php echo esc_attr( (string) $dashboard_page ); ?>">
					<?php endif; ?>
					<?php wp_nonce_field( self::nonce_action( $room, $dashboard_page ), 'vwppv_booking_nonce', false ); ?>
					<table class="form-table ui very basic compact table" role="presentation"><tbody>
					<?php
					if ( array_key_exists( 'video', $state ) ) {
						self::service_field( 'video', __( 'Video call service', 'ppv-live-webcams' ), $state );
					}
					self::service_field( 'audio', __( 'Audio service', 'ppv-live-webcams' ), $state );
					self::service_field( 'text', __( 'Text service', 'ppv-live-webcams' ), $state );
					?>
					</tbody></table>
					<p><?php esc_html_e( 'Select at least one active Live Experts service from this provider’s Booking calendar.', 'ppv-live-webcams' ); ?></p>
					<?php if ( array_key_exists( 'paid_video', $state ) ) : ?>
						<h3><?php esc_html_e( 'Pay-per-minute services', 'ppv-live-webcams' ); ?></h3>
						<p><?php esc_html_e( 'Create a booking service with the matching per-minute delivery method. Set rates and the provider share in Pay Per Minute. A site administrator connects the first paid service with the native MicroPayments wallet.', 'ppv-live-webcams' ); ?></p>
						<table class="form-table ui very basic compact table" role="presentation"><tbody>
						<?php
						self::service_field( 'paid_video', __( 'Paid video service', 'ppv-live-webcams' ), $state );
						self::service_field( 'paid_audio', __( 'Paid audio service', 'ppv-live-webcams' ), $state );
						self::service_field( 'paid_text', __( 'Paid text service', 'ppv-live-webcams' ), $state );
						?>
						</tbody></table>
					<?php endif; ?>
					<p><button type="submit" class="ui primary button button-primary"><?php esc_html_e( 'Save booking services', 'ppv-live-webcams' ); ?></button></p>
				</form>
			<?php endif; ?>
			<?php
			$previews = array(
				'text' => __( 'Preview text booking', 'ppv-live-webcams' ),
				'audio' => __( 'Preview audio booking', 'ppv-live-webcams' ),
				'video' => __( 'Preview video booking', 'ppv-live-webcams' ),
				'paid_video' => __( 'Preview paid video booking', 'ppv-live-webcams' ),
				'paid_audio' => __( 'Preview paid audio booking', 'ppv-live-webcams' ),
				'paid_text' => __( 'Preview paid text booking', 'ppv-live-webcams' ),
			);
			?>
			<div class="vwppv-booking-links vwppv-booking-room-actions">
				<?php foreach ( $links as $channel => $link ) : ?>
					<a class="<?php echo esc_attr( $button ); ?>" href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $previews[ $channel ] ); ?></a>
				<?php endforeach; ?>
				<a class="<?php echo esc_attr( $button ); ?>" href="<?php echo esc_url( add_query_arg( 'view', 'profile', get_permalink( $room ) ) ); ?>"><?php esc_html_e( 'View room profile', 'ppv-live-webcams' ); ?></a>
				<?php if ( $account ) : ?>
					<a class="<?php echo esc_attr( $button ); ?>" href="<?php echo esc_url( $account ); ?>"><?php esc_html_e( 'Open My Bookings', 'ppv-live-webcams' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	private static function nonce_action( $room, $dashboard_page ) {
		return self::ACTION . '_' . $room . ( $dashboard_page ? '_dashboard_' . $dashboard_page : '' );
	}

	private static function service_field( $channel, $label, $state ) {
		$id = 'vwppv_booking_' . $channel;
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td><select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $id ); ?>">
				<option value="0"><?php esc_html_e( 'None', 'ppv-live-webcams' ); ?></option>
				<?php foreach ( $state['services'] as $service_id => $service ) : ?>
					<?php if ( self::METHODS[ $channel ] === $service['method'] ) : ?>
						<option value="<?php echo esc_attr( (string) $service_id ); ?>" <?php selected( $service_id, $state[ $channel ] ); ?>><?php echo esc_html( $service['title'] ); ?></option>
					<?php endif; ?>
				<?php endforeach; ?>
			</select></td>
		</tr>
		<?php
	}

	public static function save() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The action and room nonce are verified below before use.
		$field = static fn( $key ) => isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		$room = $field( 'vwppv_room' );
		$dashboard_page = $field( 'vwppv_booking_dashboard' );
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method || ! self::available() || ! ctype_digit( $room ) ||
			( '' !== $dashboard_page && ! ctype_digit( $dashboard_page ) ) ||
			! wp_verify_nonce( $field( 'vwppv_booking_nonce' ), self::nonce_action( $room, (int) $dashboard_page ) ) ||
			! Integration::live_experts_room_v1( (int) $room ) ) {
			wp_die( esc_html__( 'You cannot manage bookings for this room.', 'ppv-live-webcams' ), '', array( 'response' => 403 ) );
		}
		$return = $dashboard_page ? self::performer_url( (int) $dashboard_page, (int) $room ) : self::url( (int) $room );
		if ( ! $return ) {
			wp_die( esc_html__( 'You cannot manage bookings for this room.', 'ppv-live-webcams' ), '', array( 'response' => 403 ) );
		}
		$text = $field( 'vwppv_booking_text' );
		$audio = $field( 'vwppv_booking_audio' );
		$video = $field( 'vwppv_booking_video' );
		$revision = $field( 'vwppv_booking_revision' );
		$result = false;
		if ( ctype_digit( $text ) && ctype_digit( $audio ) ) {
			$paid = array( 'paid_video' => $field( 'vwppv_booking_paid_video' ), 'paid_audio' => $field( 'vwppv_booking_paid_audio' ), 'paid_text' => $field( 'vwppv_booking_paid_text' ) );
			if ( ctype_digit( $video ) && count( $paid ) === count( array_filter( $paid, 'ctype_digit' ) ) &&
				is_callable( array( Integration::class, 'save_live_experts_room_v3' ) ) ) {
				$result = Integration::save_live_experts_room_v3( (int) $room, array(
					'text' => (int) $text, 'audio' => (int) $audio, 'video' => (int) $video,
				) + array_map( 'intval', $paid ), $revision );
			} elseif ( ctype_digit( $video ) && ! array_filter( $paid, static fn( $value ) => '' !== $value ) && is_callable( array( Integration::class, 'save_live_experts_room_v2' ) ) ) {
				$result = Integration::save_live_experts_room_v2( (int) $room, array( 'text' => (int) $text, 'audio' => (int) $audio, 'video' => (int) $video ), $revision );
			} elseif ( '' === $video ) {
				$result = Integration::save_live_experts_room_v1( (int) $room, (int) $text, (int) $audio, $revision );
			}
		}
		$notice = true === $result ? 'saved' : match ( is_wp_error( $result ) ? $result->get_error_code() : '' ) {
			'stale' => 'stale',
			'vwabk_room_has_bookings' => 'bookings',
			'vwabk_paid_unavailable' => 'payment',
			default => 'failed',
		};
		nocache_headers();
		wp_safe_redirect( add_query_arg( 'vwppv_booking_result', $notice, $return ), 303 );
		exit;
	}
}
