import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';
import { LOGLEVELS_OPTIONS, SUBITEM_PREFIX } from './constants';
import { parseContextFilters } from './functions';

/**
 * What the filters of the event log can be set to.
 */

// What most people look for, first in the lists. The rest are in alphabetical order.
const FIRST_LOGGERS = [
	'SimplePostLogger',
	'SimpleUserLogger',
	'SimplePluginLogger',
	'SimpleThemeLogger',
	'SimpleMediaLogger',
	'SimpleCommentsLogger',
	'SimpleCoreUpdatesLogger',
];

/**
 * Name of a logger, the same as its group of message types has.
 *
 * @param {Object} logger Logger from /search-options.
 * @return {string} Name, such as "Posts & Pages".
 */
export function getLoggerLabel( logger ) {
	return logger.search_data?.search?.label || logger.name;
}

/**
 * Loggers in the order they are listed.
 *
 * @param {Object|null} searchOptions Response from /search-options.
 * @return {Array} Loggers.
 */
function getSortedLoggers( searchOptions ) {
	const getPlace = ( { slug } ) => {
		const index = FIRST_LOGGERS.indexOf( slug );

		return index === -1 ? FIRST_LOGGERS.length : index;
	};

	return [ ...( searchOptions?.loggers || [] ) ].sort(
		( a, b ) =>
			getPlace( a ) - getPlace( b ) ||
			getLoggerLabel( a ).localeCompare( getLoggerLabel( b ) )
	);
}

/**
 * Message types, one group per logger. Types in a group start with SUBITEM_PREFIX.
 *
 * @param {Object|null} searchOptions Response from /search-options.
 * @return {Array<{value: string, search_options: string[]}>} Message types.
 */
export function getMessageTypeOptions( searchOptions ) {
	return getSortedLoggers( searchOptions ).flatMap( ( logger ) => {
		const searchData = logger.search_data || {};

		if ( ! searchData.search ) {
			return [];
		}

		const options = [
			// "WordPress och tilläggsuppdateringar"
			{
				value: searchData.search.label,
				search_options: searchData.search.options,
			},
		];

		// "Alla hittade uppdateringar"
		if ( searchData.search_all?.label ) {
			options.push( {
				value: SUBITEM_PREFIX + searchData.search_all.label,
				search_options: searchData.search_all.options,
			} );
		}

		// Each single message.
		( searchData.search_options || [] ).forEach( ( option ) => {
			options.push( {
				value: SUBITEM_PREFIX + option.label,
				search_options: option.options,
			} );
		} );

		return options;
	} );
}

/**
 * Initiators, such as "WP-CLI".
 *
 * @param {Object|null} searchOptions Response from /search-options.
 * @return {Array<{value: string, initiator_key: string, search_options: string[]}>} Initiators.
 */
export function getInitiatorOptions( searchOptions ) {
	return ( searchOptions?.initiators || [] )
		.filter( Boolean )
		.map( ( initiator ) => ( {
			value: initiator.label,
			initiator_key: initiator.value,
			search_options: [ initiator.label ],
		} ) );
}

/**
 * The message type for everything that a logger logs.
 *
 * @param {Object|null} searchOptions Response from /search-options.
 * @param {string}      slug          Slug of the logger, e.g. "SimplePostLogger".
 * @return {{value: string, search_options: string[]}|null} Message type, null when the user can't read the logger.
 */
export function getLoggerMessageType( searchOptions, slug ) {
	const searchData = searchOptions?.loggers?.find(
		( logger ) => logger.slug === slug
	)?.search_data;

	if ( ! searchData?.search ) {
		return null;
	}

	// The name of the group, "Plugins", and not "All plugin activity": several
	// of these fit on one line in a chip.
	return {
		value: searchData.search.label,
		search_options: searchData.search.options,
	};
}

/**
 * The initiator for events by logged in users.
 *
 * @param {Object|null} searchOptions Response from /search-options.
 * @return {Object|undefined} Initiator, see getInitiatorOptions().
 */
export function getUserInitiator( searchOptions ) {
	return getInitiatorOptions( searchOptions ).find(
		( { initiator_key: key } ) => key === 'wp_user'
	);
}

// Users from the REST API, with the avatar apart from what the filter holds,
// as that ends up in the address of the page.
const toUserResults = ( users ) =>
	users.map( ( user ) => ( {
		user: {
			id: user.id,
			value: user.display_name + ' (' + user.user_email + ')',
		},
		avatarUrl: user.avatar_url,
	} ) );

/**
 * The current user and the most active users.
 *
 * @return {Promise<Array<{user: {id: string, value: string}, avatarUrl: string}>>} Users.
 */
export async function getSuggestedUsers() {
	return toUserResults(
		await apiFetch( { path: '/simple-history/v1/suggested-users' } )
	);
}

/**
 * Find users by name or email.
 *
 * @param {string} searchText At least two characters.
 * @return {Promise<Array<{user: {id: string, value: string}, avatarUrl: string}>>} Users.
 */
export async function searchUsers( searchText ) {
	const users = await apiFetch( {
		path: addQueryArgs( '/simple-history/v1/search-user', {
			q: searchText,
		} ),
	} );

	return toUserResults( users );
}

/**
 * A user's name, with email when it is known, in a list of users.
 *
 * @param {{id: string, value: string}} user          User.
 * @param {Object|null}                 searchOptions Response from /search-options.
 * @return {string} Name.
 */
export function getUserLabel( user, searchOptions ) {
	if (
		searchOptions?.current_user_name &&
		String( user.id ) === String( searchOptions.current_user_id )
	) {
		return sprintf(
			/* translators: %s: name of the current user, in a list of users. */
			__( '%s (you)', 'simple-history' ),
			searchOptions.current_user_name
		);
	}

	// Older links have "Me" as the name of whoever made them.
	return user.value === 'Me'
		? sprintf(
				/* translators: %s: user id. */
				__( 'User #%s', 'simple-history' ),
				user.id
		  )
		: user.value;
}

// Links can hold the slug or the translated label.
const getLevelKey = ( level ) =>
	LOGLEVELS_OPTIONS.find(
		( option ) =>
			option.label === level || option.value === level.toLowerCase()
	)?.value ?? level;

/**
 * What is wrong with a context filter, if anything.
 *
 * @param {string} text Text with one "key:value" per line.
 * @return {string} Error, or an empty string.
 */
function getContextError( text ) {
	const lines = text.split( '\n' ).filter( ( line ) => line.trim() );
	const count = ( list ) => Object.keys( list ).length;

	if (
		lines.some( ( line ) => count( parseContextFilters( line ) ) === 0 )
	) {
		return __(
			'Write each line as key:value, for example _user_id:1.',
			'simple-history'
		);
	}

	return count( parseContextFilters( text ) ) < lines.length
		? /* translators: "key" is the text before the colon in "key:value". */
		  __( 'Use each key only once.', 'simple-history' )
		: '';
}

/**
 * What is wrong with an IP address, if anything.
 *
 * As Helpers::is_valid_ip_address_filter(), but without mixes of digits and
 * "x", which never match an address in the log.
 *
 * @param {string} text IP address.
 * @return {string} Error, or an empty string.
 */
function getIPAddressError( text ) {
	return ! text ||
		/^\d{1,3}\.\d{1,3}\.(\d{1,3}|x)\.(\d{1,3}|x)$/.test( text ) ||
		/^(?=.*:)[0-9a-f:]+$/i.test( text )
		? ''
		: __( 'This is not a complete IP address.', 'simple-history' );
}

// Filters of the same kind share an editor. `include` and `exclude` are the
// two filters that "is" and "is not" stand for. `getName` is what the filter
// is called everywhere, except in "Add filter" and the title of its window when
// it has a `getMenuName`.
const FILTER_KINDS = [
	{
		include: 'date',
		getName: () => __( 'Date', 'simple-history' ),
		isDate: true,
		// Filters that are changed together with this one.
		fields: [ 'date', 'from', 'to' ],
	},
	{
		include: 'users',
		getName: () => __( 'User', 'simple-history' ),
		exclude: 'excludeUsers',
		getKey: ( user ) => String( user.id ),
	},
	{
		include: 'roles',
		getName: () => __( 'Role', 'simple-history' ),
		exclude: 'excludeRoles',
		getKey: String,
		getOptions: ( searchOptions ) =>
			( searchOptions?.user_roles || [] ).map( ( role ) => ( {
				key: role.value,
				label: role.label,
				item: role.value,
			} ) ),
	},
	{
		include: 'messages',
		getName: () => __( 'Message type', 'simple-history' ),
		getSearchLabel: () => __( 'Search message types', 'simple-history' ),
		getNothingFoundText: () =>
			__( 'No message types found.', 'simple-history' ),
		exclude: 'excludeMessages',
		getKey: ( messageType ) => messageType.search_options.join( ',' ),
		getOptions: ( searchOptions ) => {
			let groupKey;

			return getMessageTypeOptions( searchOptions ).map( ( item ) => {
				const key = item.search_options.join( ',' );
				const isGroup = ! item.value.startsWith( SUBITEM_PREFIX );

				if ( isGroup ) {
					groupKey = key;
				}

				return {
					key,
					label: item.value.replace( SUBITEM_PREFIX, '' ),
					isGroup,
					// The group that this one is a part of.
					groupKey: isGroup ? undefined : groupKey,
					item,
				};
			} );
		},
	},
	{
		include: 'levels',
		getName: () => __( 'Log level', 'simple-history' ),
		exclude: 'excludeLevels',
		getKey: getLevelKey,
		getOptions: () =>
			// The most serious first.
			[ ...LOGLEVELS_OPTIONS ].reverse().map( ( { value, label } ) => ( {
				key: value,
				label,
				tag: value,
				// Links to these filters hold labels, links that hide levels slugs.
				item: label,
				excludedItem: value,
			} ) ),
	},
	{
		include: 'initiator',
		getName: () =>
			/* translators: a filter for who or what did something. The choices follow after a colon, e.g. "Done by: Logged-in user". */
			__( 'Done by', 'simple-history' ),
		exclude: 'excludeInitiator',
		getKey: ( initiator ) => initiator.initiator_key || initiator.value,
		getOptions: ( searchOptions ) =>
			getInitiatorOptions( searchOptions ).map( ( item ) => ( {
				key: item.initiator_key,
				label: item.value,
				item,
			} ) ),
	},
	{
		exclude: 'excludeLoggers',
		getName: () =>
			/* translators: a filter that hides events. What it hides follows after a colon. */
			__( 'Logger is not', 'simple-history' ),
		getSearchLabel: () => __( 'Search loggers', 'simple-history' ),
		getNothingFoundText: () => __( 'No loggers found.', 'simple-history' ),
		getKey: String,
		getOptions: ( searchOptions ) =>
			getSortedLoggers( searchOptions ).map( ( logger ) => ( {
				key: logger.slug,
				label: getLoggerLabel( logger ),
				item: logger.slug,
			} ) ),
	},
	{
		include: 'context',
		exclude: 'excludeContext',
		getName: () => __( 'Context', 'simple-history' ),
		isMultiline: true,
		getError: getContextError,
		getCombinedError: () =>
			__(
				'The other Context filter already uses this key. Change or remove that one first.',
				'simple-history'
			),
	},
	{
		include: 'ip',
		getName: () => __( 'IP address', 'simple-history' ),
		getError: getIPAddressError,
	},
	{
		include: 'metadata',
		getName: () => __( 'Event metadata', 'simple-history' ),
	},
	{
		exclude: 'excludeSearch',
		getName: () =>
			/* translators: a filter that hides events. The words follow after a colon, e.g. "Hide events with: backup". */
			__( 'Hide events with', 'simple-history' ),
		getMenuName: () =>
			/* translators: a choice in the "Add filter" menu, and the title of the window where the words are written. */
			__( 'Hide events with certain words', 'simple-history' ),
	},
];

/**
 * How a filter can be edited.
 *
 * @param {string} filterId Name of a filter, e.g. "excludeUsers".
 * @return {Object|undefined} Kind of filter, undefined when there is nothing to edit.
 */
export function getFilterKind( filterId ) {
	return FILTER_KINDS.find(
		( kind ) => kind.include === filterId || kind.exclude === filterId
	);
}

/**
 * Place of a filter among the others.
 *
 * @param {string} filterId Name of a filter, e.g. "excludeUsers".
 * @return {number} Place, last for a filter that can't be edited.
 */
export function getFilterOrder( filterId ) {
	const index = FILTER_KINDS.indexOf( getFilterKind( filterId ) );

	return index === -1 ? FILTER_KINDS.length : index;
}

/**
 * The options of a filter, without doubles.
 *
 * @param {Object}      kind          From getFilterKind().
 * @param {Object|null} searchOptions Response from /search-options.
 * @return {Array<{key: string, label: string, item: *}>} Options.
 */
export function getFilterOptions( kind, searchOptions ) {
	const options = kind.getOptions?.( searchOptions ) || [];
	const byKey = new Map();

	options.forEach( ( option ) => {
		if ( ! byKey.has( option.key ) ) {
			byKey.set( option.key, option );
		}
	} );

	return [ ...byKey.values() ];
}

const hasMessage = ( options, message ) =>
	options.some( ( { item } ) => item.search_options?.includes( message ) );

/**
 * The choices that a group from an older link stands for.
 *
 * A link holds the messages that the group had when the link was made. When
 * messages have been added to the group since then, the link still means only
 * the older ones.
 *
 * @param {Array}  options Options from getFilterOptions().
 * @param {Object} item    Message type from the link.
 * @return {Array} Options, empty when they don't add up to the same messages.
 */
export function getChoicesOfOldGroup( options, item ) {
	const messages = item.search_options ?? [];
	const choices = options.filter(
		( option ) =>
			option.groupKey &&
			option.item.search_options.every( ( message ) =>
				messages.includes( message )
			)
	);
	const isSame =
		choices.length > 1 &&
		choices.every(
			( { groupKey } ) => groupKey === choices[ 0 ].groupKey
		) &&
		messages.every( ( message ) => hasMessage( choices, message ) );

	return isSame ? choices : [];
}

/**
 * Whether an option is chosen, by itself or with its group.
 *
 * @param {string[]} selectedKeys Keys of the chosen options.
 * @param {Object}   option       Option from getFilterOptions().
 * @return {boolean} Whether it is.
 */
export function isOptionChosen( selectedKeys, option ) {
	const { key, groupKey } = option;

	return (
		selectedKeys.includes( key ) ||
		( groupKey !== undefined && selectedKeys.includes( groupKey ) )
	);
}

/**
 * The chosen options after one of them is ticked or unticked.
 *
 * A group stands for all its choices, so it is never chosen together with
 * them: unticking one leaves the others, and ticking the last one gives the
 * group. Choices can overlap: "Failed user logins" has the messages of "Failed
 * login (unknown user)", so without the second the first must go too.
 *
 * @param {Array}  options  Options from getFilterOptions().
 * @param {Array}  selected Chosen options.
 * @param {Object} option   The option to change.
 * @return {Array} Chosen options.
 */
export function toggleOption( options, selected, option ) {
	const { key, groupKey } = option;
	const keys = selected.map( ( item ) => item.key );
	const isOther = ( item ) => item.key !== key;

	if ( ! isOptionChosen( keys, option ) ) {
		const next = [
			...selected.filter( ( item ) => item.groupKey !== key ),
			option,
		];
		const group =
			groupKey !== undefined &&
			options.find( ( item ) => item.key === groupKey );
		const isWholeGroup =
			group &&
			group.item.search_options.every( ( message ) =>
				hasMessage( next, message )
			);

		return isWholeGroup
			? [
					...next.filter( ( item ) => item.groupKey !== groupKey ),
					group,
			  ]
			: next;
	}

	if ( groupKey === undefined || ! keys.includes( groupKey ) ) {
		// A link can hold a group and some of its choices.
		return selected.filter(
			( item ) => isOther( item ) && item.groupKey !== key
		);
	}

	// The others in the group come last, so that whole groups are still seen
	// in a shortened chip.
	return [
		...selected.filter(
			( item ) => item.key !== groupKey && item.groupKey !== groupKey
		),
		...options.filter(
			( choice ) =>
				choice.groupKey === groupKey &&
				! choice.item.search_options.some( ( message ) =>
					hasMessage( [ option ], message )
				)
		),
	];
}
