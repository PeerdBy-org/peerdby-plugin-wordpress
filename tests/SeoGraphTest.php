<?php
/**
 * Liaison au graphe JSON-LD des extensions SEO (REQ-2.6, D-4).
 *
 * @package Peerdby
 */

use Peerdby\WordPress\Seo_Graph;
use Peerdby\WordPress\Settings;

/**
 * Les graphes sont ceux que passent les filtres de Yoast SEO, Rank Math et All in One SEO, réduits à ce qui compte ici.
 */
final class SeoGraphTest extends Peerdby_Test_Case {

	private const EXPERT = 'urn:peerdby:expert:EXP-2026-000000000001';

	private const VERIFY = 'https://www.peerdby.com/app/verify/' . Kit_Fixture::CERT;

	public function test_the_page_of_an_seo_plugin_gains_the_reviewer_and_the_certificate(): void {
		$page  = $this->certified_page();
		$graph = $this->yoast( $page );

		$linked = Seo_Graph::link( $graph );

		$this->assertSame( $graph[0], $linked[0], 'L\'article reste tel quel.' );
		$this->assertSame(
			$graph[1] + array(
				'reviewedBy' => array( '@id' => self::EXPERT ),
				'subjectOf'  => array( '@id' => self::VERIFY ),
			),
			$linked[1]
		);
	}

	public function test_no_existing_value_is_overwritten(): void {
		$page                  = $this->certified_page();
		$graph                 = $this->yoast( $page );
		$graph[1]['subjectOf'] = array( '@id' => 'https://example.org/about' );

		$linked = Seo_Graph::link( $graph );

		$this->assertSame(
			array( array( '@id' => 'https://example.org/about' ), array( '@id' => self::VERIFY ) ),
			$linked[1]['subjectOf']
		);
		foreach ( array( '@type', '@id', 'url', 'name', 'datePublished' ) as $key ) {
			$this->assertSame( $graph[1][ $key ], $linked[1][ $key ] );
		}
	}

	public function test_a_page_that_names_a_reviewer_is_left_as_it_is(): void {
		// Le contrôle du Registry y lirait deux relecteurs, ou un `subjectOf` sans le nôtre : une altération.
		$page                   = $this->certified_page();
		$graph                  = $this->yoast( $page );
		$graph[1]['reviewedBy'] = array(
			'@type' => 'Person',
			'name'  => 'Dr Autre',
		);

		$this->assertSame( $graph, Seo_Graph::link( $graph ) );
	}

	public function test_the_certificate_is_not_repeated(): void {
		$page                  = $this->certified_page();
		$graph                 = $this->yoast( $page );
		$graph[1]['subjectOf'] = array( array( '@id' => self::VERIFY ) );

		$this->assertSame( array( array( '@id' => self::VERIFY ) ), Seo_Graph::link( $graph )[1]['subjectOf'] );
	}

	public function test_rank_math_entities_keep_their_names(): void {
		$page  = $this->certified_page();
		$graph = array(
			'WebPage'     => array(
				'@type' => 'WebPage',
				'@id'   => $page . '#webpage',
				'url'   => $page,
			),
			'richSnippet' => array(
				'@type' => 'BlogPosting',
				'@id'   => $page . '#richSnippet',
			),
		);

		$linked = Seo_Graph::link( $graph );

		$this->assertSame( array( 'WebPage', 'richSnippet' ), array_keys( $linked ) );
		$this->assertSame( array( '@id' => self::EXPERT ), $linked['WebPage']['reviewedBy'] );
		$this->assertSame( $graph['richSnippet'], $linked['richSnippet'] );
	}

	public function test_another_address_or_type_is_not_linked(): void {
		$page  = $this->certified_page();
		$graph = array(
			array(
				'@type' => 'WebPage',
				'@id'   => 'https://example.org/canonique/',
				'url'   => 'https://example.org/canonique/',
			),
			array(
				'@type' => 'Article',
				'@id'   => $page . '#article',
				'url'   => $page,
			),
		);

		$this->assertSame( $graph, Seo_Graph::link( $graph ) );
	}

	public function test_a_subtype_of_web_page_is_linked(): void {
		$page                = $this->certified_page();
		$graph               = $this->yoast( $page );
		$graph[1]['@type']   = array( 'WebPage', 'FAQPage' );
		$graph[1]['@id']    .= '#faq';

		$this->assertArrayHasKey( 'reviewedBy', Seo_Graph::link( $graph )[1] );
	}

	public function test_nothing_is_linked_without_a_visible_piece(): void {
		update_option( Settings::OPTION, array( 'default_positions' => '0' ) );
		$page  = $this->certified_page();
		$graph = $this->yoast( $page );
		$this->assertSame( $graph, Seo_Graph::link( $graph ), 'Sans position par défaut ni bloc, rien ne se pose.' );

		$page  = $this->certified_page( '<!-- wp:peerdby/mention /--><p>Le texte certifié.</p>' );
		$graph = $this->yoast( $page );
		$this->assertArrayHasKey( 'reviewedBy', Seo_Graph::link( $graph )[1], 'Le bloc de la mention la pose.' );
	}

	public function test_nothing_is_linked_outside_the_certified_page(): void {
		$page = $this->certified_page();
		$this->go_to( home_url( '/' ) );
		$graph = $this->yoast( $page );

		$this->assertSame( $graph, Seo_Graph::link( $graph ) );
	}

	public function test_the_three_seo_plugins_are_hooked(): void {
		$this->assertSame( 20, has_filter( 'wpseo_schema_graph', array( Seo_Graph::class, 'link' ) ) );
		$this->assertSame( 100, has_filter( 'rank_math/json_ld', array( Seo_Graph::class, 'link' ) ) );
		$this->assertSame( 20, has_filter( 'aioseo_schema_output', array( Seo_Graph::class, 'link' ) ) );
	}

	/**
	 * Une page liée, lue au Registry avec son JSON-LD, et affichée par la requête principale.
	 *
	 * @param string $content Contenu.
	 * @return string Adresse de la page.
	 */
	private function certified_page( string $content = '<p>Le texte certifié.</p>' ): string {
		$post_id = Kit_Fixture::linked_post( 'post', $content );
		$page    = (string) get_permalink( $post_id );
		Kit_Fixture::read( $post_id, array( 'jsonld' => $this->jsonld( $page ) ) );
		$this->go_to( $page );
		return $page;
	}

	/**
	 * Le JSON-LD du Registry : la page `#peerdby-review`, l'expert, la certification.
	 *
	 * @param string $page Adresse de la page.
	 * @return array<string, mixed>
	 */
	private function jsonld( string $page ): array {
		return array(
			'@context' => 'https://schema.org',
			'@graph'   => array(
				array(
					'@type'      => 'WebPage',
					'@id'        => $page . '#peerdby-review',
					'url'        => $page,
					'reviewedBy' => array( '@id' => self::EXPERT ),
					'subjectOf'  => array( '@id' => self::VERIFY ),
				),
				array(
					'@type' => 'Person',
					'@id'   => self::EXPERT,
					'name'  => 'Dr Marie Dupont',
				),
				array(
					'@type'                       => 'Certification',
					'@id'                         => self::VERIFY,
					'url'                         => self::VERIFY,
					'certificationIdentification' => Kit_Fixture::CERT,
				),
			),
		);
	}

	/**
	 * Le graphe de Yoast SEO pour un article : l'article, puis la page à l'adresse nue.
	 *
	 * @param string $page Adresse de la page.
	 * @return array<int, array<string, mixed>>
	 */
	private function yoast( string $page ): array {
		return array(
			array(
				'@type'    => 'Article',
				'@id'      => $page . '#article',
				'headline' => 'Titre',
				'isPartOf' => array( '@id' => $page ),
			),
			array(
				'@type'         => 'WebPage',
				'@id'           => $page,
				'url'           => $page,
				'name'          => 'Titre',
				'datePublished' => '2026-12-01T08:00:00+00:00',
			),
		);
	}
}
