<?php
/**
 * Origine Peerdby visée par le plugin : la production, ou une recette configurée.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Production par défaut ; recette par des constantes de `wp-config.php`, hors de toute interface (REQ-8) :
 *
 * - `PEERDBY_ORIGIN` : une origine `https` (schéma, hôte, port) ;
 * - `PEERDBY_HTTP_AUTH` : `identifiant:mot de passe` HTTP Basic, ignorée sans `PEERDBY_ORIGIN` ;
 * - `PEERDBY_CA_FILE` : en développement local, le fichier de l'autorité de certification.
 */
final class Origin {

	public const PRODUCTION = 'https://www.peerdby.com';

	/**
	 * L'origine visée, sans barre finale.
	 */
	public static function get(): string {
		$configured = self::configured();
		return null !== $configured ? $configured : self::PRODUCTION;
	}

	/**
	 * Le plugin vise-t-il la production ?
	 */
	public static function is_production(): bool {
		return self::PRODUCTION === self::get();
	}

	/**
	 * L'origine de recette, si la constante est définie et bien formée.
	 *
	 * Seuls le schéma `https`, l'hôte et le port sont admis : ni chemin, ni requête, ni identifiants.
	 */
	public static function configured(): ?string {
		if ( ! defined( 'PEERDBY_ORIGIN' ) ) {
			return null;
		}
		$value = constant( 'PEERDBY_ORIGIN' );
		return is_string( $value ) ? self::parse( $value ) : null;
	}

	/**
	 * Une origine `https` bien formée (schéma, hôte, port), ou `null`.
	 *
	 * @param string $value Valeur de la constante.
	 */
	public static function parse( string $value ): ?string {
		if ( '' === $value ) {
			return null;
		}
		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) ) {
			return null;
		}
		$host = strtolower( (string) ( $parts['host'] ?? '' ) );
		if ( '' === $host || ! preg_match( '/^[a-z0-9.-]+$/', $host ) ) {
			return null;
		}
		foreach ( array( 'user', 'pass', 'query', 'fragment' ) as $forbidden ) {
			if ( isset( $parts[ $forbidden ] ) ) {
				return null;
			}
		}
		if ( isset( $parts['path'] ) && '' !== $parts['path'] && '/' !== $parts['path'] ) {
			return null;
		}
		$port = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
		return 'https://' . $host . $port;
	}

	/**
	 * L'hôte de l'origine visée.
	 */
	public static function host(): string {
		return (string) wp_parse_url( self::get(), PHP_URL_HOST );
	}

	/**
	 * L'en-tête `Authorization` de la recette, s'il y a lieu.
	 */
	public static function authorization(): ?string {
		if ( null === self::configured() || ! defined( 'PEERDBY_HTTP_AUTH' ) ) {
			return null;
		}
		$credentials = constant( 'PEERDBY_HTTP_AUTH' );
		if ( ! is_string( $credentials ) || false === strpos( $credentials, ':' ) ) {
			return null;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- encodage imposé par HTTP Basic.
		return 'Basic ' . base64_encode( $credentials );
	}

	/**
	 * Le fichier de l'autorité de certification du développement local, s'il est lisible.
	 */
	public static function ca_file(): ?string {
		if ( null === self::configured() || ! defined( 'PEERDBY_CA_FILE' ) ) {
			return null;
		}
		$file = constant( 'PEERDBY_CA_FILE' );
		return is_string( $file ) && '' !== $file && is_readable( $file ) ? $file : null;
	}

	/**
	 * L'adresse appartient-elle à l'origine visée ?
	 *
	 * @param string $url Adresse à contrôler.
	 */
	public static function owns( string $url ): bool {
		return 0 === strpos( $url, self::get() . '/' );
	}

	/**
	 * L'adresse de la route publique du kit pour un certificat.
	 *
	 * @param string      $certificate_id Identifiant du certificat.
	 * @param string|null $page_url       Adresse canonique de la page, si elle est publiée.
	 */
	public static function kit_url( string $certificate_id, ?string $page_url ): string {
		$url = self::get() . '/api/public/kit/' . rawurlencode( $certificate_id );
		return null === $page_url ? $url : add_query_arg( 'url', rawurlencode( $page_url ), $url );
	}

	/**
	 * La page du certificat dans l'espace éditeur de Peerdby.
	 *
	 * @param string $certificate_id Identifiant du certificat.
	 */
	public static function certificate_page( string $certificate_id ): string {
		return self::get() . '/app/editor/' . rawurlencode( $certificate_id );
	}

	/**
	 * Ouvre la fonction de requête « sûre » de WordPress à la seule origine de recette (développement
	 * local : adresse locale, port hors de 80, 443 et 8080), pour les seules requêtes du plugin.
	 */
	public static function register_http_filters(): void {
		if ( null === self::configured() ) {
			return;
		}
		add_filter( 'http_request_host_is_external', array( self::class, 'filter_host_is_external' ), 10, 3 );
		add_filter( 'http_allowed_safe_ports', array( self::class, 'filter_allowed_safe_ports' ), 10, 3 );
	}

	/**
	 * Filtre `http_request_host_is_external`.
	 *
	 * @param bool   $external Valeur courante.
	 * @param string $host     Hôte de la requête.
	 * @param string $url      Adresse de la requête.
	 */
	public static function filter_host_is_external( $external, $host, $url ): bool {
		if ( is_string( $host ) && is_string( $url ) && self::host() === strtolower( $host ) && self::owns( $url ) ) {
			return true;
		}
		return (bool) $external;
	}

	/**
	 * Filtre `http_allowed_safe_ports`.
	 *
	 * @param int[]  $ports Ports admis.
	 * @param string $host  Hôte de la requête.
	 * @param string $url   Adresse de la requête.
	 * @return int[]
	 */
	public static function filter_allowed_safe_ports( $ports, $host, $url ): array {
		$ports = is_array( $ports ) ? $ports : array();
		$port  = wp_parse_url( self::get(), PHP_URL_PORT );
		if ( is_int( $port ) && is_string( $host ) && is_string( $url )
			&& self::host() === strtolower( $host ) && self::owns( $url ) ) {
			$ports[] = $port;
		}
		return $ports;
	}
}
