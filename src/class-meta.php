<?php
/**
 * Métadonnées d'une page liée.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Cinq métadonnées protégées (D-2). L'identifiant et la forme du badge s'écrivent par qui peut
 * modifier la page ; l'état, sa date et le drapeau ne s'écrivent que par le plugin (REQ-7.3) : leur
 * `auth_callback` refuse toujours, ce que respectent l'API REST, XML-RPC et l'écran des champs
 * personnalisés.
 */
final class Meta {

	public const CERTIFICATE_ID = '_peerdby_certificate_id';
	public const BADGE          = '_peerdby_badge';
	public const STATE          = '_peerdby_state';
	public const READ_AT        = '_peerdby_read_at';
	public const ALERT          = '_peerdby_alert';

	public const BADGE_FORMS = array( 'card', 'compact', 'simple', 'none' );

	/**
	 * Déclare les métadonnées pour les articles et les pages.
	 */
	public static function register(): void {
		foreach ( array( 'post', 'page' ) as $post_type ) {
			register_post_meta(
				$post_type,
				self::CERTIFICATE_ID,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => array( self::class, 'sanitize_certificate_id' ),
					'auth_callback'     => array( self::class, 'can_edit' ),
				)
			);
			register_post_meta(
				$post_type,
				self::BADGE,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => array( self::class, 'sanitize_badge' ),
					'auth_callback'     => array( self::class, 'can_edit' ),
				)
			);
			foreach ( array( self::STATE, self::READ_AT, self::ALERT ) as $key ) {
				register_post_meta(
					$post_type,
					$key,
					array(
						'single'        => true,
						'show_in_rest'  => false,
						'auth_callback' => '__return_false',
					)
				);
			}
		}
	}

	/**
	 * `auth_callback` des métadonnées que saisit l'éditeur.
	 *
	 * @param bool   $allowed  Valeur courante.
	 * @param string $meta_key Clé.
	 * @param int    $post_id  Page.
	 */
	public static function can_edit( $allowed, $meta_key, $post_id ): bool {
		return current_user_can( 'edit_post', (int) $post_id );
	}

	/**
	 * Nettoie l'identifiant : seule une forme canonique est gardée.
	 *
	 * @param mixed $value Valeur reçue.
	 */
	public static function sanitize_certificate_id( $value ): string {
		$id = is_string( $value ) ? Certificate_Id::parse( $value ) : null;
		return null === $id ? '' : $id;
	}

	/**
	 * Nettoie la forme du badge (liste fermée).
	 *
	 * @param mixed $value Valeur reçue.
	 */
	public static function sanitize_badge( $value ): string {
		return in_array( $value, self::BADGE_FORMS, true ) ? (string) $value : 'card';
	}

	/**
	 * L'identifiant lié à une page.
	 *
	 * @param int $post_id Page.
	 */
	public static function certificate_id( int $post_id ): ?string {
		$id = get_post_meta( $post_id, self::CERTIFICATE_ID, true );
		return is_string( $id ) && Certificate_Id::is_valid( $id ) ? $id : null;
	}

	/**
	 * La forme du badge choisie pour une page (REQ-3.3).
	 *
	 * @param int $post_id Page.
	 */
	public static function badge( int $post_id ): string {
		return self::sanitize_badge( get_post_meta( $post_id, self::BADGE, true ) );
	}

	/**
	 * Retire une métadonnée d'une page. Depuis WordPress 7.2, delete_post_meta() n'accepte qu'un identifiant positif :
	 * un identifiant nul ou négatif ne désigne aucune page, il n'y a donc rien à retirer.
	 *
	 * @param int    $post_id Page.
	 * @param string $key     Clé de la métadonnée.
	 */
	public static function delete( int $post_id, string $key ): void {
		if ( $post_id > 0 ) {
			delete_post_meta( $post_id, $key );
		}
	}
}
