import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { mailCalls, mailLogger, runDueCron } from '../utils/debug-log';
import { mainFlow, OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, no-email (SPEC §5 Must never 3, SPEC §13: the plugin sends nothing off the site):
// activating the plugin, the main flow (log in, edit a page, open our screen), a save on the Sources
// tab and the due cron events make no wp_mail() call. The test-only mu-plugin
// tests/e2e/fixtures/mail-logger.php short-circuits every wp_mail() on pre_wp_mail, so nothing is sent,
// and notes each call with its call stack. None of these flows makes core send mail either, so the
// whole log must stay empty: a mail core sends because of us is caught too. No allow-list: SPEC names none.
// Copied in the shape of the pilot's tests/e2e/org/no-email.spec.ts (Activity Log, #121).
const OURS = 'plugins/performant-product-feed-diagnostics/';

test.describe( 'Org pain suite: no email', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		mailLogger( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		mailLogger( 'off' );
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.deleteAllPages();
	} );

	test( 'activation, the main flow, a sources save and cron send no email', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		mailCalls();

		await setPluginStatus( requestUtils, 'active' );
		await mainFlow( { browser, page, admin, editor, requestUtils } );

		await page.goto( `${ OUR_SCREEN }&tab=sources` );
		await Promise.all( [ page.waitForEvent( 'load' ), page.locator( '#perffeed-sources' ).getByRole( 'button', { name: 'Save changes' } ).click() ] );

		runDueCron();

		const calls = mailCalls();
		console.table( calls.map( ( call ) => ( { subject: call.subject, recipients: call.recipients } ) ) );
		const ours = calls.filter( ( call ) => call.callers.some( ( file ) => file.startsWith( OURS ) ) );
		expect( ours, 'wp_mail() calls made from our files (SPEC §5 Must never 3)' ).toEqual( [] );
		expect( calls, 'wp_mail() calls during flows where core sends none either' ).toEqual( [] );
	} );
} );
