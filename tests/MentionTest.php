<?php
/**
 * Mention de certification (REQ-7.6, D-4).
 *
 * @package Peerdby
 */

use Peerdby\WordPress\Mention;

/**
 * Même phrase et mêmes balises que la mention de la Marketplace.
 */
final class MentionTest extends Peerdby_Test_Case {

	/**
	 * Une mention.
	 *
	 * @param array<string, mixed> $over Champs remplacés.
	 * @return array<string, mixed>
	 */
	private function byline( array $over = array() ): array {
		return array_replace( Kit_Fixture::kit()['byline'], $over );
	}

	public function test_article_certification_details(): void {
		$this->assertSame(
			'<details class="peerdby-certification"><summary>Détails de la certification</summary><p>Article relu et certifié le <time datetime="2026-11-26">26 novembre 2026</time> par <cite>Dr Marie Dupont</cite>, Cardiologue, Hôpital Saint-Louis, via Peerdby. <span class="peerdby-certification-comment">«&nbsp;Un texte juste.&nbsp;»</span> Certificat CERT-2026-abcdef123456&nbsp;: <a href="https://www.peerdby.com/app/verify/CERT-2026-abcdef123456" target="_blank" rel="noopener">vérifier sur peerdby.com</a>.</p></details>',
			Mention::html( $this->byline(), 'post', Kit_Fixture::CERT )
		);
	}

	public function test_the_expert_is_named_by_first_and_last_name_only(): void {
		// `expert_name` vaut le `display_name` du Registry, titre compris ; son JSON-LD donne le nom seul.
		$page   = 'https://example.org/article/';
		$kit    = Kit_Fixture::kit(
			array(
				'byline' => array( 'expert_name' => 'Expert Jean D' ),
				'jsonld' => array(
					'@context' => 'https://schema.org',
					'@graph'   => array(
						array(
							'@type'      => 'WebPage',
							'@id'        => $page . '#peerdby-review',
							'reviewedBy' => array( '@id' => 'urn:peerdby:expert:EXP-2026-000000000001' ),
						),
						array(
							'@type'    => 'Person',
							'@id'      => 'urn:peerdby:expert:EXP-2026-000000000001',
							'name'     => 'Jean D',
							'jobTitle' => 'Expert',
						),
					),
				),
			),
			$page
		);
		$byline = Mention::byline( $kit );

		$this->assertSame( 'Jean D', $byline['expert_name'] );
		$this->assertStringContainsString( ' par <cite>Jean D</cite>, ', Mention::html( $byline, 'post', Kit_Fixture::CERT ) );
		$this->assertStringContainsString( ' par **Jean D**, ', Mention::markdown( $byline, 'post' ) );
	}

	public function test_without_structured_data_the_name_of_the_byline_stays(): void {
		$this->assertSame( 'Dr Marie Dupont', Mention::byline( Kit_Fixture::kit( array( 'jsonld' => null ) ) )['expert_name'] );
	}

	public function test_page_sentence(): void {
		$this->assertStringStartsWith(
			'<details class="peerdby-certification"><summary>Détails de la certification</summary><p>Page relue et certifiée le ',
			Mention::html( $this->byline(), 'page', Kit_Fixture::CERT )
		);
	}

	public function test_another_peerdby_host_is_named(): void {
		$verify = 'https://recette.example.org/app/verify/' . Kit_Fixture::CERT;
		$html   = Mention::html( $this->byline( array( 'verify_url' => $verify ) ), 'post', Kit_Fixture::CERT );
		$this->assertStringContainsString( '>vérifier sur recette.example.org</a>', $html );
	}

	public function test_date_is_given_in_paris(): void {
		$html = Mention::html( $this->byline( array( 'certified_at' => '2026-11-30T23:30:00Z' ) ), 'post', Kit_Fixture::CERT );
		$this->assertStringContainsString( '<time datetime="2026-11-30">1 décembre 2026</time>', $html );
	}

	public function test_missing_parts_are_left_out(): void {
		$html = Mention::html(
			$this->byline(
				array(
					'job_title'       => null,
					'institution'     => null,
					'certified_at'    => null,
					'comment_excerpt' => null,
				)
			),
			'post',
			Kit_Fixture::CERT
		);
		$this->assertSame(
			'<details class="peerdby-certification"><summary>Détails de la certification</summary><p>Article relu et certifié par <cite>Dr Marie Dupont</cite>, via Peerdby. Certificat CERT-2026-abcdef123456&nbsp;: <a href="https://www.peerdby.com/app/verify/CERT-2026-abcdef123456" target="_blank" rel="noopener">vérifier sur peerdby.com</a>.</p></details>',
			$html
		);
	}

	public function test_values_are_escaped(): void {
		$html = Mention::html( $this->byline( array( 'expert_name' => '<script>alert(1)</script>' ) ), 'post', Kit_Fixture::CERT );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	public function test_markdown_sentence(): void {
		$this->assertSame(
			'Cet article a été relu et certifié par **Dr Marie Dupont**, Cardiologue, Hôpital Saint-Louis le 26 novembre 2026. « Un texte juste. » [Vérifier ce certificat](https://www.peerdby.com/app/verify/CERT-2026-abcdef123456)',
			Mention::markdown( $this->byline(), 'post' )
		);
	}

	public function test_markdown_values_cannot_inject_a_link(): void {
		$markdown = Mention::markdown( $this->byline( array( 'expert_name' => 'X](https://evil.example)' ) ), 'post' );
		$this->assertStringContainsString( '**X\](https://evil.example)**', $markdown );
	}
}
