import { LOGLEVELS_OPTIONS } from './constants';
import { humanTimeDiff } from '@wordpress/date';
import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Turn an event's GMT date into the moment it happened.
 *
 * `date_gmt` is a bare `Y-m-d H:i:s` string carrying no offset, so it has to be
 * marked as UTC before it is parsed.
 *
 * Relative times are built from this rather than from `date_local`, which
 * carries no offset either. `humanTimeDiff()` reads a zone-less string in the
 * zone `wp.date` was configured with, so `date_local` is only correct while
 * those settings are in place. WordPress hands them over in an inline script on
 * the `wp-date` handle, and on a site where something strips or defers inline
 * admin scripts they never arrive — `@wordpress/date` then falls back to UTC and
 * every event reads off by the site's own UTC offset. An absolute instant has no
 * such dependency.
 *
 * The REST schema allows the field to be null, and a caller can leave it out
 * of `_fields` — including one in another repo with its own hand-kept list. So
 * return null rather than throw: without an error boundary above them, a throw
 * here takes the whole event list down with it.
 *
 * @param {Object} event          Event object.
 * @param {string} event.date_gmt Event date in GMT, as `Y-m-d H:i:s`.
 * @return {Date|null} The moment the event was logged, or null without a date.
 */
export function getEventDate( event ) {
	if ( ! event?.date_gmt ) {
		return null;
	}

	return new Date( event.date_gmt.replace( ' ', 'T' ) + 'Z' );
}

/**
 * A relative time for an event, e.g. "3 minutes ago", refreshed every second.
 *
 * @param {Object} event Event object.
 * @return {string} The relative time, or an empty string without a date.
 */
export function useEventRelativeTime( event ) {
	const dateGmt = event?.date_gmt;

	const [ formatted, setFormatted ] = useState( () => {
		const eventDate = getEventDate( event );

		return eventDate ? humanTimeDiff( eventDate ) : '';
	} );

	useEffect( () => {
		if ( ! dateGmt ) {
			setFormatted( '' );

			return undefined;
		}

		const update = () =>
			setFormatted(
				humanTimeDiff( getEventDate( { date_gmt: dateGmt } ) )
			);

		update();

		const intervalId = setInterval( update, 1000 );

		return () => clearInterval( intervalId );
	}, [ dateGmt ] );

	return formatted;
}

/**
 * Fields to request from the events REST API endpoint.
 * Shared across all event fetchers to keep field lists in sync.
 */
export const EVENT_FIELDS = [
	'id',
	'logger',
	'date_local',
	'date_gmt',
	'message',
	'message_html',
	'message_uninterpolated',
	// The message template in the site language, with its placeholders;
	// labels the chip for a hidden event type without naming one event.
	'message_template',
	'message_key',
	'details_data',
	'details_html',
	'loglevel',
	'occasions_id',
	'subsequent_occasions_count',
	'initiator',
	'initiator_data',
	'ip_addresses',
	'via',
	'ai_origin',
	'permalink',
	'sticky',
	'sticky_appended',
	'backfilled',
	'action_links',
	'object_history_link',
	'reactions',
];

/**
 * The calendar day of a custom date filter value, as Y-m-d.
 *
 * Every picker (date fields, URL, chart click, "Ask in your own words")
 * stores the chosen day as a Date at UTC midnight, so the day is read in
 * UTC. The defaults are timezone-less strings like "2026-12-26T00:00:00".
 *
 * @param {Date|string} value Date filter value.
 * @return {string} Y-m-d.
 */
export function toUtcYmd( value ) {
	if ( value instanceof Date ) {
		return value.toISOString().slice( 0, 10 );
	}

	return String( value ).slice( 0, 10 );
}

/**
 * Start of a calendar day in the browser's time zone.
 *
 * @param {number} year       Full year.
 * @param {number} monthIndex Month, 0 for January.
 * @param {number} day        Day of the month; out-of-range values roll over.
 * @return {Date} Local midnight.
 */
function localDayStart( year, monthIndex, day ) {
	return new Date( year, monthIndex, day, 0, 0, 0, 0 );
}

/**
 * Last second of a calendar day in the browser's time zone.
 *
 * @param {number} year       Full year.
 * @param {number} monthIndex Month, 0 for January.
 * @param {number} day        Day of the month; out-of-range values roll over.
 * @return {Date} Local 23:59:59.
 */
function localDayEnd( year, monthIndex, day ) {
	return new Date( year, monthIndex, day, 23, 59, 59, 0 );
}

/**
 * A Date as ISO 8601 with the browser's UTC offset, e.g.
 * "2026-12-01T00:00:00-05:00". The server reads the offset, so the time
 * means the same moment whatever the site's time zone is.
 *
 * @param {Date} date Date.
 * @return {string} Date-time with offset.
 */
export function toLocalIsoWithOffset( date ) {
	const pad = ( number ) => String( Math.abs( number ) ).padStart( 2, '0' );
	const offsetMinutes = -date.getTimezoneOffset();
	const sign = offsetMinutes >= 0 ? '+' : '-';

	return (
		`${ date.getFullYear() }-${ pad( date.getMonth() + 1 ) }-${ pad(
			date.getDate()
		) }` +
		`T${ pad( date.getHours() ) }:${ pad( date.getMinutes() ) }:${ pad(
			date.getSeconds()
		) }` +
		`${ sign }${ pad(
			Math.floor( Math.abs( offsetMinutes ) / 60 )
		) }:${ pad( Math.abs( offsetMinutes ) % 60 ) }`
	);
}

/**
 * Today's date in the browser's time zone, as Y-m-d.
 *
 * The log shows dates in the visitor's time zone, so this is the "today"
 * they mean when they ask about it.
 *
 * @return {string} Date.
 */
export function getBrowserToday() {
	// The time is local, so its first ten characters are the local day.
	return toLocalIsoWithOffset( new Date() ).slice( 0, 10 );
}

/**
 * The date filter as API parameters, in the visitor's time zone.
 *
 * The log shows dates in the browser's time zone, so "Today", "Last 7
 * days" and a picked range mean days in that zone too: the day you see is
 * the day you filter. Each option becomes exact start and end times with
 * the browser's offset. "Last N days" has no end, so new events keep
 * showing, as the server's own lastdays did.
 *
 * Anything not recognised is passed on as `dates` for the server to read,
 * in the site's time zone.
 *
 * @param {string}      selectedDateOption Date option, e.g. "lastdays:7".
 * @param {Date|string} customFrom         Custom range start, see toUtcYmd().
 * @param {Date|string} customTo           Custom range end, see toUtcYmd().
 * @param {Date}        now                Optional. The current time.
 * @return {Object} Some of date_from, date_to and dates.
 */
export function getDateRangeForQuery(
	selectedDateOption,
	customFrom,
	customTo,
	now = new Date()
) {
	if ( ! selectedDateOption || selectedDateOption === 'allDates' ) {
		return {};
	}

	const year = now.getFullYear();
	const month = now.getMonth();
	const day = now.getDate();

	const lastDays = /^lastdays:(\d+)$/.exec( selectedDateOption );

	if ( lastDays ) {
		// "Last 1 day" is today, as on the server.
		const days = Math.max( 1, Number( lastDays[ 1 ] ) );

		return {
			date_from: toLocalIsoWithOffset(
				localDayStart( year, month, day - ( days - 1 ) )
			),
		};
	}

	if ( selectedDateOption === 'yesterday' ) {
		return {
			date_from: toLocalIsoWithOffset(
				localDayStart( year, month, day - 1 )
			),
			date_to: toLocalIsoWithOffset(
				localDayEnd( year, month, day - 1 )
			),
		};
	}

	const monthOption = /^month:(\d{4})-(\d{2})$/.exec( selectedDateOption );

	if ( monthOption ) {
		const optionYear = Number( monthOption[ 1 ] );
		const optionMonth = Number( monthOption[ 2 ] ) - 1;

		return {
			date_from: toLocalIsoWithOffset(
				localDayStart( optionYear, optionMonth, 1 )
			),
			// Day 0 of the next month is the last day of this one.
			date_to: toLocalIsoWithOffset(
				localDayEnd( optionYear, optionMonth + 1, 0 )
			),
		};
	}

	if ( selectedDateOption === 'customRange' ) {
		const range = {};
		const fromYmd = /^(\d{4})-(\d{2})-(\d{2})$/.exec(
			toUtcYmd( customFrom )
		);
		const toYmd = /^(\d{4})-(\d{2})-(\d{2})$/.exec( toUtcYmd( customTo ) );

		if ( fromYmd ) {
			range.date_from = toLocalIsoWithOffset(
				localDayStart(
					Number( fromYmd[ 1 ] ),
					Number( fromYmd[ 2 ] ) - 1,
					Number( fromYmd[ 3 ] )
				)
			);
		}

		if ( toYmd ) {
			range.date_to = toLocalIsoWithOffset(
				localDayEnd(
					Number( toYmd[ 1 ] ),
					Number( toYmd[ 2 ] ) - 1,
					Number( toYmd[ 3 ] )
				)
			);
		}

		return range;
	}

	return { dates: selectedDateOption };
}

/**
 * First and last day of a period, for a custom range that shows the same days.
 *
 * @param {string} selectedDateOption Date option, e.g. "lastdays:7".
 * @return {Object} from and to, as Dates at UTC midnight. Empty when no period is chosen.
 */
export function getPeriodAsRange( selectedDateOption ) {
	const { date_from: start, date_to: end } =
		getDateRangeForQuery( selectedDateOption );

	if ( ! start ) {
		return {};
	}

	const today = getBrowserToday();
	const lastDay = end?.slice( 0, 10 ) ?? today;

	return {
		from: new Date( start.slice( 0, 10 ) ),
		to: new Date( lastDay > today ? today : lastDay ),
	};
}

/**
 * Read context filters, one "key:value" per line.
 *
 * Lines without a key or a value are left out, and only the last value of a
 * key counts, as the API takes an object.
 *
 * @param {string} text Context filters as entered.
 * @return {Object<string, string>} Values by key.
 */
export function parseContextFilters( text ) {
	const contextFilters = {};

	( text || '' ).split( '\n' ).forEach( ( line ) => {
		// First colon only, as the value may contain colons.
		const colonIndex = line.indexOf( ':' );
		const key = line.slice( 0, Math.max( colonIndex, 0 ) ).trim();
		const value = line.slice( colonIndex + 1 ).trim();

		if ( key && value ) {
			contextFilters[ key ] = value;
		}
	} );

	return contextFilters;
}

/**
 * If query params from generateAPIQueryParams() are for all dates. "All dates"
 * is sent as no date at all.
 *
 * @param {Object|null} queryParams Query params.
 * @return {boolean} True if events from all dates are asked for.
 */
export function isQueryForAllDates( queryParams ) {
	return (
		!! queryParams &&
		! queryParams.dates &&
		! queryParams.date_from &&
		! queryParams.date_to
	);
}

/**
 * Generate API query object based on selected filters.
 *
 * @param {Object} props
 * @param {Array}  props.selectedLogLevels
 * @param {Array}  props.selectedMessageTypes
 * @param {Array}  props.selectedUsersWithId
 * @param {Array}  props.selectedUserRoles      Role slugs, e.g. [ 'editor' ].
 * @param {Array}  props.selectedInitiator
 * @param {string} props.enteredIPAddress
 * @param {Array}  props.selectedContextFilters
 * @param {string} props.enteredSearchText
 * @param {string} props.selectedDateOption
 * @param {Date}   props.selectedCustomDateFrom
 * @param {Date}   props.selectedCustomDateTo
 * @param {number} props.page
 * @param {Object} props.pagerSize
 * @return {Object} API query object.
 */
export function generateAPIQueryParams( props ) {
	const {
		selectedLogLevels,
		selectedMessageTypes,
		selectedUsersWithId,
		// Default to empty, so a caller that predates the role filter
		// still works.
		selectedUserRoles = [],
		selectedInitiator,
		enteredIPAddress,
		selectedContextFilters,
		enteredMetadataSearch,
		showAIOnly,
		enteredSearchText,
		selectedDateOption,
		selectedCustomDateFrom,
		selectedCustomDateTo,
		page,
		pagerSize,
		excludeSearch,
		excludeLogLevels,
		excludeLoggers,
		excludeMessages,
		excludeUsers,
		excludeUserRoles = [],
		excludeInitiator,
		excludeContextFilters,
		surroundingEventId,
		surroundingCount,
	} = props;

	// If surrounding event ID is provided, return a minimal query params object.
	// The surrounding events feature bypasses most filters and shows events
	// chronologically before and after the specified event.
	if ( surroundingEventId ) {
		const params = {
			surrounding_event_id: surroundingEventId,
			_fields: EVENT_FIELDS,
		};

		// Add surrounding_count if specified.
		if ( surroundingCount ) {
			params.surrounding_count = surroundingCount;
		}

		return params;
	}

	// Create query params based on selected filters.
	const eventsQueryParams = {
		page,
		per_page: pagerSize.page,
		_fields: EVENT_FIELDS,
	};

	if ( enteredSearchText ) {
		eventsQueryParams.search = enteredSearchText;
	}

	Object.assign(
		eventsQueryParams,
		getDateRangeForQuery(
			selectedDateOption,
			selectedCustomDateFrom,
			selectedCustomDateTo
		)
	);

	if ( selectedLogLevels.length ) {
		// The level filter stores the translated labels, not the values we can use in the API.
		// Use the LOGLEVELS_OPTIONS to find the value for the translated label. Also accept
		// the value itself ("info"), as links from Helpers::get_filtered_events_url() and
		// hand-written URLs use it, and it works whatever the admin language (issue 388).
		const selectedLogLevelsValues = [];
		selectedLogLevels.forEach( ( selectedLogLevel ) => {
			const logLevelOption = LOGLEVELS_OPTIONS.find(
				( logLevelOptionLocal ) =>
					logLevelOptionLocal.label === selectedLogLevel ||
					logLevelOptionLocal.value === selectedLogLevel.toLowerCase()
			);

			if ( logLevelOption ) {
				selectedLogLevelsValues.push( logLevelOption.value );
			}
		} );

		if ( selectedLogLevelsValues.length ) {
			eventsQueryParams.loglevels = selectedLogLevelsValues;
		}
	}

	if ( selectedMessageTypes.length ) {
		// Array with strings with the message types.
		const selectedMessageTypesValues = [];

		selectedMessageTypes.forEach( ( selectedMessageTypesValue ) => {
			selectedMessageTypesValue.search_options.forEach(
				( searchOption ) => {
					selectedMessageTypesValues.push( searchOption );
				}
			);
		} );

		eventsQueryParams.messages = selectedMessageTypesValues.join( ',' );
	}

	// Add selected users ids to query params.
	// selectedUsers is an array of strings with the user name and email (not id).
	// ie. ["john doe (john@example.com)", ...]
	// eventsQueryParams.users should be an array of user ids.
	if ( selectedUsersWithId.length ) {
		// Array with user ids.
		const selectedUsersValues = selectedUsersWithId.map(
			( selectedUserWithId ) => {
				return selectedUserWithId.id;
			}
		);

		eventsQueryParams.users = selectedUsersValues;
	}

	if ( selectedUserRoles.length > 0 ) {
		eventsQueryParams.user_roles = selectedUserRoles;
	}

	// Add selected initiators to query params.
	if ( selectedInitiator.length > 0 ) {
		const selectedInitiatorValues = selectedInitiator.map(
			( initiator ) => {
				return initiator.initiator_key || initiator.value;
			}
		);
		eventsQueryParams.initiator = selectedInitiatorValues;
	}

	// Add IP address filter to query params.
	if ( enteredIPAddress && enteredIPAddress.trim().length > 0 ) {
		eventsQueryParams.ip_address = enteredIPAddress.trim();
	}

	// Add selected context filters to query params.
	// selectedContextFilters is a string with newline-separated "key:value" pairs.
	const contextFilters = parseContextFilters( selectedContextFilters );

	if ( Object.keys( contextFilters ).length > 0 ) {
		eventsQueryParams.context_filters = contextFilters;
	}

	// Add metadata search (plain text search across all context values).
	if ( enteredMetadataSearch && enteredMetadataSearch.trim().length > 0 ) {
		eventsQueryParams.metadata_search = enteredMetadataSearch.trim();
	}

	// Show only events that have an AI agent attribution.
	if ( showAIOnly ) {
		eventsQueryParams.ai_only = true;
	}

	// Add exclusion/negative filters - hide events matching these criteria.
	if ( excludeSearch && excludeSearch.trim().length > 0 ) {
		eventsQueryParams.exclude_search = excludeSearch;
	}

	if ( excludeLogLevels && excludeLogLevels.length > 0 ) {
		eventsQueryParams.exclude_loglevels = excludeLogLevels;
	}

	if ( excludeLoggers && excludeLoggers.length > 0 ) {
		eventsQueryParams.exclude_loggers = excludeLoggers;
	}

	if ( excludeMessages && excludeMessages.length > 0 ) {
		// Same shape as selectedMessageTypes: each entry carries one or more
		// "LoggerSlug:message_key" strings in search_options.
		const excludeMessageValues = [];

		excludeMessages.forEach( ( messageType ) => {
			( messageType.search_options || [] ).forEach( ( searchOption ) => {
				excludeMessageValues.push( searchOption );
			} );
		} );

		if ( excludeMessageValues.length ) {
			eventsQueryParams.exclude_messages = excludeMessageValues;
		}
	}

	if ( excludeUsers && excludeUsers.length > 0 ) {
		// Map user objects to user IDs
		const excludeUserIds = excludeUsers.map( ( user ) => {
			return parseInt( user.id, 10 );
		} );
		eventsQueryParams.exclude_users = excludeUserIds;
	}

	if ( excludeUserRoles.length > 0 ) {
		eventsQueryParams.exclude_user_roles = excludeUserRoles;
	}

	if ( excludeInitiator && excludeInitiator.length > 0 ) {
		const excludeInitiatorValues = excludeInitiator.map( ( initiator ) => {
			return initiator.initiator_key || initiator.value;
		} );
		eventsQueryParams.exclude_initiator = excludeInitiatorValues;
	}

	// Add excluded context filters to query params.
	// excludeContextFilters is a string with newline-separated "key:value" pairs.
	const excludedContext = parseContextFilters( excludeContextFilters );

	if ( Object.keys( excludedContext ).length > 0 ) {
		eventsQueryParams.exclude_context_filters = excludedContext;
	}

	// Check if there are any search options, besides date.
	// Anything selected besides date will disable sticky events.
	const hasSearchOptions =
		enteredSearchText ||
		selectedLogLevels.length ||
		selectedMessageTypes.length ||
		selectedUsersWithId.length ||
		selectedUserRoles.length > 0 ||
		selectedInitiator.length > 0 ||
		( enteredIPAddress && enteredIPAddress.trim().length > 0 ) ||
		( selectedContextFilters &&
			selectedContextFilters.trim().length > 0 ) ||
		( enteredMetadataSearch && enteredMetadataSearch.trim().length > 0 ) ||
		showAIOnly ||
		( excludeSearch && excludeSearch.trim().length > 0 ) ||
		( excludeLogLevels && excludeLogLevels.length > 0 ) ||
		( excludeLoggers && excludeLoggers.length > 0 ) ||
		( excludeMessages && excludeMessages.length > 0 ) ||
		( excludeUsers && excludeUsers.length > 0 ) ||
		excludeUserRoles.length > 0 ||
		( excludeInitiator && excludeInitiator.length > 0 ) ||
		( excludeContextFilters && excludeContextFilters.trim().length > 0 );

	// If first page and no search options then include sticky events.
	if ( page === 1 && ! hasSearchOptions ) {
		eventsQueryParams.include_sticky = true;
	}

	return eventsQueryParams;
}

/**
 * Redirect to event permalink.
 *
 * @param {Object} props
 * @param {Object} props.event
 */
export function navigateToEventPermalink( { event } ) {
	// Pushstate does not trigger hashchange event, so we need to do it manually.
	window.location.hash = `#simple-history/event/${ event.id }`;
}

/**
 * Custom hook to get the URL fragment.
 *
 * Based on solution:
 * https://stackoverflow.com/questions/58442168/why-useeffect-doesnt-run-on-window-location-pathname-changes/58443076#58443076
 */
export const useURLFragment = () => {
	const [ fragment, setFragment ] = useState( window.location.hash );

	const listenToPopstate = () => {
		setFragment( window.location.hash );
	};

	useEffect( () => {
		window.addEventListener( 'popstate', listenToPopstate );

		return () => {
			window.removeEventListener( 'popstate', listenToPopstate );
		};
	}, [] );

	return fragment;
};

/**
 * Get the URL of a file inside the plugin directory.
 *
 * Uses the plugin URL passed from PHP, so it works on sites where wp-content
 * is moved or WordPress lives in a subdirectory (Bedrock and similar).
 *
 * @param {string} path Path relative to the plugin root, e.g. "assets/images/x.png".
 * @return {string} Absolute URL to the file.
 */
export function getPluginAssetUrl( path ) {
	const pluginDirUrl =
		window.simpleHistoryReactData?.pluginDirUrl ||
		'/wp-content/plugins/simple-history/';

	return pluginDirUrl.replace( /\/?$/, '/' ) + path.replace( /^\//, '' );
}

/**
 * Build tracking URL with standardized UTM parameters for analytics.
 *
 * Creates consistent tracking URLs for monitoring which features generate
 * user interest in premium functionality. UTM parameters follow a structured
 * naming convention for easy analysis in Google Analytics.
 *
 * Uses utm_campaign as the primary tracking parameter because it appears in
 * standard GA4 Traffic Acquisition reports (unlike utm_content which requires
 * Custom Explorations to view).
 *
 * @param {string} url         Base URL to add tracking parameters to.
 * @param {string} utmCampaign Campaign identifier in format: {category}_{location}_{action}
 *                             Examples:
 *                             - 'premium_dashboard_sidebar' - Sidebar promo on main dashboard
 *                             - 'premium_stats_daterange' - Date range feature in stats
 *                             - 'premium_export_banner' - Export page premium promo
 *                             - 'premium_events_ipaddress' - IP address Google Maps feature
 *                             - 'docs_filter_help' - Documentation for filter help
 * @param {string} utmSource   Traffic source. Default: 'wpadmin'. Alternative: 'wordpress_admin'
 * @param {string} utmMedium   Traffic medium. Default: 'plugin'. Alternative: 'Simple_History'
 * @param {string} utmContent  Optional content identifier for A/B testing variations.
 *                             Only use when testing different versions of the SAME feature.
 *                             Examples: 'blue_button', 'variant_a', 'top_link'.
 *                             Leave empty for standard tracking.
 * @return {string} URL with UTM tracking parameters appended.
 */
export function getTrackingUrl(
	url,
	utmCampaign,
	utmSource = 'wpadmin',
	utmMedium = 'plugin',
	utmContent = ''
) {
	const { addQueryArgs } = wp.url;

	const params = {
		utm_source: utmSource,
		utm_medium: utmMedium,
		utm_campaign: utmCampaign,
	};

	// Only add utm_content if provided (for A/B testing).
	if ( utmContent ) {
		params.utm_content = utmContent;
	}

	return addQueryArgs( url, params );
}

/**
 * Parse an error from wp.apiFetch into a structured details object.
 *
 * Two shapes arrive here, depending on how apiFetch was called:
 *
 * - With `parse: false` apiFetch rejects with the raw `Response`, leaving the
 *   body unread. We read it here.
 * - Otherwise apiFetch rejects with the already-parsed REST error object
 *   (`{ code, message, data }`), or a plain JS `Error`.
 *
 * @param {Error|Response} error The caught error from apiFetch.
 * @return {Promise<Object>} Error details with code, statusText, bodyJson, bodyText.
 */
export async function parseApiFetchError( error ) {
	const errorDetails = {
		code: null,
		statusText: null,
		bodyJson: null,
		bodyText: null,
	};

	if ( ! error ) {
		errorDetails.bodyText = __( 'Unknown error', 'simple-history' );

		return errorDetails;
	}

	// An unread Response, from a `parse: false` call.
	//
	// Detected by its own `json()`/`text()` methods rather than by
	// `statusText`: HTTP/2 dropped the status reason phrase, so `statusText`
	// is always an empty string there. Testing it sent every failed request
	// on an HTTP/2 site — most sites — down the "Unknown error" path below,
	// discarding a response body that said exactly what went wrong.
	if (
		typeof error.json === 'function' &&
		typeof error.text === 'function'
	) {
		const contentType = error.headers?.get( 'Content-Type' );
		errorDetails.code = error.status || null;
		errorDetails.statusText = error.statusText || null;

		// The body is a stream and reading it can fail — on invalid JSON, or
		// if something upstream consumed it already. Losing the body should
		// not cost us the status we already have.
		try {
			if ( contentType && contentType.includes( 'application/json' ) ) {
				errorDetails.bodyJson = await error.json();
			} else {
				errorDetails.bodyText = await error.text();
			}
		} catch ( bodyError ) {
			errorDetails.bodyText = __(
				'Could not read the error response body.',
				'simple-history'
			);
		}

		return errorDetails;
	}

	// Error already parsed by apiFetch (REST error object or JS Error).
	if ( error.code || error.message ) {
		errorDetails.code = error.data?.status || error.code || null;

		// Keep `data` — it carries the diagnostic detail, such as the database
		// error behind a failed query. Rebuilding this object from `code` and
		// `message` alone used to throw that away.
		errorDetails.bodyJson = error.code
			? {
					code: error.code,
					message: error.message,
					...( error.data ? { data: error.data } : {} ),
			  }
			: null;
		errorDetails.bodyText = error.code ? null : error.message;

		return errorDetails;
	}

	errorDetails.bodyText = __( 'Unknown error', 'simple-history' );

	return errorDetails;
}

/**
 * Whether a parsed apiFetch error is an auth failure: an expired nonce/session
 * or a missing capability. A retry cannot fix those — the page keeps its
 * stale nonce even after signing in again in another tab — so callers should
 * point at a page reload instead of offering a retry.
 *
 * @param {Object} errorDetails Result of parseApiFetchError().
 * @return {boolean} True for 401/403 or the REST codes WordPress uses for them.
 */
export function isAuthFailureError( errorDetails ) {
	const restErrorCode = errorDetails.bodyJson?.code;
	const status =
		typeof errorDetails.code === 'number' ? errorDetails.code : null;

	return (
		restErrorCode === 'rest_cookie_invalid_nonce' ||
		restErrorCode === 'rest_forbidden' ||
		status === 401 ||
		status === 403
	);
}

/**
 * Get the underlying database error message from parsed error details, if the
 * failure was a database error.
 *
 * The REST API attaches the real `$wpdb->last_error` string to the error
 * response, which is far more actionable than "Database query failed." — it
 * names the table and the problem, e.g. a corrupt index.
 *
 * @param {Object} errorDetails Output of parseApiFetchError().
 * @return {string} The database error message, or an empty string.
 */
export function getDatabaseErrorMessage( errorDetails ) {
	const bodyJson = errorDetails?.bodyJson;

	if ( bodyJson?.code !== 'simple_history_db_error' ) {
		return '';
	}

	const dbError = bodyJson?.data?.db_error;

	return typeof dbError === 'string' ? dbError : '';
}

/**
 * Strip HTML tags and decode entities, returning plain text.
 *
 * Uses DOMParser rather than assigning to a detached element's innerHTML.
 * A detached node is not inert: `div.innerHTML = '<img src=x onerror=…>'`
 * starts the image load and fires the handler even though the node was never
 * added to the document, so the old approach executed attacker-supplied event
 * handlers while appearing to strip them. DOMParser documents have no browsing
 * context — they don't fetch resources or run handlers.
 *
 * @param {string} html
 * @return {string} Plain text, or empty string for non-string input.
 */
export function htmlToPlainText( html ) {
	if ( ! html || typeof html !== 'string' ) {
		return '';
	}

	const doc = new DOMParser().parseFromString( html, 'text/html' );

	return ( doc.body.textContent || '' ).replace( /\n{3,}/g, '\n\n' ).trim();
}

/**
 * Format a number using the admin locale, e.g. 187304 → "187 304" or "187,304".
 *
 * The JavaScript counterpart to PHP's number_format_i18n(), which the PHP-rendered
 * surfaces already use. Without it the React UI shows raw digits while the stats
 * page right next to it shows grouped ones.
 *
 * WordPress ships no JS number formatter — `@wordpress/i18n` exports no such
 * function, not even in versions well ahead of core. Core is adding one in
 * https://github.com/WordPress/gutenberg/pull/71214 (issue #22628), and it uses
 * native Intl.NumberFormat rather than the separators WordPress translators define
 * for number_format_i18n(). We deliberately match that upstream behaviour — name,
 * signature and en-US fallback — so that once `numberFormatI18n` ships in a
 * WordPress we support, this implementation can be deleted and the import swapped
 * without touching a single call site.
 *
 * A consequence worth knowing: separators come from the browser's CLDR data, not
 * from WordPress's translated `number_format_thousands_sep`, so a site filtering
 * `number_format_i18n` is not reflected here. Core accepted the same tradeoff —
 * an earlier attempt at exact PHP parity failed on rounding differences.
 *
 * @param {number} value      Number to format.
 * @param {number} [decimals] Number of decimal places. Defaults to 0, matching number_format_i18n().
 * @return {string} Locale-formatted number, or the value coerced to string if not finite.
 */
export function numberFormatI18n( value, decimals = 0 ) {
	if ( typeof value !== 'number' || ! Number.isFinite( value ) ) {
		return String( value ?? '' );
	}

	// Intl throws outside 0–20; core clamps to the same range for Node compatibility.
	const fractionDigits = Math.min(
		Math.max( Math.trunc( decimals ), 0 ),
		20
	);

	const options = {
		minimumFractionDigits: fractionDigits,
		maximumFractionDigits: fractionDigits,
	};

	return new Intl.NumberFormat( getAdminLocale(), options ).format( value );
}

/**
 * Resolve the admin locale as a BCP 47 tag usable by the Intl APIs.
 *
 * WordPress renders the locale into the html lang attribute via
 * get_bloginfo( 'language' ), which returns BCP 47 ("en-US") rather than the
 * underscored form get_locale() gives ("en_US") — so the attribute is already the
 * shape Intl wants. The underscore replacement is defensive: some locales and
 * filtered values still come through as "sv_SE".
 *
 * In wp-admin get_bloginfo( 'language' ) resolves through determine_locale(), which
 * returns the *user's* locale, so a user whose personal admin language differs from
 * the site language gets their own grouping.
 *
 * @return {string} A canonical locale tag, or 'en-US' when the attribute is missing or invalid.
 */
function getAdminLocale() {
	const lang = ( document.documentElement.lang || '' ).replace( '_', '-' );

	if ( ! lang ) {
		return 'en-US';
	}

	try {
		// Rejects malformed tags without constructing a formatter, matching how
		// core validates. Falling back to the browser default instead would silently
		// format in a locale the user never chose.
		return Intl.getCanonicalLocales( lang )[ 0 ] ?? 'en-US';
	} catch ( error ) {
		return 'en-US';
	}
}

/**
 * Scroll the page when there is little room for a window under an element.
 *
 * Without it, a menu in a low or zoomed window shows only its first rows.
 *
 * @param {Element|null} element      Element the window opens under.
 * @param {number}       neededHeight Height of the window.
 */
export function makeRoomBelow( element, neededHeight = 440 ) {
	// Below the toolbar at the top of WordPress admin.
	const topMargin = 60;

	if ( ! element ) {
		return;
	}

	const { top, bottom } = element.getBoundingClientRect();

	if ( window.innerHeight - bottom < neededHeight && top > topMargin ) {
		window.scrollBy( {
			top: Math.min(
				top - topMargin,
				neededHeight - ( window.innerHeight - bottom )
			),
			behavior: 'instant',
		} );
	}
}
