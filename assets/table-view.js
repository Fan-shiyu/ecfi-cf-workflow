/* ECFI CF Workflow — table-view JS. Vanilla, no jQuery. */
( function () {
	'use strict';

	var cfg          = window.ecfiTable;
	var currentPage  = 1;
	var currentPP    = parseInt( localStorage.getItem( 'ecfi_per_page' ) || cfg.defaultPerPage, 10 );
	var currentSrch  = '';
	var dirtyRows    = {};
	var dirtyNames   = {}; // foundation_id -> post_title, populated for every rendered row (survives paging away).
	var batchRunning = false;
	var searchTimer  = null;

	// DOM refs — set in init().
	var tableBody;
	var paginTop;
	var paginBot;
	var tableStatus;
	var submitAllBtn;

	// -------------------------------------------------------------------------
	// Bootstrap
	// -------------------------------------------------------------------------

	function init() {
		tableBody     = document.getElementById( 'ecfi-table-body' );
		paginTop      = document.getElementById( 'ecfi-pagination-top' );
		paginBot      = document.getElementById( 'ecfi-pagination-bottom' );
		tableStatus   = document.getElementById( 'ecfi-table-status' );
		submitAllBtn  = document.getElementById( 'ecfi-submit-all-btn' );

		if ( submitAllBtn ) {
			submitAllBtn.addEventListener( 'click', onSubmitAllClick );
		}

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
					if ( ! isTableActive() || batchRunning ) return;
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

		// Status-definition tooltip (Org Status column header) — fixed to
		// escape the table wrapper's scroll clipping, positioned in JS.
		setupHelpTooltips();

		// Initial data fetch.
		fetchPage();
	}

	// -------------------------------------------------------------------------
	// Status-definition tooltip (Org Status column header)
	// -------------------------------------------------------------------------

	/**
	 * The tooltip is CSS `position: fixed` (see table-view.css) so it isn't
	 * clipped by the table wrapper's `overflow: auto` — but fixed elements
	 * still need real on-screen coordinates, which only JS can compute. This
	 * runs once at init (the header markup is static, never re-rendered by
	 * fetchPage()), positioning the tooltip from the help icon's actual
	 * bounding rect just as it's about to become visible.
	 */
	function setupHelpTooltips() {
		document.querySelectorAll( '.ecfi-thead-cols .ecfi-help-wrap' ).forEach( function ( wrap ) {
			var icon    = wrap.querySelector( '.ecfi-help-icon' );
			var tooltip = wrap.querySelector( '.ecfi-help-tooltip' );

			if ( ! icon || ! tooltip ) return;

			function position() {
				var rect    = icon.getBoundingClientRect();
				var top     = rect.bottom + 6;
				var left    = rect.left;
				var maxLeft = window.innerWidth - tooltip.offsetWidth - 8;

				if ( left > maxLeft ) {
					left = Math.max( 8, maxLeft );
				}

				tooltip.style.top  = top + 'px';
				tooltip.style.left = left + 'px';
			}

			icon.addEventListener( 'mouseenter', position );
			icon.addEventListener( 'focus', position );
		} );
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
		if ( batchRunning ) return;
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
					updateSubmitAllButton();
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
			emptyTd.colSpan = cfg.totalColumns;
			emptyTd.textContent = cfg.strings.noResults;
			emptyTr.appendChild( emptyTd );
			tableBody.appendChild( emptyTr );
			return;
		}

		data.rows.forEach( function ( row, idx ) {
			var tr = document.createElement( 'tr' );
			tr.dataset.foundationId = row.foundation_id;
			dirtyNames[ row.foundation_id ] = row.post_title || '';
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

				// Custom text fields get a soft CSS truncate + a title
				// tooltip showing the full value — presentational only,
				// the full value is still always stored/submitted.
				if ( field.truncate ) {
					input.classList.add( 'ecfi-truncate' );
					input.title = currentVal;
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
			submitBtn.disabled  = batchRunning || ! ( dirtyRows[ row.foundation_id ] && Object.keys( dirtyRows[ row.foundation_id ] ).length );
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

		// Keep the truncate tooltip showing the current (possibly edited)
		// full value, not the stale original.
		if ( input.classList.contains( 'ecfi-truncate' ) ) {
			input.title = newVal;
		}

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

		updateSubmitAllButton();
	}

	// -------------------------------------------------------------------------
	// Submit All button state
	// -------------------------------------------------------------------------

	function updateSubmitAllButton() {
		if ( ! submitAllBtn ) return;

		var count = Object.keys( dirtyRows ).length;
		submitAllBtn.disabled = batchRunning || count === 0;
		submitAllBtn.textContent = count > 0
			? cfg.strings.submitAllLabel + ' (' + count + ' row' + ( count !== 1 ? 's' : '' ) + ')'
			: cfg.strings.submitAllLabel;
	}

	// -------------------------------------------------------------------------
	// Shared result handling — used by both single-row submit and the bulk loop
	// -------------------------------------------------------------------------

	/**
	 * Applies one ajax_submit_table_row() response to client state: updates
	 * dirtyRows/dirtyNames precisely per the 4-status contract, and updates the
	 * row's DOM (dirty class, submit button, input data-original) when that row
	 * is on the currently-rendered page ( tr !== null ). Returns a normalized
	 * result object for the caller (single-row UI feedback, or bulk summary).
	 *
	 * @param {string}      foundId Foundation ID (string form, matches dirtyRows keys).
	 * @param {HTMLElement|null} tr  The row's <tr>, or null if not on the current page.
	 * @param {Object}      json    The parsed AJAX response body ({success, data}).
	 * @return {Object} {status, fieldCount, rejected, message}
	 */
	function applySubmitResult( foundId, tr, json ) {
		var data         = json.data || {};
		var status       = data.status || ( json.success ? 'success' : 'error' );
		var fieldCount   = data.field_count || 0;
		var rejected     = data.rejected || [];
		var message      = data.message || '';
		var submissionId = data.submission_id || '';

		var rejectedFieldNames = rejected.map( function ( r ) { return r.field; } );

		if ( 'success' === status || 'no_changes' === status ) {
			delete dirtyRows[ foundId ];
			if ( tr ) {
				tr.classList.remove( 'ecfi-row-dirty' );
				tr.querySelectorAll( '[data-field-name]' ).forEach( function ( inp ) {
					inp.dataset.original = inp.value;
				} );
			}
		} else if ( 'partial' === status ) {
			if ( dirtyRows[ foundId ] ) {
				Object.keys( dirtyRows[ foundId ] ).forEach( function ( fieldName ) {
					if ( rejectedFieldNames.indexOf( fieldName ) === -1 ) {
						delete dirtyRows[ foundId ][ fieldName ];
						if ( tr ) {
							var inp = tr.querySelector( '[data-field-name="' + fieldName + '"]' );
							if ( inp ) inp.dataset.original = inp.value;
						}
					}
				} );
				if ( Object.keys( dirtyRows[ foundId ] ).length === 0 ) {
					delete dirtyRows[ foundId ];
				}
			}
			if ( tr ) {
				tr.classList.toggle( 'ecfi-row-dirty', !! dirtyRows[ foundId ] );
			}
		}
		// 'error' — leave dirtyRows[foundId] and the DOM entirely untouched.

		if ( tr ) {
			var btn = tr.querySelector( '.ecfi-submit-btn' );
			if ( btn ) btn.disabled = batchRunning || ! dirtyRows[ foundId ];
		}

		updateSubmitAllButton();

		return { status: status, fieldCount: fieldCount, rejected: rejected, message: message, submissionId: submissionId };
	}

	// -------------------------------------------------------------------------
	// Submit one row
	// -------------------------------------------------------------------------

	function onTableClick( e ) {
		if ( batchRunning ) return;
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
				var result = applySubmitResult( foundId, tr, json );

				if ( 'success' === result.status ) {
					btn.textContent = '✓';  // ✓
					setTimeout( function () { btn.textContent = 'Submit'; }, 2000 );
					showSuccess( result.message || cfg.strings.submitSuccess );
				} else if ( 'no_changes' === result.status ) {
					btn.textContent = 'Submit';
					showSuccess( cfg.strings.noChanges );
				} else if ( 'partial' === result.status ) {
					btn.textContent = 'Submit';
					showWarning( result.message, result.rejected );
				} else {
					btn.textContent = 'Submit';
					showError( result.message || cfg.strings.submitError );
				}
			} )
			.catch( function () {
				showError( cfg.strings.submitError );
				btn.disabled    = false;
				btn.textContent = 'Submit';
			} );
	}

	// -------------------------------------------------------------------------
	// Submit all changes (bulk)
	// -------------------------------------------------------------------------

	function setBatchControlsDisabled( disabled ) {
		if ( submitAllBtn ) submitAllBtn.disabled = disabled || Object.keys( dirtyRows ).length === 0;

		document.querySelectorAll( '.ecfi-submit-btn' ).forEach( function ( btn ) {
			var tr = btn.closest( 'tr' );
			var foundId = tr ? tr.dataset.foundationId : null;
			btn.disabled = disabled || ! ( foundId && dirtyRows[ foundId ] );
		} );

		document.querySelectorAll( '.ecfi-page-btn, .ecfi-per-page-btn, .ecfi-view-btn' ).forEach( function ( btn ) {
			btn.disabled = disabled;
		} );

		var searchInput = document.getElementById( 'ecfi-search' );
		if ( searchInput ) searchInput.disabled = disabled;
	}

	function onSubmitAllClick() {
		if ( batchRunning ) return;

		var ids = Object.keys( dirtyRows );
		if ( ids.length === 0 ) return;

		var names = ids.map( function ( id ) { return dirtyNames[ id ] || ( 'Foundation #' + id ); } );
		var confirmMsg = ( cfg.strings.submitAllConfirm || 'Submit changes for %d foundation(s)?' )
			.replace( '%d', ids.length ) + '\n\n' + names.join( '\n' );

		if ( ! window.confirm( confirmMsg ) ) return;

		runBulkSubmit( ids );
	}

	function runBulkSubmit( ids ) {
		batchRunning = true;
		setBatchControlsDisabled( true );

		var results = [];
		var total   = ids.length;
		var i       = 0;

		function next() {
			if ( i >= total ) {
				finishBulkSubmit( results );
				return;
			}

			var foundId = ids[ i ];
			i++;

			showProgress(
				( cfg.strings.submittingProgress || 'Submitting %current% of %total%…' )
					.replace( '%current%', i )
					.replace( '%total%', total )
			);

			var tr     = tableBody ? tableBody.querySelector( '[data-foundation-id="' + foundId + '"]' ) : null;
			var fields = dirtyRows[ foundId ] || {};

			var params = new URLSearchParams( {
				action:        'ecfi_cfw_submit_table_row',
				nonce:         cfg.nonce,
				token:         cfg.token,
				foundation_id: foundId,
				fields:        JSON.stringify( fields ),
				bulk:          '1',
			} );

			fetch( cfg.ajaxUrl, {
				method:  'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body:    params.toString(),
			} )
				.then( function ( r ) { return r.json(); } )
				.then( function ( json ) {
					var result = applySubmitResult( foundId, tr, json );
					results.push( {
						foundationId: foundId,
						name:         dirtyNames[ foundId ] || ( 'Foundation #' + foundId ),
						status:       result.status,
						fieldCount:   result.fieldCount,
						rejected:     result.rejected,
						submissionId: result.submissionId,
					} );
				} )
				.catch( function () {
					results.push( {
						foundationId: foundId,
						name:         dirtyNames[ foundId ] || ( 'Foundation #' + foundId ),
						status:       'error',
						fieldCount:   0,
						rejected:     [],
						submissionId: '',
					} );
				} )
				.then( next );
		}

		next();
	}

	function finishBulkSubmit( results ) {
		// Consolidated notifications — best-effort, never blocks or retries the batch.
		// toNotify (Kamil-relevant, unchanged from Item 5) only counts foundations
		// with a real save — it alone drives the "notification may not have been
		// sent" warning below. toConfirm (collaborator-relevant, wider) includes
		// every success/partial foundation regardless of field count, since even
		// an all-rejected partial should tell the collaborator their field needs
		// resubmitting — the request still needs sending even when toNotify is
		// empty, so the two must stay separate rather than reusing one filter.
		var toNotify = results.filter( function ( r ) {
			return ( 'success' === r.status || 'partial' === r.status ) && r.fieldCount > 0;
		} );
		var toConfirm = results.filter( function ( r ) {
			return 'success' === r.status || 'partial' === r.status;
		} );

		var notifyPromise;
		if ( toConfirm.length > 0 ) {
			var params = new URLSearchParams( {
				action:      'ecfi_cfw_submit_bulk_notify',
				nonce:       cfg.nonce,
				token:       cfg.token,
				foundations: JSON.stringify( toConfirm.map( function ( r ) {
					return {
						foundation_id:   r.foundationId,
						field_count:     r.fieldCount,
						submission_id:   r.submissionId,
						rejected_fields: ( r.rejected || [] ).map( function ( x ) { return x.field; } ),
					};
				} ) ),
			} );

			notifyPromise = fetch( cfg.ajaxUrl, {
				method:  'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body:    params.toString(),
			} )
				.then( function ( r ) { return r.json(); } )
				.then( function ( json ) { return !! ( json.success && json.data && json.data.sent ); } )
				.catch( function () { return false; } );
		} else {
			notifyPromise = Promise.resolve( true ); // Nothing to notify — not a failure.
		}

		notifyPromise.then( function ( notifySucceeded ) {
			renderBulkSummary( results, toNotify.length > 0 && ! notifySucceeded );
			batchRunning = false;
			setBatchControlsDisabled( false );
			updateSubmitAllButton();
		} );
	}

	function renderBulkSummary( results, notifyFailed ) {
		var succeeded = results.filter( function ( r ) { return 'success' === r.status; } ).length;
		var noChanges = results.filter( function ( r ) { return 'no_changes' === r.status; } ).length;
		var partial   = results.filter( function ( r ) { return 'partial' === r.status; } );
		var errored   = results.filter( function ( r ) { return 'error' === r.status; } );

		var parts = [];
		parts.push(
			'Submitted ' + succeeded + ' of ' + results.length + ' foundation' + ( results.length !== 1 ? 's' : '' ) + ' successfully.'
		);
		if ( noChanges > 0 ) {
			parts.push( noChanges + ' had no changes to submit.' );
		}
		if ( partial.length > 0 ) {
			parts.push( partial.length + ' had a field rejected (see below) and need' + ( partial.length === 1 ? 's' : '' ) + ' your attention.' );
		}
		if ( errored.length > 0 ) {
			parts.push( errored.length + ' failed to save and need' + ( errored.length === 1 ? 's' : '' ) + ' to be retried.' );
		}
		if ( notifyFailed ) {
			parts.push( cfg.strings.bulkNotifyFailed || 'Changes were saved, but the summary notification email may not have been sent.' );
		}

		var issues = [];
		partial.forEach( function ( r ) {
			var reasons = r.rejected.map( function ( f ) { return f.message || f.label; } ).join( '; ' );
			issues.push( { message: r.name + ': ' + reasons } );
		} );
		errored.forEach( function ( r ) {
			issues.push( { message: r.name + ': did not save — please try again.' } );
		} );

		if ( partial.length > 0 || errored.length > 0 ) {
			showWarning( parts.join( ' ' ), issues );
		} else {
			showSuccess( parts.join( ' ' ) );
		}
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
				if ( batchRunning ) return;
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
		tableBody.innerHTML = '<tr class="ecfi-loading-row"><td colspan="' + cfg.totalColumns + '">' +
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

	function showWarning( msg, rejectedList ) {
		if ( ! tableStatus ) return;
		var html = '<div class="ecfi-notice ecfi-notice-warning">' + escHtml( msg );
		if ( rejectedList && rejectedList.length ) {
			html += '<ul class="ecfi-bulk-summary-list">';
			rejectedList.forEach( function ( r ) {
				html += '<li>' + escHtml( r.message || r.label ) + '</li>';
			} );
			html += '</ul>';
		}
		html += '</div>';
		tableStatus.innerHTML = html;
	}

	function showProgress( msg ) {
		if ( ! tableStatus ) return;
		tableStatus.innerHTML = '<div class="ecfi-notice ecfi-notice-progress">' + escHtml( msg ) + '</div>';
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
