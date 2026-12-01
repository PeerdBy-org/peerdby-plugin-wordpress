<?php
/**
 * Avertissement dans l'administration.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress\Admin;

use Peerdby\WordPress\Meta;
use Peerdby\WordPress\Settings;
use Peerdby\WordPress\State;

defined( 'ABSPATH' ) || exit;

/**
 * Pages dont le dernier contrôle a échoué, ou dont le certificat est suspendu ou révoqué (REQ-6.7).
 *
 * Sur le tableau de bord et les listes d'articles et de pages, pour qui peut modifier la page ; il
 * disparaît de lui-même avec le drapeau. Aucun appel réseau ici. Dans l'éditeur de blocs, où ces avis
 * ne paraissent pas, la méta-boîte prend le relais.
 */
final class Notices {

	private const SCREENS = array( 'dashboard', 'edit-post', 'edit-page' );

	private const LIMIT = 10;

	/**
	 * Branche l'avis.
	 */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'render' ) );
	}

	/**
	 * L'avis, s'il y a des pages à signaler.
	 */
	public static function render(): void {
		$screen = get_current_screen();
		if ( null === $screen || ! in_array( $screen->id, self::SCREENS, true ) ) {
			return;
		}
		$lines = array();
		foreach ( self::flagged() as $post_id ) {
			if ( current_user_can( 'edit_post', $post_id ) ) {
				$line = self::line( $post_id );
				if ( '' !== $line ) {
					$lines[] = $line;
				}
			}
		}
		if ( array() === $lines ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . implode( '</p><p>', $lines ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chaque ligne est échappée par line().
	}

	/**
	 * Les pages au drapeau levé.
	 *
	 * @return int[]
	 */
	private static function flagged(): array {
		$ids = get_posts(
			array(
				'post_type'      => Settings::post_types(),
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => self::LIMIT,
				'no_found_rows'  => true,
				'meta_key'       => Meta::ALERT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- requête bornée sur quelques pages liées.
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * Une ligne de l'avis, échappée.
	 *
	 * @param int $post_id Page.
	 */
	private static function line( int $post_id ): string {
		$state = State::get( $post_id );
		$kit   = is_array( $state['kit'] ) ? $state['kit'] : null;
		if ( null === $kit ) {
			return '';
		}
		$title = get_the_title( $post_id );
		$edit  = (string) get_edit_post_link( $post_id );
		if ( in_array( $kit['status'], array( 'suspended', 'revoked' ), true ) ) {
			$text = 'suspended' === $kit['status']
				/* translators: %s: title of the page. */
				? __( 'Peerdby: the certificate of “%s” is suspended; the page no longer shows its certification.', 'peerdby' )
				/* translators: %s: title of the page. */
				: __( 'Peerdby: the certificate of “%s” is revoked; the page no longer shows its certification.', 'peerdby' );
			return esc_html( sprintf( $text, wp_strip_all_tags( $title ) ) )
				. ' <a href="' . esc_url( (string) $kit['verify_url'] ) . '">' . esc_html__( 'See the reason', 'peerdby' ) . '</a>';
		}
		$checked = is_string( $kit['check']['checked_at'] ) ? strtotime( $kit['check']['checked_at'] ) : false;
		$text    = sprintf(
			/* translators: 1: title of the page, 2: date of the check, 3: what the check found. */
			__( 'Peerdby: the last check of “%1$s”, on %2$s, failed: %3$s. Without a fix, its certificate may be suspended.', 'peerdby' ),
			wp_strip_all_tags( $title ),
			false === $checked ? '' : wp_date( (string) get_option( 'date_format' ), $checked ),
			State_View::outcome( (string) $kit['check']['outcome'] )
		);
		return esc_html( $text ) . ( '' === $edit ? '' : ' <a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit the page', 'peerdby' ) . '</a>' );
	}
}
