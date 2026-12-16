<?php
/**
 * Ce que le plugin pose sur la page d'une page liée.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Mention, JSON-LD, en-têtes HTTP et badge (D-4, D-5, REQ-2, REQ-3).
 *
 * Rien ne se lit au réseau ici : tout vient de l'état conservé (REQ-2.5). Chaque pièce porte son
 * propre repère de rendu, pour n'être jamais posée deux fois.
 */
final class Render {

	public const BADGE_HANDLE = 'peerdby-badge';

	/**
	 * Rendu suspendu (conversion Markdown du contenu, qui ne doit pas recevoir les pièces).
	 *
	 * @var bool
	 */
	private static $suspended = false;

	/**
	 * Pièces déjà posées dans la requête courante.
	 *
	 * @var array<string, bool>
	 */
	private static $rendered = array();

	/**
	 * URL de vérification donnée à `badge.js` par `data-verify`.
	 *
	 * @var string|null
	 */
	private static $badge_verify_url = null;

	/**
	 * Page dont l'éditeur de blocs demande le rendu d'un bloc Peerdby, le temps de cette requête REST ; 0 sinon.
	 *
	 * @var int
	 */
	private static $preview = 0;

	/**
	 * Routes REST du rendu serveur des blocs Peerdby, celles qu'appelle l'éditeur.
	 */
	private const PREVIEW_ROUTES = array( '/wp/v2/block-renderer/peerdby/badge', '/wp/v2/block-renderer/peerdby/mention' );

	/**
	 * Feuille des détails de la certification.
	 */
	public const STYLE_HANDLE = 'peerdby-certification';

	/**
	 * Branche le rendu.
	 */
	public static function register(): void {
		add_filter( 'the_content', array( self::class, 'filter_content' ), 20 );
		add_action( 'template_redirect', array( self::class, 'send_headers' ) );
		add_action( 'wp_head', array( self::class, 'print_markdown_alternate' ) );
		add_action( 'wp_footer', array( self::class, 'print_jsonld' ), 20 );
		add_filter( 'script_loader_tag', array( self::class, 'filter_badge_tag' ), 10, 2 );
		add_shortcode( 'peerdby_mention', array( self::class, 'shortcode_mention' ) );
		add_shortcode( 'peerdby_badge', array( self::class, 'shortcode_badge' ) );
		add_filter( 'rest_request_before_callbacks', array( self::class, 'start_preview' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( self::class, 'end_preview' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue_style' ) );
	}

	/**
	 * La feuille des détails de la certification. Enregistrée avant les blocs : le bloc de la mention la déclare
	 * (`block.json`), pour la page et pour le canevas de l'éditeur.
	 */
	public static function register_style(): void {
		wp_register_style(
			self::STYLE_HANDLE,
			plugins_url( 'assets/certification.css', PEERDBY_PLUGIN_FILE ),
			array(),
			// L'empreinte, et non la version du plugin : un navigateur ne garde pas l'ancienne feuille d'une archive refaite.
			(string) hash_file( 'crc32b', PEERDBY_PLUGIN_DIR . 'assets/certification.css' )
		);
	}

	/**
	 * Dans l'en-tête de la page certifiée, avant le contenu : les détails n'y apparaissent jamais sans leur présentation.
	 */
	public static function enqueue_style(): void {
		$post_id = self::target();
		if ( null !== $post_id && self::expects_pieces( $post_id ) ) {
			wp_enqueue_style( self::STYLE_HANDLE );
		}
	}

	/**
	 * Note la page dont l'éditeur demande le rendu d'un bloc Peerdby (REQ-3.4).
	 *
	 * @param mixed $response Réponse en préparation.
	 * @param mixed $handler  Gestionnaire de la route.
	 * @param mixed $request  Requête.
	 * @return mixed
	 */
	public static function start_preview( $response, $handler, $request ) {
		unset( $handler );
		if ( $request instanceof \WP_REST_Request && in_array( $request->get_route(), self::PREVIEW_ROUTES, true ) ) {
			self::$preview = (int) $request->get_param( 'post_id' );
		}
		return $response;
	}

	/**
	 * La requête REST est finie : plus d'aperçu en cours.
	 *
	 * @param mixed $response Réponse.
	 * @return mixed
	 */
	public static function end_preview( $response ) {
		self::$preview = 0;
		return $response;
	}

	/**
	 * Suspend ou reprend le rendu.
	 *
	 * @param bool $suspended Suspendre ?
	 */
	public static function suspend( bool $suspended ): void {
		self::$suspended = $suspended;
	}

	/**
	 * Oublie les pièces posées (requêtes successives des tests).
	 */
	public static function reset(): void {
		self::$rendered         = array();
		self::$badge_verify_url = null;
	}

	/**
	 * La page liée affichée par la requête principale, ou `null` (REQ-2.4) : jamais dans
	 * l'administration, un flux, une réponse de l'API REST, un extrait ou une liste.
	 */
	public static function target(): ?int {
		if ( self::$suspended || is_admin() || is_feed() || is_embed() || wp_is_serving_rest_request()
			|| doing_filter( 'get_the_excerpt' ) || ! is_singular() ) {
			return null;
		}
		$post_id = get_queried_object_id();
		$post    = $post_id > 0 ? get_post( $post_id ) : null;
		// Une page protégée par mot de passe ne montre pas le contenu certifié : rien ne s'y pose avant le déverrouillage.
		if ( ! $post instanceof \WP_Post || ! Settings::applies_to( $post->post_type ) || post_password_required( $post ) ) {
			return null;
		}
		return null === Meta::certificate_id( $post_id ) ? null : $post_id;
	}

	/**
	 * Une pièce visible sera-t-elle posée sur la page ? Lu avant le contenu (l'en-tête de la page, où les extensions SEO
	 * impriment leur graphe), d'après les positions par défaut, les blocs et les codes courts du contenu. Un bloc placé par
	 * le gabarit du thème n'est pas vu : la page reste alors sans liaison au graphe SEO, et son bloc JSON-LD n'y change rien.
	 *
	 * @param int $post_id Page.
	 */
	public static function expects_pieces( int $post_id ): bool {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || null === State::renderable( $post_id ) ) {
			return false;
		}
		return Settings::default_positions() || self::places( $post, 'badge' ) || self::places( $post, 'mention' );
	}

	/**
	 * Le contenu place-t-il cette pièce, par son bloc ou son code court ?
	 *
	 * @param \WP_Post $post  Page.
	 * @param string   $piece `badge` ou `mention`.
	 */
	private static function places( \WP_Post $post, string $piece ): bool {
		return has_block( 'peerdby/' . $piece, $post ) || has_shortcode( $post->post_content, 'peerdby_' . $piece );
	}

	/**
	 * Position par défaut : le badge et ses détails en fin de contenu (REQ-3.2, décision du 01/12).
	 *
	 * @param mixed $content Contenu.
	 * @return mixed
	 */
	public static function filter_content( $content ) {
		if ( ! is_string( $content ) || ! in_the_loop() || ! is_main_query() || ! Settings::default_positions() ) {
			return $content;
		}
		$post_id = self::target();
		if ( null === $post_id || get_the_ID() !== $post_id ) {
			return $content;
		}
		return $content . self::certification( $post_id );
	}

	/**
	 * Rendu du bloc « Badge Peerdby » et du code court `[peerdby_badge]` : le badge et ses détails, là où ils sont placés.
	 */
	public static function block_badge(): string {
		$post_id = self::target();
		if ( null === $post_id ) {
			return self::editor_details();
		}
		return get_the_ID() === $post_id ? self::certification( $post_id ) : '';
	}

	/**
	 * Rendu du bloc « Mention Peerdby » et du code court `[peerdby_mention]`, gardés pour les pages qui les portent : le
	 * badge et ses détails, sauf si le contenu place aussi le badge, que les détails suivent partout.
	 */
	public static function block_mention(): string {
		$post_id = self::target();
		if ( null === $post_id ) {
			return self::editor_details();
		}
		$post = get_post( $post_id );
		if ( get_the_ID() !== $post_id || ! $post instanceof \WP_Post || self::places( $post, 'badge' ) ) {
			return '';
		}
		return self::certification( $post_id );
	}

	/**
	 * Les détails dans l'éditeur de blocs : le rendu serveur d'un bloc Peerdby, sur sa seule route, pour la page en cours
	 * d'édition, que WordPress ne sert qu'à qui peut la modifier (vérifié ici aussi). Le badge, dessiné par `badge.js` sur la
	 * page publiée, y reste un aperçu fixe. Rien n'est marqué posé, et le reste de l'API REST n'en reçoit rien (REQ-2.4,
	 * REQ-3.4).
	 */
	private static function editor_details(): string {
		$post = get_post();
		if ( 0 === self::$preview || ! $post instanceof \WP_Post || self::$preview !== $post->ID
			|| ! current_user_can( 'edit_post', $post->ID ) ) {
			return '';
		}
		$kit = State::renderable( $post->ID );
		if ( null === $kit ) {
			return '';
		}
		return '<div class="peerdby-badge">'
			. Mention::html( Mention::byline( $kit ), $post->post_type, (string) Meta::certificate_id( $post->ID ) ) . '</div>';
	}

	/**
	 * Code court `[peerdby_mention]`.
	 */
	public static function shortcode_mention(): string {
		return self::block_mention();
	}

	/**
	 * Code court `[peerdby_badge]`.
	 */
	public static function shortcode_badge(): string {
		return self::block_badge();
	}

	/**
	 * Le badge et ses détails, une seule fois par requête (REQ-5, décision du 01/12). Le conteneur `.peerdby-badge` porte l'ancrage de `badge.js`, qui insère le badge juste devant lui,
	 * dans le conteneur, puis les détails de la certification, repliés et centrés sous le badge. Ils se suivent donc où que
	 * le conteneur soit placé. Sans badge (certificat en attente de rattachement, ou « aucun badge »), les détails seuls.
	 *
	 * @param int $post_id Page.
	 */
	public static function certification( int $post_id ): string {
		$kit = State::renderable( $post_id );
		if ( null === $kit || isset( self::$rendered['certification'] ) ) {
			return '';
		}
		self::$rendered['certification'] = true;
		$post                            = get_post( $post_id );
		$certificate_id                  = (string) Meta::certificate_id( $post_id );
		return '<div class="peerdby-badge">' . self::anchor( $post_id, $kit, $certificate_id )
			. Mention::html( Mention::byline( $kit ), $post instanceof \WP_Post ? $post->post_type : 'post', $certificate_id ) . '</div>';
	}

	/**
	 * L'ancrage du badge, pour un certificat rattaché dont la page veut un badge (REQ-5.2). Il porte le lien de vérification
	 * dans un `<noscript>` ; `badge.js` insère le badge devant lui.
	 *
	 * @param int                  $post_id        Page.
	 * @param array<string, mixed> $kit            Kit posable.
	 * @param string               $certificate_id Identifiant du certificat.
	 */
	private static function anchor( int $post_id, array $kit, string $certificate_id ): string {
		$form = Meta::badge( $post_id );
		if ( 'active' !== $kit['status'] || 'none' === $form ) {
			return '';
		}
		self::$badge_verify_url = (string) $kit['verify_url'];
		wp_enqueue_script(
			self::BADGE_HANDLE,
			plugins_url( 'assets/badge.js', PEERDBY_PLUGIN_FILE ),
			array(),
			PEERDBY_PLUGIN_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		return '<div data-peerdby-badge data-cert="' . esc_attr( $certificate_id ) . '" data-variant="' . esc_attr( $form )
			. '"><noscript><a href="' . esc_url( self::$badge_verify_url )
			. '" target="_blank" rel="noopener">Vérifier ce certificat sur Peerdby</a></noscript></div>';
	}

	/**
	 * Donne à `badge.js` l'origine de Peerdby par `data-verify` (D-4).
	 *
	 * @param mixed $tag    Balise.
	 * @param mixed $handle Poignée.
	 * @return mixed
	 */
	public static function filter_badge_tag( $tag, $handle ) {
		if ( self::BADGE_HANDLE !== $handle || ! is_string( $tag ) || null === self::$badge_verify_url ) {
			return $tag;
		}
		$attribute = ' data-verify="' . esc_url( self::$badge_verify_url ) . '"';
		// Un rappel, parce que dans une chaîne de remplacement un `$0` ou un `$1` de l'adresse désignerait une capture.
		return preg_replace_callback(
			'/<script\b/',
			static function ( array $matches ) use ( $attribute ): string {
				return $matches[0] . $attribute;
			},
			$tag,
			1
		);
	}

	/**
	 * JSON-LD en pied de page, une fois qu'une pièce visible a été posée (REQ-2.3).
	 *
	 * L'objet lu est réencodé : aucune chaîne venue du réseau n'est imprimée telle quelle.
	 */
	public static function print_jsonld(): void {
		$post_id = self::target();
		if ( null === $post_id || isset( self::$rendered['jsonld'] )
			|| ! isset( self::$rendered['certification'] ) ) {
			return;
		}
		$kit = State::renderable( $post_id );
		if ( null === $kit || ! is_array( $kit['jsonld'] ) ) {
			return;
		}
		$json = wp_json_encode(
			$kit['jsonld'],
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		if ( false === $json ) {
			return;
		}
		self::$rendered['jsonld'] = true;
		wp_print_inline_script_tag( $json, array( 'type' => 'application/ld+json' ) );
	}

	/**
	 * En-têtes HTTP du kit, et l'alternative Markdown (D-4).
	 */
	public static function send_headers(): void {
		$post_id = self::target();
		if ( null === $post_id || headers_sent() ) {
			return;
		}
		foreach ( self::kit_headers( $post_id ) as $header ) {
			header( $header, false );
		}
	}

	/**
	 * Les en-têtes du kit d'une page, reconstruits à partir des champs validés.
	 *
	 * @param int $post_id Page.
	 * @return string[]
	 */
	public static function kit_headers( int $post_id ): array {
		$kit = State::renderable( $post_id );
		if ( null === $kit ) {
			return array();
		}
		$headers  = array(
			'X-PeerdBy-Status: ' . $kit['status'],
			'X-PeerdBy-CertId: ' . Meta::certificate_id( $post_id ),
			'X-PeerdBy-Verify: ' . $kit['verify_url'],
		);
		$markdown = Markdown::url( $post_id );
		if ( null !== $markdown ) {
			$headers[] = 'Link: <' . esc_url_raw( $markdown ) . '>; rel="alternate"; type="text/markdown"';
		}
		return $headers;
	}

	/**
	 * Balise de l'alternative Markdown dans la page.
	 */
	public static function print_markdown_alternate(): void {
		$post_id = self::target();
		if ( null === $post_id || null === State::renderable( $post_id ) ) {
			return;
		}
		$markdown = Markdown::url( $post_id );
		if ( null !== $markdown ) {
			echo '<link rel="alternate" type="text/markdown" href="' . esc_url( $markdown ) . '" />' . "\n";
		}
	}
}
