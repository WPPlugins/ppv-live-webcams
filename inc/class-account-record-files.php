<?php
namespace VideoWhisper\LiveWebcams;

defined( 'ABSPATH' ) || exit;

final class Account_Record_Files {
	private const EXTENSIONS = array( 'jpg', 'jpeg', 'png', 'gif', 'pdf' );

	private static function directory( \WP_User $user, array $options ): string {
		$root = realpath( $options['uploadsPath'] ?? '' );
		if ( empty( $options['uploadsPath'] ) || false === $root || ! is_dir( $root ) ) {
			return '';
		}
		$directory = trailingslashit( $root ) . 'user_' . $user->user_nicename . '_' . $user->ID;
		return is_link( $directory ) ? '' : $directory;
	}

	public static function existing( \WP_User $user, string $field, array $options ): string {
		$path = get_user_meta( $user->ID, 'vwf_' . $field, true );
		$directory = self::directory( $user, $options );
		if ( ! $directory || ! is_string( $path ) || '' === $path || str_contains( $path, "\0" ) || is_link( $path ) ) {
			return '';
		}
		$real = realpath( $path );
		$name = basename( $path );
		if ( false === $real || dirname( $real ) !== $directory || ! is_file( $real ) || $real !== $directory . '/' . $name ) {
			return '';
		}
		$prefix = preg_quote( $field, '/' );
		return preg_match( '/\A' . $prefix . '_(?:\d+|[a-f0-9-]{36})\.(?:jpg|jpeg|png|gif|pdf)\z/', $name ) ? $real : '';
	}

	public static function replace( \WP_User $user, string $field, array $file, array $options ): bool {
		$root = $options['uploadsPath'] ?? '';
		if ( ! is_string( $root ) || '' === $root || ! wp_mkdir_p( $root ) ) {
			return false;
		}
		$directory = self::directory( $user, $options );
		$name = is_string( $file['name'] ?? null ) ? $file['name'] : '';
		$extension = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! $directory || ! in_array( $extension, self::EXTENSIONS, true ) ||
			! is_string( $file['tmp_name'] ?? null ) || ! is_int( $file['size'] ?? null ) ||
			UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || $file['size'] > (int) ( $options['maxUpload'] ?? 6000 ) * 1000 ||
			! wp_mkdir_p( $directory ) || realpath( $directory ) !== $directory ) {
			return false;
		}

		$previous = self::existing( $user, $field, $options );
		$key = '_vwlw_record_file_' . $field;
		$owned = get_user_meta( $user->ID, $key, true );
		$basename = $field . '_' . wp_generate_uuid4();
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$use_directory = static function ( $upload ) use ( $directory ) {
			$upload['path'] = $directory;
			$upload['error'] = false;
			return $upload;
		};
		add_filter( 'upload_dir', $use_directory, PHP_INT_MAX );
		try {
			$upload = wp_handle_upload( $file, array(
				'test_form' => false,
				'mimes'     => array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'pdf' => 'application/pdf' ),
				'unique_filename_callback' => static fn( $dir, $name, $ext ) => $basename . $ext,
			) );
		} finally {
			remove_filter( 'upload_dir', $use_directory, PHP_INT_MAX );
		}
		$destination = $upload['file'] ?? '';
		if ( ! empty( $upload['error'] ) || ! $destination || dirname( $destination ) !== $directory ) {
			return false;
		}

		if ( ! update_user_meta( $user->ID, 'vwf_' . $field, wp_slash( $destination ) ) ) {
			wp_delete_file_from_directory( $destination, $directory );
			return false;
		}
		update_user_meta( $user->ID, $key, wp_slash( $destination ) );
		if ( ! empty( $options['recordClean'] ) && $previous && $owned === $previous && ! is_link( $previous ) ) {
			wp_delete_file_from_directory( $previous, $directory );
		}
		return true;
	}
}
