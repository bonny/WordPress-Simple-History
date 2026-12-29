import { dateI18n } from '@wordpress/date';
import { __, sprintf } from '@wordpress/i18n';
import { LOGLEVELS_OPTIONS } from './constants';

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
function toDay( value ) {
	return value instanceof Date
		? value.toISOString().slice( 0, 10 )
		: String( value || '' ).slice( 0, 10 );
}

/**
 * Split a context filter, one "key:value" per line.
 *
 * @param {string} context Context filter.
 * @return {string[]} Lines that hold something.
 */
function toLines( context ) {
	return context
		.split( '\n' )
		.map( ( line ) => line.trim() )
		.filter( Boolean );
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
		filters.date,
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
 * The filters in use as chips, one per filter.
 *
 * Date and search text are not here: they have their own fields, always
 * visible above the row.
 *
 * @param {Object}      filters       Filters in use.
 * @param {Object|null} searchOptions Response from /search-options, for labels.
 * @param {number|null} currentUserId Current user, called "me" when their events are hidden.
 * @return {Array<{id: string, isExcluded: boolean, label: string, values: string[], without: Object}>}
 *   `id` is the name of the filter. `without` holds the filters to change to
 *   remove the chip.
 */
export function getFilterChips( filters, searchOptions, currentUserId ) {
	const chips = [];

	const add = ( key, label, items, getValue ) => {
		if ( items.length > 0 ) {
			chips.push( {
				id: key,
				isExcluded: key.startsWith( 'exclude' ),
				label,
				values: items.map( getValue ),
				without: { [ key ]: Array.isArray( filters[ key ] ) ? [] : '' },
			} );
		}
	};

	const addText = ( key, label ) =>
		add( key, label, [ filters[ key ].trim() ].filter( Boolean ), String );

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
	// "Hide my own events" is stored as a hidden user.
	const hiddenUserLabel = ( user ) =>
		currentUserId && String( user.id ) === String( currentUserId )
			? /* translators: the current user, as in "User is not: me". */
			  __( 'me', 'simple-history' )
			: user.value;

	add( 'users', __( 'Users', 'simple-history' ), filters.users, valueLabel );
	add( 'roles', __( 'Roles', 'simple-history' ), filters.roles, roleLabel );
	add(
		'messages',
		__( 'Message types', 'simple-history' ),
		filters.messages,
		typeLabel
	);
	add(
		'levels',
		__( 'Log levels', 'simple-history' ),
		filters.levels,
		levelLabel
	);
	add(
		'initiator',
		__( 'Initiators', 'simple-history' ),
		filters.initiator,
		valueLabel
	);
	addText( 'ip', __( 'IP address', 'simple-history' ) );
	addText( 'metadata', __( 'Event metadata', 'simple-history' ) );
	add(
		'context',
		__( 'Context', 'simple-history' ),
		toLines( filters.context ),
		String
	);

	if ( filters.aiOnly ) {
		chips.push( {
			id: 'aiOnly',
			isExcluded: false,
			label: '',
			values: [ __( 'AI-initiated events only', 'simple-history' ) ],
			without: { aiOnly: false },
		} );
	}

	/* translators: a filter that hides events. What it hides follows after a colon, e.g. "User is not: Anna, Ben". */
	const userIsNot = __( 'User is not', 'simple-history' );
	/* translators: a filter that hides events. What it hides follows after a colon, e.g. "Role is not: Editor". */
	const roleIsNot = __( 'Role is not', 'simple-history' );
	/* translators: a filter that hides events. What it hides follows after a colon. */
	const messageTypeIsNot = __( 'Message type is not', 'simple-history' );
	/* translators: a filter that hides events. What it hides follows after a colon, e.g. "Log level is not: Debug". */
	const levelIsNot = __( 'Log level is not', 'simple-history' );
	/* translators: a filter that hides events. What it hides follows after a colon. */
	const loggerIsNot = __( 'Logger is not', 'simple-history' );
	/* translators: a filter that hides events. What it hides follows after a colon, e.g. "Initiator is not: WP-CLI". */
	const initiatorIsNot = __( 'Initiator is not', 'simple-history' );
	/* translators: a filter that hides events. The text it looks for follows after a colon. */
	const doesNotContain = __( 'Text does not contain', 'simple-history' );
	/* translators: a filter that hides events. What it hides follows after a colon. */
	const contextIsNot = __( 'Context is not', 'simple-history' );

	add( 'excludeUsers', userIsNot, filters.excludeUsers, hiddenUserLabel );
	add( 'excludeRoles', roleIsNot, filters.excludeRoles, roleLabel );
	add(
		'excludeMessages',
		messageTypeIsNot,
		filters.excludeMessages,
		typeLabel
	);
	add( 'excludeLevels', levelIsNot, filters.excludeLevels, levelLabel );
	add( 'excludeLoggers', loggerIsNot, filters.excludeLoggers, loggerLabel );
	add(
		'excludeInitiator',
		initiatorIsNot,
		filters.excludeInitiator,
		valueLabel
	);
	addText( 'excludeSearch', doesNotContain );
	add(
		'excludeContext',
		contextIsNot,
		toLines( filters.excludeContext ),
		String
	);

	return chips;
}

/**
 * A filter as text: "Users: Anna, Ben", or only the values when it needs no label.
 *
 * @param {Object}   chip        Chip from getFilterChips().
 * @param {string}   chip.label  Name of the filter, may be empty.
 * @param {string[]} chip.values What it is set to.
 * @return {string} Text.
 */
export function getChipText( { label, values } ) {
	const value = values.join( ', ' );

	return label
		? sprintf(
				/* translators: 1: name of a filter, e.g. "Users". 2: what it is set to. */
				__( '%1$s: %2$s', 'simple-history' ),
				label,
				value
		  )
		: value;
}

/**
 * The chosen dates as text, in the words of the date dropdown.
 *
 * @param {Object} filters          Filters in use.
 * @param {Array}  dateOptionGroups Groups of the date dropdown.
 * @return {string} Text.
 */
function getDateText( filters, dateOptionGroups ) {
	if ( filters.date !== 'customRange' ) {
		return (
			dateOptionGroups
				.flatMap( ( group ) => group.options )
				.find( ( option ) => option.value === filters.date )?.label ??
			filters.date
		);
	}

	// Read and shown in UTC, so the day stays the same in every time zone.
	const format = ( day ) => dateI18n( 'M j, Y', `${ day }T12:00:00Z`, true );
	const from = toDay( filters.from );
	const to = toDay( filters.to );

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
 * @param {Array}   dateOptionGroups Groups of the date dropdown.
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
 * @param {Array}   dateOptionGroups Groups of the date dropdown.
 * @param {boolean} isDateKept       Whether the dates were left as they were.
 * @return {string} Text.
 */
export function getFiltersSummary(
	filters,
	chips,
	dateOptionGroups,
	isDateKept
) {
	const parts = [
		...chips.filter( ( chip ) => ! chip.isExcluded ).map( getChipText ),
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
