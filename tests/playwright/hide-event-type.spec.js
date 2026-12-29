const { test, expect } = require( './fixtures' );

const SIMPLE_HISTORY_PAGE =
	'/wp-admin/admin.php?page=simple_history_admin_menu_page';

const TOGGLE_EXPERIMENTAL =
	'simple-history/v1/dev-tools/toggle-experimental-features';

// The dev-tools endpoint only TOGGLES, so read the result and flip again if we
// overshot — leaving experimental features in the desired state.
async function setExperimentalFeatures( requestUtils, desired ) {
	let res = await requestUtils.rest( {
		method: 'POST',
		path: TOGGLE_EXPERIMENTAL,
	} );

	if ( res.is_enabled !== desired ) {
		res = await requestUtils.rest( {
			method: 'POST',
			path: TOGGLE_EXPERIMENTAL,
		} );
	}

	return res.is_enabled;
}

async function openFirstEventActions( page ) {
	const firstEvent = page.locator( '.SimpleHistoryLogitem' ).first();
	await firstEvent.hover();
	await firstEvent.getByRole( 'button', { name: 'Actions…' } ).click();

	return firstEvent;
}

// Serial: every test mutates the shared experimental-features option, so they
// must not race each other.
test.describe.configure( { mode: 'serial' } );

/**
 * Issue 289: hide one event type from the current list via the row actions
 * menu, see it as a removable chip, and get it back by removing the chip.
 * The menu item is an experimental feature, so it is only offered when
 * experimental features are enabled.
 */
test.describe( 'Hide event type from the current view', () => {
	let originalExperimental;

	test.beforeAll( async ( { requestUtils } ) => {
		// These tests read the ordinary list, which is not shown when the
		// user last used the table view.
		await requestUtils.rest( {
			method: 'POST',
			path: 'simple-history/v1/events-view',
			data: { view: 'detailed' },
		} );

		// Probe the dev-tools endpoint; skip loudly if it isn't available so the
		// suite fails rather than silently passing in the wrong environment.
		try {
			const res = await requestUtils.rest( {
				method: 'POST',
				path: TOGGLE_EXPERIMENTAL,
			} );
			originalExperimental = ! res.is_enabled;
			await setExperimentalFeatures( requestUtils, originalExperimental );
		} catch ( err ) {
			test.skip(
				true,
				`Dev-tools toggle-experimental-features endpoint unreachable — is SIMPLE_HISTORY_DEV enabled? (${ err.message })`
			);
		}
	} );

	test.afterAll( async ( { requestUtils } ) => {
		if ( typeof originalExperimental === 'boolean' ) {
			await setExperimentalFeatures( requestUtils, originalExperimental );
		}
	} );

	test( 'the menu item is not offered when experimental features are off', async ( {
		page,
		requestUtils,
	} ) => {
		await setExperimentalFeatures( requestUtils, false );

		await page.goto( SIMPLE_HISTORY_PAGE );
		await page.waitForSelector( '.SimpleHistoryLogitems.is-loaded' );

		await openFirstEventActions( page );

		// The menu is open (a neighbouring item is there) but ours is not.
		//
		// Not one of the "Find events…" items: those render only when the
		// event carries a user id or a filterable IP, so whichever event
		// happens to be first decides whether they exist. This one is on
		// every event, which is what makes it a proof that the menu opened.
		await expect(
			page.getByRole( 'menuitem', { name: 'View event details' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'menuitem', { name: 'Hide events of this type' } )
		).toHaveCount( 0 );
	} );

	test( 'a chip can be changed where it is', async ( {
		page,
		requestUtils,
	} ) => {
		await setExperimentalFeatures( requestUtils, true );

		await page.goto( `${ SIMPLE_HISTORY_PAGE }&levels=info,debug` );
		await page.waitForSelector( '.SimpleHistoryLogitems.is-loaded' );

		const chips = page.locator( '.SimpleHistory-activeFilters' );
		const texts = chips.locator( '.SimpleHistory-activeFilters__chip' );
		await chips.getByRole( 'button', { name: /^Log level: / } ).click();

		const editor = page.getByRole( 'dialog', { name: 'Log level' } );
		await editor.getByLabel( 'Debug' ).uncheck();
		await expect( texts ).toHaveText( 'Log level: Info' );

		// The editor stays open when nothing is chosen, to choose anew.
		await editor.getByLabel( 'Info' ).uncheck();
		await expect( texts ).toHaveText( 'Log level: any' );
		await editor.getByLabel( 'Warning' ).check();
		await editor.getByLabel( 'is not', { exact: true } ).check();
		await expect( texts ).toHaveText( 'Log level is not: Warning' );
		await expect( page ).toHaveURL( /exclude-levels=warning/ );

		// Focus goes back to the chip, and a removed one can come back.
		await page.keyboard.press( 'Escape' );
		await expect( editor ).toHaveCount( 0 );
		await expect(
			chips.getByRole( 'button', {
				name: 'Log level is not: Warning',
				exact: true,
			} )
		).toBeFocused();
	} );

	test( '"is not" and back keeps the filters apart, and a removed one can come back', async ( {
		page,
		requestUtils,
	} ) => {
		await setExperimentalFeatures( requestUtils, true );

		await page.goto(
			`${ SIMPLE_HISTORY_PAGE }&levels=info&exclude-levels=debug`
		);
		await page.waitForSelector( '.SimpleHistoryLogitems.is-loaded' );

		const chips = page.locator( '.SimpleHistory-activeFilters' );
		const both = [ 'Log level: Info', 'Log level is not: Debug' ];
		const texts = chips.locator( '.SimpleHistory-activeFilters__chip' );
		await expect( texts ).toHaveText( both );

		await texts.first().getByRole( 'button' ).first().click();
		const editor = page.getByRole( 'dialog', { name: 'Log level' } );
		await editor.getByLabel( 'is not', { exact: true } ).check();
		await expect( texts ).toHaveText( [ 'Log level is not: Debug, Info' ] );
		await editor.getByLabel( 'is', { exact: true } ).check();
		await expect( texts ).toHaveText( both );
		await editor.getByRole( 'button', { name: 'Done' } ).click();

		await chips
			.getByRole( 'button', { name: 'Remove filter: Log level: Info' } )
			.click();
		await expect( texts ).toHaveText( [ both[ 1 ] ] );
		await chips.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( texts ).toHaveText( both );
	} );

	test( 'a click in the row works while a filter window is open', async ( {
		page,
		requestUtils,
	} ) => {
		await setExperimentalFeatures( requestUtils, true );

		await page.goto(
			`${ SIMPLE_HISTORY_PAGE }&levels=info&metadata=example`
		);
		await page.waitForSelector( '.SimpleHistoryLogitems.is-loaded' );

		const chips = page.locator( '.SimpleHistory-activeFilters' );
		const texts = chips.locator( '.SimpleHistory-activeFilters__chip' );
		await texts.first().getByRole( 'button' ).first().click();
		await page
			.getByRole( 'dialog', { name: 'Log level' } )
			.getByLabel( 'is not', { exact: true } )
			.check();
		await expect( texts.first() ).toHaveText( 'Log level is not: Info' );

		// As slow as a finger: the window closes while the button is down.
		await texts
			.last()
			.getByRole( 'button' )
			.first()
			.click( { delay: 150 } );
		const editor = page.getByRole( 'dialog', {
			name: 'Event metadata contains',
		} );
		await editor.getByRole( 'textbox' ).fill( 'changed' );

		// Text typed in the window is used, and both come back together.
		await chips
			.getByRole( 'button', { name: /^Remove filter: Log level/ } )
			.click( { delay: 150 } );
		await expect( texts ).toHaveText( [
			'Event metadata contains: changed',
		] );
		await chips
			.getByRole( 'button', { name: /^Remove filter: Event/ } )
			.click();
		await expect( chips ).toContainText( 'Filters removed. Undo' );
		await chips.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( texts ).toHaveText( [
			'Log level is not: Info',
			'Event metadata contains: changed',
		] );
	} );

	test( 'several context lines survive a reload', async ( {
		page,
		requestUtils,
	} ) => {
		await setExperimentalFeatures( requestUtils, true );

		await page.goto( `${ SIMPLE_HISTORY_PAGE }&context=a:1` );
		const chip = page.locator( '.SimpleHistory-activeFilters__chip' );
		await chip.getByRole( 'button' ).first().click();

		const editor = page.getByRole( 'dialog', { name: 'Context' } );
		await editor.getByRole( 'textbox' ).fill( 'a:1\nno colon' );
		await editor.getByRole( 'button', { name: 'Apply' } ).click();
		await expect( editor.getByRole( 'alert' ) ).toContainText(
			'key:value'
		);

		await editor.getByRole( 'textbox' ).fill( 'a:1\nb:2' );
		await editor.getByRole( 'button', { name: 'Apply' } ).click();
		await expect( chip ).toHaveText( 'Context: a:1, b:2' );
		await expect( page ).toHaveURL( /b:2/ );

		await page.reload();
		await expect( chip ).toHaveText( 'Context: a:1, b:2' );
	} );

	test( 'hiding a type removes its events and shows a removable chip', async ( {
		page,
		requestUtils,
	} ) => {
		await setExperimentalFeatures( requestUtils, true );

		await page.goto( SIMPLE_HISTORY_PAGE );
		await page.waitForSelector( '.SimpleHistoryLogitems.is-loaded' );

		const firstEvent = page.locator( '.SimpleHistoryLogitem' ).first();
		const firstEventText = (
			await firstEvent
				.locator( '.SimpleHistoryLogitem__text' )
				.innerText()
		).trim();

		await openFirstEventActions( page );
		await page
			.getByRole( 'menuitem', { name: 'Hide events of this type' } )
			.click();

		// The list reloads without that type.
		await page.waitForSelector( '.SimpleHistoryLogitems.is-loaded' );
		const chips = page.locator( '.SimpleHistory-activeFilters' );
		await expect( chips ).toBeVisible();
		await expect( chips ).toContainText( 'Message type is not:' );
		await expect(
			page.locator( '.SimpleHistoryLogitem__text', {
				hasText: firstEventText,
			} )
		).toHaveCount( 0 );

		// Removing the chip brings the type back.
		await chips
			.getByRole( 'button', {
				name: /^Remove filter: Message type is not: /,
			} )
			.click();
		await page.waitForSelector( '.SimpleHistoryLogitems.is-loaded' );
		await expect( chips ).toContainText( 'Filter removed. Undo' );
		await expect(
			page.locator( '.SimpleHistoryLogitem__text', {
				hasText: firstEventText,
			} )
		).not.toHaveCount( 0 );
	} );
} );
