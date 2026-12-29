import { DropdownMenu, MenuGroup, MenuItem } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { plus } from '@wordpress/icons';
import { getFilterKind } from '../filter-options';

// The most used filters first. Names of either side of a filter.
const FILTER_GROUPS = [
	[ 'users', 'roles', 'messages', 'levels', 'initiator' ],
	[ 'ip', 'metadata', 'excludeSearch', 'excludeLoggers', 'context' ],
];

/**
 * "Add filter": a menu with everything the log can be filtered by.
 *
 * @param {Object}      props
 * @param {Object}      props.filters       Filters in use.
 * @param {Object|null} props.searchOptions Response from /search-options.
 * @param {Function}    props.onPress       Called when the button is clicked.
 * @param {Function}    props.onPick        Called with the name of the filter to edit.
 * @param {Function}    props.onAdd         Called with the filters to change, for a filter with nothing to choose.
 */
export function AddFilterMenu( {
	filters,
	searchOptions,
	onPress,
	onPick,
	onAdd,
} ) {
	const currentUserId = searchOptions?.current_user_id;
	const hidesOwnEvents = filters.excludeUsers.some(
		( user ) => String( user.id ) === String( currentUserId )
	);

	// The side of the filter that is in use, if any.
	const getUsed = ( { include, exclude } ) =>
		[ include, exclude ].find( ( id ) => id && filters[ id ].length > 0 );

	const renderItem = ( key, label, isUsed, itemProps ) => (
		<MenuItem
			key={ key }
			suffix={
				isUsed && (
					<span className="SimpleHistory-addFilter__used">
						{ __( 'In use', 'simple-history' ) }
					</span>
				)
			}
			{ ...itemProps }
		>
			{ label }
		</MenuItem>
	);

	return (
		<DropdownMenu
			icon={ plus }
			text={ __( 'Add filter', 'simple-history' ) }
			label={ __( 'Add filter', 'simple-history' ) }
			className="SimpleHistory-addFilter"
			popoverProps={ { placement: 'bottom-start', offset: 4 } }
			menuProps={ {
				className: 'SimpleHistory-addFilter__menu',
				'aria-label': __( 'Choose a filter', 'simple-history' ),
			} }
			toggleProps={ {
				className: 'SimpleHistory-addFilter__toggle',
				showTooltip: false,
				iconSize: 18,
				onClick: onPress,
			} }
		>
			{ ( { onClose } ) => (
				<>
					{ FILTER_GROUPS.map( ( group ) => (
						<MenuGroup key={ group[ 0 ] }>
							{ group
								.filter(
									( id ) =>
										id !== 'ip' ||
										searchOptions?.current_user_can_view_ip_addresses
								)
								.map( ( id ) => {
									const used = getUsed( getFilterKind( id ) );

									return renderItem(
										id,
										getFilterKind( id ).getName(),
										Boolean( used ),
										{
											onClick: () => {
												onClose();
												onPick( used ?? id );
											},
										}
									);
								} ) }
						</MenuGroup>
					) ) }
					<MenuGroup>
						{ currentUserId > 0 &&
							renderItem(
								'own',
								__( 'Hide my own events', 'simple-history' ),
								hidesOwnEvents,
								{
									onClick: () => {
										onClose();

										if ( hidesOwnEvents ) {
											onPick( 'excludeUsers' );
											return;
										}

										onAdd( {
											excludeUsers: [
												...filters.excludeUsers,
												{
													id: String( currentUserId ),
													value: searchOptions.current_user_name,
												},
											],
										} );
									},
								}
							) }
						{ renderItem(
							'aiOnly',
							__( 'AI-initiated events only', 'simple-history' ),
							filters.aiOnly,
							{
								// There is nothing to change in it.
								disabled: filters.aiOnly,
								onClick: () => {
									onClose();
									onAdd( { aiOnly: true } );
								},
							}
						) }
					</MenuGroup>
				</>
			) }
		</DropdownMenu>
	);
}
