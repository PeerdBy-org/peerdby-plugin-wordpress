<?php
/**
 * Identifiant d'un certificat Peerdby.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Forme et extraction de l'identifiant `CERT-AAAA-` suivi de 12 caractères (REQ-1.3).
 */
final class Certificate_Id {

	private const EXACT = '/^CERT-[0-9]{4}-[a-z0-9]{12}$/';

	private const ANYWHERE = '/(?<![A-Za-z0-9])CERT-([0-9]{4})-([A-Za-z0-9]{12})(?![A-Za-z0-9])/i';

	/**
	 * L'identifiant a-t-il exactement la forme canonique ?
	 *
	 * @param string $value Valeur à contrôler.
	 */
	public static function is_valid( string $value ): bool {
		return 1 === preg_match( self::EXACT, $value );
	}

	/**
	 * Extrait l'identifiant d'une saisie : l'identifiant lui-même, ou le lien de vérification collé.
	 *
	 * Le lien n'est jamais chargé : seul son texte est lu. Une saisie qui porte deux identifiants
	 * différents est refusée.
	 *
	 * @param string $input Saisie de l'éditeur.
	 * @return string|null L'identifiant canonique, ou `null` si la saisie n'en porte pas un seul.
	 */
	public static function parse( string $input ): ?string {
		$input = trim( $input );
		if ( '' === $input || strlen( $input ) > 2048 ) {
			return null;
		}
		if ( ! preg_match_all( self::ANYWHERE, $input, $matches, PREG_SET_ORDER ) ) {
			return null;
		}
		$found = array();
		foreach ( $matches as $match ) {
			$found[ 'CERT-' . $match[1] . '-' . strtolower( $match[2] ) ] = true;
		}
		if ( 1 !== count( $found ) ) {
			return null;
		}
		$id = (string) array_key_first( $found );
		return self::is_valid( $id ) ? $id : null;
	}
}
