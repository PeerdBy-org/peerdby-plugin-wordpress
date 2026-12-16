<?php
/**
 * Pièces posées sur la page (D-4, D-5, REQ-2, REQ-3).
 *
 * @package Peerdby
 */

use Peerdby\WordPress\Meta;
use Peerdby\WordPress\Render;
use Peerdby\WordPress\Settings;

/**
 * Mention, badge, JSON-LD, en-têtes, positions, blocs et codes courts.
 */
final class RenderTest extends Peerdby_Test_Case {

	/**
	 * Le contenu de la page, rendu dans la boucle principale.
	 *
	 * @param int $post_id Page.
	 */
	private function render( int $post_id ): string {
		Render::reset();
		wp_dequeue_script( Render::BADGE_HANDLE ); // `$wp_scripts` survit d'un test à l'autre.
		$this->go_to( (string) get_permalink( $post_id ) );
		$html = '';
		while ( have_posts() ) {
			the_post();
			$html = (string) apply_filters( 'the_content', get_the_content() );
		}
		return $html;
	}

	/**
	 * Le JSON-LD imprimé en pied de page.
	 */
	private function footer(): string {
		ob_start();
		Render::print_jsonld();
		return (string) ob_get_clean();
	}

	public function test_default_positions(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		$html = $this->render( $post_id );

		// Le texte, puis le badge et ses détails, dans un même conteneur : badge.js insère le badge devant l'ancrage, les
		// détails le suivent (décision du 01/12).
		$this->assertStringStartsWith( '<p>Le texte certifié.</p>', trim( $html ) );
		$this->assertMatchesRegularExpression( '#<div class="peerdby-badge"><div data-peerdby-badge data-cert="CERT-2026-abcdef123456" data-variant="card"><noscript>.*</noscript></div><details class="peerdby-certification"><summary>Détails de la certification</summary><p>Article relu et certifié .*</p></details></div>$#s', trim( $html ) );
		$this->assertTrue( wp_script_is( Render::BADGE_HANDLE, 'enqueued' ) );
		$this->assertStringContainsString( '/assets/badge.js', (string) wp_scripts()->registered[ Render::BADGE_HANDLE ]->src );
	}

	public function test_badge_script_receives_the_peerdby_origin(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		$this->render( $post_id );
		$tag = Render::filter_badge_tag( '<script src="https://example.org/wp-content/plugins/peerdby/assets/badge.js" defer></script>', Render::BADGE_HANDLE );
		$this->assertStringContainsString( 'data-verify="https://www.peerdby.com/app/verify/CERT-2026-abcdef123456"', (string) $tag );
	}

	public function test_badge_script_keeps_a_dollar_sign_in_the_verify_url(): void {
		$post_id = Kit_Fixture::linked_post();
		$verify  = 'https://www.peerdby.com/app/verify/$0$1/' . Kit_Fixture::CERT;
		Kit_Fixture::read(
			$post_id,
			array(
				'verify_url' => $verify,
				'byline'     => array( 'verify_url' => $verify ),
			)
		);
		$this->render( $post_id );
		$tag = Render::filter_badge_tag( '<script src="https://example.org/wp-content/plugins/peerdby/assets/badge.js" defer></script>', Render::BADGE_HANDLE );
		// Dans un remplacement de `preg_replace`, `$0` et `$1` désignent des captures : l'adresse doit passer telle quelle.
		$this->assertStringContainsString( 'data-verify="' . $verify . '"', (string) $tag );
	}

	public function test_the_certification_details_get_their_style(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		wp_dequeue_style( Render::STYLE_HANDLE ); // `$wp_styles` survit d'un test à l'autre.
		$this->go_to( (string) get_permalink( $post_id ) );
		do_action( 'wp_enqueue_scripts' );

		$this->assertTrue( wp_style_is( Render::STYLE_HANDLE, 'enqueued' ) );
		$this->assertStringContainsString( '/assets/certification.css', (string) wp_styles()->registered[ Render::STYLE_HANDLE ]->src );
		$block = WP_Block_Type_Registry::get_instance()->get_registered( 'peerdby/mention' );
		$this->assertNotNull( $block );
		$this->assertContains( Render::STYLE_HANDLE, $block->style_handles, 'Le canevas de l\'éditeur la reçoit aussi.' );
	}

	public function test_a_page_without_certificate_gets_no_style(): void {
		wp_dequeue_style( Render::STYLE_HANDLE );
		$this->go_to( home_url( '/' ) );
		do_action( 'wp_enqueue_scripts' );

		$this->assertFalse( wp_style_is( Render::STYLE_HANDLE, 'enqueued' ) );
	}

	public function test_a_placed_block_is_not_repeated(): void {
		$post_id = Kit_Fixture::linked_post( 'post', "<!-- wp:paragraph --><p>Le texte certifié.</p><!-- /wp:paragraph -->\n<!-- wp:peerdby/mention /-->" );
		Kit_Fixture::read( $post_id );
		$html = $this->render( $post_id );

		$this->assertSame( 1, substr_count( $html, 'class="peerdby-certification"' ) );
		$this->assertSame( 1, substr_count( $html, 'data-peerdby-badge' ) );
		$this->assertGreaterThan( strpos( $html, 'Le texte certifié.' ), strpos( $html, 'peerdby-certification' ) );
	}

	public function test_the_details_follow_the_badge_wherever_it_is(): void {
		// L'ancien bloc de la mention, en tête, s'efface devant le bloc du badge, placé au milieu.
		$post_id = Kit_Fixture::linked_post(
			'post',
			"<!-- wp:peerdby/mention /-->\n<!-- wp:paragraph --><p>Avant.</p><!-- /wp:paragraph -->\n<!-- wp:peerdby/badge /-->\n<!-- wp:paragraph --><p>Après.</p><!-- /wp:paragraph -->"
		);
		Kit_Fixture::read( $post_id );
		$html = $this->render( $post_id );

		$this->assertSame( 1, substr_count( $html, '<div class="peerdby-badge">' ) );
		$this->assertSame( 1, substr_count( $html, 'class="peerdby-certification"' ) );
		$this->assertMatchesRegularExpression( '#<p[^>]*>Avant.</p>\s*<div class="peerdby-badge"><div data-peerdby-badge [^>]*><noscript>.*?</noscript></div><details class="peerdby-certification">.*?</details></div>\s*<p[^>]*>Après.</p>#s', $html );
	}

	public function test_a_shortcode_places_the_badge(): void {
		$post_id = Kit_Fixture::linked_post( 'post', "[peerdby_badge]\n<p>Le texte certifié.</p>" );
		Kit_Fixture::read( $post_id );
		$html = $this->render( $post_id );

		$this->assertSame( 1, substr_count( $html, 'data-peerdby-badge' ) );
		$this->assertLessThan( strpos( $html, 'Le texte certifié.' ), strpos( $html, 'data-peerdby-badge' ) );
		// Les détails suivent le badge, où qu'il soit placé.
		$this->assertSame( 1, substr_count( $html, 'class="peerdby-certification"' ) );
		$this->assertGreaterThan( strpos( $html, 'data-peerdby-badge' ), strpos( $html, 'peerdby-certification' ) );
		$this->assertLessThan( strpos( $html, 'Le texte certifié.' ), strpos( $html, 'peerdby-certification' ) );
	}

	public function test_default_positions_can_be_turned_off(): void {
		update_option( Settings::OPTION, array( 'default_positions' => '0' ) );
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		$html = $this->render( $post_id );

		$this->assertStringNotContainsString( 'peerdby', $html );
		$this->assertSame( '', $this->footer(), 'pas de JSON-LD sans partie visible' );
	}

	public function test_no_badge_form(): void {
		$post_id = Kit_Fixture::linked_post();
		update_post_meta( $post_id, Meta::BADGE, 'none' );
		Kit_Fixture::read( $post_id );
		$html = $this->render( $post_id );

		$this->assertStringNotContainsString( 'data-peerdby-badge', $html );
		$this->assertFalse( wp_script_is( Render::BADGE_HANDLE, 'enqueued' ) );
		// Sans badge, les détails seuls, dans le même conteneur.
		$this->assertMatchesRegularExpression( '#<div class="peerdby-badge"><details class="peerdby-certification">.*</details></div>$#s', trim( $html ) );
	}

	public function test_pending_certificate_has_no_badge(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read(
			$post_id,
			array(
				'status'       => 'pending_url',
				'address'      => 'none',
				'attached_url' => null,
			)
		);
		$html = $this->render( $post_id );

		$this->assertStringContainsString( 'peerdby-certification', $html );
		$this->assertStringNotContainsString( 'data-peerdby-badge', $html );
	}

	public function test_jsonld_is_reencoded_and_printed_once(): void {
		$post_id = Kit_Fixture::linked_post();
		$page    = (string) get_permalink( $post_id );
		Kit_Fixture::read(
			$post_id,
			array(
				'jsonld' => array(
					'@context' => 'https://schema.org',
					'@graph'   => array(
						array(
							'@id'  => $page . '#peerdby-review',
							'name' => '</script><script>alert(1)</script>',
						),
					),
				),
			)
		);
		$this->render( $post_id );
		$footer = $this->footer();

		$this->assertStringContainsString( '<script type="application/ld+json">', $footer );
		$this->assertStringContainsString( '#peerdby-review', $footer );
		$this->assertSame( 1, substr_count( $footer, '</script>' ), 'la valeur hostile reste inerte' );
		$this->assertSame( '', $this->footer(), 'une seule fois par page' );
	}

	public function test_nothing_in_excerpts(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		$this->go_to( (string) get_permalink( $post_id ) );
		$this->assertStringNotContainsString( 'certifié par', get_the_excerpt( $post_id ) );
	}

	public function test_nothing_in_feeds_and_lists(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		$this->go_to( (string) get_feed_link() );
		$this->assertNull( Render::target() );
		$this->go_to( home_url( '/' ) );
		$this->assertNull( Render::target() );
	}

	public function test_kit_headers(): void {
		update_option( Settings::OPTION, array( 'markdown' => '1' ) );
		$this->set_permalink_structure( '/%postname%/' );
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );

		$this->assertSame(
			array(
				'X-PeerdBy-Status: active',
				'X-PeerdBy-CertId: CERT-2026-abcdef123456',
				'X-PeerdBy-Verify: https://www.peerdby.com/app/verify/CERT-2026-abcdef123456',
				'Link: <' . untrailingslashit( (string) get_permalink( $post_id ) ) . '.md>; rel="alternate"; type="text/markdown"',
			),
			Render::kit_headers( $post_id )
		);
	}

	public function test_an_unlinked_page_gets_nothing(): void {
		$post_id = (int) self::factory()->post->create( array( 'post_content' => '<p>Rien.</p>' ) );
		$this->assertSame( '<p>Rien.</p>', trim( $this->render( $post_id ) ) );
	}

	public function test_a_password_protected_page_gets_nothing_until_unlocked(): void {
		$post_id = Kit_Fixture::linked_post();
		wp_update_post(
			array(
				'ID'            => $post_id,
				'post_password' => 'secret',
			)
		);
		Kit_Fixture::read( $post_id );
		$this->assertStringNotContainsString( 'peerdby', $this->render( $post_id ) );
		$this->assertSame( '', $this->footer() );

		add_filter( 'post_password_required', '__return_false' );
		$this->assertStringContainsString( '<details class="peerdby-certification">', $this->render( $post_id ) );
	}

	public function test_a_content_type_left_out_gets_nothing(): void {
		update_option( Settings::OPTION, array( 'post_types' => array( 'page' ) ) );
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		$this->assertStringNotContainsString( 'peerdby', $this->render( $post_id ) );
	}
}
