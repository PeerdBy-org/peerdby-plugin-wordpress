<?php
/**
 * Version Markdown d'une page liée (D-6, REQ-4).
 *
 * @package Peerdby
 */

use Peerdby\WordPress\Markdown;
use Peerdby\WordPress\Settings;

/**
 * Adresse, droit d'accès, contenu.
 */
final class MarkdownTest extends Peerdby_Test_Case {

	public function set_up(): void {
		parent::set_up();
		update_option( Settings::OPTION, array( 'markdown' => '1' ) );
		$this->set_permalink_structure( '/%postname%/' );
	}

	public function test_off_by_default(): void {
		delete_option( Settings::OPTION );
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		$this->assertNull( Markdown::url( $post_id ) );
	}

	public function test_address_and_content(): void {
		$post_id = Kit_Fixture::linked_post( 'post', '<h2>Partie</h2><p>Le texte <a href="/source">certifié</a>.</p>' );
		Kit_Fixture::read( $post_id );

		$this->assertSame( home_url( '/un-article-certifie.md' ), Markdown::url( $post_id ) );
		$markdown = (string) Markdown::build( $post_id );
		$this->assertStringStartsWith( "# Un article certifié\n\nCet article a été relu et certifié par **Dr Marie Dupont**", $markdown );
		$this->assertStringContainsString( "## Partie\n\nLe texte [certifié](" . home_url( '/source' ) . ').', $markdown );
		$this->assertStringNotContainsString( 'data-peerdby-badge', $markdown );
	}

	public function test_a_md_address_resolves_to_its_page(): void {
		$post_id = Kit_Fixture::linked_post();
		$this->go_to( home_url( '/un-article-certifie.md' ) );
		$this->assertSame( $post_id, Markdown::requested_post() );
	}

	public function test_plain_permalinks_use_a_query_parameter(): void {
		$this->set_permalink_structure( '' );
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );

		$url = (string) Markdown::url( $post_id );
		$this->assertSame( add_query_arg( Markdown::QUERY_VAR, 'md', (string) get_permalink( $post_id ) ), $url );
		$this->go_to( $url );
		$this->assertSame( $post_id, Markdown::requested_post() );
	}

	/**
	 * Pages qui n'ont pas de version Markdown.
	 *
	 * @return array<string, array{0: array<string, string>}>
	 */
	public function refused(): array {
		return array(
			'brouillon'          => array( array( 'post_status' => 'draft' ) ),
			'privée'             => array( array( 'post_status' => 'private' ) ),
			'mot de passe'       => array( array( 'post_password' => 'secret' ) ),
		);
	}

	/**
	 * @dataProvider refused
	 *
	 * @param array<string, string> $changes Changements de la page.
	 */
	public function test_only_public_pages( array $changes ): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		Kit_Fixture::offline();
		wp_update_post( array( 'ID' => $post_id ) + $changes );
		$this->assertNull( Markdown::build( $post_id ) );
	}

	public function test_no_kit_no_markdown(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id, array( 'status' => 'revoked' ) );
		$this->assertNull( Markdown::build( $post_id ) );
	}
}
