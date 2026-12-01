<?php
/**
 * Réponses simulées de la route publique du kit.
 *
 * @package Peerdby
 */

/**
 * Fabrique de kits et Registry simulé par `pre_http_request`.
 */
final class Kit_Fixture {

	public const CERT = 'CERT-2026-abcdef123456';

	/**
	 * Requêtes reçues par le Registry simulé : adresse et arguments.
	 *
	 * @var array<int, array{url: string, args: array<string, mixed>}>
	 */
	public static $requests = array();

	/**
	 * Un kit valide, modifié par `$over`.
	 *
	 * @param array<string, mixed> $over Champs remplacés (récursivement).
	 * @param string               $page Adresse de la page.
	 * @return array<string, mixed>
	 */
	public static function kit( array $over = array(), string $page = 'http://example.org/?p=1' ): array {
		$verify = 'https://www.peerdby.com/app/verify/' . self::CERT;
		$kit    = array(
			'cert_id'      => self::CERT,
			'status'       => 'active',
			'verify_url'   => $verify,
			'attached_url' => $page,
			'address'      => 'same',
			'byline'       => array(
				'expert_name'     => 'Dr Marie Dupont',
				'job_title'       => 'Cardiologue',
				'institution'     => 'Hôpital Saint-Louis',
				'certified_at'    => '2026-11-26T16:30:00Z',
				'comment_excerpt' => 'Un texte juste.',
				'verify_url'      => $verify,
			),
			'jsonld'       => array(
				'@context' => 'https://schema.org',
				'@graph'   => array(
					array(
						'@type' => 'WebPage',
						'@id'   => $page . '#peerdby-review',
						'url'   => $page,
					),
				),
			),
			'check'        => array(
				'outcome'    => 'found',
				'checked_at' => '2026-11-30T10:00:00Z',
			),
			'reason'       => null,
		);
		foreach ( $over as $key => $value ) {
			// La mention et l'issue se complètent champ par champ ; le reste se remplace en entier.
			$kit[ $key ] = in_array( $key, array( 'byline', 'check' ), true ) && is_array( $value ) && is_array( $kit[ $key ] )
				? array_replace( $kit[ $key ], $value )
				: $value;
		}
		return $kit;
	}

	/**
	 * Le Registry simulé répond `$code`, avec `$body` en JSON.
	 *
	 * @param int                   $code    Statut HTTP.
	 * @param mixed                 $body    Corps (encodé en JSON s'il n'est pas une chaîne).
	 * @param array<string, string> $headers En-têtes, en minuscules.
	 */
	public static function respond( int $code, $body = null, array $headers = array() ): void {
		self::$requests = array();
		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( $code, $body, $headers ) {
				self::$requests[] = array(
					'url'  => (string) $url,
					'args' => (array) $args,
				);
				return array(
					'headers'  => $headers,
					'body'     => is_string( $body ) ? $body : (string) wp_json_encode( $body ),
					'response' => array(
						'code'    => $code,
						'message' => '',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);
	}

	/**
	 * Aucun réseau : toute requête échoue, et reste comptée.
	 */
	public static function offline(): void {
		self::$requests = array();
		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) {
				self::$requests[] = array(
					'url'  => (string) $url,
					'args' => (array) $args,
				);
				return new WP_Error( 'peerdby_offline', 'Réseau coupé pendant les tests.' );
			},
			10,
			3
		);
	}

	/**
	 * Une page publiée, liée au certificat de la fabrique.
	 *
	 * @param string $post_type Type de contenu.
	 * @param string $content   Contenu.
	 */
	public static function linked_post( string $post_type = 'post', string $content = '<p>Le texte certifié.</p>' ): int {
		$post_id = (int) wp_insert_post(
			array(
				'post_type'    => $post_type,
				'post_status'  => 'publish',
				'post_title'   => 'Un article certifié',
				'post_content' => $content,
			)
		);
		update_post_meta( $post_id, '_peerdby_certificate_id', self::CERT );
		return $post_id;
	}

	/**
	 * Lie une page et y lit un kit (Registry simulé).
	 *
	 * @param int                  $post_id Page.
	 * @param array<string, mixed> $over    Champs du kit remplacés.
	 */
	public static function read( int $post_id, array $over = array() ): void {
		self::respond( 200, self::kit( $over, (string) get_permalink( $post_id ) ), array( 'etag' => '"v1"' ) );
		\Peerdby\WordPress\State::refresh( $post_id, true );
	}
}
