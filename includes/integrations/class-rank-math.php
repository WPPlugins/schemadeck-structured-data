<?php
/**
 * Rank Math SEO integration.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Reports Rank Math's schema ownership without capturing rendered output.
 */
final class Rank_Math {
	/**
	 * Whether hooks have been registered.
	 *
	 * @var bool
	 */
	private static $hooks_registered = false;

	/**
	 * Whether Rank Math is available.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return defined( 'RANK_MATH_VERSION' ) || function_exists( 'rank_math' ) || class_exists( 'RankMath' );
	}

	/**
	 * Returns integration status and compatibility mode.
	 *
	 * @return array
	 */
	public static function get_status() {
		return array(
			'active'  => self::is_active(),
			'version' => defined( 'RANK_MATH_VERSION' ) ? sanitize_text_field( (string) RANK_MATH_VERSION ) : '',
			'mode'    => self::get_compatibility_mode(),
		);
	}

	/**
	 * Registers SchemaDeck's ownership hook.
	 *
	 * This intentionally does not buffer or rewrite Rank Math's JSON-LD.
	 * Consumers can use Rank Math's documented `rank_math/json_ld` filter
	 * separately when graph mutation is explicitly required.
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
			$mode = \BeAlpha\SchemaDeck\Settings::get( 'compatibility.rank_math', 'auto' );
		} else {
			$settings = get_option( 'schemadeck_settings', array() );
			if ( isset( $settings['compatibility']['rank_math'] ) ) {
				$mode = $settings['compatibility']['rank_math'];
			}
		}

		$mode = sanitize_key( $mode );
		return in_array( $mode, array( 'auto', 'schemadeck', 'external', 'both' ), true ) ? $mode : 'auto';
	}

	/**
	 * Determines whether Rank Math should own a Schema.org type.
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

		$type = sanitize_text_field( (string) $type );
		$owns = in_array(
			$type,
			array(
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
				'Product',
				'Offer',
				'AggregateOffer',
				'Event',
				'LocalBusiness',
				'FAQPage',
				'HowTo',
				'Recipe',
				'VideoObject',
			),
			true
		);

		/**
		 * Filters whether Rank Math owns a schema type.
		 *
		 * @param bool   $owns    Ownership decision.
		 * @param string $type    Schema.org type.
		 * @param int    $post_id Post ID.
		 * @param string $mode    Compatibility mode.
		 */
		return (bool) apply_filters( 'schemadeck_rank_math_owns_type', $owns, $type, absint( $post_id ), $mode );
	}

	/**
	 * Supplies Rank Math as an external schema owner when appropriate.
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
		return 'rank-math';
	}

	/**
	 * Returns sanitized schema configuration stored for a post.
	 *
	 * Rank Math stores schema entities in `rank_math_schema_*` post meta.
	 * This method reads configuration only; it does not execute or capture the
	 * plugin's rendered JSON-LD.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function get_data( $post_id = 0 ) {
		$post_id = absint( $post_id );
		$post_id = $post_id ? $post_id : absint( get_the_ID() );
		if ( ! self::is_active() || ! $post_id ) {
			return array();
		}

		$all_meta = get_post_meta( $post_id );
		$data     = array();
		foreach ( $all_meta as $key => $values ) {
			if ( 0 !== strpos( $key, 'rank_math_schema_' ) ) {
				continue;
			}

			$name  = sanitize_key( substr( $key, strlen( 'rank_math_schema_' ) ) );
			$value = isset( $values[0] ) ? maybe_unserialize( $values[0] ) : null;
			if ( '' !== $name ) {
				$data[ $name ] = self::sanitize_value( $value );
			}
		}

		return $data;
	}

	/**
	 * Recursively sanitizes Rank Math configuration.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function sanitize_value( $value ) {
		if ( is_array( $value ) ) {
			$clean = array();
			foreach ( $value as $key => $item ) {
				$clean[ is_int( $key ) ? $key : sanitize_key( $key ) ] = self::sanitize_value( $item );
			}
			return $clean;
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
			return $value;
		}

		$value = (string) $value;
		return filter_var( $value, FILTER_VALIDATE_URL ) ? esc_url_raw( $value ) : sanitize_text_field( $value );
	}
}
