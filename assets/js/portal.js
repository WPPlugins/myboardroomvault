/**
 * MyBoardroomVault portal helpers. Plain JavaScript; every form also works without it.
 */
( function () {
	'use strict';

	function each( list, fn ) {
		Array.prototype.forEach.call( list, fn );
	}

	function boot() {
		// "Specific roles" reveals the role checkboxes.
		each( document.querySelectorAll( '.mydl-portal [data-mydl-access]' ), function ( set ) {
			var roles = set.querySelector( '.mydl-p-roles' );
			var update = function () {
				var chosen = set.querySelector( 'input[type="radio"]:checked' );
				if ( roles ) {
					roles.hidden = ! chosen || chosen.value !== 'roles';
				}
			};
			each( set.querySelectorAll( 'input[type="radio"]' ), function ( r ) {
				r.addEventListener( 'change', update );
			} );
			update();
		} );

		// Template form: new meeting fields and a title that follows the meeting.
		var pick = document.querySelector( '.mydl-portal [data-mydl-meeting-pick]' );
		if ( pick ) {
			var box = document.querySelector( '.mydl-portal [data-mydl-new-meeting]' );
			var title = document.querySelector( '.mydl-portal [data-mydl-title-target]' );
			var name = pick.getAttribute( 'data-mydl-template-name' ) || '';
			var newTitle = box ? box.querySelector( 'input[name$="title"]' ) : null;
			var newDate = box ? box.querySelector( 'input[type="date"]' ) : null;
			var last = title ? title.value : '';
			var meetingName = function () {
				var option = pick.options[ pick.selectedIndex ];
				if ( option && option.value === 'new' ) {
					return newTitle ? newTitle.value.trim() : '';
				}
				return option ? ( option.getAttribute( 'data-title' ) || '' ) : '';
			};
			var update = function () {
				var isNew = pick.value === 'new';
				if ( box ) {
					box.hidden = ! isNew;
					if ( newTitle ) {
						newTitle.required = isNew;
					}
					if ( newDate ) {
						newDate.required = isNew;
					}
				}
				if ( title ) {
					var meeting = meetingName();
					var next = meeting ? meeting + ' ' + name : name;
					if ( title.value === last || title.value === '' ) {
						title.value = next;
					}
					last = next;
				}
			};
			pick.addEventListener( 'change', update );
			if ( newTitle ) {
				newTitle.addEventListener( 'input', update );
			}
			update();
		}

		// Two-step remove, without a browser dialog.
		each( document.querySelectorAll( '.mydl-portal [data-mydl-confirm]' ), function ( wrap ) {
			var open = wrap.querySelector( '[data-mydl-confirm-open]' );
			var box = wrap.querySelector( '.mydl-p-confirm' );
			var cancel = wrap.querySelector( '[data-mydl-confirm-cancel]' );
			if ( ! open || ! box ) {
				return;
			}
			open.addEventListener( 'click', function () {
				open.hidden = true;
				box.hidden = false;
			} );
			if ( cancel ) {
				cancel.addEventListener( 'click', function () {
					box.hidden = true;
					open.hidden = false;
					open.focus();
				} );
			}
		} );

		// Show the chosen file's name in the drop area.
		each( document.querySelectorAll( '.mydl-portal [data-mydl-drop]' ), function ( zone ) {
			var input = zone.querySelector( 'input[type="file"]' );
			var hint = zone.querySelector( '[data-mydl-drop-hint]' );
			if ( ! input || ! hint ) {
				return;
			}
			var original = hint.textContent;
			input.addEventListener( 'change', function () {
				var has = input.files && input.files.length > 0;
				zone.classList.toggle( 'has-file', has );
				hint.textContent = has ? input.files[ 0 ].name : original;
			} );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
