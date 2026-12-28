import { test, expect, type Locator, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';

// Org pain suite, admin-visual (QUALITY §3, design-guidance 10 and 12): screenshots of our three screens
// (Problems, Rules and Sources under WooCommerce → Product Feed Diagnostics), left-to-right and then
// right-to-left. Each screen is captured and attached to the report, with dates, times and the WordPress version
// in the footer masked, so the captures match from run to run. Comparing against baselines is a later change
// (the baseline update in bin/check makes them). The right-to-left fixture is a test-only mu-plugin that this
// spec copies in and removes again.

const SCREEN = '/wp-admin/admin.php?page=perffeed';
const PLUGIN_PATH = 'wp-content/plugins/performant-product-feed-diagnostics/';
const RTL_SRC = `${ PLUGIN_PATH }tests/e2e/fixtures/rtl-switch.php`;
const RTL = 'wp-content/mu-plugins/perffeed-rtl-switch.php';
const TABS = [ 'problems', 'rules', 'sources' ] as const;

/** Hide what changes between runs: dates and times, and the WordPress version in the footer. */
function dynamicParts( page: Page ): Locator[] {
	return [
		page.locator( 'time, input[type="date"], input[type="time"]' ),
		page.locator( '#footer-upgrade' ),
	];
}

/**
 * Capture the admin content area and attach it to the report. No baseline is compared yet: baselines come from
 * the baseline update, and toHaveScreenshot would fail every run until they exist. Once they do, this becomes
 * toHaveScreenshot with the same masks.
 */
async function expectScreen( page: Page, name: string ): Promise< void > {
	const shot = await page.locator( '#wpbody-content' ).screenshot( {
		mask: dynamicParts( page ),
		animations: 'disabled',
	} );
	await test.info().attach( `admin-visual-${ name }`, { body: shot, contentType: 'image/png' } );
}

/** Each of our three screens, shot in the current text direction. */
async function shootThreeScreens( page: Page, suffix: string ): Promise< void > {
	for ( const tab of TABS ) {
		await test.step( `${ tab } ${ suffix }`, async () => {
			await page.goto( `${ SCREEN }&tab=${ tab }` );
			await expect( page.locator( '.nav-tab-active' ) ).toHaveAttribute( 'href', new RegExp( `tab=${ tab }` ) );
			await expectScreen( page, `${ tab }-${ suffix }` );
		} );
	}
}

test.describe( 'Org pain suite: admin visual, left-to-right', () => {
	test.beforeAll( () => {
		testsCli( 'wp option delete perffeed_run perffeed_last_run || true' );
	} );

	test( 'our three screens in left-to-right', async ( { page } ) => {
		await shootThreeScreens( page, 'ltr' );
	} );
} );

test.describe( 'Org pain suite: admin visual, right-to-left', () => {
	test.beforeAll( () => {
		testsCli( `mkdir -p wp-content/mu-plugins && cp ${ RTL_SRC } ${ RTL }` );
	} );

	test.afterAll( () => {
		testsCli( `rm -f ${ RTL }` );
	} );

	test( 'our three screens in right-to-left', async ( { page } ) => {
		await page.goto( SCREEN );
		await expect( page.locator( 'html' ) ).toHaveAttribute( 'dir', 'rtl' );
		await shootThreeScreens( page, 'rtl' );
	} );
} );
