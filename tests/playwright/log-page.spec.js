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
			.getByRole( 'menuitem', { name: 'Hide my own events' } )
			.click();
		await expect( chips ).toHaveText( [
			'User is not: me',
			'Log level: Info',
		] );

		await page.getByRole( 'button', { name: 'Clear filters' } ).click();
		await expect( chips ).toHaveCount( 0 );
		await expect( add ).toBeFocused();
	} );

	test( 'shows History Insights sidebar box', async ( { page } ) => {
		await expect(
			page.getByRole( 'heading', { name: 'History Insights' } )
		).toBeVisible();
	} );
} );
