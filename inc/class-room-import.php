<?php
/** Admin-only import of Paid Videochat room posts. */
namespace VideoWhisper\LiveWebcams;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Room_Import {
	private const PAGE = 'vwppv-room-import';
	private const LIMIT = 8;
	private const PHOTO_LIMIT = 5 * MB_IN_BYTES;

	public static function menu() {
		add_submenu_page( 'live-webcams', __( 'Import Rooms', 'ppv-live-webcams' ), __( 'Import Rooms', 'ppv-live-webcams' ),
			'manage_options', self::PAGE, array( self::class, 'screen' ) );
	}

	public static function screen() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot import rooms.', 'ppv-live-webcams' ), '', array( 'response' => 403 ) );
		}
		$result = null;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Compare the request method without echoing it.
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			check_admin_referer( self::PAGE );
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Decode raw JSON and validate each field in import().
			$json = isset( $_POST['rooms'] ) && is_string( $_POST['rooms'] ) ? wp_unslash( $_POST['rooms'] ) : '';
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Compare exact checkbox value.
			$result = self::import( $json, '1' === ( $_POST['publish'] ?? '' ) ? 'publish' : 'draft' );
		}
		$example = wp_json_encode( array( 'rooms' => array( array(
			'title' => 'Sample Studio', 'slug' => 'sample-studio', 'owner_id' => get_current_user_id(),
			'recipe' => 'live_experts', 'brief' => 'Example consultation room',
			'photo_url' => 'https://example.com/room.jpg',
		) ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import Rooms', 'ppv-live-webcams' ); ?></h1>
			<p><?php esc_html_e( 'Paste JSON for up to eight rooms. Use the WordPress user ID of an existing performer. Recipes and photos are optional.', 'ppv-live-webcams' ); ?></p>
			<p><?php esc_html_e( 'Photos can use an existing Media Library URL or a direct public HTTPS image URL. Supported formats are JPEG, PNG and WebP, up to 5 MB.', 'ppv-live-webcams' ); ?></p>
			<p><?php esc_html_e( 'Use integer category IDs in category_ids, if needed. Import creates new rooms and skips existing titles or slugs.', 'ppv-live-webcams' ); ?></p>
			<?php if ( is_wp_error( $result ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $result->get_error_message() ); ?></p></div>
			<?php elseif ( is_array( $result ) ) : ?>
				<h2><?php esc_html_e( 'Import results', 'ppv-live-webcams' ); ?></h2>
				<ul>
				<?php foreach ( $result as $row ) : ?>
					<li><strong><?php echo esc_html( $row['title'] ); ?></strong> &mdash; <?php echo esc_html( $row['message'] ); ?>
					<?php if ( ! empty( $row['id'] ) && ( $edit = get_edit_post_link( $row['id'], 'raw' ) ) ) : ?>
						<a href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit room', 'ppv-live-webcams' ); ?></a>
					<?php endif; ?>
					</li>
				<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<form method="post">
				<?php wp_nonce_field( self::PAGE ); ?>
				<p><label for="vwppv-room-json"><?php esc_html_e( 'Room JSON', 'ppv-live-webcams' ); ?></label></p>
				<textarea class="large-text code" rows="12" id="vwppv-room-json" name="rooms" required placeholder="<?php echo esc_attr( $example ); ?>"></textarea>
				<p><label><input type="checkbox" name="publish" value="1"> <?php esc_html_e( 'Publish the new rooms immediately', 'ppv-live-webcams' ); ?></label></p>
				<?php submit_button( __( 'Import rooms', 'ppv-live-webcams' ) ); ?>
			</form>
		</div>
		<?php
	}

	/** Validate the entire input before importing. A failed room does not prevent other valid rooms from being created. */
	public static function import( $json, $status = 'draft' ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'room_import_forbidden', __( 'You cannot import rooms.', 'ppv-live-webcams' ) );
		}
		$options = \VWliveWebcams::getOptions();
		$post_type = get_post_type_object( $options['custom_post'] ?? 'webcam' );
		// Paid Videochat disables the standard Add New screen and creates rooms through its own workflows.
		if ( ! $post_type || ! current_user_can( $post_type->cap->edit_posts ) ||
			! in_array( $status, array( 'draft', 'publish' ), true ) ||
			( 'publish' === $status && ! current_user_can( $post_type->cap->publish_posts ) ) ) {
			return new \WP_Error( 'room_import_forbidden', __( 'You cannot create rooms with that status.', 'ppv-live-webcams' ) );
		}
		$data = is_string( $json ) && strlen( $json ) <= 32768 ? json_decode( $json, true, 8 ) : null;
		$rooms = $data['rooms'] ?? null;
		if ( ! is_array( $rooms ) || ! array_is_list( $rooms ) || ! $rooms || count( $rooms ) > self::LIMIT ) {
			return new \WP_Error( 'room_import_json', __( 'Enter a JSON object with a rooms array containing one to eight rooms.', 'ppv-live-webcams' ) );
		}
		$modes = (array) ( $options['groupModes'] ?? array() );
		$plan = array();
		foreach ( $rooms as $index => $room ) {
			$item = self::validate_room( $room, $post_type, $modes );
			if ( is_wp_error( $item ) ) {
				// translators: 1: Room number in the JSON array, 2: Validation message.
				return new \WP_Error( $item->get_error_code(), sprintf( __( 'Room %1$d: %2$s', 'ppv-live-webcams' ), $index + 1, $item->get_error_message() ) );
			}
			$plan[] = $item;
		}
		global $wpdb;
		$lock = 'vwppv_room_import_' . md5( $wpdb->posts );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return new \WP_Error( 'room_import_busy', __( 'Another room import is running. Try again when it finishes.', 'ppv-live-webcams' ) );
		}
		try {
			return array_map( static fn ( $item ) => self::create_room( $item, $post_type->name, $status ), $plan );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private static function validate_room( $room, $post_type, $modes ) {
		$fields = array( 'title', 'slug', 'brief', 'description', 'recipe', 'group_mode', 'photo_url' );
		if ( ! is_array( $room ) || array_diff( array_keys( $room ), array_merge( $fields, array( 'owner_id', 'category_ids' ) ) ) ) {
			return new \WP_Error( 'room_import_fields', __( 'Use only the supported room fields.', 'ppv-live-webcams' ) );
		}
		foreach ( $fields as $field ) {
			if ( array_key_exists( $field, $room ) && ! is_string( $room[ $field ] ) ) {
				return new \WP_Error( 'room_import_fields', __( 'Room text fields must be strings.', 'ppv-live-webcams' ) );
			}
		}
		$title = sanitize_text_field( $room['title'] ?? '' );
		$slug = sanitize_title( $room['slug'] ?? $title );
		$brief = sanitize_text_field( $room['brief'] ?? '' );
		$description = sanitize_textarea_field( $room['description'] ?? '' );
		if ( ! sanitize_file_name( $title ) || ! $slug || strlen( $title ) > 160 || strlen( $slug ) > 180 ||
			strlen( $brief ) > 500 || strlen( $description ) > 4000 ) {
			return new \WP_Error( 'room_import_title', __( 'Enter a room title and use shorter listing text.', 'ppv-live-webcams' ) );
		}
		$owner_id = $room['owner_id'] ?? 0;
		$owner = is_int( $owner_id ) && $owner_id > 0 ? get_userdata( $owner_id ) : false;
		if ( ! $owner || ( is_multisite() && ! is_user_member_of_blog( $owner_id ) ) || ! \VWliveWebcams::canUserBroadcast( $owner ) ||
			( get_current_user_id() !== $owner_id && ! current_user_can( $post_type->cap->edit_others_posts ) ) ) {
			return new \WP_Error( 'room_import_owner', __( 'Choose an existing performer you can assign as the room owner.', 'ppv-live-webcams' ) );
		}
		$recipe = $room['recipe'] ?? '';
		$mode = $room['group_mode'] ?? '';
		$recipe_modes = array( 'generic_videochat' => '', 'single_creator' => '', 'adult_marketplace' => '',
			'psychic_readings' => Site_Setup::directory_mode( 'advisors' ), 'live_experts' => Site_Setup::directory_mode( 'experts' ) );
		if ( ( '' !== $recipe && ! isset( $recipe_modes[ $recipe ] ) ) ||
			( '' !== $mode && ! isset( $modes[ $mode ] ) && ! in_array( $mode, $recipe_modes, true ) ) ||
			( ! empty( $recipe_modes[ $recipe ] ) && $mode && $mode !== $recipe_modes[ $recipe ] ) ) {
			return new \WP_Error( 'room_import_mode', __( 'Choose a supported recipe and a compatible room mode.', 'ppv-live-webcams' ) );
		}
		$mode = $mode ?: ( $recipe_modes[ $recipe ] ?? '' );
		$categories = $room['category_ids'] ?? array();
		if ( ! is_array( $categories ) || ! array_is_list( $categories ) || count( $categories ) > 10 ) {
			return new \WP_Error( 'room_import_categories', __( 'Choose up to ten existing category IDs.', 'ppv-live-webcams' ) );
		}
		$taxonomy = $categories ? get_taxonomy( 'category' ) : null;
		if ( $categories && ( ! $taxonomy || ! current_user_can( $taxonomy->cap->assign_terms ) ) ) {
			return new \WP_Error( 'room_import_categories', __( 'Choose up to ten existing category IDs.', 'ppv-live-webcams' ) );
		}
		foreach ( $categories as $term ) {
			if ( ! is_int( $term ) || $term < 1 || ! is_object_in_taxonomy( $post_type->name, 'category' ) || ! term_exists( $term, 'category' ) ) {
				return new \WP_Error( 'room_import_categories', __( 'Choose up to ten existing category IDs.', 'ppv-live-webcams' ) );
			}
		}
		$photo = $room['photo_url'] ?? '';
		if ( $photo ) {
			$parts = wp_parse_url( $photo );
			if ( ! current_user_can( 'upload_files' ) || strlen( $photo ) > 2048 || ! is_array( $parts ) ||
				'https' !== strtolower( $parts['scheme'] ?? '' ) || empty( $parts['host'] ) ||
				isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) ||
				443 !== (int) ( $parts['port'] ?? 443 ) || ! filter_var( $photo, FILTER_VALIDATE_URL ) ) {
				return new \WP_Error( 'room_import_photo', __( 'Use a direct public HTTPS image URL.', 'ppv-live-webcams' ) );
			}
		}
		return compact( 'title', 'slug', 'owner_id', 'brief', 'description', 'mode', 'categories', 'photo' );
	}

	private static function create_room( $room, $post_type, $status ) {
		global $wpdb;
		$result = array( 'title' => $room['title'], 'id' => 0 );
		$existing = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type=%s AND (post_name=%s OR post_title=%s) LIMIT 1",
			$post_type, $room['slug'], $room['title'] ) );
		if ( $existing ) {
			return $result + array( 'state' => 'skipped', 'message' => __( 'Skipped an existing room with this title or slug.', 'ppv-live-webcams' ) );
		}
		if ( 'publish' === $status && wp_unique_post_slug( $room['slug'], 0, 'publish', $post_type, 0 ) !== $room['slug'] ) {
			return $result + array( 'state' => 'error', 'message' => __( 'WordPress could not save the requested room slug or status.', 'ppv-live-webcams' ) );
		}
		$meta = array( 'edate' => 0, 'vw_featured' => 0 ) + array_filter( array(
			'groupMode' => $room['mode'], 'vw_roomBrief' => $room['brief'],
		), 'strlen' );
		$id = wp_insert_post( wp_slash( array(
			'post_type' => $post_type, 'post_name' => $room['slug'], 'post_title' => $room['title'],
			'post_status' => 'draft', 'post_author' => $room['owner_id'], 'meta_input' => $meta,
			'post_content' => strtr( esc_html( $room['description'] ), array( '[' => '&#91;', ']' => '&#93;' ) ),
			'comment_status' => 'closed', 'ping_status' => 'closed',
		) ), true );
		if ( ! $id || is_wp_error( $id ) ) {
			return $result + array( 'state' => 'error', 'message' => __( 'WordPress could not create the room.', 'ppv-live-webcams' ) );
		}
		$new_attachment = 0;
		$complete = false;
		try {
			if ( $room['categories'] && is_wp_error( wp_set_post_categories( $id, $room['categories'] ) ) ) {
				return $result + array( 'state' => 'error', 'message' => __( 'WordPress could not save the room categories.', 'ppv-live-webcams' ) );
			}
			if ( $room['photo'] ) {
				$photo = self::photo( $room['photo'], $room['slug'], $id, $new_attachment );
				if ( is_wp_error( $photo ) || ! set_post_thumbnail( $id, $photo ) ) {
					return $result + array( 'state' => 'error', 'message' => is_wp_error( $photo ) ? $photo->get_error_message() : __( 'WordPress could not attach the room photo.', 'ppv-live-webcams' ) );
				}
				update_post_meta( $id, 'hasPicture', 1 );
			}
			if ( get_post_field( 'post_name', $id ) !== $room['slug'] ||
				( 'publish' === $status && ( ! wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) ) ||
					'publish' !== get_post_status( $id ) || get_post_field( 'post_name', $id ) !== $room['slug'] ) ) ) {
				return $result + array( 'state' => 'error', 'message' => __( 'WordPress could not save the requested room slug or status.', 'ppv-live-webcams' ) );
			}
			$complete = true;
			return array( 'title' => $room['title'], 'id' => $id, 'state' => 'created', 'message' => __( 'Room imported.', 'ppv-live-webcams' ) );
		} finally {
			if ( ! $complete ) {
				wp_delete_post( $id, true );
				if ( $new_attachment ) {
					wp_delete_attachment( $new_attachment, true );
				}
			}
		}
	}

	private static function photo( $url, $slug, $room_id, &$new_attachment ) {
		$local = strcasecmp( (string) wp_parse_url( $url, PHP_URL_HOST ), (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) === 0;
		$attachment = $local ? attachment_url_to_postid( $url ) : 0;
		if ( $attachment && wp_attachment_is_image( $attachment ) && current_user_can( 'read_post', $attachment ) ) {
			return $attachment;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$failure = new \WP_Error( 'room_import_download', __( 'The photo could not be imported. Use a valid JPEG, PNG or WebP under 5 MB and up to 4096 pixels per side.', 'ppv-live-webcams' ) );
		$temp = wp_tempnam( $slug );
		if ( ! $temp ) {
			return $failure;
		}
		try {
			$response = wp_safe_remote_get( $url, array( 'timeout' => 4, 'redirection' => 0, 'stream' => true,
				'filename' => $temp, 'limit_response_size' => self::PHOTO_LIMIT + 1 ) );
			if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) || filesize( $temp ) > self::PHOTO_LIMIT ) {
				return $failure;
			}
			$size = wp_getimagesize( $temp );
			$suffixes = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp' );
			$ext = $suffixes[ $size['mime'] ?? '' ] ?? '';
			if ( ! $ext || $size[0] < 1 || $size[1] < 1 || max( $size[0], $size[1] ) > 4096 ) {
				return $failure;
			}
			$attachment = media_handle_sideload( array( 'name' => $slug . '.' . $ext, 'tmp_name' => $temp ), $room_id );
			if ( is_wp_error( $attachment ) ) {
				return $failure;
			}
			$new_attachment = $attachment;
			return $attachment;
		} finally {
			if ( file_exists( $temp ) ) {
				wp_delete_file( $temp );
			}
		}
	}
}
