/**
 * Bloc « Peerdby badge » : le badge et ses détails de certification. Dans l'éditeur, un aperçu fixe du badge (dessiné par
 * badge.js sur la page publiée), puis les détails réels, rendus par le serveur pour la page en cours d'édition
 * (ServerSideRender lui passe son identifiant).
 * Écrit sans étape de construction, sur les globales de WordPress.
 */
( function ( blocks, blockEditor, element, i18n, ServerSideRender ) {
	'use strict';
	var el = element.createElement;

	function nothing() {
		return null;
	}

	blocks.registerBlockType( 'peerdby/badge', {
		edit: function () {
			return el(
				'div',
				blockEditor.useBlockProps(),
				el(
					'p',
					{ className: 'peerdby-block-placeholder' },
					i18n.__( 'Peerdby badge: it appears here on the published page.', 'peerdby' )
				),
				el( ServerSideRender, {
					block: 'peerdby/badge',
					EmptyResponsePlaceholder: nothing,
					ErrorResponsePlaceholder: nothing,
				} )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.blockEditor, window.wp.element, window.wp.i18n, window.wp.serverSideRender );
