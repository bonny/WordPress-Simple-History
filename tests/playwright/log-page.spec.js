const { test, expect } = require( '@playwright/test' );

const SIMPLE_HISTORY_PAGE =
	'/wp-admin/admin.php?page=simple_history_admin_menu_page';

test.describe( 'Simple History log page', () => {
	test.beforeEach( async ( { page } ) => {
		await page.goto( SIMPLE_HISTORY_PAGE );
		// Wait for the log list to finish loading before each test.
		await page.waitForSelector( '.SimpleHistoryLogitems.is-loaded' );
	} );

	test( 'shows the log page with loaded events', async ( { page } ) => {
		await expect( page.locator( '.sh-PageHeader-title' ) ).toBeVisible();
		await expect(
			page.locator( '.SimpleHistoryLogitem__text' ).first()
		).toBeVisible();
	} );

	test( '"Add filter" adds a filter, and drops it when nothing is chosen', async ( {
		page,
	} ) => {
		const chips = page.locator( '.SimpleHistory-activeFilters__chip' );
		const add = page.getByRole( 'button', { name: 'Add filter' } );

		await expect( chips ).toHaveCount( 0 );

		await add.click();
		await page.getByRole( 'menuitem', { name: 'Message type' } ).click();
		await expect( chips ).toHaveText( 'Message type: any' );
		await page
			.getByRole( 'dialog', { name: 'Message type' } )
			.getByRole( 'button', { name: 'Done' } )
			.click();
		await expect( chips ).toHaveCount( 0 );
		await expect( add ).toBeFocused();

		// With the keyboard.
		await page.keyboard.press( 'Enter' );
		await expect(
			page.getByRole( 'menuitem', { name: 'User' } )
		).toBeFocused();
		// The arrow keys move between the columns.
		await page.getByRole( 'menuitem', { name: 'Role' } ).focus();
		await page.keyboard.press( 'ArrowRight' );
		await expect(
			page.getByRole( 'menuitem', { name: 'Log level' } )
		).toBeFocused();
		await page.keyboard.press( 'ArrowLeft' );
		await expect(
			page.getByRole( 'menuitem', { name: 'Role' } )
		).toBeFocused();
		await page.getByRole( 'menuitem', { name: 'Log level' } ).focus();
		await page.keyboard.press( 'Enter' );

		const editor = page.getByRole( 'dialog', { name: 'Log level' } );
		await editor.getByLabel( 'Info' ).check();
		await editor.getByRole( 'button', { name: 'Done' } ).click();
		await expect( chips ).toHaveText( 'Log level: Info' );
		await expect( page ).toHaveURL( /levels=Info/ );

		// A filter in use opens its pill.
		await add.click();
		await page
			.getByRole( 'menuitem', { name: 'Log level In use' } )
			.click();
		await expect( editor.getByLabel( 'Info' ) ).toBeChecked();
		await page.keyboard.press( 'Escape' );

		await add.click();
		await page
			.getByRole( 'menuitemcheckbox', { name: 'Hide my own events' } )
			.click();
		await expect( chips ).toHaveText( [
			'User is not: me',
			'Log level: Info',
		] );

		await page.getByRole( 'button', { name: 'Clear filters' } ).click();
		await expect( chips ).toHaveCount( 0 );
		const undo = page.getByRole( 'button', { name: 'Undo' } );
		await expect( undo ).toBeFocused();
		await undo.click();
		await expect( chips ).toHaveCount( 2 );

		// Chosen again, it is turned off.
		await add.click();
		await page
			.getByRole( 'menuitemcheckbox', { name: 'Hide my own events' } )
			.click();
		await expect( chips ).toHaveText( [ 'Log level: Info' ] );
	} );

	test( 'the log is searched while typing', async ( { page } ) => {
		const field = page.getByRole( 'searchbox', { name: 'Search events' } );

		await field.fill( 'zzz-no-such-event' );
		await expect(
			page
				.getByRole( 'status' )
				.filter( { hasText: 'No matching events' } )
		).toBeVisible();

		// Enter loads the events again.
		const request = page.waitForRequest( ( req ) =>
			decodeURIComponent( req.url() ).includes( 'zzz-no-such-event' )
		);
		await field.press( 'Enter' );
		await request;
	} );

	test( 'a text that can not be used can be edited again', async ( {
		page,
	} ) => {
		await page.getByRole( 'button', { name: 'Add filter' } ).click();
		await page.getByRole( 'menuitem', { name: 'Context' } ).click();

		const field = page
			.getByRole( 'dialog', { name: 'Context' } )
			.getByRole( 'textbox' );
		await expect( field ).toBeFocused();
		await field.fill( 'no colon' );
		await page.getByRole( 'searchbox', { name: 'Search events' } ).click();
		await expect(
			page.locator( '.SimpleHistory-activeFilters' )
		).toContainText( 'Filter not added.' );
		await page.getByRole( 'button', { name: 'Edit again' } ).click();
		await expect( field ).toHaveValue( 'no colon' );
	} );

	test( 'custom dates are chosen in a window and shown in the menu', async ( {
		page,
	} ) => {
		const dates = page.getByRole( 'combobox', { name: 'Dates' } );
		const dialog = page.getByRole( 'dialog', {
			name: 'Custom date range',
		} );

		await dates.selectOption( 'customRange' );
		await expect( dialog ).toBeVisible();
		await dialog.getByRole( 'button', { name: 'Done' } ).click();
		await expect( dialog ).toHaveCount( 0 );
		await expect( dates ).toBeFocused();
		await expect( dates.locator( 'option:checked' ) ).toHaveText(
			/^\S+ \d+/
		);
		await dates.selectOption( { label: 'Change dates…' } );
		await expect( dialog ).toBeVisible();
	} );

	test( 'shows History Insights sidebar box', async ( { page } ) => {
		await expect(
			page.getByRole( 'heading', { name: 'History Insights' } )
		).toBeVisible();
	} );
} );
