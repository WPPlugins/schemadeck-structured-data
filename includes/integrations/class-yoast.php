<?php
/**
 * Yoast SEO integration.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Reports Yoast's schema ownership without altering or buffering its output.
 */
final class Yoast {
	/**
	 * Whether hooks have been registered.
	 *
	 * @var bool
	 */
	private static $hooks_registered = false;

	/**
	 * Whether Yoast SEO is available.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return defined( 'WPSEO_VERSION' ) || function_exists( 'YoastSEO' ) || class_exists( 'WPSEO_Options' );
	}

	/**
	 * Whether the Yoast WooCommerce SEO add-on is available.
	 *
	 * @return bool
	 */
	public static function has_woocommerce_schema() {
		return defined( 'WPSEO_WOO_VERSION' )
			|| class_exists( 'WPSEO_WooCommerce' )
			|| class_exists( 'Yoast\WP\Woocommerce\Loader' );
	}

	/**
	 * Returns integration status and compatibility mode.
	 *
	 * @return array
	 */
	public static function get_status() {
		return array(
			'active'      => self::is_active(),
			'version'     => defined( 'WPSEO_VERSION' ) ? sanitize_text_field( (string) WPSEO_VERSION ) : '',
			'mode'        => self::get_compatibility_mode(),
			'woocommerce' => self::has_woocommerce_schema(),
		);
	}

	/**
	 * Registers SchemaDeck's ownership hook.
	 *
	 * `schemadeck_external_schema_owner` is passed an existing owner, a
	 * Schema.org type, and an optional post ID.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		if ( self::$hooks_registered ) {
			return;
		}

		add_filter( 'schemadeck_external_schema_owner', array( __CLASS__, 'filter_external_owner' ), 10, 3 );
		self::$hooks_registered = true;
	}

	/**
	 * Gets the configured compatibility mode.
	 *
	 * @return string
	 */
	public static function get_compatibility_mode() {
		$mode = 'auto';
		if ( class_exists( '\BeAlpha\SchemaDeck\Settings' ) ) {
			$mode = \BeAlpha\SchemaDeck\Settings::get( 'compatibility.yoast', 'auto' );
		} else {
			$settings = get_option( 'schemadeck_settings', array() );
			if ( isset( $settings['compatibility']['yoast'] ) ) {
				$mode = $settings['compatibility']['yoast'];
			}
		}

		$mode = sanitize_key( $mode );
		return in_array( $mode, array( 'auto', 'schemadeck', 'external', 'both' ), true ) ? $mode : 'auto';
	}

	/**
	 * Determines whether Yoast should own a Schema.org type.
	 *
	 * @param string $type    Schema.org type.
	 * @param int    $post_id Optional post ID.
	 * @return bool
	 */
	public static function owns_type( $type, $post_id = 0 ) {
		if ( ! self::is_active() ) {
			return false;
		}

		$mode = self::get_compatibility_mode();
		if ( 'schemadeck' === $mode || 'both' === $mode ) {
			return false;
		}

		$type  = sanitize_text_field( (string) $type );
		$types = array(
			'Organization',
			'Person',
			'WebSite',
			'WebPage',
			'CollectionPage',
			'SearchResultsPage',
			'ProfilePage',
			'AboutPage',
			'ContactPage',
			'BreadcrumbList',
			'Article',
			'NewsArticle',
			'BlogPosting',
		);

		if ( self::has_woocommerce_schema() ) {
			$types[] = 'Product';
			$types[] = 'Offer';
			$types[] = 'AggregateOffer';
		}

		$owns = in_array( $type, $types, true );

		/**
		 * Filters whether Yoast owns a schema type.
		 *
		 * @param bool   $owns    Ownership decision.
		 * @param string $type    Schema.org type.
		 * @param int    $post_id Post ID.
		 * @param string $mode    Compatibility mode.
		 */
		return (bool) apply_filters( 'schemadeck_yoast_owns_type', $owns, $type, absint( $post_id ), $mode );
	}

	/**
	 * Supplies Yoast as an external schema owner when appropriate.
	 *
	 * @param string|false $owner   Existing owner.
	 * @param string       $type    Schema.org type.
	 * @param int          $post_id Optional post ID.
	 * @return string|false
	 */
	public static function filter_external_owner( $owner, $type, $post_id = 0 ) {
		if ( $owner || ! self::owns_type( $type, $post_id ) ) {
			return $owner;
		}
		return 'yoast';
	}

	/**
	 * Returns safe presentation data from Yoast's public surface when present.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function get_data( $post_id = 0 ) {
		$post_id = absint( $post_id );
		$post_id = $post_id ? $post_id : absint( get_the_ID() );
		if ( ! self::is_active() || ! $post_id || ! function_exists( 'YoastSEO' ) ) {
			return array();
		}

		try {
			$yoast = YoastSEO();
			if ( ! isset( $yoast->meta ) || ! method_exists( $yoast->meta, 'for_post' ) ) {
				return array();
			}
			$presentation = $yoast->meta->for_post( $post_id );
			if ( ! is_object( $presentation ) ) {
				return array();
			}

			$data       = array();
			$properties = array(
				'title',
				'description',
				'canonical',
				'og_title',
				'og_description',
				'og_url',
				'og_type',
			);
			foreach ( $properties as $property ) {
				if ( ! isset( $presentation->{$property} ) || ! is_scalar( $presentation->{$property} ) ) {
					continue;
				}
				$value             = (string) $presentation->{$property};
				$data[ $property ] = false !== strpos( $property, 'url' ) || 'canonical' === $property
					? esc_url_raw( $value )
					: sanitize_text_field( $value );
			}
			return $data;
		} catch ( \Throwable $exception ) {
			return array();
		}
	}
}
