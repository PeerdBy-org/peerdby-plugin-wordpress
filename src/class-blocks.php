<?php
/**
 * Blocs « Mention Peerdby » et « Badge Peerdby ».
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Deux blocs dynamiques, rendus en PHP : ils ne font que placer la pièce (D-5).
 */
final class Blocks {

	/**
	 * Déclare les blocs à partir de leur `block.json`.
	 */
	public static function register(): void {
		register_block_type(
			PEERDBY_PLUGIN_DIR . 'blocks/mention',
			array( 'render_callback' => array( Render::class, 'block_mention' ) )
		);
		register_block_type(
			PEERDBY_PLUGIN_DIR . 'blocks/badge',
			array( 'render_callback' => array( Render::class, 'block_badge' ) )
		);
		// WordPress ne cherche les traductions d'un script de bloc que dans le dossier global des langues :
		// celles livrées avec le plugin s'y ajoutent ici.
		foreach ( array( 'peerdby/mention', 'peerdby/badge' ) as $block ) {
			wp_set_script_translations(
				generate_block_asset_handle( $block, 'editorScript' ),
				'peerdby',
				PEERDBY_PLUGIN_DIR . 'languages'
			);
		}
	}
}
