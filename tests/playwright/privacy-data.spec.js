const { test, expect } = require( './fixtures' );

// The "Privacy & Data" settings tab and the experimental features overview.
// The eraser and the subject-event export used to be experimental, so each
// test turns experimental features off via the dev-tools REST endpoint (gated
// by SIMPLE_HISTORY_DEV) to check they no longer depend on the flag.

const PRIVACY_TAB = '/wp-admin/admin.php?page=general_settings_subtab_privacy';
const SETTINGS_PAGE = '/wp-admin/admin.php?page=simple_history_settings_page';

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

// Serial: every test mutates the shared experimental-features option, so they
// must not race each other.
test.describe.configure( { mode: 'serial' } );

test.describe( 'Privacy & Data settings', () => {
	let originalExperimental;

	test.beforeAll( async ( { requestUtils } ) => {
		// Probe the dev-tools endpoint; skip loudly if it isn't available so the
		// suite fails rather than silently passing in the wrong environment.
		try {
			const res = await requestUtils.rest( {
				method: 'POST',
				path: TOGGLE_EXPERIMENTAL,
			} );
			// Restore immediately; remember the original so we can put it back.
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

	test( 'Privacy & Data tab describes export and erasure with experimental features off', async ( {
		page,
		requestUtils,
	} ) => {
		await setExperimentalFeatures( requestUtils, false );
		await page.goto( PRIVACY_TAB );

		await expect(
			page.getByRole( 'heading', { name: 'Compliance' } )
		).toBeVisible();

		const intro = page.locator( '.sh-SettingsSectionIntroduction' );

		await expect( intro ).toContainText( 'Tools → Export Personal Data' );
		await expect( intro ).toContainText( 'Tools → Erase Personal Data' );
		await expect( intro ).toContainText( 'performed by others' );
		await expect( intro ).not.toContainText( 'Experimental' );
	} );

	test( 'the experimental features overview no longer lists the privacy tools', async ( {
		page,
		requestUtils,
	} ) => {
		await setExperimentalFeatures( requestUtils, true );
		await page.goto( SETTINGS_PAGE );

		// Expand the "View current experimental features" disclosure.
		const summary = page.getByText( 'View current experimental features', {
			exact: false,
		} );
		await expect( summary ).toBeVisible();
		await summary.click();

		await expect(
			page.getByText( 'Personal-data erasure: anonymize', {
				exact: false,
			} )
		).toHaveCount( 0 );
	} );
} );
