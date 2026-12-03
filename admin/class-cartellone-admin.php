<?php

namespace Cartellone;

/**
 * Admin functionality.
 */
class Admin {

	/**
	 * Settings instance.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Data instance.
	 *
	 * @var Data
	 */
	private $data;

	/**
	 * Plugin slug.
	 *
	 * @var string
	 */
	private $plugin_name = 'cartellone';

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings instance.
	 * @param Data     $data Data instance.
	 */
	public function __construct( Settings $settings, Data $data ) {
		$this->settings = $settings;
		$this->data     = $data;
	}

	/**
	 * Run hooks.
	 */
	public function run() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post_spettacoli', array( $this, 'save_meta_box' ) );
		add_filter( 'manage_spettacoli_posts_columns', array( $this, 'manage_posts_columns' ) );
		add_action( 'manage_spettacoli_posts_custom_column', array( $this, 'manage_posts_custom_column' ), 10, 2 );
		add_filter( 'post_row_actions', array( $this, 'add_duplicate_row_action' ), 10, 2 );
		add_action( 'admin_post_cartellone_duplicate_spettacolo', array( $this, 'duplicate_spettacolo' ) );

		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
	}

	/**
	 * Enqueue admin styles.
	 */
	public function enqueue_styles() {
		$screen = get_current_screen();

		if ( ! $screen instanceof \WP_Screen ) {
			return;
		}

		if ( 'spettacoli' === $screen->post_type ) {
			wp_enqueue_style(
				$this->plugin_name . '-admin',
				CARTELLONE_URL . 'admin/css/cartellone-admin.css',
				array(),
				CARTELLONE_VERSION,
				'all'
			);

			wp_enqueue_style(
				'jquery-ui',
				'https://ajax.googleapis.com/ajax/libs/jqueryui/1.12.1/themes/smoothness/jquery-ui.css',
				array(),
				null
			);

			wp_enqueue_style(
				$this->plugin_name . '-timepicker',
				CARTELLONE_URL . 'admin/css/jquery.ui.timepicker.css',
				array( 'jquery-ui' ),
				CARTELLONE_VERSION,
				'all'
			);
		}
	}

	/**
	 * Enqueue admin scripts.
	 */
	public function enqueue_scripts() {
		$screen = get_current_screen();

		if ( ! $screen instanceof \WP_Screen ) {
			return;
		}

		if ( 'spettacoli' === $screen->post_type ) {
			wp_enqueue_script(
				'jquery-ui-timepicker',
				CARTELLONE_URL . 'admin/js/jquery.ui.timepicker.js',
				array( 'jquery-ui-datepicker' ),
				CARTELLONE_VERSION,
				false
			);

			wp_enqueue_script(
				$this->plugin_name . '-admin',
				CARTELLONE_URL . 'admin/js/cartellone-admin.js',
				array( 'jquery', 'jquery-ui-datepicker', 'jquery-ui-timepicker' ),
				CARTELLONE_VERSION,
				false
			);
		}

		if ( 'spettacoli_page_cartellone' === $screen->id ) {
			wp_enqueue_media();
		}
	}

	/**
	 * Add settings page under Spettacoli menu.
	 */
	public function add_admin_menu() {
		add_submenu_page(
			'edit.php?post_type=' . CARTELLONE_CPT,
			__( 'Cartellone Settings', 'cartellone' ),
			__( 'Settings', 'cartellone' ),
			'manage_options',
			'cartellone',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Render settings page.
	 */
	public function render_settings_page() {
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'cartellone' );
				do_settings_sections( 'cartellone' );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render meta box.
	 *
	 * @param \WP_Post $post Post object.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( '_cartellone_nonce', 'cartellone_nonce' );

		$evdata = new Data( $post->ID );
		$ev     = $evdata->get_data();

		require CARTELLONE_PATH . 'admin/partials/cartellone-admin-render-meta-box.php';
	}

	/**
	 * Add meta box.
	 */
	public function add_meta_box() {
		add_meta_box(
			$this->plugin_name,
			__( 'Event details', 'cartellone' ),
			array( $this, 'render_meta_box' ),
			'spettacoli',
			'normal',
			'core'
		);
	}

	/**
	 * Save meta box.
	 *
	 * @param int $post_id Post ID.
	 */
	public function save_meta_box( $post_id ) {
		if ( ! isset( $_POST['cartellone_nonce'] ) || ! wp_verify_nonce( $_POST['cartellone_nonce'], '_cartellone_nonce' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$mbdata = new Data( $post_id );
		$mbdata->hydrate_from_request();
		$mbdata->save_data();
	}

	/**
	 * Add the duplicate action to the events list.
	 *
	 * @param array    $actions Post row actions.
	 * @param \WP_Post $post    Post object.
	 * @return array
	 */
	public function add_duplicate_row_action( $actions, $post ) {
		if ( ! $post instanceof \WP_Post || CARTELLONE_CPT !== $post->post_type || 'trash' === $post->post_status ) {
			return $actions;
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}

		$post_type = get_post_type_object( CARTELLONE_CPT );
		if ( ! $post_type || ! current_user_can( $post_type->cap->create_posts ) ) {
			return $actions;
		}

		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'cartellone_duplicate_spettacolo',
					'post'   => $post->ID,
				),
				admin_url( 'admin-post.php' )
			),
			'cartellone_duplicate_' . $post->ID
		);

		$actions['cartellone_duplicate'] = sprintf(
			'<a href="%1$s" aria-label="%2$s">%3$s</a>',
			esc_url( $url ),
			esc_attr(
				sprintf(
					/* translators: %s: event title. */
					__( 'Duplicate "%s" as a draft', 'cartellone' ),
					$post->post_title
				)
			),
			esc_html__( 'Duplicate as draft', 'cartellone' )
		);

		return $actions;
	}

	/**
	 * Duplicate an event as a draft and open it for editing.
	 */
	public function duplicate_spettacolo() {
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;

		if ( ! $post_id ) {
			wp_die( esc_html__( 'Invalid event.', 'cartellone' ) );
		}

		check_admin_referer( 'cartellone_duplicate_' . $post_id );

		$source_post = get_post( $post_id );
		if ( ! $source_post instanceof \WP_Post || CARTELLONE_CPT !== $source_post->post_type || 'trash' === $source_post->post_status ) {
			wp_die( esc_html__( 'The event cannot be duplicated.', 'cartellone' ) );
		}

		if ( ! current_user_can( 'edit_post', $source_post->ID ) ) {
			wp_die( esc_html__( 'You are not allowed to duplicate this event.', 'cartellone' ) );
		}

		$post_type = get_post_type_object( CARTELLONE_CPT );
		if ( ! $post_type || ! current_user_can( $post_type->cap->create_posts ) ) {
			wp_die( esc_html__( 'You are not allowed to create events.', 'cartellone' ) );
		}

		$duplicate_id = $this->create_draft_duplicate( $source_post );
		if ( is_wp_error( $duplicate_id ) ) {
			wp_die(
				esc_html( $duplicate_id->get_error_message() ),
				esc_html__( 'Event duplication failed', 'cartellone' ),
				array( 'back_link' => true )
			);
		}

		$edit_url = add_query_arg(
			array(
				'action' => 'edit',
				'post'   => $duplicate_id,
			),
			admin_url( 'post.php' )
		);

		wp_safe_redirect( $edit_url );
		exit;
	}

	/**
	 * Create a draft containing the source event's data.
	 *
	 * @param \WP_Post $source_post Source event.
	 * @return int|\WP_Error
	 */
	private function create_draft_duplicate( $source_post ) {
		$post_data = array(
			'post_author'           => get_current_user_id(),
			'post_content'          => $source_post->post_content,
			'post_content_filtered' => $source_post->post_content_filtered,
			'post_excerpt'          => $source_post->post_excerpt,
			'post_status'           => 'draft',
			'post_title'            => sprintf(
				/* translators: %s: original event title. */
				__( '%s (copy)', 'cartellone' ),
				$source_post->post_title
			),
			'post_type'             => CARTELLONE_CPT,
			'comment_status'        => $source_post->comment_status,
			'ping_status'           => $source_post->ping_status,
			'post_name'             => '',
			'post_password'         => '',
			'post_parent'           => 0,
			'menu_order'            => $source_post->menu_order,
		);

		$duplicate_id = wp_insert_post( $post_data, true );
		if ( is_wp_error( $duplicate_id ) ) {
			return $duplicate_id;
		}

		$excluded_meta = array(
			'_edit_last',
			'_edit_lock',
			'_wp_desired_post_slug',
			'_wp_old_slug',
			'_wp_trash_meta_status',
			'_wp_trash_meta_time',
		);
		$excluded_meta = apply_filters( 'cartellone_duplicate_excluded_meta_keys', $excluded_meta, $source_post->ID );

		foreach ( get_post_meta( $source_post->ID ) as $meta_key => $meta_values ) {
			if ( in_array( $meta_key, $excluded_meta, true ) ) {
				continue;
			}

			foreach ( $meta_values as $meta_value ) {
				$result = add_post_meta( $duplicate_id, $meta_key, $meta_value );
				if ( false === $result ) {
					wp_delete_post( $duplicate_id, true );

					return new \WP_Error(
						'cartellone_duplicate_meta',
						__( 'The event metadata could not be copied.', 'cartellone' )
					);
				}
			}
		}

		foreach ( get_object_taxonomies( CARTELLONE_CPT, 'names' ) as $taxonomy ) {
			$term_ids = wp_get_object_terms(
				$source_post->ID,
				$taxonomy,
				array( 'fields' => 'ids' )
			);

			if ( is_wp_error( $term_ids ) ) {
				wp_delete_post( $duplicate_id, true );

				return $term_ids;
			}

			$result = wp_set_object_terms( $duplicate_id, $term_ids, $taxonomy );
			if ( is_wp_error( $result ) ) {
				wp_delete_post( $duplicate_id, true );

				return $result;
			}
		}

		return $duplicate_id;
	}

	/**
	 * Manage posts columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function manage_posts_columns( $columns ) {
		return array(
			'cb'          => $columns['cb'],
			'title'       => __( 'Title', 'cartellone' ),
			'protagonisti' => __( 'Cast', 'cartellone' ),
			'data'        => __( 'Date', 'cartellone' ),
			'vivaticket'  => '<span class="dashicons dashicons-tickets-alt"></span>',
			'date'        => __( 'Status', 'cartellone' ),
		);
	}

	/**
	 * Manage posts custom column.
	 *
	 * @param string $column Column name.
	 * @param int    $post_id Post ID.
	 */
	public function manage_posts_custom_column( $column, $post_id ) {
		$cdata = new Data( $post_id );
		$event = $cdata->get_data();

		switch ( $column ) {
			case 'protagonisti':
				echo esc_html( $event['protagonisti'] ?? '' );
				break;
			case 'data':
				if ( ! empty( $event['data'] ) ) {
					echo esc_html( date_i18n( 'D d/m/Y', (int) $event['data'] ) );
				}
				break;
			case 'vivaticket':
				if ( ! empty( $event['vivaticket'] ) ) {
					printf(
						'<a href="%s" target="_blank"><span class="dashicons dashicons-tickets-alt"></span></a>',
						esc_url( $event['vivaticket'] )
					);
				}
				break;
		}
	}
}
