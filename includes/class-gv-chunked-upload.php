<?php
/**
 * GV_Chunked_Upload
 *
 * Chunks are stored in wp-content/uploads/gv-chunks/{upload_id}/
 * instead of /tmp, which has a per-user quota on shared LiteSpeed hosts
 * (typically ~100 MB) that caused uploads >100 MB to silently fail.
 *
 * Automatic orphan cleanup runs on every new upload start so stale
 * chunks from failed sessions don't accumulate on disk.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class GV_Chunked_Upload {

	const CHUNK_SUBDIR   = 'gv-chunks';
	const ORPHAN_MAX_AGE = 3600; // seconds — clean chunks older than 1 hour

	/* ------------------------------------------------------------------ */
	/* Logging helper                                                        */
	/* ------------------------------------------------------------------ */

	private static function log( $msg ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( '[GV Upload] ' . $msg );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Base directory for all chunk folders (in uploads, not /tmp)          */
	/* ------------------------------------------------------------------ */

	public static function chunks_base_dir() {
		$upload_dir = wp_upload_dir();
		$base       = trailingslashit( $upload_dir['basedir'] ) . self::CHUNK_SUBDIR;
		return $base;
	}

	/* ------------------------------------------------------------------ */
	/* Directory for a specific upload session                              */
	/* ------------------------------------------------------------------ */

	private static function chunk_dir( $upload_id ) {
		return trailingslashit( self::chunks_base_dir() ) . sanitize_key( $upload_id );
	}

	/* ------------------------------------------------------------------ */
	/* Path of a single chunk file                                          */
	/* ------------------------------------------------------------------ */

	private static function chunk_path( $upload_id, $index ) {
		return trailingslashit( self::chunk_dir( $upload_id ) ) . (int) $index;
	}

	/* ------------------------------------------------------------------ */
	/* Ensure chunk directory exists and is protected                       */
	/* ------------------------------------------------------------------ */

	private static function ensure_chunk_dir( $upload_id ) {
		$base = self::chunks_base_dir();
		$dir  = self::chunk_dir( $upload_id );

		// Create base dir + protect it
		if ( ! is_dir( $base ) ) {
			wp_mkdir_p( $base );
			file_put_contents( $base . '/.htaccess', "Deny from all\n" );
			file_put_contents( $base . '/index.php', "<?php // Silence\n" );
		}

		// Create session dir
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		return $dir;
	}

	/* ------------------------------------------------------------------ */
	/* Delete all chunks for a specific upload (used by cancel)            */
	/* ------------------------------------------------------------------ */

	public static function delete_upload( $upload_id ) {
		$dir = self::chunk_dir( $upload_id );
		if ( is_dir( $dir ) ) {
			self::delete_dir( $dir );
			self::log( "delete_upload | id={$upload_id} | dir={$dir}" );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Orphan cleanup — delete chunk dirs older than ORPHAN_MAX_AGE         */
	/* ------------------------------------------------------------------ */

	public static function cleanup_orphans() {
		$base = self::chunks_base_dir();
		if ( ! is_dir( $base ) ) return;

		$now     = time();
		$entries = glob( trailingslashit( $base ) . '*', GLOB_ONLYDIR );
		if ( ! $entries ) return;

		$cleaned = 0;
		foreach ( $entries as $dir ) {
			$mtime = filemtime( $dir );
			if ( $mtime && ( $now - $mtime ) > self::ORPHAN_MAX_AGE ) {
				self::delete_dir( $dir );
				$cleaned++;
			}
		}

		if ( $cleaned > 0 ) {
			self::log( "cleanup_orphans | removed={$cleaned} stale chunk dirs" );
		}
	}

	private static function delete_dir( $dir ) {
		if ( ! is_dir( $dir ) ) return;
		$files = array_diff( scandir( $dir ), array( '.', '..' ) );
		foreach ( $files as $f ) {
			$path = $dir . DIRECTORY_SEPARATOR . $f;
			is_dir( $path ) ? self::delete_dir( $path ) : @unlink( $path );
		}
		@rmdir( $dir );
	}

	/* ------------------------------------------------------------------ */
	/* Query which chunks already exist (for resume)                        */
	/* ------------------------------------------------------------------ */

	public static function get_next_chunk( $upload_id, $total_chunks ) {
		$found = array();
		for ( $i = 0; $i < (int) $total_chunks; $i++ ) {
			if ( file_exists( self::chunk_path( $upload_id, $i ) ) ) {
				$found[] = $i;
			}
		}
		$next = count( $found );
		for ( $i = 0; $i < (int) $total_chunks; $i++ ) {
			if ( ! in_array( $i, $found, true ) ) {
				$next = $i;
				break;
			}
		}
		self::log( sprintf(
			'check_upload | id=%s | total=%d | found_count=%d | next=%d',
			$upload_id, $total_chunks, count( $found ), $next
		) );
		return $next;
	}

	/* ------------------------------------------------------------------ */
	/* Receive one chunk and save it                                         */
	/* ------------------------------------------------------------------ */

	public static function save_chunk( $upload_id, $chunk_index ) {
		if ( empty( $_FILES['chunk'] ) ) {
			self::log( "save_chunk FAILED | id={$upload_id} | chunk={$chunk_index} | reason=no_file_in_FILES" );
			return new WP_Error( 'chunk_error', __( 'No chunk file received.', 'gallery-vault' ) );
		}

		$err = $_FILES['chunk']['error'];
		if ( $err !== UPLOAD_ERR_OK ) {
			$err_names = array(
				1 => 'UPLOAD_ERR_INI_SIZE',
				2 => 'UPLOAD_ERR_FORM_SIZE',
				3 => 'UPLOAD_ERR_PARTIAL',
				4 => 'UPLOAD_ERR_NO_FILE',
				6 => 'UPLOAD_ERR_NO_TMP_DIR',
				7 => 'UPLOAD_ERR_CANT_WRITE',
				8 => 'UPLOAD_ERR_EXTENSION',
			);
			$err_name = isset( $err_names[ $err ] ) ? $err_names[ $err ] : "UNKNOWN({$err})";
			self::log( "save_chunk FAILED | id={$upload_id} | chunk={$chunk_index} | php_error={$err_name}" );
			return new WP_Error( 'chunk_error', "PHP upload error: {$err_name}" );
		}

		self::ensure_chunk_dir( $upload_id );
		$chunk_path = self::chunk_path( $upload_id, $chunk_index );
		$chunk_size = $_FILES['chunk']['size'];

		if ( ! move_uploaded_file( $_FILES['chunk']['tmp_name'], $chunk_path ) ) {
			self::log( "save_chunk MOVE_FAILED | id={$upload_id} | chunk={$chunk_index} | dest={$chunk_path}" );
			return new WP_Error( 'chunk_move', __( 'Could not save chunk to uploads directory.', 'gallery-vault' ) );
		}

		self::log( "save_chunk OK | id={$upload_id} | chunk={$chunk_index} | size={$chunk_size} | dest={$chunk_path}" );
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Assemble all chunks into the gallery folder                          */
	/* ------------------------------------------------------------------ */

	public static function assemble( $upload_id, $total_chunks, $gallery, $orig_name, $mime_type, $total_size ) {
		self::log( "assemble START | id={$upload_id} | total_chunks={$total_chunks} | file={$orig_name}" );

		// Validate all chunks exist
		$missing = array();
		for ( $i = 0; $i < $total_chunks; $i++ ) {
			if ( ! file_exists( self::chunk_path( $upload_id, $i ) ) ) {
				$missing[] = $i;
			}
		}
		if ( ! empty( $missing ) ) {
			self::log( "assemble FAILED | id={$upload_id} | missing=[" . implode( ',', $missing ) . "]" );
			return new WP_Error( 'missing_chunk', 'Missing chunks: ' . implode( ', ', $missing ) );
		}

		$ext      = strtolower( pathinfo( $orig_name, PATHINFO_EXTENSION ) );
		$basename = sanitize_file_name( pathinfo( $orig_name, PATHINFO_FILENAME ) );
		$filename = $basename . '-' . wp_rand( 100000, 999999 ) . '.' . $ext;
		$dest     = trailingslashit( $gallery->folder_path ) . $filename;

		$out = fopen( $dest, 'wb' );
		if ( ! $out ) {
			self::log( "assemble FAILED | id={$upload_id} | cannot_open_dest={$dest}" );
			return new WP_Error( 'dest_open', __( 'Cannot write destination file.', 'gallery-vault' ) );
		}

		for ( $i = 0; $i < $total_chunks; $i++ ) {
			$chunk_path = self::chunk_path( $upload_id, $i );
			$in         = fopen( $chunk_path, 'rb' );
			if ( ! $in ) {
				fclose( $out );
				self::log( "assemble FAILED | id={$upload_id} | cannot_read_chunk={$i}" );
				return new WP_Error( 'chunk_open', "Cannot read chunk {$i}" );
			}
			while ( ! feof( $in ) ) {
				fwrite( $out, fread( $in, 512 * 1024 ) );
			}
			fclose( $in );
		}

		fclose( $out );

		// Delete chunk directory after successful assembly
		self::delete_dir( self::chunk_dir( $upload_id ) );
		self::log( "assemble OK | id={$upload_id} | file={$filename} | size=" . filesize( $dest ) );

		$actual_size = filesize( $dest );
		$image_id    = GV_Database::add_image(
			$gallery->id,
			$filename,
			sanitize_text_field( $orig_name ),
			$total_size ?: $actual_size,
			$mime_type
		);

		$upload_dir  = wp_upload_dir();
		$gallery_url = trailingslashit( $upload_dir['baseurl'] . '/' . GV_UPLOAD_SUBDIR . '/' . $gallery->slug );
		$is_video    = strpos( $mime_type, 'video/' ) === 0;
		$share_url   = home_url( '/g/' . $gallery->share_token );

		return array(
			'image_id'     => $image_id,
			'filename'     => $filename,
			'orig_name'    => $orig_name,
			'size'         => size_format( $actual_size, 1 ),
			'url'          => $gallery_url . $filename,
			'download_url' => $share_url . '/download/' . $image_id,
			'is_video'     => $is_video,
			'mime_type'    => $mime_type,
		);
	}

	/* ------------------------------------------------------------------ */
	/* Allowed MIME types                                                   */
	/* ------------------------------------------------------------------ */

	public static function allowed_types() {
		return array(
			'image/jpeg', 'image/png', 'image/gif', 'image/webp',
			'video/mp4', 'video/webm', 'video/ogg', 'video/quicktime',
		);
	}
}
