/* global ecfiCfwAdmin */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {

		// Confirm dialogs for row action links (approve / reject).
		// Row actions are GET links to avoid nested-form issues with the bulk action POST form.
		document.querySelectorAll( 'a[data-confirm]' ).forEach( function ( link ) {
			link.addEventListener( 'click', function ( e ) {
				var message = link.getAttribute( 'data-confirm' );
				if ( message && ! window.confirm( message ) ) {
					e.preventDefault();
				}
			} );
		} );

		// Confirm dialog for the "Send invitation email" bulk action — lists the
		// count and names of active collaborators who will actually receive an
		// email (the server-side handler is still the authoritative filter that
		// skips revoked rows; this just keeps the confirm message honest).
		[ 'doaction', 'doaction2' ].forEach( function ( buttonId ) {
			var button = document.getElementById( buttonId );
			if ( ! button ) { return; }

			button.addEventListener( 'click', function ( e ) {
				var selectId = ( 'doaction' === buttonId ) ? 'bulk-action-selector-top' : 'bulk-action-selector-bottom';
				var select   = document.getElementById( selectId );
				if ( ! select || 'send_invite_email' !== select.value ) { return; }

				var checked = document.querySelectorAll( 'input[name="collaborator_ids[]"]:checked' );
				var names   = [];
				checked.forEach( function ( checkbox ) {
					if ( 'active' === checkbox.getAttribute( 'data-status' ) ) {
						names.push( checkbox.getAttribute( 'data-name' ) );
					}
				} );

				if ( 0 === names.length ) {
					return; // No active collaborators selected — let the server show its own notice.
				}

				var message = ( ecfiCfwAdmin && ecfiCfwAdmin.confirmBulkSendEmail )
					? ecfiCfwAdmin.confirmBulkSendEmail
					: 'Send invitation email to %d collaborator(s)?';
				message = message.replace( '%d', names.length ) + '\n\n' + names.join( ', ' );

				if ( ! window.confirm( message ) ) {
					e.preventDefault();
				}
			} );
		} );

		// Audit log expand/collapse — event delegation, one listener on the table.
		var auditTable = document.getElementById( 'ecfi-cfw-audit-log-table' );
		if ( auditTable ) {
			auditTable.addEventListener( 'click', function ( e ) {
				var btn = e.target.closest( '.ecfi-cfw-toggle-btn' );
				if ( ! btn ) { return; }
				var mainRow   = btn.closest( 'tr' );
				var detailRow = mainRow ? mainRow.nextElementSibling : null;
				if ( ! detailRow || ! detailRow.classList.contains( 'ecfi-cfw-details-row' ) ) { return; }
				var nowHidden    = detailRow.hidden;
				detailRow.hidden = ! nowHidden;
				btn.innerHTML    = nowHidden ? '&#9660;' : '&#9658;';
				btn.setAttribute( 'aria-expanded', nowHidden ? 'true' : 'false' );
			} );
		}

		// Clipboard copy for "Copy Link" buttons.
		document.querySelectorAll( '.ecfi-copy-link' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var token   = btn.getAttribute( 'data-token' );
				var baseUrl = ( ecfiCfwAdmin && ecfiCfwAdmin.editBaseUrl )
					? ecfiCfwAdmin.editBaseUrl
					: window.location.origin + '/edit/';
				var url = baseUrl + '?ecfi_token=' + encodeURIComponent( token );

				if ( navigator.clipboard && navigator.clipboard.writeText ) {
					navigator.clipboard.writeText( url ).then( function () {
						markCopied( btn );
					} ).catch( function () {
						fallbackCopy( url );
					} );
				} else {
					fallbackCopy( url );
				}
			} );
		} );

		function markCopied( btn ) {
			btn.classList.add( 'copied' );
			setTimeout( function () {
				btn.classList.remove( 'copied' );
			}, 2000 );
		}

		function fallbackCopy( text ) {
			var el = document.createElement( 'textarea' );
			el.value = text;
			el.style.position = 'fixed';
			el.style.left = '-9999px';
			document.body.appendChild( el );
			el.focus();
			el.select();
			try {
				document.execCommand( 'copy' );
			} catch ( err ) {
				// Silently fail — browser may not support execCommand.
			}
			document.body.removeChild( el );
		}

	} );
}() );

/* global ecfiCfwAdmin */
( function () {
	'use strict';

	var container, collaboratorId, searchInput, searchDropdown, assignmentList, countSpan, unassignAllWrapper, notice;
	var searchTimer = null;

	document.addEventListener( 'DOMContentLoaded', function () {
		container = document.querySelector( '.ecfi-cfw-assignments-section' );
		if ( ! container ) {
			return;
		}

		collaboratorId  = container.getAttribute( 'data-collaborator-id' );
		searchInput     = document.getElementById( 'ecfi-cfw-foundation-search' );
		searchDropdown  = document.getElementById( 'ecfi-cfw-search-dropdown' );
		assignmentList  = document.getElementById( 'ecfi-cfw-assignment-list' );
		countSpan       = document.getElementById( 'ecfi-cfw-foundation-count' );
		unassignAllWrapper = document.getElementById( 'ecfi-cfw-unassign-all-wrapper' );
		notice          = document.getElementById( 'ecfi-cfw-assignment-notice' );

		initSearch();
		initBulkAssign();
		initUnassignButtons( assignmentList );
		initUnassignAll();
	} );

	// ── Search ──────────────────────────────────────────────────────────────

	function initSearch() {
		if ( ! searchInput ) {
			return;
		}

		searchInput.addEventListener( 'input', function () {
			clearTimeout( searchTimer );
			var q = searchInput.value.trim();
			if ( q.length < 2 ) {
				hideDropdown();
				return;
			}
			searchTimer = setTimeout( function () {
				doSearch( q );
			}, 300 );
		} );

		document.addEventListener( 'click', function ( e ) {
			if ( searchDropdown && ! searchDropdown.contains( e.target ) && e.target !== searchInput ) {
				hideDropdown();
			}
		} );
	}

	function doSearch( query ) {
		getAjax(
			'ecfi_cfw_search_foundations',
			{ collaborator_id: collaboratorId, query: query },
			function ( data ) {
				renderDropdown( data );
			},
			function () {
				hideDropdown();
			}
		);
	}

	function renderDropdown( results ) {
		if ( ! searchDropdown ) {
			return;
		}

		if ( ! results || results.length === 0 ) {
			searchDropdown.innerHTML = '<p class="ecfi-cfw-dropdown-empty">No foundations found.</p>';
			searchDropdown.removeAttribute( 'hidden' );
			return;
		}

		var ul = document.createElement( 'ul' );
		ul.className = 'ecfi-cfw-dropdown-list';

		results.forEach( function ( item ) {
			var li   = document.createElement( 'li' );
			li.className = 'ecfi-cfw-dropdown-item';

			var meta = [ item.country, item.city ].filter( Boolean ).join( ', ' );
			li.innerHTML = escHtml( item.title ) +
				( meta ? '<br><span class="ecfi-cfw-dropdown-meta">' + escHtml( meta ) + '</span>' : '' );

			li.addEventListener( 'click', function () {
				assignFromDropdown( item.id, item.title );
			} );

			ul.appendChild( li );
		} );

		searchDropdown.innerHTML = '';
		searchDropdown.appendChild( ul );
		searchDropdown.removeAttribute( 'hidden' );
	}

	function hideDropdown() {
		if ( searchDropdown ) {
			searchDropdown.setAttribute( 'hidden', '' );
			searchDropdown.innerHTML = '';
		}
	}

	function assignFromDropdown( foundationId, foundationTitle ) {
		hideDropdown();
		searchInput.value = '';

		postAjax(
			'ecfi_cfw_assign_foundation',
			{ collaborator_id: collaboratorId, foundation_id: foundationId },
			function ( data ) {
				if ( data.html_row ) {
					var temp = document.createElement( 'ul' );
					temp.innerHTML = data.html_row;
					var newLi = temp.firstElementChild;
					if ( newLi ) {
						var emptyItem = assignmentList.querySelector( '.ecfi-cfw-assignment-empty' );
						if ( emptyItem ) {
							emptyItem.parentNode.removeChild( emptyItem );
						}
						assignmentList.insertBefore( newLi, assignmentList.firstChild );
					}
				}
				updateCount( parseInt( data.new_count, 10 ) );
				showNotice( escHtml( foundationTitle ) + ' has been assigned.', 'success' );
			},
			function ( msg ) {
				showNotice( msg || 'Could not assign foundation.', 'error' );
			}
		);
	}

	// ── Bulk assign by country ───────────────────────────────────────────────

	function initBulkAssign() {
		var btn = document.getElementById( 'ecfi-cfw-bulk-assign-btn' );
		if ( ! btn ) {
			return;
		}

		btn.addEventListener( 'click', function () {
			var select = document.getElementById( 'ecfi-cfw-country-select' );
			var slug   = select ? select.value : '';
			if ( ! slug ) {
				showNotice( 'Please select a country first.', 'warning' );
				return;
			}

			var confirmMsg = ( ecfiCfwAdmin && ecfiCfwAdmin.confirmBulkCountry )
				? ecfiCfwAdmin.confirmBulkCountry
				: 'Assign all foundations from this country?';

			if ( ! window.confirm( confirmMsg ) ) {
				return;
			}

			doBulkAssign( slug );
		} );
	}

	function doBulkAssign( countrySlug ) {
		postAjax(
			'ecfi_cfw_bulk_assign_country',
			{ collaborator_id: collaboratorId, country_slug: countrySlug },
			function ( data ) {
				if ( data.html_list !== undefined ) {
					assignmentList.innerHTML = data.html_list;
				}
				updateCount( parseInt( data.new_count, 10 ) );
				showNotice(
					data.added + ' foundation(s) added, ' + data.skipped + ' already assigned.',
					'success'
				);
			},
			function ( msg ) {
				showNotice( msg || 'Could not complete bulk assignment.', 'error' );
			}
		);
	}

	// ── Individual unassign ─────────────────────────────────────────────────

	function initUnassignButtons( scope ) {
		if ( ! scope ) {
			return;
		}

		scope.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '.ecfi-cfw-unassign-btn' );
			if ( ! btn ) {
				return;
			}

			var foundationId    = btn.getAttribute( 'data-foundation-id' );
			var foundationTitle = btn.getAttribute( 'data-foundation-title' );

			var confirmMsg = ( ecfiCfwAdmin && ecfiCfwAdmin.confirmUnassign )
				? ecfiCfwAdmin.confirmUnassign
				: 'Remove this foundation assignment?';

			if ( ! window.confirm( confirmMsg ) ) {
				return;
			}

			doUnassign( foundationId, foundationTitle, btn );
		} );
	}

	function doUnassign( foundationId, foundationTitle, triggerBtn ) {
		postAjax(
			'ecfi_cfw_unassign_foundation',
			{ collaborator_id: collaboratorId, foundation_id: foundationId },
			function ( data ) {
				var li = triggerBtn ? triggerBtn.closest( 'li' ) : null;
				if ( li ) {
					li.parentNode.removeChild( li );
				}

				if ( assignmentList && assignmentList.children.length === 0 ) {
					var empty = document.createElement( 'li' );
					empty.className = 'ecfi-cfw-assignment-empty';
					empty.innerHTML = '<em>No foundations assigned yet. Use the options above to add some.</em>';
					assignmentList.appendChild( empty );
				}

				updateCount( parseInt( data.new_count, 10 ) );
				showNotice( escHtml( foundationTitle || 'Foundation' ) + ' removed.', 'success' );
			},
			function ( msg ) {
				showNotice( msg || 'Could not remove assignment.', 'error' );
			}
		);
	}

	// ── Unassign all ────────────────────────────────────────────────────────

	function initUnassignAll() {
		var btn = document.getElementById( 'ecfi-cfw-unassign-all-btn' );
		if ( ! btn ) {
			return;
		}

		btn.addEventListener( 'click', function () {
			var confirmMsg = ( ecfiCfwAdmin && ecfiCfwAdmin.confirmUnassignAll )
				? ecfiCfwAdmin.confirmUnassignAll
				: 'Remove ALL foundation assignments? This cannot be undone.';

			if ( ! window.confirm( confirmMsg ) ) {
				return;
			}

			doUnassignAll();
		} );
	}

	function doUnassignAll() {
		postAjax(
			'ecfi_cfw_unassign_all',
			{ collaborator_id: collaboratorId },
			function ( data ) {
				if ( assignmentList ) {
					assignmentList.innerHTML =
						'<li class="ecfi-cfw-assignment-empty"><em>No foundations assigned yet. Use the options above to add some.</em></li>';
				}
				updateCount( 0 );
				showNotice( data.deleted_count + ' assignment(s) removed.', 'success' );
			},
			function ( msg ) {
				showNotice( msg || 'Could not remove all assignments.', 'error' );
			}
		);
	}

	// ── Count + footer ───────────────────────────────────────────────────────

	function updateCount( n ) {
		if ( countSpan ) {
			countSpan.textContent = n;
		}
		if ( unassignAllWrapper ) {
			unassignAllWrapper.style.display = n > 0 ? '' : 'none';
		}
	}

	// ── Notice ──────────────────────────────────────────────────────────────

	function showNotice( message, type ) {
		if ( ! notice ) {
			return;
		}

		notice.className  = 'notice notice-' + ( type === 'error' ? 'error' : type === 'warning' ? 'warning' : 'success' );
		notice.innerHTML  = '<p>' + message + '</p>';
		notice.style.display = 'block';

		clearTimeout( notice._timer );
		notice._timer = setTimeout( function () {
			notice.style.display = 'none';
		}, 4000 );
	}

	// ── AJAX helpers ─────────────────────────────────────────────────────────

	function postAjax( action, data, onSuccess, onError ) {
		var params = new URLSearchParams();
		params.append( 'action', action );
		params.append( 'nonce', ecfiCfwAdmin.assignmentNonce );
		Object.keys( data ).forEach( function ( k ) {
			params.append( k, data[ k ] );
		} );

		fetch( ecfiCfwAdmin.ajaxUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: params.toString(),
		} )
			.then( function ( r ) { return r.json(); } )
			.then( function ( json ) {
				if ( json.success ) {
					if ( onSuccess ) {
						onSuccess( json.data );
					}
				} else {
					var msg = ( json.data && json.data.message ) ? json.data.message : ( json.data || '' );
					if ( onError ) {
						onError( msg );
					}
				}
			} )
			.catch( function () {
				if ( onError ) {
					onError( 'Request failed.' );
				}
			} );
	}

	function getAjax( action, params, onSuccess, onError ) {
		var url = new URL( ecfiCfwAdmin.ajaxUrl );
		url.searchParams.set( 'action', action );
		url.searchParams.set( 'nonce', ecfiCfwAdmin.assignmentNonce );
		Object.keys( params ).forEach( function ( k ) {
			url.searchParams.set( k, params[ k ] );
		} );

		fetch( url.toString() )
			.then( function ( r ) { return r.json(); } )
			.then( function ( json ) {
				if ( json.success ) {
					if ( onSuccess ) {
						onSuccess( json.data );
					}
				} else {
					var msg = ( json.data && json.data.message ) ? json.data.message : ( json.data || '' );
					if ( onError ) {
						onError( msg );
					}
				}
			} )
			.catch( function () {
				if ( onError ) {
					onError( 'Request failed.' );
				}
			} );
	}

	// ── Escape helpers ───────────────────────────────────────────────────────

	function escHtml( str ) {
		return String( str )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#039;' );
	}

}() );
