<?php
/**
 * Méta-boîte « Peerdby » de l'écran d'édition.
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
 * Une méta-boîte PHP, la même dans l'éditeur de blocs et dans l'éditeur classique (D-8).
 *
 * Un petit script, sans étape de construction, contrôle et enregistre l'identifiant par la route
 * REST du plugin, et affiche l'état sans recharger la page.
 */
final class Meta_Box {

	private const NONCE_ACTION = 'peerdby_meta_box';

	private const NONCE_FIELD = 'peerdby_nonce';

	/**
	 * Branche la méta-boîte et son script.
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Ajoute la méta-boîte aux types de contenu retenus.
	 */
	public static function add(): void {
		foreach ( Settings::post_types() as $post_type ) {
			add_meta_box( 'peerdby', 'Peerdby', array( self::class, 'render' ), $post_type, 'side', 'high' );
		}
	}

	/**
	 * Script et données de la méta-boîte, sur l'écran d'édition seulement.
	 *
	 * @param string $hook_suffix Écran courant.
	 */
	public static function enqueue( $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$post = get_post();
		if ( ! $post instanceof \WP_Post || ! Settings::applies_to( $post->post_type ) ) {
			return;
		}
		wp_enqueue_script(
			'peerdby-admin',
			plugins_url( 'assets/meta-box.js', PEERDBY_PLUGIN_FILE ),
			array( 'wp-api-fetch', 'wp-i18n' ),
			// L'empreinte du script, et non la version du plugin : un navigateur ne garde pas l'ancien script d'une archive refaite.
			(string) hash_file( 'crc32b', PEERDBY_PLUGIN_DIR . 'assets/meta-box.js' ),
			array( 'in_footer' => true )
		);
		wp_set_script_translations( 'peerdby-admin', 'peerdby', PEERDBY_PLUGIN_DIR . 'languages' );
		wp_add_inline_script(
			'peerdby-admin',
			'window.peerdbyMetaBox = ' . wp_json_encode(
				array(
					'postId' => $post->ID,
					'view'   => State_View::build( $post->ID ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * La méta-boîte.
	 *
	 * @param \WP_Post $post Page éditée.
	 */
	public static function render( $post ): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		$certificate_id = Meta::certificate_id( $post->ID );
		$badge          = Meta::badge( $post->ID );
		$forms          = array(
			'card'    => __( 'Expert card', 'peerdby' ),
			'compact' => __( 'Pill that unfolds the card', 'peerdby' ),
			'simple'  => __( 'Simple pill', 'peerdby' ),
			'none'    => __( 'No badge', 'peerdby' ),
		);
		?>
		<div class="peerdby-box">
			<p>
				<label for="peerdby-certificate"><?php esc_html_e( 'Certificate identifier', 'peerdby' ); ?></label>
				<input type="text" id="peerdby-certificate" name="peerdby_certificate" class="widefat"
					value="<?php echo esc_attr( (string) $certificate_id ); ?>" placeholder="CERT-2026-…"
					autocomplete="off" spellcheck="false" />
			</p>
			<p>
				<button type="button" class="button" data-peerdby-action="link"><?php esc_html_e( 'Check', 'peerdby' ); ?></button>
			</p>
			<p>
				<label for="peerdby-badge"><?php esc_html_e( 'Badge', 'peerdby' ); ?></label>
				<select id="peerdby-badge" name="peerdby_badge" class="widefat">
					<?php foreach ( $forms as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $badge, $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<div class="peerdby-state" aria-live="polite"></div>
		</div>
		<?php
	}

	/**
	 * Enregistrement d'une page : la saisie de la méta-boîte, puis une lecture de l'état si la page
	 * est liée (publication et changement d'adresse compris).
	 *
	 * @param int      $post_id Page.
	 * @param \WP_Post $post    Page.
	 */
	public static function save( $post_id, $post ): void {
		$post_id = (int) $post_id;
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
			|| ! $post instanceof \WP_Post || ! Settings::applies_to( $post->post_type ) ) {
			return;
		}
		if ( isset( $_POST[ self::NONCE_FIELD ] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION )
			&& current_user_can( 'edit_post', $post_id ) ) {
			$input = isset( $_POST['peerdby_certificate'] ) ? sanitize_text_field( wp_unslash( $_POST['peerdby_certificate'] ) ) : '';
			$id    = Certificate_Id::parse( $input );
			if ( null !== $id ) {
				update_post_meta( $post_id, Meta::CERTIFICATE_ID, $id );
			} elseif ( '' === $input ) {
				delete_post_meta( $post_id, Meta::CERTIFICATE_ID );
			}
			if ( isset( $_POST['peerdby_badge'] ) ) {
				update_post_meta( $post_id, Meta::BADGE, Meta::sanitize_badge( sanitize_key( wp_unslash( $_POST['peerdby_badge'] ) ) ) );
			}
		}
		if ( null !== Meta::certificate_id( $post_id ) ) {
			Scheduler::ensure();
			State::refresh( $post_id, true );
		} else {
			State::clear( $post_id );
		}
	}
}
