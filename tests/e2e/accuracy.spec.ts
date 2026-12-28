import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

// Accuracy (SPEC §8 F5): what the screens say equals what WP-CLI reads from the same state. The source of truth
// is `wp performant-feed list` and direct product queries (`wp eval` on WooCommerce's own data), not the screen.

const PREFIX = 'Accuracy spec product';
const PRICE_MISSING = 3; // priced nowhere
const TITLE_LONG = 2; // a title over 150 characters
const LONG_TITLE = `${ PREFIX } ${ 'long title '.repeat( 15 ) }`.trim();

type Problem = { product_id: string; item_id: string; rule: string; level: string };

function wp( args: string ): string {
	return testsCli( `wp ${ args }` );
}

function problems(): Problem[] {
	const out = wp( 'performant-feed list --format=json' ).trim();
	return out.startsWith( '[' ) ? JSON.parse( out ) : [];
}

/** Published simple products, read straight from WooCommerce: how many have no price above zero, and how many a title over 150 characters. */
function productCounts(): { priceMissing: number; titleLong: number } {
	const code =
		'$n = array( "p" => 0, "t" => 0 ); foreach ( wc_get_products( array( "status" => "publish", "type" => "simple", "limit" => -1 ) ) as $p ) { if ( ! is_numeric( $p->get_regular_price() ) || (float) $p->get_regular_price() <= 0 ) { $n["p"]++; } if ( mb_strlen( $p->get_name(), "UTF-8" ) > 150 ) { $n["t"]++; } } echo wp_json_encode( $n );';
	const n = JSON.parse( wp( `eval '${ code }'` ) );
	return { priceMissing: n.p, titleLong: n.t };
}

const distinct = ( rows: Problem[], key: 'product_id' | 'item_id' ) => new Set( rows.map( ( row ) => row[ key ] ) ).size;

test.beforeAll( async ( { requestUtils } ) => {
	for ( let i = 0; i < PRICE_MISSING; i++ ) {
		await requestUtils.rest( { method: 'POST', path: '/wc/v3/products', data: { name: `${ PREFIX } no price ${ i }`, type: 'simple', status: 'publish' } } );
	}
	for ( let i = 0; i < TITLE_LONG; i++ ) {
		await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: `${ LONG_TITLE } ${ i }`, type: 'simple', regular_price: '10', status: 'publish' },
		} );
	}
	wp( 'performant-feed check' );
} );

test.afterAll( async ( { requestUtils } ) => {
	const found = await requestUtils.rest( { method: 'GET', path: '/wc/v3/products', params: { search: PREFIX, per_page: 100 } } );
	for ( const product of found ) {
		await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ product.id }`, params: { force: true } } );
	}
} );

test( 'the fixture has the problems we built, as WP-CLI sees them', () => {
	const rows = problems();
	const counts = productCounts();
	expect( counts.priceMissing ).toBeGreaterThanOrEqual( PRICE_MISSING );
	expect( counts.titleLong ).toBeGreaterThanOrEqual( TITLE_LONG );
	expect( rows.filter( ( row ) => row.rule === 'price-missing' ).length ).toBe( counts.priceMissing );
	expect( rows.filter( ( row ) => row.rule === 'title-long' ).length ).toBe( counts.titleLong );
} );

test( 'the green line and the Problems counts equal WP-CLI', async ( { admin, page } ) => {
	const rows = problems();
	const errors = rows.filter( ( row ) => row.level === 'error' );
	const warnings = rows.filter( ( row ) => row.level === 'warning' );

	await admin.visitAdminPage( 'admin.php', 'page=perffeed' );
	const header = page.locator( '#perffeed-header.notice-success' );
	await expect( header ).toContainText(
		`${ distinct( errors, 'product_id' ) } have errors, ${ distinct( warnings, 'product_id' ) } have warnings.`
	);

	for ( const [ view, expected ] of [
		[ 'errors', distinct( errors, 'item_id' ) ],
		[ 'warnings', distinct( warnings, 'item_id' ) ],
		[ 'all', distinct( rows, 'item_id' ) ],
	] as const ) {
		await admin.visitAdminPage( 'admin.php', `page=perffeed&tab=problems&view=${ view }` );
		const total = page.locator( '.tablenav.top .displaying-num' );
		if ( expected === 0 ) {
			await expect( page.locator( '.perffeed-empty' ) ).toBeVisible();
		} else {
			await expect( total ).toHaveText( new RegExp( `^${ expected } items?$` ) );
		}
	}
} );

test( 'each Rules tab count equals WP-CLI', async ( { admin, page } ) => {
	const rows = problems();
	const slugs = JSON.parse( wp( `eval 'echo wp_json_encode( Performant\\ProductFeedDiagnostics\\Rules::slugs() );'` ) ) as string[];
	expect( slugs.length ).toBeGreaterThan( 10 );

	await admin.visitAdminPage( 'admin.php', 'page=perffeed&tab=rules' );
	for ( const slug of slugs ) {
		const cell = page.locator( `tr.perffeed-rule[data-rule="${ slug }"] td:last-child` );
		const link = cell.locator( 'a' );
		const shown = ( await link.count() ) ? Number( ( await link.first().innerText() ).replace( /,/g, '' ) ) : 0;
		expect( shown, slug ).toBe( rows.filter( ( row ) => row.rule === slug ).length );
	}
	// The two rules the fixture builds on purpose, also against WooCommerce's own data.
	const counts = productCounts();
	const priceCell = page.locator( 'tr.perffeed-rule[data-rule="price-missing"] td:last-child a' );
	await expect( priceCell ).toHaveText( String( counts.priceMissing ) );
	await expect( page.locator( 'tr.perffeed-rule[data-rule="title-long"] td:last-child a' ) ).toHaveText( String( counts.titleLong ) );
} );
