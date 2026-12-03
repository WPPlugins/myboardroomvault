/**
 * MyBoardroomVault front end: browse list, instant search, sorting, meetings years and preview.
 * Everything also works without JavaScript (plain links and a search form).
 */
( function () {
	'use strict';

	var i18n = window.mydlFront || {};

	function format( str, a, b ) {
		return String( str || '' ).replace( '%1$d', a ).replace( '%2$d', b );
	}

	function setParams( params ) {
		if ( ! window.history || ! window.history.replaceState ) {
			return;
		}
		var url = new URL( window.location.href );
		Object.keys( params ).forEach( function ( key ) {
			if ( params[ key ] ) {
				url.searchParams.set( key, params[ key ] );
			} else {
				url.searchParams.delete( key );
			}
		} );
		window.history.replaceState( null, '', url.toString() );
	}

	function each( list, fn ) {
		Array.prototype.forEach.call( list, fn );
	}

	function initLibrary( lib ) {
		var state = { cat: '', view: lib.getAttribute( 'data-mydl-panel-active' ) || 'documents' };
		var catLinks = lib.querySelectorAll( '[data-mydl-cat]' );
		var viewLinks = lib.querySelectorAll( '[data-mydl-view]' );
		var browse = lib.querySelector( '[data-mydl-browse]' );
		var heading = lib.querySelector( '[data-mydl-heading]' );
		var panels = lib.querySelectorAll( '[data-mydl-panel]' );
		var list = lib.querySelector( '[data-mydl-items]' );
		var items = list ? Array.prototype.slice.call( list.children ) : [];
		var q = lib.querySelector( '[data-mydl-q]' );
		var form = lib.querySelector( '[data-mydl-search]' );
		var sort = lib.querySelector( '[data-mydl-sort]' );
		var count = lib.querySelector( '[data-mydl-count]' );
		var empty = lib.querySelector( '[data-mydl-empty]' );

		each( catLinks, function ( link ) {
			if ( link.classList.contains( 'is-active' ) ) {
				state.cat = link.getAttribute( 'data-mydl-cat' );
			}
		} );

		function showPanel( name ) {
			state.view = name;
			each( panels, function ( p ) {
				p.hidden = p.getAttribute( 'data-mydl-panel' ) !== name;
			} );
		}

		function markActive() {
			var all = Array.prototype.slice.call( catLinks ).concat( Array.prototype.slice.call( viewLinks ) );
			all.forEach( function ( link ) {
				var on = link.hasAttribute( 'data-mydl-view' )
					? state.view === link.getAttribute( 'data-mydl-view' )
					: state.view === 'documents' && link.getAttribute( 'data-mydl-cat' ) === state.cat;
				link.classList.toggle( 'is-active', on );
				if ( on ) {
					link.setAttribute( 'aria-current', 'true' );
				} else {
					link.removeAttribute( 'aria-current' );
				}
				if ( on && heading && ! link.hasAttribute( 'data-mydl-view' ) ) {
					var name = link.querySelector( '.mydl-side-name' );
					heading.textContent = name ? name.textContent : link.textContent;
				}
			} );
			if ( browse ) {
				browse.value = state.view === 'meetings' ? 'view:meetings' : 'cat:' + state.cat;
			}
		}

		function apply() {
			if ( ! items.length ) {
				return;
			}
			var words = ( q ? q.value : '' ).toLowerCase().split( /\s+/ ).filter( Boolean );
			var shown = 0;
			var listed = 0;
			items.forEach( function ( item ) {
				var hay = item.getAttribute( 'data-search' ) || '';
				var ok = words.every( function ( w ) {
					return hay.indexOf( w ) !== -1;
				} );
				if ( ok && ! words.length && item.hasAttribute( 'data-meeting-only' ) ) {
					ok = false;
				}
				if ( ok && state.cat ) {
					ok = ( ' ' + ( item.getAttribute( 'data-cats' ) || '' ) + ' ' ).indexOf( ' ' + state.cat + ' ' ) !== -1;
				}
				if ( ! item.hasAttribute( 'data-meeting-only' ) ) {
					listed++;
				}
				item.hidden = ! ok;
				if ( ok ) {
					shown++;
				}
			} );
			if ( count ) {
				count.textContent = format( i18n.counted, shown, listed );
			}
			if ( empty ) {
				empty.hidden = shown > 0;
			}
		}

		function chooseCat( cat ) {
			state.cat = cat;
			showPanel( 'documents' );
			markActive();
			apply();
			setParams( { mydl_cat: cat, mydl_view: '' } );
		}

		function chooseMeetings() {
			showPanel( 'meetings' );
			markActive();
			setParams( { mydl_view: 'meetings', mydl_cat: '' } );
		}

		each( catLinks, function ( link ) {
			link.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				chooseCat( link.getAttribute( 'data-mydl-cat' ) );
			} );
		} );
		each( viewLinks, function ( link ) {
			link.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				chooseMeetings();
			} );
		} );
		if ( browse ) {
			browse.addEventListener( 'change', function () {
				var v = browse.value;
				if ( v === 'view:meetings' ) {
					chooseMeetings();
				} else {
					chooseCat( v.replace( 'cat:', '' ) );
				}
			} );
		}

		if ( form ) {
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				apply();
			} );
		}
		if ( q ) {
			q.addEventListener( 'input', function () {
				if ( state.view !== 'documents' ) {
					showPanel( 'documents' );
					markActive();
				}
				apply();
			} );
		}

		if ( sort && list ) {
			sort.addEventListener( 'change', function () {
				var byTitle = sort.value === 'title';
				items.sort( function ( a, b ) {
					if ( byTitle ) {
						return ( a.getAttribute( 'data-title' ) || '' ).localeCompare( b.getAttribute( 'data-title' ) || '' );
					}
					return Number( b.getAttribute( 'data-date' ) ) - Number( a.getAttribute( 'data-date' ) );
				} );
				items.forEach( function ( item ) {
					list.appendChild( item );
				} );
			} );
		}

		// Meeting years.
		var years = lib.querySelectorAll( '[data-mydl-year]' );
		each( years, function ( link ) {
			link.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				var year = link.getAttribute( 'data-mydl-year' );
				each( years, function ( l ) {
					var on = l === link;
					l.classList.toggle( 'is-active', on );
					if ( on ) {
						l.setAttribute( 'aria-current', 'true' );
					} else {
						l.removeAttribute( 'aria-current' );
					}
				} );
				each( lib.querySelectorAll( '[data-mydl-year-group]' ), function ( g ) {
					g.hidden = g.getAttribute( 'data-mydl-year-group' ) !== year;
				} );
				setParams( { mydl_year: year } );
			} );
		} );

		// Preview window.
		var modal = lib.querySelector( '[data-mydl-modal]' );
		if ( modal ) {
			initViewer( lib, modal );
		}
	}

	/* ---------- Viewer ---------- */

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

	var libsPromise = null;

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

	function loadLibs( needDocx ) {
		var libs = i18n.libs || {};
		if ( ! libsPromise ) {
			libsPromise = window.JSZip ? Promise.resolve() : loadScript( libs.jszip );
		}
		if ( needDocx ) {
			return libsPromise.then( function () {
				return window.docx ? null : loadScript( libs.docx );
			} );
		}
		return libsPromise;
	}

	var FRAME_CSS = 'html,body{margin:0;background:#E6EBF1;}' +
		'body{font:14px/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;color:#102033;}' +
		'.docx-wrapper{background:#E6EBF1 !important;padding:28px 16px !important;}' +
		'.docx-wrapper>section.docx{box-shadow:0 1px 3px rgba(15,44,74,.18) !important;margin-bottom:24px !important;}' +
		'.mydl-sheet-wrap{padding:16px;}' +
		'.mydl-sheet{border-collapse:collapse;background:#fff;font-size:13px;}' +
		'.mydl-sheet th,.mydl-sheet td{border:1px solid #DCE3EB;padding:4px 8px;white-space:nowrap;text-align:left;vertical-align:bottom;}' +
		'.mydl-sheet thead th,.mydl-sheet tbody th{position:sticky;background:#F2F5F8;color:#5B6B80;font-weight:600;font-size:12px;text-align:center;z-index:1;}' +
		'.mydl-sheet thead th{top:0;}.mydl-sheet tbody th{left:0;min-width:36px;}' +
		'.mydl-sheet thead th:first-child{left:0;z-index:2;}' +
		'.mydl-sheet td.n{text-align:right;font-variant-numeric:tabular-nums;}' +
		'.mydl-note,.mydl-empty{margin:0 0 12px;color:#44546A;font-size:13px;}' +
		'@media print{html,body{background:#fff;}.docx-wrapper{background:#fff !important;padding:0 !important;}.docx-wrapper>section.docx{box-shadow:none !important;margin:0 !important;}.mydl-sheet-wrap{padding:0;}.mydl-note{display:none;}}';

	function makeFrame( body, title ) {
		return new Promise( function ( resolve ) {
			var frame = document.createElement( 'iframe' );
			// No scripts ever run inside the document frame; links may open in a new tab.
			frame.setAttribute( 'sandbox', 'allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-modals' );
			frame.title = title;
			frame.addEventListener( 'load', function () {
				resolve( frame );
			}, { once: true } );
			frame.srcdoc = '<!doctype html><html><head><meta charset="utf-8"><style>' + FRAME_CSS + '</style></head><body></body></html>';
			body.appendChild( frame );
		} );
	}

	// Word bullets use Symbol/Wingdings characters most browsers can't draw; swap in plain ones,
	// and put the viewer's own styles back after the document's.
	var BULLETS = { '\uF0B7': '\u2022', '\uF0A7': '\u25AA', '\uF0D8': '\u27A2', '\uF0FC': '\u2713', '\uF076': '\u2756', '\uF06E': '\u25A0', '\uF0A8': '\u25A1' };
	function fixRendered( doc ) {
		Array.prototype.forEach.call( doc.querySelectorAll( 'style' ), function ( st ) {
			var text = st.textContent;
			var fixed = text.replace( /[\uF020-\uF0FF]/g, function ( ch ) {
				return BULLETS[ ch ] || '\u2022';
			} ).replace( /font-family:\s*["']?(Symbol|Wingdings)[^;}]*;?/gi, '' );
			if ( fixed !== text ) {
				st.textContent = fixed;
			}
		} );
		var own = doc.createElement( 'style' );
		own.textContent = FRAME_CSS;
		doc.head.appendChild( own );
	}

	// Shrink pages to fit narrow screens (phones) instead of cutting them off.
	function fitPages( f ) {
		var doc = f.contentDocument;
		var wrapper = doc && doc.querySelector( '.docx-wrapper' );
		var page = wrapper && wrapper.querySelector( 'section.docx' );
		if ( ! page ) {
			return;
		}
		wrapper.style.zoom = '';
		var available = f.clientWidth - 24;
		var needed = page.offsetWidth;
		if ( needed > available && available > 0 ) {
			wrapper.style.zoom = String( Math.max( 0.3, available / needed ) );
			wrapper.style.setProperty( 'padding', '12px 0', 'important' );
		}
	}

	function safeLinks( doc ) {
		Array.prototype.forEach.call( doc.querySelectorAll( 'a[href]' ), function ( a ) {
			var href = a.getAttribute( 'href' ) || '';
			if ( /^(https?:|mailto:)/i.test( href ) ) {
				a.target = '_blank';
				a.rel = 'noopener noreferrer';
			} else if ( href.charAt( 0 ) !== '#' ) {
				a.removeAttribute( 'href' );
			}
		} );
	}

	/* Minimal reader for .xlsx: cell values (as last saved), number formats, merged cells and column widths. */
	var REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
	var BUILTIN_FORMATS = {
		1: '0', 2: '0.00', 3: '#,##0', 4: '#,##0.00', 9: '0%', 10: '0.00%', 11: '0.00E+00',
		14: 'm/d/yyyy', 15: 'd-mmm-yy', 16: 'd-mmm', 17: 'mmm-yy', 18: 'h:mm AM/PM', 19: 'h:mm:ss AM/PM',
		20: 'h:mm', 21: 'h:mm:ss', 22: 'm/d/yyyy h:mm', 37: '#,##0;(#,##0)', 38: '#,##0;(#,##0)',
		39: '#,##0.00;(#,##0.00)', 40: '#,##0.00;(#,##0.00)', 44: '$#,##0.00', 45: 'mm:ss', 46: '[h]:mm:ss', 47: 'mm:ss', 49: '@'
	};
	var MAX_ROWS = 1000;
	var MAX_COLS = 60;

	function xml( text ) {
		return new DOMParser().parseFromString( text, 'application/xml' );
	}

	function tags( node, name ) {
		return Array.prototype.slice.call( node.getElementsByTagNameNS( '*', name ) );
	}

	// Refuse parts that expand to more than 40 MB, so a tiny crafted file can't exhaust memory.
	var MAX_PART = 40 * 1024 * 1024;
	function partText( file ) {
		var size = file && file._data && file._data.uncompressedSize;
		if ( size && size > MAX_PART ) {
			return Promise.reject( new Error( 'Too large' ) );
		}
		return file.async( 'string' );
	}

	function readText( zip, path ) {
		var file = zip.file( path );
		return file ? partText( file ) : Promise.resolve( null );
	}

	function colIndex( letters ) {
		var n = 0;
		for ( var i = 0; i < letters.length; i++ ) {
			n = n * 26 + ( letters.charCodeAt( i ) - 64 );
		}
		return n - 1;
	}

	function colName( index ) {
		var name = '';
		index++;
		while ( index > 0 ) {
			var m = ( index - 1 ) % 26;
			name = String.fromCharCode( 65 + m ) + name;
			index = Math.floor( ( index - 1 ) / 26 );
		}
		return name;
	}

	function parseRef( ref ) {
		var m = /^([A-Z]+)(\d+)$/.exec( ref || '' );
		return m ? { c: colIndex( m[ 1 ] ), r: parseInt( m[ 2 ], 10 ) - 1 } : null;
	}

	function resolvePath( target ) {
		var path = target.charAt( 0 ) === '/' ? target.slice( 1 ) : 'xl/' + target;
		var out = [];
		path.split( '/' ).forEach( function ( part ) {
			if ( part === '..' ) {
				out.pop();
			} else if ( part !== '.' ) {
				out.push( part );
			}
		} );
		return out.join( '/' );
	}

	function openWorkbook( buffer ) {
		return window.JSZip.loadAsync( buffer ).then( function ( zip ) {
			return Promise.all( [
				readText( zip, 'xl/workbook.xml' ),
				readText( zip, 'xl/_rels/workbook.xml.rels' ),
				readText( zip, 'xl/sharedStrings.xml' ),
				readText( zip, 'xl/styles.xml' )
			] ).then( function ( parts ) {
				if ( ! parts[ 0 ] || ! parts[ 1 ] ) {
					throw new Error( 'Not a workbook' );
				}
				var wb = xml( parts[ 0 ] );
				var rels = {};
				tags( xml( parts[ 1 ] ), 'Relationship' ).forEach( function ( r ) {
					rels[ r.getAttribute( 'Id' ) ] = resolvePath( r.getAttribute( 'Target' ) || '' );
				} );
				var shared = [];
				if ( parts[ 2 ] ) {
					tags( xml( parts[ 2 ] ), 'si' ).forEach( function ( si ) {
						shared.push( tags( si, 't' ).filter( function ( t ) {
							return t.parentNode.localName !== 'rPh';
						} ).map( function ( t ) {
							return t.textContent;
						} ).join( '' ) );
					} );
				}
				var formats = {};
				var xfs = [];
				if ( parts[ 3 ] ) {
					var st = xml( parts[ 3 ] );
					tags( st, 'numFmt' ).forEach( function ( f ) {
						formats[ f.getAttribute( 'numFmtId' ) ] = f.getAttribute( 'formatCode' ) || '';
					} );
					var cellXfs = tags( st, 'cellXfs' )[ 0 ];
					if ( cellXfs ) {
						Array.prototype.forEach.call( cellXfs.children, function ( xf ) {
							var id = xf.getAttribute( 'numFmtId' ) || '0';
							xfs.push( formats[ id ] || BUILTIN_FORMATS[ id ] || '' );
						} );
					}
				}
				var pr = tags( wb, 'workbookPr' )[ 0 ];
				var date1904 = !! pr && /^(1|true)$/.test( pr.getAttribute( 'date1904' ) || '' );
				var sheets = tags( wb, 'sheet' ).filter( function ( sh ) {
					return ( sh.getAttribute( 'state' ) || 'visible' ) === 'visible';
				} ).map( function ( sh ) {
					var rid = sh.getAttributeNS( REL_NS, 'id' ) || sh.getAttribute( 'r:id' );
					return { name: sh.getAttribute( 'name' ) || '', path: rels[ rid ] };
				} ).filter( function ( sh ) {
					return sh.path && zip.file( sh.path );
				} );
				return { zip: zip, shared: shared, xfs: xfs, date1904: date1904, sheets: sheets };
			} );
		} );
	}

	function stripFormat( section ) {
		return section.replace( /"[^"]*"/g, '' ).replace( /\[[^\]]*\]/g, '' ).replace( /\\./g, '' ).replace( /_./g, '' ).replace( /\*./g, '' );
	}

	function formatNumber( n, code, date1904 ) {
		if ( ! code || /^general$/i.test( code ) ) {
			return String( parseFloat( n.toPrecision( 12 ) ) );
		}
		if ( code === '@' ) {
			return String( n );
		}
		var sections = code.split( ';' );
		var section = n < 0 && sections[ 1 ] ? sections[ 1 ] : sections[ 0 ];
		var bare = stripFormat( section );
		if ( /[dmyhs]/i.test( bare ) && ! /[#0]/.test( bare.replace( /[.:]0+/g, '' ) ) ) {
			var serial = date1904 ? n + 1462 : n;
			var d = new Date( Math.round( ( serial - 25569 ) * 86400000 ) );
			if ( isNaN( d.getTime() ) ) {
				return String( n );
			}
			var hasDate = /[dy]/i.test( bare ) || /m{3,}/i.test( bare );
			var hasTime = /[hs]/i.test( bare );
			var opts = { timeZone: 'UTC' };
			if ( hasDate ) {
				opts.year = 'numeric';
				opts.month = 'short';
				opts.day = 'numeric';
			}
			if ( hasTime || ! hasDate ) {
				opts.hour = 'numeric';
				opts.minute = '2-digit';
			}
			return d.toLocaleString( undefined, opts );
		}
		var value = n < 0 && sections[ 1 ] ? -n : n;
		var percent = bare.indexOf( '%' ) !== -1;
		if ( percent ) {
			value *= 100;
		}
		var dot = bare.indexOf( '.' );
		var decimals = dot === -1 ? 0 : ( bare.slice( dot + 1 ).match( /[0#?]/g ) || [] ).length;
		if ( /E\+/i.test( bare ) ) {
			return value.toExponential( decimals );
		}
		var text = value.toLocaleString( undefined, {
			minimumFractionDigits: decimals,
			maximumFractionDigits: decimals,
			useGrouping: bare.indexOf( ',' ) !== -1
		} );
		var currency = /\[\$([^\]-]+)/.exec( section );
		var symbol = currency ? currency[ 1 ] : ( /[$€£¥]/.exec( section.replace( /"[^"]*"/g, '' ) ) || [ '' ] )[ 0 ];
		text = symbol + text + ( percent ? '%' : '' );
		if ( n < 0 && sections[ 1 ] && /\(/.test( sections[ 1 ] ) ) {
			text = '(' + text + ')';
		} else if ( n < 0 && sections[ 1 ] ) {
			text = '-' + text;
		}
		return text;
	}

	function readSheet( book, sheet ) {
		return partText( book.zip.file( sheet.path ) ).then( function ( text ) {
			var doc = xml( text );
			var cells = {};
			var maxR = -1;
			var maxC = -1;
			var cut = false;
			tags( doc, 'row' ).forEach( function ( row ) {
				if ( row.getAttribute( 'hidden' ) === '1' ) {
					return;
				}
				Array.prototype.forEach.call( row.children, function ( c ) {
					if ( c.localName !== 'c' ) {
						return;
					}
					var pos = parseRef( c.getAttribute( 'r' ) );
					if ( ! pos ) {
						return;
					}
					if ( pos.r >= MAX_ROWS || pos.c >= MAX_COLS ) {
						cut = true;
						return;
					}
					var type = c.getAttribute( 't' ) || 'n';
					var v = tags( c, 'v' )[ 0 ];
					var raw = v ? v.textContent : '';
					var out = '';
					var numeric = false;
					if ( type === 's' ) {
						out = book.shared[ parseInt( raw, 10 ) ] || '';
					} else if ( type === 'inlineStr' ) {
						out = tags( c, 't' ).map( function ( t ) {
							return t.textContent;
						} ).join( '' );
					} else if ( type === 'b' ) {
						out = raw === '1' ? 'TRUE' : 'FALSE';
					} else if ( type === 'str' || type === 'e' ) {
						out = raw;
					} else if ( raw !== '' ) {
						var num = parseFloat( raw );
						out = isNaN( num ) ? raw : formatNumber( num, book.xfs[ parseInt( c.getAttribute( 's' ) || '0', 10 ) ] || '', book.date1904 );
						numeric = ! isNaN( num );
					}
					if ( out === '' ) {
						return;
					}
					cells[ pos.r + ':' + pos.c ] = { text: out, num: numeric };
					maxR = Math.max( maxR, pos.r );
					maxC = Math.max( maxC, pos.c );
				} );
			} );
			var merges = {};
			var covered = {};
			tags( doc, 'mergeCell' ).forEach( function ( m ) {
				var parts = ( m.getAttribute( 'ref' ) || '' ).split( ':' );
				var a = parseRef( parts[ 0 ] );
				var b = parseRef( parts[ 1 ] );
				if ( ! a || ! b ) {
					return;
				}
				if ( a.r >= MAX_ROWS || a.c >= MAX_COLS ) {
					return;
				}
				b.r = Math.min( b.r, MAX_ROWS - 1 );
				b.c = Math.min( b.c, MAX_COLS - 1 );
				if ( b.r < a.r || b.c < a.c ) {
					return;
				}
				merges[ a.r + ':' + a.c ] = { rows: b.r - a.r + 1, cols: b.c - a.c + 1 };
				for ( var r = a.r; r <= b.r; r++ ) {
					for ( var cc = a.c; cc <= b.c; cc++ ) {
						if ( r !== a.r || cc !== a.c ) {
							covered[ r + ':' + cc ] = true;
						}
					}
				}
			} );
			var widths = {};
			tags( doc, 'col' ).forEach( function ( col ) {
				var w = parseFloat( col.getAttribute( 'width' ) || '' );
				var min = parseInt( col.getAttribute( 'min' ) || '0', 10 );
				var max = Math.min( parseInt( col.getAttribute( 'max' ) || '0', 10 ), MAX_COLS );
				for ( var i = min; i <= max && w; i++ ) {
					widths[ i - 1 ] = Math.round( w * 7 + 5 );
				}
			} );
			return { cells: cells, rows: maxR + 1, cols: maxC + 1, merges: merges, covered: covered, widths: widths, cut: cut };
		} );
	}

	function drawSheet( doc, data ) {
		var body = doc.body;
		while ( body.firstChild ) {
			body.removeChild( body.firstChild );
		}
		var wrap = doc.createElement( 'div' );
		wrap.className = 'mydl-sheet-wrap';
		body.appendChild( wrap );
		if ( ! data.rows ) {
			var p = doc.createElement( 'p' );
			p.className = 'mydl-empty';
			p.textContent = i18n.empty || '';
			wrap.appendChild( p );
			return;
		}
		if ( data.cut ) {
			var note = doc.createElement( 'p' );
			note.className = 'mydl-note';
			note.textContent = String( i18n.cut || '' ).replace( '%1$d', MAX_ROWS ).replace( '%2$d', MAX_COLS );
			wrap.appendChild( note );
		}
		var table = doc.createElement( 'table' );
		table.className = 'mydl-sheet';
		var colgroup = doc.createElement( 'colgroup' );
		colgroup.appendChild( doc.createElement( 'col' ) );
		var head = doc.createElement( 'thead' );
		var hr = doc.createElement( 'tr' );
		hr.appendChild( doc.createElement( 'th' ) );
		for ( var c = 0; c < data.cols; c++ ) {
			var col = doc.createElement( 'col' );
			if ( data.widths[ c ] ) {
				col.style.width = data.widths[ c ] + 'px';
			}
			colgroup.appendChild( col );
			var th = doc.createElement( 'th' );
			th.textContent = colName( c );
			hr.appendChild( th );
		}
		head.appendChild( hr );
		table.appendChild( colgroup );
		table.appendChild( head );
		var tbody = doc.createElement( 'tbody' );
		for ( var r = 0; r < data.rows; r++ ) {
			var tr = doc.createElement( 'tr' );
			var rh = doc.createElement( 'th' );
			rh.textContent = String( r + 1 );
			tr.appendChild( rh );
			for ( var k = 0; k < data.cols; k++ ) {
				var key = r + ':' + k;
				if ( data.covered[ key ] ) {
					continue;
				}
				var td = doc.createElement( 'td' );
				var cell = data.cells[ key ];
				if ( cell ) {
					td.textContent = cell.text;
					if ( cell.num ) {
						td.className = 'n';
					}
				}
				if ( data.merges[ key ] ) {
					td.rowSpan = data.merges[ key ].rows;
					td.colSpan = data.merges[ key ].cols;
				}
				tr.appendChild( td );
			}
			tbody.appendChild( tr );
		}
		table.appendChild( tbody );
		wrap.appendChild( table );
	}

	function initViewer( lib, modal ) {
		// Move the window to the end of the page so no theme layout can trap it.
		var host = document.createElement( 'div' );
		host.className = lib.className.replace( /\bmydl-layout-\S+/g, '' ) + ' mydl-modal-host';
		host.setAttribute( 'style', lib.getAttribute( 'style' ) || '' );
		document.body.appendChild( host );
		host.appendChild( modal );

		var body = modal.querySelector( '.mydl-modal-body' );
		var title = modal.querySelector( '.mydl-modal-title' );
		var dl = modal.querySelector( '.mydl-modal-download' );
		var closeBtn = modal.querySelector( '.mydl-modal-close' );
		var printBtn = modal.querySelector( '[data-mydl-print]' );
		var tabs = modal.querySelector( '[data-mydl-sheets]' );
		var opener = null;
		var frame = null;
		var token = 0;

		function clear() {
			token++;
			frame = null;
			while ( body.firstChild ) {
				body.removeChild( body.firstChild );
			}
			while ( tabs.firstChild ) {
				tabs.removeChild( tabs.firstChild );
			}
			tabs.hidden = true;
		}

		function status( text, withSpinner, downloadUrl ) {
			while ( body.firstChild ) {
				body.removeChild( body.firstChild );
			}
			var box = document.createElement( 'div' );
			box.className = 'mydl-modal-status';
			box.setAttribute( 'role', 'status' );
			if ( withSpinner ) {
				var sp = document.createElement( 'span' );
				sp.className = 'mydl-spinner';
				sp.setAttribute( 'aria-hidden', 'true' );
				box.appendChild( sp );
			}
			box.appendChild( document.createTextNode( text ) );
			if ( downloadUrl ) {
				box.appendChild( document.createElement( 'br' ) );
				var a = document.createElement( 'a' );
				a.href = downloadUrl;
				a.textContent = i18n.getIt || '';
				box.appendChild( a );
			}
			body.appendChild( box );
		}

		function close() {
			clear();
			modal.hidden = true;
			document.body.classList.remove( 'mydl-modal-open' );
			if ( opener ) {
				opener.focus();
			}
		}

		function fail( mine, downloadUrl ) {
			if ( mine === token ) {
				frame = null;
				printBtn.hidden = true;
				status( i18n.failed || '', false, downloadUrl );
			}
		}

		function fetchFile( url ) {
			return fetch( url, { credentials: 'same-origin' } ).then( function ( res ) {
				if ( ! res.ok ) {
					throw new Error( 'HTTP ' + res.status );
				}
				return res.arrayBuffer();
			} );
		}

		function showDocx( url, name, downloadUrl ) {
			var mine = token;
			status( i18n.loading || '', true );
			Promise.all( [ loadLibs( true ), fetchFile( url ) ] ).then( function ( r ) {
				if ( mine !== token ) {
					return null;
				}
				var buffer = r[ 1 ];
				return window.docx.parseAsync( buffer, { renderAltChunks: false, useBase64URL: true } ).then( function ( parsed ) {
					if ( mine !== token ) {
						return null;
					}
					while ( body.firstChild ) {
						body.removeChild( body.firstChild );
					}
					return makeFrame( body, name ).then( function ( f ) {
						var doc = f.contentDocument;
						return renderInto( doc, parsed, {
							className: 'docx',
							inWrapper: true,
							renderAltChunks: false,
							useBase64URL: true,
							ignoreLastRenderedPageBreak: true,
							experimental: true
						} ).then( function () {
							fixRendered( doc );
							safeLinks( doc );
							fitPages( f );
							if ( mine === token ) {
								frame = f;
							}
						} );
					} );
				} );
			} ).catch( function () {
				fail( mine, downloadUrl );
			} );
		}

		function showXlsx( url, name, downloadUrl ) {
			var mine = token;
			status( i18n.loading || '', true );
			Promise.all( [ loadLibs( false ), fetchFile( url ) ] ).then( function ( r ) {
				return openWorkbook( r[ 1 ] );
			} ).then( function ( book ) {
				if ( mine !== token ) {
					return null;
				}
				if ( ! book.sheets.length ) {
					throw new Error( 'No sheets' );
				}
				while ( body.firstChild ) {
					body.removeChild( body.firstChild );
				}
				return makeFrame( body, name ).then( function ( f ) {
					if ( mine !== token ) {
						return;
					}
					frame = f;
					var buttons = [];
					function select( i ) {
						buttons.forEach( function ( b, j ) {
							b.setAttribute( 'aria-selected', i === j ? 'true' : 'false' );
							b.tabIndex = i === j ? 0 : -1;
						} );
						return readSheet( book, book.sheets[ i ] ).then( function ( data ) {
							if ( mine === token ) {
								drawSheet( f.contentDocument, data );
							}
						} );
					}
					if ( book.sheets.length > 1 ) {
						book.sheets.forEach( function ( sh, i ) {
							var b = document.createElement( 'button' );
							b.type = 'button';
							b.setAttribute( 'role', 'tab' );
							b.textContent = sh.name;
							b.addEventListener( 'click', function () {
								select( i ).catch( function () {
									fail( mine, downloadUrl );
								} );
							} );
							b.addEventListener( 'keydown', function ( e ) {
								var next = e.key === 'ArrowRight' ? i + 1 : e.key === 'ArrowLeft' ? i - 1 : -1;
								if ( next >= 0 && next < buttons.length ) {
									buttons[ next ].focus();
									buttons[ next ].click();
								}
							} );
							buttons.push( b );
							tabs.appendChild( b );
						} );
						tabs.hidden = false;
					}
					return select( 0 );
				} );
			} ).catch( function () {
				fail( mine, downloadUrl );
			} );
		}

		window.addEventListener( 'resize', function () {
			if ( frame && ! modal.hidden ) {
				fitPages( frame );
			}
		} );
		closeBtn.addEventListener( 'click', close );
		modal.addEventListener( 'click', function ( e ) {
			if ( e.target === modal ) {
				close();
			}
		} );
		modal.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				close();
			}
		} );
		printBtn.addEventListener( 'click', function () {
			if ( ! frame ) {
				return;
			}
			try {
				frame.contentWindow.focus();
				frame.contentWindow.print();
			} catch ( err ) {
				window.open( frame.src || dl.href, '_blank', 'noopener' );
			}
		} );

		lib.addEventListener( 'click', function ( e ) {
			var link = e.target.closest ? e.target.closest( '[data-mydl-preview]' ) : null;
			if ( ! link || e.ctrlKey || e.metaKey || e.shiftKey ) {
				return;
			}
			var kind = link.getAttribute( 'data-mydl-preview' );
			if ( kind === 'pdf' && window.innerWidth < 700 ) {
				return; // Phones show PDFs best in their own viewer, in a new tab.
			}
			e.preventDefault();
			opener = link;
			clear();
			var name = link.getAttribute( 'data-mydl-title' ) || '';
			var downloadUrl = link.getAttribute( 'data-mydl-download' ) || link.href;
			title.textContent = name;
			dl.href = downloadUrl;
			printBtn.hidden = kind === 'image';
			modal.hidden = false;
			document.body.classList.add( 'mydl-modal-open' );
			closeBtn.focus();
			if ( kind === 'docx' ) {
				showDocx( link.href, name, downloadUrl );
			} else if ( kind === 'xlsx' ) {
				showXlsx( link.href, name, downloadUrl );
			} else if ( kind === 'image' ) {
				var img = document.createElement( 'img' );
				img.alt = name;
				img.src = link.href;
				body.appendChild( img );
			} else {
				var pdf = document.createElement( 'iframe' );
				pdf.title = name;
				pdf.src = link.href;
				body.appendChild( pdf );
				frame = pdf;
			}
		} );
	}

	function boot() {
		each( document.querySelectorAll( '[data-mydl-library]' ), initLibrary );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
