import { speak } from '@wordpress/a11y';
import { Button } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { closeSmall } from '@wordpress/icons';
import { getChipText, getFiltersKey, joinValues } from '../active-filters';
import { getFilterKind } from '../filter-options';
import { FilterEditor } from './FilterEditor';

// A longer list of values is shown as the first few and "+N more". The
// editor shows all of them.
const MAX_VALUES = 3;
const VALUES_WHEN_SHORTENED = 2;

/**
 * The text of a chip, with the filter's name toned down so the values stand out.
 *
 * @param {Object} props
 * @param {Object} props.chip Chip from getFilterChips().
 */
function ChipText( { chip } ) {
	const isEmpty = chip.values.length === 0;
	const isShortened = chip.values.length > MAX_VALUES;
	const moreCount = chip.values.length - VALUES_WHEN_SHORTENED;
	let text = joinValues( chip.values );

	if ( isEmpty ) {
		/* translators: a filter with no value chosen, as in "Log level: any". */
		text = _x( 'any', 'filter value', 'simple-history' );
	} else if ( isShortened ) {
		text = sprintf(
			/* translators: 1: the first values of a filter. 2: number of values that are not shown. As in "Anna, Ben +3 more". */
			_n(
				'%1$s +%2$d more',
				'%1$s +%2$d more',
				moreCount,
				'simple-history'
			),
			joinValues( chip.values.slice( 0, VALUES_WHEN_SHORTENED ) ),
			moreCount
		);
	}

	// Translations decide the order and the punctuation, so split the
	// finished text around the values.
	const placeholder = '\n';
	const [ before, after ] = chip.label
		? getChipText( { label: chip.label, values: [ placeholder ] } ).split(
				placeholder
		  )
		: [ '', '' ];

	return (
		<>
			<span className="SimpleHistory-activeFilters__chipLabel">
				{ before }
			</span>
			<span
				className={
					isEmpty
						? 'SimpleHistory-activeFilters__chipLabel'
						: 'SimpleHistory-activeFilters__chipValue'
				}
			>
				{ text }
			</span>
			<span className="SimpleHistory-activeFilters__chipLabel">
				{ after }
			</span>
		</>
	);
}

/**
 * The text said to screen readers when a change has reached the list.
 *
 * @param {string} change "removed", "changed" or "restored".
 * @param {number} count  Number of matching events.
 * @return {string} Text.
 */
function getChangeText( change, count ) {
	const texts = {
		removed: [
			__( 'Filter removed. No matching events.', 'simple-history' ),
			/* translators: %s: number of events. */
			_n(
				'Filter removed. %s matching event.',
				'Filter removed. %s matching events.',
				count,
				'simple-history'
			),
		],
		changed: [
			__( 'Filter changed. No matching events.', 'simple-history' ),
			/* translators: %s: number of events. */
			_n(
				'Filter changed. %s matching event.',
				'Filter changed. %s matching events.',
				count,
				'simple-history'
			),
		],
		restored: [
			__( 'Filter restored. No matching events.', 'simple-history' ),
			/* translators: %s: number of events. */
			_n(
				'Filter restored. %s matching event.',
				'Filter restored. %s matching events.',
				count,
				'simple-history'
			),
		],
	};
	const [ none, some ] = texts[ change ];

	return count === 0 ? none : sprintf( some, count.toLocaleString() );
}

/**
 * The filters in use, as chips that can be changed and removed one by one.
 *
 * A chip holds all the values of its filter, and is removed as a whole.
 *
 * Shows them however they were set: by hand, from an "Ask in your own words"
 * answer, from a shared link or from an event's menu. So the filter panel can
 * stay closed without hiding why the list looks as it does. Exclusions have
 * no field in the panel, except "Hide my own events", so for them this is
 * the only place.
 *
 * @param {Object}      props
 * @param {Array}       props.chips               Chips from getFilterChips().
 * @param {Object}      props.filters             Filters in use.
 * @param {Object|null} props.searchOptions       Response from /search-options.
 * @param {Function}    props.onUpdateFilters     Changes the filters given to it.
 * @param {number|null} props.matchingEventsCount Number of events, or null while they load.
 */
export function ActiveFilters( {
	chips,
	filters,
	searchOptions,
	onUpdateFilters,
	matchingEventsCount,
} ) {
	const rowRef = useRef( null );
	// What to focus after a chip or the editor is gone.
	const focusRef = useRef( null );
	const changeRef = useRef( null );
	const wasOpenOnMouseDownRef = useRef( false );

	// The chip whose editor is open: its filter now (`id`) and when it was
	// opened (`key`), its place in the row, how it looked last, and what the
	// filters were set to (`before`).
	const [ editing, setEditing ] = useState( null );
	const [ anchor, setAnchor ] = useState( null );

	// The filter removed last: how to get it back (`changes`), and what the
	// filters are without it. Any other change ends the offer to undo.
	const [ removed, setRemoved ] = useState( null );
	const canUndo =
		! editing &&
		Boolean( removed ) &&
		removed.filtersKey === getFiltersKey( filters );

	// An edited chip stays in its place, also when it goes from "is" to
	// "is not" or its last value is unticked, so the editor stays put too.
	const editedChip =
		editing &&
		( chips.find( ( { id } ) => id === editing.id ) ?? {
			...editing.chip,
			isExcluded: false,
			label: getFilterKind( editing.id ).getName(),
			values: [],
			fullValues: [],
		} );
	const shownChips = chips.filter( ( { id } ) => id !== editing?.id );

	if ( editing ) {
		shownChips.splice( editing.index, 0, editedChip );
	}

	// The button that had focus is gone with its chip or its editor, so move
	// focus to the same chip, or to the one that took its place.
	useEffect( () => {
		const target = focusRef.current;

		if ( ! target || editing ) {
			return;
		}

		focusRef.current = null;

		const index = chips.findIndex( ( { id } ) => id === target.id );
		const find = ( name ) =>
			rowRef.current?.querySelectorAll(
				`.SimpleHistory-activeFilters__${ name }`
			) || [];

		if ( index !== -1 ) {
			find( 'edit' )[ index ]?.focus();
		} else if ( chips.length > 0 ) {
			find( 'remove' )[
				Math.min( target.index, chips.length - 1 )
			]?.focus();
		} else {
			find( 'undo' )[ 0 ]?.focus();
		}
	}, [ chips, editing, removed ] );

	// Tell screen readers what the change did to the list.
	useEffect( () => {
		if ( ! changeRef.current || matchingEventsCount === null ) {
			return;
		}

		speak( getChangeText( changeRef.current, matchingEventsCount ) );
		changeRef.current = null;
	}, [ matchingEventsCount ] );

	if ( shownChips.length === 0 && ! canUndo ) {
		return null;
	}

	const offerUndo = ( id, before, nextFilters ) =>
		setRemoved( {
			id,
			changes: before,
			filtersKey: getFiltersKey( nextFilters ),
		} );

	// The filters behind "is" and "is not", as they are now.
	const getBefore = ( id ) => {
		const { include, exclude } = getFilterKind( id ) || { include: id };

		return Object.fromEntries(
			[ include, exclude ]
				.filter( Boolean )
				.map( ( name ) => [ name, filters[ name ] ] )
		);
	};

	const closeEditor = ( { moveFocus } ) => {
		if ( moveFocus ) {
			focusRef.current = { id: editing.id, index: editing.index };
		}

		// Everything was unticked, so the chip goes with the editor.
		if ( editedChip.values.length === 0 ) {
			offerUndo( editing.key, editing.before, filters );
		}

		setEditing( null );
	};

	const handleEditClick = ( chip, index ) => {
		// Pressing the mouse button already closed the editor, as a click
		// outside it.
		const wasOpen = wasOpenOnMouseDownRef.current;

		wasOpenOnMouseDownRef.current = false;

		if ( editing?.id === chip.id ) {
			closeEditor( { moveFocus: true } );
		} else if ( ! wasOpen ) {
			setEditing( {
				id: chip.id,
				key: chip.id,
				index,
				chip,
				before: getBefore( chip.id ),
			} );
		}
	};

	const handleRemove = ( chip, index ) => {
		const isEdited = chip === editedChip;

		focusRef.current = { id: null, index };
		changeRef.current = 'removed';
		offerUndo(
			isEdited ? editing.key : chip.id,
			isEdited ? editing.before : getBefore( chip.id ),
			{ ...filters, ...chip.without }
		);
		setEditing( null );
		onUpdateFilters( chip.without );
	};

	const handleUndo = () => {
		focusRef.current = { id: removed.id, index: 0 };
		changeRef.current = 'restored';
		setRemoved( null );
		onUpdateFilters( removed.changes );
	};

	const handleChange = ( changes, nextId ) => {
		changeRef.current = 'changed';
		setEditing( { ...editing, id: nextId } );
		onUpdateFilters( changes );
	};

	const handleApply = ( changes, nextId, isLeaving ) => {
		const isRemoved = ! changes[ nextId ];

		changeRef.current = isRemoved ? 'removed' : 'changed';

		if ( ! isLeaving ) {
			focusRef.current = { id: nextId, index: editing.index };
		}

		if ( isRemoved ) {
			offerUndo( editing.key, editing.before, {
				...filters,
				...changes,
			} );
		}

		setEditing( null );
		onUpdateFilters( changes );
	};

	return (
		<>
			<div
				className="SimpleHistory-activeFilters"
				ref={ rowRef }
				role="group"
				aria-label={ __( 'Filters in use', 'simple-history' ) }
			>
				{ shownChips.map( ( chip, index ) => {
					const isEdited = chip === editedChip;

					return (
						<span
							key={ isEdited ? editing.key : chip.id }
							ref={ isEdited ? setAnchor : undefined }
							className={ [
								'SimpleHistory-activeFilters__chip',
								chip.isExcluded && 'is-excluded',
								isEdited && 'is-edited',
							]
								.filter( Boolean )
								.join( ' ' ) }
						>
							{ getFilterKind( chip.id ) ? (
								<button
									type="button"
									className="SimpleHistory-activeFilters__edit"
									aria-haspopup="dialog"
									aria-expanded={ isEdited }
									onMouseDown={ () => {
										wasOpenOnMouseDownRef.current =
											isEdited;
									} }
									onClick={ () =>
										handleEditClick( chip, index )
									}
								>
									<ChipText chip={ chip } />
								</button>
							) : (
								<span className="SimpleHistory-activeFilters__edit">
									<ChipText chip={ chip } />
								</span>
							) }
							<Button
								icon={ closeSmall }
								size="small"
								className="SimpleHistory-activeFilters__remove"
								label={ sprintf(
									/* translators: %s: a filter and its values, e.g. "User: Anna, Ben". */
									__( 'Remove filter: %s', 'simple-history' ),
									chip.values.length > 0
										? getChipText( chip )
										: chip.label
								) }
								onClick={ () => handleRemove( chip, index ) }
							/>
						</span>
					);
				} ) }
				{ canUndo && (
					<span className="SimpleHistory-activeFilters__removed">
						{ __( 'Filter removed.', 'simple-history' ) }{ ' ' }
						<Button
							variant="link"
							className="SimpleHistory-activeFilters__undo"
							onClick={ handleUndo }
						>
							{ __( 'Undo', 'simple-history' ) }
						</Button>
					</span>
				) }
			</div>
			{ editing && anchor && (
				<FilterEditor
					key={ editing.key }
					anchor={ anchor }
					filterId={ editing.id }
					label={ editing.chip.label }
					values={ editedChip.fullValues }
					filters={ filters }
					searchOptions={ searchOptions }
					eventsCount={ matchingEventsCount }
					onChange={ handleChange }
					onApply={ handleApply }
					onClose={ () => closeEditor( { moveFocus: true } ) }
					onFocusOutside={ () => closeEditor( { moveFocus: false } ) }
				/>
			) }
		</>
	);
}
