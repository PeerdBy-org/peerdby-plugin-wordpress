<?php
/**
 * Routes REST du plugin, pour la méta-boîte.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress\Admin;

use Peerdby\WordPress\Certificate_Id;
use Peerdby\WordPress\Meta;
use Peerdby\WordPress\Scheduler;
use Peerdby\WordPress\Settings;
use Peerdby\WordPress\State;

defined( 'ABSPATH' ) || exit;

/**
 * `peerdby/v1` : lire l'état d'une page, la lier à un certificat, choisir la forme du badge.
 *
 * Réservées à qui peut modifier la page (`edit_post`), et limitées par personne.
 */
final class Rest {

	public const NAMESPACE = 'peerdby/v1';

	private const PER_MINUTE = 30;

	/**
	 * Déclare les routes.
	 */
	public static function register(): void {
		$post_arg = array(
			'id' => array(
				'type'     => 'integer',
				'required' => true,
				'minimum'  => 1,
			),
		);
		register_rest_route(
			self::NAMESPACE,
			'/posts/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'read' ),
				'permission_callback' => array( self::class, 'can_edit' ),
				'args'                => $post_arg,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/posts/(?P<id>\d+)/certificate',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'link' ),
				'permission_callback' => array( self::class, 'can_edit' ),
				'args'                => $post_arg + array(
					'input' => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 2048,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/posts/(?P<id>\d+)/badge',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'badge' ),
				'permission_callback' => array( self::class, 'can_edit' ),
				'args'                => $post_arg + array(
					'form' => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => Meta::BADGE_FORMS,
					),
				),
			)
		);
	}

	/**
	 * Seule une personne qui peut modifier la page, d'un type retenu, sous la limite par personne.
	 *
	 * @param \WP_REST_Request $request Requête.
	 * @return bool|\WP_Error
	 */
	public static function can_edit( $request ) {
		$post_id = (int) $request['id'];
		$type    = get_post_type( $post_id );
		if ( false === $type || ! Settings::applies_to( $type ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return false;
		}
		return self::within_limit();
	}

	/**
	 * Relit l'état d'une page (ouverture de l'écran d'édition).
	 *
	 * @param \WP_REST_Request $request Requête.
	 */
	public static function read( $request ): \WP_REST_Response {
		$post_id = (int) $request['id'];
		if ( null !== Meta::certificate_id( $post_id ) ) {
			Scheduler::ensure();
			State::refresh( $post_id, true );
		}
		return new \WP_REST_Response( State_View::build( $post_id ) );
	}

	/**
	 * Lie une page à un certificat, ou la délie (saisie vide).
	 *
	 * @param \WP_REST_Request $request Requête.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function link( $request ) {
		$post_id = (int) $request['id'];
		$input   = trim( (string) $request['input'] );
		if ( '' === $input ) {
			delete_post_meta( $post_id, Meta::CERTIFICATE_ID );
			State::clear( $post_id );
			return new \WP_REST_Response( State_View::build( $post_id ) );
		}
		$certificate_id = Certificate_Id::parse( $input );
		if ( null === $certificate_id ) {
			return new \WP_Error(
				'peerdby_invalid_id',
				__( 'This is not a Peerdby certificate identifier. It reads CERT-, the year, a dash, then 12 lowercase letters and digits.', 'peerdby' ),
				array( 'status' => 400 )
			);
		}
		update_post_meta( $post_id, Meta::CERTIFICATE_ID, $certificate_id );
		Scheduler::ensure();
		State::refresh( $post_id, true );
		return new \WP_REST_Response( State_View::build( $post_id ) );
	}

	/**
	 * Choisit la forme du badge d'une page.
	 *
	 * @param \WP_REST_Request $request Requête.
	 */
	public static function badge( $request ): \WP_REST_Response {
		$post_id = (int) $request['id'];
		update_post_meta( $post_id, Meta::BADGE, Meta::sanitize_badge( $request['form'] ) );
		clean_post_cache( $post_id );
		return new \WP_REST_Response( State_View::build( $post_id ) );
	}

	/**
	 * Limite par personne : chaque lecture peut appeler Peerdby.
	 *
	 * @return bool|\WP_Error
	 */
	private static function within_limit() {
		$key   = 'peerdby_rest_' . get_current_user_id();
		$count = (int) get_transient( $key );
		if ( $count >= self::PER_MINUTE ) {
			return new \WP_Error(
				'peerdby_too_many_requests',
				__( 'Too many requests: try again in a minute.', 'peerdby' ),
				array( 'status' => 429 )
			);
		}
		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
		return true;
	}
}
