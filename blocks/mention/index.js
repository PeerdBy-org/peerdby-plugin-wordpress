/**
 * Bloc « Peerdby statement » : dans l'éditeur, la mention telle que la page publiée l'affichera, rendue par le serveur pour la
 * page en cours d'édition (ServerSideRender lui passe son identifiant) ; sans mention à montrer, un aperçu fixe.
 * Écrit sans étape de construction, sur les globales de WordPress.
 */
( function ( blocks, blockEditor, element, i18n, ServerSideRender ) {
	'use strict';
	var el = element.createElement;

	function placeholder() {
		return el(
			'p',
			{ className: 'peerdby-block-placeholder' },
			i18n.__( 'Peerdby certification statement: it appears here on the published page.', 'peerdby' )
		);
	}

	blocks.registerBlockType( 'peerdby/mention', {
		edit: function () {
			return el(
				'div',
				blockEditor.useBlockProps(),
				el( ServerSideRender, {
					block: 'peerdby/mention',
					EmptyResponsePlaceholder: placeholder,
					ErrorResponsePlaceholder: placeholder,
				} )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.blockEditor, window.wp.element, window.wp.i18n, window.wp.serverSideRender );
