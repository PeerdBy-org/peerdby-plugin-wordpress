<?php
/**
 * Réglages du site.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Une seule option, `peerdby_settings` : aucun réglage n'est nécessaire avant la première page liée
 * (REQ-1.6), d'où des défauts complets.
 */
final class Settings {

	public const OPTION = 'peerdby_settings';

	/**
	 * Les réglages, défauts compris.
	 *
	 * @return array{post_types: string[], default_positions: bool, markdown: bool}
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Types de contenu auxquels le plugin s'applique (REQ-1.1).
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		return self::all()['post_types'];
	}

	/**
	 * Le plugin s'applique-t-il à ce type de contenu ?
	 *
	 * @param string $post_type Type de contenu.
	 */
	public static function applies_to( string $post_type ): bool {
		return in_array( $post_type, self::post_types(), true );
	}

	/**
	 * Positions par défaut de la mention et du badge allumées (REQ-3.2) ?
	 */
	public static function default_positions(): bool {
		return self::all()['default_positions'];
	}

	/**
	 * Version Markdown allumée (REQ-4.5) ?
	 */
	public static function markdown(): bool {
		return self::all()['markdown'];
	}

	/**
	 * Nettoie une valeur de l'option.
	 *
	 * @param mixed $value Valeur reçue.
	 * @return array{post_types: string[], default_positions: bool, markdown: bool}
	 */
	public static function sanitize( $value ): array {
		$value      = is_array( $value ) ? $value : array();
		$post_types = array( 'post', 'page' );
		if ( isset( $value['post_types'] ) && is_array( $value['post_types'] ) ) {
			$post_types = array_values( array_intersect( array( 'post', 'page' ), $value['post_types'] ) );
		}
		return array(
			'post_types'        => $post_types,
			'default_positions' => ! isset( $value['default_positions'] ) || (bool) $value['default_positions'],
			'markdown'          => ! empty( $value['markdown'] ),
		);
	}
}
