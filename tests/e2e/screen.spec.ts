import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

// A fresh site has no run: earlier specs leave one, and the empty state is what a new store sees.
test.beforeAll( () => {
	testsCli( 'wp option delete perffeed_run perffeed_last_run' );
} );

// The screen's main flow (SPEC §8 F5, F1): empty state, Check now, progress, the green line.
test( 'Check now runs a check and shows the green line', async ( { admin, page, requestUtils } ) => {
	for ( const name of [ 'Screen A', 'Screen B', 'Screen C' ] ) {
		await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name, type: 'simple', regular_price: '10', status: 'publish' },
		} );
	}
	const errors: string[] = [];
	const failed: string[] = [];
	page.on( 'console', ( message ) => {
		// The admin bar's avatar from secure.gravatar.com is core's, not ours; the sandbox refuses it.
		const url = message.location()?.url ?? '';
		if ( message.type() === 'error' && ! url.includes( 'secure.gravatar.com/avatar/' ) ) {
			errors.push( message.text() );
		}
	} );
	page.on( 'response', ( response ) => {
		if ( response.url().includes( '/wp-json/performant-feed/v1/' ) && response.status() >= 400 ) {
			failed.push( `${ response.status() } ${ response.url() }` );
		}
	} );

	await admin.visitAdminPage( 'admin.php', 'page=perffeed' );
	await expect( page.getByRole( 'heading', { name: 'Product Feed Diagnostics' } ) ).toBeVisible();
	await expect( page.locator( '#perffeed-header' ) ).toContainText(
		"Nothing checked yet. Check now reads every published product in this store and compares it with Google's product data rules. Nothing leaves this site."
	);
	await expect( page.getByRole( 'button', { name: 'Check now' } ) ).toBeVisible();
	await page.getByRole( 'button', { name: 'Check now' } ).click();
	await expect( page.locator( '#perffeed-progress' ) ).toBeVisible();

	// Drive the run the way WP-Cron would, while the page polls.
	await expect( async () => {
		await page.request.get( '/wp-cron.php?doing_wp_cron' );
		await expect( page.locator( '#perffeed-progress' ) ).toBeHidden( { timeout: 4000 } );
	} ).toPass( { timeout: 60000 } );
	// The header keeps the last run's line while a run is in progress (SPEC §8 F5), and an earlier spec leaves
	// one: it is the new run's only once the page has reloaded and the progress is gone.
	await expect( page.locator( '#perffeed-header.notice-success' ) ).toBeVisible();
	await expect( page.locator( '#perffeed-header' ) ).toContainText( /Last check .*: \d+ products checked\./ );
	expect( errors ).toEqual( [] );
	expect( failed ).toEqual( [] );
} );

// The search box (SPEC §8 F7): type, search, see the matches and Clear search, clear it.
test( 'Search products narrows the Problems list and Clear search undoes it', async ( { admin, page } ) => {
	await admin.visitAdminPage( 'admin.php', 'page=perffeed&tab=problems&view=all' );
	const box = page.getByRole( 'searchbox', { name: 'Search products' } );
	await box.fill( 'Screen A' );
	await page.getByRole( 'button', { name: 'Search products' } ).click();
	await expect( page.getByRole( 'link', { name: 'Clear search' } ) ).toBeVisible();
	// The first test creates Screen A, B and C through the REST API; the Check now run lists them with problems.
	await expect( page.locator( '.perffeed-screen' ) ).toContainText( 'Screen A' );
	await expect( page.locator( '.perffeed-screen' ) ).not.toContainText( 'Screen B' );
	await page.getByRole( 'link', { name: 'Clear search' } ).click();
	await expect( page.getByRole( 'link', { name: 'Clear search' } ) ).toHaveCount( 0 );
	await expect( page.locator( '.perffeed-screen' ) ).toContainText( 'Screen B' );
} );
