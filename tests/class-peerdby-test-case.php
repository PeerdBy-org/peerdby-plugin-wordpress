<?php
/**
 * Base des tests : aucun accès réseau, rendu remis à zéro.
 *
 * @package Peerdby
 */

/**
 * Chaque test part sans réseau : une lecture que le test n'a pas simulée échoue au lieu de joindre
 * Peerdby.
 */
abstract class Peerdby_Test_Case extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Kit_Fixture::offline();
		delete_transient( 'peerdby_backoff_until' );
		\Peerdby\WordPress\Render::reset();
	}

	public function tear_down(): void {
		remove_all_filters( 'pre_http_request' );
		parent::tear_down();
	}
}
