/**
 * Méta-boîte « Peerdby » : contrôle et enregistre l'identifiant par la route REST du plugin, et
 * affiche l'état sans recharger la page. Écrit sans étape de construction ; n'écrit dans la page
 * qu'avec `textContent`.
 */
( function ( apiFetch, i18n ) {
	'use strict';

	var config = window.peerdbyMetaBox;
	var box = document.querySelector( '.peerdby-box' );
	if ( ! config || ! box ) {
		return;
	}
	var input = box.querySelector( '#peerdby-certificate' );
	var badge = box.querySelector( '#peerdby-badge' );
	var state = box.querySelector( '.peerdby-state' );
	var path = '/peerdby/v1/posts/' + config.postId;
	var levels = {
		success: 'notice-success',
		warning: 'notice-warning',
		error: 'notice-error',
		info: 'notice-info',
	};

	function node( tag, text, className ) {
		var element = document.createElement( tag );
		if ( text ) {
			element.textContent = text;
		}
		if ( className ) {
			element.className = className;
		}
		return element;
	}

	function link( href, text ) {
		var anchor = node( 'a', text );
		if ( /^https:\/\//.test( href ) ) {
			anchor.href = href;
		}
		anchor.target = '_blank';
		anchor.rel = 'noopener';
		return anchor;
	}

	function attachField( url ) {
		var paragraph = node( 'p' );
		var field = node( 'input', '', 'widefat' );
		field.type = 'text';
		field.readOnly = true;
		field.value = url;
		paragraph.appendChild( field );
		var copy = node( 'button', i18n.__( 'Copy', 'peerdby' ), 'button' );
		copy.type = 'button';
		copy.addEventListener( 'click', function () {
			field.select();
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( url );
			}
		} );
		paragraph.appendChild( copy );
		return paragraph;
	}

	// L'éditeur de blocs, s'il est celui de la page ; l'éditeur classique n'a pas ces magasins.
	function blockEditor() {
		var wp = window.wp;
		return wp && wp.data && wp.blocks && wp.data.select( 'core/block-editor' ) ? wp : null;
	}

	function findBlock( blocks, name ) {
		for ( var i = 0; i < blocks.length; i++ ) {
			var found = blocks[ i ].name === name ? blocks[ i ] : findBlock( blocks[ i ].innerBlocks || [], name );
			if ( found ) {
				return found;
			}
		}
		return null;
	}

	// Le badge et ses détails : un seul bloc, le badge, placé en fin d'article (la position par défaut).
	function placeBlocks( view ) {
		var wp = blockEditor();
		if ( ! wp ) {
			return;
		}
		var editor = wp.data.select( 'core/block-editor' );
		if ( ! placed( editor ) ) {
			wp.data
				.dispatch( 'core/block-editor' )
				.insertBlocks( wp.blocks.createBlock( 'peerdby/badge' ), editor.getBlockCount(), undefined, false );
		}
		render( view );
	}

	// Le bloc du badge, ou l'ancien bloc de la mention, qui pose aussi le badge et ses détails.
	function placed( editor ) {
		var blocks = editor.getBlocks();
		return findBlock( blocks, 'peerdby/badge' ) || findBlock( blocks, 'peerdby/mention' );
	}

	// Où s'affichent les pièces, et comment les placer : la mention n'est pas dans le contenu tant qu'aucun bloc ne la place.
	function placement( view ) {
		var wp = blockEditor();
		if ( ! view.pieces || ( wp && placed( wp.data.select( 'core/block-editor' ) ) ) ) {
			return null;
		}
		var paragraph = node(
			'p',
			view.default_positions
				? i18n.__( 'The badge and its certification details appear at the end of the article.', 'peerdby' )
				: i18n.__( 'Default positions are off: nothing appears until the badge is placed in the article.', 'peerdby' )
		);
		paragraph.appendChild( document.createTextNode( ' ' ) );
		if ( ! wp ) {
			paragraph.appendChild(
				document.createTextNode(
					i18n.__( 'To place them, paste [peerdby_badge] in the article.', 'peerdby' )
				)
			);
			return paragraph;
		}
		paragraph.appendChild(
			document.createTextNode( i18n.__( 'Place them in the article to see them here and move them.', 'peerdby' ) )
		);
		var button = node( 'button', i18n.__( 'Place in the article', 'peerdby' ), 'button' );
		button.type = 'button';
		button.addEventListener( 'click', function () {
			placeBlocks( view );
		} );
		var wrapper = node( 'div', '', 'peerdby-placement' );
		wrapper.appendChild( paragraph );
		wrapper.appendChild( button );
		return wrapper;
	}

	function notify( view ) {
		if ( ! window.wp || ! window.wp.data || ! window.wp.data.select( 'core/editor' ) ) {
			return;
		}
		var notices = window.wp.data.dispatch( 'core/notices' );
		notices.removeNotice( 'peerdby-state' );
		if ( view.alert || 'error' === view.level ) {
			notices.createNotice( 'warning', 'Peerdby : ' + view.messages.join( ' ' ), {
				id: 'peerdby-state',
				isDismissible: true,
			} );
		} else if ( view.certified ) {
			notices.createNotice( 'info', view.messages[ 0 ], {
				id: 'peerdby-state',
				isDismissible: true,
			} );
		}
	}

	function render( view ) {
		state.textContent = '';
		if ( view.origin ) {
			state.appendChild( node( 'p', view.origin, 'description' ) );
		}
		if ( view.messages.length ) {
			var notice = node( 'div', '', 'notice inline ' + ( levels[ view.level ] || 'notice-info' ) );
			view.messages.forEach( function ( message ) {
				notice.appendChild( node( 'p', message ) );
			} );
			state.appendChild( notice );
		}
		if ( view.attach_url ) {
			state.appendChild( attachField( view.attach_url ) );
		}
		var placing = placement( view );
		if ( placing ) {
			state.appendChild( placing );
		}
		var links = node( 'p' );
		if ( view.certificate_page ) {
			links.appendChild( link( view.certificate_page, i18n.__( 'Open the certificate', 'peerdby' ) ) );
		}
		if ( view.verify_url ) {
			if ( links.childNodes.length ) {
				links.appendChild( document.createTextNode( ' · ' ) );
			}
			links.appendChild( link( view.verify_url, i18n.__( 'Verification page', 'peerdby' ) ) );
		}
		if ( links.childNodes.length ) {
			state.appendChild( links );
		}
		if ( view.read_at ) {
			state.appendChild(
				node(
					'p',
					/* translators: %s: date and time of the last successful read. */
					i18n.sprintf( i18n.__( 'Read from Peerdby on %s.', 'peerdby' ), view.read_at ),
					'description'
				)
			);
		}
		if ( view.certificate_id ) {
			input.value = view.certificate_id;
		}
		if ( badge ) {
			badge.value = view.badge;
		}
		notify( view );
	}

	function fail( error ) {
		render( {
			level: 'error',
			messages: [ ( error && error.message ) || i18n.__( 'Peerdby is not responding.', 'peerdby' ) ],
			origin: config.view.origin,
			badge: badge ? badge.value : 'card',
		} );
	}

	function call( options ) {
		box.classList.add( 'is-busy' );
		return apiFetch( options )
			.then( render, fail )
			.then( function () {
				box.classList.remove( 'is-busy' );
			} );
	}

	function linkCertificate() {
		call( { path: path + '/certificate', method: 'POST', data: { input: input.value } } );
	}

	box.querySelector( '[data-peerdby-action="link"]' ).addEventListener( 'click', linkCertificate );
	input.addEventListener( 'keydown', function ( event ) {
		if ( 'Enter' === event.key ) {
			event.preventDefault();
			linkCertificate();
		}
	} );
	badge.addEventListener( 'change', function () {
		call( { path: path + '/badge', method: 'POST', data: { form: badge.value } } );
	} );

	render( config.view );
	if ( config.view.certificate_id ) {
		call( { path: path } );
	}
} )( window.wp.apiFetch, window.wp.i18n );
