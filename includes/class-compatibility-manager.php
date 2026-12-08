<?php
/**
 * Duplicate schema compatibility.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck;

defined( 'ABSPATH' ) || exit;

final class Compatibility_Manager {
	/** @var array Types commonly owned by SEO plugins. */
	private $seo_types = array( 'Organization', 'WebSite', 'WebPage', 'Article', 'BlogPosting', 'NewsArticle', 'BreadcrumbList' );

	/**
	 * Returns detected generator statuses.
	 *
	 * @return array
	 */
	public function statuses() {
		$statuses            = array(
			'yoast'       => array(
				'label'  => 'Yoast SEO',
				'active' => defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Options' ),
				'mode'   => Settings::get( 'compatibility.yoast', 'auto' ),
			),
			'rank_math'   => array(
				'label'  => 'Rank Math',
				'active' => defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ),
				'mode'   => Settings::get( 'compatibility.rank_math', 'auto' ),
			),
			'woocommerce' => array(
				'label'  => 'WooCommerce',
				'active' => class_exists( 'WooCommerce' ),
				'mode'   => Settings::get( 'compatibility.woocommerce', 'auto' ),
			),
		);
		$integration_classes = array(
			'acf'             => array( 'Advanced Custom Fields', 'BeAlpha\\SchemaDeck\\Integrations\\ACF' ),
			'meta_box'        => array( 'Meta Box', 'BeAlpha\\SchemaDeck\\Integrations\\Meta_Box' ),
			'events_calendar' => array( 'The Events Calendar', 'BeAlpha\\SchemaDeck\\Integrations\\Events_Calendar' ),
		);
		foreach ( $integration_classes as $key => $definition ) {
			$class            = $definition[1];
			$status           = class_exists( $class ) && is_callable( array( $class, 'get_status' ) ) ? $class::get_status() : array( 'active' => false );
			$statuses[ $key ] = array_merge(
				array(
					'label'  => $definition[0],
					'active' => false,
					'mode'   => Settings::get( 'compatibility.' . $key, 'auto' ),
				),
				is_array( $status ) ? $status : array()
			);
			if ( empty( $statuses[ $key ]['mode'] ) ) {
				$statuses[ $key ]['mode'] = Settings::get( 'compatibility.' . $key, 'auto' );
			}
		}
		return apply_filters( 'schemadeck_compatibility_statuses', $statuses );
	}

	/**
	 * Determines whether SchemaDeck owns a type.
	 *
	 * @param string        $type Type.
	 * @param \WP_Post|null $post Post.
	 * @return bool
	 */
	public function should_output( $type, $post = null ) {
		$allowed = true;
		foreach ( $this->statuses() as $key => $status ) {
			if ( ! $status['active'] ) {
				continue;
			}
			$mode = $status['mode'];
			if ( 'external' === $mode ) {
				$allowed = false;
				break;
			}
			if ( 'auto' === $mode && in_array( $type, $this->seo_types, true ) && in_array( $key, array( 'yoast', 'rank_math' ), true ) ) {
				$allowed = false;
				break;
			}
			if ( 'auto' === $mode && 'woocommerce' === $key && in_array( $type, array( 'Product', 'ProductGroup', 'Offer', 'AggregateOffer' ), true ) && $post && 'product' === $post->post_type ) {
				$allowed = false;
				break;
			}
			if ( 'auto' === $mode && 'events_calendar' === $key && 'Event' === $type && $post && 'tribe_events' === $post->post_type ) {
				$allowed = false;
				break;
			}
		}
		if ( $allowed && $post instanceof \WP_Post ) {
			$owner = apply_filters( 'schemadeck_external_schema_owner', false, $type, $post->ID );
			if ( $owner ) {
				$allowed = false;
			}
		}
		return (bool) apply_filters( 'schemadeck_should_output_schema', $allowed, $type, $post, $this->statuses() );
	}

	/**
	 * Registers safe documented integration filters.
	 *
	 * @return void
	 */
	public function register() {
		// When SchemaDeck is explicitly selected, suppress overlapping Yoast pieces through its public graph filter.
		add_filter( 'wpseo_schema_graph_pieces', array( $this, 'filter_yoast_pieces' ), 20, 2 );
	}

	/**
	 * Filters Yoast graph pieces only under explicit SchemaDeck ownership.
	 *
	 * @param array $pieces  Graph pieces.
	 * @param mixed $context Yoast context.
	 * @return array
	 */
	public function filter_yoast_pieces( $pieces, $context ) {
		unset( $context );
		if ( 'schemadeck' !== Settings::get( 'compatibility.yoast', 'auto' ) || ! is_array( $pieces ) ) {
			return $pieces;
		}
		return array_values(
			array_filter(
				$pieces,
				static function ( $piece ) {
					$class = is_object( $piece ) ? get_class( $piece ) : '';
					return ! preg_match( '/(Organization|WebSite|WebPage|Article|Breadcrumb)/i', $class );
				}
			)
		);
	}
}
