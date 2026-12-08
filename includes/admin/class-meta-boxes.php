<?php
/**
 * Post editor controls.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck\Admin;

use BeAlpha\SchemaDeck\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Adds per-content schema controls and preview.
 */
final class Meta_Boxes {
	/**
	 * Registers editor hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );
		add_action( 'admin_notices', array( $this, 'render_save_notice' ) );
	}

	/**
	 * Whether a post type is public and mapped.
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	public static function is_mapped_post_type( $post_type ) {
		if ( ! $post_type ) {
			return false;
		}
		$object  = get_post_type_object( $post_type );
		$mapping = Settings::get( 'post_types.' . $post_type, array() );
		return $object && $object->public && is_array( $mapping ) && ! empty( $mapping['type'] );
	}

	/**
	 * Adds boxes to mapped public post types.
	 *
	 * @return void
	 */
	public function add_meta_boxes() {
		foreach ( array_keys( (array) Settings::get( 'post_types', array() ) ) as $post_type ) {
			if ( ! self::is_mapped_post_type( $post_type ) ) {
				continue;
			}
			add_meta_box(
				'schemadeck-settings',
				__( 'SchemaDeck', 'schemadeck-structured-data' ),
				array( $this, 'render_settings' ),
				$post_type,
				'normal',
				'default'
			);
			add_meta_box(
				'schemadeck-preview',
				__( 'SchemaDeck JSON-LD Preview', 'schemadeck-structured-data' ),
				array( $this, 'render_preview' ),
				$post_type,
				'normal',
				'low'
			);
		}
	}

	/**
	 * Renders per-post controls.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public function render_settings( $post ) {
		wp_nonce_field( 'schemadeck_save_post_' . $post->ID, 'schemadeck_meta_nonce' );
		$disabled  = (bool) get_post_meta( $post->ID, '_schemadeck_disable', true );
		$type      = (string) get_post_meta( $post->ID, '_schemadeck_type', true );
		$overrides = get_post_meta( $post->ID, '_schemadeck_overrides', true );
		if ( is_array( $overrides ) ) {
			$overrides = wp_json_encode( $overrides, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		$overrides = is_string( $overrides ) ? $overrides : '';
		$custom    = (string) get_post_meta( $post->ID, '_schemadeck_custom_json', true );
		$default   = Settings::get( 'post_types.' . $post->post_type . '.type', '' );
		$types     = $this->schema_types();
		/* translators: %s: default Schema.org type. */
		$default_label = sprintf( __( 'Use post type default (%s)', 'schemadeck-structured-data' ), $default ? $default : __( 'none', 'schemadeck-structured-data' ) );
		?>
		<div class="schemadeck-metabox">
			<label class="schemadeck-toggle">
				<input type="checkbox" name="schemadeck_disable" value="1" <?php checked( $disabled ); ?>>
				<span><strong><?php esc_html_e( 'Disable schema for this content', 'schemadeck-structured-data' ); ?></strong><small><?php esc_html_e( 'Prevents SchemaDeck output for this item only.', 'schemadeck-structured-data' ); ?></small></span>
			</label>
			<div class="schemadeck-field">
				<label for="schemadeck-type"><strong><?php esc_html_e( 'Schema type', 'schemadeck-structured-data' ); ?></strong></label>
				<select id="schemadeck-type" name="schemadeck_type">
					<option value=""><?php echo esc_html( $default_label ); ?></option>
					<?php
					foreach ( $types as $schema_type ) :
						?>
						<option value="<?php echo esc_attr( $schema_type ); ?>" <?php selected( $type, $schema_type ); ?>><?php echo esc_html( $schema_type ); ?></option><?php endforeach; ?>
				</select>
			</div>
			<div class="schemadeck-field">
				<label for="schemadeck-overrides"><strong><?php esc_html_e( 'Property overrides (JSON)', 'schemadeck-structured-data' ); ?></strong></label>
				<textarea id="schemadeck-overrides" class="large-text code" rows="7" name="schemadeck_overrides" data-schemadeck-json data-schemadeck-json-object><?php echo esc_textarea( $overrides ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Override generated properties with a JSON object, for example {"headline":"A custom headline"}.', 'schemadeck-structured-data' ); ?></p>
			</div>
			<div class="schemadeck-field">
				<label for="schemadeck-custom-json"><strong><?php esc_html_e( 'Additional custom JSON-LD', 'schemadeck-structured-data' ); ?></strong></label>
				<textarea id="schemadeck-custom-json" class="large-text code" rows="9" name="schemadeck_custom_json" data-schemadeck-json><?php echo esc_textarea( $custom ); ?></textarea>
				<p class="description"><?php esc_html_e( 'A valid JSON object or array. Content is encoded as data and is never executed.', 'schemadeck-structured-data' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders actual generated JSON and validator feedback.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public function render_preview( $post ) {
		$graph = Admin::call_service( 'BeAlpha\\SchemaDeck\\Schema_Manager', 'graph', array( $post ), null );
		if ( null === $graph ) {
			$graph = Admin::call_service( 'BeAlpha\\SchemaDeck\\Schema_Manager', 'graph', array( $post->ID ), null );
		}
		if ( null === $graph ) {
			$custom = get_post_meta( $post->ID, '_schemadeck_custom_json', true );
			$graph  = $custom ? json_decode( $custom, true ) : null;
		}

		if ( null === $graph || array() === $graph ) {
			?>
			<div class="schemadeck-empty">
				<span class="dashicons dashicons-editor-code"></span>
				<h3><?php esc_html_e( 'No preview is available yet', 'schemadeck-structured-data' ); ?></h3>
				<p><?php esc_html_e( 'Save the post after selecting a schema type. A generated JSON-LD preview will appear here.', 'schemadeck-structured-data' ); ?></p>
			</div>
			<?php
			return;
		}

		$json       = wp_json_encode( $graph, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$validation = Admin::call_service(
			'BeAlpha\\SchemaDeck\\Schema_Validator',
			'validate',
			array(
				array(
					'@context' => 'https://schema.org',
					'@graph'   => $graph,
				),
			),
			array()
		);
		$warnings   = $this->validation_messages( $validation );
		?>
		<div class="schemadeck-preview-toolbar">
			<p><?php esc_html_e( 'Preview of the graph generated from the currently saved post.', 'schemadeck-structured-data' ); ?></p>
			<button type="button" class="button" data-schemadeck-copy="#schemadeck-json-preview"><?php esc_html_e( 'Copy JSON', 'schemadeck-structured-data' ); ?></button>
		</div>
		<?php if ( $warnings ) : ?>
			<div class="notice notice-warning inline"><p><strong><?php esc_html_e( 'Validation warnings', 'schemadeck-structured-data' ); ?></strong></p><ul>
				<?php
				foreach ( $warnings as $warning ) :
					?>
					<li><?php echo esc_html( $warning ); ?></li><?php endforeach; ?>
			</ul></div>
		<?php else : ?>
			<p class="schemadeck-valid"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e( 'No local validation warnings.', 'schemadeck-structured-data' ); ?></p>
		<?php endif; ?>
		<pre id="schemadeck-json-preview" class="schemadeck-code"><code><?php echo esc_html( $json ); ?></code></pre>
		<?php
	}

	/**
	 * Saves protected post metadata.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 * @return void
	 */
	public function save( $post_id, $post ) {
		if ( ! isset( $_POST['schemadeck_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['schemadeck_meta_nonce'] ) ), 'schemadeck_save_post_' . $post_id ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || ! self::is_mapped_post_type( $post->post_type ) ) {
			return;
		}

		update_post_meta( $post_id, '_schemadeck_disable', isset( $_POST['schemadeck_disable'] ) ? '1' : '0' );

		$type = isset( $_POST['schemadeck_type'] ) ? Settings::sanitize_type( sanitize_text_field( wp_unslash( $_POST['schemadeck_type'] ) ) ) : '';
		if ( $type && ! in_array( $type, $this->schema_types(), true ) ) {
			$type = '';
		}
		$this->save_or_delete( $post_id, '_schemadeck_type', $type );

		$overrides = isset( $_POST['schemadeck_overrides'] ) ? sanitize_textarea_field( wp_unslash( $_POST['schemadeck_overrides'] ) ) : '';
		$custom    = isset( $_POST['schemadeck_custom_json'] ) ? sanitize_textarea_field( wp_unslash( $_POST['schemadeck_custom_json'] ) ) : '';
		$this->save_json_meta( $post_id, '_schemadeck_overrides', $overrides, true );
		$this->save_json_meta( $post_id, '_schemadeck_custom_json', $custom, false );
	}

	/**
	 * Saves a JSON metadata value when valid.
	 *
	 * @param int    $post_id     Post ID.
	 * @param string $meta_key    Metadata key.
	 * @param string $raw         Sanitized JSON string.
	 * @param bool   $object_only Require object root.
	 * @return void
	 */
	private function save_json_meta( $post_id, $meta_key, $raw, $object_only ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			delete_post_meta( $post_id, $meta_key );
			return;
		}
		$root  = json_decode( $raw );
		$value = json_decode( $raw, true );
		$valid = JSON_ERROR_NONE === json_last_error() && is_array( $value ) && ( ! $object_only || is_object( $root ) );
		if ( ! $valid ) {
			set_transient( 'schemadeck_meta_error_' . get_current_user_id(), __( 'SchemaDeck did not save one or more JSON fields because the JSON was invalid or had an unsupported root.', 'schemadeck-structured-data' ), 60 );
			return;
		}
		$value  = Settings::sanitize_schema_data( $value );
		$stored = $object_only ? $value : wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! is_array( $value ) || array() === $value || ( ! $object_only && ! is_string( $stored ) ) ) {
			delete_post_meta( $post_id, $meta_key );
			return;
		}
		update_post_meta( $post_id, $meta_key, $stored );
	}

	/**
	 * Saves or removes scalar metadata.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @param string $value   Value.
	 * @return void
	 */
	private function save_or_delete( $post_id, $key, $value ) {
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, $value );
		}
	}

	/**
	 * Displays a one-time JSON save warning.
	 *
	 * @return void
	 */
	public function render_save_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base ) {
			return;
		}
		$key     = 'schemadeck_meta_error_' . get_current_user_id();
		$message = get_transient( $key );
		if ( ! is_string( $message ) || '' === $message ) {
			return;
		}
		delete_transient( $key );
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * Returns schema type names.
	 *
	 * @return array
	 */
	private function schema_types() {
		$all   = Admin::call_service( 'BeAlpha\\SchemaDeck\\Schema_Registry', 'all', array(), array() );
		$types = array();
		foreach ( (array) $all as $key => $definition ) {
			if ( is_string( $key ) ) {
				$types[] = $key;
			} elseif ( is_string( $definition ) ) {
				$types[] = $definition;
			} elseif ( is_array( $definition ) && isset( $definition['type'] ) ) {
				$types[] = $definition['type'];
			}
		}
		$types = $types ? $types : (array) Settings::get( 'enabled_types', array() );
		return array_values( array_unique( array_filter( array_map( array( Settings::class, 'sanitize_type' ), $types ) ) ) );
	}

	/**
	 * Normalizes validator output to strings.
	 *
	 * @param mixed $result Validator response.
	 * @return array
	 */
	private function validation_messages( $result ) {
		if ( is_wp_error( $result ) ) {
			return $result->get_error_messages();
		}
		if ( is_array( $result ) && isset( $result['valid'] ) ) {
			$result = array_merge(
				(array) ( $result['errors'] ?? array() ),
				(array) ( $result['warnings'] ?? array() ),
				(array) ( $result['recommendations'] ?? array() ),
				(array) ( $result['google'] ?? array() )
			);
		}
		$messages = array();
		foreach ( (array) $result as $item ) {
			if ( is_string( $item ) ) {
				$messages[] = $item;
			} elseif ( is_array( $item ) && isset( $item['message'] ) ) {
				$messages[] = (string) $item['message'];
			}
		}
		return array_filter( $messages );
	}
}
