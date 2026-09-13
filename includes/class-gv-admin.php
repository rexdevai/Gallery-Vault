<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class GV_Admin {

	public function __construct() {
		add_action( 'admin_menu',             array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts',  array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_gv_delete_gallery',    array( $this, 'ajax_delete_gallery' ) );
		add_action( 'wp_ajax_gv_delete_image',      array( $this, 'ajax_delete_image' ) );
		add_action( 'wp_ajax_gv_bulk_delete_images', array( $this, 'ajax_bulk_delete_images' ) );
		add_action( 'admin_init',             array( $this, 'maybe_flush_rules' ) );
		add_action( 'admin_init',             function() { GV_Database::maybe_migrate(); } );
		add_action( 'admin_post_gv_save_settings', array( $this, 'handle_save_settings' ) );
	}

	/**
	 * Flush rewrite rules once when plugin version changes.
	 * This ensures download rules added to add_rewrite_rule() are always live
	 * without requiring the user to manually save Settings > Permalinks.
	 */
	public function maybe_flush_rules() {
		if ( get_option( 'gv_flushed_version' ) !== GV_VERSION ) {
			GV_Database::add_rewrite_rule();
			flush_rewrite_rules();
			update_option( 'gv_flushed_version', GV_VERSION );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Menu                                                                 */
	/* ------------------------------------------------------------------ */

	public function register_menu() {
		add_menu_page(
			__( 'Gallery Vault', 'gallery-vault' ),
			__( 'Gallery Vault', 'gallery-vault' ),
			'manage_options',
			'gallery-vault',
			array( $this, 'page_list' ),
			'dashicons-images-alt2',
			30
		);

		add_submenu_page(
			'gallery-vault',
			__( 'All Galleries', 'gallery-vault' ),
			__( 'All Galleries', 'gallery-vault' ),
			'manage_options',
			'gallery-vault',
			array( $this, 'page_list' )
		);

		add_submenu_page(
			'gallery-vault',
			__( 'New Gallery', 'gallery-vault' ),
			__( 'New Gallery', 'gallery-vault' ),
			'manage_options',
			'gallery-vault-new',
			array( $this, 'page_new' )
		);

		add_submenu_page(
			'gallery-vault',
			__( 'Settings', 'gallery-vault' ),
			__( 'Settings', 'gallery-vault' ),
			'manage_options',
			'gallery-vault-settings',
			array( $this, 'page_settings' )
		);
	}

	/* ------------------------------------------------------------------ */
	/* Page: Settings                                                       */
	/* ------------------------------------------------------------------ */

	public function page_settings() {
		include GV_PLUGIN_DIR . 'templates/admin-settings.php';
	}

	/* ------------------------------------------------------------------ */
	/* Handle Settings form submission                                      */
	/* ------------------------------------------------------------------ */

	public function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}

		check_admin_referer( 'gv_save_settings', 'gv_settings_nonce' );

		$image_mb = isset( $_POST['gv_image_max_mb'] ) ? absint( $_POST['gv_image_max_mb'] ) : 10;
		$video_mb = isset( $_POST['gv_video_max_mb'] ) ? absint( $_POST['gv_video_max_mb'] ) : 200;

		// Sanity bounds
		$image_mb = max( 1, min( $image_mb, 2048 ) );
		$video_mb = max( 1, min( $video_mb, 2048 ) );

		GV_Settings::save( array(
			'image_max_mb' => $image_mb,
			'video_max_mb' => $video_mb,
		) );

		wp_redirect( admin_url( 'admin.php?page=gallery-vault-settings&gv_saved=1' ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Assets                                                               */
	/* ------------------------------------------------------------------ */

	public function enqueue_assets( $hook ) {
		$allowed_hooks = array(
			'toplevel_page_gallery-vault',
			'gallery-vault_page_gallery-vault-new',
		);

		// Also load on gallery detail (same top-level page, detected via query var)
		$is_detail = ( $hook === 'toplevel_page_gallery-vault' && isset( $_GET['gv_gallery'] ) );
		if ( ! in_array( $hook, $allowed_hooks, true ) && ! $is_detail ) return;

		wp_enqueue_style(
			'gv-admin',
			GV_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			GV_VERSION
		);

		wp_enqueue_script(
			'gv-admin',
			GV_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			GV_VERSION,
			true
		);

		wp_localize_script( 'gv-admin', 'GV', array(
			'ajax_url'   => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( 'gv_nonce' ),
			'admin_url'  => admin_url( 'admin.php?page=gallery-vault' ),
			'strings'    => array(
				'uploading'        => __( 'Uploading…', 'gallery-vault' ),
				'done'             => __( 'Done!', 'gallery-vault' ),
				'error'            => __( 'Upload error', 'gallery-vault' ),
				'confirm_gallery'  => __( 'Delete this entire gallery and all its images? This cannot be undone.', 'gallery-vault' ),
				'confirm_image'    => __( 'Delete this image? This cannot be undone.', 'gallery-vault' ),
				'confirm_bulk'     => __( 'Delete the selected items? This cannot be undone.', 'gallery-vault' ),
				'confirm_bulk_all' => __( 'You are about to delete ALL items. The gallery will also be deleted. This cannot be undone.', 'gallery-vault' ),
				'copied'           => __( 'Link copied!', 'gallery-vault' ),
				'select_to_delete' => __( 'Select at least one item to delete.', 'gallery-vault' ),
			),
		) );
	}

	/* ------------------------------------------------------------------ */
	/* Page: Gallery List                                                   */
	/* ------------------------------------------------------------------ */

	public function page_list() {
		// Handle single-gallery view
		if ( isset( $_GET['gv_gallery'] ) ) {
			$this->page_gallery_detail( absint( $_GET['gv_gallery'] ) );
			return;
		}

		$paged     = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$per_page  = 15;
		$galleries = GV_Database::get_all_galleries( $per_page, $paged );
		$total     = GV_Database::count_galleries();
		$pages     = ceil( $total / $per_page );

		include GV_PLUGIN_DIR . 'templates/admin-gallery-list.php';
	}

	/* ------------------------------------------------------------------ */
	/* Page: Single Gallery Detail                                          */
	/* ------------------------------------------------------------------ */

	private function page_gallery_detail( $gallery_id ) {
		$gallery = GV_Database::get_gallery( $gallery_id );
		if ( ! $gallery ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Gallery not found.', 'gallery-vault' ) . '</p></div>';
			return;
		}
		$images    = GV_Database::get_gallery_images( $gallery_id );
		$share_url = home_url( '/g/' . $gallery->share_token );
		include GV_PLUGIN_DIR . 'templates/admin-gallery-detail.php';
	}

	/* ------------------------------------------------------------------ */
	/* Page: New Gallery Upload                                             */
	/* ------------------------------------------------------------------ */

	public function page_new() {
		include GV_PLUGIN_DIR . 'templates/admin-new-gallery.php';
	}

	/* ------------------------------------------------------------------ */
	/* AJAX: Delete Gallery                                                 */
	/* ------------------------------------------------------------------ */

	public function ajax_delete_gallery() {
		check_ajax_referer( 'gv_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ) );
		}

		$gallery_id = absint( $_POST['gallery_id'] ?? 0 );
		if ( GV_Database::delete_gallery( $gallery_id ) ) {
			wp_send_json_success( array( 'message' => __( 'Gallery deleted.', 'gallery-vault' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Could not delete gallery.', 'gallery-vault' ) ) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* AJAX: Delete Single Image                                            */
	/* ------------------------------------------------------------------ */

	public function ajax_delete_image() {
		check_ajax_referer( 'gv_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ) );
		}
		$image_id = absint( $_POST['image_id'] ?? 0 );
		if ( GV_Database::delete_image( $image_id ) ) {
			wp_send_json_success( array( 'message' => __( 'Image deleted.', 'gallery-vault' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Could not delete image.', 'gallery-vault' ) ) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* AJAX: Bulk Delete Images                                             */
	/* ------------------------------------------------------------------ */

	public function ajax_bulk_delete_images() {
		check_ajax_referer( 'gv_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ) );
		}

		$gallery_id = absint( $_POST['gallery_id'] ?? 0 );
		$image_ids  = isset( $_POST['image_ids'] ) ? array_map( 'absint', (array) $_POST['image_ids'] ) : array();

		if ( ! $gallery_id || empty( $image_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'gallery-vault' ) ) );
		}

		foreach ( $image_ids as $id ) {
			GV_Database::delete_image( $id );
		}

		// If gallery is now empty, delete it entirely
		$remaining = GV_Database::get_gallery_images( $gallery_id );
		if ( empty( $remaining ) ) {
			GV_Database::delete_gallery( $gallery_id );
			wp_send_json_success( array( 'gallery_deleted' => true ) );
		}

		wp_send_json_success( array( 'gallery_deleted' => false ) );
	}
}
