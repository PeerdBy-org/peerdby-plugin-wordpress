<?php
/**
 * Ce que l'écran d'édition dit de l'état d'une page.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress\Admin;

use Peerdby\WordPress\Meta;
use Peerdby\WordPress\Origin;
use Peerdby\WordPress\Settings;
use Peerdby\WordPress\State;

defined( 'ABSPATH' ) || exit;

/**
 * Vue de l'état pour la méta-boîte et la route REST du plugin (REQ-6).
 */
final class State_View {

	/**
	 * La vue de l'état d'une page.
	 *
	 * @param int $post_id Page.
	 * @return array<string, mixed>
	 */
	public static function build( int $post_id ): array {
		$certificate_id = Meta::certificate_id( $post_id );
		$view           = array(
			'certificate_id'    => $certificate_id,
			'badge'             => Meta::badge( $post_id ),
			'level'             => 'none',
			'messages'          => array(),
			'verify_url'        => null,
			'certificate_page'  => null,
			'attach_url'        => null,
			'read_at'           => null,
			'origin'            => self::origin_note(),
			'alert'             => false,
			'certified'         => false,
			// Pièces posées sur la page, et où : l'écran propose de les placer dans l'article (REQ-3.5).
			'pieces'            => false,
			'default_positions' => Settings::default_positions(),
		);
		if ( null === $certificate_id ) {
			$view['messages'][] = __( 'Enter the identifier of the Peerdby certificate of this page, or paste its verification link.', 'peerdby' );
			return $view;
		}
		$view['certificate_page'] = Origin::certificate_page( $certificate_id );

		$state = State::get( $post_id );
		if ( $certificate_id !== $state['certificate_id'] ) {
			$view['level']      = 'info';
			$view['messages'][] = __( 'The certificate has not been read yet.', 'peerdby' );
			return $view;
		}
		if ( (int) $state['read_at'] > 0 ) {
			$view['read_at'] = self::date( (int) $state['read_at'] );
		}
		if ( 'unknown' === $state['error'] ) {
			$view['level']      = 'error';
			$view['messages'][] = __( 'No certificate has this identifier.', 'peerdby' );
			return $view;
		}
		$kit = is_array( $state['kit'] ) ? $state['kit'] : null;
		if ( null === $kit ) {
			$view['level']      = 'error';
			$view['messages'][] = self::failure( $state );
			return $view;
		}

		$view['verify_url'] = $kit['verify_url'];
		$view['alert']      = State::needs_alert( $state );
		$view['pieces']     = null !== State::renderable( $post_id );
		self::describe( $view, $post_id, $state, $kit );
		if ( null !== $state['error'] ) {
			$view['messages'][] = self::failure( $state );
		}
		if ( ! State::is_fresh( $state ) ) {
			$view['level']      = 'error';
			$view['messages'][] = __( 'No successful read for more than 24 hours: nothing is shown on the page anymore.', 'peerdby' );
		}
		return $view;
	}

	/**
	 * Décrit un kit lu.
	 *
	 * @param array<string, mixed> $view    Vue, complétée en place.
	 * @param int                  $post_id Page.
	 * @param array<string, mixed> $state   État.
	 * @param array<string, mixed> $kit     Kit validé.
	 */
	private static function describe( array &$view, int $post_id, array $state, array $kit ): void {
		$published = null !== State::page_url( $post_id );
		switch ( $kit['status'] ) {
			case 'suspended':
				$view['level']      = 'error';
				$view['messages'][] = __( 'Certificate suspended: nothing is shown on the page. The reason is on the verification page.', 'peerdby' );
				return;
			case 'revoked':
				$view['level']      = 'error';
				$view['messages'][] = __( 'Certificate revoked: nothing is shown on the page.', 'peerdby' );
				return;
		}
		if ( 'unavailable' === $kit['reason'] || ( null === $kit['byline'] && 'other' !== $kit['address'] ) ) {
			$view['level']      = 'error';
			$view['messages'][] = __( 'This certificate no longer provides a statement: nothing is shown.', 'peerdby' );
			return;
		}
		if ( 'other' === $kit['address'] ) {
			$view['level']      = 'error';
			$view['messages'][] = sprintf(
				/* translators: %s: address the certificate is attached to. */
				__( 'This certificate is attached to another address: %s. Nothing is shown on this page. If the page has moved, declare its move on the certificate page.', 'peerdby' ),
				(string) $kit['attached_url']
			);
			return;
		}
		if ( 'pending_url' === $kit['status'] ) {
			$view['level'] = 'warning';
			if ( ! $published ) {
				$view['messages'][] = __( 'Certificate awaiting attachment: publish this page, then attach its address on the certificate page, in your Peerdby space.', 'peerdby' );
				return;
			}
			$view['attach_url'] = State::page_url( $post_id );
			$view['messages'][] = __( 'Awaiting attachment: Peerdby only monitors this page once its address is attached. Attach it on the certificate page, in your Peerdby space. The statement and the structured data are already on the page.', 'peerdby' );
			return;
		}
		if ( ! $published ) {
			$view['level']      = 'info';
			$view['messages'][] = __( 'This page is not published yet: its address will be checked against the certificate once it is.', 'peerdby' );
			return;
		}
		$view['certified']  = null !== State::renderable_kit( $state );
		$view['level']      = $view['alert'] ? 'warning' : 'success';
		$view['messages'][] = __( 'Certified by Peerdby. Changing the text of this page may suspend its certificate.', 'peerdby' );
		$view['messages'][] = self::check( $kit['check'] );
	}

	/**
	 * L'issue du dernier contrôle, en une phrase.
	 *
	 * @param array<string, mixed> $check Issue validée.
	 */
	public static function check( array $check ): string {
		if ( 'none' === $check['outcome'] || ! is_string( $check['checked_at'] ) ) {
			return __( 'No check yet.', 'peerdby' );
		}
		$timestamp = strtotime( $check['checked_at'] );
		$date      = false === $timestamp ? $check['checked_at'] : self::date( $timestamp );
		return sprintf(
			/* translators: 1: date of the check, 2: what the check found. */
			__( 'Last check, on %1$s: %2$s.', 'peerdby' ),
			$date,
			self::outcome( (string) $check['outcome'] )
		);
	}

	/**
	 * Ce qu'a trouvé un contrôle.
	 *
	 * @param string $outcome Issue.
	 */
	public static function outcome( string $outcome ): string {
		switch ( $outcome ) {
			case 'found':
				return __( 'content found', 'peerdby' );
			case 'redirected':
				return __( 'the page redirects to another address', 'peerdby' );
			case 'modified':
				return __( 'the published text differs from the text signed by the expert', 'peerdby' );
			case 'unreadable':
				return __( 'the page could not be read', 'peerdby' );
		}
		return __( 'no check yet', 'peerdby' );
	}

	/**
	 * Le libellé d'un statut.
	 *
	 * @param string $status Statut.
	 */
	public static function status_label( string $status ): string {
		switch ( $status ) {
			case 'active':
				return __( 'certified', 'peerdby' );
			case 'pending_url':
				return __( 'awaiting attachment', 'peerdby' );
			case 'suspended':
				return __( 'suspended', 'peerdby' );
			case 'revoked':
				return __( 'revoked', 'peerdby' );
		}
		return $status;
	}

	/**
	 * Pourquoi la dernière lecture a échoué.
	 *
	 * @param array<string, mixed> $state État.
	 */
	private static function failure( array $state ): string {
		if ( 'rate_limited' === $state['error'] ) {
			return __( 'Peerdby asks to slow down: the state will be read again later.', 'peerdby' );
		}
		$kit = is_array( $state['kit'] ) ? $state['kit'] : null;
		if ( null === $kit || 0 === (int) $state['read_at'] ) {
			return __( 'Peerdby is not responding: the certificate could not be read.', 'peerdby' );
		}
		return sprintf(
			/* translators: 1: last known status, 2: date of the last successful read. */
			__( 'Peerdby is not responding. Last known state: %1$s, on %2$s. After 24 hours, nothing is shown anymore.', 'peerdby' ),
			self::status_label( (string) $kit['status'] ),
			self::date( (int) $state['read_at'] )
		);
	}

	/**
	 * La ligne discrète de la recette, ou `null` en production (REQ-6.6).
	 */
	private static function origin_note(): ?string {
		if ( Origin::is_production() ) {
			return null;
		}
		$note = sprintf(
			/* translators: %s: Peerdby origin used for testing. */
			__( 'Peerdby (staging): %s.', 'peerdby' ),
			Origin::get()
		);
		if ( null !== Origin::authorization() ) {
			$note .= ' ' . __( 'Credentials configured.', 'peerdby' );
		}
		return $note;
	}

	/**
	 * Une date et une heure, dans le fuseau et le format du site.
	 *
	 * @param int $timestamp Instant.
	 */
	private static function date( int $timestamp ): string {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}
}
