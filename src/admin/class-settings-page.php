<?php
/**
 * Page de réglages « Réglages > Peerdby ».
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress\Admin;

use Peerdby\WordPress\Origin;
use Peerdby\WordPress\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Types de contenu, positions par défaut, version Markdown (D-2), réservés à `manage_options`.
 */
final class Settings_Page {

	private const SLUG = 'peerdby';

	/**
	 * Branche la page et l'option.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_page' ) );
		add_action( 'admin_init', array( self::class, 'register_setting' ) );
	}

	/**
	 * Déclare l'option.
	 */
	public static function register_setting(): void {
		register_setting(
			self::SLUG,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize_on_save' ),
				'default'           => Settings::sanitize( array() ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Nettoie l'option à l'enregistrement : une liste vide de types de contenu est refusée avec un message ; le choix précédent
	 * reste et les autres réglages du même envoi s'enregistrent (REQ-1.1). La lecture garde ce qui est stocké : aucun site ne
	 * change de réglage à une mise à jour.
	 *
	 * @param mixed $value Valeur reçue.
	 * @return array{post_types: string[], default_positions: bool, markdown: bool}
	 */
	public static function sanitize_on_save( $value ): array {
		$settings = Settings::sanitize( $value );
		if ( array() !== $settings['post_types'] ) {
			return $settings;
		}
		$settings['post_types'] = Settings::post_types();
		// Fonction de l'administration seulement : WordPress la teste de même dans `sanitize_option()`.
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error(
				Settings::OPTION,
				'peerdby_post_types',
				__( 'Choose at least one content type: Peerdby applies to posts, pages or both. The previous choice has been kept.', 'peerdby' )
			);
		}
		return $settings;
	}

	/**
	 * Ajoute la page sous « Réglages ».
	 */
	public static function add_page(): void {
		add_options_page( 'Peerdby', 'Peerdby', 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * La page de réglages.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = Settings::all();
		$name     = Settings::OPTION;
		?>
		<div class="wrap">
			<h1>
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="6 5 42 42" width="30" height="30" aria-hidden="true" focusable="false" style="vertical-align: middle; margin-inline-end: 8px;">
					<circle cx="20" cy="26" r="12" fill="none" stroke="#0e7c5e" stroke-width="2.2" />
					<circle cx="34" cy="26" r="12" fill="none" stroke="#0e7c5e" stroke-width="2.2" stroke-dasharray="5 3.5" stroke-dashoffset="2" />
					<line x1="23.5" y1="26" x2="30.5" y2="26" stroke="#0e7c5e" stroke-width="2.2" stroke-linecap="round" />
				</svg>Peerdby
			</h1>
			<?php if ( ! Origin::is_production() ) : ?>
				<p class="description">
					<?php
					/* translators: %s: Peerdby origin used for testing. */
					echo esc_html( sprintf( __( 'Peerdby (staging): %s.', 'peerdby' ), Origin::get() ) );
					?>
				</p>
			<?php endif; ?>
			<form method="post" action="options.php">
				<?php settings_fields( self::SLUG ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Content types', 'peerdby' ); ?></th>
						<td>
							<input type="hidden" name="<?php echo esc_attr( $name ); ?>[post_types][]" value="" />
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[post_types][]" value="post" <?php checked( in_array( 'post', $settings['post_types'], true ) ); ?> /> <?php esc_html_e( 'Posts', 'peerdby' ); ?></label><br />
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[post_types][]" value="page" <?php checked( in_array( 'page', $settings['post_types'], true ) ); ?> /> <?php esc_html_e( 'Pages', 'peerdby' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Default positions', 'peerdby' ); ?></th>
						<td>
							<input type="hidden" name="<?php echo esc_attr( $name ); ?>[default_positions]" value="0" />
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[default_positions]" value="1" <?php checked( $settings['default_positions'] ); ?> /> <?php esc_html_e( 'Place the badge and its certification details at the end of the content, when a page does not place them', 'peerdby' ); ?></label>
							<p class="description"><?php esc_html_e( 'Turn off for a theme that places the Peerdby blocks in its templates.', 'peerdby' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Markdown version', 'peerdby' ); ?></th>
						<td>
							<input type="hidden" name="<?php echo esc_attr( $name ); ?>[markdown]" value="0" />
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[markdown]" value="1" <?php checked( $settings['markdown'] ); ?> /> <?php esc_html_e( 'Serve a Markdown version of each linked page, at its address followed by .md', 'peerdby' ); ?></label>
							<p class="description"><?php esc_html_e( 'Leave it off if another plugin already serves your pages in Markdown.', 'peerdby' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
