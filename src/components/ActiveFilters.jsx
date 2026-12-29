import { speak } from '@wordpress/a11y';
import { Button } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { closeSmall } from '@wordpress/icons';
import { getChipText } from '../active-filters';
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
	const isShortened = chip.values.length > MAX_VALUES;
	const moreCount = chip.values.length - VALUES_WHEN_SHORTENED;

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
			{ ( isShortened
				? chip.values.slice( 0, VALUES_WHEN_SHORTENED )
				: chip.values
			).join( ', ' ) }
			{ isShortened &&
				` ${ sprintf(
					/* translators: %d: number of values that are not shown, as in "Users: Anna, Ben +3 more". */
					_n( '+%d more', '+%d more', moreCount, 'simple-history' ),
					moreCount
				) }` }
			<span className="SimpleHistory-activeFilters__chipLabel">
				{ after }
			</span>
		</>
	);
}

/**
 * The text said to screen readers when a change has reached the list.
 *
 * @param {string} change "removed" or "changed".
 * @param {number} count  Number of matching events.
 * @return {string} Text.
 */
function getChangeText( change, count ) {
	const text =
		change === 'removed'
			? /* translators: %s: number of events. */
			  _n(
					'Filter removed. %s matching event.',
					'Filter removed. %s matching events.',
					count,
					'simple-history'
			  )
			: /* translators: %s: number of events. */
			  _n(
					'Filter changed. %s matching event.',
					'Filter changed. %s matching events.',
					count,
					'simple-history'
			  );

	return sprintf( text, count.toLocaleString() );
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
 * @param {Function}    props.onEmptied           Called when the last chip was removed here.
 * @param {number|null} props.matchingEventsCount Number of events, or null while they load.
 */
export function ActiveFilters( {
	chips,
	filters,
	searchOptions,
	onUpdateFilters,
	onEmptied,
	matchingEventsCount,
} ) {
	const rowRef = useRef( null );
	// What to focus after a chip or the editor is gone.
	const focusRef = useRef( null );
	const changeRef = useRef( null );
	const wasOpenOnMouseDownRef = useRef( false );

	// The chip whose editor is open: its filter now (`id`) and when it was
	// opened (`key`), its place in the row, and how it looked last.
	const [ editing, setEditing ] = useState( null );
	const [ anchor, setAnchor ] = useState( null );

	// An edited chip stays in its place, also when it goes from "is" to
	// "is not" or its last value is unticked, so the editor stays put too.
	const shownChips = editing
		? chips.filter( ( { id } ) => id !== editing.id )
		: chips;
	const editedChip =
		editing &&
		( chips.find( ( { id } ) => id === editing.id ) ?? {
			...editing.chip,
			values: [],
		} );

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

		if ( chips.length === 0 ) {
			onEmptied();
			return;
		}

		const index = chips.findIndex( ( { id } ) => id === target.id );
		const chip =
			rowRef.current.children[
				index === -1
					? Math.min( target.index, chips.length - 1 )
					: index
			];

		chip.querySelector(
			index === -1
				? '.SimpleHistory-activeFilters__remove'
				: '.SimpleHistory-activeFilters__edit'
		)?.focus();
	}, [ chips, editing, onEmptied ] );

	// Tell screen readers what the change did to the list.
	useEffect( () => {
		if ( ! changeRef.current || matchingEventsCount === null ) {
			return;
		}

		speak( getChangeText( changeRef.current, matchingEventsCount ) );
		changeRef.current = null;
	}, [ matchingEventsCount ] );

	if ( shownChips.length === 0 ) {
		return null;
	}

	const closeAndFocus = ( id = editing.id ) => {
		focusRef.current = { id, index: editing.index };
		setEditing( null );
	};

	const handleEditClick = ( chip, index ) => {
		// Pressing the mouse button already closed the editor, as a click
		// outside it.
		const wasOpen = wasOpenOnMouseDownRef.current;

		wasOpenOnMouseDownRef.current = false;

		if ( editing?.id === chip.id ) {
			closeAndFocus();
		} else if ( ! wasOpen ) {
			setEditing( { id: chip.id, key: chip.id, index, chip } );
		}
	};

	const handleRemove = ( chip, index ) => {
		focusRef.current = { id: null, index };
		changeRef.current = 'removed';
		setEditing( null );
		onUpdateFilters( chip.without );
	};

	const handleChange = ( changes, nextId ) => {
		changeRef.current = 'changed';
		setEditing( { ...editing, id: nextId, chip: editedChip } );
		onUpdateFilters( changes );
	};

	const handleApply = ( changes, nextId ) => {
		changeRef.current = 'changed';
		closeAndFocus( changes[ nextId ] ? nextId : null );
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
					const text = (
						<ChipText
							chip={
								chip.values.length > 0
									? chip
									: {
											...chip,
											values: [
												__(
													'nothing chosen',
													'simple-history'
												),
											],
									  }
							}
						/>
					);

					return (
						<span
							key={ isEdited ? editing.key : chip.id }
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
									ref={ isEdited ? setAnchor : undefined }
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
									{ text }
								</button>
							) : (
								<span className="SimpleHistory-activeFilters__edit">
									{ text }
								</span>
							) }
							<Button
								icon={ closeSmall }
								size="small"
								className="SimpleHistory-activeFilters__remove"
								label={ sprintf(
									/* translators: %s: a filter and its values, e.g. "Users: Anna, Ben". */
									__( 'Remove filter %s', 'simple-history' ),
									getChipText( chip )
								) }
								onClick={ () => handleRemove( chip, index ) }
							/>
						</span>
					);
				} ) }
			</div>
			{ editing && anchor && (
				<FilterEditor
					anchor={ anchor }
					filterId={ editing.id }
					label={ editedChip.label }
					values={ editedChip.values }
					filters={ filters }
					searchOptions={ searchOptions }
					onChange={ handleChange }
					onApply={ handleApply }
					onClose={ () => closeAndFocus() }
					onFocusOutside={ () => setEditing( null ) }
				/>
			) }
		</>
	);
}
