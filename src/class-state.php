<?php
/**
 * État lu au Registry pour une page liée.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Lecture, conservation et règles d'affichage de l'état (D-2, D-3, REQ-5).
 *
 * L'état ne se lit jamais pendant l'affichage d'une page : à l'enregistrement, à l'ouverture de
 * l'écran d'édition et par WP-Cron. Il ne se pose plus au-delà de 24 heures sans lecture réussie.
 */
final class State {

	public const MAX_AGE = DAY_IN_SECONDS;

	/**
	 * Fragment de la page dans le JSON-LD du Registry (`<adresse>#peerdby-review`).
	 */
	public const PAGE_FRAGMENT = '#peerdby-review';

	private const MIN_INTERVAL_FORCED = 10;

	private const MIN_INTERVAL = 50 * MINUTE_IN_SECONDS;

	private const BACKOFF = 'peerdby_backoff_until';

	private const ALERT_OUTCOMES = array( 'redirected', 'modified', 'unreadable' );

	/**
	 * L'état conservé d'une page.
	 *
	 * @param int $post_id Page.
	 * @return array<string, mixed>
	 */
	public static function get( int $post_id ): array {
		$raw   = get_post_meta( $post_id, Meta::STATE, true );
		$state = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null;
		return is_array( $state ) ? array_merge( self::blank(), $state ) : self::blank();
	}

	/**
	 * Relit l'état d'une page au Registry.
	 *
	 * @param int  $post_id Page.
	 * @param bool $force   Lecture demandée par l'éditeur (enregistrement, ouverture de l'écran).
	 * @return array<string, mixed>
	 */
	public static function refresh( int $post_id, bool $force = false ): array {
		$certificate_id = Meta::certificate_id( $post_id );
		if ( null === $certificate_id ) {
			self::clear( $post_id );
			return self::blank();
		}
		$previous = self::get( $post_id );
		$state    = $previous;
		if ( $certificate_id !== $state['certificate_id'] ) {
			$state                   = self::blank();
			$state['certificate_id'] = $certificate_id;
		}

		$now      = time();
		$page_url = self::page_url( $post_id );
		$last     = max( (int) $state['read_at'], (int) $state['failed_at'] );
		$interval = $force ? self::MIN_INTERVAL_FORCED : self::MIN_INTERVAL;
		$same_url = $page_url === $state['page_url'];
		if ( ( $same_url && $now - $last < $interval ) || self::backing_off( $now ) ) {
			return $state;
		}

		$etag     = $same_url && is_string( $state['etag'] ) ? $state['etag'] : null;
		$response = Api_Client::fetch_kit( $certificate_id, $page_url, $etag );
		switch ( $response['result'] ) {
			case Api_Client::RESULT_OK:
				$kit = Kit_Validator::validate( $response['body'], $certificate_id );
				if ( null === $kit ) {
					$state = self::failed( $state, 'invalid', $now );
					break;
				}
				$state = array(
					'certificate_id' => $certificate_id,
					'read_at'        => $now,
					'etag'           => $response['etag'],
					'page_url'       => $page_url,
					'kit'            => $kit,
					'error'          => null,
					'failed_at'      => 0,
				);
				break;
			case Api_Client::RESULT_NOT_MODIFIED:
				if ( ! is_array( $state['kit'] ) ) {
					$state = self::failed( $state, 'invalid', $now );
					break;
				}
				$state['read_at']   = $now;
				$state['error']     = null;
				$state['failed_at'] = 0;
				break;
			case Api_Client::RESULT_UNKNOWN:
				$state = array_merge(
					self::blank(),
					array(
						'certificate_id' => $certificate_id,
						'read_at'        => $now,
						'page_url'       => $page_url,
						'error'          => 'unknown',
					)
				);
				break;
			case Api_Client::RESULT_RATE_LIMITED:
				set_transient( self::BACKOFF, $now + $response['retry_after'], $response['retry_after'] );
				$state = self::failed( $state, 'rate_limited', $now );
				break;
			default:
				$state = self::failed( $state, 'unreachable', $now );
		}

		self::save( $post_id, $state, $previous );
		return $state;
	}

	/**
	 * Le kit à poser sur la page, ou `null` si rien ne doit l'être (REQ-5).
	 *
	 * @param int $post_id Page.
	 * @return array<string, mixed>|null
	 */
	public static function renderable( int $post_id ): ?array {
		$certificate_id = Meta::certificate_id( $post_id );
		if ( null === $certificate_id ) {
			return null;
		}
		$state    = self::get( $post_id );
		$page_url = self::page_url( $post_id );
		if ( $certificate_id !== $state['certificate_id'] || $page_url !== $state['page_url'] ) {
			return null;
		}
		return self::renderable_kit( $state );
	}

	/**
	 * Le kit posable d'un état, sans consulter la page.
	 *
	 * @param array<string, mixed> $state État.
	 * @return array<string, mixed>|null
	 */
	public static function renderable_kit( array $state ): ?array {
		$kit = $state['kit'];
		if ( ! is_array( $kit ) || null === $kit['byline'] || ! self::is_fresh( $state ) ) {
			return null;
		}
		$active  = 'active' === $kit['status'] && 'same' === $kit['address'];
		$pending = 'pending_url' === $kit['status'] && 'none' === $kit['address'];
		return $active || $pending ? $kit : null;
	}

	/**
	 * L'état a-t-il été lu il y a moins de 24 heures (REQ-5.7) ?
	 *
	 * @param array<string, mixed> $state État.
	 */
	public static function is_fresh( array $state ): bool {
		return (int) $state['read_at'] > 0 && time() - (int) $state['read_at'] <= self::MAX_AGE;
	}

	/**
	 * La page doit-elle avertir l'éditeur (REQ-6.7) ?
	 *
	 * @param array<string, mixed> $state État.
	 */
	public static function needs_alert( array $state ): bool {
		$kit = $state['kit'];
		if ( ! is_array( $kit ) ) {
			return false;
		}
		return in_array( $kit['status'], array( 'suspended', 'revoked' ), true )
			|| in_array( $kit['check']['outcome'], self::ALERT_OUTCOMES, true );
	}

	/**
	 * Retire de l'état d'une page les champs personnels de la mention, passé 24 heures (REQ-5.7).
	 *
	 * @param int $post_id Page.
	 */
	public static function purge_if_stale( int $post_id ): void {
		$state = self::get( $post_id );
		if ( self::is_fresh( $state ) || ! is_array( $state['kit'] ) || null === $state['kit']['byline'] ) {
			return;
		}
		$previous               = $state;
		$state['kit']['byline'] = null;
		$state['kit']['jsonld'] = null;
		// L'ETag désignait le kit entier : renvoyé, il ferait répondre `304` au Registry revenu ; l'état redeviendrait alors frais
		// sans la mention retirée, tant que le kit ne change pas.
		$state['etag'] = null;
		self::save( $post_id, $state, $previous );
		// L'empreinte, prise à l'instant présent pour les deux états, ne voit pas ce passage : sans ce vidage, une page en
		// cache garderait la mention que la règle des 24 heures retire.
		self::changed( $post_id );
	}

	/**
	 * Oublie l'état d'une page déliée.
	 *
	 * @param int $post_id Page.
	 */
	public static function clear( int $post_id ): void {
		$had_state = '' !== get_post_meta( $post_id, Meta::STATE, true );
		Meta::delete( $post_id, Meta::STATE );
		Meta::delete( $post_id, Meta::READ_AT );
		Meta::delete( $post_id, Meta::ALERT );
		if ( $had_state ) {
			self::changed( $post_id );
		}
	}

	/**
	 * L'adresse canonique d'une page publiée, sans pagination ; `null` avant publication.
	 *
	 * @param int $post_id Page.
	 */
	public static function page_url( int $post_id ): ?string {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
			return null;
		}
		$url = get_permalink( $post );
		return is_string( $url ) && '' !== $url ? $url : null;
	}

	/**
	 * Un 429 récent impose d'attendre (`Retry-After`).
	 *
	 * @param int $now Instant courant.
	 */
	private static function backing_off( int $now ): bool {
		$until = get_transient( self::BACKOFF );
		return is_numeric( $until ) && (int) $until > $now;
	}

	/**
	 * Une lecture a échoué : l'état précédent est gardé, avec la cause.
	 *
	 * @param array<string, mixed> $state État.
	 * @param string               $error Cause.
	 * @param int                  $now   Instant courant.
	 * @return array<string, mixed>
	 */
	private static function failed( array $state, string $error, int $now ): array {
		$state['error']     = $error;
		$state['failed_at'] = $now;
		return $state;
	}

	/**
	 * Enregistre l'état, le drapeau d'avertissement, et vide le cache de la page si ce qu'elle
	 * affiche change (REQ-5.6).
	 *
	 * @param int                  $post_id  Page.
	 * @param array<string, mixed> $state    Nouvel état.
	 * @param array<string, mixed> $previous État précédent.
	 */
	private static function save( int $post_id, array $state, array $previous ): void {
		$encoded = wp_json_encode( $state );
		if ( false === $encoded ) {
			return;
		}
		update_post_meta( $post_id, Meta::STATE, wp_slash( $encoded ) );
		update_post_meta( $post_id, Meta::READ_AT, (int) $state['read_at'] );
		if ( self::needs_alert( $state ) ) {
			update_post_meta( $post_id, Meta::ALERT, '1' );
		} else {
			Meta::delete( $post_id, Meta::ALERT );
		}
		if ( self::fingerprint( $state ) !== self::fingerprint( $previous ) ) {
			self::changed( $post_id );
		}
	}

	/**
	 * Ce que la page affiche de sa certification a changé : la page sort du cache de WordPress et des caches de page.
	 *
	 * @param int $post_id Page.
	 */
	private static function changed( int $post_id ): void {
		clean_post_cache( $post_id );
		Page_Cache::purge( $post_id );
		/**
		 * Ce que la page affiche de sa certification a changé : à l'usage des caches que le plugin ne connaît pas.
		 *
		 * @param int $post_id Page.
		 */
		do_action( 'peerdby_state_changed', $post_id );
	}

	/**
	 * Empreinte de ce que l'état fait afficher.
	 *
	 * @param array<string, mixed> $state État.
	 */
	private static function fingerprint( array $state ): string {
		$kit = is_array( $state['kit'] ) ? $state['kit'] : null;
		return md5(
			(string) wp_json_encode(
				array(
					self::renderable_kit( $state ),
					null === $kit ? null : $kit['status'],
					null === $kit ? null : $kit['check']['outcome'],
				)
			)
		);
	}

	/**
	 * Un état vide.
	 *
	 * @return array<string, mixed>
	 */
	private static function blank(): array {
		return array(
			'certificate_id' => null,
			'read_at'        => 0,
			'etag'           => null,
			'page_url'       => null,
			'kit'            => null,
			'error'          => null,
			'failed_at'      => 0,
		);
	}
}
