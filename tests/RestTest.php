<?php
/**
 * Routes REST du plugin (D-8).
 *
 * @package Peerdby
 */

use Peerdby\WordPress\Meta;
use Peerdby\WordPress\Scheduler;

/**
 * Lire, lier, choisir la forme du badge ; droits et limite par personne.
 */
final class RestTest extends Peerdby_Test_Case {

	/**
	 * Une requête REST.
	 *
	 * @param string               $method Méthode.
	 * @param string               $route  Route.
	 * @param array<string, mixed> $params Paramètres.
	 */
	private function request( string $method, string $route, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	}

	public function set_up(): void {
		parent::set_up();
		rest_get_server();
	}

	public function test_a_subscriber_is_refused(): void {
		$post_id = Kit_Fixture::linked_post();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->request( 'GET', '/peerdby/v1/posts/' . $post_id )->get_status() );
	}

	public function test_link_reads_and_answers_the_view(): void {
		$post_id = (int) self::factory()->post->create();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );
		Kit_Fixture::respond( 200, Kit_Fixture::kit( array(), (string) get_permalink( $post_id ) ) );

		$response = $this->request( 'POST', '/peerdby/v1/posts/' . $post_id . '/certificate', array( 'input' => 'https://www.peerdby.com/app/verify/CERT-2026-abcdef123456' ) );
		$this->assertSame( 200, $response->get_status() );
		$view = $response->get_data();
		$this->assertSame( Kit_Fixture::CERT, $view['certificate_id'] );
		$this->assertSame( 'success', $view['level'] );
		$this->assertTrue( $view['certified'] );
		$this->assertSame( Kit_Fixture::CERT, get_post_meta( $post_id, Meta::CERTIFICATE_ID, true ) );
		$this->assertNotFalse( wp_next_scheduled( Scheduler::HOOK ) );
	}

	public function test_opening_a_linked_page_reschedules_the_task(): void {
		$post_id = Kit_Fixture::linked_post();
		Scheduler::unschedule();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );
		Kit_Fixture::respond( 200, Kit_Fixture::kit( array(), (string) get_permalink( $post_id ) ) );
		$this->assertSame( 200, $this->request( 'GET', '/peerdby/v1/posts/' . $post_id )->get_status() );
		$this->assertNotFalse( wp_next_scheduled( Scheduler::HOOK ) );
	}

	public function test_link_refuses_a_bad_identifier(): void {
		$post_id = (int) self::factory()->post->create();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$response = $this->request( 'POST', '/peerdby/v1/posts/' . $post_id . '/certificate', array( 'input' => 'CERT-2026-abc' ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'peerdby_invalid_id', $response->get_data()['code'] );
		$this->assertCount( 0, Kit_Fixture::$requests );
	}

	public function test_an_empty_input_unlinks(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$response = $this->request( 'POST', '/peerdby/v1/posts/' . $post_id . '/certificate', array( 'input' => '' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '', get_post_meta( $post_id, Meta::CERTIFICATE_ID, true ) );
		$this->assertSame( '', get_post_meta( $post_id, Meta::STATE, true ) );
	}

	public function test_badge_form(): void {
		$post_id = Kit_Fixture::linked_post();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 200, $this->request( 'POST', '/peerdby/v1/posts/' . $post_id . '/badge', array( 'form' => 'compact' ) )->get_status() );
		$this->assertSame( 'compact', Meta::badge( $post_id ) );
		$this->assertSame( 400, $this->request( 'POST', '/peerdby/v1/posts/' . $post_id . '/badge', array( 'form' => 'autre' ) )->get_status() );
	}

	public function test_per_person_limit(): void {
		$post_id = Kit_Fixture::linked_post();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$statuses = array();
		for ( $i = 0; $i < 31; $i++ ) {
			$statuses[] = $this->request( 'POST', '/peerdby/v1/posts/' . $post_id . '/badge', array( 'form' => 'card' ) )->get_status();
		}
		$this->assertSame( 200, $statuses[29] );
		$this->assertSame( 429, $statuses[30] );
	}
}
