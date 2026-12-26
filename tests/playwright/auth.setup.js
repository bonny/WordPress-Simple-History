const { test: setup } = require( '@playwright/test' );
const fs = require( 'fs' );
const path = require( 'path' );

const adminUser = process.env.WP_ADMIN_USER || 'claude';
const adminPassword = process.env.WP_ADMIN_PASSWORD || 'claude';
const storagePath = process.env.PLAYWRIGHT_STORAGE_STATE
	? path.resolve( process.env.PLAYWRIGHT_STORAGE_STATE )
	: path.join( __dirname, '.auth/admin.json' );

/**
 * Whether the cached storage state holds a logged-in cookie that is good for
 * at least another hour.
 *
 * @return {boolean} True if the cached session can be reused.
 */
function hasValidCachedSession() {
	if ( ! fs.existsSync( storagePath ) ) {
		return false;
	}

	let state;

	try {
		state = JSON.parse( fs.readFileSync( storagePath, 'utf8' ) );
	} catch ( error ) {
		return false;
	}

	const inAnHour = Date.now() / 1000 + 3600;

	// The browser sees a session cookie (expires -1), so its own expiry says
	// nothing. WordPress keeps the real one inside the value:
	// user|expiration|token|hmac. A session lasts two days.
	return ( state.cookies || [] ).some( ( cookie ) => {
		if ( ! cookie.name.startsWith( 'wordpress_logged_in_' ) ) {
			return false;
		}

		const expiration = Number(
			decodeURIComponent( cookie.value ).split( '|' )[ 1 ]
		);

		return expiration > inAnHour;
	} );
}

// Logs in once and saves the authenticated browser state so all tests can
// reuse it without logging in again on each run.
setup( 'authenticate as admin', async ( { page } ) => {
	fs.mkdirSync( path.dirname( storagePath ), { recursive: true } );

	// Skip login if a cached session is still valid — re-running creates
	// noise in the activity log. An expired one is replaced: WordPress then
	// redirects every test to wp-login.php, which shows up as selector
	// timeouts far from the real cause. Delete .auth/admin.json to force a
	// fresh login anyway.
	if ( hasValidCachedSession() ) {
		setup.skip( true, 'Re-using cached admin session' );
		return;
	}

	await page.goto( '/wp-login.php' );

	// WordPress empties the password field and focuses the form shortly after
	// the page has loaded. Wait for that, or it removes what is typed below
	// and the form is never sent.
	await page.waitForFunction( () =>
		// eslint-disable-next-line @wordpress/no-global-active-element
		document.activeElement?.matches( '#user_login, #user_pass' )
	);

	await page.fill( '#user_login', adminUser );
	await page.fill( '#user_pass', adminPassword );
	await page.click( '#wp-submit' );

	// Wait for the page after the login. The form is on wp-login.php too, so
	// waiting for that address would not wait at all. A wrong password never
	// gets here and is reported by the cookie check below.
	await page
		.waitForURL(
			( url ) =>
				url.pathname.includes( '/wp-admin/' ) ||
				url.searchParams.get( 'action' ) === 'confirm_admin_email',
			{ timeout: 15000 }
		)
		.catch( () => {} );

	// WordPress may show a "confirm admin email" interstitial — skip it.
	if ( page.url().includes( 'action=confirm_admin_email' ) ) {
		await page.click(
			'#confirm_admin_email_form [name="remind_me_later"]'
		);
		await page.waitForURL( '**/wp-admin/**' );
	}

	// A wrong password does not throw here — WordPress re-renders the login
	// form and Playwright happily saves a session with no auth cookie in it,
	// after which every test fails somewhere else entirely. Check for the
	// cookie and say so here instead.
	//
	// The dev password is no longer the word `claude` (Chrome's breach check
	// raised a bubble on every login), so this fires when
	// WP_ADMIN_PASSWORD is not exported. See CLAUDE.local.md.
	const state = await page.context().storageState();

	const isLoggedIn = state.cookies.some( ( cookie ) =>
		cookie.name.startsWith( 'wordpress_logged_in_' )
	);

	if ( ! isLoggedIn ) {
		throw new Error(
			`Logged in as "${ adminUser }" but no wordpress_logged_in cookie came back. ` +
				'Set WP_ADMIN_PASSWORD to the password in CLAUDE.local.md and try again.'
		);
	}

	// Save only a working login, since the file is reused by later runs.
	fs.writeFileSync( storagePath, JSON.stringify( state, null, 2 ) );
} );
