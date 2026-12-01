<?php
/** MicroPayments metering for the current revision of a scheduled Live Experts call. */
declare(strict_types=1);

namespace VideoWhisper\LiveWebcams;

use VideoWhisper\AppointmentBooking\Storage;
use VideoWhisper\PaidContent\Managed_Call_Wallet_V1 as Wallet;

defined( 'ABSPATH' ) || exit;

final class Scheduled_Payments {
	private const ENABLED = 'vwppv_scheduled_wallet_v1';
	private const SWEEP = 'vwppv_scheduled_wallet_sweep_v1';
	private const PRESENCE_MS = 3500;
	private const FUND_MS = 15000;
	private const RENEW_MS = 5000;
	private const IDLE_MS = 40000;

	public static function register(): void {
		add_filter( 'cron_schedules', static function ( array $schedules ): array {
			$schedules[ self::SWEEP ] = array( 'interval' => 60, 'display' => __( 'Every minute for scheduled call settlement', 'ppv-live-webcams' ) );
			return $schedules;
		} );
		add_action( self::SWEEP, array( self::class, 'sweep' ) );
		add_action( 'videowhisper_appointment_booking_changed_v1', array( self::class, 'changed' ) );
	}

	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'vwppv_scheduled_usage';
	}

	private static function currency(): string {
		$options = (array) get_option( 'VWpaidMembershipOptions', array() );
		$currency = $options['currency'] ?? 'tk$';
		return class_exists( Wallet::class ) && ( 'MicroPayments' === ( ( $options['wallet'] ?? '' ) ?: 'MicroPayments' ) ) &&
			is_string( $currency ) && '' !== $currency && strlen( $currency ) <= 20 && ! preg_match( '/[\x00-\x1f\x7f]/', $currency ) ? $currency : '';
	}

	public static function ready(): bool {
		return (bool) get_option( self::ENABLED ) && '' !== self::currency();
	}

	/** Explicit opt-in in the native room editor. */
	public static function install(): bool {
		if ( ! current_user_can( 'manage_options' ) || '' === self::currency() ) {
			return false;
		}
		try {
			Wallet::install();
			$db = Storage::db();
			$table = self::table();
			$db->query( 'CREATE TABLE IF NOT EXISTS %i (
				booking_id CHAR(36) CHARACTER SET ascii NOT NULL,
				booking_revision BIGINT UNSIGNED NOT NULL,
				due BIGINT UNSIGNED NULL,
				state LONGTEXT NOT NULL,
				PRIMARY KEY (booking_id, booking_revision), KEY due (due)
			) ENGINE=InnoDB', $table );
			$info = $db->row( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table );
			if ( 'InnoDB' !== ( $info['ENGINE'] ?? '' ) ||
				( ! wp_next_scheduled( self::SWEEP ) && ! wp_schedule_event( time() + 60, self::SWEEP, self::SWEEP ) ) ) {
				return false;
			}
			update_option( self::ENABLED, true, false );
			return self::ready();
		} catch ( \RuntimeException | \DomainException ) {
			return false;
		}
	}

	public static function quote( int $room, string $media ): ?array {
		$options = \VWliveWebcams::getOptions();
		if ( ! self::ready() || 'MicroPayments' !== ( ( $options['wallet'] ?? '' ) ?: 'MicroPayments' ) ||
			! in_array( $media, array( 'video', 'audio', 'text' ), true ) ) {
			return null;
		}
		$rate = (float) \VWliveWebcams::clientCPM( '', $options, $room, $media );
		$ratio = (float) \VWliveWebcams::performerRatio( '', $options, $room );
		if ( ! is_finite( $rate ) || ! is_finite( $ratio ) || $rate <= 0 || $rate > 99999999.99 ||
			$ratio < 0 || $ratio > 1 ) {
			return null;
		}
		return array( 'rate' => (int) round( $rate * 1000000 ), 'share' => (int) round( $ratio * 10000 ), 'unit' => self::currency(), 'media' => $media );
	}

	private static function now(): int {
		return (int) floor( microtime( true ) * 1000 );
	}

	private static function locked( string $id, callable $work ): mixed {
		$db = Storage::db();
		$key = hash( 'sha256', DB_NAME . ':' . self::table() . ':' . $id );
		return $db->with_lock( $key, 1, static fn() => $work( $db ) );
	}

	private static function save( Storage $db, string $id, int $revision, array $state ): void {
		$db->query( 'REPLACE INTO %i (booking_id, booking_revision, due, state) VALUES (%s, %d, NULLIF(%d, 0), %s)',
			self::table(), $id, $revision, $state['due'], wp_json_encode( $state, JSON_THROW_ON_ERROR ) );
	}

	/** Called by Booking after its participant, revision, room and slot checks, under the booking lock. */
	public static function exchange( array $booking, bool $joined, bool $left, int $now ): array {
		$quote = $booking['terms']['scheduled_rate'] ?? array();
		if ( ! self::ready() || self::currency() !== ( $quote['unit'] ?? '' ) ) {
			return array( 'status' => 'payment_unavailable', 'until' => 0 );
		}
		$actor = get_current_user_id();
		if ( ! in_array( $actor, array( $booking['customer'], $booking['provider'] ), true ) ) {
			return array( 'status' => 'payment_unavailable', 'until' => 0 );
		}
		$id = $booking['id'];
		$revision = $booking['revision'];
		try {
			return self::locked( $id, static function ( Storage $db ) use ( $booking, $quote, $actor, $joined, $left, $now, $id, $revision ): array {
				$now = max( $now, self::now() );
				$end = $booking['end_utc'] * 1000;
				$row = $db->row( 'SELECT state FROM %i WHERE booking_id=%s AND booking_revision=%d', self::table(), $id, $revision );
				if ( ! $row && ( ! $joined || $now >= $end ) ) {
					return array( 'status' => $now >= $end ? 'ended' : 'open', 'until' => 0 );
				}
				$state = $row ? json_decode( $row['state'], true, flags: JSON_THROW_ON_ERROR ) : array(
					'terms' => array(
						'session' => 'pc_booking_' . $id . '_' . $revision, 'site' => Wallet::site_key(),
						'payer' => $booking['customer'], 'provider' => $booking['provider'], 'media' => $quote['media'],
						'rateMicrosPerMinute' => $quote['rate'], 'graceMs' => 0, 'startedAt' => $booking['start_utc'] * 1000,
					),
					'share' => $quote['share'], 'unit' => $quote['unit'], 'due' => $end, 'until' => 0, 'elapsed' => 0, 'cursor' => $now,
					'limit' => 0, 'wallet_revision' => 0, 'seen' => array(), 'pending' => null, 'retry' => 0,
				);
				if ( ! $state['due'] ) {
					return array( 'status' => 'settled', 'until' => 0 );
				}
				if ( $state['pending'] ) {
					self::wallet( $db, $id, $revision, $state );
				}
				if ( $now >= min( $end, $state['due'] ) && $state['due'] ) {
					self::close( $db, $id, $revision, $state );
					return array( 'status' => $now >= $end ? 'ended' : 'settled', 'until' => 0 );
				}
				if ( ! $state['due'] ) {
					return array( 'status' => 'settled', 'until' => 0 );
				}
				if ( ! $joined && ! $left ) {
					return array( 'status' => 'open', 'until' => 0 );
				}

				// Only extend observed attendance when both parties recently joined under this revision.
				$payer = $state['terms']['payer'];
				$provider = $state['terms']['provider'];
				$presence_end = min( $state['seen'][ $payer ] ?? 0, $state['seen'][ $provider ] ?? 0 ) + self::PRESENCE_MS;
				$elapsed = max( 0, min( $now, $presence_end, $state['until'], $end ) - $state['cursor'] );
				$state['elapsed'] = min( $state['limit'], $state['elapsed'] + $elapsed );
				$state['cursor'] = $now;
				$state['seen'][ $actor ] = $joined ? $now : 0;

				$both = min( $state['seen'][ $payer ] ?? 0, $state['seen'][ $provider ] ?? 0 ) > $now - self::PRESENCE_MS;
				if ( $both && $now < $end ) {
					$state['due'] = min( $end, $now + self::IDLE_MS );
					if ( $state['until'] < min( $end, $now + self::RENEW_MS ) && $now >= $state['retry'] ) {
						$until = min( $end, $now + self::FUND_MS );
						$state['pending'] = array( 'verb' => 'reserve', 'id' => 'fund-' . wp_generate_uuid4(),
							'elapsed' => $state['elapsed'] + $until - $now, 'until' => $until );
						self::save( $db, $id, $revision, $state );
						self::wallet( $db, $id, $revision, $state );
					}
				}
				self::save( $db, $id, $revision, $state );
				if ( ! $joined || ! $both ) {
					return array( 'status' => $joined ? 'waiting_peer' : 'open', 'until' => 0 );
				}
				$available = min( $end, $state['until'], $now + $state['limit'] - $state['elapsed'] );
				return $available > self::now()
					? array( 'status' => 'open', 'until' => $available )
					: array( 'status' => 'funds', 'until' => 0 );
			} ) ?? array( 'status' => 'payment_unavailable', 'until' => 0 );
		} catch ( \RuntimeException | \DomainException | \JsonException ) {
			return array( 'status' => 'payment_unavailable', 'until' => 0 );
		}
	}

	private static function wallet( Storage $db, string $id, int $revision, array &$state ): void {
		$op = $state['pending'];
		$args = array( $state['terms'], $state['share'], $op['id'], $state['wallet_revision'], $op['elapsed'] );
		try {
			$receipt = 'reserve' === $op['verb'] ? Wallet::reserve( ...array_merge( $args, array( $op['until'], $state['unit'] ) ) ) : Wallet::settle( ...$args );
		} catch ( \DomainException $error ) {
			if ( 'reserve' !== $op['verb'] || ! in_array( $error->getMessage(), array( 'insufficient_funds', 'invalid_funding_window', 'wallet_currency_changed' ), true ) ) {
				throw $error;
			}
			$state['pending'] = null;
			$state['retry'] = self::now() + 2500;
			self::save( $db, $id, $revision, $state );
			return;
		}
		$state['wallet_revision'] = $receipt['revision'];
		$state['until'] = $receipt['valid_until'];
		$state['limit'] = max( $state['limit'], $op['elapsed'] );
		$state['pending'] = null;
		if ( $receipt['closed'] ) {
			$state = array( 'due' => 0, 'receipt' => array( 'operation_id' => $receipt['operation_id'], 'charge_minor' => $receipt['charge_minor'], 'provider_minor' => $receipt['provider_minor'] ) );
		}
		self::save( $db, $id, $revision, $state );
	}

	private static function close( Storage $db, string $id, int $revision, array $state ): void {
		if ( $state['pending'] ) {
			self::wallet( $db, $id, $revision, $state );
		}
		if ( ! $state['due'] ) {
			return;
		}
		if ( ! $state['wallet_revision'] ) {
			self::save( $db, $id, $revision, array( 'due' => 0 ) );
			return;
		}
		$state['pending'] = array( 'verb' => 'settle', 'id' => 'appointment-final', 'elapsed' => $state['elapsed'] );
		self::save( $db, $id, $revision, $state );
		self::wallet( $db, $id, $revision, $state );
	}

	public static function changed( array $event ): void {
		if ( get_option( self::ENABLED ) && class_exists( Wallet::class ) && $event['site_id'] === get_current_blog_id() &&
			in_array( $event['type'], array( 'rescheduled', 'canceled' ), true ) ) {
			self::drain( $event['booking_id'], $event['revision'] );
		}
	}

	public static function sweep(): void {
		if ( get_option( self::ENABLED ) && class_exists( Wallet::class ) && class_exists( Storage::class ) ) {
			self::drain();
		}
	}

	private static function drain( string $id = '', int $revision = 0 ): void {
		try {
			$db = Storage::db();
			$rows = $id
				? $db->rows( 'SELECT booking_id, booking_revision FROM %i WHERE due IS NOT NULL AND booking_id=%s AND booking_revision<%d', self::table(), $id, $revision )
				: $db->rows( 'SELECT booking_id, booking_revision FROM %i WHERE due<=%d ORDER BY due LIMIT 30', self::table(), self::now() );
			foreach ( $rows as $row ) {
				try {
					self::locked( $row['booking_id'], static function ( Storage $db ) use ( $row, $id ): void {
						$rev = (int) $row['booking_revision'];
						$current = $db->row( 'SELECT due, state FROM %i WHERE booking_id=%s AND booking_revision=%d', self::table(), $row['booking_id'], $rev );
						if ( ! empty( $current['due'] ) && ( $id || (int) $current['due'] <= self::now() ) ) {
							self::close( $db, $row['booking_id'], $rev, json_decode( $current['state'], true, flags: JSON_THROW_ON_ERROR ) );
						}
					} );
				} catch ( \RuntimeException | \DomainException | \JsonException ) {
					// The due row and any pending operation remain available for the next sweep.
				}
			}
		} catch ( \RuntimeException ) {
			// The next sweep retries without changing wallet state.
		}
	}
}
