/* ECFI CF Workflow — table-view JS. Vanilla, no jQuery. */
( function () {
	'use strict';

	var cfg         = window.ecfiTable;
	var currentPage = 1;
	var currentPP   = parseInt( localStorage.getItem( 'ecfi_per_page' ) || cfg.defaultPerPage, 10 );
	var currentSrch = '';
	var dirtyRows   = {};
	var searchTimer = null;

	// DOM refs — set in init().
	var tableBody;
	var paginTop;
	var paginBot;
	var tableStatus;

	// -------------------------------------------------------------------------
	// Bootstrap
	// -------------------------------------------------------------------------

	function init() {
		tableBody   = document.getElementById( 'ecfi-table-body' );
		paginTop    = document.getElementById( 'ecfi-pagination-top' );
		paginBot    = document.getElementById( 'ecfi-pagination-bottom' );
		tableStatus = document.getElementById( 'ecfi-table-status' );

		// View preference.
		var savedView = localStorage.getItem( 'ecfi_view_preference' ) || 'table';
		setView( savedView );

		// Highlight active per-page button.
		syncPerPageButtons();

		// View toggle.
		document.querySelectorAll( '.ecfi-view-btn' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				setView( btn.dataset.view );
			} );
		} );

		// Per-page buttons.
		document.querySelectorAll( '.ecfi-per-page-btn' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				changePerPage( parseInt( btn.dataset.size, 10 ) );
			} );
		} );

		// Search — debounced, fires AJAX only when table is active.
		var searchInput = document.getElementById( 'ecfi-search' );
		if ( searchInput ) {
			searchInput.addEventListener( 'input', function () {
				clearTimeout( searchTimer );
				searchTimer = setTimeout( function () {
					if ( ! isTableActive() ) return;
					currentSrch = searchInput.value.trim();
					currentPage = 1;
					fetchPage();
				}, 300 );
			} );
		}

		// Row interactions via event delegation.
		if ( tableBody ) {
			tableBody.addEventListener( 'input',  onCellChange );
			tableBody.addEventListener( 'change', onCellChange );
			tableBody.addEventListener( 'click',  onTableClick );
		}

		// Warn before leaving with unsaved rows.
		window.addEventListener( 'beforeunload', function ( e ) {
			if ( Object.keys( dirtyRows ).length > 0 ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );

		// Initial data fetch.
		fetchPage();
	}

	// -------------------------------------------------------------------------
	// View toggle
	// -------------------------------------------------------------------------

	function isTableActive() {
		var tv = document.getElementById( 'ecfi-table-view' );
		return tv && tv.style.display !== 'none';
	}

	function setView( view ) {
		var tableView = document.getElementById( 'ecfi-table-view' );
		var cardView  = document.getElementById( 'ecfi-card-view' );

		if ( tableView ) tableView.style.display = ( view === 'table' ) ? '' : 'none';
		if ( cardView )  cardView.style.display  = ( view === 'card'  ) ? '' : 'none';

		document.body.classList.toggle( 'ecfi-table-active', view === 'table' );

		document.querySelectorAll( '.ecfi-view-btn' ).forEach( function ( btn ) {
			btn.classList.toggle( 'active', btn.dataset.view === view );
		} );

		localStorage.setItem( 'ecfi_view_preference', view );
	}

	// -------------------------------------------------------------------------
	// Per-page selector
	// -------------------------------------------------------------------------

	function syncPerPageButtons() {
		document.querySelectorAll( '.ecfi-per-page-btn' ).forEach( function ( btn ) {
			btn.classList.toggle( 'active', parseInt( btn.dataset.size, 10 ) === currentPP );
		} );
	}

	function changePerPage( size ) {
		if ( [ 25, 50, 100 ].indexOf( size ) === -1 ) return;
		if ( Object.keys( dirtyRows ).length > 0 ) {
			if ( ! confirm( cfg.strings.unsavedWarning ) ) return;
			dirtyRows = {};
		}
		currentPP   = size;
		currentPage = 1;
		localStorage.setItem( 'ecfi_per_page', size );
		syncPerPageButtons();
		fetchPage();
	}

	// -------------------------------------------------------------------------
	// AJAX: fetch one page of foundations
	// -------------------------------------------------------------------------

	function fetchPage() {
		showLoading();

		var params = new URLSearchParams( {
			action:   'ecfi_cfw_get_table_page',
			nonce:    cfg.nonce,
			token:    cfg.token,
			page:     currentPage,
			per_page: currentPP,
			search:   currentSrch,
		} );

		fetch( cfg.ajaxUrl, {
			method:  'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body:    params.toString(),
		} )
			.then( function ( r ) { return r.json(); } )
			.then( function ( json ) {
				if ( json.success ) {
					renderRows( json.data );
					renderPagination( json.data );
				} else {
					showError( ( json.data && json.data.message ) || cfg.strings.submitError );
				}
			} )
			.catch( function () {
				showError( cfg.strings.submitError );
			} );
	}

	// -------------------------------------------------------------------------
	// Row rendering
	// -------------------------------------------------------------------------

	function renderRows( data ) {
		if ( ! tableBody ) return;
		tableBody.innerHTML = '';

		if ( ! data.rows || data.rows.length === 0 ) {
			var emptyTr = document.createElement( 'tr' );
			emptyTr.className = 'ecfi-loading-row';
			var emptyTd = document.createElement( 'td' );
			emptyTd.colSpan = 20;
			emptyTd.textContent = cfg.strings.noResults;
			emptyTr.appendChild( emptyTd );
			tableBody.appendChild( emptyTr );
			return;
		}

		data.rows.forEach( function ( row, idx ) {
			var tr = document.createElement( 'tr' );
			tr.dataset.foundationId = row.foundation_id;
			if ( dirtyRows[ row.foundation_id ] ) {
				tr.classList.add( 'ecfi-row-dirty' );
			}

			// Col 0: row number.
			tr.appendChild( makeReadonlyTd(
				data.page_start_index + idx,
				'ecfi-col-sticky ecfi-col-rownum ecfi-readonly'
			) );

			// Col 1: foundation name (frozen left — read-only preview).
			var nameTd = makeReadonlyTd(
				row.post_title || '',
				'ecfi-col-sticky ecfi-col-name ecfi-readonly'
			);
			nameTd.title = "This column is a read-only preview. To edit the name, use the 'Official Name' field in the table.";
			tr.appendChild( nameTd );

			// Editable / readonly field columns (18 cols).
			cfg.fields.forEach( function ( field ) {
				var currentVal = ( row.fields && row.fields[ field.name ] ) || '';

				// Restore dirty value if any.
				if ( dirtyRows[ row.foundation_id ] && dirtyRows[ row.foundation_id ][ field.name ] !== undefined ) {
					currentVal = dirtyRows[ row.foundation_id ][ field.name ];
				}

				if ( field.readonly ) {
					tr.appendChild( makeReadonlyTd( currentVal, 'ecfi-readonly' ) );
					return;
				}

				var td    = document.createElement( 'td' );
				var input;

				if ( field.input === 'select' ) {
					input = document.createElement( 'select' );
					var emptyOpt   = document.createElement( 'option' );
					emptyOpt.value = '';
					emptyOpt.textContent = '—';
					input.appendChild( emptyOpt );
					( field.options || [] ).forEach( function ( opt ) {
						var o = document.createElement( 'option' );
						o.value = opt.slug;
						o.textContent = opt.name;
						input.appendChild( o );
					} );
					input.value = currentVal;
				} else {
					input = document.createElement( 'input' );
					input.type  = field.input || 'text';
					input.value = currentVal;
				}

				var originalVal = ( row.fields && row.fields[ field.name ] ) || '';
				input.dataset.original   = originalVal;
				input.dataset.fieldName  = field.name;
				input.dataset.foundId    = row.foundation_id;

				td.appendChild( input );

				if ( field.input === 'url' ) {
					var urlLink = document.createElement( 'a' );
					urlLink.className = 'ecfi-url-open';
					urlLink.target    = '_blank';
					urlLink.rel       = 'noopener noreferrer';
					urlLink.title     = 'Open in new tab';
					urlLink.textContent = '↗';
					if ( currentVal ) {
						urlLink.href   = currentVal;
					} else {
						urlLink.hidden = true;
					}
					td.appendChild( urlLink );
				}

				tr.appendChild( td );
			} );

			// Col 20: actions (sticky right).
			var tdActions = document.createElement( 'td' );
			tdActions.className = 'ecfi-col-sticky ecfi-col-actions ecfi-col-sticky-right';

			var submitBtn = document.createElement( 'button' );
			submitBtn.className = 'ecfi-submit-btn';
			submitBtn.disabled  = ! ( dirtyRows[ row.foundation_id ] && Object.keys( dirtyRows[ row.foundation_id ] ).length );
			submitBtn.textContent = 'Submit';

			var fullLink = document.createElement( 'a' );
			fullLink.href = '/?ecfi_token=' + encodeURIComponent( cfg.token ) + '&ecfi_foundation=' + row.foundation_id;
			fullLink.className   = 'ecfi-full-form-link';
			fullLink.textContent = 'Full form';

			tdActions.appendChild( submitBtn );
			tdActions.appendChild( fullLink );
			tr.appendChild( tdActions );

			tableBody.appendChild( tr );
		} );
	}

	function makeReadonlyTd( text, className ) {
		var td = document.createElement( 'td' );
		td.className   = className || 'ecfi-readonly';
		td.textContent = text || '';
		return td;
	}

	// -------------------------------------------------------------------------
	// Dirty tracking
	// -------------------------------------------------------------------------

	function onCellChange( e ) {
		var input = e.target;
		if ( ! input.dataset.fieldName ) return;

		var foundId   = input.dataset.foundId;
		var fieldName = input.dataset.fieldName;
		var newVal    = input.value;
		var origVal   = input.dataset.original;

		if ( ! dirtyRows[ foundId ] ) dirtyRows[ foundId ] = {};

		if ( newVal !== origVal ) {
			dirtyRows[ foundId ][ fieldName ] = newVal;
		} else {
			delete dirtyRows[ foundId ][ fieldName ];
		}

		var rowDirty = Object.keys( dirtyRows[ foundId ] ).length > 0;
		if ( ! rowDirty ) delete dirtyRows[ foundId ];

		var tr = input.closest( 'tr' );
		if ( tr ) {
			tr.classList.toggle( 'ecfi-row-dirty', rowDirty );
			var btn = tr.querySelector( '.ecfi-submit-btn' );
			if ( btn ) btn.disabled = ! rowDirty;
		}

		// Keep the URL open-link icon in sync when user edits a URL field.
		if ( input.type === 'url' ) {
			var sibling = input.parentElement && input.parentElement.querySelector( '.ecfi-url-open' );
			if ( sibling ) {
				if ( newVal ) {
					sibling.href   = newVal;
					sibling.hidden = false;
				} else {
					sibling.href   = '';
					sibling.hidden = true;
				}
			}
		}
	}

	// -------------------------------------------------------------------------
	// Submit one row
	// -------------------------------------------------------------------------

	function onTableClick( e ) {
		var btn = e.target.closest( '.ecfi-submit-btn' );
		if ( ! btn || btn.disabled ) return;
		var tr = btn.closest( 'tr' );
		if ( ! tr ) return;
		submitRow( tr.dataset.foundationId, btn, tr );
	}

	function submitRow( foundId, btn, tr ) {
		btn.disabled      = true;
		btn.textContent   = '⏳';  // ⏳

		var fields = dirtyRows[ foundId ] || {};

		var params = new URLSearchParams( {
			action:        'ecfi_cfw_submit_table_row',
			nonce:         cfg.nonce,
			token:         cfg.token,
			foundation_id: foundId,
			fields:        JSON.stringify( fields ),
		} );

		fetch( cfg.ajaxUrl, {
			method:  'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body:    params.toString(),
		} )
			.then( function ( r ) { return r.json(); } )
			.then( function ( json ) {
				if ( json.success ) {
					// Update data-original so the row is no longer dirty.
					delete dirtyRows[ foundId ];
					tr.classList.remove( 'ecfi-row-dirty' );
					tr.querySelectorAll( '[data-field-name]' ).forEach( function ( inp ) {
						inp.dataset.original = inp.value;
					} );
					btn.disabled    = true;
					btn.textContent = '✓';  // ✓
					setTimeout( function () { btn.textContent = 'Submit'; }, 2000 );
					showSuccess( ( json.data && json.data.message ) || cfg.strings.submitSuccess );
				} else {
					var msg = ( json.data && json.data.message ) || cfg.strings.submitError;
					if ( msg === 'No changes detected.' ) {
						delete dirtyRows[ foundId ];
						tr.classList.remove( 'ecfi-row-dirty' );
						showSuccess( cfg.strings.noChanges );
						btn.disabled    = true;
						btn.textContent = 'Submit';
					} else {
						showError( msg );
						btn.disabled    = false;
						btn.textContent = 'Submit';
					}
				}
			} )
			.catch( function () {
				showError( cfg.strings.submitError );
				btn.disabled    = false;
				btn.textContent = 'Submit';
			} );
	}

	// -------------------------------------------------------------------------
	// Pagination
	// -------------------------------------------------------------------------

	function renderPagination( data ) {
		var html = buildPaginHtml( data );
		if ( paginTop ) paginTop.innerHTML = html;
		if ( paginBot ) paginBot.innerHTML = html;

		document.querySelectorAll( '.ecfi-page-btn' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var newPage = parseInt( btn.dataset.page, 10 );
				if ( Object.keys( dirtyRows ).length > 0 ) {
					if ( ! confirm( cfg.strings.unsavedWarning ) ) return;
					dirtyRows = {};
				}
				currentPage = newPage;
				fetchPage();
			} );
		} );
	}

	function buildPaginHtml( data ) {
		var total = data.total || 0;
		var label = total + ' foundation' + ( total !== 1 ? 's' : '' );

		if ( data.total_pages <= 1 ) {
			return '<span class="ecfi-pagination-info">' + escHtml( label ) + '</span>';
		}

		var prev = currentPage > 1
			? '<button class="ecfi-page-btn" data-page="' + ( currentPage - 1 ) + '">&larr; Prev</button>'
			: '';
		var next = currentPage < data.total_pages
			? '<button class="ecfi-page-btn" data-page="' + ( currentPage + 1 ) + '">Next &rarr;</button>'
			: '';
		var info = 'Page ' + currentPage + ' of ' + data.total_pages + ' (' + label + ')';

		return prev + '<span class="ecfi-pagination-info">' + escHtml( info ) + '</span>' + next;
	}

	// -------------------------------------------------------------------------
	// Notices
	// -------------------------------------------------------------------------

	function showLoading() {
		if ( ! tableBody ) return;
		tableBody.innerHTML = '<tr class="ecfi-loading-row"><td colspan="20">' +
			escHtml( cfg.strings.loading ) + '</td></tr>';
	}

	function showSuccess( msg ) {
		if ( ! tableStatus ) return;
		tableStatus.innerHTML = '<div class="ecfi-notice ecfi-notice-success">' + escHtml( msg ) + '</div>';
		setTimeout( function () { tableStatus.innerHTML = ''; }, 6000 );
	}

	function showError( msg ) {
		if ( ! tableStatus ) return;
		tableStatus.innerHTML = '<div class="ecfi-notice ecfi-notice-error">' + escHtml( msg ) + '</div>';
	}

	// -------------------------------------------------------------------------
	// Utility
	// -------------------------------------------------------------------------

	function escHtml( str ) {
		return String( str )
			.replace( /&/g,  '&amp;' )
			.replace( /</g,  '&lt;'  )
			.replace( />/g,  '&gt;'  )
			.replace( /"/g,  '&quot;' )
			.replace( /'/g,  '&#039;' );
	}

	// -------------------------------------------------------------------------
	// Start
	// -------------------------------------------------------------------------

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
