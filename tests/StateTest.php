<?php
/**
 * Lecture et conservation de l'état (D-3, REQ-5).
 *
 * @package Peerdby
 */

use Peerdby\WordPress\Meta;
use Peerdby\WordPress\State;

/**
 * Le Registry est simulé par `pre_http_request`.
 */
final class StateTest extends Peerdby_Test_Case {

	public function test_a_published_page_is_read_with_its_address(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );

		$this->assertCount( 1, Kit_Fixture::$requests );
		$request = Kit_Fixture::$requests[0];
		$this->assertStringStartsWith( 'https://www.peerdby.com/api/public/kit/' . Kit_Fixture::CERT . '?url=', $request['url'] );
		$this->assertStringContainsString( rawurlencode( (string) get_permalink( $post_id ) ), $request['url'] );
		$this->assertSame( 0, $request['args']['redirection'] );
		$this->assertArrayNotHasKey( 'Authorization', $request['args']['headers'] );

		$kit = State::renderable( $post_id );
		$this->assertIsArray( $kit );
		$this->assertSame( 'active', $kit['status'] );
	}

	public function test_each_read_names_the_plugin_and_its_version(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );

		// L'adresse de la route n'a pas de version : Peerdby reconnaît à cet en-tête la version installée, et lui sert le
		// contrat qu'elle comprend.
		$user_agent = Kit_Fixture::$requests[0]['args']['user-agent'];
		$this->assertSame( 'Peerdby-WordPress/' . PEERDBY_PLUGIN_VERSION, $user_agent );
		$this->assertMatchesRegularExpression( '#^Peerdby-WordPress/\d+\.\d+\.\d+$#', $user_agent );
	}

	public function test_a_draft_is_read_without_address(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::respond( 200, Kit_Fixture::kit( array( 'address' => null ) ) );
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'draft',
			)
		);
		$this->assertCount( 1, Kit_Fixture::$requests, 'l\'enregistrement relit l\'état' );
		$this->assertStringEndsWith( '/api/public/kit/' . Kit_Fixture::CERT, Kit_Fixture::$requests[0]['url'] );
		$this->assertNull( State::renderable( $post_id ), 'rien ne se pose sur une page non publiée' );
	}

	public function test_not_modified_keeps_the_kit_and_sends_the_etag(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		$state             = State::get( $post_id );
		$state['read_at'] -= HOUR_IN_SECONDS;
		update_post_meta( $post_id, Meta::STATE, wp_slash( (string) wp_json_encode( $state ) ) );

		Kit_Fixture::respond( 304 );
		State::refresh( $post_id );
		$this->assertSame( '"v1"', Kit_Fixture::$requests[0]['args']['headers']['If-None-Match'] );
		$this->assertGreaterThan( time() - 60, State::get( $post_id )['read_at'] );
		$this->assertIsArray( State::renderable( $post_id ) );
	}

	public function test_unknown_certificate(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::respond( 404, array( 'detail' => array( 'error' => 'certificate_not_found' ) ) );
		$state = State::refresh( $post_id, true );
		$this->assertSame( 'unknown', $state['error'] );
		$this->assertNull( State::renderable( $post_id ) );
	}

	public function test_a_missing_route_is_an_outage_not_an_answer(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		$this->age( $post_id, 2 * HOUR_IN_SECONDS );

		Kit_Fixture::respond( 404, array( 'detail' => 'Not Found' ) );
		$state = State::refresh( $post_id );
		$this->assertSame( 'unreachable', $state['error'] );
		$this->assertIsArray( State::renderable( $post_id ), 'le dernier état connu reste posé' );
	}

	public function test_an_invalid_answer_keeps_the_last_known_state(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		$this->age( $post_id, 2 * HOUR_IN_SECONDS );

		Kit_Fixture::respond( 200, Kit_Fixture::kit( array( 'verify_url' => 'https://evil.example/x' ) ) );
		$state = State::refresh( $post_id );
		$this->assertSame( 'invalid', $state['error'] );
		$this->assertSame( 'https://www.peerdby.com/app/verify/' . Kit_Fixture::CERT, $state['kit']['verify_url'] );
	}

	public function test_rate_limited_backs_off(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::respond( 429, '', array( 'retry-after' => '120' ) );
		$state = State::refresh( $post_id, true );
		$this->assertSame( 'rate_limited', $state['error'] );

		Kit_Fixture::respond( 200, Kit_Fixture::kit() );
		State::refresh( $post_id, true );
		$this->assertCount( 0, Kit_Fixture::$requests, 'pas de lecture pendant le délai demandé' );
	}

	public function test_nothing_is_shown_after_24_hours(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		$this->age( $post_id, DAY_IN_SECONDS + 60 );
		$this->assertNull( State::renderable( $post_id ) );

		State::purge_if_stale( $post_id );
		$kit = State::get( $post_id )['kit'];
		$this->assertNull( $kit['byline'], 'les champs personnels sont retirés' );
		$this->assertNull( $kit['jsonld'] );
		$this->assertNull( State::get( $post_id )['etag'], 'l\'ETag part avec eux' );
	}

	public function test_a_purged_state_is_read_again_in_full(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		$this->age( $post_id, DAY_IN_SECONDS + 60 );
		State::purge_if_stale( $post_id );

		// Avec l'ancien ETag, le Registry revenu répondrait `304` : l'état redeviendrait frais sans la mention.
		Kit_Fixture::respond( 200, Kit_Fixture::kit( array(), (string) get_permalink( $post_id ) ), array( 'etag' => '"v2"' ) );
		State::refresh( $post_id );
		$this->assertArrayNotHasKey( 'If-None-Match', Kit_Fixture::$requests[0]['args']['headers'] );
		$this->assertIsArray( State::renderable( $post_id ), 'la certification revient' );
		$this->assertSame( '"v2"', State::get( $post_id )['etag'] );
	}

	public function test_minimum_interval_between_reads(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		Kit_Fixture::respond( 200, Kit_Fixture::kit( array(), (string) get_permalink( $post_id ) ) );
		State::refresh( $post_id );
		$this->assertCount( 0, Kit_Fixture::$requests );
	}

	/**
	 * Statuts et issues qui lèvent l'avertissement.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool}>
	 */
	public function alerts(): array {
		return array(
			'conforme'   => array( array(), false ),
			'redirige'   => array( array( 'check' => array( 'outcome' => 'redirected' ) ), true ),
			'modifié'    => array( array( 'check' => array( 'outcome' => 'modified' ) ), true ),
			'illisible'  => array( array( 'check' => array( 'outcome' => 'unreadable' ) ), true ),
			'suspendu'   => array(
				array(
					'status' => 'suspended',
					'byline' => null,
					'jsonld' => null,
					'reason' => 'suspended',
				),
				true,
			),
		);
	}

	/**
	 * @dataProvider alerts
	 *
	 * @param array<string, mixed> $over  Champs du kit remplacés.
	 * @param bool                 $alert Avertissement attendu.
	 */
	public function test_alert_flag( array $over, bool $alert ): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id, $over );
		$this->assertSame( $alert, '1' === get_post_meta( $post_id, Meta::ALERT, true ) );
	}

	public function test_a_change_of_what_is_shown_clears_the_cache(): void {
		$post_id = Kit_Fixture::linked_post();
		$changed = 0;
		add_action(
			'peerdby_state_changed',
			static function () use ( &$changed ): void {
				++$changed;
			}
		);
		Kit_Fixture::read( $post_id );
		$this->assertSame( 1, $changed );

		$this->age( $post_id, HOUR_IN_SECONDS );
		Kit_Fixture::read( $post_id, array( 'status' => 'revoked' ) );
		$this->assertSame( 2, $changed );
		$this->assertNull( State::renderable( $post_id ) );
	}

	public function test_another_address_shows_nothing(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read(
			$post_id,
			array(
				'address' => 'other',
				'byline'  => null,
				'jsonld'  => null,
			)
		);
		$this->assertNull( State::renderable( $post_id ) );
	}

	public function test_unlinking_clears_the_state(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		delete_post_meta( $post_id, Meta::CERTIFICATE_ID );
		State::refresh( $post_id, true );
		$this->assertSame( '', get_post_meta( $post_id, Meta::STATE, true ) );
	}

	/**
	 * Vieillit l'état d'une page.
	 *
	 * @param int $post_id Page.
	 * @param int $seconds Âge ajouté.
	 */
	private function age( int $post_id, int $seconds ): void {
		$state            = State::get( $post_id );
		$state['read_at'] = (int) $state['read_at'] - $seconds;
		update_post_meta( $post_id, Meta::STATE, wp_slash( (string) wp_json_encode( $state ) ) );
	}
}
