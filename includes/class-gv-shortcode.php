<?php
/**
 * GV_Shortcode — Registers [gallery_vault] and handles all public-facing AJAX.
 *
 * Public AJAX actions (logged-in AND guests):
 *   gv_pub_create_gallery  — create a new gallery record
 *   gv_pub_upload_image    — upload a single image to a gallery
 *   gv_pub_gallery_data    — fetch gallery JSON (images list) by token
 *
 * No manage_options required; rate-limited by IP via transients.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class GV_Shortcode {

	/** Max galleries a single IP can create per hour */
	const RATE_LIMIT = 20;

	public function __construct() {
		add_shortcode( 'gallery_vault', array( $this, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );

		// Public AJAX — both guests and logged-in users
		foreach ( array( 'gv_pub_create_gallery', 'gv_pub_upload_image', 'gv_pub_upload_chunk', 'gv_pub_check_upload', 'gv_pub_cancel_upload', 'gv_pub_bulk_delete_images', 'gv_pub_gallery_data' ) as $action ) {
			add_action( 'wp_ajax_'        . $action, array( $this, 'route_ajax' ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( $this, 'route_ajax' ) );
		}
	}

	/* ================================================================
	   SHORTCODE
	================================================================ */

	public function render_shortcode( $atts ) {
		$atts = shortcode_atts( array(
			'title'       => '',
			'max_files'   => 50,
			'max_size_mb' => 10,
		), $atts, 'gallery_vault' );

		wp_enqueue_style( 'gv-shortcode' );
		wp_enqueue_script( 'gv-shortcode' );
		// All config (ajax_url, nonce) is passed via data-* attributes in the template.
		// This avoids any wp_localize_script timing issues entirely.

		ob_start();
		include GV_PLUGIN_DIR . 'templates/shortcode.php';
		return ob_get_clean();
	}

	/* ================================================================
	   ASSET REGISTRATION
	================================================================ */

	public function register_assets() {
		wp_register_style(
			'gv-shortcode',
			GV_PLUGIN_URL . 'assets/css/shortcode.css',
			array(),
			GV_VERSION
		);
		wp_register_script(
			'gv-shortcode',
			GV_PLUGIN_URL . 'assets/js/shortcode.js',
			array( 'jquery' ),   // jQuery — same as admin.js, fixes cross-browser change event
			GV_VERSION,
			true
		);
	}

	/* ================================================================
	   AJAX ROUTER
	================================================================ */

	public function route_ajax() {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( $_REQUEST['action'] ) : '';

		switch ( $action ) {
			case 'gv_pub_create_gallery':
				$this->ajax_create_gallery();
				break;
			case 'gv_pub_upload_image':
				$this->ajax_upload_image();
				break;
			case 'gv_pub_upload_chunk':
				$this->ajax_upload_chunk();
				break;
			case 'gv_pub_check_upload':
				$this->ajax_check_upload();
				break;
			case 'gv_pub_cancel_upload':
				$this->ajax_cancel_upload();
				break;
			case 'gv_pub_bulk_delete_images':
				$this->ajax_bulk_delete_images();
				break;
			case 'gv_pub_gallery_data':
				$this->ajax_gallery_data();
				break;
			default:
				wp_send_json_error( array( 'message' => 'Unknown action.' ) );
		}
	}

	/* ================================================================
	   AJAX: Create gallery (public)
	================================================================ */

	private function ajax_create_gallery() {
		check_ajax_referer( 'gv_pub_nonce', 'nonce' );

		// Rate limiting by IP
		if ( ! $this->check_rate_limit() ) {
			wp_send_json_error( array(
				'message'     => __( 'Demasiadas galerías creadas desde tu IP. Intenta en una hora.', 'gallery-vault' ),
				'rate_limited' => true,
			) );
		}

		$title      = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$gallery_id = GV_Database::create_gallery( $title );

		if ( ! $gallery_id ) {
			wp_send_json_error( array( 'message' => __( 'No se pudo crear la galería.', 'gallery-vault' ) ) );
		}

		// Bump rate limit counter
		$this->increment_rate_limit();

		$gallery   = GV_Database::get_gallery( $gallery_id );
		$share_url = home_url( '/g/' . $gallery->share_token );

		wp_send_json_success( array(
			'gallery_id'  => $gallery_id,
			'slug'        => $gallery->slug,
			'title'       => $gallery->title,
			'share_url'   => $share_url,
			'share_token' => $gallery->share_token,
			'edit_token'  => $gallery->edit_token,
		) );
	}

	/* ================================================================
	   AJAX: Upload image (public)
	================================================================ */

	private function ajax_upload_image() {
		check_ajax_referer( 'gv_pub_nonce', 'nonce' );

		$gallery_id = isset( $_POST['gallery_id'] ) ? absint( $_POST['gallery_id'] ) : 0;
		if ( ! $gallery_id ) {
			wp_send_json_error( array( 'message' => __( 'Galería no especificada.', 'gallery-vault' ) ) );
		}

		$gallery = GV_Database::get_gallery( $gallery_id );
		if ( ! $gallery ) {
			wp_send_json_error( array( 'message' => __( 'Galería no encontrada.', 'gallery-vault' ) ) );
		}

		if ( empty( $_FILES['image'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No se recibió ningún archivo.', 'gallery-vault' ) ) );
		}

		$file          = $_FILES['image']; // phpcs:ignore
		$allowed_types = array(
			'image/jpeg', 'image/png', 'image/gif', 'image/webp',
			'video/mp4', 'video/webm', 'video/ogg', 'video/quicktime',
		);

		if ( ! in_array( $file['type'], $allowed_types, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Tipo de archivo no permitido.', 'gallery-vault' ) ) );
		}

		// Size cap from Settings (admin-configurable)
		$is_video = strpos( $file['type'], 'video/' ) === 0;
		$max_size = $is_video ? GV_Settings::video_max_bytes() : GV_Settings::image_max_bytes();
		if ( $file['size'] > $max_size ) {
			$limit_mb = $is_video ? GV_Settings::get( 'video_max_mb' ) : GV_Settings::get( 'image_max_mb' );
			wp_send_json_error( array( 'message' => sprintf( __( 'El archivo supera el límite de %d MB.', 'gallery-vault' ), $limit_mb ) ) );
		}

		$ext      = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		$basename = sanitize_file_name( pathinfo( $file['name'], PATHINFO_FILENAME ) );
		$filename = $basename . '-' . wp_rand( 100000, 999999 ) . '.' . $ext;
		$dest     = trailingslashit( $gallery->folder_path ) . $filename;

		if ( ! move_uploaded_file( $file['tmp_name'], $dest ) ) {
			wp_send_json_error( array( 'message' => __( 'Error al mover el archivo.', 'gallery-vault' ) ) );
		}

		$image_id = GV_Database::add_image(
			$gallery_id,
			$filename,
			sanitize_text_field( $file['name'] ),
			(int) $file['size'],
			$file['type']
		);

		$upload_dir  = wp_upload_dir();
		$gallery_url = trailingslashit( $upload_dir['baseurl'] . '/' . GV_UPLOAD_SUBDIR . '/' . $gallery->slug );

		wp_send_json_success( array(
			'image_id'     => $image_id,
			'filename'     => $filename,
			'orig_name'    => $file['name'],
			'size'         => size_format( $file['size'], 1 ),
			'url'          => $gallery_url . $filename,
			'download_url' => home_url( '/g/' . $gallery->share_token . '/download/' . $image_id ),
			'is_video'     => $is_video,
			'mime_type'    => $file['type'],
		) );
	}

	/* ================================================================
	   AJAX: Chunked upload (public) — handles large files
	================================================================ */

	private function ajax_upload_chunk() {
		check_ajax_referer( 'gv_pub_nonce', 'nonce' );

		$gallery_id   = absint( $_POST['gallery_id']   ?? 0 );
		$upload_id    = sanitize_key( $_POST['upload_id']    ?? '' );
		$chunk_index  = absint( $_POST['chunk_index']  ?? 0 );
		$total_chunks = absint( $_POST['total_chunks'] ?? 1 );
		$orig_name    = sanitize_text_field( wp_unslash( $_POST['orig_name']   ?? '' ) );
		$mime_type    = sanitize_text_field( wp_unslash( $_POST['mime_type']   ?? '' ) );
		$total_size   = absint( $_POST['total_size']   ?? 0 );
		$edit_token   = sanitize_text_field( wp_unslash( $_POST['edit_token']  ?? '' ) );

		if ( $chunk_index === 0 ) {
			GV_Chunked_Upload::cleanup_orphans();
		}

		if ( ! $gallery_id || ! $upload_id ) {
			wp_send_json_error( array( 'message' => 'Solicitud inválida.' ) );
		}

		if ( ! in_array( $mime_type, GV_Chunked_Upload::allowed_types(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Tipo de archivo no permitido.', 'gallery-vault' ) ) );
		}

		$is_video = strpos( $mime_type, 'video/' ) === 0;
		$max_size = $is_video ? GV_Settings::video_max_bytes() : GV_Settings::image_max_bytes();
		if ( $total_size > $max_size ) {
			$limit_mb = $is_video ? GV_Settings::get( 'video_max_mb' ) : GV_Settings::get( 'image_max_mb' );
			wp_send_json_error( array( 'message' => sprintf( __( 'El archivo supera el límite de %d MB.', 'gallery-vault' ), $limit_mb ) ) );
		}

		$gallery = GV_Database::get_gallery( $gallery_id );
		if ( ! $gallery ) {
			wp_send_json_error( array( 'message' => __( 'Galería no encontrada.', 'gallery-vault' ) ) );
		}

		// If edit_token is provided, this is an "add to existing gallery" request — validate ownership
		if ( ! empty( $edit_token ) && ! hash_equals( $gallery->edit_token, $edit_token ) ) {
			wp_send_json_error( array( 'message' => __( 'No tienes permiso para editar esta galería.', 'gallery-vault' ) ) );
		}

		$result = GV_Chunked_Upload::save_chunk( $upload_id, $chunk_index );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		if ( $chunk_index < $total_chunks - 1 ) {
			wp_send_json_success( array( 'done' => false ) );
		}

		$assembled = GV_Chunked_Upload::assemble( $upload_id, $total_chunks, $gallery, $orig_name, $mime_type, $total_size );
		if ( is_wp_error( $assembled ) ) {
			wp_send_json_error( array( 'message' => $assembled->get_error_message() ) );
		}

		wp_send_json_success( array_merge( $assembled, array( 'done' => true ) ) );
	}

	private function ajax_cancel_upload() {
		check_ajax_referer( 'gv_pub_nonce', 'nonce' );
		$upload_id  = sanitize_key( $_POST['upload_id'] ?? '' );
		$edit_token = sanitize_text_field( wp_unslash( $_POST['edit_token'] ?? '' ) );
		if ( ! empty( $edit_token ) && ! GV_Database::get_gallery_by_edit_token( $edit_token ) ) {
			wp_send_json_error( array( 'message' => 'No autorizado.' ) );
		}
		if ( $upload_id ) {
			GV_Chunked_Upload::delete_upload( $upload_id );
		}
		wp_send_json_success();
	}

	/* ================================================================
	   AJAX: Bulk delete images (public) — validated via share_token
	================================================================ */

	private function ajax_bulk_delete_images() {
		check_ajax_referer( 'gv_pub_nonce', 'nonce' );

		$edit_token  = sanitize_text_field( wp_unslash( $_POST['edit_token']  ?? '' ) );
		$share_token = sanitize_text_field( wp_unslash( $_POST['share_token'] ?? '' ) );
		$image_ids   = isset( $_POST['image_ids'] ) ? array_map( 'absint', (array) $_POST['image_ids'] ) : array();

		if ( empty( $image_ids ) ) {
			wp_send_json_error( array( 'message' => 'Solicitud inválida.' ) );
		}

		$gallery = null;

		if ( ! empty( $edit_token ) ) {
			$gallery = GV_Database::get_gallery_by_edit_token( $edit_token );
		}

		// Fallback: if gallery has no edit_token (created before v2.6.0),
		// allow via share_token. Once accessed this way, backfill the edit_token.
		if ( ! $gallery && ! empty( $share_token ) ) {
			$candidate = GV_Database::get_gallery_by_token( $share_token );
			if ( $candidate && empty( $candidate->edit_token ) ) {
				$gallery = $candidate;
			}
		}

		if ( ! $gallery ) {
			wp_send_json_error( array( 'message' => 'No tienes permiso para editar esta galería.' ) );
		}

		// Only delete images that actually belong to this gallery
		$gallery_images = GV_Database::get_gallery_images( $gallery->id );
		$valid_ids      = array_map( function( $img ) { return (int) $img->id; }, $gallery_images );

		foreach ( $image_ids as $id ) {
			if ( in_array( $id, $valid_ids, true ) ) {
				GV_Database::delete_image( $id );
			}
		}

		// Auto-delete gallery if empty
		$remaining = GV_Database::get_gallery_images( $gallery->id );
		if ( empty( $remaining ) ) {
			GV_Database::delete_gallery( $gallery->id );
			wp_send_json_success( array( 'gallery_deleted' => true ) );
		}

		wp_send_json_success( array( 'gallery_deleted' => false ) );
	}

	/* ================================================================
	   AJAX: Check upload progress (public)
	================================================================ */

	private function ajax_check_upload() {
		check_ajax_referer( 'gv_pub_nonce', 'nonce' );
		$upload_id    = sanitize_key( $_POST['upload_id']    ?? '' );
		$total_chunks = absint( $_POST['total_chunks'] ?? 0 );
		$edit_token   = sanitize_text_field( wp_unslash( $_POST['edit_token'] ?? '' ) );
		if ( ! $upload_id || ! $total_chunks ) {
			wp_send_json_error( array( 'message' => 'Invalid request' ) );
		}
		if ( ! empty( $edit_token ) && ! GV_Database::get_gallery_by_edit_token( $edit_token ) ) {
			wp_send_json_error( array( 'message' => 'No autorizado.' ) );
		}
		wp_send_json_success( array(
			'next_chunk' => GV_Chunked_Upload::get_next_chunk( $upload_id, $total_chunks ),
		) );
	}

	/* ================================================================
	   AJAX: Gallery data by token (public)
	================================================================ */

	private function ajax_gallery_data() {
		check_ajax_referer( 'gv_pub_nonce', 'nonce' );

		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		if ( empty( $token ) ) {
			wp_send_json_error( array( 'message' => 'Token requerido.' ) );
		}

		$gallery = GV_Database::get_gallery_by_token( $token );
		if ( ! $gallery ) {
			wp_send_json_error( array( 'message' => 'Galería no encontrada.' ) );
		}

		$images      = GV_Database::get_gallery_images( $gallery->id );
		$upload_dir  = wp_upload_dir();
		$gallery_url = trailingslashit( $upload_dir['baseurl'] . '/' . GV_UPLOAD_SUBDIR . '/' . $gallery->slug );
		$share_url   = home_url( '/g/' . $gallery->share_token );

		$image_data = array();
		foreach ( $images as $img ) {
			$image_data[] = array(
				'id'           => $img->id,
				'filename'     => $img->filename,
				'orig_name'    => $img->original_name,
				'size'         => size_format( $img->file_size, 1 ),
				'url'          => $gallery_url . $img->filename,
				'download_url' => $share_url . '/download/' . $img->id,
				'is_video'     => strpos( $img->mime_type, 'video/' ) === 0,
				'mime_type'    => $img->mime_type,
			);
		}

		wp_send_json_success( array(
			'gallery_id'    => $gallery->id,
			'title'         => $gallery->title,
			'slug'          => $gallery->slug,
			'share_url'     => $share_url,
			'download_all'  => $share_url . '/download-all',
			'created_at'    => $gallery->created_at,
			'images'        => $image_data,
		) );
	}

	/* ================================================================
	   Rate limiting helpers
	================================================================ */

	private function get_ip() {
		$ip = '0.0.0.0';
		foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$ip = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
				// Take first IP if list
				$ip = explode( ',', $ip )[0];
				break;
			}
		}
		return trim( $ip );
	}

	private function rate_limit_key() {
		return 'gv_rl_' . md5( $this->get_ip() );
	}

	private function check_rate_limit() {
		$count = (int) get_transient( $this->rate_limit_key() );
		return $count < self::RATE_LIMIT;
	}

	private function increment_rate_limit() {
		$key   = $this->rate_limit_key();
		$count = (int) get_transient( $key );
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
	}
}
