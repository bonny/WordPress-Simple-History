import { Button, Tooltip } from '@wordpress/components';
import { __, _x } from '@wordpress/i18n';
import { getLoggerMessageType, getUserInitiator } from '../filter-options';

/**
 * The ready-made filters that this user can use.
 *
 * @param {Object} searchOptions Response from /search-options.
 * @return {Array<{id: string, label: string, description: string, filters: Object}>} `filters` holds the filters to change, by the names in EventsGui.
 */
function getQuickFilters( searchOptions ) {
	const quickFilters = [];

	const addMessageTypes = ( id, label, description, loggers ) => {
		// Only loggers this user can read are in the response.
		const messages = loggers
			.map( ( slug ) => getLoggerMessageType( searchOptions, slug ) )
			.filter( Boolean );

		if ( messages.length > 0 ) {
			quickFilters.push( {
				id,
				label,
				description,
				filters: { messages },
			} );
		}
	};

	const userInitiator = getUserInitiator( searchOptions );

	if (
		searchOptions.has_other_users &&
		searchOptions.current_user_id &&
		userInitiator
	) {
		quickFilters.push( {
			id: 'others',
			label: _x(
				'Events by others',
				'button that shows events by other users',
				'simple-history'
			),
			description: __(
				'What other users did, not failed logins or automatic events',
				'simple-history'
			),
			filters: {
				excludeUsers: [
					{
						id: String( searchOptions.current_user_id ),
						value: searchOptions.current_user_name,
					},
				],
				// Without this, failed logins and what WordPress does by
				// itself are shown too, as they are not by the current user.
				initiator: [ userInitiator ],
			},
		} );
	}

	addMessageTypes(
		'posts',
		__( 'Posts and pages', 'simple-history' ),
		__( 'Content that was created, changed or deleted', 'simple-history' ),
		[ 'SimplePostLogger' ]
	);

	addMessageTypes(
		'plugins',
		__( 'Plugins and updates', 'simple-history' ),
		__(
			'Changes to plugins, themes and widgets, and WordPress updates',
			'simple-history'
		),
		[ 'SimplePluginLogger', 'SimpleThemeLogger', 'SimpleCoreUpdatesLogger' ]
	);

	return quickFilters;
}

/**
 * Buttons with ready-made filters, for a log that is not filtered yet.
 *
 * A click sets ordinary filters, that are shown, changed and removed like any
 * others.
 *
 * @param {Object}   props
 * @param {Object}   props.searchOptions Response from /search-options.
 * @param {Function} props.onPick        Called with the filters to change and the click.
 */
export function QuickFilters( { searchOptions, onPick } ) {
	const quickFilters = getQuickFilters( searchOptions );

	if ( quickFilters.length === 0 ) {
		return null;
	}

	return (
		<div
			className="SimpleHistory-quickFilters"
			role="group"
			/* translators: name of a group of buttons, each with ready-made filters for the log. */
			aria-label={ __( 'Quick filters', 'simple-history' ) }
		>
			{ quickFilters.map( ( { id, label, description, filters } ) => (
				<Tooltip
					key={ id }
					text={ description }
					delay={ 400 }
					placement="bottom"
				>
					<Button
						className="SimpleHistory-quickFilters__button"
						onClick={ ( event ) => onPick( filters, event ) }
					>
						{ label }
					</Button>
				</Tooltip>
			) ) }
		</div>
	);
}
