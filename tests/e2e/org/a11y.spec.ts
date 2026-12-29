import type { Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';

// Org pain suite, accessibility (QUALITY §3, SPEC §12 "keyboard only and axe"): axe-core on each of our
// screens (the Problems, Rules and Sources tabs under WooCommerce → Product Feed Diagnostics), failing on
// any violation of impact serious or critical. Moderate and minor ones are attached to the test's report,
// not failed on. Nothing is disabled or suppressed.
// Copied in the shape of the pilot's tests/e2e/org/a11y.spec.ts (Activity Log, #147).
//
// axe-core is injected from node_modules (in the lockfile through @wordpress/scripts), not through
// @axe-core/playwright: calling axe.run() ourselves is all the wrapper would do here.
//
// Only our part of the page is checked: #wpbody-content, without WordPress core's chrome around it
// (admin bar, admin menu, footer), which isn't ours to fix. Nothing inside it is excluded.
const AXE = require.resolve( 'axe-core/axe.min.js' );
const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];
const FAIL_ON = [ 'serious', 'critical' ];
const WRAPPER = [ '#wpbody-content' ];

type Violation = { id: string; impact: string | null; help: string; nodes: string[] };

async function axeViolations( page: Page, include: string[] ): Promise< Violation[] > {
	await page.addScriptTag( { path: AXE } );
	return page.evaluate( async ( { tags, selectors } ) => {
		// @ts-expect-error axe is the global the injected script defines.
		const results = await window.axe.run( { include: selectors.map( ( s: string ) => [ s ] ) }, { runOnly: { type: 'tag', values: tags } } );
		return results.violations.map( ( v: { id: string; impact: string | null; help: string; nodes: { target: string[] }[] } ) => ( {
			id: v.id,
			impact: v.impact,
			help: v.help,
			nodes: v.nodes.map( ( node ) => node.target.join( ' ' ) ),
		} ) );
	}, { tags: TAGS, selectors: include } );
}

async function expectAccessible( page: Page, name: string, include: string[] = WRAPPER ): Promise< void > {
	const violations = await axeViolations( page, include );
	await test.info().attach( `axe-${ name }`, { body: JSON.stringify( violations, null, '\t' ), contentType: 'application/json' } );
	const blocking = violations.filter( ( v ) => FAIL_ON.includes( v.impact ?? '' ) );
	expect( blocking, `serious or critical axe violations on ${ name }` ).toEqual( [] );
}

test.describe( 'Org pain suite: accessibility', () => {
	test.beforeAll( () => {
		// A fresh run state: the empty screen is what a new store sees, and the tabs are checked the same way every run.
		testsCli( 'wp option delete perffeed_run perffeed_last_run || true' );
	} );

	test( 'the Problems tab', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php', 'page=perffeed&tab=problems' );
		await expect( page.locator( '.nav-tab-active' ) ).toHaveAttribute( 'href', /tab=problems/ );
		await expectAccessible( page, 'problems' );
	} );

	test( 'the Rules tab', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php', 'page=perffeed&tab=rules' );
		await expect( page.locator( '.nav-tab-active' ) ).toHaveAttribute( 'href', /tab=rules/ );
		await expectAccessible( page, 'rules' );
	} );

	test( 'the Sources tab', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php', 'page=perffeed&tab=sources' );
		await expect( page.locator( '.nav-tab-active' ) ).toHaveAttribute( 'href', /tab=sources/ );
		await expectAccessible( page, 'sources' );
	} );

	// Self-check: the same helper, include and filters must be able to catch a real violation. Without this,
	// a wrong selector or tag list could match nothing and every tab above would pass vacuously.
	test( 'the check catches an unlabelled input', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php', 'page=perffeed&tab=problems' );
		await page.evaluate( () => {
			const input = document.createElement( 'input' );
			input.type = 'text';
			document.querySelector( '#wpbody-content' )?.appendChild( input );
		} );
		const violations = await axeViolations( page, WRAPPER );
		const blocking = violations.filter( ( v ) => FAIL_ON.includes( v.impact ?? '' ) );
		expect( blocking.map( ( v ) => v.id ), 'an injected unlabelled input must be a blocking violation' ).toContain( 'label' );
	} );
} );
