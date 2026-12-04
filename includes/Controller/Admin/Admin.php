<?php
/**
 * All things related to the admin.
 *
 * @package CourierNotices\Controller\Admin
 */

namespace CourierNotices\Controller\Admin;

use CourierNotices\Controller\Controller_Interface;
use CourierNotices\Model\Courier_Notice\Data;

/**
 * Admin Class
 */
class Admin implements Controller_Interface {


	/**
	 * Register Actions
	 *
	 * @since 1.0
	 */
	public function register_actions(): void {
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );

		add_action( 'manage_courier_notice_posts_custom_column', array( $this, 'manage_posts_custom_column' ), 10, 2 );
		add_filter( 'manage_courier_notice_posts_columns', array( $this, 'manage_posts_columns' ), 998 );
		add_filter( 'post_class', array( $this, 'add_expired_row_class' ), 10, 3 );
		add_filter( 'post_row_actions', array( $this, 'add_expired_row_actions' ), 10, 2 );
		add_action( 'admin_action_courier_reactivate_notice', array( $this, 'handle_reactivate_notice_action' ) );

		add_filter( 'post_updated_messages', array( $this, 'post_updated_messages' ), 10, 1 );

		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_styles' ) );

		add_action( 'restrict_manage_posts', array( $this, 'filter_courier_notices' ), 10, 2 );

		if ( ! empty( $_GET['post_type'] ) && 'courier_notice' === $_GET['post_type'] ) { // @codingStandardsIgnoreLine
			add_filter( 'months_dropdown_results', '__return_empty_array' );
		}
	}


	/**
	 * Override the publish message to not show a link to the notice
	 *
	 * @since 1.0
	 * @param array $messages Array of post type messages
	 *
	 * @return array Array of messages
	 */
	public function post_updated_messages( $messages ) {
		$messages['courier_notice'][6] = esc_html__( 'Courier Notice Published.', 'courier-notices' );

		return $messages;
	}


	/**
	 * Add custom columns.
	 *
	 * @since 1.0
	 *
	 * @param array $columns The post columns.
	 *
	 * @return array
	 */
	public function manage_posts_columns( $columns ) {
		if ( empty( $_GET['post_type'] ) || 'courier_notice' !== $_GET['post_type'] ) { // @codingStandardsIgnoreLine
			return $columns;
		}

		unset( $columns['date'] );

		return array_merge(
			$columns,
			array(
				'courier-summary'   => esc_html__( 'Summary', 'courier-notices' ),
				'courier-type'      => esc_html__( 'Type', 'courier-notices' ),
				'courier-style'     => esc_html__( 'Style', 'courier-notices' ),
				'courier-placement' => esc_html__( 'Placement', 'courier-notices' ),
				'courier-date'      => wp_kses(
					__( 'Expiration <a href="#" class="courier-info-icon courier-help" title="Non-expiry notices do not expire and will always be shown to users if the notice is not dismissable">?</a>', 'courier-notices' ),
					array(
						'a' => array(
							'href'  => array(),
							'title' => array(),
							'class' => array(),
						),
					)
				),
			)
		);
	}


	/**
	 * Populate custom columns.
	 *
	 * @since 1.0
	 *
	 * @param array $column  The column.
	 * @param int   $post_id The post ID.
	 */
	public function manage_posts_custom_column( $column, $post_id ) {
		global $post;

		switch ( $column ) {
			case 'courier-placement':
				echo esc_html( wp_strip_all_tags( get_the_term_list( $post_id, 'courier_placement', '', ', ' ) ) );
				break;
			case 'courier-style':
				echo esc_html( wp_strip_all_tags( get_the_term_list( $post_id, 'courier_style', '', ', ' ) ) );
				break;
			case 'courier-summary':
				$summary = apply_filters( 'courier_notices_the_content', get_post_field( 'post_content', $post_id ) );

				if ( ! empty( $summary ) ) {
					echo wp_kses_post( wp_trim_words( $summary, 20 ) );
				}
				break;
			case 'courier-type':
				$types = get_the_terms( $post->ID, 'courier_type' );

				$links = array();

				if ( ! empty( $types ) ) :
					?>
				<ul>
					<?php

					foreach ( $types as $term ) {
						$link    = get_edit_term_link( $term->term_id, 'courier_type' );
						$links[] = '<li class="courier-type courier_type-' . esc_attr( $term->slug ) . '"><a href="' . esc_url( $link ) . '" rel="tag" class="courier-content-wrapper"><span class="courier-icon icon-' . esc_attr( $term->slug ) . '"></span>' . $term->name . '</a></li>';
					}
					echo wp_kses_post( join( '', $links ) );
					?>
				</ul>
					<?php
				endif;
				break;
			case 'courier-date':
				$expiration = (int) get_post_meta( $post_id, '_courier_expiration', true );

				if ( ! empty( $expiration ) ) {
					$expiration_formatted = gmdate( get_option( 'date_format' ) . ' h:i A', $expiration );
					$is_expired           = $expiration < time();

					if ( $is_expired ) {
						// Show expired notice with red badge.
						echo '<span class="courier-expired-badge">';
						echo '<span class="dashicons dashicons-warning" style="margin-right: 5px;"></span>';
						echo '<span>' . esc_html__( 'EXPIRED', 'courier-notices' ) . '</span>';
						echo '</span><br>';
						echo '<span style="color: #666; font-size: 12px;">' . esc_html( $expiration_formatted ) . '</span>';
					} else {
						// Show active notice with normal formatting.
						echo '<span style="color: #0073aa;">' . esc_html( $expiration_formatted ) . '</span>';
					}
				} else {
					esc_html_e( 'Non-expiry', 'courier-notices' );
				}

				break;
		}
	}


	/**
	 * When a non global notice is being viewed that has been dismissed,
	 * alert the user that the person will not see this notice because it has been dismissed.
	 *
	 * @todo this could probably have a filter the output of the markup.
	 * @since 1.0
	 */
	public function admin_notices() {
		$current_screen = get_current_screen();

		if ( 'post' !== $current_screen->base || 'courier_notice' !== $current_screen->id ) {
			return;
		}

		global $post;

		if ( empty( $post ) ) {
			return;
		}

		if ( has_term( array( 'global' ), 'courier_scope', $post->ID ) && 'publish' === $post->post_status ) {
			?>
			<div class="notice notice-warning">
				<p>
					<span class="dashicons dashicons-admin-site"></span>
					<strong><?php esc_html_e( 'This is a global notice and may have been dismissed by some users. It is recommended that you create a new global notice to ensure every user sees your new information.', 'courier-notices' ); ?></strong>
				</p>
			</div>
			<?php
		}

		if ( ! has_term( array( 'dismissed' ), 'courier_status', $post->ID ) ) {
			return;
		}

		?>

		<div class="notice notice-dismissible notice-warning">
			<?php esc_html_e( 'This notice has already been dismissed. Any changes made will not be seen by the user.', 'courier-notices' ); ?>
			<a href="#" class="courier-reactivate-notice" data-courier-notice-id="<?php echo esc_attr( $post->ID ); ?>">
				<?php esc_html_e( 'Reactivate this notice', 'courier-notices' ); ?>
			</a>.
		</div>

		<?php
	}


	/**
	 * Enqueue our admin scripts.
	 *
	 * @since 1.0
	 *
	 * @param string $hook The hook.
	 */
	public function admin_enqueue_scripts( $hook ) {
		$courier_dependencies = array(
			'jquery',
			'jquery-ui-core',
			'jquery-ui-autocomplete',
			'jquery-ui-datepicker',
			'jquery-ui-tooltip',
		);

		if ( ! in_array( $hook, array( 'post-new.php', 'post.php', 'edit.php', 'courier_notice_page_courier' ), true ) ) {
			return;
		}

		global $current_screen, $post;

		// These hooks fire for every post type, and the core Posts list has no post_type query arg.
		$screen = get_current_screen();

		if ( 'courier_notice_page_courier' !== $hook && ( null === $screen || 'courier_notice' !== $screen->post_type ) ) {
			return;
		}

		$status    = '';
		$post_type = '';

		if ( ! empty( $post ) ) {
			$status    = get_post_status( $post );
			$post_type = get_post_type( $post );

			if ( 'courier_notice' !== $post_type ) {
				return;
			}
		}

		if ( 'courier_notice_page_courier' === $hook ) {
			$courier_dependencies[] = 'wp-color-picker';
		}

		wp_enqueue_script(
			'courier-notices-admin',
			COURIER_NOTICES_PLUGIN_URL . 'js/courier-notices-admin.js',
			$courier_dependencies,
			COURIER_NOTICES_VERSION,
			true
		);

		$current_user = wp_get_current_user();

		$strings = array(
			'expired'        => esc_html__( 'Expired', 'courier-notices' ),
			'label'          => esc_html__( 'Expired', 'courier-notices' ),
			'copy'           => esc_html__( 'Copy this shortcode to your clipboard', 'courier-notices' ),
			'copied'         => esc_html__( 'Courier Notice shortcode has been copied to your clipboard.', 'courier-notices' ),
			'confirm_delete' => esc_html__( 'Confirm Delete?', 'courier-notices' ),
			'deleting'       => esc_html__( 'Deleting...', 'courier-notices' ),
		);

		$strings = apply_filters( 'courier_notices_admin_strings', $strings ); // Allow filtering of localization strings.

		$courier_notices_admin_data = array(
			'post_id'             => ! is_null( $post ) ? $post->ID : 0,
			'post_type'           => ! is_null( $post ) ? $post->post_type : $current_screen->post_type,
			'site_uri'            => site_url(),
			'screen'              => $current_screen->base,
			'post_status'         => $status,
			'reactivate_endpoint' => get_rest_url( get_current_blog_id(), '/courier-notices/v1/reactivate/' ),
			'settings_endpoint'   => get_rest_url( get_current_blog_id(), '/courier-notices/v1/settings/' ),
			'dateFormat'          => get_option( 'date_format' ),
			'settings_nonce'      => wp_create_nonce( 'wp_rest' ),
			'add_nonce'           => wp_create_nonce( 'courier_notices_add_type_nonce' ),
			'update_nonce'        => wp_create_nonce( 'courier_notices_update_type_nonce' ),
			'delete_nonce'        => wp_create_nonce( 'courier_notices_delete_type_nonce' ),
			'dismiss_nonce'       => wp_create_nonce( 'courier_notices_dismiss_nonce' ),
			'current_user'        => array(
				'ID'           => $current_user->ID,
				'display_name' => $current_user->display_name,
			),
			'version'             => COURIER_NOTICES_VERSION,
			'strings'             => $strings,
		);

		$courier_notices_admin_data = apply_filters( 'courier_notices_admin_data', $courier_notices_admin_data ); // Allow filtering of the entire localized dataset.

		wp_localize_script(
			'courier-notices-admin',
			'courier_notices_admin_data',
			$courier_notices_admin_data
		);
	}


	/**
	 * Enqueue our admin styles.
	 *
	 * @since 1.0
	 *
	 * @param string $hook The hook.
	 */
	public function admin_enqueue_styles( $hook ) {
		wp_enqueue_style(
			'courier-notices-admin-global',
			COURIER_NOTICES_PLUGIN_URL . 'css/courier-notices-admin-global.css',
			array(),
			COURIER_NOTICES_VERSION
		);

		if ( ! in_array( $hook, array( 'post-new.php', 'post.php', 'edit.php', 'courier_notice_page_courier' ), true ) ) {
			return;
		}

		// These hooks fire for every post type, and the core Posts list has no post_type query arg.
		$screen = get_current_screen();

		if ( 'courier_notice_page_courier' !== $hook && ( null === $screen || 'courier_notice' !== $screen->post_type ) ) {
			return;
		}

		wp_enqueue_style(
			'courier-notices-admin',
			COURIER_NOTICES_PLUGIN_URL . 'css/courier-notices-admin.css',
			array(),
			COURIER_NOTICES_VERSION
		);

		wp_add_inline_style( 'courier-notices-admin', courier_notices_get_css() );

		if ( ! in_array( $hook, array( 'courier_notice_page_courier' ), true ) ) {
			return;
		}

		wp_enqueue_style( 'wp-color-picker' );
	}


	/**
	 * Get a timestamp based on a date and duration
	 * The duration should be the number of months
	 *
	 * @since 1.0
	 *
	 * @todo this should be moved to the helpers
	 *
	 * @throws \Exception If anything goes wrong.
	 *
	 * @param string $date     The date to get the timestamp for.
	 * @param string $duration The duration.
	 *
	 * @return int
	 */
	private function get_timestamp( $date, $duration ) {
		$date_time = new \DateTime( $date );
		$old_day   = $date_time->format( 'd' );

		$date_time->add( new \DateInterval( 'P' . $duration . 'M' ) );

		$new_day = $date_time->format( 'd' );

		if ( $old_day !== $new_day ) {
			$date_time->sub( new \DateInterval( 'P' . $new_day . 'D' ) );
		}

		return $date_time->getTimestamp();
	}


	/**
	 * Allow for filtering of notices
	 *
	 * @since 1.0
	 *
	 * @param string $post_type The post type.
	 * @param string $which     Which notice.
	 */
	public function filter_courier_notices( $post_type, $which ) {
		if ( 'courier_notice' !== $post_type ) {
			return;
		}

		// A list of taxonomy slugs to filter by.
		$taxonomies = array( 'courier_type', 'courier_style', 'courier_placement', 'courier_status' );

		foreach ( $taxonomies as $taxonomy_slug ) {

			$taxonomy_obj  = get_taxonomy( $taxonomy_slug );
			$taxonomy_name = $taxonomy_obj->labels->name;
			$selected      = ( isset( $_GET[ $taxonomy_slug ] ) && '' !== $_GET[ $taxonomy_slug ] ) ? sanitize_text_field( $_GET[ $taxonomy_slug ] ) : ''; // @codingStandardsIgnoreLine

			wp_dropdown_categories(
				array(
					// translators: %1$s escaped taxonomy name.
					'show_option_all' => sprintf( __( 'All %1$s', 'courier-notices' ), esc_html( $taxonomy_name ) ),
					'orderby'         => 'name',
					'taxonomy'        => $taxonomy_slug,
					'value_field'     => 'slug',
					'name'            => $taxonomy_slug,
					'hide_empty'      => false,
					'selected'        => $selected,
				)
			);
		}
	}


	/**
	 * Add a CSS class to expired notice rows in the admin list table.
	 *
	 * @since 1.0
	 *
	 * @param array  $classes An array of post classes.
	 * @param string $class   A comma-separated list of additional classes added to the post.
	 * @param int    $post_id The post ID.
	 *
	 * @return array Modified array of post classes.
	 */
	public function add_expired_row_class( $classes, $class, $post_id ) {
		if ( 'courier_notice' !== get_post_type( $post_id ) ) {
			return $classes;
		}

		$expiration = (int) get_post_meta( $post_id, '_courier_expiration', true );

		if ( ! empty( $expiration ) && $expiration < time() ) {
			$classes[] = 'courier-notice-expired';
		}

		return $classes;
	}


	/**
	 * Add a "Reactivate" action to expired notices in the row actions menu.
	 *
	 * @since 1.0
	 *
	 * @param array    $actions An array of row action links.
	 * @param \WP_Post $post    The post object.
	 *
	 * @return array Modified array of row action links.
	 */
	public function add_expired_row_actions( $actions, $post ) {
		if ( 'courier_notice' !== $post->post_type ) {
			return $actions;
		}

		$expiration = (int) get_post_meta( $post->ID, '_courier_expiration', true );

		// Only show reactivate action for expired notices.
		if ( ! empty( $expiration ) && $expiration < time() ) {
			$reactivate_url = add_query_arg(
				array(
					'action' => 'courier_reactivate_notice',
					'nonce'  => wp_create_nonce( 'courier_reactivate_notice_' . $post->ID ),
					'notice' => $post->ID,
				),
				admin_url( 'admin.php' )
			);

			$actions['reactivate'] = sprintf(
				'<a href="%s" class="courier-reactivate-notice-link" data-courier-notice-id="%d">%s</a>',
				esc_url( $reactivate_url ),
				(int) $post->ID,
				esc_html__( 'Reactivate', 'courier-notices' )
			);
		}

		return $actions;
	}


	/**
	 * No-JS fallback for the row-action Reactivate link. The link carried
	 * this action name and a nonce for years with no handler behind it —
	 * see COURIER-1031. The JS path posts to the REST route instead.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function handle_reactivate_notice_action() {
		$notice_id = isset( $_GET['notice'] ) ? absint( $_GET['notice'] ) : 0;
		$nonce     = isset( $_GET['nonce'] ) ? sanitize_key( wp_unslash( $_GET['nonce'] ) ) : '';

		if ( false === wp_verify_nonce( $nonce, 'courier_reactivate_notice_' . $notice_id ) ) {
			wp_die( esc_html__( 'Invalid nonce.', 'courier-notices' ), '', array( 'response' => 403 ) );
		}

		if ( ! current_user_can( 'edit_post', $notice_id ) ) {
			wp_die( esc_html__( 'You are not allowed to reactivate this notice.', 'courier-notices' ), '', array( 'response' => 403 ) );
		}

		$result = ( new Data() )->reactivate_notice( $notice_id );

		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 404 ) );
		}

		$redirect = wp_get_referer();

		if ( false === $redirect ) {
			$redirect = admin_url( 'edit.php?post_type=courier_notice' );
		}

		wp_safe_redirect( $redirect );
		exit;
	}
}
