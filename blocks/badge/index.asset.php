<?php
/**
 * Dépendances et version du script d'éditeur du bloc, écrites à la main (aucune étape de construction).
 *
 * @package Peerdby
 */

defined( 'ABSPATH' ) || exit;

return array(
	'dependencies' => array( 'wp-blocks', 'wp-block-editor', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
	// L'empreinte du script, et non la version du plugin : un navigateur ne garde pas l'ancien script d'une archive refaite.
	'version'      => (string) hash_file( 'crc32b', __DIR__ . '/index.js' ),
);
