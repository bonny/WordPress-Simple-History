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
 * The filters in use as chips, one per value.
 *
 * Date and search text are not here: they have their own fields, always
 * visible above the row.
 *
 * @param {Object}      filters       Filters in use.
 * @param {Object|null} searchOptions Response from /search-options, for labels.
 * @param {number|null} currentUserId Current user, whose own events get their own label.
 * @return {Array<{id: string, isExcluded: boolean, label: string, value: string, without: Object}>}
 *   `without` holds the filters to change to remove the chip.
 */
export function getFilterChips( filters, searchOptions, currentUserId ) {
	const chips = [];

	const add = ( key, label, isExcluded, items, getValue, join ) => {
		items.forEach( ( item, index ) => {
			const rest = items.filter( ( _, position ) => position !== index );

			chips.push( {
				id: `${ key }:${ index }`,
				isExcluded,
				label,
				value: getValue( item ),
				without: { [ key ]: join ? join( rest ) : rest },
			} );
		} );
	};

	const addText = ( key, label, isExcluded, text ) =>
		add(
			key,
			label,
			isExcluded,
			text.trim() ? [ text.trim() ] : [],
			String,
			() => ''
		);

	const joinLines = ( lines ) => lines.join( '\n' );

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

	const users = __( 'Users', 'simple-history' );
	const roles = __( 'Roles', 'simple-history' );
	const messageTypes = __( 'Message types', 'simple-history' );
	const levels = __( 'Log levels', 'simple-history' );
	const initiators = __( 'Initiators', 'simple-history' );
	const context = __( 'Context', 'simple-history' );

	add( 'users', users, false, filters.users, valueLabel );
	add( 'roles', roles, false, filters.roles, roleLabel );
	add( 'messages', messageTypes, false, filters.messages, typeLabel );
	add( 'levels', levels, false, filters.levels, levelLabel );
	add( 'initiator', initiators, false, filters.initiator, valueLabel );
	addText( 'ip', __( 'IP address', 'simple-history' ), false, filters.ip );
	addText(
		'metadata',
		__( 'Event metadata', 'simple-history' ),
		false,
		filters.metadata
	);
	add(
		'context',
		context,
		false,
		toLines( filters.context ),
		String,
		joinLines
	);

	if ( filters.aiOnly ) {
		chips.push( {
			id: 'aiOnly',
			isExcluded: false,
			label: '',
			value: __( 'AI-initiated events only', 'simple-history' ),
			without: { aiOnly: false },
		} );
	}

	add( 'excludeUsers', users, true, filters.excludeUsers, valueLabel );
	add( 'excludeRoles', roles, true, filters.excludeRoles, roleLabel );
	add(
		'excludeMessages',
		messageTypes,
		true,
		filters.excludeMessages,
		typeLabel
	);
	add( 'excludeLevels', levels, true, filters.excludeLevels, levelLabel );
	add(
		'excludeLoggers',
		__( 'Loggers', 'simple-history' ),
		true,
		filters.excludeLoggers,
		loggerLabel
	);
	add(
		'excludeInitiator',
		initiators,
		true,
		filters.excludeInitiator,
		valueLabel
	);
	addText(
		'excludeSearch',
		__( 'Search text', 'simple-history' ),
		true,
		filters.excludeSearch
	);
	add(
		'excludeContext',
		context,
		true,
		toLines( filters.excludeContext ),
		String,
		joinLines
	);

	// "Hide my own events" is stored as a hidden user called "Me".
	filters.excludeUsers.forEach( ( user, index ) => {
		if ( currentUserId && String( user.id ) === String( currentUserId ) ) {
			const chip = chips.find(
				( { id } ) => id === `excludeUsers:${ index }`
			);

			chip.label = '';
			chip.value = __( 'My own events', 'simple-history' );
		}
	} );

	return chips;
}

/**
 * A chip as text: "Users: Anna", or only the value when it needs no label.
 *
 * @param {Object} chip       Chip from getFilterChips().
 * @param {string} chip.label Name of the filter, may be empty.
 * @param {string} chip.value What it is set to.
 * @return {string} Text.
 */
export function getChipText( { label, value } ) {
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
		value: isDateKept
			? sprintf(
					/* translators: %s: dates, e.g. "Last 30 days". */
					__( '%s (not changed)', 'simple-history' ),
					dateText
			  )
			: dateText,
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
	const pair = ( label, value ) => getChipText( { label, value } );
	const byLabel = new Map();

	chips
		.filter( ( chip ) => ! chip.isExcluded )
		.forEach( ( chip ) => {
			byLabel.set( chip.label, [
				...( byLabel.get( chip.label ) || [] ),
				chip.value,
			] );
		} );

	const parts = [ ...byLabel ].map( ( [ label, values ] ) =>
		pair( label, values.join( ', ' ) )
	);

	if ( filters.q.trim() ) {
		parts.push(
			pair( __( 'Search text', 'simple-history' ), filters.q.trim() )
		);
	}

	const hidden = chips.filter( ( chip ) => chip.isExcluded );

	if ( hidden.length > 0 ) {
		parts.push(
			pair(
				__( 'Hiding', 'simple-history' ),
				hidden.map( ( chip ) => chip.value ).join( ', ' )
			)
		);
	}

	parts.push( getDateSummary( filters, dateOptionGroups, isDateKept ) );

	return parts
		.filter( Boolean )
		.map( ( part ) => `${ part }.` )
		.join( ' ' );
}
