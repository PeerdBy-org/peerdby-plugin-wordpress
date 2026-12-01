<?php
/**
 * Caches de page des extensions courantes.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Retire une page des caches de page quand ce qu'elle affiche de sa certification change (REQ-5.6).
 *
 * WordPress n'a pas d'interface commune pour cela : chaque extension de cache a la sienne, appelée ici seulement si elle est
 * active. Sans ce vidage, une page en cache garde un état passé, une mention retirée comprise, aussi longtemps que le cache la
 * garde : sept jours par défaut pour LiteSpeed Cache (essai en recette du 01/12/2026).
 */
final class Page_Cache {

	/**
	 * Fonctions publiques qui retirent une page de leur cache, appelées avec son identifiant.
	 *
	 * Vérifiées dans le code des extensions le 01/12/2026, sauf `rocket_clean_post` (WP Rocket, extension payante).
	 */
	private const FUNCTIONS = array(
		'rocket_clean_post',
		'w3tc_flush_post',
		'wpsc_delete_post_cache',
		array( 'WPO_Page_Cache', 'delete_single_post_cache' ),
	);

	/**
	 * Retire la page des caches de page actifs.
	 *
	 * @param int $post_id Page.
	 */
	public static function purge( int $post_id ): void {
		// Sans page désignée, Hummingbird et SiteGround videraient tout leur cache.
		if ( $post_id <= 0 ) {
			return;
		}
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- actions publiques des extensions de cache.
		do_action( 'litespeed_purge_post', $post_id );
		do_action( 'wpfc_clear_post_cache_by_id', false, $post_id );
		do_action( 'wphb_clear_page_cache', $post_id );
		do_action( 'cache_enabler_clear_page_cache_by_post', $post_id );
		// phpcs:enable
		foreach ( self::FUNCTIONS as $function ) {
			if ( is_callable( $function ) ) {
				call_user_func( $function, $post_id );
			}
		}
		$url = get_permalink( $post_id );
		if ( function_exists( 'sg_cachepress_purge_cache' ) && is_string( $url ) && '' !== $url ) {
			sg_cachepress_purge_cache( $url );
		}
	}
}
