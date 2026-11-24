<?php
namespace VideoWhisper\LiveWebcams;

defined( 'ABSPATH' ) || exit;

final class Creator_Live {
	const RECIPE = 'single_creator';
	const SHORTCODE = 'videowhisper_creator_live';
	const ACTION = 'vwppv_creator_follow';

	public static function boot() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'render' ) );
		add_action( 'template_redirect', array( __CLASS__, 'headers' ), 0 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'follow' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 20, 2 );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
	}

	public static function options() {
		return array_replace( \VWliveWebcams::adminOptionsDefault(), (array) get_option( 'VWliveWebcamsOptions', array() ) );
	}

	public static function eligible( $post, $options ) {
		if ( ! $post instanceof \WP_Post || $options['custom_post'] !== $post->post_type || 'publish' !== $post->post_status || $post->post_password ) {
			return false;
		}
		$suspended = (int) get_post_meta( $post->ID, 'vwSuspended', true );
		$timeout = (int) $options['suspendTimeout'];
		if ( $suspended && ( ! $timeout || $suspended + $timeout >= time() ) ) {
			return false;
		}
		foreach ( array( 'room_private', 'calls_only', 'group_disabled' ) as $key ) {
			if ( \VWliveWebcams::is_true( get_post_meta( $post->ID, $key, true ) ) ) {
				return false;
			}
		}
		if ( get_post_meta( $post->ID, 'vw_accessList', true ) || get_post_meta( $post->ID, 'buddypressGroup', true ) ) {
			return false;
		}
		foreach ( get_post_meta( $post->ID, 'performerID' ) as $performer ) {
			if ( $performer && ( ! is_scalar( $performer ) || (int) $performer !== (int) $post->post_author ) ) {
				return false;
			}
		}
		$owner = get_userdata( $post->post_author );
		return $owner && ( ! is_multisite() || is_user_member_of_blog( $owner->ID ) )
			&& array_intersect( $owner->roles, \VWliveWebcams::getRolesPerformer( $options ) ) && \VWliveWebcams::userEnabled( $owner, $options );
	}

	public static function name( $post ) {
		$label = get_post_meta( $post->ID, 'vw_roomLabel', true );
		return is_string( $label ) && trim( $label ) !== '' ? $label : $post->post_title;
	}

	public static function days() {
		global $wp_locale;
		$days = array();
		foreach ( array( 1, 2, 3, 4, 5, 6, 0 ) as $day ) {
			$days[ $day ] = $wp_locale->get_weekday( $day );
		}
		return $days;
	}

	public static function schedule( $input ) {
		if ( ! is_array( $input ) || array_diff_key( $input, self::days() ) ) {
			return null;
		}
		$schedule = array();
		foreach ( array_keys( self::days() ) as $day ) {
			$time = $input[ $day ] ?? '';
			if ( ! is_string( $time ) || ( '' !== $time && ! preg_match( '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $time ) ) ) {
				return null;
			}
			if ( '' !== $time ) {
				$schedule[ $day ] = $time;
			}
		}
		return $schedule;
	}

	public static function schedule_html( $schedule ) {
		$html = '<ul class="vwppv-creator-schedule">';
		$utc = new \DateTimeZone( 'UTC' );
		foreach ( self::days() as $day => $label ) {
			if ( ! isset( $schedule[ $day ] ) ) {
				continue;
			}
			$time = \DateTimeImmutable::createFromFormat( '!H:i', $schedule[ $day ], $utc );
			$html .= '<li><span>' . esc_html( $label ) . '</span> <time datetime="' . esc_attr( $schedule[ $day ] ) . '">'
				. esc_html( wp_date( get_option( 'time_format' ), $time->getTimestamp(), $utc ) ) . '</time></li>';
		}
		/* translators: %s: WordPress site time zone. */
		return $html . '</ul><p>' . esc_html( sprintf( __( 'Times shown in %s.', 'ppv-live-webcams' ), wp_timezone_string() ) ) . '</p>';
	}

	private static function room( $options ) {
		$config = get_option( Site_Setup::OPTION )['creator'] ?? array();
		$id = absint( $config['room'] ?? 0 );
		$post = $id ? get_post( $id ) : null;
		return $post && (int) $post->post_author === (int) ( $config['owner'] ?? 0 ) && self::eligible( $post, $options ) ? $post : null;
	}

	private static function key() {
		return self::ACTION . '_' . get_current_blog_id();
	}

	private static function target( $post ) {
		return $post->ID . ':' . $post->post_author;
	}

	private static function can_follow( $user_id ) {
		return $user_id && ( ! is_multisite() || is_user_member_of_blog( $user_id ) );
	}

	public static function headers() {
		$page = get_queried_object();
		if ( is_singular() && $page instanceof \WP_Post && has_shortcode( $page->post_content, self::SHORTCODE ) ) {
			self::no_cache();
			Site_Setup::enqueue_ui();
		}
	}

	private static function no_cache() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Interoperable full-page cache flag.
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! headers_sent() ) {
			nocache_headers();
		}
	}

	public static function login_redirect( $redirect, $requested ) {
		if ( ! is_string( $requested ) || '' === $requested || ! wp_validate_redirect( $requested ) ) {
			return $redirect;
		}
		$page_id = url_to_postid( $requested );
		$page = $page_id ? get_post( $page_id ) : null;
		if ( $page && is_post_publicly_viewable( $page ) && ! $page->post_password && has_shortcode( $page->post_content, self::SHORTCODE ) ) {
			return get_permalink( $page );
		}
		return $redirect;
	}

	public static function render() {
		self::no_cache();
		Site_Setup::enqueue_ui();
		$options = self::options();
		$post = self::room( $options );
		$saved = self::can_follow( get_current_user_id() ) ? get_user_meta( get_current_user_id(), self::key(), true ) : '';
		if ( ! $post ) {
			return '<p>' . esc_html__( 'This creator room is unavailable.', 'ppv-live-webcams' ) . '</p>'
				. ( $saved ? self::follow_form( $saved, true ) : '' );
		}
		$config = get_option( Site_Setup::OPTION )['creator'];
		$online = time() - (int) get_post_meta( $post->ID, 'edate', true ) < (int) $options['onlineTimeout'];
		$busy = $online && \VWliveWebcams::is_true( get_post_meta( $post->ID, 'privateShow', true ) );
		$status = $busy ? 'busy' : ( $online ? 'live' : 'offline' );
		$labels = array(
			'busy' => __( 'In a private session', 'ppv-live-webcams' ),
			'live' => __( 'Live now', 'ppv-live-webcams' ),
			'offline' => __( 'Offline', 'ppv-live-webcams' ),
		);
		$target = self::target( $post );
		$following = $target === $saved;
		$image = get_the_post_thumbnail( $post, 'large', array( 'alt' => '', 'class' => 'vwppv-creator-image' ) );
		$brief = get_post_meta( $post->ID, 'vw_roomBrief', true );
		ob_start();
		?>
		<section class="vwppv-creator-live" aria-label="<?php esc_attr_e( 'Creator live room', 'ppv-live-webcams' ); ?>">
			<div class="vwppv-creator-hero">
				<?php echo wp_kses_post( $image ); ?>
				<div class="vwppv-creator-intro">
					<h2><?php echo esc_html( self::name( $post ) ); ?></h2>
					<p class="vwppv-creator-status" data-creator-status="<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $labels[ $status ] ); ?></p>
					<?php if ( is_string( $brief ) && '' !== trim( $brief ) ) : ?>
						<p><?php echo esc_html( $brief ); ?></p>
					<?php endif; ?>
					<?php if ( 'live' === $status ) : ?>
						<a class="vwppv-creator-button" href="<?php echo esc_url( get_permalink( $post ) ); ?>"><?php esc_html_e( 'Join live room', 'ppv-live-webcams' ); ?></a>
					<?php endif; ?>
					<?php if ( $following ) : ?>
						<?php echo self::follow_form( $target, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Form escapes each dynamic field. ?>
					<?php elseif ( 'offline' === $status && get_current_user_id() !== (int) $post->post_author ) : ?>
						<p><?php esc_html_e( 'Follow to save this creator to your account. Following does not send email alerts.', 'ppv-live-webcams' ); ?></p>
						<?php if ( self::can_follow( get_current_user_id() ) ) : ?>
							<?php echo self::follow_form( $target, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Form escapes each dynamic field. ?>
						<?php elseif ( ! is_user_logged_in() ) : ?>
							<a class="vwppv-creator-button" href="<?php echo esc_url( wp_login_url( get_permalink( get_queried_object_id() ) ?: home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Sign in to follow', 'ppv-live-webcams' ); ?></a>
						<?php endif; ?>
					<?php endif; ?>
					<?php if ( $saved && ! $following ) : ?>
						<?php echo self::follow_form( $saved, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Form escapes each dynamic field. ?>
					<?php endif; ?>
				</div>
			</div>
			<div class="vwppv-creator-times">
				<h3><?php esc_html_e( 'Weekly live schedule', 'ppv-live-webcams' ); ?></h3>
				<?php echo self::schedule_html( self::schedule( $config['schedule'] ?? null ) ?? array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Schedule escapes labels, times and timezone. ?>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}

	private static function follow_form( $target, $following ) {
		$page_id = get_queried_object_id();
		return '<form class="vwppv-creator-follow" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">'
			. '<input type="hidden" name="target" value="' . esc_attr( $target ) . '">'
			. '<input type="hidden" name="landing" value="' . esc_attr( $page_id ) . '">'
			. '<input type="hidden" name="follow" value="' . ( $following ? '0' : '1' ) . '">'
			. wp_nonce_field( self::ACTION . ':' . $target . ':' . $page_id . ':' . (int) ! $following, '_wpnonce', false, false )
			. '<button class="vwppv-creator-button" type="submit">' . esc_html( $following ? __( 'Unfollow creator', 'ppv-live-webcams' ) : __( 'Follow creator', 'ppv-live-webcams' ) ) . '</button></form>';
	}

	public static function follow() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Compare the exact request method.
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Use the follow button to make this change.', 'ppv-live-webcams' ), '', array( 'response' => 405 ) );
		}
		$fields = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read the four scalars needed to validate the nonce and action.
		foreach ( array( 'target', 'landing', 'follow', '_wpnonce' ) as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The exact target, page and desired state are validated below.
			$fields[ $key ] = isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		}
		$target = $fields['target'];
		$state = $fields['follow'];
		$page_id = absint( $fields['landing'] );
		$user_id = get_current_user_id();
		if ( ! self::can_follow( $user_id ) || ! preg_match( '/^[1-9][0-9]*:[1-9][0-9]*$/D', $target )
			|| (string) $page_id !== $fields['landing'] || ! in_array( $state, array( '0', '1' ), true )
			|| ! wp_verify_nonce( $fields['_wpnonce'], self::ACTION . ':' . $target . ':' . $page_id . ':' . $state ) ) {
			wp_die( esc_html__( 'Reload the creator page before changing your follow preference.', 'ppv-live-webcams' ), '', array( 'response' => 403, 'back_link' => true ) );
		}
		if ( '1' === $state ) {
			$post = self::room( self::options() );
			if ( ! $post || self::target( $post ) !== $target || (int) $post->post_author === $user_id ) {
				wp_die( esc_html__( 'This creator is unavailable to follow.', 'ppv-live-webcams' ), '', array( 'response' => 409, 'back_link' => true ) );
			}
			update_user_meta( $user_id, self::key(), $target );
		} else {
			delete_user_meta( $user_id, self::key(), $target );
		}
		$saved = get_user_meta( $user_id, self::key(), true );
		if ( ( $saved === $target ) !== ( '1' === $state ) ) {
			wp_die( esc_html__( 'Your follow preference could not be saved. Reload and try again.', 'ppv-live-webcams' ), '', array( 'response' => 409, 'back_link' => true ) );
		}
		$page = $page_id ? get_post( $page_id ) : null;
		$url = $page && is_post_publicly_viewable( $page ) && ! $page->post_password ? get_permalink( $page ) : home_url( '/' );
		wp_safe_redirect( $url, 303 );
		exit;
	}

	public static function exporters( $items ) {
		$items[ self::ACTION ] = array(
			'exporter_friendly_name' => __( 'Live creator follow preference', 'ppv-live-webcams' ),
			'callback' => array( __CLASS__, 'export' ),
		);
		return $items;
	}

	public static function erasers( $items ) {
		$items[ self::ACTION ] = array(
			'eraser_friendly_name' => __( 'Live creator follow preference', 'ppv-live-webcams' ),
			'callback' => array( __CLASS__, 'erase' ),
		);
		return $items;
	}

	public static function export( $email, $page = 1 ) {
		$user = get_user_by( 'email', $email );
		$saved = $user && 1 === (int) $page ? get_user_meta( $user->ID, self::key(), true ) : '';
		return array(
			'data' => $saved ? array( array(
				'group_id' => self::ACTION,
				'group_label' => __( 'Live creator follow preference', 'ppv-live-webcams' ),
				'item_id' => self::ACTION,
				'data' => array( array( 'name' => __( 'Followed room and creator IDs', 'ppv-live-webcams' ), 'value' => $saved ) ),
			) ) : array(),
			'done' => true,
		);
	}

	public static function erase( $email, $page = 1 ) {
		$user = get_user_by( 'email', $email );
		$removed = $user && 1 === (int) $page && delete_user_meta( $user->ID, self::key() );
		$retained = $user && (bool) get_user_meta( $user->ID, self::key(), true );
		return array( 'items_removed' => $removed, 'items_retained' => $retained, 'messages' => array(), 'done' => true );
	}
}
