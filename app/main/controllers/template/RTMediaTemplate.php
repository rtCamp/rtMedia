<?php
/**
 * Template to display rtMedia Gallery.
 * A stand-alone template that renders the gallery/uploader on the page.
 *
 * @package rtMedia
 * @author saurabh
 */

/**
 * Class to display rtMedia Gallery
 */
class RTMediaTemplate {

	/**
	 * Media arguments.
	 *
	 * @var array
	 */
	public $media_args;

	/**
	 * RTMediaTemplate constructor.
	 */
	public function __construct() {
		global $rtmedia_query;

		if ( $rtmedia_query ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );

			/**
			 * Load media edit scripts only if user is logged in
			 */
			if ( is_user_logged_in() ) {
				add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_image_editor_scripts' ) );
			}
		}
	}

	/**
	 * Enqueues required scripts on the page
	 */
	public function enqueue_scripts() {
		wp_enqueue_script( 'rtmedia-backbone' );

		$is_album        = is_rtmedia_album();
		$is_edit_allowed = is_rtmedia_edit_allowed();

		wp_localize_script( 'rtmedia-backbone', 'is_album', array( $is_album ) );
		wp_localize_script( 'rtmedia-backbone', 'is_edit_allowed', array( $is_edit_allowed ) );
	}

	/**
	 * Enqueue image editor scripts.
	 */
	public function enqueue_image_editor_scripts() {
		global $rtmedia_query;

		wp_enqueue_script( 'wp-ajax-response' );

		if ( $rtmedia_query->is_single_edit() ) {
			wp_enqueue_script(
				'rtmedia-image-edit',
				admin_url( 'js/image-edit.js' ),
				array(
					'wp-i18n',
					'jquery',
					'json2',
					'imgareaselect',
				),
				RTMEDIA_VERSION,
				1
			);
			wp_add_inline_script( 'rtmedia-image-edit', 'window.imageEdit.focusManager=function(){return;}' );
			wp_enqueue_style( 'rtmedia-image-area-select', includes_url( '/js/imgareaselect/imgareaselect.css' ), array(), RTMEDIA_VERSION );
			wp_enqueue_style( 'rtmedia-image-edit', admin_url( 'css/media.css' ), array(), RTMEDIA_VERSION );
		}
	}

	/**
	 * Redirects to the template according to the page request
	 * Pass on the shortcode attributes to the template so that the shortcode can be rendered accordingly.
	 *
	 * Also handles the json request coming from the AJAX calls for the media
	 *
	 * @param bool|string $template Template name.
	 * @param bool|array  $shortcode_attr Shortcode attributes to render.
	 *
	 * @return bool|string
	 * @global type $rtmedia_query
	 * @global type $rtmedia_interaction
	 */
	public function set_template( $template = false, $shortcode_attr = false ) {
		global $rtmedia_query, $rtmedia_interaction, $rtmedia_media;

		do_action( 'rtmedia_pre_template' );

		if ( isset( $rtmedia_query->action_query->action ) ) {
			do_action( 'rtmedia_pre_action_' . $rtmedia_query->action_query->action );
		} else {
			do_action( 'rtmedia_pre_action_default' );
		}

		$this->check_return_json();
		$this->check_return_upload();

		if ( $rtmedia_interaction && isset( $rtmedia_interaction->context ) && in_array(
			$rtmedia_interaction->context->type,
			array(
				'profile',
				'group',
			),
			true
		)
		) {
			$this->check_return_edit();
			$this->check_return_delete();
			$this->check_return_merge();
			$this->check_return_comments();
			$this->check_delete_comments();

			if ( isset( $rtmedia_query->is_gallery_shortcode ) && true === $rtmedia_query->is_gallery_shortcode && isset( $shortcode_attr['name'] ) && 'gallery' === $shortcode_attr['name'] ) {
				$valid = $this->sanitize_gallery_attributes( $shortcode_attr['attr'] );

				if ( $valid ) {
					if ( is_array( $shortcode_attr['attr'] ) ) {
						$this->update_global_query( $shortcode_attr['attr'] );
					}

					echo "<div class='rtmedia_gallery_wrapper'>";

					$this->add_hidden_fields_in_gallery();

					$gallery_template = apply_filters( 'rtmedia-before-template', $template, $shortcode_attr ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores

					// check if file exists.
					if ( file_exists( $this->locate_template( $gallery_template ) ) ) {
						include $this->locate_template( $gallery_template );
					}

					echo '</div>';
				} else {
					echo esc_html__( 'Invalid attribute passed for rtmedia_gallery shortcode.', 'buddypress-media' );

					return false;
				}
			} else {
				return $this->get_default_template();
			}
		} elseif ( ! $shortcode_attr ) {
			return $this->get_default_template();
		} elseif ( 'gallery' === $shortcode_attr['name'] ) {
			$valid = $this->sanitize_gallery_attributes( $shortcode_attr['attr'] );

			if ( $valid ) {
				if ( is_array( $shortcode_attr['attr'] ) ) {
					$this->update_global_query( $shortcode_attr['attr'] );
				}

				global $rtaccount;

				if ( ! isset( $rtaccount ) ) {
					$rtaccount = 0; /* phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Legacy public naming retained for backward compatibility; renaming breaks dependent themes/add-ons. */
				}

				$include_uploader = false;

				if ( isset( $shortcode_attr['attr'] ) && isset( $shortcode_attr['attr']['uploader'] ) ) {
					$include_uploader = $shortcode_attr['attr']['uploader'];

					unset( $shortcode_attr['attr']['uploader'] );
				}

				if ( 'before' === $include_uploader ) {
					echo wp_kses( RTMediaUploadShortcode::pre_render( $shortcode_attr['attr'] ), RTMedia::expanded_allowed_tags() );
				}

				echo "<div class='rtmedia_gallery_wrapper'>";

				$this->add_hidden_fields_in_gallery();

				$gallery_template = apply_filters( 'rtmedia-before-template', $template, $shortcode_attr ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores

				// check if file exists.
				if ( file_exists( $this->locate_template( $gallery_template ) ) ) {
					include $this->locate_template( $gallery_template );
				}

				echo '</div>';

				if ( 'after' === $include_uploader || 'true' === $include_uploader ) {
					echo wp_kses( RTMediaUploadShortcode::pre_render( $shortcode_attr['attr'] ), RTMedia::expanded_allowed_tags() );
				}
			} else {
				echo esc_html__( 'Invalid attribute passed for rtmedia_gallery shortcode.', 'buddypress-media' );

				return false;
			}
		}
	}

	/**
	 * Add hidden fields in gallery for shortcode and home etc.
	 */
	public function add_hidden_fields_in_gallery() {
		global $rtmedia_query;

		$is_on_home  = is_front_page();
		$return_str  = "<input name='rtmedia_shortcode' value='true' type='hidden' />";
		$return_str .= "<input name='is_on_home' value='$is_on_home' type='hidden' />";

		if ( $rtmedia_query->original_query && is_array( $rtmedia_query->original_query ) ) {
			foreach ( $rtmedia_query->original_query as $key => $val ) {
				$return_str .= sprintf(
					'<input name="%1$s" value="%2$s" type="hidden" />',
					esc_attr( $key ),
					esc_attr( $val )
				);
			}
		}

		echo wp_kses( $return_str, RTMedia::expanded_allowed_tags() );
	}

	/**
	 * Check if format is json.
	 */
	public function check_return_json() {
		global $rtmedia_query;

		// Ensure $rtmedia_query and its nested format property are set before checking the value.
		if ( isset( $rtmedia_query ) && isset( $rtmedia_query->format ) && 'json' === $rtmedia_query->format ) {
			$this->json_output();
		}
	}

	/**
	 * Check if current query action is upload or not.
	 */
	public function check_return_upload() {
		global $rtmedia_query;

		// Ensure the current action is 'upload' before proceeding.
		if ( ! isset( $rtmedia_query )
		|| ! isset( $rtmedia_query->action_query )
		|| ! isset( $rtmedia_query->action_query->action )
		|| 'upload' !== $rtmedia_query->action_query->action ) {
			return;
		}

		$upload = new RTMediaUploadEndpoint();

		$upload->template_redirect();
	}

	/**
	 * Output template data as json.
	 */
	public function json_output() {
		global $rtmedia_query, $rtmedia;

		$options     = $rtmedia->options;
		$media_array = array();

		if ( $rtmedia_query->media ) {

			// Remove all filters used for search functionality to avoid modifying query for current media results.
			remove_filter( 'rtmedia-model-where-query', 'rtmedia_search_fillter_where_query' );
			remove_filter( 'rtmedia-get-album-where-query', 'rtmedia_search_fillter_where_query' );
			remove_filter( 'rtmedia-get-group-album-where-query', 'rtmedia_search_fillter_where_query' );
			remove_filter( 'rtmedia-model-join-query', 'rtmedia_search_fillter_join_query', 11 );
			remove_filter( 'rtmedia-model-query-columns', 'rtmedia_model_query_columns' );

			foreach ( $rtmedia_query->media as $key => $media ) {

				$media_class = 'hide';

				if ( isset( $media->media_type ) && function_exists( 'rtmedia_hide_title_media_gallery' ) ) {
					$media_class = rtmedia_hide_title_media_gallery( $media->media_type );
				}

				$media_array[ $key ]               = $media;
				$media_array[ $key ]->media_count  = rtm_get_album_media_count( $media->id );
				$media_array[ $key ]->guid         = rtmedia_image( 'rt_media_thumbnail', $media->id, false, $key );
				$media_array[ $key ]->rt_permalink = get_rtmedia_permalink( $media->id );
				$media_array[ $key ]->duration     = rtmedia_duration( $media->id );
				$media_array[ $key ]->media_class  = $media_class;
				$media_array[ $key ]               = apply_filters( 'rtmedia_media_array_backbone', $media_array[ $key ] );

				// wp_kses() stores entities on save; decode so the template escapes once.
				$media_array[ $key ]->media_title  = html_entity_decode( (string) $media_array[ $key ]->media_title, ENT_QUOTES, 'UTF-8' );
				$media_array[ $key ]->guid         = html_entity_decode( (string) $media_array[ $key ]->guid, ENT_QUOTES, 'UTF-8' );
				$media_array[ $key ]->rt_permalink = html_entity_decode( (string) $media_array[ $key ]->rt_permalink, ENT_QUOTES, 'UTF-8' );
			}

			// Add back all filters used for search functionality.
			add_filter( 'rtmedia-model-where-query', 'rtmedia_search_fillter_where_query', 10, 2 );
			add_filter( 'rtmedia-get-album-where-query', 'rtmedia_search_fillter_where_query', 10, 2 );
			add_filter( 'rtmedia-get-group-album-where-query', 'rtmedia_search_fillter_where_query', 10, 2 );
			add_filter( 'rtmedia-model-join-query', 'rtmedia_search_fillter_join_query', 11, 2 );
			add_filter( 'rtmedia-model-query-columns', 'rtmedia_model_query_columns', 10, 1 );
		}

		$return_array['data'] = $media_array;
		$return_array['prev'] = rtmedia_page() - 1;
		$return_array['next'] = ( rtmedia_offset() + rtmedia_per_page_media() < rtmedia_count() ) ? ( rtmedia_page() + 1 ) : - 1;

		$model                       = new RTMediaModel();
		$return_array['media_count'] = $model->get_media_count();

		if ( isset( $rtmedia->options['general_display_media'] ) && 'pagination' === $options['general_display_media'] ) {
			$return_array ['pagination'] = rtmedia_get_pagination_values();
		}

		echo wp_json_encode( $return_array );
		die;
	}

	/**
	 * Check if it's edit action.
	 *
	 * @return string
	 */
	public function check_return_edit() {
		global $rtmedia_query;

		// Ensure the current action is 'edit' and POST data exists before proceeding.
		if ( isset( $rtmedia_query )
		&& isset( $rtmedia_query->action_query )
		&& isset( $rtmedia_query->action_query->action )
		&& 'edit' === $rtmedia_query->action_query->action
		&& count( $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.NoNonceVerification -- We are only fetching the count of elements in $_POST so nonce verification is not needed.
			$this->save_edit();
		}

		return $this->get_default_template();
	}

	/**
	 * Save album or media edits.
	 */
	public function save_edit() {
		if ( is_rtmedia_single() ) {
			$this->save_single_edit();
		} elseif ( is_rtmedia_album() ) {
			$this->save_album_edit();
		}
	}

	/**
	 * Save media edit for single media.
	 */
	public function save_single_edit() {
		add_filter( 'intermediate_image_sizes_advanced', array( $this, 'filter_image_sizes_details' ) );

		global $rtmedia_query;

		$nonce = sanitize_text_field( filter_input( INPUT_POST, 'rtmedia_media_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );

		if ( wp_verify_nonce( $nonce, 'rtmedia_' . $rtmedia_query->action_query->id ) ) {
			$media_model = new RTMediaModel();
			$media_row   = $media_model->get( array( 'id' => $rtmedia_query->action_query->id ) );

			if ( empty( $media_row ) || ! rtmedia_current_user_can_manage_media( $media_row[0] ) ) {
				wp_die( esc_html__( 'You do not have permission to edit this media.', 'buddypress-media' ), '', array( 'response' => 403 ) );
			}

			/**
			 * Need this file in order to use `wp_generate_attachment_metadata` function
			 */
			require_once ABSPATH . 'wp-admin/includes/image.php';

			do_action( 'rtmedia_before_update_media', $rtmedia_query->action_query->id );

			// Privacy should not be editable for group media, moderated media and when privacy override is disabled.
			if ( ( isset( $rtmedia_query->query['context'] ) && 'group' === $rtmedia_query->query['context'] )
				|| ( isset( $rtmedia_query->media[0]->context ) && 'group' === $rtmedia_query->media[0]->context )
				// Moderated media privacy is not editable.
				|| ( isset( $rtmedia_query->media[0]->privacy ) && 80 === intval( $rtmedia_query->media[0]->privacy ) )
				|| ! is_rtmedia_privacy_enable()
				|| ! is_rtmedia_privacy_user_overide() ) {
				unset( $_POST['privacy'] );
			}

			$data_array = array( 'media_title', 'description' );

			if ( isset( $_POST['privacy'] ) ) {
				$data_array[] = 'privacy';
			}
			$_album_id  = filter_input( INPUT_POST, 'album_id', FILTER_SANITIZE_NUMBER_INT );
			// for medias except album and playlist, if album_is is found, then update album_id for the media also.
			if ( ! empty( $_album_id ) && rtmedia_current_user_can_add_to_album( $_album_id ) ) {
				$data_array[] = 'album_id';

				// check it has an media id.
				if ( isset( $rtmedia_query->media[0]->media_id ) && ! empty( $rtmedia_query->media[0]->media_id ) ) {
					$comment = new RTMediaComment();
					// update the comment media album.
					$comment->update_comment_media_album( $rtmedia_query->media[0]->media_id );
				}
			} else {
				unset( $_POST['album_id'] );
			}

			$data  = rtmedia_sanitize_object( $_POST, $data_array ); // Properly Sanitized.
			$media = new RTMediaMedia();
			if ( isset( $rtmedia_query->media[0]->media_id ) ) {
				$image_path = get_attached_file( $rtmedia_query->media[0]->media_id );
			} else {
				$image_path = ''; // or handle the error as needed.
			}
			if ( isset( $rtmedia_query->media[0] ) && 'photo' === $rtmedia_query->media[0]->media_type ) {
				$image_meta_data = wp_generate_attachment_metadata( $rtmedia_query->media[0]->media_id, $image_path );

				wp_update_attachment_metadata( $rtmedia_query->media[0]->media_id, $image_meta_data );
			}

			if ( isset( $rtmedia_query->action_query->id ) && isset( $rtmedia_query->media[0]->media_id ) ) {
				$state = $media->update( $rtmedia_query->action_query->id, $data, $rtmedia_query->media[0]->media_id );
			} else {
				$state = false; // or handle the error as needed.
			}
			$rtmedia_filepath_old = sanitize_text_field( filter_input( INPUT_POST, 'rtmedia-filepath-old', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
			if ( isset( $rtmedia_filepath_old ) ) {
				$is_valid_url = preg_match( "/\b(?:(?:https?|ftp):\/\/|www\.)[-a-z0-9+&@#\/%?=~_|!:,.;]*[-a-z0-9+&@#\/%=~_|]/i", $rtmedia_filepath_old );

				if ( $is_valid_url && function_exists( 'bp_is_active' ) && bp_is_active( 'activity' ) ) {
					$thumbnailinfo = wp_get_attachment_image_src( $rtmedia_query->media[0]->media_id, 'rt_media_activity_image' );
					$activity_id   = rtmedia_activity_id( $rtmedia_query->media[0]->id );

					if ( $rtmedia_query->media[0]->media_id && ! empty( $activity_id ) ) {
						global $wpdb, $bp;

						if ( ! empty( $bp->activity ) ) {
							$related_media_data = $media->model->get( array( 'activity_id' => $activity_id ) );
							$related_media      = array();
							foreach ( $related_media_data as $activity_media ) {
								$related_media[] = $activity_media->id;
							}
							$activity_text = bp_activity_get_meta( $activity_id, 'bp_activity_text' );

							$activity = new RTMediaActivity( $related_media, 0, $activity_text );

							$activity_content_new = $activity->create_activity_html();
							// Replacing the filename with new effected filename.
							$activity_content = str_replace( $rtmedia_filepath_old, $thumbnailinfo[0], $activity_content_new );

							$wpdb->update( $bp->activity->table_name, array( 'content' => $activity_content ), array( 'id' => $activity_id ) ); // phpcs:ignore
						}
					}
				}
			}

			if ( isset( $rtmedia_query->query ) ) {
				$rtmedia_query->query( $rtmedia_query->query );
			} else {
				$rtmedia_query->query( false );
			}

			global $rtmedia_points_media_id;

			$rtmedia_points_media_id = $rtmedia_query->action_query->id;

			do_action( 'rtmedia_after_edit_media', $rtmedia_query->action_query->id, $state );

			// refresh.
			$rtmedia_nav = new RTMediaNav();

			if ( isset( $rtmedia_query->media[0] ) && isset( $rtmedia_query->media[0]->context ) ) {
				if ( 'group' === $rtmedia_query->media[0]->context ) {
					$rtmedia_nav->refresh_counts(
						$rtmedia_query->media[0]->context_id,
						array(
							'context'    => $rtmedia_query->media[0]->context,
							'context_id' => $rtmedia_query->media[0]->context_id,
						)
					);
				} else {
					$rtmedia_nav->refresh_counts(
						$rtmedia_query->media[0]->media_author,
						array(
							'context'      => 'profile',
							'media_author' => $rtmedia_query->media[0]->media_author,
						)
					);
				}
			}

			$state = apply_filters( 'rtmedia_single_edit_state', $state );

			if ( false !== $state ) {
				add_action( 'rtmedia_before_template_load', array( &$this, 'media_update_success_messege' ) );
			} else {
				add_action( 'rtmedia_before_template_load', array( &$this, 'media_update_success_error' ) );
			}
		} else {
			esc_html_e( 'Ooops !!! Invalid access. No nonce was found !!', 'buddypress-media' );
		}

		remove_filter( 'intermediate_image_sizes_advanced', array( $this, 'filter_image_sizes_details' ) );
	}

	/**
	 * Show success message for media update.
	 */
	public function media_update_success_messege() {
		$message = apply_filters( 'rtmedia_update_media_message', esc_html__( 'Media updated Successfully', 'buddypress-media' ), false );
		$html    = "<div class='rtmedia-success media-edit-messge'>" . esc_html( $message ) . '</div>';
		echo wp_kses( apply_filters( 'rtmedia_update_media_message_html', $html, $message, false ), RTMedia::expanded_allowed_tags() );
	}

	/**
	 * Show error message for media update error.
	 *
	 * @return void
	 */
	public function media_update_success_error() {
		/**
		 * To filter error message on media update.
		 *
		 * @param string $message Raw error message.
		 * @param bool   $bool
		 *
		 * @return string Raw error message.
		 */
		$message = apply_filters( 'rtmedia_update_media_message', __( 'Error in updating Media', 'buddypress-media' ), true );
		$html    = sprintf( '<div class="rtmedia-warning media-edit-messge">%s</div>', esc_html( $message ) );

		/**
		 * To filter error message HTML on media update.
		 *
		 * @param string $html    HTML of error message.
		 * @param string $message Raw error message.
		 * @param bool   $bool
		 *
		 * @return string HTML of error message.
		 */
		$html = apply_filters( 'rtmedia_update_media_message_html', $html, $message, true );

		echo wp_kses( $html, RTMedia::expanded_allowed_tags() );
	}

	/**
	 * Save edited album.
	 */
	public function save_album_edit() {
		global $rtmedia_query;

		$nonce = wp_unslash( filter_input( INPUT_POST, 'rtmedia_media_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );

		if ( wp_verify_nonce( $nonce, 'rtmedia_' . $rtmedia_query->media_query['album_id'] ) ) {
			if ( ! rtmedia_current_user_can_manage_album( $rtmedia_query->media_query['album_id'] ) ) {
				wp_die( esc_html__( 'You do not have permission to edit this album.', 'buddypress-media' ), '', array( 'response' => 403 ) );
			}

			$media = new RTMediaMedia();
			$model = new RTMediaModel();

			$submit         = sanitize_text_field( filter_input( INPUT_POST, 'submit', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
			$_move_selected = sanitize_text_field( filter_input( INPUT_POST, 'move-selected', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
			$_album         = sanitize_text_field( filter_input( INPUT_POST, 'album', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );

			$filters = array(
				'selected' => array(
					'filter' => FILTER_VALIDATE_INT,
					'flags'  => FILTER_REQUIRE_ARRAY,
				),
			);

			$_selected_arr = filter_input_array( INPUT_POST, $filters );
			$_selected     = $_selected_arr['selected'];
			if ( ! empty( $submit ) ) {
				$data_array = array( 'media_title', 'description' );
				unset( $_POST['privacy'] );
				$data       = rtmedia_sanitize_object( $_POST, $data_array ); // Properly Sanitized.
				$album      = $model->get_media( array( 'id' => $rtmedia_query->media_query['album_id'] ), false, false );
				$state      = $media->update( $album[0]->id, $data, $album[0]->media_id );

				global $rtmedia_points_media_id;

				$rtmedia_points_media_id = $album[0]->id;

				do_action( 'rtmedia_after_update_album', $album[0]->id, $state );
			} elseif ( ! empty( $_move_selected ) ) {
				$album_move   = $_album;
				$selected_ids = null;

				if ( isset( $_selected ) ) {
					$selected_ids = $_selected;

					unset( $_selected );
				}

				if ( ! empty( $selected_ids ) && is_array( $selected_ids ) ) {
					$album_move_details = $model->get_media( array( 'id' => $album_move ), false, false );

					// Destination just needs to accept uploads (allows global albums).
					$can_move_to_album = ! empty( $album_move_details ) && rtmedia_current_user_can_add_to_album( $album_move_details[0]->id );

					if ( $can_move_to_album ) {
						foreach ( $selected_ids as $media_id ) {
							$media_details = $model->get_media( array( 'id' => $media_id ), false, false );

							// Only move media the user owns.
							if ( empty( $media_details ) || ! rtmedia_current_user_can_manage_media( $media_details[0] ) ) {
								continue;
							}

							$post_array['ID']          = $media_details[0]->media_id;
							$post_array['post_parent'] = $album_move_details[0]->media_id;

							wp_update_post( $post_array );
							$media->update( $media_details[0]->id, array( 'album_id' => $album_move_details[0]->id ), $media_details[0]->media_id );
						}
					}
				}
			}
			// refresh.
			$rtmedia_nav = new RTMediaNav();

			if ( 'group' === $rtmedia_query->media_query['context'] ) {
				$rtmedia_nav->refresh_counts(
					$rtmedia_query->media_query['context_id'],
					array(
						'context'    => $rtmedia_query->media_query['context'],
						'context_id' => $rtmedia_query->media_query['context_id'],
					)
				);
			} else {
				$rtmedia_nav->refresh_counts(
					$rtmedia_query->media_query['media_author'],
					array(
						'context'      => 'profile',
						'media_author' => $rtmedia_query->media_query['media_author'],
					)
				);
			}

			wp_safe_redirect( esc_url_raw( get_rtmedia_permalink( $rtmedia_query->media_query['album_id'] ) . 'edit/' ) );
			die();
		} else {
			esc_html_e( 'Ooops !!! Invalid access. No nonce was found !!', 'buddypress-media' );
		}
	}

	/**
	 * Check if delete media is operation.
	 */
	public function check_return_delete() {
		global $rtmedia_query;

		// Ensure the current action query is 'delete', otherwise terminate.
		if ( ! isset( $rtmedia_query )
		|| ! isset( $rtmedia_query->action_query )
		|| ! isset( $rtmedia_query->action_query->action )
		|| 'delete' !== $rtmedia_query->action_query->action ) {
			return;
		}

		if ( ! count( $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.NoNonceVerification -- We are only fetching the count of elements in $_POST so nonce verification is not needed.
			return;
		}

		if ( isset( $rtmedia_query->action_query->default ) && 'delete' === $rtmedia_query->action_query->default ) {
			$this->bulk_delete();
		} elseif ( is_rtmedia_single() ) {
			$this->single_delete();
		} elseif ( is_rtmedia_album() ) {
			$this->album_delete();
		}
	}

	/**
	 * Delete multiple mmedia.
	 */
	public function bulk_delete() {
		$nonce            = sanitize_text_field( filter_input( INPUT_POST, 'rtmedia_bulk_delete_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		$_wp_http_referer = filter_input( INPUT_POST, '_wp_http_referer', FILTER_SANITIZE_URL );
		$media            = new RTMediaMedia();

		$filters = array(
			'selected' => array(
				'filter' => FILTER_VALIDATE_INT,
				'flags'  => FILTER_REQUIRE_ARRAY,
			),
		);

		$_selected_arr = filter_input_array( INPUT_POST, $filters );
		$_selected     = $_selected_arr['selected'];
		if ( wp_verify_nonce( $nonce, 'rtmedia_bulk_delete_nonce' ) && ! empty( $_selected ) ) {

			$ids   = $_selected;
			$model = new RTMediaModel();

			foreach ( $ids as $id ) {
				// Only delete media the user owns.
				$media_row = $model->get( array( 'id' => $id ) );
				if ( empty( $media_row ) || ! rtmedia_current_user_can_manage_media( $media_row[0] ) ) {
					continue;
				}
				$media->delete( $id );
			}
		}

		wp_safe_redirect( esc_url_raw( $_wp_http_referer ) );
		die();
	}

	/**
	 * Delete single media.
	 */
	public function single_delete() {
		global $rtmedia_query, $bp;

		$nonce = wp_unslash( filter_input( INPUT_POST, 'rtmedia_media_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );

		if ( wp_verify_nonce( $nonce, 'rtmedia_' . $rtmedia_query->media[0]->id ) ) {
			$id = $_POST; // Only used to unset values, no direct database operation. No need to sanitize.

			unset( $id['rtmedia_media_nonce'] );
			unset( $id['_wp_http_referer'] );

			$media       = new RTMediaMedia();
			$media_model = new RTMediaModel();
			$media_obj   = $media_model->get( array( 'id' => $rtmedia_query->media[0]->id ) );

			if ( empty( $media_obj ) || ! rtmedia_current_user_can_manage_media( $media_obj[0] ) ) {
				wp_die( esc_html__( 'You do not have permission to delete this media.', 'buddypress-media' ), '', array( 'response' => 403 ) );
			}

			$media->delete( $rtmedia_query->media[0]->id );
			$post    = get_post( $rtmedia_query->media[0] );
			$context = '';

			if ( ( function_exists( 'bp_get_group_url' ) || function_exists( 'bp_get_group_permalink' ) ) && isset( $media_obj[0] ) && isset( $media_obj[0]->context ) && 'group' === $media_obj[0]->context ) {
				$group       = groups_get_group( array( 'group_id' => $media_obj[0]->context_id ) );

				if ( isset( $bp->version ) && version_compare( $bp->version, '12.0.0', 'ge' ) ) {
					$parent_link = bp_get_group_url( $group );
				} else {
					$parent_link = bp_get_group_permalink( $group );
				}

				$context     = 'group';
			} elseif ( function_exists( 'bp_members_get_user_url' ) ) {
				$parent_link = bp_members_get_user_url( $post->media_author );
				$context     = 'profile';
			} elseif ( function_exists( 'bp_core_get_user_domain' ) ) {
				$parent_link = bp_core_get_user_domain( $post->media_author );
				$context     = 'profile';
			} else {
				$parent_link = get_author_posts_url( $post->media_author );
			}

			$redirect_url = rtm_get_server_var( 'HTTP_REFERER', 'FILTER_SANITIZE_URL' );

			if ( strpos( $redirect_url, '/' . $rtmedia_query->media[0]->id ) > 0 ) {
				if ( 'profile' === $context && isset( $rtmedia_query->media[0]->album_id ) && intval( $rtmedia_query->media[0]->album_id ) > 0 ) {
					$redirect_url = trailingslashit( $parent_link ) . RTMEDIA_MEDIA_SLUG . '/' . $rtmedia_query->media[0]->album_id;
				} else {
					$redirect_url = trailingslashit( $parent_link ) . RTMEDIA_MEDIA_SLUG . '/';
				}
			}

			$redirect_url = apply_filters( 'rtmedia_before_delete_media_redirect', $redirect_url );

			wp_safe_redirect( esc_url_raw( $redirect_url ) );
			die();
		} else {
			esc_html_e( 'Ooops !!! Invalid access. No nonce was found !!', 'buddypress-media' );
		}
	}

	/**
	 * Delete album.
	 */
	public function album_delete() {
		global $rtmedia_query, $bp;

		$nonce = wp_unslash( filter_input( INPUT_POST, 'rtmedia_delete_album_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );

		if ( wp_verify_nonce( $nonce, 'rtmedia_delete_album_' . $rtmedia_query->media_query['album_id'] ) ) {
			if ( rtmedia_current_user_can_manage_album( $rtmedia_query->media_query['album_id'] ) ) {
				$media          = new RTMediaMedia();
				$model          = new RTMediaModel();
				$album_contents = $model->get( array( 'album_id' => $rtmedia_query->media_query['album_id'] ), false, false );

				foreach ( $album_contents as $album_media ) {
					$media->delete( $album_media->id );
				}

				$media->delete( $rtmedia_query->media_query['album_id'] );
			} else {
				wp_die( esc_html__( 'You do not have permission to delete this album.', 'buddypress-media' ), '', array( 'response' => 403 ) );
			}
		}

		if ( isset( $rtmedia_query->media_query['context'] ) && 'group' === $rtmedia_query->media_query['context'] ) {
			if ( isset( $bp->version ) && version_compare( $bp->version, '12.0.0', 'ge' ) ) {
				$group_link = bp_get_group_url( $bp->groups->current_group );
			} else {
				$group_link = bp_get_group_permalink( $bp->groups->current_group );
			}

			wp_safe_redirect( esc_url_raw( trailingslashit( $group_link ) . RTMEDIA_MEDIA_SLUG . '/album/' ) );
		} else {
			wp_safe_redirect( esc_url_raw( trailingslashit( get_rtmedia_user_link( get_current_user_id() ) ) . RTMEDIA_MEDIA_SLUG . '/album/' ) );
		}

		exit;
	}

	/**
	 * Merge album process.
	 */
	public function check_return_merge() {
		global $rtmedia_query, $bp;

		// Ensure the current action query is 'merge', otherwise terminate.
		if ( ! isset( $rtmedia_query )
		|| ! isset( $rtmedia_query->action_query )
		|| ! isset( $rtmedia_query->action_query->action )
		|| 'merge' !== $rtmedia_query->action_query->action ) {
			return;
		}

		$nonce    = wp_unslash( filter_input( INPUT_POST, 'rtmedia_merge_album_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		$album_id = filter_input( INPUT_POST, 'album', FILTER_VALIDATE_INT );

		if ( wp_verify_nonce( $nonce, 'rtmedia_merge_album_' . $rtmedia_query->media_query['album_id'] ) ) {
			$media              = new RTMediaMedia();
			$model              = new RTMediaModel();
			$source_album       = $model->get( array( 'id' => $rtmedia_query->media_query['album_id'] ) );
			$album_move_details = $model->get_media( array( 'id' => $album_id ), false, false );

			// Must own the source album (it gets deleted); target just needs to accept uploads.
			$can_merge = ! empty( $source_album ) && rtmedia_current_user_can_manage_media( $source_album[0] )
				&& ! empty( $album_move_details ) && rtmedia_current_user_can_add_to_album( $album_move_details[0]->id );

			if ( $can_merge ) {
				$album_contents = $model->get( array( 'album_id' => $rtmedia_query->media_query['album_id'] ), false, false );

				foreach ( $album_contents as $album_media ) {
					$post_array['ID']          = $album_media->media_id;
					$post_array['post_parent'] = $album_move_details[0]->media_id;

					wp_update_post( $post_array );
					$media->update( $album_media->id, array( 'album_id' => $album_move_details[0]->id ), $album_media->media_id );
				}

				$media->delete( $rtmedia_query->media_query['album_id'] );
			}
		}

		if ( isset( $rtmedia_query->media_query['context'] ) && 'group' === $rtmedia_query->media_query['context'] ) {
			if ( isset( $bp->version ) && version_compare( $bp->version, '12.0.0', 'ge' ) ) {
				$group_link = bp_get_group_url( $bp->groups->current_group );
			} else {
				$group_link = bp_get_group_permalink( $bp->groups->current_group );
			}

			wp_safe_redirect( esc_url_raw( trailingslashit( $group_link ) . RTMEDIA_MEDIA_SLUG . '/album/' ) );
		} else {
			wp_safe_redirect( esc_url_raw( trailingslashit( get_rtmedia_user_link( get_current_user_id() ) ) . RTMEDIA_MEDIA_SLUG . '/album/' ) );
		}

		exit;
	}

	/**
	 * Show comments and perform operations.
	 *
	 * @return bool|void
	 */
	public function check_return_comments() {
		global $rtmedia_query;

		// Check if $rtmedia_query and its nested properties are defined.
		if ( ! isset( $rtmedia_query )
		|| ! isset( $rtmedia_query->action_query )
		|| ! isset( $rtmedia_query->action_query->action )
		|| 'comment' !== $rtmedia_query->action_query->action ) {
			return;
		}

		if ( isset( $rtmedia_query->action_query->id ) ) {
			/**
			 * /media/comments [POST]
			 * Post a comment to the album by post id
			 */
			$nonce           = wp_unslash( filter_input( INPUT_POST, 'rtmedia_comment_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
			$comment_content = sanitize_text_field( wp_unslash( filter_input( INPUT_POST, 'comment_content', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ) );

			if ( wp_verify_nonce( $nonce, 'rtmedia_comment_nonce' ) ) {
				$comment_activity_id = false;

				// if comment has media then make it true.
				$comment_with_media = false;

				// comment media id array.
				$rtmedia_attached_files = filter_input( INPUT_POST, 'rtMedia_attached_files', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );

				if ( empty( $comment_content ) && is_array( $rtmedia_attached_files ) && empty( $rtmedia_attached_files ) ) {
					return false;
				}

				// is comment is empty then add content content space.
				if ( strstr( $comment_content, 'nbsp' ) ) {
					$comment_content = '&nbsp;';
				}

				// save the old content for activity.
				$comment_content_old = $comment_content;

				// for mention of username in the comment content.
				if ( function_exists( 'bp_activity_at_name_filter' ) ) {
					$comment_content = bp_activity_at_name_filter( $comment_content );
				}

				if ( ! empty( $rtmedia_attached_files ) ) {
					if ( rtmedia_is_media_owner( $rtmedia_attached_files ) ) {
						// has media.
						$comment_with_media = true;

						// create new html for comment content.
						$obj_comment     = new RTMediaActivity( $rtmedia_attached_files[0], 0, $comment_content );
						$comment_content = $obj_comment->create_activity_html( 'comment-media' );
					} else {
						unset( $_POST['rtMedia_attached_files'] );
						$rtmedia_attached_files = array();
					}
				}

				$comment = new RTMediaComment();

				$attr = $this->rtmedia_deep_sanitize_post( $_POST );

				$media_model = new RTMediaModel();
				$result      = $media_model->get( array( 'id' => $rtmedia_query->action_query->id ) );

				$attr['comment_content'] = $comment_content;

				if ( ! isset( $attr['comment_post_ID'] ) ) {
					$attr['comment_post_ID'] = $result[0]->media_id;
				}

				$id = $comment->add( $attr );

				if ( $comment_with_media && $id ) {
					update_comment_meta( $id, 'rtmedia_comment_media_id', $rtmedia_attached_files[0] );
					add_rtmedia_meta( $rtmedia_attached_files[0], 'rtmedia_media_used', array( 'comment' => $id ) );
				}

				if ( ! is_null( $result[0]->activity_id ) ) {
					global $rtmedia_buddypress_activity;

					remove_action(
						'bp_activity_comment_posted',
						array(
							$rtmedia_buddypress_activity,
							'comment_sync',
						),
						10
					);

					// Remove duplicate media from activity.
					remove_filter( 'bp_activity_content_before_save', array( $rtmedia_buddypress_activity, 'bp_activity_content_before_save' ) );

					if ( function_exists( 'bp_activity_new_comment' ) ) {
						// comment content add to new.
						$activity_content = $comment_content_old;

						// if activity has media in it create an html for it.
						if ( class_exists( 'RTMediaActivity' ) && $comment_with_media ) {
							$obj_comment      = new RTMediaActivity( $rtmedia_attached_files[0], 0, $comment_content_old );
							$activity_content = $obj_comment->create_activity_html();
						}

						$comment_activity_id = bp_activity_new_comment(
							array(
								'content'     => $activity_content,
								'activity_id' => $result[0]->activity_id,
							)
						);

						do_action( 'rtm_bp_activity_comment_posted', $comment_activity_id, $result[0] ); /* phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy public naming retained for backward compatibility; renaming breaks dependent themes/add-ons. */
					}
				}

				if ( ! empty( $comment_activity_id ) ) {

					// add activity id in comment meta fields.
					update_comment_meta( $id, 'activity_id', $comment_activity_id );

					// change comment media activity id to current activity id.
					if ( $comment_with_media && is_array( $rtmedia_attached_files ) && ! empty( $rtmedia_attached_files[0] ) && class_exists( 'RTMediaModel' ) ) {
						$rtmedia_model = new RTMediaModel();
						$rtmedia_model->update(
							array(
								'activity_id' => $comment_activity_id,
							),
							array(
								'id' => $rtmedia_attached_files[0],
							)
						);
					}
				}
				$_rt_ajax = sanitize_text_field( filter_input( INPUT_POST, 'rtajax', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );

				if ( ! empty( $_rt_ajax ) ) {
					global $wpdb;

					$comments = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $wpdb->comments WHERE comment_ID = %d limit 100", $id ), ARRAY_A ); // phpcs:ignore
					// @todo: Change a.rtmedia-comment-like-click attribute to data-comment-id from data-comment_id in rtmedia-likes (https://github.com/rtCamp/rtmedia-likes) addon.
					echo rmedia_single_comment( $comments ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Contains data-* attributes.
					exit;
				}
			} else {
				esc_html_e( 'Ooops !!! Invalid access. No nonce was found !!', 'buddypress-media' );
			}
		}
	}

	/**
	 * Check delete comment operation.
	 *
	 * @return bool|void
	 */
	public function check_delete_comments() {
		global $rtmedia_query;

		// Only act on an explicit delete-comment request (guard was previously inverted).
		if ( empty( $rtmedia_query->action_query->action ) || 'delete-comment' !== $rtmedia_query->action_query->action ) {
			return;
		}

		// Nonce check.
		$nonce = sanitize_text_field( filter_input( INPUT_POST, 'rtmedia_delete_comment_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'rtmedia_delete_comment' ) ) {
			return false;
		}

		/**
		 * /media/id/delete-comment [POST]
		 * Delete Comment by Comment ID
		 */
		$_comment_id = filter_input( INPUT_POST, 'comment_id', FILTER_SANITIZE_NUMBER_INT );
		if ( empty( $_comment_id ) ) {
			return false;
		}

		// Comment author, the media's author, or an admin only.
		if ( ! $this->rtmedia_current_user_can_delete_comment( $_comment_id ) ) {
			return false;
		}

		echo wp_kses( $this->rtmedia_delete_comment_and_activity( $_comment_id ), RTMedia::expanded_allowed_tags() );

		exit;
	}

	/**
	 * Whether the current user may delete a comment: admin, comment author, or media author.
	 *
	 * @param int $comment_id Comment id.
	 *
	 * @return bool
	 */
	public function rtmedia_current_user_can_delete_comment( $comment_id ) {
		$current_user_id = get_current_user_id();

		if ( ! $current_user_id ) {
			return false;
		}

		if ( function_exists( 'is_rt_admin' ) && is_rt_admin() ) {
			return true;
		}

		$comment = get_comment( $comment_id );
		if ( empty( $comment ) ) {
			return false;
		}

		// Comment author.
		if ( intval( $comment->user_id ) === intval( $current_user_id ) ) {
			return true;
		}

		// Author of the media the comment is on. media_id is not unique — several rtMedia
		// rows can point at one attachment and so share a single comment thread — so every
		// matching row must be checked, not just the first.
		if ( ! empty( $comment->comment_post_ID ) && class_exists( 'RTMediaModel' ) ) {
			$model = new RTMediaModel();
			$media = $model->get( array( 'media_id' => $comment->comment_post_ID ) );
			foreach ( (array) $media as $media_row ) {
				if ( isset( $media_row->media_author ) && intval( $media_row->media_author ) === intval( $current_user_id ) ) {
					return true;
				}
			}
		}

		// Same override hook the UI uses.
		if ( apply_filters( 'rtmedia_allow_comment_delete', false ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Deep sanitize post data.
	 *
	 * @param array $data Data array.
	 *
	 * @return array
	 */
	public function rtmedia_deep_sanitize_post( $data ) {
		$sanitized = array();

		foreach ( $data as $key => $value ) {
			if ( 'comment_content' === $key ) {
				$sanitized[ $key ] = wp_kses_post( $value );
			} elseif ( is_array( $value ) ) {
				$sanitized[ $key ] = $this->rtmedia_deep_sanitize_post( $value );
			} elseif ( is_numeric( $value ) ) {
				$sanitized[ $key ] = absint( $value );
			} elseif ( false !== filter_var( $value, FILTER_VALIDATE_URL ) ) {
				$sanitized[ $key ] = esc_url_raw( $value );
			} else {
				$sanitized[ $key ] = sanitize_text_field( $value );
			}
		}

		return $sanitized;
	}

	/**
	 * Delete comment from id.
	 *
	 * @param int $_comment_id Comment id.
	 *
	 * @return bool
	 */
	public function rtmedia_delete_comment_and_activity( $_comment_id ) {
		$comment     = new RTMediaComment();
		$id          = $_comment_id;
		$activity_id = get_comment_meta( $id, 'activity_id', true );

		if ( ! empty( $activity_id ) ) {
			if ( function_exists( 'bp_activity_delete_comment' ) ) { // if buddypress is active.
				$activity_deleted = bp_activity_delete_comment( $activity_id, $id );
				$delete           = bp_activity_delete(
					array(
						'id'   => $activity_id,
						'type' => 'activity_comment',
					)
				);
			}
		}

		$comment_deleted = $comment->remove( $id );

		return $comment_deleted;
	}

	/**
	 * Helper method to fetch allowed media types from each section
	 *
	 * @param array $allowed_type Allowed type data array.
	 *
	 * @return string
	 */
	public function get_allowed_type_name( $allowed_type ) {
		return $allowed_type['name'];
	}

	/**
	 * Validates all the attributes for gallery shortcode
	 *
	 * @global RTMedia $rtmedia
	 *
	 * @param array $attr Attributes array.
	 *
	 * @return bool
	 */
	public function sanitize_gallery_attributes( &$attr ) {
		global $rtmedia;

		$flag = true;

		if ( isset( $attr['media_type'] ) ) {
			$allowed_type_names = array_map( array( $this, 'get_allowed_type_name' ), $rtmedia->allowed_types );

			if ( 'all' === strtolower( $attr['media_type'] ) ) {
				$flag = $flag && true;

				unset( $attr['media_type'] );
			} elseif ( 'album' === strtolower( $attr['media_type'] ) ) {
				$flag = $flag && true;
			} else {
				$flag = $flag && in_array( $attr['media_type'], $allowed_type_names, true );
			}
		}

		if ( isset( $attr['order_by'] ) ) {
			$allowed_columns = array( 'date', 'views', 'downloads', 'ratings', 'likes', 'dislikes' );
			$allowed_columns = apply_filters( 'filter_allowed_sorting_columns', $allowed_columns ); /* phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy public naming retained for backward compatibility; renaming breaks dependent themes/add-ons. */
			$flag            = $flag && in_array( $attr['order_by'], $allowed_columns, true );

			if ( 'date' === strtolower( $attr['order_by'] ) ) {
				$attr['order_by'] = 'media_id';
			}
		}

		if ( isset( $attr['order'] ) ) {
			$flag = $flag && 'asc' === strtolower( $attr['order'] ) || 'desc' === strtolower( $attr['order'] );
		}

		return $flag;
	}

	/**
	 * Update global rtmedia query.
	 *
	 * @param array $attr Attributes array.
	 */
	public function update_global_query( $attr ) {
		global $rtmedia_query;

		$rtmedia_query->query( $attr );
	}

	/**
	 * Filter to change the template path independent of the plugin
	 *
	 * @return string
	 */
	public function get_default_template() {
		return apply_filters( 'rtmedia_media_template_include', self::locate_template( 'main', '' ) );
	}

	/**
	 * Template Locator
	 *
	 * @param bool|string $template Template name.
	 * @param bool|string $context Context to locate template.
	 * @param bool|string $url Template url.
	 *
	 * @return string
	 */
	public static function locate_template( $template = false, $context = false, $url = false ) {
		$located = '';

		if ( ! $template ) {
			global $rtmedia_query;

			if ( is_rtmedia_album_gallery() ) {
				$template = 'album-gallery';
			} elseif ( is_rtmedia_album() || is_rtmedia_gallery() ) {
				$template = 'media-gallery';

				if ( is_rtmedia_album() && isset( $rtmedia_query->media_query ) && 'edit' === $rtmedia_query->action_query->action
				) {
					if ( isset( $rtmedia_query->media_query['album_id'] ) && rtmedia_current_user_can_manage_album( $rtmedia_query->media_query['album_id'] ) ) {
						$template = 'album-single-edit';
					}
				}
			} elseif ( is_rtmedia_single() ) {
				$template = 'media-single';

				if ( 'edit' === $rtmedia_query->action_query->action ) {
					$template = 'media-single-edit';
				}
			} else {
				return null;
			}

			$template = apply_filters( 'rtmedia_template_filter', $template );
		}

		$context = apply_filters( 'rtmedia_context_filter', $context );

		// check and exit if $template contains relative path.
		if ( false !== strpos( $template, '.' ) ) {
			die( 'No Cheating' );
		}

		$template_name = $template . '.php';

		if ( false === $context ) {
			$context = 'media/';
		}

		if ( '' !== $context ) {
			$context .= '/';
		}

		$path   = 'rtmedia/' . $context;
		$ogpath = 'templates/' . $context;

		if ( file_exists( trailingslashit( get_stylesheet_directory() ) . $path . $template_name ) ) {
			if ( $url ) {
				$located = trailingslashit( get_stylesheet_directory_uri() ) . $path . $template_name;
			} else {
				$located = trailingslashit( get_stylesheet_directory() ) . $path . $template_name;
			}
		} elseif ( file_exists( trailingslashit( get_template_directory() ) . $path . $template_name ) ) {
			if ( $url ) {
				$located = trailingslashit( get_template_directory_uri() ) . $path . $template_name;
			} else {
				$located = trailingslashit( get_template_directory() ) . $path . $template_name;
			}
		} else {
			if ( $url ) {
				$located = trailingslashit( RTMEDIA_URL ) . $ogpath . $template_name;
			} else {
				$located = trailingslashit( RTMEDIA_PATH ) . $ogpath . $template_name;
			}
			$located = apply_filters( 'rtmedia_located_template', $located, $url, $ogpath, $template_name ); // filter for rtmedia pro.

		}

		return $located;
	}

	/**
	 * Filters array of rtMedia supported thumbnail sizes
	 *
	 * @param array $sizes Array of sizes.
	 *
	 * @return array $sizes
	 */
	public function filter_image_sizes_details( $sizes ) {
		global $rtmedia;

		$sizes = array(
			'rt_media_thumbnail'      => array(
				'width'  => $rtmedia->options['defaultSizes_photo_thumbnail_width'],
				'height' => $rtmedia->options['defaultSizes_photo_thumbnail_height'],
				'crop'   => ! ( ( 0 === intval( $rtmedia->options['defaultSizes_photo_thumbnail_crop'] ) ) ),
			),
			'rt_media_activity_image' => array(
				'width'  => $rtmedia->options['defaultSizes_photo_medium_width'],
				'height' => $rtmedia->options['defaultSizes_photo_medium_height'],
				'crop'   => ! ( ( 0 === intval( $rtmedia->options['defaultSizes_photo_medium_crop'] ) ) ),
			),
			'rt_media_single_image'   => array(
				'width'  => $rtmedia->options['defaultSizes_photo_large_width'],
				'height' => $rtmedia->options['defaultSizes_photo_large_height'],
				'crop'   => ! ( ( 0 === intval( $rtmedia->options['defaultSizes_photo_large_crop'] ) ) ),
			),
			'rt_media_featured_image' => array(
				'width'  => $rtmedia->options['defaultSizes_featured_default_width'],
				'height' => $rtmedia->options['defaultSizes_featured_default_height'],
				'crop'   => ! ( ( 0 === intval( $rtmedia->options['defaultSizes_featured_default_crop'] ) ) ),
			),
		);

		return $sizes;
	}
}
