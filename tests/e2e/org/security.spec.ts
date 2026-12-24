import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { APIRequestContext } from '@playwright/test';
import { securityProbe, testsCli, wpCli } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';
import { submitLoginForm } from '../utils/login';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. The PR that adds an entry point
// (a REST route, an admin-ajax or admin-post action) lists it here and adds its refusals: anonymous, a
// subscriber with their own valid nonce, and the administrator with a missing or wrong one.
// tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's own nonce for an
// action (`nonce_for`).
//
// `/performant-feed/v1` is WordPress's own index of our namespace: it lists routes and runs no code of ours.
const REST_INDEX = '/performant-feed/v1';
const REST_ACTIONS: { method: 'GET' | 'POST'; route: string; data?: Record< string, unknown > }[] = [
	{ method: 'POST', route: '/performant-feed/v1/check' },
	{ method: 'POST', route: '/performant-feed/v1/check/cancel' },
	{ method: 'GET', route: '/performant-feed/v1/status' },
	{ method: 'POST', route: '/performant-feed/v1/settings', data: { keep_data: true, warn_missing_gtin: false } },
];
// In the order the routes are registered, which is the order the probe lists them.
const REST: string[] = [ REST_INDEX, ...REST_ACTIONS.map( ( action ) => action.route ) ];
const AJAX: string[] = [];
// The "Check this product" link (SPEC §8 F4): a nonce bound to the product, then `edit_post`.
const CHECK_PRODUCT = 'perffeed_check_product';
const ADMIN_POST: string[] = [ `admin_post_${ CHECK_PRODUCT }` ];
const SUBSCRIBER = 'perffeed-e2e-subscriber';
const PASSWORD = 'perffeed-e2e-Password-1';
const OPTIONS = [ 'perffeed_settings', 'perffeed_run', 'perffeed_last_run' ];

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

/** What our options hold now, so a refused request can be shown to have changed nothing. */
function stored(): string {
	return OPTIONS.map( ( name ) => wpCli( `option get ${ name } --format=json 2>/dev/null` ).trim() ).join( '|' );
}

/** The rows our items table holds for a product (a re-check writes them). */
function itemRows( product: number ): number {
	return Number( testsCli( `wp eval 'global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}perffeed_items WHERE product_id = %d", ${ product } ) );'` ).trim() );
}

function forgetItemRows( product: number ): void {
	testsCli( `wp eval 'global $wpdb; $wpdb->delete( $wpdb->prefix . "perffeed_items", array( "product_id" => ${ product } ) );'` );
}

async function send( request: APIRequestContext, action: ( typeof REST_ACTIONS )[ number ], nonce?: string ) {
	return request.fetch( `/index.php?rest_route=${ action.route }`, {
		method: action.method,
		data: action.data,
		headers: nonce === undefined ? {} : { 'X-WP-Nonce': nonce },
		failOnStatusCode: false,
	} );
}

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
		wpCli( `user create ${ SUBSCRIBER } ${ SUBSCRIBER }@example.test --role=subscriber --user_pass=${ PASSWORD }` );
	} );

	test.afterAll( () => {
		securityProbe( 'off' );
		wpCli( `user delete ${ SUBSCRIBER } --yes` );
	} );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	test( 'REST routes refuse anonymous users, subscribers and a missing or wrong nonce', async ( { browser, page } ) => {
		const before = stored();

		const anonymous = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		for ( const action of REST_ACTIONS ) {
			const response = await send( anonymous.request, action );
			expect( response.status(), `${ action.method } ${ action.route } anonymous` ).toBe( 401 );
		}
		await anonymous.close();

		// A subscriber with a valid nonce of their own: logged in, but without the capability.
		const subscriber = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		await submitLoginForm( await subscriber.newPage(), SUBSCRIBER, PASSWORD );
		const probe = await subscriber.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=wp_rest' );
		const nonce = ( ( await probe.json() ) as Probe ).nonce;
		expect( nonce, "the subscriber's own REST nonce" ).not.toBe( '' );
		for ( const action of REST_ACTIONS ) {
			const response = await send( subscriber.request, action, nonce );
			expect( response.status(), `${ action.method } ${ action.route } subscriber` ).toBe( 403 );
		}
		await subscriber.close();

		// The administrator's cookie with no nonce (not logged in as far as REST is concerned) and with a wrong one.
		for ( const action of REST_ACTIONS ) {
			const missing = await send( page.request, action );
			expect( missing.status(), `${ action.method } ${ action.route } administrator, no nonce` ).toBe( 401 );
			const wrong = await send( page.request, action, '0123456789' );
			expect( wrong.status(), `${ action.method } ${ action.route } administrator, wrong nonce` ).toBe( 403 );
		}

		expect( stored(), 'nothing changed' ).toBe( before );
	} );

	test( 'the "Check this product" link refuses anonymous users, subscribers and a missing or wrong nonce', async ( { browser, page, requestUtils } ) => {
		const product = ( await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: `Security Lab ${ Date.now() }`, type: 'simple', status: 'publish' },
		} ) ) as { id: number };
		forgetItemRows( product.id );
		const link = ( nonce: string ) => `/wp-admin/admin-post.php?action=${ CHECK_PRODUCT }&product=${ product.id }&_wpnonce=${ nonce }`;

		// Logged out: there is no `nopriv` hook for the action, so nothing of ours runs (the rows below prove it).
		const anonymous = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const refused = await anonymous.request.get( link( '0123456789' ), { failOnStatusCode: false, maxRedirects: 0 } );
		expect( refused.status(), 'anonymous' ).not.toBe( 500 );
		await anonymous.close();

		// A subscriber with a valid nonce for this very product: the nonce passes, the capability does not.
		const subscriber = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		await submitLoginForm( await subscriber.newPage(), SUBSCRIBER, PASSWORD );
		const probe = await subscriber.request.get( `/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=${ CHECK_PRODUCT }_${ product.id }` );
		const nonce = ( ( await probe.json() ) as Probe ).nonce;
		expect( nonce, "the subscriber's own nonce" ).not.toBe( '' );
		const forbidden = await subscriber.request.get( link( nonce ), { failOnStatusCode: false, maxRedirects: 0 } );
		expect( forbidden.status(), 'subscriber' ).toBe( 403 );
		await subscriber.close();

		// The administrator with no nonce and with a wrong one: WordPress's "link expired" page.
		for ( const wrong of [ '', '0123456789' ] ) {
			const expired = await page.request.get( link( wrong ), { failOnStatusCode: false, maxRedirects: 0 } );
			expect( expired.status(), `administrator, nonce "${ wrong }"` ).toBe( 403 );
		}

		expect( itemRows( product.id ), 'nothing was checked' ).toBe( 0 );
		await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ product.id }`, params: { force: true } } );
	} );
} );
