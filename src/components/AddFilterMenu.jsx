import { DropdownMenu, MenuGroup, MenuItem } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { check, plus } from '@wordpress/icons';
import { isFilterSet } from '../active-filters';
import { getFilterKind } from '../filter-options';

// Names of either side of a filter, the most used first. Those that can only
// hide events are last, beside the choices that are only on or off.
// "excludeLoggers" is left out, as "Message type" has the same groups. It can
// still come from a link, and is then changed in the row of filters.
const WHO_FILTERS = [ 'users', 'roles', 'initiator', 'ip' ];
const WHAT_FILTERS = [
	'date',
	'messages',
	'levels',
	'metadata',
	'context',
	'excludeSearch',
];

/**
 * Left and right arrows move between the two columns. Up and down, through
 * all choices, are handled by DropdownMenu.
 * It stops the arrow keys there, so this listens before it (capture).
 *
 * @param {KeyboardEvent} event
 */
function handleColumnKeyDown( event ) {
	if ( event.key !== 'ArrowLeft' && event.key !== 'ArrowRight' ) {
		return;
	}

	const columns = [
		...event.currentTarget.querySelectorAll( '[role="group"]' ),
	].map( ( group ) => [ ...group.querySelectorAll( '[role^="menuitem"]' ) ] );
	const from = columns.findIndex( ( items ) =>
		items.includes( event.target )
	);
	const isRtl = event.target.ownerDocument.dir === 'rtl';
	const isNext = ( event.key === 'ArrowRight' ) !== isRtl;
	const target = columns[ from + ( isNext ? 1 : -1 ) ];

	if ( from === -1 || ! target?.length ) {
		return;
	}

	event.preventDefault();

	const row = columns[ from ].indexOf( event.target );
	target[ Math.min( row, target.length - 1 ) ].focus();
}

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
		[ include, exclude ].find(
			( id ) => id && isFilterSet( id, filters[ id ] )
		);

	const renderFilter = ( id, onClose ) => {
		const kind = getFilterKind( id );
		const used = getUsed( kind );

		return (
			<MenuItem
				key={ id }
				suffix={
					used && (
						<span className="SimpleHistory-addFilter__used">
							{
								/* translators: next to a filter in a menu, when the log is already filtered by it. */
								__( 'In use', 'simple-history' )
							}
						</span>
					)
				}
				onClick={ () => {
					onClose();
					onPick( used ?? id );
				} }
			>
				{ ( kind.getMenuName ?? kind.getName )() }
			</MenuItem>
		);
	};

	const renderSwitch = ( { id, label, isOn, onClick } ) => (
		<MenuItem
			key={ id }
			role="menuitemcheckbox"
			isSelected={ isOn }
			icon={ isOn ? check : null }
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
				shift: true,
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
				// The keys only move focus between the buttons inside.
				// eslint-disable-next-line jsx-a11y/no-static-element-interactions
				<div
					className="SimpleHistory-addFilter__columns"
					onKeyDownCapture={ handleColumnKeyDown }
				>
					<MenuGroup
						label={
							/* translators: heading in a menu, above filters for who did something, such as user and role. */
							__( 'Who', 'simple-history' )
						}
					>
						{ WHO_FILTERS.filter(
							( id ) =>
								id !== 'ip' ||
								searchOptions?.current_user_can_view_ip_addresses
						).map( ( id ) => renderFilter( id, onClose ) ) }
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
								'Only events by AI agents',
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
					<MenuGroup
						label={
							/* translators: heading in a menu, above filters for what was done and when, such as date and message type. */
							__( 'What and when', 'simple-history' )
						}
					>
						{ WHAT_FILTERS.map( ( id ) =>
							renderFilter( id, onClose )
						) }
					</MenuGroup>
				</div>
			) }
		</DropdownMenu>
	);
}
