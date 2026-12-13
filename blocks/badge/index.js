/**
 * Bloc « Peerdby badge » : le badge et ses détails de certification. Dans l'éditeur, un aperçu fixe du badge (dessiné par
 * badge.js sur la page publiée), puis les détails réels, rendus par le serveur pour la page en cours d'édition
 * (ServerSideRender lui passe son identifiant).
 * Écrit sans étape de construction, sur les globales de WordPress.
 */
( function ( blocks, blockEditor, element, i18n, ServerSideRender ) {
	'use strict';
	var el = element.createElement;

	// Symbole du logo Peerdby, dans sa forme des petites tailles (celle du favicon du site), le même que celui du bloc
	// « Peerdby statement ». `foreground` le colore en teal là où l'éditeur montre la couleur des icônes ; ailleurs, il prend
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

	function nothing() {
		return null;
	}

	blocks.registerBlockType( 'peerdby/badge', {
		icon: icon,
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
