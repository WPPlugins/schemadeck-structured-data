<?php
/**
 * SchemaDeck settings screens.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck\Admin;

use BeAlpha\SchemaDeck\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the native WordPress administration page.
 */
final class Admin_Page {
	/**
	 * Supported tabs.
	 *
	 * @var array
	 */
	private $tabs = array();

	/**
	 * Initializes translated tab labels.
	 */
	public function __construct() {
		$this->tabs = array(
			'overview'      => __( 'Overview', 'schemadeck-structured-data' ),
			'business'      => __( 'Business Information', 'schemadeck-structured-data' ),
			'configuration' => __( 'Schema Configuration', 'schemadeck-structured-data' ),
			'mapping'       => __( 'Field Mapping', 'schemadeck-structured-data' ),
			'integrations'  => __( 'Integrations', 'schemadeck-structured-data' ),
			'validation'    => __( 'Validation', 'schemadeck-structured-data' ),
			'tools'         => __( 'Tools', 'schemadeck-structured-data' ),
		);
	}

	/**
	 * Registers the top-level menu.
	 *
	 * @return void
	 */
	public function add_menu() {
		$hook = add_menu_page(
			__( 'SchemaDeck', 'schemadeck-structured-data' ),
			__( 'SchemaDeck', 'schemadeck-structured-data' ),
			'manage_options',
			Admin::PAGE_SLUG,
			array( $this, 'render' ),
			'dashicons-share-alt2',
			58
		);
		add_action( 'load-' . $hook, array( $this, 'add_help' ) );
	}

	/**
	 * Registers the settings repository.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'schemadeck',
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Admin::class, 'sanitize_partial_settings' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	/**
	 * Adds contextual help.
	 *
	 * @return void
	 */
	public function add_help() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		$screen->add_help_tab(
			array(
				'id'      => 'schemadeck_getting_started',
				'title'   => __( 'Getting started', 'schemadeck-structured-data' ),
				'content' => '<p>' . esc_html__( 'Start with Business Information, choose schema types for public content, then review Validation. SchemaDeck emits JSON-LD only when global output and the post type are enabled.', 'schemadeck-structured-data' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'schemadeck_overrides',
				'title'   => __( 'Per-post overrides', 'schemadeck-structured-data' ),
				'content' => '<p>' . esc_html__( 'Mapped post types receive a SchemaDeck panel in the editor. Its values override global mapping for that post only. Custom JSON must have an object or array root.', 'schemadeck-structured-data' ) . '</p>',
			)
		);
		$screen->set_help_sidebar(
			'<p><strong>' . esc_html__( 'SchemaDeck', 'schemadeck-structured-data' ) . '</strong></p><p><a href="https://schema.org/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Schema.org reference', 'schemadeck-structured-data' ) . '</a></p>'
		);
	}

	/**
	 * Renders the admin page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage SchemaDeck.', 'schemadeck-structured-data' ) );
		}

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $this->tabs[ $tab ] ) ) {
			$tab = 'overview';
		}
		$settings = Settings::all();
		/* translators: %s: SchemaDeck version number. */
		$version_label = sprintf( __( 'Version %s', 'schemadeck-structured-data' ), SCHEMADECK_VERSION );
		?>
		<div class="wrap schemadeck-admin">
			<div class="schemadeck-header">
				<div>
					<h1><?php esc_html_e( 'SchemaDeck', 'schemadeck-structured-data' ); ?></h1>
					<p><?php esc_html_e( 'Structured data that follows your content.', 'schemadeck-structured-data' ); ?></p>
				</div>
				<span class="schemadeck-version"><?php echo esc_html( $version_label ); ?></span>
			</div>
			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'SchemaDeck sections', 'schemadeck-structured-data' ); ?>">
				<?php foreach ( $this->tabs as $slug => $label ) : ?>
					<a class="nav-tab <?php echo $tab === $slug ? 'nav-tab-active' : ''; ?>" href="
					<?php
					echo esc_url(
						add_query_arg(
							array(
								'page' => Admin::PAGE_SLUG,
								'tab'  => $slug,
							),
							admin_url( 'admin.php' )
						)
					);
					?>
										" <?php echo $tab === $slug ? 'aria-current="page"' : ''; ?>>
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>
			<?php settings_errors(); ?>
			<div class="schemadeck-content">
				<?php $this->render_tab( $tab, $settings ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Dispatches a tab.
	 *
	 * @param string $tab      Tab slug.
	 * @param array  $settings Settings.
	 * @return void
	 */
	private function render_tab( $tab, array $settings ) {
		$method = 'render_' . $tab;
		if ( method_exists( $this, $method ) ) {
			$this->$method( $settings );
		}
	}

	/**
	 * Overview.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private function render_overview( array $settings ) {
		$types       = $this->registry_types();
		$post_types  = array_filter(
			(array) $settings['post_types'],
			static function ( $mapping ) {
				return ! empty( $mapping['enabled'] );
			}
		);
		$business_ok = ! empty( $settings['business']['name'] ) && ! empty( $settings['business']['url'] );
		?>
		<div class="schemadeck-grid schemadeck-grid--cards">
			<?php $this->status_card( __( 'Schema output', 'schemadeck-structured-data' ), ! empty( $settings['global_output'] ) ? __( 'Enabled', 'schemadeck-structured-data' ) : __( 'Disabled', 'schemadeck-structured-data' ), ! empty( $settings['global_output'] ) ); ?>
			<?php $this->status_card( __( 'Business profile', 'schemadeck-structured-data' ), $business_ok ? __( 'Ready', 'schemadeck-structured-data' ) : __( 'Needs attention', 'schemadeck-structured-data' ), $business_ok ); ?>
			<?php $this->status_card( __( 'Mapped post types', 'schemadeck-structured-data' ), (string) count( $post_types ), count( $post_types ) > 0 ); ?>
			<?php $this->status_card( __( 'Available schema types', 'schemadeck-structured-data' ), (string) count( $types ), count( $types ) > 0 ); ?>
		</div>
		<div class="schemadeck-panel">
			<h2><?php esc_html_e( 'Setup checklist', 'schemadeck-structured-data' ); ?></h2>
			<ul class="schemadeck-checklist">
				<?php $this->check_item( $business_ok, __( 'Add your organization name and canonical URL.', 'schemadeck-structured-data' ), 'business' ); ?>
				<?php $this->check_item( ! empty( $settings['enabled_types'] ), __( 'Choose the schema types SchemaDeck may generate.', 'schemadeck-structured-data' ), 'configuration' ); ?>
				<?php $this->check_item( ! empty( $post_types ), __( 'Map public post types to schema types.', 'schemadeck-structured-data' ), 'configuration' ); ?>
				<?php $this->check_item( ! empty( $settings['global_output'] ), __( 'Enable global schema output when configuration is ready.', 'schemadeck-structured-data' ), 'configuration' ); ?>
			</ul>
		</div>
		<?php
	}

	/**
	 * Business information.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private function render_business( array $settings ) {
		$business = $settings['business'];
		$fields   = array(
			'name'             => array( __( 'Organization name', 'schemadeck-structured-data' ), 'text', true ),
			'legal_name'       => array( __( 'Legal name', 'schemadeck-structured-data' ), 'text', false ),
			'url'              => array( __( 'Canonical URL', 'schemadeck-structured-data' ), 'url', true ),
			'logo'             => array( __( 'Logo URL', 'schemadeck-structured-data' ), 'url', false ),
			'image'            => array( __( 'Primary image URL', 'schemadeck-structured-data' ), 'url', false ),
			'telephone'        => array( __( 'Telephone', 'schemadeck-structured-data' ), 'tel', false ),
			'email'            => array( __( 'Email', 'schemadeck-structured-data' ), 'email', false ),
			'street_address'   => array( __( 'Street address', 'schemadeck-structured-data' ), 'text', false ),
			'city'             => array( __( 'City', 'schemadeck-structured-data' ), 'text', false ),
			'region'           => array( __( 'Region / state', 'schemadeck-structured-data' ), 'text', false ),
			'postal_code'      => array( __( 'Postal code', 'schemadeck-structured-data' ), 'text', false ),
			'country'          => array( __( 'Country code', 'schemadeck-structured-data' ), 'text', false ),
			'latitude'         => array( __( 'Latitude', 'schemadeck-structured-data' ), 'text', false ),
			'longitude'        => array( __( 'Longitude', 'schemadeck-structured-data' ), 'text', false ),
			'price_range'      => array( __( 'Price range', 'schemadeck-structured-data' ), 'text', false ),
			'founding_date'    => array( __( 'Founding date', 'schemadeck-structured-data' ), 'text', false ),
			'tax_id'           => array( __( 'Tax ID', 'schemadeck-structured-data' ), 'text', false ),
			'checkin_time'     => array( __( 'Check-in time', 'schemadeck-structured-data' ), 'text', false ),
			'checkout_time'    => array( __( 'Check-out time', 'schemadeck-structured-data' ), 'text', false ),
			'star_rating'      => array( __( 'Star rating', 'schemadeck-structured-data' ), 'number', false ),
			'number_of_rooms'  => array( __( 'Number of rooms', 'schemadeck-structured-data' ), 'number', false ),
			'menu_url'         => array( __( 'Menu URL', 'schemadeck-structured-data' ), 'url', false ),
			'reservations_url' => array( __( 'Reservations URL', 'schemadeck-structured-data' ), 'url', false ),
			'parent_name'      => array( __( 'Containing place name', 'schemadeck-structured-data' ), 'text', false ),
			'parent_url'       => array( __( 'Containing place URL', 'schemadeck-structured-data' ), 'url', false ),
		);
		$this->form_start( __( 'Business identity', 'schemadeck-structured-data' ), __( 'Used as the authoritative source for Organization and LocalBusiness properties.', 'schemadeck-structured-data' ) );
		?>
		<div class="schemadeck-form-grid">
			<div class="schemadeck-field">
				<label for="schemadeck-business-type"><?php esc_html_e( 'Schema.org business type', 'schemadeck-structured-data' ); ?></label>
				<select id="schemadeck-business-type" name="<?php echo esc_attr( Settings::OPTION ); ?>[business][type]">
					<?php foreach ( $this->business_types() as $business_type ) : ?>
						<option value="<?php echo esc_attr( $business_type ); ?>" <?php selected( $business['type'] ?? 'Organization', $business_type ); ?>><?php echo esc_html( $business_type ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<?php foreach ( $fields as $key => $field ) : ?>
				<div class="schemadeck-field">
					<label for="schemadeck-business-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field[0] ); ?><?php echo $field[2] ? ' *' : ''; ?></label>
					<input id="schemadeck-business-<?php echo esc_attr( $key ); ?>" class="regular-text" type="<?php echo esc_attr( $field[1] ); ?>" name="<?php echo esc_attr( Settings::OPTION ); ?>[business][<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $business[ $key ] ?? '' ); ?>" <?php echo $field[2] ? 'required' : ''; ?>>
				</div>
			<?php endforeach; ?>
			<div class="schemadeck-field schemadeck-field--wide">
				<label for="schemadeck-business-description"><?php esc_html_e( 'Description', 'schemadeck-structured-data' ); ?></label>
				<textarea id="schemadeck-business-description" name="<?php echo esc_attr( Settings::OPTION ); ?>[business][description]" rows="4"><?php echo esc_textarea( $business['description'] ?? '' ); ?></textarea>
			</div>
			<div class="schemadeck-field schemadeck-field--wide">
				<label for="schemadeck-same-as"><?php esc_html_e( 'Social and profile URLs', 'schemadeck-structured-data' ); ?></label>
				<textarea id="schemadeck-same-as" name="<?php echo esc_attr( Settings::OPTION ); ?>[business][same_as]" rows="4" data-schemadeck-lines><?php echo esc_textarea( implode( "\n", (array) ( $business['same_as'] ?? array() ) ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One full URL per line.', 'schemadeck-structured-data' ); ?></p>
			</div>
			<?php
			$line_fields = array(
				'opening_hours'  => __( 'Opening hours', 'schemadeck-structured-data' ),
				'amenities'      => __( 'Amenities', 'schemadeck-structured-data' ),
				'serves_cuisine' => __( 'Cuisines served', 'schemadeck-structured-data' ),
			);
			foreach ( $line_fields as $key => $label ) :
				?>
				<div class="schemadeck-field schemadeck-field--wide">
					<label for="schemadeck-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
					<textarea id="schemadeck-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( Settings::OPTION ); ?>[business][<?php echo esc_attr( $key ); ?>]" rows="3"><?php echo esc_textarea( implode( "\n", (array) ( $business[ $key ] ?? array() ) ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One value per line.', 'schemadeck-structured-data' ); ?></p>
				</div>
			<?php endforeach; ?>
			<div class="schemadeck-field">
				<label><input type="hidden" name="<?php echo esc_attr( Settings::OPTION ); ?>[business][accepts_reservations]" value="0"><input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[business][accepts_reservations]" value="1" <?php checked( ! empty( $business['accepts_reservations'] ) ); ?>> <?php esc_html_e( 'Accepts reservations', 'schemadeck-structured-data' ); ?></label>
			</div>
			<?php
			foreach ( array(
				'contact_points' => __( 'Contact points (JSON array)', 'schemadeck-structured-data' ),
				'locations'      => __( 'Additional locations (JSON array)', 'schemadeck-structured-data' ),
			) as $key => $label ) :
				?>
				<div class="schemadeck-field schemadeck-field--wide">
					<label for="schemadeck-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
					<textarea class="code" id="schemadeck-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( Settings::OPTION ); ?>[business][<?php echo esc_attr( $key ); ?>]" rows="5" data-schemadeck-json data-schemadeck-json-array><?php echo esc_textarea( wp_json_encode( $business[ $key ] ?? array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); ?></textarea>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
		$this->form_end();
	}

	/**
	 * Schema configuration.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private function render_configuration( array $settings ) {
		$types      = $this->registry_types();
		$post_types = $this->available_post_types();
		$this->form_start( __( 'Schema configuration', 'schemadeck-structured-data' ), __( 'Control global output and assign a default schema type to each public content type.', 'schemadeck-structured-data' ) );
		?>
		<label class="schemadeck-toggle">
			<input type="hidden" name="<?php echo esc_attr( Settings::OPTION ); ?>[global_output]" value="0">
			<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[global_output]" value="1" <?php checked( ! empty( $settings['global_output'] ) ); ?>>
			<span><strong><?php esc_html_e( 'Enable SchemaDeck JSON-LD output', 'schemadeck-structured-data' ); ?></strong><small><?php esc_html_e( 'Turn this off while preparing configuration or troubleshooting.', 'schemadeck-structured-data' ); ?></small></span>
		</label>
		<h3><?php esc_html_e( 'Enabled schema types', 'schemadeck-structured-data' ); ?></h3>
		<input type="hidden" name="<?php echo esc_attr( Settings::OPTION ); ?>[enabled_types][]" value="">
		<?php if ( $types ) : ?>
			<div class="schemadeck-checkbox-grid">
				<?php foreach ( $types as $type ) : ?>
					<label><input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[enabled_types][]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, (array) $settings['enabled_types'], true ) ); ?>> <?php echo esc_html( $type ); ?></label>
				<?php endforeach; ?>
			</div>
		<?php else : ?>
			<?php $this->empty_state( __( 'No schema definitions are registered yet.', 'schemadeck-structured-data' ), __( 'Schema types will appear here after the registry is loaded.', 'schemadeck-structured-data' ) ); ?>
		<?php endif; ?>
		<h3><?php esc_html_e( 'Post type defaults', 'schemadeck-structured-data' ); ?></h3>
		<?php if ( $post_types ) : ?>
			<table class="widefat striped schemadeck-table">
				<thead><tr><th><?php esc_html_e( 'Content type', 'schemadeck-structured-data' ); ?></th><th><?php esc_html_e( 'Generate schema', 'schemadeck-structured-data' ); ?></th><th><?php esc_html_e( 'Default type', 'schemadeck-structured-data' ); ?></th></tr></thead>
				<tbody>
				<?php
				foreach ( $post_types as $slug => $label ) :
					$mapping = $settings['post_types'][ $slug ] ?? array();
					/* translators: %s: post type label. */
					$enable_label = sprintf( __( 'Enable %s', 'schemadeck-structured-data' ), $label );
					?>
					<tr>
						<td><strong><?php echo esc_html( $label ); ?></strong><code><?php echo esc_html( $slug ); ?></code></td>
						<td><input type="hidden" name="<?php echo esc_attr( Settings::OPTION ); ?>[post_types][<?php echo esc_attr( $slug ); ?>][enabled]" value="0"><input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[post_types][<?php echo esc_attr( $slug ); ?>][enabled]" value="1" <?php checked( ! empty( $mapping['enabled'] ) ); ?>><span class="screen-reader-text"><?php echo esc_html( $enable_label ); ?></span></td>
						<td>
							<select name="<?php echo esc_attr( Settings::OPTION ); ?>[post_types][<?php echo esc_attr( $slug ); ?>][type]">
								<?php
								foreach ( $types as $type ) :
									?>
									<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $mapping['type'] ?? '', $type ); ?>><?php echo esc_html( $type ); ?></option><?php endforeach; ?>
							</select>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php else : ?>
			<?php $this->empty_state( __( 'No public post types are available.', 'schemadeck-structured-data' ), __( 'Register a public post type to configure its schema output.', 'schemadeck-structured-data' ) ); ?>
		<?php endif; ?>
		<?php
		$this->form_end();
	}

	/**
	 * Field mapping.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private function render_mapping( array $settings ) {
		$post_types  = $this->available_post_types();
		$sources     = Admin::call_service( 'BeAlpha\\SchemaDeck\\Field_Mapper', 'sources', array(), array() );
		$sources     = is_array( $sources ) ? $sources : array(
			'title'    => __( 'WordPress title', 'schemadeck-structured-data' ),
			'content'  => __( 'WordPress content', 'schemadeck-structured-data' ),
			'meta'     => __( 'Custom post metadata', 'schemadeck-structured-data' ),
			'constant' => __( 'Default value', 'schemadeck-structured-data' ),
		);
		$value_types = array( 'string', 'text', 'url', 'image', 'number', 'boolean', 'date', 'datetime', 'array', 'object' );
		$this->form_start( __( 'Field mapping', 'schemadeck-structured-data' ), __( 'Map schema properties to WordPress fields, post meta keys, or static values. Use plain source identifiers only.', 'schemadeck-structured-data' ) );
		?>
		<input type="hidden" name="<?php echo esc_attr( Settings::OPTION ); ?>[field_mappings_present]" value="1">
		<?php
		if ( ! $post_types ) {
			$this->empty_state( __( 'There are no public post types to map.', 'schemadeck-structured-data' ), __( 'Register a public post type before adding field mappings.', 'schemadeck-structured-data' ) );
		} else {
			foreach ( $post_types as $post_type => $label ) {
				$mappings = isset( $settings['field_mappings'][ $post_type ] ) && is_array( $settings['field_mappings'][ $post_type ] ) ? $settings['field_mappings'][ $post_type ] : array();
				/* translators: %d: number of field mappings. */
				$mapping_count = sprintf( _n( '%d mapping', '%d mappings', count( $mappings ), 'schemadeck-structured-data' ), count( $mappings ) );
				?>
				<details class="schemadeck-mapping" <?php echo array_key_first( $post_types ) === $post_type ? 'open' : ''; ?>>
					<summary><?php echo esc_html( $label ); ?> <code><?php echo esc_html( $post_type ); ?></code><span><?php echo esc_html( $mapping_count ); ?></span></summary>
					<div class="schemadeck-mapping__rows" data-schemadeck-repeater>
						<?php
						if ( ! $mappings ) {
							$mappings = array( '' => array() );
						}
						foreach ( $mappings as $property => $mapping ) :
							$mapping = is_array( $mapping ) ? $mapping : array( 'source' => $mapping );
							$prefix  = Settings::OPTION . '[field_mapping_rows][' . $post_type . '][%index%]';
							?>
							<div class="schemadeck-mapping__row">
								<input type="text" value="<?php echo esc_attr( $property ); ?>" placeholder="<?php esc_attr_e( 'Property (for example headline)', 'schemadeck-structured-data' ); ?>" data-schemadeck-property data-schemadeck-mapping-field data-schemadeck-name="<?php echo esc_attr( $prefix . '[property]' ); ?>">
								<select data-schemadeck-mapping-field data-schemadeck-name="<?php echo esc_attr( $prefix . '[source]' ); ?>" aria-label="<?php esc_attr_e( 'Data source', 'schemadeck-structured-data' ); ?>">
									<?php
									foreach ( $sources as $source => $source_label ) :
										?>
										<option value="<?php echo esc_attr( $source ); ?>" <?php selected( $mapping['source'] ?? '', $source ); ?>><?php echo esc_html( $source_label ); ?></option><?php endforeach; ?>
								</select>
								<input type="text" value="<?php echo esc_attr( $mapping['key'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Meta key / option key', 'schemadeck-structured-data' ); ?>" data-schemadeck-mapping-field data-schemadeck-name="<?php echo esc_attr( $prefix . '[key]' ); ?>">
								<select data-schemadeck-mapping-field data-schemadeck-name="<?php echo esc_attr( $prefix . '[value_type]' ); ?>" aria-label="<?php esc_attr_e( 'Value type', 'schemadeck-structured-data' ); ?>">
									<?php
									foreach ( $value_types as $value_type ) :
										?>
										<option value="<?php echo esc_attr( $value_type ); ?>" <?php selected( $mapping['value_type'] ?? 'string', $value_type ); ?>><?php echo esc_html( ucfirst( $value_type ) ); ?></option><?php endforeach; ?>
								</select>
								<input type="text" value="<?php echo esc_attr( is_scalar( $mapping['default'] ?? '' ) ? $mapping['default'] : '' ); ?>" placeholder="<?php esc_attr_e( 'Default value', 'schemadeck-structured-data' ); ?>" data-schemadeck-mapping-field data-schemadeck-name="<?php echo esc_attr( $prefix . '[default]' ); ?>">
								<label class="schemadeck-required"><input type="checkbox" value="1" <?php checked( ! empty( $mapping['required'] ) ); ?> data-schemadeck-mapping-field data-schemadeck-name="<?php echo esc_attr( $prefix . '[required]' ); ?>"> <?php esc_html_e( 'Required', 'schemadeck-structured-data' ); ?></label>
								<button type="button" class="button-link-delete" data-schemadeck-remove><?php esc_html_e( 'Remove', 'schemadeck-structured-data' ); ?></button>
							</div>
						<?php endforeach; ?>
						<button type="button" class="button" data-schemadeck-add><?php esc_html_e( 'Add mapping', 'schemadeck-structured-data' ); ?></button>
					</div>
				</details>
				<?php
			}
		}
		$this->form_end();
	}

	/**
	 * Integrations.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private function render_integrations( array $settings ) {
		$statuses = Admin::call_service( 'BeAlpha\\SchemaDeck\\Compatibility_Manager', 'statuses', array(), array() );
		$statuses = is_array( $statuses ) ? $statuses : array();
		$this->form_start( __( 'Integrations and compatibility', 'schemadeck-structured-data' ), __( 'Choose who controls structured data when another SEO plugin is active.', 'schemadeck-structured-data' ) );
		$plugins = array(
			'yoast'           => __( 'Yoast SEO', 'schemadeck-structured-data' ),
			'rank_math'       => __( 'Rank Math', 'schemadeck-structured-data' ),
			'woocommerce'     => __( 'WooCommerce', 'schemadeck-structured-data' ),
			'events_calendar' => __( 'The Events Calendar', 'schemadeck-structured-data' ),
		);
		foreach ( $plugins as $key => $label ) :
			$status = $statuses[ $key ] ?? null;
			/* translators: %s: integration name. */
			$compatibility_label = sprintf( __( '%s compatibility mode', 'schemadeck-structured-data' ), $label );
			?>
			<div class="schemadeck-integration">
				<div><h3><?php echo esc_html( $label ); ?></h3><p><?php echo esc_html( $this->status_text( $status ) ); ?></p></div>
				<select name="<?php echo esc_attr( Settings::OPTION ); ?>[compatibility][<?php echo esc_attr( $key ); ?>]" aria-label="<?php echo esc_attr( $compatibility_label ); ?>">
					<option value="auto" <?php selected( $settings['compatibility'][ $key ] ?? 'auto', 'auto' ); ?>><?php esc_html_e( 'Automatic (recommended)', 'schemadeck-structured-data' ); ?></option>
					<option value="schemadeck" <?php selected( $settings['compatibility'][ $key ] ?? '', 'schemadeck' ); ?>><?php esc_html_e( 'SchemaDeck only', 'schemadeck-structured-data' ); ?></option>
					<option value="external" <?php selected( $settings['compatibility'][ $key ] ?? '', 'external' ); ?>><?php esc_html_e( 'Other plugin only', 'schemadeck-structured-data' ); ?></option>
					<option value="both" <?php selected( $settings['compatibility'][ $key ] ?? '', 'both' ); ?>><?php esc_html_e( 'Allow both (advanced)', 'schemadeck-structured-data' ); ?></option>
				</select>
			</div>
		<?php endforeach; ?>
		<h3><?php esc_html_e( 'Data adapters', 'schemadeck-structured-data' ); ?></h3>
		<?php
		foreach ( array(
			'acf'      => 'Advanced Custom Fields',
			'meta_box' => 'Meta Box',
		) as $key => $label ) :
			?>
			<div class="schemadeck-integration">
				<div><h3><?php echo esc_html( $label ); ?></h3><p><?php echo esc_html( $this->status_text( $statuses[ $key ] ?? null ) ); ?></p></div>
				<span class="dashicons <?php echo ! empty( $statuses[ $key ]['active'] ) ? 'dashicons-yes-alt' : 'dashicons-minus'; ?>" aria-hidden="true"></span>
			</div>
		<?php endforeach; ?>
		<p class="description"><?php esc_html_e( 'Allowing both providers can produce duplicate entities. Automatic mode is safest for most sites.', 'schemadeck-structured-data' ); ?></p>
		<?php
		$this->form_end();
	}

	/**
	 * Validation.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private function render_validation( array $settings ) {
		$graph   = Admin::call_service( 'BeAlpha\\SchemaDeck\\Schema_Manager', 'graph', array(), null );
		$payload = is_array( $graph ) && $graph ? array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		) : ( ! empty( $settings['custom_json'] ) ? json_decode( $settings['custom_json'], true ) : array() );
		$result  = Admin::call_service( 'BeAlpha\\SchemaDeck\\Schema_Validator', 'validate', array( $payload ), array() );
		$items   = $this->normalize_messages( $result );
		?>
		<div class="schemadeck-panel">
			<h2><?php esc_html_e( 'Configuration validation', 'schemadeck-structured-data' ); ?></h2>
			<p><?php esc_html_e( 'This local check reviews the currently saved configuration. Test a published URL with a search engine tool for final eligibility.', 'schemadeck-structured-data' ); ?></p>
			<?php if ( $items ) : ?>
				<ul class="schemadeck-notices">
					<?php
					foreach ( $items as $item ) :
						?>
						<li class="schemadeck-notice schemadeck-notice--<?php echo esc_attr( $item['level'] ); ?>"><strong><?php echo esc_html( ucfirst( $item['level'] ) ); ?></strong> <?php echo esc_html( $item['message'] ); ?></li><?php endforeach; ?>
				</ul>
			<?php elseif ( class_exists( 'BeAlpha\\SchemaDeck\\Schema_Validator' ) ) : ?>
				<div class="schemadeck-empty schemadeck-empty--success"><span class="dashicons dashicons-yes-alt"></span><h3><?php esc_html_e( 'No validation warnings', 'schemadeck-structured-data' ); ?></h3><p><?php esc_html_e( 'The saved configuration passed SchemaDeck’s local checks.', 'schemadeck-structured-data' ); ?></p></div>
			<?php else : ?>
				<?php $this->empty_state( __( 'Validator is not available.', 'schemadeck-structured-data' ), __( 'Save your settings and reload after all SchemaDeck components are active.', 'schemadeck-structured-data' ) ); ?>
			<?php endif; ?>
		</div>
		<div class="schemadeck-panel">
			<h2><?php esc_html_e( 'Site-wide custom JSON-LD', 'schemadeck-structured-data' ); ?></h2>
			<form action="options.php" method="post" data-schemadeck-json-form>
				<?php settings_fields( 'schemadeck' ); ?>
				<textarea class="large-text code" rows="14" name="<?php echo esc_attr( Settings::OPTION ); ?>[custom_json]" data-schemadeck-json><?php echo esc_textarea( $settings['custom_json'] ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Advanced: provide a valid JSON object or array. It is sanitized on save and never executed.', 'schemadeck-structured-data' ); ?></p>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Tools.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private function render_tools( array $settings ) {
		unset( $settings );
		?>
		<div class="schemadeck-grid schemadeck-grid--tools">
			<div class="schemadeck-panel"><h2><?php esc_html_e( 'Export', 'schemadeck-structured-data' ); ?></h2><p><?php esc_html_e( 'Download a JSON copy of the complete SchemaDeck configuration.', 'schemadeck-structured-data' ); ?></p><a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=schemadeck_export' ), 'schemadeck_export' ) ); ?>"><?php esc_html_e( 'Download export', 'schemadeck-structured-data' ); ?></a></div>
			<div class="schemadeck-panel"><h2><?php esc_html_e( 'Import', 'schemadeck-structured-data' ); ?></h2><p><?php esc_html_e( 'Import a SchemaDeck JSON export. Existing settings will be replaced after validation.', 'schemadeck-structured-data' ); ?></p><form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" enctype="multipart/form-data"><input type="hidden" name="action" value="schemadeck_import"><?php wp_nonce_field( 'schemadeck_import' ); ?><input type="file" name="schemadeck_import_file" accept="application/json,.json" required><?php submit_button( __( 'Import settings', 'schemadeck-structured-data' ), 'secondary', 'submit', false ); ?></form></div>
			<div class="schemadeck-panel"><h2><?php esc_html_e( 'Diagnostics', 'schemadeck-structured-data' ); ?></h2><p><?php esc_html_e( 'Download non-sensitive environment and compatibility information for support.', 'schemadeck-structured-data' ); ?></p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=schemadeck_diagnostics' ), 'schemadeck_diagnostics' ) ); ?>"><?php esc_html_e( 'Download diagnostics', 'schemadeck-structured-data' ); ?></a></div>
			<div class="schemadeck-panel schemadeck-panel--danger"><h2><?php esc_html_e( 'Reset settings', 'schemadeck-structured-data' ); ?></h2><p><?php esc_html_e( 'Replace all SchemaDeck settings with factory defaults. Post-level overrides are not deleted.', 'schemadeck-structured-data' ); ?></p><form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" data-schemadeck-reset><input type="hidden" name="action" value="schemadeck_reset"><?php wp_nonce_field( 'schemadeck_reset' ); ?><?php submit_button( __( 'Reset to defaults', 'schemadeck-structured-data' ), 'delete', 'submit', false ); ?></form></div>
		</div>
		<?php
	}

	/**
	 * Starts a Settings API form.
	 *
	 * @param string $title       Heading.
	 * @param string $description Description.
	 * @return void
	 */
	private function form_start( $title, $description ) {
		?>
		<div class="schemadeck-panel"><h2><?php echo esc_html( $title ); ?></h2><p><?php echo esc_html( $description ); ?></p>
		<form action="options.php" method="post"><?php settings_fields( 'schemadeck' ); ?>
		<?php
	}

	/**
	 * Ends a Settings API form.
	 *
	 * @return void
	 */
	private function form_end() {
		submit_button();
		echo '</form></div>';
	}

	/**
	 * Returns registry type names.
	 *
	 * @return array
	 */
	private function registry_types() {
		$registered = Admin::call_service( 'BeAlpha\\SchemaDeck\\Schema_Registry', 'all', array(), array() );
		$types      = array();
		foreach ( (array) $registered as $key => $definition ) {
			if ( is_string( $key ) ) {
				$types[] = $key;
			} elseif ( is_string( $definition ) ) {
				$types[] = $definition;
			} elseif ( is_array( $definition ) && ! empty( $definition['type'] ) ) {
				$types[] = $definition['type'];
			}
		}
		if ( ! $types ) {
			$types = (array) Settings::get( 'enabled_types', array() );
		}
		$types = array_values( array_unique( array_filter( array_map( array( Settings::class, 'sanitize_type' ), $types ) ) ) );
		natcasesort( $types );
		return array_values( $types );
	}

	/**
	 * Returns types suitable for the primary business entity.
	 *
	 * @return array
	 */
	private function business_types() {
		$supported = array(
			'Organization',
			'EducationalOrganization',
			'LocalBusiness',
			'Hotel',
			'Resort',
			'LodgingBusiness',
			'BedAndBreakfast',
			'Restaurant',
			'FoodEstablishment',
			'CafeOrCoffeeShop',
			'BarOrPub',
			'Store',
			'ProfessionalService',
			'MedicalBusiness',
			'Dentist',
			'LegalService',
			'RealEstateAgent',
			'AutomotiveBusiness',
			'SportsActivityLocation',
			'HealthAndBeautyBusiness',
			'DaySpa',
			'GolfCourse',
			'EventVenue',
			'TouristAttraction',
		);
		return array_values( array_intersect( $supported, $this->registry_types() ) );
	}

	/**
	 * Returns available post type labels.
	 *
	 * @return array
	 */
	private function available_post_types() {
		$available = Admin::call_service( 'BeAlpha\\SchemaDeck\\Post_Type_Mapper', 'available', array(), array() );
		$output    = array();
		foreach ( (array) $available as $key => $item ) {
			if ( is_string( $key ) ) {
				if ( is_string( $item ) ) {
					$label = $item;
				} elseif ( is_object( $item ) && isset( $item->label ) ) {
					$label = $item->label;
				} elseif ( is_array( $item ) && isset( $item['label'] ) ) {
					$label = $item['label'];
				} else {
					$label = $key;
				}
				$output[ sanitize_key( $key ) ] = $label;
			} elseif ( is_object( $item ) && ! empty( $item->name ) ) {
				$output[ sanitize_key( $item->name ) ] = $item->label ?? $item->name;
			} elseif ( is_string( $item ) ) {
				$object                          = get_post_type_object( $item );
				$output[ sanitize_key( $item ) ] = $object ? $object->labels->singular_name : $item;
			}
		}
		if ( ! $output ) {
			foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $post_type ) {
				$output[ $post_type->name ] = $post_type->labels->singular_name;
			}
			unset( $output['attachment'] );
		}
		return $output;
	}

	/**
	 * Normalizes validator output.
	 *
	 * @param mixed $result Validator result.
	 * @return array
	 */
	private function normalize_messages( $result ) {
		if ( is_wp_error( $result ) ) {
			return array_map(
				static function ( $message ) {
					return array(
						'level'   => 'error',
						'message' => $message,
					);
				},
				$result->get_error_messages()
			);
		}
		if ( is_array( $result ) && isset( $result['valid'] ) ) {
			$normalized = array();
			foreach ( (array) ( $result['errors'] ?? array() ) as $message ) {
				$normalized[] = array(
					'level'   => 'error',
					'message' => $message,
				);
			}
			foreach ( array_merge( (array) ( $result['warnings'] ?? array() ), (array) ( $result['recommendations'] ?? array() ), (array) ( $result['google'] ?? array() ) ) as $message ) {
				$normalized[] = array(
					'level'   => 'warning',
					'message' => $message,
				);
			}
			$result = $normalized;
		}
		$items = array();
		foreach ( (array) $result as $message ) {
			if ( is_string( $message ) ) {
				$items[] = array(
					'level'   => 'warning',
					'message' => $message,
				);
			} elseif ( is_array( $message ) ) {
				$items[] = array(
					'level'   => in_array( $message['level'] ?? '', array( 'error', 'warning', 'info' ), true ) ? $message['level'] : 'warning',
					'message' => (string) ( $message['message'] ?? $message['text'] ?? '' ),
				);
			}
		}
		return array_filter(
			$items,
			static function ( $item ) {
				return '' !== $item['message'];
			}
		);
	}

	/**
	 * Renders a status card.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param bool   $good  Positive state.
	 * @return void
	 */
	private function status_card( $label, $value, $good ) {
		echo '<div class="schemadeck-card"><span class="dashicons ' . esc_attr( $good ? 'dashicons-yes-alt' : 'dashicons-warning' ) . '"></span><div><h2>' . esc_html( $value ) . '</h2><p>' . esc_html( $label ) . '</p></div></div>';
	}

	/**
	 * Renders a checklist item.
	 *
	 * @param bool   $done  Whether complete.
	 * @param string $label Label.
	 * @param string $tab   Target tab.
	 * @return void
	 */
	private function check_item( $done, $label, $tab ) {
		$url = add_query_arg(
			array(
				'page' => Admin::PAGE_SLUG,
				'tab'  => $tab,
			),
			admin_url( 'admin.php' )
		);
		echo '<li><span class="dashicons ' . esc_attr( $done ? 'dashicons-yes-alt' : 'dashicons-marker' ) . '"></span><span>' . esc_html( $label ) . '</span><a href="' . esc_url( $url ) . '">' . esc_html( $done ? __( 'Review', 'schemadeck-structured-data' ) : __( 'Configure', 'schemadeck-structured-data' ) ) . '</a></li>';
	}

	/**
	 * Renders an empty state.
	 *
	 * @param string $title Heading.
	 * @param string $text  Description.
	 * @return void
	 */
	private function empty_state( $title, $text ) {
		echo '<div class="schemadeck-empty"><span class="dashicons dashicons-info-outline"></span><h3>' . esc_html( $title ) . '</h3><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * Turns compatibility status into safe text.
	 *
	 * @param mixed $status Status value.
	 * @return string
	 */
	private function status_text( $status ) {
		if ( is_bool( $status ) ) {
			return $status ? __( 'Detected and active', 'schemadeck-structured-data' ) : __( 'Not detected', 'schemadeck-structured-data' );
		}
		if ( is_string( $status ) && '' !== $status ) {
			return $status;
		}
		if ( is_array( $status ) ) {
			if ( isset( $status['active'] ) ) {
				return $status['active'] ? __( 'Detected and active', 'schemadeck-structured-data' ) : __( 'Not detected', 'schemadeck-structured-data' );
			}
			return (string) ( $status['message'] ?? $status['status'] ?? __( 'Status unavailable', 'schemadeck-structured-data' ) );
		}
		return __( 'Status unavailable', 'schemadeck-structured-data' );
	}
}
