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

	test( 'Tab goes from the last filter to "Add filter", which does not move the log', async ( {
		page,
	} ) => {
		const row = page.getByRole( 'group', { name: 'Filters', exact: true } );
		const add = row.getByRole( 'button', { name: 'Add filter' } );

		await expect( add ).toBeVisible();
		const { height } = await row.boundingBox();

		await page.goto( `${ SIMPLE_HISTORY_PAGE }&date=lastdays:7` );

		const remove = row.getByRole( 'button', { name: /^Remove filter/ } );
		await expect( remove ).toHaveCount( 1 );
		// The row is replaced when its choices are loaded.
		await expect
			.poll( async () => ( await row.boundingBox() )?.height )
			.toBe( height );

		// The filters can not be focused until their choices are loaded.
		await expect( async () => {
			await remove.focus();
			await expect( remove ).toBeFocused( { timeout: 100 } );
		} ).toPass();

		await page.keyboard.press( 'Tab' );
		await expect( add ).toBeFocused();
		await page.keyboard.press( 'Tab' );
		await expect(
			row.getByRole( 'button', { name: 'Clear filters' } )
		).toBeFocused();
	} );

	test( 'quick filters set ordinary filters, and come back when those are cleared', async ( {
		page,
	} ) => {
		await page.route( /search-options/, async ( route ) => {
			const response = await route.fetch();
			const json = await response.json();

			json.has_other_users = true;
			await route.fulfill( { response, json } );
		} );
		await page.reload();

		const row = page.getByRole( 'group', { name: 'Filters', exact: true } );
		const quickFilters = page
			.getByRole( 'group', { name: 'Quick filters' } )
			.getByRole( 'button' );
		const chips = page.locator( '.SimpleHistory-activeFilters__chip' );

		await expect( quickFilters ).toHaveText( [
			'Events by others',
			'Posts and pages',
			'Plugins and updates',
		] );
		const { height } = await row.boundingBox();

		await quickFilters.getByText( 'Events by others' ).click();
		await expect( chips ).toHaveText( [
			'User is not: me',
			'Done by: Logged-in user',
		] );
		await expect( quickFilters ).toHaveCount( 0 );
		// Focus is not lost with the button.
		await expect(
			chips.first().getByRole( 'button' ).first()
		).toBeFocused();
		expect( ( await row.boundingBox() ).height ).toBe( height );

		await page.getByRole( 'button', { name: 'Clear filters' } ).click();
		await expect( chips ).toHaveCount( 0 );
		await expect( quickFilters ).toHaveCount( 3 );

		// A double click does not also click what comes in its place.
		const doubleClick = async ( target ) => {
			const { x, y, width, height: size } = await target.boundingBox();

			await page.mouse.dblclick( x + width / 2, y + size / 2, {
				delay: 60,
			} );
		};

		await doubleClick( quickFilters.getByText( 'Plugins and updates' ) );
		await expect( chips ).toHaveCount( 1 );
		await expect(
			page.getByRole( 'menu', { name: 'Choose a filter' } )
		).toHaveCount( 0 );
		await expect( page.getByRole( 'dialog' ) ).toHaveCount( 0 );
		// "Clear filters" can be in the same place as the button before it, and
		// is not clicked until the time for a double click has passed.
		await page.waitForTimeout( 600 );
		await doubleClick(
			page.getByRole( 'button', { name: 'Clear filters' } )
		);
		await expect( quickFilters ).toHaveCount( 3 );
		await expect( chips ).toHaveCount( 0 );

		// With the keyboard, from "Undo".
		await expect(
			page.getByRole( 'button', { name: 'Undo' } )
		).toBeFocused();
		await page.keyboard.press( 'Tab' );
		await page.keyboard.press( 'Tab' );
		await page.keyboard.press( 'Enter' );
		await expect( chips ).toHaveText( 'Message type: Posts & Pages' );

		// The editor knows the choice.
		await chips.getByRole( 'button' ).first().click();
		await expect(
			page
				.getByRole( 'dialog', { name: 'Message type' } )
				.getByRole( 'checkbox', { checked: true } )
				.first()
		).toBeVisible();
		await page.keyboard.press( 'Escape' );

		// A search text is kept.
		await page.getByRole( 'button', { name: 'Clear filters' } ).click();
		await page.getByRole( 'searchbox' ).first().fill( 'plugin' );
		await quickFilters.getByText( 'Plugins and updates' ).click();
		await expect( chips ).toHaveText(
			'Message type: Plugins, Themes & Widgets, WordPress Core'
		);
		await expect( page ).toHaveURL( /q=plugin/ );
	} );

	test( 'quick filters leave out what the user can not use', async ( {
		page,
	} ) => {
		await page.route( /search-options/, async ( route ) => {
			const response = await route.fetch();
			const json = await response.json();

			json.has_other_users = false;
			json.dates.daysToShow = 7;
			json.loggers = json.loggers.filter(
				( { slug } ) =>
					! [
						'SimplePluginLogger',
						'SimpleThemeLogger',
						'SimpleCoreUpdatesLogger',
					].includes( slug )
			);
			await route.fulfill( { response, json } );
		} );
		await page.reload();

		const chips = page.locator( '.SimpleHistory-activeFilters__chip' );
		const quickFilters = page
			.getByRole( 'group', { name: 'Quick filters' } )
			.getByRole( 'button' );

		// Also beside the date that a very large log starts with, which stays.
		await expect( chips ).toHaveText( 'Date: Last 7 days' );
		await expect( quickFilters ).toHaveText( [ 'Posts and pages' ] );
		await quickFilters.click();
		await expect( chips ).toHaveText( [
			'Date: Last 7 days',
			'Message type: Posts & Pages',
		] );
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
			page.getByRole( 'menuitem', { name: 'Message type' } )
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

	test( 'a slow, older search does not replace a newer one', async ( {
		page,
	} ) => {
		const field = page.getByRole( 'searchbox', { name: 'Search events' } );
		const isFor = ( url, text ) =>
			new RegExp( `search=${ text }(&|$)` ).test(
				decodeURIComponent( url )
			);
		let isSlowDone = false;

		await page.route(
			( url ) => isFor( url.href, 'e' ),
			async ( route ) => {
				await new Promise( ( resolve ) => setTimeout( resolve, 2500 ) );
				await route.continue();
				isSlowDone = true;
			}
		);

		const slowRequest = page.waitForRequest( ( request ) =>
			isFor( request.url(), 'e' )
		);
		await field.fill( 'e' );
		await slowRequest;
		const slowResponse = page.waitForResponse( ( response ) =>
			isFor( response.url(), 'e' )
		);
		await field.fill( 'zzz-no-such-event' );

		const empty = page
			.getByRole( 'status' )
			.filter( { hasText: 'No matching events' } );
		await expect( empty ).toBeVisible();
		expect( isSlowDone ).toBe( false );
		await slowResponse;
		await page.waitForTimeout( 500 );
		await expect( empty ).toBeVisible();
	} );

	test( 'a failed search hides the old events and can be tried again', async ( {
		page,
	} ) => {
		const events = page.locator( '.SimpleHistoryLogitems > li' );
		const isSearch = ( url ) =>
			decodeURIComponent( url.href ).includes( 'search=a' );

		await expect( events.first() ).toBeVisible();
		await page.route( isSearch, ( route ) =>
			route.fulfill( { status: 500, json: { code: 'x', message: 'x' } } )
		);
		await page
			.getByRole( 'searchbox', { name: 'Search events' } )
			.fill( 'a' );

		const retry = page.getByRole( 'button', { name: 'Try again' } );
		await expect( retry ).toBeVisible();
		await expect( events ).toHaveCount( 0 );
		await page.unroute( isSearch );
		await retry.click();
		await expect( retry ).toHaveCount( 0 );
		await expect( events.first() ).toBeVisible();
	} );

	test( 'no matching events in all dates does not suggest a longer range', async ( {
		page,
	} ) => {
		const empty = page
			.getByRole( 'status' )
			.filter( { hasText: 'No matching events' } );

		await page.goto( `${ SIMPLE_HISTORY_PAGE }&date=lastdays:7` );
		await page.waitForSelector( '.SimpleHistoryLogitems.is-loaded' );
		await page
			.getByRole( 'searchbox', { name: 'Search events' } )
			.fill( 'zzz-no-such-event' );
		await expect( empty ).toContainText( 'longer date range' );
		await page
			.getByRole( 'button', { name: 'Remove filter: Date: Last 7 days' } )
			.click();
		await expect( empty ).toContainText( 'Change the search text' );
		await expect( empty ).not.toContainText( 'longer date range' );
	} );

	for ( const width of [ 320, 390, 600, 1024 ] ) {
		test( `buttons above the events do not cover each other at ${ width } px`, async ( {
			page,
		} ) => {
			await page.setViewportSize( { width, height: 800 } );

			const bar = page.locator( '.sh-EventsControlBar-actions' );
			await expect(
				bar.getByRole( 'button', { name: 'Share view' } )
			).toBeVisible();

			const { covered, outside } = await bar.evaluate( ( element ) => {
				const boxes = [ ...element.querySelectorAll( 'button' ) ]
					.map( ( button ) => button.getBoundingClientRect() )
					.filter( ( box ) => box.width > 0 );
				const limit = element.getBoundingClientRect().right;

				return {
					covered: boxes.filter( ( a, i ) =>
						boxes.some(
							( b, j ) =>
								j > i &&
								Math.min( a.right, b.right ) -
									Math.max( a.left, b.left ) >
									1 &&
								Math.min( a.bottom, b.bottom ) -
									Math.max( a.top, b.top ) >
									1
						)
					).length,
					outside: boxes.filter( ( box ) => box.right > limit + 1 )
						.length,
				};
			} );

			expect( covered ).toBe( 0 );
			expect( outside ).toBe( 0 );
		} );
	}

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

	test( 'the date is a filter like the others', async ( { page } ) => {
		const chips = page.locator( '.SimpleHistory-activeFilters__chip' );
		const dialog = page.getByRole( 'dialog', { name: 'Date' } );

		// All dates from the start.
		await expect( chips ).toHaveCount( 0 );

		await page.getByRole( 'button', { name: 'Add filter' } ).click();
		await page
			.getByRole( 'menuitem', { name: 'Date', exact: true } )
			.click();
		await expect( chips ).toHaveText( 'Date: any' );
		await dialog.getByLabel( 'Last 7 days' ).check();
		await expect( chips ).toHaveText( 'Date: Last 7 days' );
		await expect( page ).toHaveURL( /date=lastdays:7/ );

		// The calendars start with the days already chosen.
		const count = await dialog
			.getByText( /matching events?$/ )
			.textContent();
		await dialog.getByRole( 'button', { name: 'Custom range…' } ).click();
		await expect(
			dialog.getByRole( 'group', { name: 'From date' } )
		).toBeVisible();
		await expect( chips ).toHaveText( /^Date: \S+ \d+.* to \S+ \d+/ );
		await expect( dialog.getByText( /matching events?$/ ) ).toHaveText(
			count
		);
		await dialog.getByRole( 'button', { name: 'Done' } ).click();
		await expect( dialog ).toHaveCount( 0 );

		// Its pill opens the calendars again.
		await chips.getByRole( 'button', { name: /^Date/ } ).click();
		await expect(
			dialog.getByRole( 'group', { name: 'From date' } )
		).toBeVisible();
		await page.keyboard.press( 'Escape' );

		await chips.getByRole( 'button', { name: /^Remove filter/ } ).click();
		await expect( chips ).toHaveCount( 0 );
		await expect( page ).not.toHaveURL( /date=/ );
		await page.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( chips ).toHaveCount( 1 );
	} );

	test( 'a very large log starts with a date filter that stays removed', async ( {
		page,
	} ) => {
		await page.route( /search-options/, async ( route ) => {
			const response = await route.fetch();
			const json = await response.json();

			json.dates.daysToShow = 7;
			await route.fulfill( { response, json } );
		} );
		await page.reload();

		const chips = page.locator( '.SimpleHistory-activeFilters__chip' );

		await expect( chips ).toHaveText( 'Date: Last 7 days' );
		await chips.getByRole( 'button', { name: /^Remove filter/ } ).click();
		await expect( chips ).toHaveCount( 0 );
		await expect( page ).toHaveURL( /date=allDates/ );
		await page.reload();
		await page.waitForSelector( '.SimpleHistoryLogitems.is-loaded' );
		await expect( chips ).toHaveCount( 0 );
	} );

	test( 'clearing filters on a very large log goes back to its first date filter', async ( {
		page,
	} ) => {
		await page.route( /search-options/, async ( route ) => {
			const response = await route.fetch();
			const json = await response.json();

			json.dates.daysToShow = 7;
			await route.fulfill( { response, json } );
		} );
		await page.goto( `${ SIMPLE_HISTORY_PAGE }&levels=info` );

		const chips = page.locator( '.SimpleHistory-activeFilters__chip' );
		const clear = page.getByRole( 'button', { name: 'Clear filters' } );

		await expect( chips ).toHaveCount( 2 );
		await clear.click();
		await expect( chips ).toHaveText( [ 'Date: Last 7 days' ] );
		await expect( clear ).toHaveCount( 0 );
		await expect(
			page.getByRole( 'button', { name: 'Undo' } )
		).toBeFocused();
		await page.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( chips ).toHaveCount( 2 );
	} );

	test( 'clearing only a search says so', async ( { page } ) => {
		await page
			.getByRole( 'searchbox', { name: 'Search events' } )
			.fill( 'zzz-no-such-event' );
		await page.getByRole( 'button', { name: 'Clear search' } ).click();
		await expect(
			page.locator( '.SimpleHistory-activeFilters__notice' )
		).toContainText( 'Search cleared.' );
	} );

	test( 'clearing only a search on a very large log keeps all dates', async ( {
		page,
	} ) => {
		await page.route( /search-options/, async ( route ) => {
			const response = await route.fetch();
			const json = await response.json();

			json.dates.daysToShow = 7;
			await route.fulfill( { response, json } );
		} );
		await page.goto(
			`${ SIMPLE_HISTORY_PAGE }&date=allDates&q=zzz-no-such-event`
		);
		await page.getByRole( 'button', { name: 'Clear search' } ).click();
		await expect(
			page.locator( '.SimpleHistory-activeFilters__notice' )
		).toContainText( 'Search cleared.' );
		await expect( page ).toHaveURL( /date=allDates/ );
		await expect(
			page.locator( '.SimpleHistory-activeFilters__chip' )
		).toHaveCount( 0 );
	} );

	test( 'a changed filter goes back to the first page', async ( {
		page,
	} ) => {
		// The number of pages is not important, only which one is asked for.
		await page.route( /simple-history\/v1\/events\?/, async ( route ) => {
			const response = await route.fetch();

			await route.fulfill( {
				response,
				headers: { ...response.headers(), 'x-wp-totalpages': '5' },
			} );
		} );
		await page.reload();
		await page.waitForSelector( '.SimpleHistoryLogitems.is-loaded' );

		const isFor = ( name, value ) => ( request ) =>
			/simple-history\/v1\/events\?/.test( request.url() ) &&
			new URL( request.url() ).searchParams.get( name ) === value;

		const secondPage = page.waitForRequest( isFor( 'page', '2' ) );
		await page.getByRole( 'button', { name: 'Next page' } ).first().click();
		await secondPage;
		await page.waitForSelector( '.SimpleHistoryLogitems.is-loaded' );

		const filtered = page.waitForRequest(
			isFor( 'exclude_search', 'zzz-no-such-event' )
		);
		await page.getByRole( 'button', { name: 'Add filter' } ).click();
		await page
			.getByRole( 'menuitem', {
				name: 'Hide events with certain words',
			} )
			.click();
		await page.keyboard.type( 'zzz-no-such-event' );
		await page.keyboard.press( 'Enter' );

		expect(
			new URL( ( await filtered ).url() ).searchParams.get( 'page' )
		).toBe( '1' );
	} );

	test( 'a logger can be hidden by a link, but not from "Add filter"', async ( {
		page,
	} ) => {
		await page.goto(
			`${ SIMPLE_HISTORY_PAGE }&exclude-loggers=SimplePluginLogger`
		);

		const chip = page.locator( '.SimpleHistory-activeFilters__chip' );
		await expect( chip ).toHaveText( 'Logger is not: Plugins' );

		await page.getByRole( 'button', { name: 'Add filter' } ).click();

		const menu = page.getByRole( 'menu', { name: 'Choose a filter' } );
		await expect(
			menu.getByRole( 'menuitem', { name: 'Message type' } )
		).toBeVisible();
		await expect(
			menu.getByRole( 'menuitem', { name: /logger/i } )
		).toHaveCount( 0 );
		await page.keyboard.press( 'Escape' );

		await chip.getByRole( 'button', { name: /^Logger is not/ } ).click();
		await expect(
			page.getByRole( 'checkbox', { name: 'Plugins', exact: true } )
		).toBeChecked();

		// After the chosen one, what is looked for the most.
		const loggers = page.locator(
			'.SimpleHistory-filterEditor__options label'
		);
		await expect( loggers.nth( 1 ) ).toHaveText( 'Posts & Pages' );
		await expect( loggers.nth( 2 ) ).toHaveText( 'Users' );
	} );

	test( 'a range that ends before it starts shows its first day', async ( {
		page,
	} ) => {
		const request = page.waitForRequest( /simple-history\/v1\/events\?/ );

		await page.goto(
			`${ SIMPLE_HISTORY_PAGE }&date=customRange&from=2025-12-10&to=2025-12-01`
		);
		await expect(
			page.locator( '.SimpleHistory-activeFilters__chip' )
		).toHaveText( 'Date: Dec 10, 2025' );

		const params = new URL( ( await request ).url() ).searchParams;

		expect( params.get( 'date_from' ) ).toContain( '2025-12-10T00:00:00' );
		expect( params.get( 'date_to' ) ).toContain( '2025-12-10T23:59:59' );
	} );

	test( 'a question replaces all filters, and Undo brings them back', async ( {
		page,
	} ) => {
		const noFilters = {
			q: '',
			date: '',
			from: '',
			to: '',
			levels: [],
			messages: [],
			users: [],
			initiator: [],
			roles: [],
			exclude_current_user: false,
			exclude_users: [],
			exclude_messages: [],
			exclude_levels: [],
			exclude_initiator: [],
			exclude_roles: [],
			exclude_q: '',
		};

		await page.route( /search-options/, async ( route ) => {
			const response = await route.fetch();
			const json = await response.json();

			json.ask_log = { enabled: true };
			await route.fulfill( { response, json } );
		} );
		await page.route( /simple-history\/v1\/ask-log/, ( route ) => {
			const { question } = route.request().postDataJSON() ?? {};

			return route.fulfill( {
				json: question
					? {
							has_filters: true,
							user_messages: [],
							not_applied: [],
							filters: {
								...noFilters,
								q: question.includes( 'not me' ) ? '' : 'a',
								exclude_current_user:
									question.includes( 'not me' ),
							},
					  }
					: { available: true, examples: [ 'Example, not me' ] },
			} );
		} );

		const chips = page.locator( '.SimpleHistory-activeFilters__chip' );
		const ask = async ( question ) => {
			await page
				.getByRole( 'textbox', { name: /question/i } )
				.fill( question );
			await page
				.getByRole( 'button', { name: 'Ask', exact: true } )
				.click();
		};

		// Filters from before the question.
		await page.goto(
			`${ SIMPLE_HISTORY_PAGE }&levels=info&date=lastdays:30&exclude-search=zzz`
		);
		await expect( chips ).toHaveCount( 3 );

		await page
			.getByRole( 'button', { name: 'Ask in your own words' } )
			.click();
		// An example is asked at once.
		await page.getByRole( 'button', { name: 'Example, not me' } ).click();
		// A list, as a text alone fails at once while the old chips are there.
		await expect( chips ).toHaveText( [ 'User is not: me' ] );
		await expect(
			page.getByRole( 'textbox', { name: /question/i } )
		).toHaveValue( 'Example, not me' );
		await expect(
			page.getByRole( 'button', { name: 'Ask', exact: true } )
		).toBeFocused();
		// The number of events is on screen once, above the log, and said to
		// screen readers.
		await expect(
			page.locator( '.SimpleHistory-askLog__result' )
		).toHaveText( /^Filters set from your question\.\s*Undo$/ );
		await expect(
			page.locator( '.SimpleHistory-askLog [aria-live]' )
		).toContainText( /matching event/i );

		await ask( 'which plugins?' );
		await expect( page ).toHaveURL( /q=a/ );
		await expect( chips ).toHaveCount( 0 );

		await page.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( chips ).toHaveText( 'User is not: me' );

		// After a filter is changed by hand there is still a way back.
		const box = page.locator( '.SimpleHistory-askLog__panel' );
		const restore = box.getByRole( 'button', {
			name: 'Restore earlier filters',
		} );
		const addLevel = async () => {
			await page.getByRole( 'button', { name: 'Add filter' } ).click();
			await page.getByRole( 'menuitem', { name: 'Log level' } ).click();
			await page
				.getByRole( 'dialog', { name: 'Log level' } )
				.getByLabel( 'Info' )
				.check();
			await page.keyboard.press( 'Escape' );
		};

		await ask( 'which plugins?' );
		await expect( chips ).toHaveCount( 0 );
		await addLevel();
		await expect( chips ).toHaveText( 'Log level: Info' );
		await expect( box ).toContainText( 'You changed the filters' );
		await restore.click();
		await expect( chips ).toHaveText( 'User is not: me' );
		await expect( restore ).toHaveCount( 0 );

		// "Clear filters" has its own Undo.
		await ask( 'which plugins?' );
		await expect( chips ).toHaveCount( 0 );
		await addLevel();
		await expect( restore ).toBeVisible();
		await page.getByRole( 'button', { name: 'Clear filters' } ).click();
		await expect( restore ).toHaveCount( 0 );
	} );

	test( 'the box for questions starts in its field, and Esc closes the tag beside it', async ( {
		page,
	} ) => {
		await page.route( /search-options/, async ( route ) => {
			const response = await route.fetch();
			const json = await response.json();

			json.ask_log = { enabled: true };
			await route.fulfill( { response, json } );
		} );
		await page.route( /simple-history\/v1\/ask-log/, ( route ) =>
			route.fulfill( {
				json: {
					available: true,
					examples: [],
					experimental_setting_url: '#',
				},
			} )
		);
		await page.reload();

		const toggle = page.getByRole( 'button', {
			name: 'Ask in your own words',
		} );
		const tag = page.locator( '.sh-ExperimentalTagCompact' );
		const pill = tag.locator( '.sh-ExperimentalTag' );
		const getWidth = async () => ( await pill.boundingBox() ).width;

		// Not over the link before it, or outside the row, at any width.
		for ( const width of [ 390, 800, 1024, 1440 ] ) {
			await page.setViewportSize( { width, height: 800 } );
			await tag.hover();
			await expect.poll( getWidth ).toBeGreaterThan( 60 );

			const open = await pill.boundingBox();
			const link = await toggle.boundingBox();
			const row = await page
				.locator( '.SimpleHistory-filters__searchRow' )
				.boundingBox();

			expect( open.x ).toBeGreaterThanOrEqual( link.x + link.width );
			expect( open.x + open.width ).toBeLessThanOrEqual(
				row.x + row.width
			);
			await page.mouse.move( 0, 0 );
			await expect.poll( getWidth ).toBeLessThan( 40 );
		}

		await tag.hover();
		await expect.poll( getWidth ).toBeGreaterThan( 60 );
		await page.keyboard.press( 'Escape' );
		await expect.poll( getWidth ).toBeLessThan( 40 );
		await page.mouse.move( 0, 0 );

		await toggle.focus();
		await page.keyboard.press( 'Tab' );
		await expect.poll( getWidth ).toBeGreaterThan( 60 );
		await page.keyboard.press( 'Escape' );
		await expect.poll( getWidth ).toBeLessThan( 40 );

		const search = page.locator( '.SimpleHistory-filters__searchControl' );
		const { width: searchWidth } = await search.boundingBox();

		await toggle.click();
		await expect(
			page.getByRole( 'textbox', { name: /question/i } )
		).toBeFocused();
		// The search field stays as it is, and the question field is as wide.
		expect( ( await search.boundingBox() ).width ).toBe( searchWidth );
		expect(
			(
				await page
					.locator( '.SimpleHistory-askLog__field' )
					.boundingBox()
			).width
		).toBeCloseTo( searchWidth, 0 );
	} );

	test( 'Enter on a date chooses it and closes the window', async ( {
		page,
	} ) => {
		const chips = page.locator( '.SimpleHistory-activeFilters__chip' );
		const dialog = page.getByRole( 'dialog', { name: 'Date' } );

		await page.getByRole( 'button', { name: 'Add filter' } ).click();
		await page
			.getByRole( 'menuitem', { name: 'Date', exact: true } )
			.click();
		await dialog.getByLabel( 'Last 30 days' ).focus();
		await page.keyboard.press( 'Enter' );
		await expect( dialog ).toHaveCount( 0 );
		await expect( chips ).toHaveText( 'Date: Last 30 days' );

		const edit = chips.getByRole( 'button', { name: /^Date/ } );
		await expect( edit ).toBeFocused();

		// Already chosen, and with a choice made by the arrow keys.
		await page.keyboard.press( 'Enter' );
		await expect( dialog.getByLabel( 'Last 30 days' ) ).toBeFocused();
		await page.keyboard.press( 'ArrowUp' );
		await page.keyboard.press( 'Enter' );
		await expect( dialog ).toHaveCount( 0 );
		await expect( chips ).toHaveText( 'Date: Last 14 days' );
		await expect( edit ).toBeFocused();

		// Not for the button that opens the calendars.
		await page.keyboard.press( 'Enter' );
		await dialog.getByRole( 'button', { name: 'Custom range…' } ).focus();
		await page.keyboard.press( 'Enter' );
		await expect(
			dialog.getByRole( 'group', { name: 'From date' } )
		).toBeVisible();
	} );

	test( 'lists of filters start with what is looked for the most', async ( {
		page,
	} ) => {
		const openFilter = async ( name ) => {
			await page.getByRole( 'button', { name: 'Add filter' } ).click();
			await page.getByRole( 'menuitem', { name } ).click();

			return page
				.getByRole( 'dialog', { name } )
				.locator( '.SimpleHistory-filterEditor__options label' );
		};

		const levels = await openFilter( 'Log level' );
		await expect( levels.first() ).toHaveText( 'Emergency' );
		await expect( levels.last() ).toHaveText( 'Debug' );
		await page.keyboard.press( 'Escape' );

		const types = await openFilter( 'Message type' );
		await expect( types.first() ).toHaveText( 'Posts & Pages' );
	} );

	test( 'a group of message types is listed with its choices, and stands for them', async ( {
		page,
	} ) => {
		const chips = page.locator( '.SimpleHistory-activeFilters__chip' );
		const dialog = page.getByRole( 'dialog', { name: 'Message type' } );
		const rows = dialog.locator(
			'.SimpleHistory-filterEditor__options label'
		);
		const getType = ( name ) =>
			dialog.getByRole( 'checkbox', { name, exact: true } );

		await page
			.getByRole( 'button', { name: 'Plugins and updates' } )
			.click();
		await chips.getByRole( 'button' ).first().click();

		// Chosen groups are first, each with its own choices, all ticked.
		await expect( rows.nth( 0 ) ).toHaveText( 'Plugins' );
		await expect( rows.nth( 1 ) ).toHaveText( 'Activated plugins' );
		await expect( getType( 'Activated plugins' ) ).toBeChecked();
		await expect( getType( 'Updated themes' ) ).toBeChecked();
		await expect( getType( 'Posts created' ) ).not.toBeChecked();

		// Without one of them, the others are left.
		await getType( 'Activated plugins' ).uncheck();
		await expect( getType( 'Plugins' ) ).toBeChecked( {
			indeterminate: true,
		} );
		await expect( getType( 'Deactivated plugins' ) ).toBeChecked();
		await expect( chips ).toContainText(
			'Message type: Themes & Widgets, WordPress Core +7 more'
		);
		await expect( rows.nth( 1 ) ).toHaveText( 'Activated plugins' );

		// With all of them, the group is back.
		await getType( 'Activated plugins' ).check();
		await expect( getType( 'Plugins' ) ).toBeChecked();
		await expect( chips ).toHaveText(
			'Message type: Themes & Widgets, WordPress Core, Plugins'
		);

		// Enter does not untick what is already included.
		await dialog.getByRole( 'textbox' ).fill( 'plugin activated' );
		await expect( rows ).toHaveText( [
			'Activated plugins',
			'Deactivated plugins',
		] );
		await dialog.getByRole( 'textbox' ).fill( 'deactivated plugins' );
		await expect( rows ).toHaveCount( 1 );
		await page.keyboard.press( 'Enter' );
		await expect( rows.getByRole( 'checkbox' ) ).toBeChecked();

		// "Failed user logins" has the failed logins by unknown users too.
		await dialog.getByRole( 'textbox' ).fill( '' );
		await getType( 'Users' ).check();
		await getType( 'Failed login (unknown user)' ).uncheck();
		await expect( getType( 'Failed user logins' ) ).not.toBeChecked();
		await expect( getType( 'Failed login (known user)' ) ).toBeChecked();
	} );

	test( 'a link to a group of message types from before it got more choices works', async ( {
		page,
	} ) => {
		const messages = JSON.stringify( [
			{
				value: 'WordPress and plugins updates found',
				search_options: [
					'AvailableUpdatesLogger:core_update_available',
					'AvailableUpdatesLogger:plugin_update_available',
				],
			},
		] );

		await page.goto(
			`${ SIMPLE_HISTORY_PAGE }&messages=${ encodeURIComponent(
				messages
			) }`
		);

		const chips = page.locator( '.SimpleHistory-activeFilters__chip' );
		const boxes = page
			.getByRole( 'dialog', { name: 'Message type' } )
			.getByRole( 'checkbox' );

		await expect( chips ).toHaveText(
			'Message type: WordPress and plugins updates found'
		);
		await chips.getByRole( 'button' ).first().click();

		// Only what the link has, in the group that it is a part of.
		await expect( boxes.nth( 0 ) ).toBeChecked( { indeterminate: true } );
		await expect( boxes.nth( 1 ) ).toBeChecked();
		await expect( boxes.nth( 2 ) ).toBeChecked();
		await expect( boxes.nth( 3 ) ).not.toBeChecked();
	} );

	test( 'opening the date on a phone keeps the page where it is', async ( {
		page,
	} ) => {
		await page.setViewportSize( { width: 390, height: 600 } );
		await page.getByRole( 'button', { name: 'Add filter' } ).click();
		const before = await page.evaluate( () => window.scrollY );
		await page.getByRole( 'menuitem', { name: 'Date' } ).click();
		await expect( page.getByRole( 'radio' ).first() ).toBeFocused();
		expect(
			await page.evaluate( () => window.scrollY )
		).toBeGreaterThanOrEqual( before );
	} );

	test( 'the user filter suggests users before anything is typed', async ( {
		page,
	} ) => {
		await page.getByRole( 'button', { name: 'Add filter' } ).click();
		await page
			.getByRole( 'menuitem', { name: 'User', exact: true } )
			.click();

		const dialog = page.getByRole( 'dialog', { name: 'User' } );
		const me = dialog.getByRole( 'checkbox', { name: /\(you\)$/ } );
		const heading = dialog.getByText( 'You and the most active users' );

		await expect( heading ).toBeVisible();
		await expect( dialog.getByRole( 'textbox' ) ).toBeFocused();
		await me.check();
		await expect(
			page.locator( '.SimpleHistory-activeFilters__chip' )
		).toHaveText( 'User: me' );
		// The avatar is not part of the filter.
		expect( decodeURIComponent( page.url() ) ).not.toContain( 'avatar' );

		await dialog.getByRole( 'textbox' ).fill( 'zzz-no-such-user' );
		await expect( dialog ).toContainText( 'No users found.' );
		await expect( heading ).toHaveCount( 0 );
		await expect( me ).toBeChecked();
	} );

	test( 'the end of the log suggests Premium only when all dates are shown', async ( {
		page,
	} ) => {
		const hint = page.locator( '.sh-EndOfResultsHint' );
		const showOnlyPage = async ( route ) => {
			const response = await route.fetch();

			await route.fulfill( {
				response,
				headers: { ...response.headers(), 'x-wp-totalpages': '1' },
			} );
		};

		await page.route( /simple-history\/v1\/events\?/, showOnlyPage );
		await page.goto( SIMPLE_HISTORY_PAGE );
		await expect( hint ).toContainText( 'reached the end of the log' );
		await expect( hint ).toContainText( 'Simple History Premium' );

		await page.goto( `${ SIMPLE_HISTORY_PAGE }&date=lastdays:7` );
		await expect( hint ).toContainText( 'Remove or change the date' );
		await expect( hint ).not.toContainText( 'Premium' );
	} );

	test( 'a month missing from the list can be seen as chosen', async ( {
		page,
	} ) => {
		await page.goto( `${ SIMPLE_HISTORY_PAGE }&date=month:2024-01` );
		await page.locator( '.SimpleHistory-activeFilters__edit' ).click();
		await expect(
			page
				.getByRole( 'dialog', { name: 'Date' } )
				.getByLabel( 'January 2024' )
		).toBeChecked();
	} );

	test.describe( 'in a time zone far from the one of the site', () => {
		test.use( { timezoneId: 'Pacific/Auckland' } );

		test( 'months have the right name', async ( { page } ) => {
			await page.goto( `${ SIMPLE_HISTORY_PAGE }&date=month:2025-04` );
			await expect(
				page.locator( '.SimpleHistory-activeFilters__chip' )
			).toHaveText( 'Date: April 2025' );
		} );
	} );

	test( 'shows History Insights sidebar box', async ( { page } ) => {
		await expect(
			page.getByRole( 'heading', { name: 'History Insights' } )
		).toBeVisible();
	} );
} );
