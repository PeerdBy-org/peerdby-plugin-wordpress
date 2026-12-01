<?php
/**
 * Lecture de la route publique du kit, de serveur à serveur.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Client de `GET /api/public/kit/{id}` (D-1, D-3).
 *
 * Délai court, TLS vérifié, aucune redirection suivie, réponse bornée en taille. Jamais appelé
 * pendant l'affichage d'une page.
 */
final class Api_Client {

	private const TIMEOUT = 8;

	private const MAX_BYTES = 262144;

	public const RESULT_OK           = 'ok';
	public const RESULT_NOT_MODIFIED = 'not_modified';
	public const RESULT_UNKNOWN      = 'unknown';
	public const RESULT_RATE_LIMITED = 'rate_limited';
	public const RESULT_FAILED       = 'failed';

	/**
	 * Lit le kit d'un certificat.
	 *
	 * @param string      $certificate_id Identifiant du certificat.
	 * @param string|null $page_url       Adresse canonique de la page, si elle est publiée.
	 * @param string|null $etag           ETag de la dernière lecture réussie pour la même adresse.
	 * @return array{result: string, body: mixed, etag: string|null, retry_after: int}
	 */
	public static function fetch_kit( string $certificate_id, ?string $page_url, ?string $etag ): array {
		$headers = array( 'Accept' => 'application/json' );
		if ( null !== $etag && '' !== $etag ) {
			$headers['If-None-Match'] = $etag;
		}
		$authorization = Origin::authorization();
		if ( null !== $authorization ) {
			$headers['Authorization'] = $authorization;
		}
		$args    = array(
			'timeout'             => self::TIMEOUT,
			'redirection'         => 0,
			'limit_response_size' => self::MAX_BYTES,
			'user-agent'          => 'Peerdby-WordPress/' . PEERDBY_PLUGIN_VERSION,
			'headers'             => $headers,
			'sslverify'           => true,
		);
		$ca_file = Origin::ca_file();
		if ( null !== $ca_file ) {
			$args['sslcertificates'] = $ca_file;
		}

		$response = wp_safe_remote_get( Origin::kit_url( $certificate_id, $page_url ), $args );
		if ( is_wp_error( $response ) ) {
			return self::result( self::RESULT_FAILED );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 304 === $code ) {
			return self::result( self::RESULT_NOT_MODIFIED, null, $etag );
		}
		if ( 429 === $code ) {
			$retry = (int) wp_remote_retrieve_header( $response, 'retry-after' );
			return self::result( self::RESULT_RATE_LIMITED, null, null, max( 60, min( $retry, DAY_IN_SECONDS ) ) );
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 404 === $code ) {
			// Le 404 de la route dit « certificat inconnu » ; tout autre 404 (route absente, bordure)
			// est une panne, pas une réponse.
			$error = is_array( $body ) && isset( $body['detail']['error'] ) ? $body['detail']['error'] : null;
			return self::result( 'certificate_not_found' === $error ? self::RESULT_UNKNOWN : self::RESULT_FAILED );
		}
		if ( 200 !== $code || ! is_array( $body ) ) {
			return self::result( self::RESULT_FAILED );
		}

		$new_etag = wp_remote_retrieve_header( $response, 'etag' );
		$new_etag = is_string( $new_etag ) && strlen( $new_etag ) <= 200 ? $new_etag : null;
		return self::result( self::RESULT_OK, $body, $new_etag );
	}

	/**
	 * Résultat uniforme d'une lecture.
	 *
	 * @param string      $result      Issue de la lecture.
	 * @param mixed       $body        Corps décodé (lecture réussie seulement).
	 * @param string|null $etag        ETag de la réponse.
	 * @param int         $retry_after Délai demandé par un `429`, en secondes.
	 * @return array{result: string, body: mixed, etag: string|null, retry_after: int}
	 */
	private static function result( string $result, $body = null, ?string $etag = null, int $retry_after = 0 ): array {
		return array(
			'result'      => $result,
			'body'        => $body,
			'etag'        => $etag,
			'retry_after' => $retry_after,
		);
	}
}
