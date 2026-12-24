import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

// The screen's main flow (SPEC §8 F5, F1): empty state, Check now, progress, the green line.
const EMPTY_STATE = 'Nothing checked yet. Check now reads every published product in this store and compares it with Google\'s product data rules. Nothing leaves this site.';
const REST_BASE = '/wp-json/performant-feed/v1/';

test( 'Check now runs a check and shows the green line', async ( { admin, page, requestUtils } ) => {
	// The empty state shows only when there is no last run; earlier specs leave one behind.
	testsCli( 'wp option delete perffeed_last_run || true' );
	for ( const name of [ 'Screen A', 'Screen B', 'Screen C' ] ) {
		await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name, type: 'simple', regular_price: '10', status: 'publish' },
		} );
	}
	// Any console error fails the spec, except the admin bar's avatar: WordPress core loads it from
	// secure.gravatar.com, and a machine with no outside network refuses it (net::ERR). Nothing of ours
	// makes that request, so only that host's avatar URLs are skipped; a failed /status or /check still fails.
	const errors: string[] = [];
	const refused: string[] = [];
	const GRAVATAR = 'https://secure.gravatar.com/avatar/';
	page.on( 'console', ( message ) => {
		if ( message.type() === 'error' && ! message.location().url.startsWith( GRAVATAR ) ) {
			errors.push( `${ message.text() } @ ${ message.location().url }` );
		}
	} );
	page.on( 'response', ( response ) => {
		if ( response.url().includes( REST_BASE ) && response.status() >= 400 ) {
			refused.push( `${ response.status() } ${ response.url() }` );
		}
	} );

	await admin.visitAdminPage( 'admin.php', 'page=perffeed' );
	await expect( page.getByRole( 'heading', { name: 'Product Feed Diagnostics' } ) ).toBeVisible();
	await expect( page.locator( '#perffeed-header' ) ).toContainText( EMPTY_STATE );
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
	expect( refused ).toEqual( [] );
} );
