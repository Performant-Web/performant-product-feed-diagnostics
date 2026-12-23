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
