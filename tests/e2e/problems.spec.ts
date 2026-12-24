import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// A fixed name, not the clock: the spec needs one product without a price, and a fixed name is found again on a re-run.
const name = 'Problems spec no-price product';

test.beforeAll( async ( { requestUtils } ) => {
	const found = await requestUtils.rest( { method: 'GET', path: '/wc/v3/products', params: { search: name, per_page: 100 } } );
	if ( ! found.some( ( product: { name: string } ) => product.name === name ) ) {
		await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name, type: 'simple', status: 'publish' },
		} );
	}
} );

test.afterAll( async ( { requestUtils } ) => {
	const found = await requestUtils.rest( { method: 'GET', path: '/wc/v3/products', params: { search: name, per_page: 100 } } );
	for ( const product of found.filter( ( p: { name: string } ) => p.name === name ) ) {
		await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ product.id }`, params: { force: true } } );
	}
} );

// The Problems tab's main flow (SPEC §8 F5): a product without a price is listed with its label, fix and Edit link.
test( 'the Problems tab shows the label, the fix and the Edit link', async ( { admin, page } ) => {
	const errors: string[] = [];
	page.on( 'console', ( message ) => message.type() === 'error' && ! message.text().includes( 'net::ERR' ) && errors.push( message.text() ) );

	await admin.visitAdminPage( 'admin.php', 'page=perffeed' );
	await page.getByRole( 'button', { name: 'Check now' } ).click();
	await expect( page.locator( '#perffeed-progress' ) ).toBeVisible();
	await expect( async () => {
		await page.request.get( '/wp-cron.php?doing_wp_cron' );
		await expect( page.locator( '#perffeed-progress' ) ).toBeHidden( { timeout: 4000 } );
	} ).toPass( { timeout: 60000 } );

	await admin.visitAdminPage( 'admin.php', 'page=perffeed&tab=problems' );
	const row = page.locator( 'tr', { hasText: name } );
	await expect( row.getByText( 'No price' ) ).toBeVisible();
	await expect( row.getByText( 'Enter a regular price above zero', { exact: false } ) ).toBeVisible();
	await expect( row.getByRole( 'link', { name: "Google's rule" } ).first() ).toBeVisible();
	await row.getByRole( 'link', { name } ).click();
	await expect( page ).toHaveURL( /post\.php\?post=\d+&action=edit/ );
	expect( errors ).toEqual( [] );
} );
