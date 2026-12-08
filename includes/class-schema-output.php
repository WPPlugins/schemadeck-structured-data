<?php
/**
 * Frontend JSON-LD output.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck;

defined( 'ABSPATH' ) || exit;

final class Schema_Output {
	/** @var Schema_Manager */
	private $manager;
	/** @var bool */
	private $rendered = false;

	/**
	 * Constructor.
	 *
	 * @param Schema_Manager $manager Manager.
	 */
	public function __construct( Schema_Manager $manager ) {
		$this->manager = $manager;
	}

	/**
	 * Registers output.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_head', array( $this, 'render' ), 20 );
	}

	/**
	 * Outputs one graph document.
	 *
	 * @return void
	 */
	public function render() {
		if ( $this->rendered || is_admin() || is_feed() || is_robots() ) {
			return;
		}
		$document = $this->manager->document();
		$document = apply_filters( 'schemadeck_schema_output', $document, $this->manager );
		if ( ! is_array( $document ) || empty( $document['@graph'] ) ) {
			return;
		}
		$json = wp_json_encode( $document, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP );
		if ( false === $json ) {
			return;
		}
		$this->rendered = true;
		echo '<script type="application/ld+json" class="schemadeck-json-ld">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with hex flags creates inert JSON.
	}

	/**
	 * Gets JSON for previews.
	 *
	 * @param \WP_Post|null $post Post.
	 * @return string
	 */
	public function json( $post = null ) {
		return wp_json_encode( $this->manager->document( $post ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
	}
}
