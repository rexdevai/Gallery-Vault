<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class GV_Database {

	/* ------------------------------------------------------------------ */
	/* Activation / Deactivation                                            */
	/* ------------------------------------------------------------------ */

	public static function install() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$galleries = $wpdb->prefix . 'gv_galleries';
		$images    = $wpdb->prefix . 'gv_images';

		$sql_galleries = "CREATE TABLE $galleries (
			id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			title varchar(255) NOT NULL DEFAULT '',
			slug varchar(300) NOT NULL,
			share_token varchar(16) NOT NULL,
			edit_token varchar(32) NOT NULL DEFAULT '',
			folder_path varchar(600) NOT NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug(250)),
			UNIQUE KEY share_token (share_token)
		) $charset_collate;";

		$sql_images = "CREATE TABLE $images (
			id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			gallery_id bigint(20) UNSIGNED NOT NULL,
			filename varchar(300) NOT NULL,
			original_name varchar(300) NOT NULL DEFAULT '',
			file_size bigint(20) UNSIGNED DEFAULT 0,
			mime_type varchar(120) DEFAULT '',
			uploaded_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY gallery_id (gallery_id)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_galleries );
		dbDelta( $sql_images );

		add_option( 'gv_version', GV_VERSION );

		// Register the rewrite rule and flush
		self::add_rewrite_rule();
		flush_rewrite_rules();
	}

	public static function deactivate() {
		flush_rewrite_rules();
	}

	/* ------------------------------------------------------------------ */
	/* Rewrite rule for masked gallery URLs: /g/{token}                    */
	/* ------------------------------------------------------------------ */

	public static function add_rewrite_rule() {
		// Gallery view: /g/{token}/
		add_rewrite_rule( '^g/([a-zA-Z0-9]{6,16})/?$', 'index.php?gv_token=$matches[1]', 'top' );
		// Individual download: /g/{token}/download/{id}
		add_rewrite_rule( '^g/([a-zA-Z0-9]{6,16})/download/([0-9]+)/?$', 'index.php?gv_token=$matches[1]&gv_image_id=$matches[2]', 'top' );
		// ZIP: /g/{token}/download-all
		add_rewrite_rule( '^g/([a-zA-Z0-9]{6,16})/download-all/?$', 'index.php?gv_token=$matches[1]&gv_zip=1', 'top' );
		add_rewrite_tag( '%gv_token%',    '([a-zA-Z0-9]{6,16})' );
		add_rewrite_tag( '%gv_image_id%', '([0-9]+)' );
		add_rewrite_tag( '%gv_zip%',      '([0-1])' );
	}

	/* ------------------------------------------------------------------ */
	/* Slug generation: "galeria-de-jose-2847422"                          */
	/* ------------------------------------------------------------------ */

	public static function generate_unique_slug( $title = '' ) {
		global $wpdb;
		$table = $wpdb->prefix . 'gv_galleries';

		$base = ! empty( $title )
			? self::slugify( $title )
			: 'gallery';

		do {
			$random = wp_rand( 1000000, 9999999 );
			$slug   = $base . '-' . $random;
			$exists = $wpdb->get_var(
				$wpdb->prepare( "SELECT id FROM $table WHERE slug = %s", $slug )
			);
		} while ( $exists );

		return $slug;
	}

	/* ------------------------------------------------------------------ */
	/* Share token generation (8 random alphanumeric chars, unique in DB)  */
	/* ------------------------------------------------------------------ */

	public static function generate_unique_token() {
		global $wpdb;
		$table = $wpdb->prefix . 'gv_galleries';

		do {
			$token  = self::random_string( 8 );
			$exists = $wpdb->get_var(
				$wpdb->prepare( "SELECT id FROM $table WHERE share_token = %s", $token )
			);
		} while ( $exists );

		return $token;
	}

	/* ------------------------------------------------------------------ */
	/* Gallery CRUD                                                         */
	/* ------------------------------------------------------------------ */

	public static function create_gallery( $title = '' ) {
		global $wpdb;

		$slug       = self::generate_unique_slug( $title );
		$token      = self::generate_unique_token();
		$edit_token = self::random_string( 32 );

		$upload_dir  = wp_upload_dir();
		$folder_path = $upload_dir['basedir'] . '/' . GV_UPLOAD_SUBDIR . '/' . $slug;
		wp_mkdir_p( $folder_path );
		file_put_contents( $folder_path . '/.htaccess', "Options -Indexes\n" );

		$wpdb->insert(
			$wpdb->prefix . 'gv_galleries',
			array(
				'title'       => sanitize_text_field( $title ),
				'slug'        => $slug,
				'share_token' => $token,
				'edit_token'  => $edit_token,
				'folder_path' => $folder_path,
				'created_at'  => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return $wpdb->insert_id;
	}

	public static function get_gallery( $id ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}gv_galleries WHERE id = %d",
				$id
			)
		);
	}

	public static function get_gallery_by_token( $token ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}gv_galleries WHERE share_token = %s",
				$token
			)
		);
	}

	public static function get_gallery_by_edit_token( $edit_token ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}gv_galleries WHERE edit_token = %s",
				$edit_token
			)
		);
	}

	/**
	 * Run when plugin updates — adds edit_token column to existing installs.
	 */
	public static function maybe_migrate() {
		global $wpdb;
		$table = $wpdb->prefix . 'gv_galleries';
		$col   = $wpdb->get_results( "SHOW COLUMNS FROM $table LIKE 'edit_token'" );
		if ( empty( $col ) ) {
			$wpdb->query( "ALTER TABLE $table ADD COLUMN edit_token varchar(32) NOT NULL DEFAULT '' AFTER share_token" );
			// Back-fill existing rows with a random token
			$rows = $wpdb->get_results( "SELECT id FROM $table WHERE edit_token = ''" );
			foreach ( $rows as $row ) {
				$wpdb->update( $table, array( 'edit_token' => self::random_string( 32 ) ), array( 'id' => $row->id ), array( '%s' ), array( '%d' ) );
			}
		}
	}

	public static function get_all_galleries( $per_page = 20, $paged = 1 ) {
		global $wpdb;
		$offset = ( $paged - 1 ) * $per_page;
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT g.*, COUNT(i.id) AS image_count
				 FROM {$wpdb->prefix}gv_galleries g
				 LEFT JOIN {$wpdb->prefix}gv_images i ON g.id = i.gallery_id
				 GROUP BY g.id
				 ORDER BY g.created_at DESC
				 LIMIT %d OFFSET %d",
				$per_page,
				$offset
			)
		);
	}

	public static function count_galleries() {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}gv_galleries" );
	}

	public static function delete_gallery( $id ) {
		global $wpdb;
		$gallery = self::get_gallery( $id );
		if ( ! $gallery ) return false;

		// Delete physical folder
		self::delete_directory( $gallery->folder_path );

		// Delete DB records
		$wpdb->delete( $wpdb->prefix . 'gv_images',    array( 'gallery_id' => $id ), array( '%d' ) );
		$wpdb->delete( $wpdb->prefix . 'gv_galleries', array( 'id'         => $id ), array( '%d' ) );

		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Image CRUD                                                           */
	/* ------------------------------------------------------------------ */

	public static function add_image( $gallery_id, $filename, $original_name, $file_size, $mime_type ) {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'gv_images',
			array(
				'gallery_id'    => $gallery_id,
				'filename'      => $filename,
				'original_name' => $original_name,
				'file_size'     => $file_size,
				'mime_type'     => $mime_type,
				'uploaded_at'   => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s' )
		);
		return $wpdb->insert_id;
	}

	public static function get_gallery_images( $gallery_id ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}gv_images WHERE gallery_id = %d ORDER BY uploaded_at ASC",
				$gallery_id
			)
		);
	}

	public static function get_image( $image_id ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}gv_images WHERE id = %d",
				$image_id
			)
		);
	}

	public static function delete_image( $image_id ) {
		global $wpdb;
		$image   = self::get_image( $image_id );
		if ( ! $image ) return false;
		$gallery = self::get_gallery( $image->gallery_id );
		if ( $gallery ) {
			$file_path = trailingslashit( $gallery->folder_path ) . $image->filename;
			if ( file_exists( $file_path ) ) {
				unlink( $file_path );
			}
		}
		$wpdb->delete( $wpdb->prefix . 'gv_images', array( 'id' => $image_id ), array( '%d' ) );
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Convert a title to a URL-safe slug, handling accented characters.
	 */
	private static function slugify( $text ) {
		// Transliterate accented chars
		if ( function_exists( 'iconv' ) ) {
			$text = iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $text );
		}
		$text = strtolower( $text );
		$text = preg_replace( '/[^a-z0-9\s\-]/', '', $text );
		$text = preg_replace( '/[\s\-]+/', '-', $text );
		return trim( $text, '-' );
	}

	private static function random_string( $length ) {
		$chars  = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
		$result = '';
		$max    = strlen( $chars ) - 1;
		for ( $i = 0; $i < $length; $i++ ) {
			$result .= $chars[ wp_rand( 0, $max ) ];
		}
		return $result;
	}

	private static function delete_directory( $dir ) {
		if ( ! is_dir( $dir ) ) return;
		$files = array_diff( scandir( $dir ), array( '.', '..' ) );
		foreach ( $files as $file ) {
			$path = $dir . DIRECTORY_SEPARATOR . $file;
			is_dir( $path ) ? self::delete_directory( $path ) : unlink( $path );
		}
		rmdir( $dir );
	}
}
