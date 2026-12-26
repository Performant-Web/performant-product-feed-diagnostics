import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// The Sources tab's main flow (SPEC §8 F3, F5): choose, save, see the choices after the reload.
test( 'the Sources tab saves the sources and Keep data', async ( { admin, page } ) => {
	const errors: string[] = [];
	page.on( 'console', ( message ) => message.type() === 'error' && ! message.text().includes( 'net::ERR' ) && errors.push( message.text() ) );

	await admin.visitAdminPage( 'admin.php', 'page=perffeed&tab=sources' );
	await page.getByLabel( 'A custom field' ).nth( 1 ).check();
	await page.getByLabel( 'Custom field key' ).nth( 1 ).fill( '_my_gtin' );
	await page.getByLabel( 'Warn about products without a GTIN' ).uncheck();
	await Promise.all( [ page.waitForEvent( 'load' ), page.locator( '#perffeed-sources' ).getByRole( 'button', { name: 'Save changes' } ).click() ] );

	await expect( page.getByLabel( 'Warn about products without a GTIN' ) ).not.toBeChecked();
	await expect( page.getByLabel( 'A custom field' ).nth( 1 ) ).toBeChecked();
	await expect( page.getByLabel( 'Custom field key' ).nth( 1 ) ).toHaveValue( '_my_gtin' );

	await page.getByLabel( 'Keep data when the plugin is deleted' ).check();
	await Promise.all( [ page.waitForEvent( 'load' ), page.getByRole( 'button', { name: 'Save', exact: true } ).click() ] );
	await expect( page.getByLabel( 'Keep data when the plugin is deleted' ) ).toBeChecked();
	expect( errors ).toEqual( [] );
} );

// SPEC §8 F8: choose Daily, save, see the next check; Daily is still chosen after a reload.
test( 'the Sources tab saves Check automatically', async ( { admin, page } ) => {
	await admin.visitAdminPage( 'admin.php', 'page=perffeed&tab=sources' );
	await page.getByLabel( 'Daily' ).check();
	await page.locator( '#perffeed-schedule' ).getByRole( 'button', { name: 'Save changes' } ).click();
	await expect( page.locator( '#perffeed-schedule-line' ) ).toContainText( 'Next check:' );

	await page.reload();
	await expect( page.getByLabel( 'Daily' ) ).toBeChecked();
	await expect( page.locator( '#perffeed-schedule-line' ) ).toContainText( 'Next check:' );
} );
