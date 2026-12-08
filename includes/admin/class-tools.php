<?php
/**
 * Secure import, export, reset, and diagnostics tools.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck\Admin;

use BeAlpha\SchemaDeck\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Handles admin-post actions.
 */
final class Tools {
	/**
	 * Maximum accepted import size (1 MiB).
	 */
	const MAX_IMPORT_BYTES = 1048576;

	/**
	 * Registers tool handlers.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_schemadeck_export', array( $this, 'export' ) );
		add_action( 'admin_post_schemadeck_import', array( $this, 'import' ) );
		add_action( 'admin_post_schemadeck_reset', array( $this, 'reset' ) );
		add_action( 'admin_post_schemadeck_diagnostics', array( $this, 'diagnostics' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * Downloads settings as JSON.
	 *
	 * @return void
	 */
	public function export() {
		$this->authorize( 'schemadeck_export' );
		$data = Admin::call_service( 'BeAlpha\\SchemaDeck\\Import_Export', 'export', array(), null );
		if ( is_wp_error( $data ) ) {
			$this->redirect( 'error', $data->get_error_message() );
		}
		if ( null === $data ) {
			$data = array(
				'generator' => 'SchemaDeck',
				'version'   => SCHEMADECK_VERSION,
				'settings'  => Settings::all(),
			);
		}
		if ( ! is_string( $data ) ) {
			$data = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		if ( ! is_string( $data ) || '' === $data ) {
			$this->redirect( 'error', __( 'SchemaDeck could not create the export.', 'schemadeck-structured-data' ) );
		}
		$this->download( 'schemadeck-settings-' . gmdate( 'Y-m-d' ) . '.json', $data );
	}

	/**
	 * Imports a bounded JSON file.
	 *
	 * @return void
	 */
	public function import() {
		$this->authorize( 'schemadeck_import' );
		$file = $this->import_file();
		if ( null === $file ) {
			$this->redirect( 'error', __( 'Choose a JSON file to import.', 'schemadeck-structured-data' ) );
		}

		if ( UPLOAD_ERR_OK !== $file['error'] || '' === $file['tmp_name'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			$this->redirect( 'error', __( 'The import upload failed.', 'schemadeck-structured-data' ) );
		}
		if ( (int) $file['size'] < 1 || (int) $file['size'] > self::MAX_IMPORT_BYTES ) {
			$this->redirect( 'error', __( 'The import file must be a non-empty JSON file no larger than 1 MB.', 'schemadeck-structured-data' ) );
		}
		$extension = strtolower( pathinfo( sanitize_file_name( $file['name'] ), PATHINFO_EXTENSION ) );
		if ( 'json' !== $extension ) {
			$this->redirect( 'error', __( 'Only .json import files are accepted.', 'schemadeck-structured-data' ) );
		}

		$raw = file_get_contents( $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $raw ) {
			$this->redirect( 'error', __( 'The import file could not be read.', 'schemadeck-structured-data' ) );
		}
		$decoded = json_decode( $raw, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			$this->redirect( 'error', __( 'The selected file does not contain valid JSON settings.', 'schemadeck-structured-data' ) );
		}

		$payload = isset( $decoded['configuration'] ) && is_array( $decoded['configuration'] ) ? $decoded['configuration'] : ( isset( $decoded['settings'] ) && is_array( $decoded['settings'] ) ? $decoded['settings'] : $decoded );
		if ( class_exists( 'BeAlpha\\SchemaDeck\\Import_Export' ) && method_exists( 'BeAlpha\\SchemaDeck\\Import_Export', 'import' ) ) {
			$result = Admin::call_service( 'BeAlpha\\SchemaDeck\\Import_Export', 'import', array( $raw, true ), false );
			if ( is_wp_error( $result ) || false === $result ) {
				$message = is_wp_error( $result ) ? $result->get_error_message() : __( 'The SchemaDeck importer rejected this file.', 'schemadeck-structured-data' );
				$this->redirect( 'error', $message );
			}
			if ( is_array( $result ) ) {
				update_option( Settings::OPTION, Settings::sanitize( $result ), false );
			}
		} else {
			update_option( Settings::OPTION, Settings::sanitize( $payload ), false );
		}

		$this->redirect( 'success', __( 'SchemaDeck settings imported successfully.', 'schemadeck-structured-data' ) );
	}

	/**
	 * Resets the settings option.
	 *
	 * @return void
	 */
	public function reset() {
		$this->authorize( 'schemadeck_reset' );
		update_option( Settings::OPTION, Settings::defaults(), false );
		$this->redirect( 'success', __( 'SchemaDeck settings were reset to defaults.', 'schemadeck-structured-data' ) );
	}

	/**
	 * Downloads a non-sensitive diagnostic report.
	 *
	 * @return void
	 */
	public function diagnostics() {
		$this->authorize( 'schemadeck_diagnostics' );
		global $wp_version;

		$theme   = wp_get_theme();
		$plugins = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $plugin ) {
			$plugins[] = sanitize_text_field( $plugin );
		}
		$compatibility = Admin::call_service( 'BeAlpha\\SchemaDeck\\Compatibility_Manager', 'statuses', array(), array() );
		$report        = array(
			'generated_at_utc' => gmdate( 'c' ),
			'schemadeck'       => array(
				'version'       => SCHEMADECK_VERSION,
				'global_output' => (bool) Settings::get( 'global_output', false ),
				'enabled_types' => array_values( (array) Settings::get( 'enabled_types', array() ) ),
				'post_types'    => array_keys( (array) Settings::get( 'post_types', array() ) ),
			),
			'environment'      => array(
				'wordpress' => $wp_version,
				'php'       => PHP_VERSION,
				'multisite' => is_multisite(),
				'locale'    => get_locale(),
				'theme'     => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
				'permalink' => '' !== (string) get_option( 'permalink_structure' ),
			),
			'active_plugins'   => $plugins,
			'compatibility'    => is_array( $compatibility ) ? $compatibility : array(),
		);
		$json          = wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$this->download( 'schemadeck-diagnostics-' . gmdate( 'Y-m-d' ) . '.json', $json );
	}

	/**
	 * Returns a sanitized import upload, or null when none was sent.
	 *
	 * @return array{name:string,tmp_name:string,error:int,size:int}|null
	 */
	private function import_file() {
		check_admin_referer( 'schemadeck_import' );
		if ( empty( $_FILES['schemadeck_import_file'] ) || ! is_array( $_FILES['schemadeck_import_file'] ) ) {
			return null;
		}
		$name = isset( $_FILES['schemadeck_import_file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['schemadeck_import_file']['name'] ) ) : '';
		$tmp  = isset( $_FILES['schemadeck_import_file']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['schemadeck_import_file']['tmp_name'] ) ) : '';
		return array(
			'name'     => $name,
			'tmp_name' => $tmp,
			'error'    => isset( $_FILES['schemadeck_import_file']['error'] ) ? absint( wp_unslash( $_FILES['schemadeck_import_file']['error'] ) ) : UPLOAD_ERR_NO_FILE,
			'size'     => isset( $_FILES['schemadeck_import_file']['size'] ) ? absint( wp_unslash( $_FILES['schemadeck_import_file']['size'] ) ) : 0,
		);
	}

	/**
	 * Checks capability and action nonce.
	 *
	 * @param string $action Action.
	 * @return void
	 */
	private function authorize( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to use SchemaDeck tools.', 'schemadeck-structured-data' ),
				esc_html__( 'Access denied', 'schemadeck-structured-data' ),
				array( 'response' => 403 )
			);
		}
		check_admin_referer( $action );
	}

	/**
	 * Sends a JSON download with safe headers.
	 *
	 * @param string $filename Filename.
	 * @param string $content  JSON content.
	 * @return void
	 */
	private function download( $filename, $content ) {
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download.
		exit;
	}

	/**
	 * Redirects to Tools with a short notice.
	 *
	 * @param string $type    Notice type.
	 * @param string $message Notice message.
	 * @return void
	 */
	private function redirect( $type, $message ) {
		set_transient(
			'schemadeck_tools_notice_' . get_current_user_id(),
			array(
				'type'    => 'success' === $type ? 'success' : 'error',
				'message' => sanitize_text_field( $message ),
			),
			60
		);
		$url = add_query_arg(
			array(
				'page' => Admin::PAGE_SLUG,
				'tab'  => 'tools',
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Displays a tools redirect notice.
	 *
	 * @return void
	 */
	public function notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'toplevel_page_' . Admin::PAGE_SLUG !== $screen->id || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$key    = 'schemadeck_tools_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) || empty( $notice['message'] ) ) {
			return;
		}
		delete_transient( $key );
		$status = 'success' === ( $notice['type'] ?? '' ) ? 'success' : 'error';
		echo '<div class="notice notice-' . esc_attr( $status ) . ' is-dismissible"><p>' . esc_html( $notice['message'] ) . '</p></div>';
	}
}
