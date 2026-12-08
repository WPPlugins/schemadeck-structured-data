<?php
/**
 * Versioned settings import and export.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck;

defined( 'ABSPATH' ) || exit;

final class Import_Export {
	const FORMAT         = 'schemadeck-configuration';
	const FORMAT_VERSION = 1;

	/**
	 * Exports non-sensitive configuration.
	 *
	 * @return string
	 */
	public static function export() {
		$document = array(
			'format'         => self::FORMAT,
			'format_version' => self::FORMAT_VERSION,
			'plugin_version' => SCHEMADECK_VERSION,
			'exported_at'    => gmdate( 'c' ),
			'site_locale'    => get_locale(),
			'configuration'  => Settings::all(),
		);
		unset( $document['configuration']['diagnostics'] );
		return wp_json_encode( $document, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
	}

	/**
	 * Imports and validates configuration.
	 *
	 * @param string $json JSON document.
	 * @param bool   $persist Whether to save.
	 * @return true|\WP_Error
	 */
	public static function import( $json, $persist = true ) {
		if ( ! is_string( $json ) || strlen( $json ) > 1048576 ) {
			return new \WP_Error( 'schemadeck_import_size', __( 'The import must be a JSON file smaller than 1 MB.', 'schemadeck-structured-data' ) );
		}
		$data = json_decode( wp_unslash( $json ), true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) ) {
			/* translators: %s: JSON parser error message. */
			return new \WP_Error( 'schemadeck_import_json', sprintf( __( 'Invalid import JSON: %s', 'schemadeck-structured-data' ), json_last_error_msg() ) );
		}
		if ( self::FORMAT !== ( $data['format'] ?? '' ) || self::FORMAT_VERSION !== (int) ( $data['format_version'] ?? 0 ) ) {
			return new \WP_Error( 'schemadeck_import_format', __( 'This is not a supported SchemaDeck configuration file.', 'schemadeck-structured-data' ) );
		}
		if ( ! isset( $data['configuration'] ) || ! is_array( $data['configuration'] ) ) {
			return new \WP_Error( 'schemadeck_import_configuration', __( 'The import contains no configuration.', 'schemadeck-structured-data' ) );
		}
		$configuration = Settings::sanitize( $data['configuration'] );
		$configuration = apply_filters( 'schemadeck_import_configuration', $configuration, $data );
		if ( $persist ) {
			update_option( Settings::OPTION, $configuration, false );
		}
		return true;
	}
}
