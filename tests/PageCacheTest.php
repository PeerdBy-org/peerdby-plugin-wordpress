<?php
/**
 * Caches de page des extensions courantes (REQ-5.6).
 *
 * @package Peerdby
 */

use Peerdby\WordPress\Meta;
use Peerdby\WordPress\Page_Cache;
use Peerdby\WordPress\State;

if ( ! function_exists( 'wpsc_delete_post_cache' ) ) {
	/**
	 * Double de la fonction de WP Super Cache.
	 *
	 * @param int $id Page.
	 */
	function wpsc_delete_post_cache( $id ): void {
		PageCacheTest::$calls[] = array( 'wpsc_delete_post_cache', array( $id ) );
	}
}

if ( ! function_exists( 'sg_cachepress_purge_cache' ) ) {
	/**
	 * Double de la fonction de SiteGround Speed Optimizer.
	 *
	 * @param string|false $url Adresse ; `false` viderait tout le cache.
	 */
	function sg_cachepress_purge_cache( $url = false ): void {
		PageCacheTest::$calls[] = array( 'sg_cachepress_purge_cache', array( $url ) );
	}
}

/**
 * Les extensions de cache sont simulées : leurs actions sont écoutées, leurs fonctions doublées.
 */
final class PageCacheTest extends Peerdby_Test_Case {

	private const ACTIONS = array(
		'litespeed_purge_post',
		'wpfc_clear_post_cache_by_id',
		'wphb_clear_page_cache',
		'cache_enabler_clear_page_cache_by_post',
	);

	/**
	 * Appels reçus par les extensions simulées.
	 *
	 * @var array<int, array{0: string, 1: array<int, mixed>}>
	 */
	public static $calls = array();

	public function set_up(): void {
		parent::set_up();
		self::$calls = array();
		foreach ( self::ACTIONS as $hook ) {
			add_action(
				$hook,
				static function ( ...$args ) use ( $hook ): void {
					self::$calls[] = array( $hook, $args );
				},
				10,
				2
			);
		}
	}

	public function test_each_known_cache_is_asked_for_this_page_only(): void {
		$post_id     = Kit_Fixture::linked_post();
		self::$calls = array();
		Page_Cache::purge( $post_id );

		$this->assertSame(
			array(
				array( 'litespeed_purge_post', array( $post_id ) ),
				array( 'wpfc_clear_post_cache_by_id', array( false, $post_id ) ),
				array( 'wphb_clear_page_cache', array( $post_id ) ),
				array( 'cache_enabler_clear_page_cache_by_post', array( $post_id ) ),
				array( 'wpsc_delete_post_cache', array( $post_id ) ),
				array( 'sg_cachepress_purge_cache', array( get_permalink( $post_id ) ) ),
			),
			self::$calls
		);
	}

	public function test_no_cache_is_asked_without_a_page(): void {
		// Sans page désignée, Hummingbird et SiteGround videraient tout leur cache.
		Page_Cache::purge( 0 );
		$this->assertSame( array(), self::$calls );
	}

	public function test_a_change_of_what_is_shown_purges_the_page(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id, array( 'status' => 'pending_url', 'address' => 'none', 'attached_url' => null ) );
		$this->assertSame( 1, $this->purges( $post_id ) );

		// L'essai du 01/12 : l'éditeur rattache l'adresse, la page doit montrer le badge.
		$this->age( $post_id, HOUR_IN_SECONDS );
		Kit_Fixture::read( $post_id );
		$this->assertSame( 2, $this->purges( $post_id ) );

		$this->age( $post_id, HOUR_IN_SECONDS );
		Kit_Fixture::read( $post_id );
		$this->assertSame( 2, $this->purges( $post_id ) );
	}

	public function test_unlinking_purges_the_page(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		self::$calls = array();
		delete_post_meta( $post_id, Meta::CERTIFICATE_ID );
		State::refresh( $post_id, true );
		$this->assertSame( 1, $this->purges( $post_id ) );
	}

	public function test_the_24_hour_limit_purges_the_page_once(): void {
		$post_id = Kit_Fixture::linked_post();
		Kit_Fixture::read( $post_id );
		$this->age( $post_id, DAY_IN_SECONDS + HOUR_IN_SECONDS );
		self::$calls = array();

		State::purge_if_stale( $post_id );
		State::purge_if_stale( $post_id );
		$this->assertSame( 1, $this->purges( $post_id ) );
	}

	/**
	 * Nombre de vidages de la page demandés à LiteSpeed Cache.
	 *
	 * @param int $post_id Page.
	 */
	private function purges( int $post_id ): int {
		$calls = array_filter(
			self::$calls,
			static function ( array $call ) use ( $post_id ): bool {
				return 'litespeed_purge_post' === $call[0] && array( $post_id ) === $call[1];
			}
		);
		return count( $calls );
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
