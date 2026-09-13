<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class GV_Frontend {

	public function __construct() {
		add_action( 'init',              array( $this, 'register_rewrite' ) );
		add_action( 'template_redirect', array( $this, 'intercept_gallery_request' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_frontend' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Rewrite rule: /g/{token}                                             */
	/* ------------------------------------------------------------------ */

	public function register_rewrite() {
		GV_Database::add_rewrite_rule();
	}

	/* ------------------------------------------------------------------ */
	/* Intercept the request and render the gallery                         */
	/* ------------------------------------------------------------------ */

	public function intercept_gallery_request() {
		$token = get_query_var( 'gv_token', '' );
		if ( empty( $token ) ) return;

		// Download requests share the same gv_token — let GV_Download handle them.
		if ( get_query_var( 'gv_image_id', 0 ) || get_query_var( 'gv_zip', 0 ) ) return;

		$gallery = GV_Database::get_gallery_by_token( $token );

		if ( ! $gallery ) {
			// 404
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}

		$images    = GV_Database::get_gallery_images( $gallery->id );
		$share_url = home_url( '/g/' . $gallery->share_token );

		$this->enqueue_frontend_assets();
		include GV_PLUGIN_DIR . 'templates/frontend-gallery.php';
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Enqueue (conditional)                                                */
	/* ------------------------------------------------------------------ */

	public function maybe_enqueue_frontend() {
		// Assets are enqueued inside intercept_gallery_request, no-op here.
	}

	private function enqueue_frontend_assets() {
		wp_enqueue_style(
			'gv-frontend',
			GV_PLUGIN_URL . 'assets/css/frontend.css',
			array(),
			GV_VERSION
		);
		wp_enqueue_script(
			'gv-frontend',
			GV_PLUGIN_URL . 'assets/js/frontend.js',
			array(),
			GV_VERSION,
			true
		);
	}
}
