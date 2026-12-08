<?php
/**
 * Stable entity identifiers and references.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck;

defined( 'ABSPATH' ) || exit;

final class Entity_Manager {
	/**
	 * Returns a canonical entity ID.
	 *
	 * @param string        $type    Schema type.
	 * @param string        $url     Canonical URL.
	 * @param \WP_Post|null $post    Post.
	 * @return string
	 */
	public function id( $type, $url = '', $post = null ) {
		$url       = $url ? $url : home_url( '/' );
		$url       = strtok( $url, '#' );
		$fragments = array(
			'Organization'   => 'organization',
			'WebSite'        => 'website',
			'WebPage'        => 'webpage',
			'BreadcrumbList' => 'breadcrumb',
			'Article'        => 'article',
			'BlogPosting'    => 'article',
			'NewsArticle'    => 'article',
			'Person'         => 'person',
			'Product'        => 'product',
			'ProductGroup'   => 'product-group',
			'Offer'          => 'offer',
			'Event'          => 'event',
			'EventVenue'     => 'venue',
			'HotelRoom'      => 'room',
			'Accommodation'  => 'accommodation',
			'Service'        => 'service',
		);
		$fragment  = $fragments[ $type ] ?? sanitize_title( $type );
		$id        = $url . '#' . $fragment;
		return esc_url_raw( apply_filters( 'schemadeck_entity_id', $id, $type, $url, $post ) );
	}

	/**
	 * Creates an @id reference.
	 *
	 * @param string $id ID.
	 * @return array
	 */
	public function reference( $id ) {
		return array( '@id' => esc_url_raw( $id ) );
	}

	/**
	 * Organization ID.
	 *
	 * @return string
	 */
	public function organization_id() {
		return $this->id( 'Organization', home_url( '/' ) );
	}

	/**
	 * Website ID.
	 *
	 * @return string
	 */
	public function website_id() {
		return $this->id( 'WebSite', home_url( '/' ) );
	}

	/**
	 * Removes duplicate IDs, merging non-conflicting fields.
	 *
	 * @param array $graph Graph nodes.
	 * @return array
	 */
	public function deduplicate( array $graph ) {
		$indexed = array();
		$without = array();
		foreach ( $graph as $node ) {
			if ( ! is_array( $node ) || empty( $node['@type'] ) ) {
				continue;
			}
			if ( empty( $node['@id'] ) ) {
				$without[] = $node;
				continue;
			}
			$id = $node['@id'];
			if ( isset( $indexed[ $id ] ) ) {
				$indexed[ $id ] = array_replace_recursive( $indexed[ $id ], $node );
			} else {
				$indexed[ $id ] = $node;
			}
		}
		return array_values( array_merge( $indexed, $without ) );
	}
}
