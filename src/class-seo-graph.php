<?php
/**
 * Liaison au graphe JSON-LD des extensions SEO.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Relie la page du graphe d'une extension SEO à la certification, sans rien y écraser (REQ-2.6, D-4).
 *
 * Le bloc JSON-LD de Peerdby reste autonome, tel que le Registry le livre et le contrôle (D-33 de sa spec
 * `certification-trust-kit`). Sur la page de l'extension (`WebPage` ou un sous-type, à l'adresse de la page), le plugin ajoute
 * deux références vers ce bloc, toujours ensemble : `reviewedBy` (l'expert) et `subjectOf` (la certification). Le contrôle du
 * Registry lit le relecteur de toute page qui déclare le certificat en `subjectOf` : un `subjectOf` sans notre `reviewedBy`, ou
 * à côté d'un autre relecteur, y passerait pour une altération. Une page qui déclare déjà un relecteur reste donc telle quelle.
 */
final class Seo_Graph {

	/**
	 * `reviewedBy` vaut pour `WebPage` et ses sous-types (schema.org).
	 */
	private const PAGE_TYPES = array(
		'WebPage',
		'AboutPage',
		'CheckoutPage',
		'CollectionPage',
		'ContactPage',
		'FAQPage',
		'ItemPage',
		'MedicalWebPage',
		'ProfilePage',
		'QAPage',
		'RealEstateListing',
		'SearchResultsPage',
	);

	/**
	 * Interfaces vérifiées dans le code des extensions le 01/12/2026 : Yoast SEO 28.9, Rank Math 1.0.283, All in One SEO 5.0.6.1.
	 * Rank Math relie ses propres entités à la priorité 99 : la liaison passe après.
	 */
	public static function register(): void {
		add_filter( 'wpseo_schema_graph', array( self::class, 'link' ), 20 );
		add_filter( 'rank_math/json_ld', array( self::class, 'link' ), 100 );
		add_filter( 'aioseo_schema_output', array( self::class, 'link' ), 20 );
	}

	/**
	 * Relie la page du graphe à la certification.
	 *
	 * @param mixed $graph Nœuds du graphe : liste (Yoast SEO, All in One SEO) ou entités nommées (Rank Math).
	 * @return mixed
	 */
	public static function link( $graph ) {
		if ( ! is_array( $graph ) ) {
			return $graph;
		}
		$links = self::links();
		if ( null === $links ) {
			return $graph;
		}
		foreach ( $graph as $key => $node ) {
			if ( is_array( $node ) && self::is_page( $node, $links['url'] ) && ! array_key_exists( 'reviewedBy', $node ) ) {
				$node['reviewedBy'] = $links['reviewedBy'];
				$node['subjectOf']  = self::append( $node['subjectOf'] ?? null, $links['subjectOf'] );
				$graph[ $key ]      = $node;
			}
		}
		return $graph;
	}

	/**
	 * Les références à poser, reprises de la page du JSON-LD du Registry ; `null` sans page certifiée affichée, ou sans
	 * pièce visible attendue (REQ-2.3).
	 *
	 * @return array{url: string, reviewedBy: array<string, string>, subjectOf: array<string, string>}|null
	 */
	private static function links(): ?array {
		$post_id = Render::target();
		if ( null === $post_id || ! Render::expects_pieces( $post_id ) ) {
			return null;
		}
		$kit = State::renderable( $post_id );
		$url = State::page_url( $post_id );
		if ( null === $kit || null === $url || ! is_array( $kit['jsonld'] ) || ! is_array( $kit['jsonld']['@graph'] ?? null ) ) {
			return null;
		}
		foreach ( $kit['jsonld']['@graph'] as $node ) {
			if ( ! is_array( $node ) || ! isset( $node['@id'] ) || $node['@id'] !== $url . State::PAGE_FRAGMENT ) {
				continue;
			}
			$reviewer    = self::reference( $node['reviewedBy'] ?? null );
			$certificate = self::reference( $node['subjectOf'] ?? null );
			if ( null === $reviewer || null === $certificate ) {
				return null;
			}
			return array(
				'url'        => $url,
				'reviewedBy' => $reviewer,
				'subjectOf'  => $certificate,
			);
		}
		return null;
	}

	/**
	 * Une référence `{"@id": …}`, ou `null` si la valeur n'en est pas une.
	 *
	 * @param mixed $value Valeur du JSON-LD du Registry.
	 * @return array<string, string>|null
	 */
	private static function reference( $value ): ?array {
		if ( ! is_array( $value ) || ! isset( $value['@id'] ) || ! is_string( $value['@id'] ) || '' === $value['@id'] ) {
			return null;
		}
		return array( '@id' => $value['@id'] );
	}

	/**
	 * La page de l'extension : un type de page de schema.org, à l'adresse de la page.
	 *
	 * @param array<mixed> $node Nœud.
	 * @param string       $url  Adresse de la page.
	 */
	private static function is_page( array $node, string $url ): bool {
		$types = is_array( $node['@type'] ?? null ) ? $node['@type'] : array( $node['@type'] ?? null );
		$types = array_filter( $types, 'is_string' );
		return array() !== array_intersect( self::PAGE_TYPES, $types ) && isset( $node['url'] ) && $node['url'] === $url;
	}

	/**
	 * Ajoute une référence à une valeur existante, sans rien en retirer ni la répéter.
	 *
	 * @param mixed                 $existing  Valeur existante.
	 * @param array<string, string> $reference Référence.
	 * @return mixed
	 */
	private static function append( $existing, array $reference ) {
		if ( null === $existing ) {
			return $reference;
		}
		$values = is_array( $existing ) && self::is_list( $existing ) ? $existing : array( $existing );
		foreach ( $values as $value ) {
			if ( is_array( $value ) && isset( $value['@id'] ) && $value['@id'] === $reference['@id'] ) {
				return $existing;
			}
		}
		$values[] = $reference;
		return $values;
	}

	/**
	 * Une liste JSON (clés 0, 1, …), et non un objet.
	 *
	 * @param array<mixed> $values Tableau.
	 */
	private static function is_list( array $values ): bool {
		return array() === $values || array_keys( $values ) === range( 0, count( $values ) - 1 );
	}
}
