import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// The box's main flow (SPEC §8 F4): not checked, check by hand, fix the price, update, no problems.
test( 'the product box checks a product and clears after the fix', async ( { admin, page, requestUtils } ) => {
	const created = await requestUtils.rest< { id: number } >( {
		method: 'POST',
		path: '/wc/v3/products',
		data: { name: `Box Lab ${ Date.now() }`, type: 'simple', status: 'publish' },
	} );
	const errors: string[] = [];
	page.on( 'console', ( message ) => message.type() === 'error' && ! message.text().includes( 'net::ERR' ) && errors.push( message.text() ) );

	await admin.visitAdminPage( 'post.php', `post=${ created.id }&action=edit` );
	const box = page.locator( '#perffeed-product-box' );
	await expect( box.getByText( 'Not checked yet.' ) ).toBeVisible();
	await box.getByRole( 'link', { name: 'Check this product' } ).click();
	await expect( box.getByText( 'No price' ) ).toBeVisible();

	await page.locator( '#_regular_price' ).fill( '12' );
	await page.getByRole( 'button', { name: 'Update', exact: true } ).click();
	await expect( page.locator( '#perffeed-product-box' ).getByText( 'No problems found' ) ).toBeVisible();
	expect( errors ).toEqual( [] );
} );
