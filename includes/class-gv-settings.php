<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * GV_Settings — thin wrapper around WordPress options.
 *
 * All options live under a single array key: 'gv_settings'.
 * Defaults are defined once here so the rest of the plugin never
 * needs to know whether the user has saved a value yet.
 */
class GV_Settings {

	const OPTION_KEY = 'gv_settings';

	/* ------------------------------------------------------------------ */
	/* Defaults                                                             */
	/* ------------------------------------------------------------------ */

	public static function defaults() {
		return array(
			'image_max_mb' => 10,
			'video_max_mb' => 200,
		);
	}

	/* ------------------------------------------------------------------ */
	/* Read                                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Get all settings merged with defaults.
	 */
	public static function all() {
		$saved = get_option( self::OPTION_KEY, array() );
		return array_merge( self::defaults(), (array) $saved );
	}

	/**
	 * Get a single setting value.
	 *
	 * @param string $key
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/* ------------------------------------------------------------------ */
	/* Write                                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Save an array of settings (merged with existing).
	 *
	 * @param array $data
	 */
	public static function save( array $data ) {
		$current = self::all();
		$updated = array_merge( $current, $data );
		update_option( self::OPTION_KEY, $updated );
	}

	/* ------------------------------------------------------------------ */
	/* Convenience byte helpers                                             */
	/* ------------------------------------------------------------------ */

	public static function image_max_bytes() {
		return (int) self::get( 'image_max_mb' ) * 1024 * 1024;
	}

	public static function video_max_bytes() {
		return (int) self::get( 'video_max_mb' ) * 1024 * 1024;
	}
}
