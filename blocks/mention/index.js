/**
 * Bloc « Peerdby statement » : dans l'éditeur, la mention telle que la page publiée l'affichera, rendue par le serveur pour la
 * page en cours d'édition (ServerSideRender lui passe son identifiant) ; sans mention à montrer, un aperçu fixe.
 * Écrit sans étape de construction, sur les globales de WordPress.
 */
( function ( blocks, blockEditor, element, i18n, ServerSideRender ) {
	'use strict';
	var el = element.createElement;

	// Symbole du logo Peerdby, dans sa forme des petites tailles (celle du favicon du site), le même que celui du bloc
	// « Peerdby badge ». `foreground` le colore en teal là où l'éditeur montre la couleur des icônes ; ailleurs, il prend
	// la couleur du texte.
	var icon = {
		foreground: '#0e7c5e',
		src: el(
			'svg',
			{
				xmlns: 'http://www.w3.org/2000/svg',
				viewBox: '6 5 42 42',
				width: 24,
				height: 24,
				'aria-hidden': true,
				focusable: false,
			},
			el( 'circle', { cx: 20, cy: 26, r: 12, fill: 'none', stroke: 'currentColor', strokeWidth: 2.2 } ),
			el( 'circle', {
				cx: 34,
				cy: 26,
				r: 12,
				fill: 'none',
				stroke: 'currentColor',
				strokeWidth: 2.2,
				strokeDasharray: '5 3.5',
				strokeDashoffset: 2,
			} ),
			el( 'line', {
				x1: 23.5,
				y1: 26,
				x2: 30.5,
				y2: 26,
				stroke: 'currentColor',
				strokeWidth: 2.2,
				strokeLinecap: 'round',
			} )
		),
	};

	function placeholder() {
		return el(
			'p',
			{ className: 'peerdby-block-placeholder' },
			i18n.__( 'Peerdby certification statement: it appears here on the published page.', 'peerdby' )
		);
	}

	blocks.registerBlockType( 'peerdby/mention', {
		icon: icon,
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
