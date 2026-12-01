<?php
/**
 * Chargement automatique des classes du plugin, selon la convention de nommage de WordPress.
 *
 * `Peerdby\WordPress\Admin\Meta_Box` se trouve dans `src/admin/class-meta-box.php`.
 *
 * @package Peerdby
 */

namespace Peerdby\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Chargeur automatique des classes `Peerdby\WordPress\…`.
 */
final class Autoloader {

	private const PREFIX = __NAMESPACE__ . '\\';

	/**
	 * Inscrit le chargeur auprès de PHP.
	 */
	public static function register(): void {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Charge le fichier d'une classe du plugin.
	 *
	 * @param string $class_name Nom complet de la classe.
	 */
	public static function load( string $class_name ): void {
		if ( 0 !== strpos( $class_name, self::PREFIX ) ) {
			return;
		}
		$parts = explode( '\\', substr( $class_name, strlen( self::PREFIX ) ) );
		$class = array_pop( $parts );
		$dirs  = array_map( 'strtolower', $parts );
		$file  = __DIR__ . '/' . ( $dirs ? implode( '/', $dirs ) . '/' : '' )
			. 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
