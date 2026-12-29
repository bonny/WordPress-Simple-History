import { dateI18n } from '@wordpress/date';
import { __, _x, sprintf } from '@wordpress/i18n';
import { DEFAULT_DATE_OPTION_GROUPS, LOGLEVELS_OPTIONS } from './constants';
import { getFilterKind, getFilterOrder, getUserLabel } from './filter-options';
import { parseContextFilters } from './functions';

/**
 * Helpers for the filters in use on the event log page.
 *
 * They all take the same object, built in EventsGui from the URL state:
 * date, from, to, q, levels, messages, users, initiator, roles, ip, context,
 * metadata, aiOnly, and the exclusions excludeUsers, excludeMessages,
 * excludeLevels, excludeLoggers, excludeRoles, excludeInitiator,
 * excludeSearch and excludeContext.
 */

/**
 * The calendar day of a custom date, as Y-m-d.
 *
 * A picked date is a Date at UTC midnight, the default is a string.
 *
 * @param {Date|string} value Custom from or to date.
 * @return {string} Day.
 */
export function toDay( value ) {
	return value instanceof Date
		? value.toISOString().slice( 0, 10 )
		: String( value || '' ).slice( 0, 10 );
}

/**
 * Whether a filter limits what the log shows.
 *
 * @param {string} filterId Name of the filter, e.g. "users".
 * @param {*}      value    What it is set to.
 * @return {boolean} Whether it does.
 */
export function isFilterSet( filterId, value ) {
	switch ( filterId ) {
		case 'date':
			return Boolean( value ) && value !== 'allDates';
		case 'from':
		case 'to':
			// They go with the date filter.
			return false;
		case 'aiOnly':
			return value;
		default:
			return value.length > 0;
	}
}

/**
 * A string that is the same for two sets of filters that show the same events.
 *
 * Labels are left out, so a set of filters compares equal however it was made.
 *
 * @param {Object} filters Filters in use.
 * @return {string} Key.
 */
export function getFiltersKey( filters ) {
	const ids = ( users ) => users.map( ( user ) => String( user.id ) );
	const types = ( messages ) =>
		messages.map( ( message ) => message.search_options.join( ',' ) );
	const initiators = ( list ) =>
		list.map( ( item ) => item.initiator_key || item.value );
	const isCustomRange = filters.date === 'customRange';

	return JSON.stringify( [
		isFilterSet( 'date', filters.date ) ? filters.date : '',
		isCustomRange ? toDay( filters.from ) : '',
		isCustomRange ? toDay( filters.to ) : '',
		filters.q,
		filters.levels,
		types( filters.messages ),
		ids( filters.users ),
		initiators( filters.initiator ),
		filters.roles,
		filters.ip,
		filters.context,
		filters.metadata,
		filters.aiOnly,
		ids( filters.excludeUsers ),
		types( filters.excludeMessages ),
		filters.excludeLevels,
		filters.excludeLoggers,
		filters.excludeRoles,
		initiators( filters.excludeInitiator ),
		filters.excludeSearch,
		filters.excludeContext,
	] );
}

/**
 * Text before the values of a filter, as in "User is not: Anna".
 *
 * @param {string} filterId Name of the filter, e.g. "excludeUsers".
 * @return {string} Text.
 */
export function getFilterLabel( filterId ) {
	switch ( filterId ) {
		case 'metadata':
			/* translators: a filter. The text it looks for follows after a colon. */
			return __( 'Event metadata contains', 'simple-history' );
		case 'excludeUsers':
			/* translators: a filter that hides events. What it hides follows after a colon, e.g. "User is not: Anna, Ben". */
			return __( 'User is not', 'simple-history' );
		case 'excludeRoles':
			/* translators: a filter that hides events. What it hides follows after a colon, e.g. "Role is not: Editor". */
			return __( 'Role is not', 'simple-history' );
		case 'excludeMessages':
			/* translators: a filter that hides events. What it hides follows after a colon. */
			return __( 'Message type is not', 'simple-history' );
		case 'excludeLevels':
			/* translators: a filter that hides events. What it hides follows after a colon, e.g. "Log level is not: Debug". */
			return __( 'Log level is not', 'simple-history' );
		case 'excludeInitiator':
			/* translators: a filter that hides events. What it hides follows after a colon, e.g. "Initiator is not: WP-CLI". */
			return __( 'Initiator is not', 'simple-history' );
		case 'excludeContext':
			/* translators: a filter that hides events. What it hides follows after a colon. */
			return __( 'Context is not', 'simple-history' );
		default:
			return getFilterKind( filterId ).getName();
	}
}

/**
 * The filters in use as chips, one per filter.
 *
 * Search text is not here: it has its own field, always visible above the row.
 *
 * @param {Object}      filters          Filters in use.
 * @param {Object|null} searchOptions    Response from /search-options, for labels.
 * @param {number|null} currentUserId    Current user, called "me".
 * @param {Array}       dateOptionGroups Groups of dates to choose from, for labels.
 * @return {Array<{id: string, isExcluded: boolean, label: string, values: string[], fullValues: string[], without: Object}>}
 *   `id` is the name of the filter. `fullValues` has the emails of users too. `without` holds the filters to change to
 *   remove the chip.
 */
export function getFilterChips(
	filters,
	searchOptions,
	currentUserId,
	dateOptionGroups
) {
	const chips = [];

	const add = ( key, items, getValue, getFullValue = getValue ) => {
		if ( items.length > 0 ) {
			chips.push( {
				id: key,
				isExcluded: key.startsWith( 'exclude' ),
				label: getFilterLabel( key ),
				values: items.map( getValue ),
				fullValues: items.map( getFullValue ),
				without: { [ key ]: Array.isArray( filters[ key ] ) ? [] : '' },
			} );
		}
	};

	const addText = ( key ) =>
		add( key, [ filters[ key ].trim() ].filter( Boolean ), String );

	// Links can hold the slug or the translated label.
	const levelLabel = ( level ) =>
		LOGLEVELS_OPTIONS.find(
			( option ) => option.value === level.toLowerCase()
		)?.label ?? level;
	const roleLabel = ( role ) =>
		searchOptions?.user_roles?.find( ( option ) => option.value === role )
			?.label ?? role;
	const loggerLabel = ( slug ) =>
		searchOptions?.loggers?.find( ( logger ) => logger.slug === slug )
			?.name ?? slug;
	// Single types have a " - " prefix in the dropdown, to look indented.
	const typeLabel = ( messageType ) =>
		messageType.value.replace( /^\s*-\s/, '' ).trim();
	const valueLabel = ( item ) => item.value;
	const contextLines = ( text ) =>
		Object.entries( parseContextFilters( text ) ).map(
			( [ key, value ] ) => `${ key }:${ value }`
		);
	const userFullLabel = ( user ) => getUserLabel( user, searchOptions );
	// "Anna Berg (anna@example.com)" without the email.
	const userLabel = ( user ) =>
		currentUserId && String( user.id ) === String( currentUserId )
			? /* translators: the current user, as in "User is not: me". */
			  _x( 'me', 'filter value', 'simple-history' )
			: userFullLabel( user ).replace( /^(.*\S)\s+\(\S+@\S+\)$/, '$1' );

	if ( isFilterSet( 'date', filters.date ) ) {
		const dateText = getDateText( filters, dateOptionGroups );

		chips.push( {
			id: 'date',
			isExcluded: false,
			label: getFilterLabel( 'date' ),
			values: [ dateText ],
			fullValues: [ dateText ],
			without: { date: '' },
		} );
	}

	add( 'users', filters.users, userLabel, userFullLabel );
	add( 'roles', filters.roles, roleLabel );
	add( 'messages', filters.messages, typeLabel );
	add( 'levels', filters.levels, levelLabel );
	add( 'initiator', filters.initiator, valueLabel );
	addText( 'ip' );
	addText( 'metadata' );
	add( 'context', contextLines( filters.context ), String );
	add( 'excludeUsers', filters.excludeUsers, userLabel, userFullLabel );
	add( 'excludeRoles', filters.excludeRoles, roleLabel );
	add( 'excludeMessages', filters.excludeMessages, typeLabel );
	add( 'excludeLevels', filters.excludeLevels, levelLabel );
	add( 'excludeLoggers', filters.excludeLoggers, loggerLabel );
	add( 'excludeInitiator', filters.excludeInitiator, valueLabel );
	addText( 'excludeSearch' );
	add( 'excludeContext', contextLines( filters.excludeContext ), String );

	if ( filters.aiOnly ) {
		chips.push( {
			id: 'aiOnly',
			isExcluded: false,
			label: '',
			values: [ __( 'Only events by AI agents', 'simple-history' ) ],
			fullValues: [],
			without: { aiOnly: false },
		} );
	}

	return sortFilterChips( chips );
}

/**
 * Chips in the order they are shown.
 *
 * "is" and "is not" of a filter are next to each other, so a chip that goes
 * from one to the other stays in its place.
 *
 * @param {Array} chips Chips from getFilterChips().
 * @return {Array} The same chips.
 */
export function sortFilterChips( chips ) {
	const getPlace = ( { id } ) =>
		getFilterOrder( id ) * 2 + ( id.startsWith( 'exclude' ) ? 1 : 0 );

	return [ ...chips ].sort( ( a, b ) => getPlace( a ) - getPlace( b ) );
}

/**
 * Values of a filter as one text.
 *
 * @param {string[]} values Values.
 * @return {string} Text.
 */
export function joinValues( values ) {
	if ( values.length === 0 ) {
		return '';
	}

	return values.reduce( ( text, value ) =>
		sprintf(
			/* translators: puts a comma between the values of a filter, as in "User: Anna, Ben". 1: the values so far. 2: the next value. */
			_x( '%1$s, %2$s', 'filter values', 'simple-history' ),
			text,
			value
		)
	);
}

/**
 * A filter as text: "User: Anna, Ben", or only the values when it needs no label.
 *
 * @param {Object}   chip        Chip from getFilterChips().
 * @param {string}   chip.label  Name of the filter, may be empty.
 * @param {string[]} chip.values What it is set to.
 * @return {string} Text.
 */
export function getChipText( { label, values } ) {
	const value = joinValues( values );

	return label
		? sprintf(
				/* translators: 1: name of a filter, e.g. "User". 2: what it is set to. */
				__( '%1$s: %2$s', 'simple-history' ),
				label,
				value
		  )
		: value;
}

/**
 * Name of a month, such as "December 2026".
 *
 * @param {string} value Date option for a month, e.g. "month:2026-12".
 * @return {string|undefined} Name, undefined when it is not a month.
 */
export function getMonthLabel( value ) {
	const month = /^month:(\d{4}-\d{2})$/.exec( value )?.[ 1 ];

	// The middle of the month and in UTC, so that no time zone moves it to
	// the month before.
	return month && dateI18n( 'F Y', `${ month }-15T12:00:00Z`, true );
}

/**
 * The chosen dates as text, in the words of the date filter.
 *
 * @param {Object} filters          Filters in use.
 * @param {Array}  dateOptionGroups Groups of dates to choose from.
 * @return {string} Text.
 */
export function getDateText( filters, dateOptionGroups ) {
	if ( filters.date !== 'customRange' ) {
		// The standard choices are known before the ones from the server.
		const label = [ ...dateOptionGroups, ...DEFAULT_DATE_OPTION_GROUPS ]
			.flatMap( ( group ) => group.options )
			.find(
				( option ) => option.value && option.value === filters.date
			)?.label;

		return label ?? getMonthLabel( filters.date ) ?? filters.date;
	}

	// Read and shown in UTC, so the day stays the same in every time zone.
	const from = toDay( filters.from );
	const to = toDay( filters.to );
	const thisYear = String( new Date().getFullYear() );
	const isThisYear = [ from, to ].every( ( day ) =>
		day.startsWith( thisYear )
	);
	const format = ( day ) =>
		dateI18n( isThisYear ? 'M j' : 'M j, Y', `${ day }T12:00:00Z`, true );

	return from === to
		? format( from )
		: sprintf(
				/* translators: 1: first date, 2: last date. */
				__( '%1$s to %2$s', 'simple-history' ),
				format( from ),
				format( to )
		  );
}

/**
 * The chosen dates with their label: "Date: Last 30 days (not changed)".
 *
 * @param {Object}  filters          Filters in use.
 * @param {Array}   dateOptionGroups Groups of dates to choose from.
 * @param {boolean} isDateKept       Whether a question left the dates as they were.
 * @return {string} Text, empty when there is no date to name.
 */
export function getDateSummary( filters, dateOptionGroups, isDateKept ) {
	const dateText = getDateText( filters, dateOptionGroups );

	if ( ! dateText ) {
		return '';
	}

	return getChipText( {
		label: __( 'Date', 'simple-history' ),
		values: [
			isDateKept
				? sprintf(
						/* translators: %s: dates, e.g. "Last 30 days". */
						__( '%s (not changed)', 'simple-history' ),
						dateText
				  )
				: dateText,
		],
	} );
}

/**
 * What the log is filtered by, as text for screen readers.
 *
 * On screen the same is said by the row of chips and the search fields.
 *
 * @param {Object}  filters          Filters in use.
 * @param {Array}   chips            Chips from getFilterChips().
 * @param {Array}   dateOptionGroups Groups of dates to choose from.
 * @param {boolean} isDateKept       Whether the dates were left as they were.
 * @return {string} Text.
 */
export function getFiltersSummary(
	filters,
	chips,
	dateOptionGroups,
	isDateKept
) {
	// The dates come last, with a word on whether they were changed.
	const parts = [
		...chips
			.filter( ( chip ) => ! chip.isExcluded && chip.id !== 'date' )
			.map( getChipText ),
		filters.q.trim() &&
			getChipText( {
				label: __( 'Search text', 'simple-history' ),
				values: [ filters.q.trim() ],
			} ),
		...chips.filter( ( chip ) => chip.isExcluded ).map( getChipText ),
		getDateSummary( filters, dateOptionGroups, isDateKept ),
	];

	return parts
		.filter( Boolean )
		.map( ( part ) => `${ part }.` )
		.join( ' ' );
}
