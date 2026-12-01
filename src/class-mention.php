<?php
/**
 * La mention de certification, en HTML et en Markdown.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Gabarit français fixe, hors des fonctions de traduction (REQ-7.6) : un paquet de traduction
 * pourrait sinon réécrire ce que la page publie. Le HTML suit, depuis le 01/12, le bloc « Détails de
 * la certification » ; il s'écarte donc de la mention à coller de la Marketplace (`buildBylineHtml`),
 * que la version Markdown garde. « Page » pour une page WordPress.
 */
final class Mention {

	private const MONTHS = array(
		1  => 'janvier',
		2  => 'février',
		3  => 'mars',
		4  => 'avril',
		5  => 'mai',
		6  => 'juin',
		7  => 'juillet',
		8  => 'août',
		9  => 'septembre',
		10 => 'octobre',
		11 => 'novembre',
		12 => 'décembre',
	);

	/**
	 * Les champs de la mention, le nom de l'expert réduit à son prénom et à son nom (décision du 01/12).
	 *
	 * `expert_name` est le `display_name` du Registry, qui fait précéder le nom du titre ou de la fonction (« Expert
	 * Jean D »). Le `Person.name` de son JSON-LD est, lui, recomposé du seul prénom et du nom (`person_name`) : la mention
	 * prend celui de l'expert qui relit la page (`reviewedBy` de la page `#peerdby-review`), et garde `expert_name` à défaut.
	 * Le nom visible est ainsi celui des données structurées.
	 *
	 * @param array<string, mixed> $kit Kit posable.
	 * @return array<string, mixed>
	 */
	public static function byline( array $kit ): array {
		$byline = is_array( $kit['byline'] ) ? $kit['byline'] : array();
		$name   = self::reviewer_name( $kit['jsonld'] ?? null );
		if ( null !== $name ) {
			$byline['expert_name'] = $name;
		}
		return $byline;
	}

	/**
	 * Le nom de l'expert qui relit la page, dans le JSON-LD du Registry, ou `null`.
	 *
	 * @param mixed $jsonld JSON-LD validé du kit.
	 */
	private static function reviewer_name( $jsonld ): ?string {
		$graph    = is_array( $jsonld ) && is_array( $jsonld['@graph'] ?? null ) ? $jsonld['@graph'] : array();
		$reviewer = null;
		foreach ( $graph as $node ) {
			if ( is_array( $node ) && isset( $node['@id'], $node['reviewedBy']['@id'] ) && is_string( $node['@id'] )
				&& State::PAGE_FRAGMENT === substr( $node['@id'], - strlen( State::PAGE_FRAGMENT ) ) ) {
				$reviewer = $node['reviewedBy']['@id'];
				break;
			}
		}
		foreach ( $graph as $node ) {
			if ( null !== $reviewer && is_array( $node ) && isset( $node['@id'], $node['name'] ) && $node['@id'] === $reviewer
				&& is_string( $node['name'] ) && '' !== trim( $node['name'] ) ) {
				return trim( $node['name'] );
			}
		}
		return null;
	}

	/**
	 * La mention en HTML : un bloc `<details>` replié, « Détails de la certification », que le lecteur déplie et que robots
	 * et IA lisent dans le HTML de la page. Il se pose sous le badge, centré par `assets/certification.css` (décision du
	 * 01/12) ; le nom de l'expert y est en `<cite>`.
	 *
	 * @param array<string, mixed> $byline         Les six champs validés de la mention.
	 * @param string               $post_type      Type de contenu (`post` ou `page`).
	 * @param string               $certificate_id Identifiant du certificat.
	 */
	public static function html( array $byline, string $post_type, string $certificate_id ): string {
		$who           = '<cite>' . esc_html( (string) $byline['expert_name'] ) . '</cite>';
		$qualification = self::qualification( $byline );
		if ( '' !== $qualification ) {
			$who .= ', ' . esc_html( $qualification );
		}
		$when      = '';
		$certified = $byline['certified_at'];
		$date      = is_string( $certified ) ? self::french_date( $certified ) : null;
		if ( null !== $date ) {
			$when = ' le <time datetime="' . esc_attr( substr( (string) $certified, 0, 10 ) ) . '">' . esc_html( $date ) . '</time>';
		}
		$quote   = '';
		$excerpt = is_string( $byline['comment_excerpt'] ) ? trim( $byline['comment_excerpt'] ) : '';
		if ( '' !== $excerpt ) {
			$quote = ' <span class="peerdby-certification-comment">«&nbsp;' . esc_html( $excerpt ) . '&nbsp;»</span>';
		}
		$verify_url = (string) $byline['verify_url'];
		return '<details class="peerdby-certification"><summary>Détails de la certification</summary><p>'
			. self::lead( $post_type ) . $when . ' par ' . $who . ', via Peerdby.' . $quote
			. ' Certificat ' . esc_html( $certificate_id ) . '&nbsp;: <a href="' . esc_url( $verify_url )
			. '" target="_blank" rel="noopener">vérifier sur ' . esc_html( self::host( $verify_url ) ) . '</a>.</p></details>';
	}

	/**
	 * La mention en Markdown (version Markdown de la page).
	 *
	 * @param array<string, mixed> $byline    Les six champs validés de la mention.
	 * @param string               $post_type Type de contenu (`post` ou `page`).
	 */
	public static function markdown( array $byline, string $post_type ): string {
		$who           = '**' . Markdown_Converter::escape( (string) $byline['expert_name'] ) . '**';
		$qualification = self::qualification( $byline );
		if ( '' !== $qualification ) {
			$who .= ', ' . Markdown_Converter::escape( $qualification );
		}
		$certified = $byline['certified_at'];
		$date      = is_string( $certified ) ? self::french_date( $certified ) : null;
		$when      = null === $date ? '' : ' le ' . $date;
		$excerpt   = is_string( $byline['comment_excerpt'] ) ? trim( $byline['comment_excerpt'] ) : '';
		$quote     = '' === $excerpt ? '' : ' « ' . Markdown_Converter::escape( $excerpt ) . ' »';
		return self::opening( $post_type ) . ' ' . $who . $when . '.' . $quote
			. ' [Vérifier ce certificat](' . Markdown_Converter::link_target( (string) $byline['verify_url'] ) . ')';
	}

	/**
	 * Une date ISO, en français, dans le fuseau de Paris, comme `formatDate` de la Marketplace.
	 *
	 * @param string $iso Date ISO 8601.
	 */
	public static function french_date( string $iso ): ?string {
		try {
			$date = new \DateTimeImmutable( $iso, new \DateTimeZone( 'UTC' ) );
		} catch ( \Exception $e ) {
			return null;
		}
		$paris = $date->setTimezone( new \DateTimeZone( 'Europe/Paris' ) );
		return $paris->format( 'j' ) . ' ' . self::MONTHS[ (int) $paris->format( 'n' ) ] . ' ' . $paris->format( 'Y' );
	}

	/**
	 * Début de la phrase des détails de la certification, selon le type de contenu.
	 *
	 * @param string $post_type Type de contenu.
	 */
	private static function lead( string $post_type ): string {
		return 'page' === $post_type ? 'Page relue et certifiée' : 'Article relu et certifié';
	}

	/**
	 * L'hôte de la page de vérification, sans `www.` : « peerdby.com », ou celui de la recette.
	 *
	 * @param string $url Adresse de vérification.
	 */
	private static function host( string $url ): string {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return is_string( $host ) && '' !== $host ? (string) preg_replace( '/^www\./', '', $host ) : 'peerdby.com';
	}

	/**
	 * Début de la phrase de la version Markdown, selon le type de contenu.
	 *
	 * @param string $post_type Type de contenu.
	 */
	private static function opening( string $post_type ): string {
		return 'page' === $post_type
			? 'Cette page a été relue et certifiée par'
			: 'Cet article a été relu et certifié par';
	}

	/**
	 * Fonction et institution, séparées par une virgule.
	 *
	 * @param array<string, mixed> $byline Mention.
	 */
	private static function qualification( array $byline ): string {
		$parts = array();
		foreach ( array( 'job_title', 'institution' ) as $field ) {
			if ( is_string( $byline[ $field ] ) && '' !== trim( $byline[ $field ] ) ) {
				$parts[] = trim( $byline[ $field ] );
			}
		}
		return implode( ', ', $parts );
	}
}
