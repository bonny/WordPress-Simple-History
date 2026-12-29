import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { LOGLEVELS_OPTIONS, SUBITEM_PREFIX } from './constants';

/**
 * What the filters of the event log can be set to.
 */

/**
 * Message types, one group per logger. Types in a group start with SUBITEM_PREFIX.
 *
 * @param {Object|null} searchOptions Response from /search-options.
 * @return {Array<{value: string, search_options: string[]}>} Message types.
 */
export function getMessageTypeOptions( searchOptions ) {
	return ( searchOptions?.loggers || [] ).flatMap( ( logger ) => {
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
 * Find users by name or email.
 *
 * @param {string} searchText At least two characters.
 * @return {Promise<Array<{id: string, value: string}>>} Users.
 */
export async function searchUsers( searchText ) {
	const users = await apiFetch( {
		path: addQueryArgs( '/simple-history/v1/search-user', {
			q: searchText,
		} ),
	} );

	return users.map( ( user ) => ( {
		id: user.id,
		value: user.display_name + ' (' + user.user_email + ')',
	} ) );
}

// Links can hold the slug or the translated label.
const getLevelKey = ( level ) =>
	LOGLEVELS_OPTIONS.find(
		( option ) =>
			option.label === level || option.value === level.toLowerCase()
	)?.value ?? level;

// Filters of the same kind share an editor. `include` and `exclude` are the
// two filters that "is" and "is not" stand for.
const FILTER_KINDS = [
	{
		include: 'users',
		exclude: 'excludeUsers',
		getKey: ( user ) => String( user.id ),
	},
	{
		include: 'roles',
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
		exclude: 'excludeMessages',
		getKey: ( messageType ) => messageType.search_options.join( ',' ),
		getOptions: ( searchOptions ) =>
			getMessageTypeOptions( searchOptions ).map( ( item ) => ( {
				key: item.search_options.join( ',' ),
				label: item.value.replace( SUBITEM_PREFIX, '' ),
				isGroup: ! item.value.startsWith( SUBITEM_PREFIX ),
				item,
			} ) ),
	},
	{
		include: 'levels',
		exclude: 'excludeLevels',
		getKey: getLevelKey,
		getOptions: () =>
			LOGLEVELS_OPTIONS.map( ( { value, label } ) => ( {
				key: value,
				label,
				// The filter panel reads labels, the API's exclusions slugs.
				item: label,
				excludedItem: value,
			} ) ),
	},
	{
		include: 'initiator',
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
		getKey: String,
		getOptions: ( searchOptions ) =>
			( searchOptions?.loggers || [] ).map( ( logger ) => ( {
				key: logger.slug,
				label: logger.name,
				item: logger.slug,
			} ) ),
	},
	{ include: 'context', exclude: 'excludeContext', isMultiline: true },
	{ include: 'ip' },
	{ include: 'metadata' },
	{ exclude: 'excludeSearch' },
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
