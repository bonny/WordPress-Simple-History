import { DropdownMenu, MenuGroup, MenuItem } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { check, plus } from '@wordpress/icons';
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
 * @param {Function}    props.onSwitch      Called with the name of a filter that is only on or off, the filters to change
 *                                          and whether it is on.
 */
export function AddFilterMenu( {
	filters,
	searchOptions,
	onPress,
	onPick,
	onSwitch,
} ) {
	const currentUserId = searchOptions?.current_user_id;
	const isCurrentUser = ( user ) =>
		String( user.id ) === String( currentUserId );
	const hidesOwnEvents = filters.excludeUsers.some( isCurrentUser );

	// The side of the filter that is in use, if any.
	const getUsed = ( { include, exclude } ) =>
		[ include, exclude ].find( ( id ) => id && filters[ id ].length > 0 );

	const renderSwitch = ( { id, label, info, isOn, onClick } ) => (
		<MenuItem
			key={ id }
			role="menuitemcheckbox"
			isSelected={ isOn }
			icon={ isOn ? check : null }
			info={ info }
			onClick={ onClick }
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
			popoverProps={ {
				placement: 'bottom-start',
				offset: 4,
				flip: false,
				className: 'SimpleHistory-filterPopover',
			} }
			menuProps={ {
				className: 'SimpleHistory-addFilter__menu',
				/* translators: name of the menu that "Add filter" opens. */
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

									return (
										<MenuItem
											key={ id }
											suffix={
												used && (
													<span className="SimpleHistory-addFilter__used">
														{
															/* translators: next to a filter in a menu, when the log is already filtered by it. */
															__(
																'In use',
																'simple-history'
															)
														}
													</span>
												)
											}
											onClick={ () => {
												onClose();
												onPick( used ?? id );
											} }
										>
											{ getFilterKind( id ).getName() }
										</MenuItem>
									);
								} ) }
						</MenuGroup>
					) ) }
					<MenuGroup>
						{ currentUserId > 0 &&
							renderSwitch( {
								id: 'excludeUsers',
								label: __(
									'Hide my own events',
									'simple-history'
								),
								isOn: hidesOwnEvents,
								onClick: () => {
									onClose();
									onSwitch(
										'excludeUsers',
										{
											excludeUsers: hidesOwnEvents
												? filters.excludeUsers.filter(
														( user ) =>
															! isCurrentUser(
																user
															)
												  )
												: [
														...filters.excludeUsers,
														{
															id: String(
																currentUserId
															),
															value: searchOptions.current_user_name,
														},
												  ],
										},
										! hidesOwnEvents
									);
								},
							} ) }
						{ renderSwitch( {
							id: 'aiOnly',
							label: __(
								'AI-initiated events only',
								'simple-history'
							),
							info: __(
								'Events where an AI tool or agent acted on behalf of a user.',
								'simple-history'
							),
							isOn: filters.aiOnly,
							onClick: () => {
								onClose();
								onSwitch(
									'aiOnly',
									{ aiOnly: ! filters.aiOnly },
									! filters.aiOnly
								);
							},
						} ) }
					</MenuGroup>
				</>
			) }
		</DropdownMenu>
	);
}
