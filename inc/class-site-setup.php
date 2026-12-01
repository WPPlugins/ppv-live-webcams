<?php
namespace VideoWhisper\LiveWebcams;

defined( 'ABSPATH' ) || exit;

final class Site_Setup {

	const OPTION = 'vw_ppv_site_setup_v1';
	const PAGE = 'live-webcams-site-setup';
	const TAB = 'site-setup';
	const ADVISOR_MODE = 'vw-ppv-psychic-readings';
	const EXPERT_MODE = 'vw-ppv-live-experts';
	const DRAFT_META = '_vw_ppv_site_recipe';
	const BOOKING_PAGE = '_vw_ppv_expert_booking_page';
	const INSTANT = '_vw_ppv_expert_instant';

	public static function menu() {
		add_submenu_page( '', __( 'Paid Videochat Site Setup', 'ppv-live-webcams' ), __( 'Site Setup', 'ppv-live-webcams' ), 'manage_options', self::PAGE, array( __CLASS__, 'screen' ) );
	}

	public static function active_consultation_mode() {
		return self::mode_for_recipe( self::state()['recipe'] ?? '' );
	}

	public static function directory_mode( $directory ) {
		return is_string( $directory ) ? ( array( 'advisors' => self::ADVISOR_MODE, 'experts' => self::EXPERT_MODE )[ $directory ] ?? '' ) : '';
	}

	public static function directory_variant( $directory, $id ) {
		if ( is_string( $directory ) && in_array( $directory, array( 'rooms', 'advisors', 'experts' ), true ) ) {
			return $directory;
		}
		return '' === $directory && 'ppvGenericDirectory' === $id ? 'rooms' : '';
	}

	public static function enqueue_ui() {
		$plugin = dirname( __DIR__ ) . '/ppv-live-webcams.php';
		wp_enqueue_style( 'ppv-recipe-ui', plugins_url( 'scripts/recipe-ui.css', $plugin ), array(), (string) filemtime( dirname( __DIR__ ) . '/scripts/recipe-ui.css' ) );
	}

	public static function admin_ui() {
		if ( in_array( $_GET['page'] ?? '', array( self::PAGE, 'live-webcams' ), true ) ) {
			self::enqueue_ui();
		}
	}

	public static function listings_panel() {
		$state = self::state();
		$profiles = self::directory_profiles();
		?>
		<section class="vwppv-listings-panel" aria-labelledby="vwppv-listings-heading">
			<h3 id="vwppv-listings-heading"><?php esc_html_e( 'Recipe directories', 'ppv-live-webcams' ); ?></h3>
			<p><?php esc_html_e( 'Copy a recipe shortcode or create its page in Site Setup. Single-Creator Live Site shows the selected room and its schedule.', 'ppv-live-webcams' ); ?></p>
			<div class="vwppv-recipe-options">
				<?php foreach ( $profiles as $key => $profile ) : ?>
					<div class="vwppv-listing-profile">
						<h4><?php echo esc_html( $profile['label'] ); ?></h4>
						<p><?php echo esc_html( $profile['listing'] ); ?></p>
						<label>
							<span class="screen-reader-text"><?php
							/* translators: %s: site recipe name. */
							echo esc_html( sprintf( __( '%s shortcode', 'ppv-live-webcams' ), $profile['label'] ) );
							?></span>
							<textarea class="large-text code" rows="3" readonly><?php echo esc_textarea( $profile['shortcode'] ); ?></textarea>
						</label>
						<?php $page_id = absint( $state['drafts'][ $key ] ?? 0 ); ?>
						<?php if ( $page_id && $key === get_post_meta( $page_id, self::DRAFT_META, true ) && current_user_can( 'edit_post', $page_id ) && ( $edit = get_edit_post_link( $page_id, 'raw' ) ) ) : ?>
							<a class="button" href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( Creator_Live::RECIPE === $key ? __( 'Edit creator landing page', 'ppv-live-webcams' ) : __( 'Edit directory', 'ppv-live-webcams' ) ); ?></a>
						<?php else : ?>
							<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'live-webcams', 'tab' => self::TAB, 'recipe' => $key ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Open in Site Setup', 'ppv-live-webcams' ); ?></a>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
	}

	public static function directory_profiles() {
		$recipes = self::recipes();
		unset( $recipes['none'] );
		return $recipes;
	}

	private static function mode_for_recipe( $recipe ) {
		return is_string( $recipe ) ? ( array( 'psychic_readings' => self::ADVISOR_MODE, 'live_experts' => self::EXPERT_MODE )[ $recipe ] ?? '' ) : '';
	}

	public static function booking_page( $id ) {
		$page = $id ? get_post( $id ) : null;
		return $page && 'page' === $page->post_type && 'publish' === $page->post_status && ! $page->post_password ? $page : null;
	}

	public static function expert_box( $type, $post ) {
		if ( self::allowed() && $type === ( get_option( 'VWliveWebcamsOptions' )['custom_post'] ?? 'webcam' ) && ( self::EXPERT_MODE === self::active_consultation_mode() || Advisor_Requests::is_expert( $post->ID ) ) ) {
			add_meta_box( 'vwppv_live_expert', __( 'Live Experts', 'ppv-live-webcams' ), array( self::class, 'expert_fields' ), $type, 'side' );
		}
	}

	public static function expert_fields( $post ) {
		$bookings = Expert_Booking::owner_url( $post->ID );
		if ( $bookings ) {
			printf( '<p><a class="button" href="%s">%s</a></p>', esc_url( $bookings ), esc_html__( 'Manage scheduled bookings', 'ppv-live-webcams' ) );
		}
		wp_nonce_field( 'vwppv_expert_' . $post->ID, 'vwppv_expert_nonce', false );
		?>
		<p><label for="vwppv_expert_booking_page"><?php esc_html_e( 'Public booking page', 'ppv-live-webcams' ); ?></label></p>
		<?php wp_dropdown_pages( array( 'name' => 'vwppv_expert_booking_page', 'selected' => absint( get_post_meta( $post->ID, self::BOOKING_PAGE, true ) ), 'show_option_none' => esc_html__( 'Select a booking page', 'ppv-live-webcams' ) ) ); ?>
		<p><?php esc_html_e( 'Choose the published page where clients can book this expert.', 'ppv-live-webcams' ); ?></p>
		<label><input type="checkbox" name="vwppv_expert_instant" value="1" <?php checked( '1', get_post_meta( $post->ID, self::INSTANT, true ) ); ?>> <?php esc_html_e( 'Offer instant consultations while online.', 'ppv-live-webcams' ); ?></label>
		<?php
	}

	public static function save_expert( $id, $post ) {
		$nonce = isset( $_POST['vwppv_expert_nonce'] ) && is_string( $_POST['vwppv_expert_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['vwppv_expert_nonce'] ) ) : '';
		if ( ! $nonce || ! self::allowed() || ! current_user_can( 'edit_post', $id ) || wp_is_post_autosave( $id ) || wp_is_post_revision( $id ) || $post->post_type !== ( get_option( 'VWliveWebcamsOptions' )['custom_post'] ?? 'webcam' ) || ! wp_verify_nonce( $nonce, 'vwppv_expert_' . $id ) ) {
			return;
		}
		$page_id = isset( $_POST['vwppv_expert_booking_page'] ) && is_string( $_POST['vwppv_expert_booking_page'] ) && ctype_digit( $_POST['vwppv_expert_booking_page'] ) ? (int) $_POST['vwppv_expert_booking_page'] : null;
		$page = self::booking_page( $page_id );
		if ( $page ) {
			update_post_meta( $id, self::BOOKING_PAGE, $page->ID );
		} elseif ( 0 === $page_id ) {
			delete_post_meta( $id, self::BOOKING_PAGE );
		}
		update_post_meta( $id, self::INSTANT, isset( $_POST['vwppv_expert_instant'] ) && '1' === $_POST['vwppv_expert_instant'] ? '1' : '0' );
	}

	private static function recipes() {
		return array(
			'generic_videochat' => array(
				'label' => __( 'Generic Videochat', 'ppv-live-webcams' ),
				'description' => __( 'Use a room directory with category and live status filters. Use your existing Chat Modes for broadcasting and private calls.', 'ppv-live-webcams' ),
				'listing' => __( 'Room grid with category, live status and name filters. Uses your active room skin.', 'ppv-live-webcams' ),
				'title' => __( 'Live Videochat Rooms', 'ppv-live-webcams' ),
				'intro' => __( 'Browse rooms and check who is live.', 'ppv-live-webcams' ),
				'shortcode' => '[videowhisper_webcams id="ppvGenericDirectory" directory="rooms" layout="grid" select_category="1" select_status="1" persistent_off="1"]',
			),
			'psychic_readings' => array(
				'label' => __( 'Psychic Readings', 'ppv-live-webcams' ),
				'description' => __( 'List advisors by specialty and availability. Add an advisor room mode with a text waiting area and private voice or text, using the channels enabled on your site.', 'ppv-live-webcams' ),
				'listing' => __( 'Advisor cards with specialty filters, availability and rates for Talk Now and Chat Now.', 'ppv-live-webcams' ),
				'title' => __( 'Psychic Advisors', 'ppv-live-webcams' ),
				'intro' => __( 'Find an advisor by specialty and check their availability.', 'ppv-live-webcams' ),
				'shortcode' => '[videowhisper_webcams id="ppvAdvisorDirectory" directory="advisors" layout="list" menu="0" select_category="1" select_status="1" select_tags="0" select_filters="0" persistent_off="1"]',
			),
			'live_experts' => array(
				'label' => __( 'Live Experts', 'ppv-live-webcams' ),
				'description' => __( 'List experts by area of expertise. Add a booking page to each expert’s room and offer instant voice or text consultations where enabled.', 'ppv-live-webcams' ),
				'listing' => __( 'Expert cards with an expertise filter, a primary booking action and optional instant consultations.', 'ppv-live-webcams' ),
				'title' => __( 'Live Experts', 'ppv-live-webcams' ),
				'intro' => __( 'Browse areas of expertise and choose an expert to book a session.', 'ppv-live-webcams' ),
				'shortcode' => '[videowhisper_webcams id="ppvExpertDirectory" directory="experts" layout="list" menu="0" select_category="1" select_status="1" select_tags="0" select_filters="0" persistent_off="1"]',
			),
			Adult_Marketplace::RECIPE => array(
				'label' => __( 'Adult Cam Marketplace', 'ppv-live-webcams' ),
				'description' => __( 'Prepare a protected directory and operations dashboard for age assurance, room consent, moderation and payout review.', 'ppv-live-webcams' ),
				'listing' => __( 'Gated directory. Rooms require separately configured age assurance and a qualified managed media integration.', 'ppv-live-webcams' ),
				'title' => __( 'Adult Marketplace Directory', 'ppv-live-webcams' ),
				'intro' => __( 'Verified adults can browse available rooms.', 'ppv-live-webcams' ),
				'shortcode' => '[videowhisper_adult_marketplace]',
			),
			Creator_Live::RECIPE => array(
				'label' => __( 'Single-Creator Live Site', 'ppv-live-webcams' ),
				'description' => __( 'Feature one public room on a branded landing page with live status, a weekly schedule and a follow action for offline visitors.', 'ppv-live-webcams' ),
				'listing' => __( 'One creator landing page with room status, weekly start times and an optional account follow.', 'ppv-live-webcams' ),
				'shortcode' => '[videowhisper_creator_live]',
			),
			'none' => array(
				'label' => __( 'No active recipe', 'ppv-live-webcams' ),
				'description' => __( 'Remove the recipe selection from Site Setup and Go Live. Keep previously created pages, specialties and room settings.', 'ppv-live-webcams' ),
			),
		);
	}

	private static function specialties() {
		return array(
			'tarot' => __( 'Tarot', 'ppv-live-webcams' ),
			'astrology' => __( 'Astrology', 'ppv-live-webcams' ),
			'numerology' => __( 'Numerology', 'ppv-live-webcams' ),
			'mediumship' => __( 'Mediumship', 'ppv-live-webcams' ),
		);
	}

	private static function state() {
		$state = get_option( self::OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	private static function allowed() {
		return current_user_can( 'manage_options' ) && ( ! is_multisite() || is_user_member_of_blog( get_current_user_id() ) );
	}

	private static function draft_slug( $recipe ) {
		return Creator_Live::RECIPE === $recipe ? 'ppv-single-creator-live' : 'ppv-' . str_replace( '_', '-', $recipe ) . '-directory';
	}

	private static function draft( $recipe, $state ) {
		$id = absint( $state['drafts'][ $recipe ] ?? 0 );
		$slug = self::draft_slug( $recipe );
		$pages = $id ? array( get_post( $id ) ) : get_posts( array(
			'post_type' => 'page',
			'post_status' => array_values( get_post_stati() ),
			'name' => $slug,
			'posts_per_page' => 2,
		) );
		if ( ! $pages ) {
			return null;
		}
		$page = reset( $pages );
		if ( 1 !== count( $pages ) || ! $page instanceof \WP_Post || 'page' !== $page->post_type || 'trash' === $page->post_status || ! current_user_can( 'edit_post', $page->ID ) || $recipe !== get_post_meta( $page->ID, self::DRAFT_META, true ) ) {
			if ( Creator_Live::RECIPE === $recipe ) {
				return new \WP_Error( 'ppv_recipe_page_conflict', __( 'The creator landing page is missing, in the trash, or uses the same slug. Review Pages or apply without a landing draft.', 'ppv-live-webcams' ) );
			}
			return new \WP_Error( 'ppv_recipe_page_conflict', __( 'A directory page is missing, in the trash, or uses the same slug. Review Pages or apply the recipe without a directory draft.', 'ppv-live-webcams' ) );
		}
		return $page;
	}

	private static function plan( $selection, $state ) {
		$recipe = $selection['recipe'];
		$mode = self::mode_for_recipe( $recipe );
		$creator = null;
		if ( Creator_Live::RECIPE === $recipe ) {
			$room = ! empty( $selection['creator']['room'] ) ? get_post( $selection['creator']['room'] ) : null;
			if ( ! Creator_Live::eligible( $room, Creator_Live::options() ) || ! current_user_can( 'edit_post', $room->ID ) ) {
				return new \WP_Error( 'ppv_creator_room', __( 'Select a published public room with one approved creator.', 'ppv-live-webcams' ) );
			}
			if ( empty( $selection['creator']['schedule'] ) ) {
				return new \WP_Error( 'ppv_creator_schedule', __( 'Enter at least one valid weekly start time.', 'ppv-live-webcams' ) );
			}
			$creator = array( 'room' => $room->ID, 'owner' => (int) $room->post_author, 'name' => Creator_Live::name( $room ), 'timezone' => wp_timezone_string() );
		}
		if ( $mode ) {
			$options = \VWliveWebcams::prepare_configured_options( get_option( 'VWliveWebcamsOptions' ) );
			if ( array_key_exists( $mode, $options['groupModes'] ) ) {
				return new \WP_Error( 'ppv_recipe_mode_conflict', __( 'A custom Chat Mode already uses this recipe key. Review Chat Modes before applying the recipe.', 'ppv-live-webcams' ) );
			}
		}
		$page = null;
		if ( $selection['draft'] ) {
			$page_type = get_post_type_object( 'page' );
			if ( ! $page_type || ! current_user_can( $page_type->cap->create_posts ) ) {
				return self::denied();
			}
			$page = self::draft( $recipe, $state );
			if ( is_wp_error( $page ) ) {
				return $page;
			}
		}
		$terms = array();
		if ( $selection['specialties'] ) {
			$taxonomy = get_taxonomy( 'category' );
			if ( ! $taxonomy || ! current_user_can( $taxonomy->cap->manage_terms ) ) {
				return self::denied();
			}
			foreach ( self::specialties() as $slug => $name ) {
				$term = get_term_by( 'slug', $slug, 'category' );
				$terms[ $slug ] = array( 'id' => $term ? $term->term_id : 0, 'name' => $term ? $term->name : $name );
			}
		}
		return array(
			'page' => $page,
			'terms' => $terms,
			'creator' => $creator,
			'revision' => hash( 'sha256', wp_json_encode( array( $state, $page ? array( $page->ID, $page->post_status, $page->post_title, $page->post_content ) : null, $terms, self::recipes()[ $recipe ], $creator ) ) ),
		);
	}

	private static function denied() {
		return new \WP_Error( 'ppv_recipe_denied', __( 'You do not have permission to apply this setup.', 'ppv-live-webcams' ) );
	}

	private static function stale() {
		return new \WP_Error( 'ppv_recipe_stale', __( 'This review has expired or the setup has changed. Preview the recipe again.', 'ppv-live-webcams' ) );
	}

	private static function incomplete() {
		return new \WP_Error( 'ppv_recipe_incomplete', __( 'Site Setup did not finish. Review the saved drafts or specialties, then preview again to resume.', 'ppv-live-webcams' ) );
	}

	private static function signature( $selection, $revision, $expires ) {
		return hash_hmac( 'sha256', wp_json_encode( array( get_current_blog_id(), get_current_user_id(), $selection, $revision, $expires ) ), wp_salt( 'nonce' ) );
	}

	private static function process( $fields ) {
		if ( ! self::allowed() || ! is_string( $fields['_wpnonce'] ?? null ) || ! wp_verify_nonce( $fields['_wpnonce'], self::PAGE ) ) {
			return self::denied();
		}
		$action = $fields['setup_action'] ?? '';
		$recipe = $fields['recipe'] ?? '';
		$draft = $fields['draft'] ?? '0';
		$specialties = $fields['specialties'] ?? '0';
		if ( ! is_string( $recipe ) || ! isset( self::recipes()[ $recipe ] ) || ! in_array( $draft, array( '0', '1' ), true ) || ! in_array( $specialties, array( '0', '1' ), true ) ) {
			return self::stale();
		}
		$selection = array( 'recipe' => $recipe, 'draft' => 'none' !== $recipe && '1' === $draft, 'specialties' => 'psychic_readings' === $recipe && '1' === $specialties );
		if ( Creator_Live::RECIPE === $recipe ) {
			$room = $fields['creator_room'] ?? '';
			$selection['creator'] = array(
				'room' => is_string( $room ) && ctype_digit( $room ) ? absint( $room ) : 0,
				'schedule' => Creator_Live::schedule( $fields['creator_schedule'] ?? null ),
			);
		}
		if ( 'preview' === $action ) {
			$plan = self::plan( $selection, self::state() );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			$expires = time() + 15 * MINUTE_IN_SECONDS;
			return array( 'selection' => $selection, 'plan' => $plan, 'expires' => $expires );
		}
		$revision = $fields['revision'] ?? '';
		$expires = $fields['expires'] ?? '';
		$signature = $fields['signature'] ?? '';
		if ( 'apply' !== $action || ! is_string( $expires ) || ! ctype_digit( $expires ) || (int) $expires < time() || ! is_string( $revision ) || ! is_string( $signature ) || ! hash_equals( self::signature( $selection, $revision, (int) $expires ), $signature ) ) {
			return self::stale();
		}
		return self::apply( $selection, $revision );
	}

	private static function apply( $selection, $revision ) {
		global $wpdb;
		$lock = 'ppv-recipe-' . substr( hash( 'sha256', DB_NAME . ':' . $wpdb->options ), 0, 40 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return new \WP_Error( 'ppv_recipe_busy', __( 'Another Site Setup is in progress. Preview again when it finishes.', 'ppv-live-webcams' ) );
		}
		try {
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			$state = self::state();
			$plan = self::plan( $selection, $state );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			if ( $revision !== $plan['revision'] ) {
				return self::stale();
			}
			$recipe = $selection['recipe'];
			$creator = $plan['creator'];
			if ( $creator ) {
				$state['creator'] = array(
					'room' => $creator['room'],
					'owner' => $creator['owner'],
					'schedule' => $selection['creator']['schedule'],
				);
			}
			foreach ( $plan['terms'] as $slug => $term ) {
				if ( $term['id'] ) {
					continue;
				}
				$result = wp_insert_term( $term['name'], 'category', array( 'slug' => $slug ) );
				if ( is_wp_error( $result ) && ! get_term_by( 'slug', $slug, 'category' ) ) {
					return self::incomplete();
				}
			}
			if ( $selection['draft'] ) {
				$page = $plan['page'];
				$details = self::recipes()[ $recipe ];
				/* translators: %s: creator's public room name. */
				$title = $creator ? sprintf( __( '%s Live', 'ppv-live-webcams' ), $creator['name'] ) : $details['title'];
				$content = $creator ? $details['shortcode'] : '<p>' . esc_html( $details['intro'] ) . "</p>\n\n" . $details['shortcode'];
				$id = $page ? $page->ID : wp_insert_post( wp_slash( array(
					'post_type' => 'page',
					'post_status' => 'draft',
					'post_author' => get_current_user_id(),
					'post_name' => self::draft_slug( $recipe ),
					'post_title' => wp_strip_all_tags( $title ),
					'post_content' => $content,
					'meta_input' => array( self::DRAFT_META => $recipe ),
				) ), true );
				if ( is_wp_error( $id ) || ! $id || $recipe !== get_post_meta( $id, self::DRAFT_META, true ) ) {
					return self::incomplete();
				}
				$state['drafts'][ $recipe ] = $id;
			}
			$state['version'] = 1;
			$state['recipe'] = $recipe;
			update_option( self::OPTION, $state, false );
			return self::state() === $state ? array( 'saved' => true ) : self::incomplete();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	public static function screen( $embedded = false ) {
		if ( ! self::allowed() ) {
			wp_die( esc_html( self::denied()->get_error_message() ), '', array( 'response' => 403 ) );
		}
		$result = isset( $_POST['setup_action'] ) ? self::process( wp_unslash( $_POST ) ) : array();
		$data = is_array( $result ) ? $result : array();
		$state = self::state();
		$recipes = self::recipes();
		$current = $state['recipe'] ?? 'none';
		$requested = isset( $_GET['recipe'] ) && is_string( $_GET['recipe'] ) ? sanitize_key( wp_unslash( $_GET['recipe'] ) ) : '';
		$default = 'none' === $current ? 'generic_videochat' : $current;
		$selection = $data['selection']['recipe'] ?? ( isset( $recipes[ $requested ]['shortcode'] ) ? $requested : $default );
		?>
		<div class="<?php echo $embedded ? 'vwppv-setup' : 'wrap vwppv-setup'; ?>">
			<?php if ( $embedded ) : ?>
				<h2><?php esc_html_e( 'Site Setup', 'ppv-live-webcams' ); ?></h2>
			<?php else : ?>
				<h1><?php esc_html_e( 'Paid Videochat Site Setup', 'ppv-live-webcams' ); ?></h1>
			<?php endif; ?>
			<p><?php esc_html_e( 'Choose a recipe and review its page and room settings before applying it.', 'ppv-live-webcams' ); ?></p>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=live-webcams&tab=setup' ) ); ?>"><?php esc_html_e( 'Open the setup checklist', 'ppv-live-webcams' ); ?></a></p>
			<p><?php
			/* translators: %s: active site recipe name. */
			echo esc_html( sprintf( __( 'Active recipe: %s', 'ppv-live-webcams' ), $recipes[ $current ]['label'] ?? $recipes['none']['label'] ) );
			?></p>
			<?php if ( is_wp_error( $result ) ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( $result->get_error_message() ); ?></p></div>
			<?php elseif ( ! empty( $result['saved'] ) ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Site setup saved.', 'ppv-live-webcams' ); ?></p></div>
				<?php self::next_steps( $current, $state ); ?>
			<?php elseif ( isset( $result['plan'] ) ) : ?>
				<?php self::review( $result, $recipes[ $selection ] ); ?>
			<?php endif; ?>
			<form method="post" id="vwppv-recipe-form">
				<?php wp_nonce_field( self::PAGE ); ?>
				<fieldset>
					<legend><strong><?php esc_html_e( 'Site recipe', 'ppv-live-webcams' ); ?></strong></legend>
					<div class="vwppv-recipe-options">
					<?php foreach ( $recipes as $key => $recipe ) : ?>
						<?php if ( 'none' === $key && 'none' === $current ) { continue; } ?>
						<label class="vwppv-recipe-choice"><input type="radio" name="recipe" value="<?php echo esc_attr( $key ); ?>" <?php checked( $selection, $key ); ?>> <span><strong><?php echo esc_html( $recipe['label'] ); ?></strong><?php echo esc_html( $recipe['description'] ); ?></span></label>
					<?php endforeach; ?>
					</div>
				</fieldset>
				<p id="vwppv-draft-choice"><label><input type="checkbox" name="draft" value="1" <?php checked( ! empty( $data['selection']['draft'] ) ); ?>> <?php esc_html_e( 'Create a directory page as a draft.', 'ppv-live-webcams' ); ?></label></p>
				<?php self::creator_fields( $data['selection']['creator'] ?? $state['creator'] ?? array(), ! empty( $data['selection']['draft'] ) ); ?>
				<p id="vwppv-specialties-choice"><label><input type="checkbox" name="specialties" value="1" <?php checked( ! empty( $data['selection']['specialties'] ) ); ?>> <?php esc_html_e( 'Add starter specialties for Psychic Readings.', 'ppv-live-webcams' ); ?></label></p>
				<input type="hidden" name="setup_action" value="preview">
				<?php submit_button( __( 'Preview setup', 'ppv-live-webcams' ) ); ?>
			</form>
			<?php foreach ( $state['drafts'] ?? array() as $id ) : ?>
				<?php if ( $link = get_edit_post_link( $id, 'raw' ) ) : ?>
					<p><a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( get_the_title( $id ) ); ?></a></p>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
		<?php
		wp_print_inline_script_tag( <<<'JS'
(() => {
	const form = document.getElementById('vwppv-recipe-form');
	function showOptions() {
		const recipe = form.querySelector('input[name="recipe"]:checked')?.value;
		for (const [id, enabled] of [['vwppv-draft-choice', recipe !== 'none' && recipe !== 'single_creator'], ['vwppv-specialties-choice', recipe === 'psychic_readings'], ['vwppv-creator-choice', recipe === 'single_creator']]) {
			const choice = document.getElementById(id);
			choice.hidden = !enabled;
			choice.querySelectorAll('input, select').forEach(field => { field.disabled = !enabled; });
		}
	}
	form.addEventListener('change', showOptions);
	showOptions();
})();
JS
		);
	}

	private static function creator_fields( $config, $draft ) {
		$options = Creator_Live::options();
		$rooms = get_posts( array(
			'post_type' => $options['custom_post'],
			'post_status' => 'publish',
			'posts_per_page' => -1,
			'orderby' => 'title',
			'order' => 'ASC',
			'update_post_term_cache' => false,
		) );
		?>
		<fieldset id="vwppv-creator-choice">
			<legend><strong><?php esc_html_e( 'Creator room and schedule', 'ppv-live-webcams' ); ?></strong></legend>
			<p><label for="vwppv-creator-room"><?php esc_html_e( 'Public creator room', 'ppv-live-webcams' ); ?></label></p>
			<select id="vwppv-creator-room" name="creator_room">
				<option value=""><?php esc_html_e( 'Choose a room', 'ppv-live-webcams' ); ?></option>
				<?php foreach ( $rooms as $room ) : ?>
					<?php if ( Creator_Live::eligible( $room, $options ) && current_user_can( 'edit_post', $room->ID ) ) : ?>
						<option value="<?php echo esc_attr( $room->ID ); ?>" <?php selected( $config['room'] ?? 0, $room->ID ); ?>><?php echo esc_html( get_the_title( $room ) ); ?></option>
					<?php endif; ?>
				<?php endforeach; ?>
			</select>
			<p><a href="<?php echo esc_url( add_query_arg( 'post_type', $options['custom_post'], admin_url( 'edit.php' ) ) ); ?>"><?php esc_html_e( 'Manage rooms', 'ppv-live-webcams' ); ?></a></p>
			<p><?php
			/* translators: %s: WordPress site time zone. */
			echo esc_html( sprintf( __( 'Enter weekly start times in %s. Leave days without broadcasts blank.', 'ppv-live-webcams' ), wp_timezone_string() ) );
			?></p>
			<div class="vwppv-creator-schedule-fields">
				<?php foreach ( Creator_Live::days() as $day => $label ) : ?>
					<label><?php echo esc_html( $label ); ?>
						<input type="time" name="creator_schedule[<?php echo esc_attr( $day ); ?>]" value="<?php echo esc_attr( $config['schedule'][ $day ] ?? '' ); ?>">
					</label>
				<?php endforeach; ?>
			</div>
			<p><label><input type="checkbox" name="draft" value="1" <?php checked( $draft ); ?>> <?php esc_html_e( 'Create a creator landing page as a draft.', 'ppv-live-webcams' ); ?></label></p>
		</fieldset>
		<?php
	}

	private static function next_steps( $recipe, $state ) {
		if ( 'none' === $recipe ) {
			return;
		}
		$page_id = absint( $state['drafts'][ $recipe ] ?? 0 );
		$page = $page_id ? get_post( $page_id ) : null;
		$options = \VWliveWebcams::prepare_configured_options( get_option( 'VWliveWebcamsOptions' ) );
		$links = array();
		if ( $page && $recipe === get_post_meta( $page_id, self::DRAFT_META, true ) && current_user_can( 'edit_post', $page_id ) ) {
			$links[ Creator_Live::RECIPE === $recipe ? __( 'Edit creator landing page', 'ppv-live-webcams' ) : __( 'Edit directory', 'ppv-live-webcams' ) ] = get_edit_post_link( $page_id, 'raw' );
			if ( 'publish' === $page->post_status ) {
				$links[ Creator_Live::RECIPE === $recipe ? __( 'View landing page', 'ppv-live-webcams' ) : __( 'View directory', 'ppv-live-webcams' ) ] = get_permalink( $page );
			} else {
				$links[ Creator_Live::RECIPE === $recipe ? __( 'Preview landing page', 'ppv-live-webcams' ) : __( 'Preview directory', 'ppv-live-webcams' ) ] = get_preview_post_link( $page );
			}
		}
		$links[ __( 'Manage rooms', 'ppv-live-webcams' ) ] = add_query_arg( 'post_type', $options['custom_post'], admin_url( 'edit.php' ) );
		$links[ __( 'Review listing profiles', 'ppv-live-webcams' ) ] = admin_url( 'admin.php?page=live-webcams&tab=listings' );
		if ( ! empty( $options['p_videowhisper_webcams_performer'] ) ) {
			$links[ __( 'Open provider dashboard', 'ppv-live-webcams' ) ] = get_permalink( absint( $options['p_videowhisper_webcams_performer'] ) );
		}
		if ( 'generic_videochat' === $recipe ) {
			$links[ __( 'Review chat modes', 'ppv-live-webcams' ) ] = admin_url( 'admin.php?page=live-webcams&tab=group' );
		}
		if ( Adult_Marketplace::RECIPE === $recipe ) {
			$links[ __( 'Open marketplace operations', 'ppv-live-webcams' ) ] = admin_url( 'admin.php?page=' . Adult_Marketplace::PAGE );
		}
		$links[ __( 'Review call rates', 'ppv-live-webcams' ) ] = admin_url( 'admin.php?page=live-webcams&tab=ppv' );
		?>
		<div class="vwppv-setup-next">
			<h2><?php esc_html_e( 'Continue setup', 'ppv-live-webcams' ); ?></h2>
			<?php if ( 'live_experts' === $recipe ) : ?>
				<p><?php esc_html_e( 'Choose a published booking page in each expert room. Enable instant consultations for rooms that offer them.', 'ppv-live-webcams' ); ?></p>
			<?php elseif ( 'psychic_readings' === $recipe ) : ?>
				<p><?php esc_html_e( 'Have an approved advisor select Psychic Readings in Go Live and test both enabled call actions before publishing.', 'ppv-live-webcams' ); ?></p>
			<?php elseif ( Adult_Marketplace::RECIPE === $recipe ) : ?>
				<p><?php esc_html_e( 'Initialize operations, review the roster and connect an approved age provider and managed media adapter before publishing a directory.', 'ppv-live-webcams' ); ?></p>
			<?php elseif ( Creator_Live::RECIPE === $recipe ) : ?>
				<p><?php esc_html_e( 'Add a featured image and room description. Review the landing page, then publish it and choose it as your home page if desired. To test a paid private request, use HTML5 Videochat and set up the wallet and rates. The Free app uses the Simple layout.', 'ppv-live-webcams' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Go live from one room and open the directory as a visitor to verify the first join.', 'ppv-live-webcams' ); ?></p>
			<?php endif; ?>
			<?php foreach ( array_filter( $links ) as $label => $link ) : ?>
				<a class="button" href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</div>
		<?php
	}

	private static function review( $result, $recipe ) {
		$selection = $result['selection'];
		$plan = $result['plan'];
		$expires = $result['expires'];
		?>
		<div class="notice notice-info inline">
			<h2><?php esc_html_e( 'Review setup', 'ppv-live-webcams' ); ?></h2>
			<p><strong><?php echo esc_html( $recipe['label'] ); ?></strong> <?php echo esc_html( $recipe['description'] ); ?></p>
			<?php if ( $plan['creator'] ) : ?>
				<p><strong><?php echo esc_html( $plan['creator']['name'] ); ?></strong></p>
				<?php echo Creator_Live::schedule_html( $selection['creator']['schedule'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Schedule HTML escapes its contents. ?>
				<?php if ( $selection['draft'] ) : ?>
					<p><?php echo esc_html( $plan['page'] ? __( 'Keep the existing creator landing page and its edits.', 'ppv-live-webcams' ) : __( 'Create an unpublished creator landing page.', 'ppv-live-webcams' ) ); ?></p>
				<?php endif; ?>
			<?php elseif ( $selection['draft'] ) : ?>
				<p><?php
				if ( $plan['page'] ) {
					/* translators: %s: existing directory page title. */
					echo esc_html( sprintf( __( 'Keep existing directory: %s', 'ppv-live-webcams' ), get_the_title( $plan['page'] ) ) );
				} else {
					/* translators: %s: proposed directory draft title. */
					echo esc_html( sprintf( __( 'Create directory draft: %s', 'ppv-live-webcams' ), $recipe['title'] ) );
				}
				?></p>
			<?php elseif ( 'none' !== $selection['recipe'] ) : ?>
				<p><?php esc_html_e( 'Apply without creating a directory page.', 'ppv-live-webcams' ); ?></p>
			<?php endif; ?>
			<?php if ( $plan['terms'] ) : ?>
				<ul class="ul-disc">
					<?php foreach ( $plan['terms'] as $term ) : ?>
						<li><?php
						if ( $term['id'] ) {
							/* translators: %s: existing specialty category name. */
							echo esc_html( sprintf( __( 'Keep existing specialty: %s', 'ppv-live-webcams' ), $term['name'] ) );
						} else {
							/* translators: %s: proposed specialty category name. */
							echo esc_html( sprintf( __( 'Add specialty: %s', 'ppv-live-webcams' ), $term['name'] ) );
						}
						?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( 'psychic_readings' === $selection['recipe'] ) : ?>
				<p><?php esc_html_e( 'Have approved advisors select Psychic Readings in Go Live and assign specialties to their rooms. Review enabled call channels, rates and the wallet in Pay Per Minute settings.', 'ppv-live-webcams' ); ?></p>
			<?php elseif ( 'live_experts' === $selection['recipe'] ) : ?>
				<p><?php esc_html_e( 'Have approved experts select Live Experts in Go Live and assign a room category for their expertise. Edit each room to select its booking page and choose whether to enable instant consultations.', 'ppv-live-webcams' ); ?></p>
			<?php endif; ?>
			<form method="post">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::PAGE ) ); ?>">
				<input type="hidden" name="setup_action" value="apply">
				<input type="hidden" name="recipe" value="<?php echo esc_attr( $selection['recipe'] ); ?>">
				<input type="hidden" name="draft" value="<?php echo esc_attr( (int) $selection['draft'] ); ?>">
				<input type="hidden" name="specialties" value="<?php echo esc_attr( (int) $selection['specialties'] ); ?>">
				<?php if ( $plan['creator'] ) : ?>
					<input type="hidden" name="creator_room" value="<?php echo esc_attr( $selection['creator']['room'] ); ?>">
					<?php foreach ( $selection['creator']['schedule'] as $day => $time ) : ?>
						<input type="hidden" name="creator_schedule[<?php echo esc_attr( $day ); ?>]" value="<?php echo esc_attr( $time ); ?>">
					<?php endforeach; ?>
				<?php endif; ?>
				<input type="hidden" name="revision" value="<?php echo esc_attr( $plan['revision'] ); ?>">
				<input type="hidden" name="expires" value="<?php echo esc_attr( $expires ); ?>">
				<input type="hidden" name="signature" value="<?php echo esc_attr( self::signature( $selection, $plan['revision'], $expires ) ); ?>">
				<?php submit_button( __( 'Apply reviewed setup', 'ppv-live-webcams' ), 'primary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}
}
