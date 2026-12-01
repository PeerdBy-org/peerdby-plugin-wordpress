<?php
/**
 * Version Markdown d'une page liée.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Servie à l'adresse de la page suivie de `.md` quand le site l'active (D-6, REQ-4) : son titre, la
 * mention, puis son contenu. Seulement pour une page publique, avec un kit livrable ; jamais par
 * négociation sur `Accept`.
 */
final class Markdown {

	public const QUERY_VAR = 'peerdby_format';

	/**
	 * Branche la version Markdown.
	 */
	public static function register(): void {
		add_filter( 'query_vars', array( self::class, 'add_query_var' ) );
		// Avant la redirection canonique de WordPress (priorité 10), qui réécrirait l'adresse `.md`.
		add_action( 'template_redirect', array( self::class, 'maybe_serve' ), 1 );
	}

	/**
	 * Déclare le paramètre de requête des permaliens simples.
	 *
	 * @param mixed $vars Paramètres publics.
	 * @return mixed
	 */
	public static function add_query_var( $vars ) {
		if ( is_array( $vars ) ) {
			$vars[] = self::QUERY_VAR;
		}
		return $vars;
	}

	/**
	 * L'adresse de la version Markdown d'une page, ou `null` si elle n'en a pas.
	 *
	 * @param int $post_id Page.
	 */
	public static function url( int $post_id ): ?string {
		if ( ! Settings::markdown() ) {
			return null;
		}
		$page = State::page_url( $post_id );
		if ( null === $page ) {
			return null;
		}
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return add_query_arg( self::QUERY_VAR, 'md', $page );
		}
		return untrailingslashit( $page ) . '.md';
	}

	/**
	 * Sert la version Markdown si la requête la demande et si la page y a droit.
	 */
	public static function maybe_serve(): void {
		if ( ! Settings::markdown() ) {
			return;
		}
		$post_id = self::requested_post();
		if ( null === $post_id ) {
			return;
		}
		$markdown = self::build( $post_id );
		if ( null === $markdown ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Link: <' . esc_url_raw( (string) State::page_url( $post_id ) ) . '>; rel="canonical"', false );
		foreach ( Render::kit_headers( $post_id ) as $header ) {
			if ( 0 !== strpos( $header, 'Link:' ) ) {
				header( $header, false );
			}
		}
		// Markdown, served as text/markdown with nosniff: browsers never parse it as HTML, and an HTML escaping function
		// would corrupt it. Markdown_Converter escapes the text and fences each code block beyond its own backticks.
		echo $markdown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markdown, escaped by Markdown_Converter.
		exit;
	}

	/**
	 * Le texte Markdown d'une page qui y a droit (REQ-4.3), ou `null`.
	 *
	 * @param int $post_id Page.
	 */
	public static function build( int $post_id ): ?string {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || ! is_post_publicly_viewable( $post )
			|| post_password_required( $post ) || ! Settings::applies_to( $post->post_type ) ) {
			return null;
		}
		$kit = State::renderable( $post_id );
		if ( null === $kit ) {
			return null;
		}
		$page  = (string) State::page_url( $post_id );
		$title = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' );
		$body  = Markdown_Converter::convert( self::content_html( $post ), $page );

		return '# ' . Markdown_Converter::escape( $title ) . "\n\n"
			. Mention::markdown( Mention::byline( $kit ), $post->post_type ) . "\n\n"
			. ( '' === $body ? '' : $body . "\n" );
	}

	/**
	 * Le contenu de la page, rendu, sans les pièces du plugin.
	 *
	 * @param \WP_Post $post Page.
	 */
	private static function content_html( \WP_Post $post ): string {
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- contexte du rendu du contenu, rétabli ensuite.
		setup_postdata( $post );
		Render::suspend( true );
		$html = (string) apply_filters( 'the_content', get_the_content( null, false, $post ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- filtre du cœur.
		Render::suspend( false );
		wp_reset_postdata();
		return $html;
	}

	/**
	 * La page demandée en Markdown, ou `null`.
	 */
	public static function requested_post(): ?int {
		if ( 'md' === get_query_var( self::QUERY_VAR ) && is_singular() ) {
			return get_queried_object_id();
		}
		if ( ! is_404() ) {
			return null;
		}
		$request = isset( $GLOBALS['wp']->request ) ? (string) $GLOBALS['wp']->request : '';
		if ( 1 !== preg_match( '#^(.+)\.md$#', $request, $match ) ) {
			return null;
		}
		$post_id = url_to_postid( home_url( user_trailingslashit( $match[1] ) ) );
		return $post_id > 0 ? $post_id : null;
	}
}
