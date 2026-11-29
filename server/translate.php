<?php
/**
 * Translate chat text for an active HTML5 Videochat session.
 *
 * @package PPVLiveWebcams
 */

require_once dirname( __DIR__, 4 ) . '/wp-load.php';

if ( ! class_exists( 'VWliveWebcams' ) ) {
	status_header( 404 );
	exit;
}

( static function () {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Compare the request method to a fixed verb.
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		header( 'Allow: POST' );
		status_header( 405 );
		exit;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- The existing app bearer key and WordPress/guest ownership bind this request to an active session.
	$session_data = isset( $_POST['VideoWhisper'] ) && is_array( $_POST['VideoWhisper'] ) ? wp_unslash( $_POST['VideoWhisper'] ) : array();
	$user_id      = $session_data['userID'] ?? null;
	$session_id   = $session_data['sessionID'] ?? null;
	$session_key  = $session_data['sessionKey'] ?? '';
	if ( ! is_string( $user_id ) || ! ctype_digit( $user_id ) || ! is_string( $session_id ) || ! ctype_digit( $session_id ) ||
		! VWliveWebcams::h5v_app_session_valid( (int) $session_id, (int) $user_id, $session_key ) ) {
		wp_send_json( array( 'error' => __( 'Invalid session. Reload the page and try again.', 'ppv-live-webcams' ) ) );
	}

	$options = VWliveWebcams::getOptions();
	$key     = $options['deepLkey'] ?? '';
	$access  = $options['translations'] ?? '';
	if ( ! is_string( $key ) || '' === $key || ( 'all' !== $access && ! ( 'registered' === $access && is_user_logged_in() ) ) ) {
		wp_send_json( array( 'error' => __( 'Chat translation is unavailable.', 'ppv-live-webcams' ) ) );
	}

	$message  = isset( $_POST['message'] ) && is_array( $_POST['message'] ) ? wp_unslash( $_POST['message'] ) : array();
	$text     = isset( $message['text'] ) && is_string( $message['text'] ) ? sanitize_textarea_field( $message['text'] ) : '';
	$source   = isset( $message['language'] ) && is_string( $message['language'] ) ? substr( sanitize_key( $message['language'] ), 0, 2 ) : '';
	$language = isset( $_POST['language'] ) && is_string( $_POST['language'] ) ? sanitize_key( wp_unslash( $_POST['language'] ) ) : '';
	$flag     = isset( $_POST['flag'] ) && is_string( $_POST['flag'] ) ? sanitize_key( wp_unslash( $_POST['flag'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	if ( '' === $text || '' === $language ) {
		wp_send_json( array( 'error' => __( 'A chat message and target language are required.', 'ppv-live-webcams' ) ) );
	}

	require_once __DIR__ . '/vendor/autoload.php';

	try {
		$translator  = new \DeepL\Translator( $key );
		$translation = $translator->translateText( $text, '' !== $source ? $source : null, $language );
	} catch ( \DeepL\DeepLException $error ) {
		wp_send_json( array( 'error' => __( 'Chat translation failed. Try again later.', 'ppv-live-webcams' ) ) );
	}

	wp_send_json(
		array(
			'translation'        => $translation->text,
			'detectedSourceLang' => $translation->detectedSourceLang,
			'language'           => $language,
			'flag'               => $flag,
		)
	);
} )();
