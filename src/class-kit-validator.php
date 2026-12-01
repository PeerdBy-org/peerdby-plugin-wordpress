<?php
/**
 * Contrôle d'une réponse de la route publique du kit.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Les réponses du Registry sont des entrées non fiables (D-1) : chaque champ est vérifié, et une
 * réponse invalide est traitée comme une panne.
 */
final class Kit_Validator {

	public const STATUSES = array( 'active', 'pending_url', 'suspended', 'revoked' );

	public const OUTCOMES = array( 'found', 'redirected', 'modified', 'unreadable', 'none' );

	public const REASONS = array( 'suspended', 'revoked', 'unavailable' );

	public const ADDRESSES = array( 'same', 'other', 'none' );

	private const MAX_URL = 2048;

	private const MAX_TEXT = 500;

	private const MAX_JSONLD_BYTES = 65536;

	/**
	 * Le kit validé et normalisé, ou `null` si la réponse ne tient pas.
	 *
	 * @param mixed  $data           Corps décodé de la réponse.
	 * @param string $certificate_id Identifiant demandé.
	 * @return array<string, mixed>|null
	 */
	public static function validate( $data, string $certificate_id ): ?array {
		if ( ! is_array( $data ) || ( $data['cert_id'] ?? null ) !== $certificate_id ) {
			return null;
		}
		$status = $data['status'] ?? null;
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return null;
		}
		$verify_url = $data['verify_url'] ?? null;
		if ( ! self::is_origin_url( $verify_url ) ) {
			return null;
		}
		$address = $data['address'] ?? null;
		if ( null !== $address && ! in_array( $address, self::ADDRESSES, true ) ) {
			return null;
		}
		$reason = $data['reason'] ?? null;
		if ( null !== $reason && ! in_array( $reason, self::REASONS, true ) ) {
			return null;
		}
		$attached = $data['attached_url'] ?? null;
		if ( null !== $attached && ! self::is_web_url( $attached ) ) {
			return null;
		}
		$check = self::check( $data['check'] ?? null );
		if ( null === $check ) {
			return null;
		}
		$byline = null;
		if ( null !== ( $data['byline'] ?? null ) ) {
			$byline = self::byline( $data['byline'], (string) $verify_url );
			if ( null === $byline ) {
				return null;
			}
		}
		$jsonld = null;
		if ( null !== ( $data['jsonld'] ?? null ) ) {
			$jsonld = self::jsonld( $data['jsonld'] );
			if ( null === $jsonld ) {
				return null;
			}
		}

		return array(
			'status'       => $status,
			'verify_url'   => $verify_url,
			'attached_url' => $attached,
			'address'      => $address,
			'byline'       => $byline,
			'jsonld'       => $jsonld,
			'check'        => $check,
			'reason'       => $reason,
		);
	}

	/**
	 * Les six champs de la mention.
	 *
	 * @param mixed  $byline     Mention reçue.
	 * @param string $verify_url URL de vérification du certificat.
	 * @return array<string, string|null>|null
	 */
	private static function byline( $byline, string $verify_url ): ?array {
		if ( ! is_array( $byline ) || ( $byline['verify_url'] ?? null ) !== $verify_url ) {
			return null;
		}
		$name = $byline['expert_name'] ?? null;
		if ( ! self::is_text( $name ) || '' === trim( (string) $name ) ) {
			return null;
		}
		$out = array(
			'expert_name' => (string) $name,
			'verify_url'  => $verify_url,
		);
		foreach ( array( 'job_title', 'institution', 'comment_excerpt' ) as $field ) {
			$value = $byline[ $field ] ?? null;
			if ( null !== $value && ! self::is_text( $value ) ) {
				return null;
			}
			$out[ $field ] = null === $value ? null : (string) $value;
		}
		$certified_at = $byline['certified_at'] ?? null;
		if ( null !== $certified_at && ! self::is_datetime( $certified_at ) ) {
			return null;
		}
		$out['certified_at'] = $certified_at;
		return $out;
	}

	/**
	 * L'issue du dernier contrôle.
	 *
	 * @param mixed $check Issue reçue.
	 * @return array{outcome: string, checked_at: string|null}|null
	 */
	private static function check( $check ): ?array {
		if ( ! is_array( $check ) || ! in_array( $check['outcome'] ?? null, self::OUTCOMES, true ) ) {
			return null;
		}
		$checked_at = $check['checked_at'] ?? null;
		if ( null !== $checked_at && ! self::is_datetime( $checked_at ) ) {
			return null;
		}
		return array(
			'outcome'    => (string) $check['outcome'],
			'checked_at' => $checked_at,
		);
	}

	/**
	 * Le JSON-LD : un objet `@graph`, borné en taille.
	 *
	 * @param mixed $jsonld JSON-LD reçu.
	 * @return array<string, mixed>|null
	 */
	private static function jsonld( $jsonld ): ?array {
		if ( ! is_array( $jsonld ) || ! isset( $jsonld['@context'] ) || ! isset( $jsonld['@graph'] )
			|| ! is_array( $jsonld['@graph'] ) || array() === $jsonld['@graph'] ) {
			return null;
		}
		$encoded = wp_json_encode( $jsonld );
		if ( false === $encoded || strlen( $encoded ) > self::MAX_JSONLD_BYTES ) {
			return null;
		}
		return $jsonld;
	}

	/**
	 * Une adresse `https` de l'origine visée, sans blanc ni caractère de contrôle.
	 *
	 * @param mixed $url Adresse reçue.
	 */
	private static function is_origin_url( $url ): bool {
		return self::is_web_url( $url ) && Origin::owns( (string) $url );
	}

	/**
	 * Une adresse `http(s)` absolue, sans blanc ni caractère de contrôle.
	 *
	 * @param mixed $url Adresse reçue.
	 */
	private static function is_web_url( $url ): bool {
		return is_string( $url ) && strlen( $url ) <= self::MAX_URL
			&& 1 === preg_match( '#^https?://[^\s\x00-\x1f\x7f]+$#i', $url );
	}

	/**
	 * Un texte court, sans caractère de contrôle.
	 *
	 * @param mixed $value Valeur reçue.
	 */
	private static function is_text( $value ): bool {
		return is_string( $value ) && mb_strlen( $value ) <= self::MAX_TEXT
			&& 0 === preg_match( '/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value );
	}

	/**
	 * Une date ISO 8601.
	 *
	 * @param mixed $value Valeur reçue.
	 */
	private static function is_datetime( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 40
			&& 1 === preg_match( '/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/', $value );
	}
}
