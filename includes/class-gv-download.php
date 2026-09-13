<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class GV_Download {

	public function __construct() {
		// /g/{token}/download/{image_id}  → individual
		// /g/{token}/download-all         → ZIP
		add_action( 'init',              array( $this, 'register_rewrite' ) );
		add_action( 'template_redirect', array( $this, 'handle_download' ), 5 ); // priority 5 → before GV_Frontend (10)
	}

	/* ------------------------------------------------------------------ */
	/* Extra rewrite rules for downloads                                    */
	/* ------------------------------------------------------------------ */

	public function register_rewrite() {
		// Individual image download
		add_rewrite_rule(
			'^g/([a-zA-Z0-9]{6,16})/download/([0-9]+)/?$',
			'index.php?gv_token=$matches[1]&gv_image_id=$matches[2]',
			'top'
		);
		add_rewrite_tag( '%gv_image_id%', '([0-9]+)' );

		// ZIP download
		add_rewrite_rule(
			'^g/([a-zA-Z0-9]{6,16})/download-all/?$',
			'index.php?gv_token=$matches[1]&gv_zip=1',
			'top'
		);
		add_rewrite_tag( '%gv_zip%', '([0-1])' );
	}

	/* ------------------------------------------------------------------ */
	/* Router                                                               */
	/* ------------------------------------------------------------------ */

	public function handle_download() {
		$token = get_query_var( 'gv_token', '' );
		if ( empty( $token ) ) return;

		// Only handle if it's a download request
		$image_id = absint( get_query_var( 'gv_image_id', 0 ) );
		$zip      = absint( get_query_var( 'gv_zip', 0 ) );

		if ( ! $image_id && ! $zip ) return; // Let GV_Frontend handle plain gallery view

		$gallery = GV_Database::get_gallery_by_token( $token );
		if ( ! $gallery ) {
			status_header( 404 );
			exit;
		}

		if ( $image_id ) {
			$this->serve_single_image( $gallery, $image_id );
		} elseif ( $zip ) {
			$this->serve_zip( $gallery );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Serve a single image as a forced download                            */
	/* ------------------------------------------------------------------ */

	private function serve_single_image( $gallery, $image_id ) {
		$image = GV_Database::get_image( $image_id );

		if ( ! $image || (int) $image->gallery_id !== (int) $gallery->id ) {
			status_header( 404 );
			echo 'Image not found.';
			exit;
		}

		$file_path = trailingslashit( $gallery->folder_path ) . $image->filename;

		if ( ! file_exists( $file_path ) ) {
			status_header( 404 );
			echo 'File not found on disk.';
			exit;
		}

		$download_name = sanitize_file_name( ! empty( $image->original_name ) ? $image->original_name : $image->filename );
		$mime          = ! empty( $image->mime_type ) ? sanitize_mime_type( $image->mime_type ) : 'application/octet-stream';

		// Clear any output buffers
		while ( ob_get_level() ) ob_end_clean();

		header( 'Content-Type: ' . $mime );
		header( 'Content-Disposition: attachment; filename="' . $download_name . '"' );
		header( 'Content-Length: ' . filesize( $file_path ) );
		header( 'Cache-Control: no-cache, must-revalidate' );
		header( 'Pragma: public' );

		readfile( $file_path );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Serve all gallery images as a ZIP                                    */
	/* ------------------------------------------------------------------ */

	private function serve_zip( $gallery ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			status_header( 500 );
			echo 'ZipArchive is not available on this server.';
			exit;
		}

		$images = GV_Database::get_gallery_images( $gallery->id );
		if ( empty( $images ) ) {
			status_header( 404 );
			echo 'This gallery has no images.';
			exit;
		}

		// Build a temp ZIP file
		$zip_name = sanitize_file_name( $gallery->slug ) . '.zip';
		$tmp_path = get_temp_dir() . 'gv-' . $gallery->share_token . '-' . time() . '.zip';

		$zip = new ZipArchive();
		if ( $zip->open( $tmp_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) !== true ) {
			status_header( 500 );
			echo 'Could not create ZIP archive.';
			exit;
		}

		foreach ( $images as $image ) {
			$file_path = trailingslashit( $gallery->folder_path ) . $image->filename;
			if ( file_exists( $file_path ) ) {
				$zip->addFile( $file_path, $image->original_name ?: $image->filename );
			}
		}
		$zip->close();

		if ( ! file_exists( $tmp_path ) ) {
			status_header( 500 );
			echo 'ZIP generation failed.';
			exit;
		}

		while ( ob_get_level() ) ob_end_clean();

		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $zip_name . '"' );
		header( 'Content-Length: ' . filesize( $tmp_path ) );
		header( 'Cache-Control: no-cache, must-revalidate' );
		header( 'Pragma: public' );

		readfile( $tmp_path );
		unlink( $tmp_path );
		exit;
	}
}
