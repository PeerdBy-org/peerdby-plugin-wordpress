<?php
/**
 * Amorçage du plugin.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Branche chaque partie du plugin.
 */
final class Plugin {

	/**
	 * Au chargement des extensions.
	 */
	public static function boot(): void {
		Origin::register_http_filters();
		Scheduler::register();
		Render::register();
		Seo_Graph::register();
		Markdown::register();
		add_action( 'init', array( self::class, 'init' ) );
		add_action( 'save_post', array( Admin\Meta_Box::class, 'save' ), 10, 2 );
		add_action( 'rest_api_init', array( Admin\Rest::class, 'register' ) );
		if ( is_admin() ) {
			Admin\Meta_Box::register();
			Admin\Notices::register();
			Admin\Settings_Page::register();
			add_action( 'admin_init', array( Privacy::class, 'register' ) );
		}
	}

	/**
	 * Traductions de l'interface, métadonnées, blocs.
	 */
	public static function init(): void {
		load_plugin_textdomain( 'peerdby', false, dirname( plugin_basename( PEERDBY_PLUGIN_FILE ) ) . '/languages' );
		Meta::register();
		Render::register_style();
		Blocks::register();
	}
}
