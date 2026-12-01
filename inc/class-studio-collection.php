<?php
namespace VideoWhisper\LiveWebcams;

defined( 'ABSPATH' ) || exit;

final class Studio_Collection {
	public static function collect( int $performer_id, \WP_User $actor, array $options ) {
		global $wpdb;
		$studio_id = (int) get_user_meta( $performer_id, 'studioID', true );
		$performer = get_userdata( $performer_id );
		$studio = get_userdata( $studio_id );
		if ( ! $performer || ! $studio || $studio_id === $performer_id || ! in_array( $actor->ID, array( $studio_id, $performer_id ), true ) ) {
			return new \WP_Error( 'studio_membership', __( 'You are not allowed to collect for this user!', 'ppv-live-webcams' ) );
		}

		$key = 'vwlw-studio:' . substr( hash( 'sha256', get_current_blog_id() . ':' . $performer_id ), 0, 50 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $key ) ) ) {
			return self::unconfirmed();
		}

		$claim = 'vwlw_studio_collection_' . $performer_id;
		try {
			wp_cache_delete( $performer_id, 'user_meta' );
			if ( $studio_id !== (int) get_user_meta( $performer_id, 'studioID', true ) || get_option( $claim ) ) {
				return self::unconfirmed();
			}
			$wallet = $options['wallet'] ?: 'MicroPayments';
			$options['wallet'] = $wallet;
			$options['billingStrictWallet'] = true;
			$amount = (float) \VWliveWebcams::balance( $performer_id, false, $options );
			if ( ! is_finite( $amount ) || $amount <= 0 ) {
				return new \WP_Error( 'studio_empty', __( 'No balance to collect!', 'ppv-live-webcams' ) );
			}
			$operation = wp_generate_uuid4();
			if ( ! add_option( $claim, array( 'studio' => $studio_id, 'amount' => $amount, 'wallet' => $wallet, 'operation' => $operation ), '', false ) ) {
				return self::unconfirmed();
			}

			/* translators: %s: studio login name */
			$debit_note = sprintf( __( 'Studio %s collected balance.', 'ppv-live-webcams' ), $studio->user_login );
			/* translators: %s: performer login name */
			$credit_note = sprintf( __( 'Collected balance from %s.', 'ppv-live-webcams' ), $performer->user_login );
			$write = static function () use ( $performer_id, $studio_id, $amount, $options, $debit_note, $credit_note, $operation ) {
				return true === \VWliveWebcams::transaction( 'collect_performer', $performer_id, -$amount, $debit_note, $operation, null, $options ) &&
					true === \VWliveWebcams::transaction( 'collect_studio', $studio_id, $amount, $credit_note, $operation, null, $options );
			};
			$completed = 'MicroPayments' === $wallet && class_exists( 'VWpaidMembership' )
				? self::native_transfer( array( $performer_id, $studio_id ), $write )
				: $write();
			if ( ! $completed ) {
				return self::unconfirmed();
			}

			$total = (float) get_user_meta( $performer_id, 'studioCollectTotal', true );
			update_user_meta( $performer_id, 'studioCollectLast', $amount );
			update_user_meta( $performer_id, 'studioCollectTotal', $total + $amount );
			delete_option( $claim );
			return $amount;
		} catch ( \Throwable $failure ) {
			return self::unconfirmed();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
		}
	}

	private static function native_transfer( array $members, callable $write ): bool {
		global $wpdb;
		$tables = array( $wpdb->usermeta, $wpdb->prefix . 'vw_micropay_transactions' );
		$transactional = 'wpdb' === get_class( $wpdb ) && 2 === (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' AND TABLE_NAME IN (%s,%s)", $tables[0], $tables[1]
		) ) && '1' === (string) $wpdb->get_var( 'SELECT @@autocommit' );
		if ( ! $transactional || wp_using_ext_object_cache() ) {
			// The durable claim still prevents an ambiguous provider update from being retried.
			return $write();
		}
		sort( $members, SORT_NUMERIC );
		$locks = array();
		$started = false;
		$retries = $wpdb->reconnect_retries;
		$suppressed = $wpdb->suppress_errors( true );
		$wpdb->reconnect_retries = 0;
		try {
			if ( false === $wpdb->query( 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED' ) ) {
				return false;
			}
			foreach ( $members as $id ) {
				$lock = \VWpaidMembership::financial_lock( 'wallet:' . $id );
				if ( ! $lock ) {
					return false;
				}
				$locks[] = $lock;
			}
			$connection = (string) $wpdb->get_var( 'SELECT CONNECTION_ID()' );
			$started = '' !== $connection && false !== $wpdb->query( 'START TRANSACTION' );
			if ( ! $started || ! $write() || $connection !== (string) $wpdb->get_var( 'SELECT CONNECTION_ID()' ) || false === $wpdb->query( 'COMMIT' ) ) {
				return false;
			}
			$started = false;
			return true;
		} finally {
			if ( $started ) {
				$wpdb->query( 'ROLLBACK' );
			}
			foreach ( $members as $id ) {
				wp_cache_delete( $id, 'user_meta' );
			}
			foreach ( array_reverse( $locks ) as $lock ) {
				\VWpaidMembership::financial_unlock( $lock );
			}
			$wpdb->reconnect_retries = $retries;
			$wpdb->suppress_errors( $suppressed );
		}
	}

	private static function unconfirmed(): \WP_Error {
		return new \WP_Error( 'studio_collection_unconfirmed', __( 'Paid Videochat: The studio collection could not be confirmed. Ask the site administrator to check the wallet records before retrying.', 'ppv-live-webcams' ) );
	}
}
