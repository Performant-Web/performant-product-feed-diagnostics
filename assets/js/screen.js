/* Check now, progress and Cancel (SPEC §8 F5). Plain JavaScript; the server renders the page. */
( function () {
	const apiFetch = window.wp && window.wp.apiFetch;
	const root = document.querySelector( '[data-perffeed-screen]' );
	if ( ! apiFetch || ! root ) {
		return;
	}
	const base = '/performant-feed/v1';
	const checkButton = document.getElementById( 'perffeed-check' );
	const cancelButton = document.getElementById( 'perffeed-cancel' );
	const progress = document.getElementById( 'perffeed-progress' );
	const header = document.getElementById( 'perffeed-header' );
	let timer = null;

	function show( el, visible ) {
		el.hidden = ! visible;
	}

	function showProgress( body ) {
		const template =
			body.total === 1 ? progress.dataset.one : progress.dataset.many;
		progress.textContent = template
			.replace( '%1$d', body.done )
			.replace( '%2$d', body.total );
		show( progress, true );
	}

	function showWaiting( body ) {
		const text = header && header.querySelector( '.perffeed-header-text' );
		if ( text ) {
			text.textContent = body.header.text;
			header.className = 'notice inline notice-warning';
		}
	}

	function update( body ) {
		if ( ! body.running ) {
			window.location.reload();
			return;
		}
		show( checkButton, false );
		show( cancelButton, true );
		showProgress( body );
		if ( body.waiting ) {
			showWaiting( body );
		}
		poll();
	}

	function poll() {
		window.clearTimeout( timer );
		timer = window.setTimeout( function () {
			apiFetch( { path: base + '/status' } ).then( update, poll );
		}, 3000 );
	}

	function fail( error ) {
		progress.textContent = ( error && error.message ) || '';
		show( progress, true );
	}

	function field( form, name ) {
		return form.elements[ name ];
	}

	function source( form, group ) {
		const choice = form.querySelector(
			'input[name="' + group + '_source"]:checked'
		);
		if ( ! choice ) {
			return undefined;
		}
		if ( choice.value === 'attribute' ) {
			return 'attribute:' + field( form, 'brand_attribute' ).value;
		}
		if ( choice.value === 'meta' ) {
			return 'meta:' + field( form, group + '_meta' ).value.trim();
		}
		return choice.value;
	}

	function settingsOf( form ) {
		if ( form.dataset.perffeedForm === 'foot' ) {
			return { keep_data: field( form, 'keep_data' ).checked };
		}
		if ( form.dataset.perffeedForm === 'schedule' ) {
			const choice = form.querySelector(
				'input[name="schedule"]:checked'
			);
			return { schedule: choice ? choice.value : undefined };
		}
		return {
			brand_source: source( form, 'brand' ),
			gtin_source: source( form, 'gtin' ),
			warn_missing_gtin: field( form, 'warn_missing_gtin' ).checked,
		};
	}

	function showError( message ) {
		const box =
			document.getElementById( 'perffeed-settings-notice' ) || root;
		const notice = document.createElement( 'div' );
		notice.className = 'notice notice-error inline';
		const text = document.createElement( 'p' );
		text.textContent = message;
		notice.appendChild( text );
		box.replaceChildren( notice );
	}

	function showSaved( message ) {
		const box = document.getElementById( 'perffeed-settings-notice' );
		if ( ! box ) {
			return;
		}
		const notice = document.createElement( 'div' );
		notice.className = 'notice notice-success inline';
		const text = document.createElement( 'p' );
		text.textContent = message;
		notice.appendChild( text );
		box.replaceChildren( notice );
	}

	function scheduleSaved( form, response ) {
		document.getElementById( 'perffeed-schedule-line' ).textContent =
			( response && response.schedule_line ) || '';
		showSaved( form.dataset.saved || '' );
	}

	function scheduleFailed( form, error ) {
		const message = ( error && error.message ) || '';
		showError( message );
		const off = form.querySelector( 'input[name="schedule"][value="off"]' );
		if ( off ) {
			off.checked = true;
		}
		document.getElementById( 'perffeed-schedule-line' ).textContent =
			message;
	}

	root.querySelectorAll( 'form[data-perffeed-form]' ).forEach(
		function ( form ) {
			form.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				apiFetch( {
					path: base + '/settings',
					method: 'POST',
					data: settingsOf( form ),
				} ).then(
					function ( response ) {
						if ( form.dataset.perffeedForm === 'schedule' ) {
							scheduleSaved( form, response );
							return;
						}
						window.location.reload();
					},
					function ( error ) {
						if ( form.dataset.perffeedForm === 'schedule' ) {
							scheduleFailed( form, error );
							return;
						}
						showError( ( error && error.message ) || '' );
					}
				);
			} );
		}
	);

	if ( checkButton ) {
		checkButton.addEventListener( 'click', function () {
			checkButton.disabled = true;
			apiFetch( { path: base + '/check', method: 'POST' } ).then(
				update,
				function ( error ) {
					checkButton.disabled = false;
					fail( error );
				}
			);
		} );
	}

	if ( cancelButton ) {
		cancelButton.addEventListener( 'click', function () {
			cancelButton.disabled = true;
			apiFetch( { path: base + '/check/cancel', method: 'POST' } ).then(
				function () {
					window.location.reload();
				},
				fail
			);
		} );
		if ( ! cancelButton.hidden ) {
			poll();
		}
	}
} )();
