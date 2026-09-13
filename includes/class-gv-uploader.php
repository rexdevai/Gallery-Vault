<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class GV_Uploader {

	public function __construct() {
		add_action( 'wp_ajax_gv_create_gallery',  array( $this, 'handle_create_gallery' ) );
		add_action( 'wp_ajax_gv_upload_image',    array( $this, 'handle_upload_image' ) );
		add_action( 'wp_ajax_gv_upload_chunk',    array( $this, 'handle_upload_chunk' ) );
		add_action( 'wp_ajax_gv_check_upload',    array( $this, 'handle_check_upload' ) );
		add_action( 'wp_ajax_gv_cancel_upload',   array( $this, 'handle_cancel_upload' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Create gallery                                                       */
	/* ------------------------------------------------------------------ */

	public function handle_create_gallery() {
		check_ajax_referer( 'gv_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gallery-vault' ) ) );
		}

		$title      = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$gallery_id = GV_Database::create_gallery( $title );

		if ( ! $gallery_id ) {
			wp_send_json_error( array( 'message' => __( 'Could not create gallery.', 'gallery-vault' ) ) );
		}

		$gallery   = GV_Database::get_gallery( $gallery_id );
		$share_url = home_url( '/g/' . $gallery->share_token );

		wp_send_json_success( array(
			'gallery_id' => $gallery_id,
			'slug'       => $gallery->slug,
			'share_url'  => $share_url,
		) );
	}

	/* ------------------------------------------------------------------ */
	/* Upload single file (kept for small files / fallback)                */
	/* ------------------------------------------------------------------ */

	public function handle_upload_image() {
		check_ajax_referer( 'gv_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gallery-vault' ) ) );
		}

		$gallery_id = isset( $_POST['gallery_id'] ) ? absint( $_POST['gallery_id'] ) : 0;
		if ( ! $gallery_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid gallery.', 'gallery-vault' ) ) );
		}

		$gallery = GV_Database::get_gallery( $gallery_id );
		if ( ! $gallery ) {
			wp_send_json_error( array( 'message' => __( 'Gallery not found.', 'gallery-vault' ) ) );
		}

		if ( empty( $_FILES['image'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No file received.', 'gallery-vault' ) ) );
		}

		$file = $_FILES['image']; // phpcs:ignore

		if ( ! in_array( $file['type'], GV_Chunked_Upload::allowed_types(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'File type not allowed.', 'gallery-vault' ) ) );
		}

		$is_video = strpos( $file['type'], 'video/' ) === 0;
		$max_size = $is_video ? GV_Settings::video_max_bytes() : GV_Settings::image_max_bytes();
		if ( $file['size'] > $max_size ) {
			$limit_mb = $is_video ? GV_Settings::get( 'video_max_mb' ) : GV_Settings::get( 'image_max_mb' );
			wp_send_json_error( array( 'message' => sprintf( __( 'File exceeds the %d MB limit.', 'gallery-vault' ), $limit_mb ) ) );
		}

		$ext      = pathinfo( $file['name'], PATHINFO_EXTENSION );
		$basename = sanitize_file_name( pathinfo( $file['name'], PATHINFO_FILENAME ) );
		$filename = $basename . '-' . wp_rand( 100000, 999999 ) . '.' . strtolower( $ext );
		$dest     = trailingslashit( $gallery->folder_path ) . $filename;

		if ( ! move_uploaded_file( $file['tmp_name'], $dest ) ) {
			wp_send_json_error( array( 'message' => __( 'Failed to move uploaded file.', 'gallery-vault' ) ) );
		}

		$image_id = GV_Database::add_image(
			$gallery_id,
			$filename,
			sanitize_text_field( $file['name'] ),
			(int) $file['size'],
			$file['type']
		);

		wp_send_json_success( array(
			'image_id'  => $image_id,
			'filename'  => $filename,
			'orig_name' => $file['name'],
			'size'      => size_format( $file['size'], 2 ),
		) );
	}

	/* ------------------------------------------------------------------ */
	/* Chunked upload handler                                               */
	/* ------------------------------------------------------------------ */

	public function handle_upload_chunk() {
		check_ajax_referer( 'gv_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gallery-vault' ) ) );
		}

		$gallery_id   = absint( $_POST['gallery_id']   ?? 0 );
		$upload_id    = sanitize_key( $_POST['upload_id']    ?? '' );
		$chunk_index  = absint( $_POST['chunk_index']  ?? 0 );
		$total_chunks = absint( $_POST['total_chunks'] ?? 1 );
		$orig_name    = sanitize_text_field( wp_unslash( $_POST['orig_name']   ?? '' ) );
		$mime_type    = sanitize_text_field( wp_unslash( $_POST['mime_type']   ?? '' ) );
		$total_size   = absint( $_POST['total_size']   ?? 0 );

		// Clean up orphaned chunks from previous failed uploads on first chunk of each file
		if ( $chunk_index === 0 ) {
			GV_Chunked_Upload::cleanup_orphans();
		}

		if ( ! $gallery_id || ! $upload_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'gallery-vault' ) ) );
		}

		if ( ! in_array( $mime_type, GV_Chunked_Upload::allowed_types(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'File type not allowed.', 'gallery-vault' ) ) );
		}

		$is_video = strpos( $mime_type, 'video/' ) === 0;
		$max_size = $is_video ? GV_Settings::video_max_bytes() : GV_Settings::image_max_bytes();
		if ( $total_size > $max_size ) {
			$limit_mb = $is_video ? GV_Settings::get( 'video_max_mb' ) : GV_Settings::get( 'image_max_mb' );
			wp_send_json_error( array( 'message' => sprintf( __( 'File exceeds the %d MB limit.', 'gallery-vault' ), $limit_mb ) ) );
		}

		$gallery = GV_Database::get_gallery( $gallery_id );
		if ( ! $gallery ) {
			wp_send_json_error( array( 'message' => __( 'Gallery not found.', 'gallery-vault' ) ) );
		}

		// Save this chunk
		$result = GV_Chunked_Upload::save_chunk( $upload_id, $chunk_index );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		// If not last chunk, just acknowledge
		if ( $chunk_index < $total_chunks - 1 ) {
			wp_send_json_success( array( 'done' => false ) );
		}

		// Last chunk — assemble
		$assembled = GV_Chunked_Upload::assemble( $upload_id, $total_chunks, $gallery, $orig_name, $mime_type, $total_size );
		if ( is_wp_error( $assembled ) ) {
			wp_send_json_error( array( 'message' => $assembled->get_error_message() ) );
		}

		wp_send_json_success( array_merge( $assembled, array( 'done' => true ) ) );
	}

	public function handle_cancel_upload() {
		check_ajax_referer( 'gv_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ) );
		}
		$upload_id = sanitize_key( $_POST['upload_id'] ?? '' );
		if ( $upload_id ) {
			GV_Chunked_Upload::delete_upload( $upload_id );
		}
		wp_send_json_success();
	}

	/* ------------------------------------------------------------------ */
	/* Check which chunks exist on server (for resume after disconnect)    */
	/* ------------------------------------------------------------------ */

	public function handle_check_upload() {
		check_ajax_referer( 'gv_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ) );
		}
		$upload_id    = sanitize_key( $_POST['upload_id']    ?? '' );
		$total_chunks = absint( $_POST['total_chunks'] ?? 0 );
		if ( ! $upload_id || ! $total_chunks ) {
			wp_send_json_error( array( 'message' => 'Invalid request' ) );
		}
		wp_send_json_success( array(
			'next_chunk' => GV_Chunked_Upload::get_next_chunk( $upload_id, $total_chunks ),
		) );
	}
}
