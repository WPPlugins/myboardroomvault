/**
 * MyBoardroomVault admin helpers. Plain JavaScript.
 */
( function () {
	'use strict';

	function toggleRoles( wrap ) {
		var radios = wrap.querySelectorAll( '.mydl-access-level' );
		var roles = wrap.querySelector( '.mydl-roles' );
		if ( ! radios.length || ! roles ) {
			return;
		}
		var update = function () {
			var chosen = wrap.querySelector( '.mydl-access-level:checked' );
			roles.hidden = ! chosen || chosen.value !== 'roles';
		};
		Array.prototype.forEach.call( radios, function ( r ) {
			r.addEventListener( 'change', update );
		} );
		update();
	}

	function copyLink( button ) {
		button.addEventListener( 'click', function () {
			var text = button.getAttribute( 'data-mydl-copy' );
			var label = button.textContent;
			var done = function () {
				button.textContent = button.getAttribute( 'data-mydl-copied' ) || label;
				window.setTimeout( function () {
					button.textContent = label;
				}, 2000 );
			};
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( text ).then( done );
				return;
			}
			var field = document.createElement( 'textarea' );
			field.value = text;
			field.setAttribute( 'readonly', '' );
			field.style.position = 'fixed';
			field.style.opacity = '0';
			document.body.appendChild( field );
			field.select();
			try {
				document.execCommand( 'copy' );
				done();
			} catch ( e ) {}
			document.body.removeChild( field );
		} );
	}

	function dropZone( zone ) {
		var input = zone.querySelector( 'input[type="file"]' );
		if ( ! input ) {
			return;
		}
		[ 'dragenter', 'dragover' ].forEach( function ( type ) {
			zone.addEventListener( type, function ( e ) {
				e.preventDefault();
				zone.classList.add( 'is-over' );
			} );
		} );
		[ 'dragleave', 'drop' ].forEach( function ( type ) {
			zone.addEventListener( type, function () {
				zone.classList.remove( 'is-over' );
			} );
		} );
		zone.addEventListener( 'drop', function ( e ) {
			e.preventDefault();
			if ( e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length ) {
				input.files = e.dataTransfer.files;
				input.dispatchEvent( new Event( 'change' ) );
			}
		} );
		input.addEventListener( 'change', function () {
			var has = input.files && input.files.length > 0;
			zone.classList.toggle( 'has-file', has );
			var hint = zone.querySelector( '[data-mydl-drop-hint]' );
			if ( hint ) {
				if ( ! hint.hasAttribute( 'data-original' ) ) {
					hint.setAttribute( 'data-original', hint.textContent );
				}
				hint.textContent = has ? input.files[ 0 ].name : hint.getAttribute( 'data-original' );
			}
			var tip = document.querySelector( '[data-mydl-tip]' );
			if ( tip ) {
				var ext = has ? ( input.files[ 0 ].name.split( '.' ).pop() || '' ).toLowerCase() : '';
				var key = { docx: 'word', ppt: 'slides', pptx: 'slides', doc: 'old', xls: 'old' }[ ext ];
				tip.textContent = key ? tip.getAttribute( 'data-' + key ) : '';
				tip.hidden = ! key;
			}
			var title = document.getElementById( 'title' );
			if ( title && ! title.value && input.files && input.files[ 0 ] ) {
				var name = input.files[ 0 ].name.replace( /\.[^.]+$/, '' ).replace( /[-_]+/g, ' ' );
				title.value = name.replace( /\b\w/g, function ( c ) { return c.toUpperCase(); } );
				var label = document.getElementById( 'title-prompt-text' );
				if ( label ) {
					label.classList.add( 'screen-reader-text' );
				}
			}
		} );
	}

	function wizard( form ) {
		var cards = form.querySelectorAll( 'input[name="mydl_preset"]' );
		var board = form.querySelector( '[data-mydl-board] input' );
		Array.prototype.forEach.call( cards, function ( radio ) {
			radio.addEventListener( 'change', function () {
				var access = form.querySelector( 'input[name="mydl_default_access"][value="' + radio.getAttribute( 'data-access' ) + '"]' );
				if ( access ) {
					access.checked = true;
				}
				if ( board ) {
					board.checked = radio.getAttribute( 'data-board' ) === '1';
				}
			} );
		} );
	}

	/* Word preview in the admin, using the bundled docx-preview in a script-less frame. */
	var i18n = window.mydlAdmin || {};
	/* Builds docx-preview's elements inside the viewer frame's own document (never the page's). */
	function frameBuilder( doc ) {
		function h( elem ) {
			if ( typeof elem === 'string' ) {
				return doc.createTextNode( elem );
			}
			if ( elem && elem.nodeType ) {
				return elem;
			}
			var tag = elem.tagName;
			var children = elem.children;
			if ( tag === '#fragment' ) {
				var frag = doc.createDocumentFragment();
				( children || [] ).forEach( function ( c ) {
					frag.appendChild( h( c ) );
				} );
				return frag;
			}
			if ( tag === '#comment' ) {
				return doc.createComment( children ? String( children[ 0 ] ) : '' );
			}
			var el = elem.ns ? doc.createElementNS( elem.ns, tag ) : doc.createElement( tag );
			if ( elem.className ) {
				el.setAttribute( 'class', elem.className );
			}
			if ( elem.style ) {
				if ( typeof elem.style === 'string' ) {
					el.setAttribute( 'style', elem.style );
				} else {
					Object.assign( el.style, elem.style );
				}
			}
			Object.keys( elem ).forEach( function ( key ) {
				if ( [ 'ns', 'tagName', 'className', 'style', 'children' ].indexOf( key ) === -1 && elem[ key ] !== undefined && ! /^on/i.test( key ) ) {
					el[ key ] = elem[ key ];
				}
			} );
			( children || [] ).forEach( function ( c ) {
				el.appendChild( h( c ) );
			} );
			return el;
		}
		return h;
	}

	/* Render a parsed Word document into the frame: styles into its head, pages into its body. */
	function renderInto( doc, parsed, options ) {
		options.h = frameBuilder( doc );
		return window.docx.renderDocument( parsed, options ).then( function ( nodes ) {
			nodes.forEach( function ( n ) {
				( n.nodeName === 'STYLE' ? doc.head : doc.body ).appendChild( doc.adoptNode( n ) );
			} );
		} );
	}

	var libs = null;

	function loadScript( src ) {
		return new Promise( function ( resolve, reject ) {
			var el = document.createElement( 'script' );
			el.src = src;
			el.async = false;
			el.onload = resolve;
			el.onerror = reject;
			document.head.appendChild( el );
		} );
	}

	function loadLibs() {
		if ( ! libs ) {
			var urls = i18n.libs || {};
			libs = ( window.JSZip ? Promise.resolve() : loadScript( urls.jszip ) ).then( function () {
				return window.docx ? null : loadScript( urls.docx );
			} );
		}
		return libs;
	}

	var FRAME_CSS = 'html,body{margin:0;background:#E6EBF1;}.docx-wrapper{background:#E6EBF1 !important;padding:24px 12px !important;}' +
		'.docx-wrapper>section.docx{box-shadow:0 1px 3px rgba(15,44,74,.18) !important;margin-bottom:20px !important;}';
	var BULLETS = { '': '•', '': '▪', '': '➢', '': '✓' };

	function viewer() {
		var modal = document.querySelector( '[data-mydl-admin-viewer]' );
		if ( modal ) {
			return modal;
		}
		modal = document.createElement( 'div' );
		modal.className = 'mydl-modal-admin';
		modal.hidden = true;
		modal.setAttribute( 'data-mydl-admin-viewer', '' );
		modal.setAttribute( 'role', 'dialog' );
		modal.setAttribute( 'aria-modal', 'true' );
		var bar = document.createElement( 'div' );
		bar.className = 'mydl-modal-admin-bar';
		var title = document.createElement( 'span' );
		title.id = 'mydl-viewer-title';
		modal.setAttribute( 'aria-labelledby', title.id );
		var close = document.createElement( 'button' );
		close.type = 'button';
		close.className = 'mydl-btn';
		close.textContent = i18n.close || 'Close';
		var body = document.createElement( 'div' );
		body.className = 'mydl-modal-admin-body';
		bar.appendChild( title );
		bar.appendChild( close );
		modal.appendChild( bar );
		modal.appendChild( body );
		document.body.appendChild( modal );
		var shut = function () {
			modal.hidden = true;
			while ( body.firstChild ) {
				body.removeChild( body.firstChild );
			}
			if ( modal.opener ) {
				modal.opener.focus();
			}
		};
		close.addEventListener( 'click', shut );
		modal.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				shut();
			}
		} );
		modal.addEventListener( 'click', function ( e ) {
			if ( e.target === modal ) {
				shut();
			}
		} );
		return modal;
	}

	function status( body, text ) {
		while ( body.firstChild ) {
			body.removeChild( body.firstChild );
		}
		var p = document.createElement( 'p' );
		p.className = 'mydl-modal-admin-status';
		p.textContent = text;
		body.appendChild( p );
	}

	function previewDocx( button ) {
		var modal = viewer();
		var body = modal.querySelector( '.mydl-modal-admin-body' );
		modal.querySelector( '#mydl-viewer-title' ).textContent = button.getAttribute( 'data-mydl-title' ) || '';
		modal.opener = button;
		modal.hidden = false;
		modal.querySelector( 'button' ).focus();
		status( body, i18n.loading || '' );
		Promise.all( [
			loadLibs(),
			fetch( button.getAttribute( 'data-mydl-preview-docx' ), { credentials: 'same-origin' } ).then( function ( r ) {
				if ( ! r.ok ) {
					throw new Error( 'HTTP ' + r.status );
				}
				return r.arrayBuffer();
			} )
		] ).then( function ( r ) {
			return window.docx.parseAsync( r[ 1 ], { renderAltChunks: false, useBase64URL: true } );
		} ).then( function ( parsed ) {
			while ( body.firstChild ) {
				body.removeChild( body.firstChild );
			}
			return new Promise( function ( resolve ) {
				var frame = document.createElement( 'iframe' );
				frame.setAttribute( 'sandbox', 'allow-same-origin allow-popups allow-popups-to-escape-sandbox' );
				frame.title = button.getAttribute( 'data-mydl-title' ) || '';
				frame.addEventListener( 'load', function () {
					resolve( frame );
				}, { once: true } );
				frame.srcdoc = '<!doctype html><html><head><meta charset="utf-8"></head><body></body></html>';
				body.appendChild( frame );
			} ).then( function ( frame ) {
				var doc = frame.contentDocument;
				return renderInto( doc, parsed, { className: 'docx', inWrapper: true, renderAltChunks: false, useBase64URL: true, ignoreLastRenderedPageBreak: true } ).then( function () {
					Array.prototype.forEach.call( doc.querySelectorAll( 'style' ), function ( st ) {
						st.textContent = st.textContent.replace( /[-]/g, function ( ch ) {
							return BULLETS[ ch ] || '•';
						} ).replace( /font-family:\s*["']?(Symbol|Wingdings)[^;}]*;?/gi, '' );
					} );
					Array.prototype.forEach.call( doc.querySelectorAll( 'a[href]' ), function ( a ) {
						if ( ! /^(https?:|mailto:|#)/i.test( a.getAttribute( 'href' ) || '' ) ) {
							a.removeAttribute( 'href' );
						} else {
							a.target = '_blank';
							a.rel = 'noopener noreferrer';
						}
					} );
					var own = doc.createElement( 'style' );
					own.textContent = FRAME_CSS;
					doc.head.appendChild( own );
				} );
			} );
		} ).catch( function () {
			status( body, i18n.failed || '' );
		} );
	}

	function templateTitle( select ) {
		var title = document.getElementById( 'mydl_title_pick' );
		if ( ! title ) {
			return;
		}
		var name = select.getAttribute( 'data-mydl-template-name' ) || '';
		var last = name;
		var box = document.querySelector( '[data-mydl-new-meeting]' );
		var newTitle = document.getElementById( 'mydl_new_title' );
		var meetingName = function () {
			var option = select.options[ select.selectedIndex ];
			if ( option && option.value === 'new' ) {
				return newTitle ? newTitle.value.trim() : '';
			}
			return option ? option.getAttribute( 'data-title' ) : '';
		};
		var toggle = function () {
			if ( box ) {
				var isNew = select.value === 'new';
				box.hidden = ! isNew;
				if ( newTitle ) {
					newTitle.required = isNew;
				}
				var date = document.getElementById( 'mydl_new_date' );
				if ( date ) {
					date.required = isNew;
				}
			}
		};
		toggle();
		if ( newTitle ) {
			newTitle.addEventListener( 'input', function () {
				select.dispatchEvent( new Event( 'change' ) );
			} );
		}
		select.addEventListener( 'change', function () {
			toggle();
			var meeting = meetingName();
			var next = meeting ? meeting + ' ' + name : name;
			if ( title.value === last || title.value === '' ) {
				title.value = next;
			}
			last = next;
		} );
		var initial = select.options[ select.selectedIndex ];
		if ( initial && initial.getAttribute( 'data-title' ) ) {
			last = initial.getAttribute( 'data-title' ) + ' ' + name;
		}
	}

	document.addEventListener( 'click', function ( e ) {
		var button = e.target.closest ? e.target.closest( '[data-mydl-preview-docx]' ) : null;
		if ( button ) {
			e.preventDefault();
			previewDocx( button );
		}
	} );

	document.addEventListener( 'DOMContentLoaded', function () {
		var pick = document.getElementById( 'mydl_meeting_pick' );
		if ( pick ) {
			templateTitle( pick );
		}
		Array.prototype.forEach.call( document.querySelectorAll( '[data-mydl-access]' ), toggleRoles );
		Array.prototype.forEach.call( document.querySelectorAll( '[data-mydl-drop]' ), dropZone );
		Array.prototype.forEach.call( document.querySelectorAll( '[data-mydl-copy]' ), copyLink );
		var form = document.querySelector( '.mydl-wizard-form' );
		if ( form ) {
			wizard( form );
		}
	} );

	// Buttons that create something only once: ignore a second click while the first is working.
	document.addEventListener( 'submit', function ( event ) {
		var button = event.target.querySelector( '[data-mydl-once]' );
		if ( ! button ) {
			return;
		}
		if ( button.getAttribute( 'aria-disabled' ) === 'true' ) {
			event.preventDefault();
			return;
		}
		button.setAttribute( 'aria-disabled', 'true' );
		button.style.opacity = '0.6';
	} );
} )();
