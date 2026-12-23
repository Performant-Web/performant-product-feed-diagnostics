import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

// The box's main flow (SPEC §8 F4): the feed lab's no-price product is not checked yet, a click on
// "Check this product" lists "No price", and after the price is entered and the product updated the box is clear.
const LOADER = 'wp-content/mu-plugins/perffeed-feed-lab.php';

test.describe( 'product box', () => {
	let productId = 0;

	test.beforeAll( () => {
		testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-product-feed-diagnostics/tests/e2e/fixtures/feed-lab-loader.php ${ LOADER }` );
		const map = JSON.parse( testsCli( 'wp perffeed-lab build --format=json' ) );
		productId = Number( map[ 'price-empty' ].product );
	} );

	test.afterAll( () => {
		testsCli( `wp perffeed-lab reset; rm -f ${ LOADER }` );
	} );

	test( 'the box checks a product and clears after the fix', async ( { admin, page } ) => {
		const errors: string[] = [];
		page.on( 'console', ( message ) => message.type() === 'error' && ! message.text().includes( 'net::ERR' ) && ! message.text().includes( 'Permissions policy violation: unload' ) && errors.push( message.text() ) );

		await admin.visitAdminPage( 'post.php', `post=${ productId }&action=edit` );
		const box = page.locator( '#perffeed-product-box' );
		await expect( box.getByText( 'Not checked yet.' ) ).toBeVisible();
		await box.getByRole( 'link', { name: 'Check this product' } ).click();
		await expect( box.getByText( 'No price' ) ).toBeVisible();

		await page.locator( '#_regular_price' ).fill( '12' );
		await page.getByRole( 'button', { name: 'Update', exact: true } ).click();
		await expect( page.locator( '#perffeed-product-box' ).getByText( 'No problems found' ) ).toBeVisible();
		expect( errors ).toEqual( [] );
	} );
} );
