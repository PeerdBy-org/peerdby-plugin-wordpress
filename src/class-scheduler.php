<?php
/**
 * Relecture horaire des pages liées.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Tâche WP-Cron horaire, par petits lots, des pages lues il y a le plus longtemps (D-3).
 */
final class Scheduler {

	public const HOOK = 'peerdby_refresh';

	private const BATCH = 20;

	/**
	 * Branche la tâche.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
	}

	/**
	 * Planifie la tâche du site courant, à sa première page liée.
	 */
	public static function ensure(): void {
		if ( false === wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', self::HOOK );
		}
	}

	/**
	 * Activation : la désactivation a retiré la tâche, qui revient si le site a déjà des pages liées.
	 */
	public static function activate(): void {
		$linked = self::query(
			array(
				array(
					'key'     => Meta::CERTIFICATE_ID,
					'compare' => 'EXISTS',
				),
			),
			array( 'posts_per_page' => 1 )
		);
		if ( array() !== $linked ) {
			self::ensure();
		}
	}

	/**
	 * Retire la tâche du site courant (désactivation, désinstallation).
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Relit un lot de pages liées, les plus anciennes d'abord, puis retire les champs personnels des
	 * états restés sans lecture réussie depuis 24 heures.
	 */
	public static function run(): void {
		foreach ( self::due() as $post_id ) {
			State::refresh( $post_id );
		}
		foreach ( self::stale() as $post_id ) {
			State::purge_if_stale( $post_id );
		}
	}

	/**
	 * Les pages à relire : jamais lues, puis lues il y a le plus longtemps.
	 *
	 * @return int[]
	 */
	private static function due(): array {
		$never  = self::query(
			array(
				array(
					'key'     => Meta::CERTIFICATE_ID,
					'compare' => 'EXISTS',
				),
				array(
					'key'     => Meta::READ_AT,
					'compare' => 'NOT EXISTS',
				),
			),
			array()
		);
		$oldest = self::query(
			array(
				array(
					'key'     => Meta::CERTIFICATE_ID,
					'compare' => 'EXISTS',
				),
			),
			array(
				'meta_key' => Meta::READ_AT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- lot borné, une fois par heure.
				'orderby'  => 'meta_value_num',
				'order'    => 'ASC',
			)
		);
		return array_slice( array_values( array_unique( array_merge( $never, $oldest ) ) ), 0, self::BATCH );
	}

	/**
	 * Les pages dont l'état n'a pas été lu depuis plus de 24 heures.
	 *
	 * @return int[]
	 */
	private static function stale(): array {
		return self::query(
			array(
				array(
					'key'     => Meta::READ_AT,
					'value'   => time() - State::MAX_AGE,
					'compare' => '<',
					'type'    => 'NUMERIC',
				),
			),
			array()
		);
	}

	/**
	 * Requête bornée sur les pages liées.
	 *
	 * @param array<int|string, mixed> $meta_query Clauses.
	 * @param array<string, mixed>     $extra      Arguments en plus.
	 * @return int[]
	 */
	private static function query( array $meta_query, array $extra ): array {
		$ids = get_posts(
			array_merge(
				array(
					'post_type'      => array( 'post', 'page' ),
					'post_status'    => 'any',
					'fields'         => 'ids',
					'posts_per_page' => self::BATCH,
					'no_found_rows'  => true,
					'meta_query'     => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- lot borné, une fois par heure.
				),
				$extra
			)
		);
		return array_map(
			static function ( $post ): int {
				return $post instanceof \WP_Post ? $post->ID : (int) $post;
			},
			$ids
		);
	}
}
