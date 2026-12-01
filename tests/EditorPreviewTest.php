<?php
/**
 * La mention dans l'éditeur de blocs, et ce que l'encadré dit de son placement (REQ-3.5).
 *
 * @package Peerdby
 */

use Peerdby\WordPress\Admin\State_View;
use Peerdby\WordPress\Settings;

/**
 * Le rendu serveur du bloc passe par le point d'accès `block-renderer` de WordPress, comme dans l'éditeur.
 */
final class EditorPreviewTest extends Peerdby_Test_Case {

	public function set_up(): void {
		parent::set_up();
		rest_get_server();
	}

	public function test_the_editor_shows_the_statement_of_the_page(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$response = $this->preview( $post_id );

		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( 'Dr Marie Dupont', $response->get_data()['rendered'] );
	}

	public function test_the_badge_block_shows_its_details_in_the_editor(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$rendered = $this->preview( $post_id, 'peerdby/badge' )->get_data()['rendered'];

		// Les détails réels ; le badge, dessiné par badge.js sur la page publiée, reste un aperçu fixe dans l'éditeur.
		$this->assertStringContainsString( '<div class="peerdby-badge"><details class="peerdby-certification">', $rendered );
		$this->assertStringNotContainsString( 'data-peerdby-badge', $rendered );
	}

	public function test_nothing_is_shown_before_the_certificate_is_read(): void {
		$post_id = Kit_Fixture::linked_post();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertSame( '', $this->preview( $post_id )->get_data()['rendered'] );
	}

	public function test_only_those_who_can_edit_the_page_see_it(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->preview( $post_id )->get_status() );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->preview( $post_id )->get_status() );
	}

	public function test_the_public_api_still_gets_nothing(): void {
		$post_id = Kit_Fixture::linked_post( 'post', '<!-- wp:peerdby/mention /--><p>Le texte certifié.</p>' );
		Kit_Fixture::read( $post_id );
		wp_set_current_user( 0 );

		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $post_id ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertStringNotContainsString( 'Dr Marie Dupont', $response->get_data()['content']['rendered'] );
	}

	public function test_the_box_says_where_the_pieces_appear(): void {
		$post_id = Kit_Fixture::linked_post();
		$this->assertFalse( State_View::build( $post_id )['pieces'], 'Rien n\'est posé avant la lecture.' );

		Kit_Fixture::read( $post_id );
		$view = State_View::build( $post_id );
		$this->assertTrue( $view['pieces'] );
		$this->assertTrue( $view['default_positions'] );

		update_option( Settings::OPTION, array( 'default_positions' => '0' ) );
		$this->assertFalse( State_View::build( $post_id )['default_positions'] );
	}

	/**
	 * Le rendu serveur d'un bloc Peerdby, demandé pour une page comme le fait l'éditeur.
	 *
	 * @param int    $post_id Page en cours d'édition.
	 * @param string $block   Bloc.
	 */
	private function preview( int $post_id, string $block = 'peerdby/mention' ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/' . $block );
		$request->set_param( 'context', 'edit' );
		$request->set_param( 'post_id', $post_id );
		return rest_do_request( $request );
	}
}
