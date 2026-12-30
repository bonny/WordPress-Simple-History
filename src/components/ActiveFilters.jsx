import { speak } from '@wordpress/a11y';
import { Button } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { closeSmall } from '@wordpress/icons';
import {
	getChipText,
	getFilterLabel,
	getFiltersKey,
	isFilterSet,
	joinValues,
	sortFilterChips,
} from '../active-filters';
import { getFilterKind } from '../filter-options';
import { makeRoomBelow, numberFormatI18n } from '../functions';
import { AddFilterMenu } from './AddFilterMenu';
import { FilterEditor } from './FilterEditor';
import { QuickFilters } from './QuickFilters';

// A longer list of values is shown as the first few and "+N more". The
// editor shows all of them.
const MAX_VALUES = 3;
const VALUES_WHEN_SHORTENED = 2;

// Longest time in milliseconds, and distance in pixels, between the clicks of
// a double click.
const DOUBLE_CLICK_TIME = 500;
const DOUBLE_CLICK_DISTANCE = 5;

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

	// Translations decide the order and the punctuation, so split the
	// finished text around the values.
	const placeholder = '\n';
	let text = placeholder;

	if ( isEmpty ) {
		const { getKey, isDate } = getFilterKind( chip.id );

		text =
			( getKey || isDate ) && ! chip.isExcluded
				? /* translators: a filter with no value chosen, as in "Log level: any". */
				  _x( 'any', 'filter value', 'simple-history' )
				: '…';
	} else if ( isShortened ) {
		text = sprintf(
			/* translators: 1: the first values of a filter. 2: number of values that are not shown. As in "Anna, Ben +3 more". */
			_n(
				'%1$s +%2$d more',
				'%1$s +%2$d more',
				moreCount,
				'simple-history'
			),
			placeholder,
			moreCount
		);
	}

	const [ before, after = '' ] = (
		chip.label
			? getChipText( { label: chip.label, values: [ text ] } )
			: text
	).split( placeholder );

	return (
		<span className="SimpleHistory-activeFilters__chipText">
			<span className="SimpleHistory-activeFilters__chipLabel">
				{ before }
			</span>
			{ ! isEmpty && (
				<span className="SimpleHistory-activeFilters__chipValue">
					{ joinValues(
						isShortened
							? chip.values.slice( 0, VALUES_WHEN_SHORTENED )
							: chip.values
					) }
				</span>
			) }
			<span className="SimpleHistory-activeFilters__chipLabel">
				{ after }
			</span>
		</span>
	);
}

/**
 * The text after the chips that tells what just happened.
 *
 * @param {Object}  notice           See `notice` in ActiveFilters.
 * @param {string}  notice.type      "removed", "combined", "cleared" or "unused".
 * @param {boolean} notice.isSeveral Whether the search text was cleared too, or more than one filter was removed.
 * @param {boolean} notice.isSearch  Whether only the search text was cleared.
 * @param {boolean} notice.isNew     Whether the text that could not be used was for a new filter.
 * @param {string}  notice.error     What is wrong with that text.
 * @return {string} Text.
 */
function getNoticeText( { type, isSeveral, isSearch, isNew, error } ) {
	if ( type === 'unused' ) {
		return [
			isNew
				? __( 'Filter not added.', 'simple-history' )
				: __( 'Filter not changed.', 'simple-history' ),
			error,
		].join( ' ' );
	}

	if ( type === 'cleared' && isSearch ) {
		return __( 'Search cleared.', 'simple-history' );
	}

	if ( type === 'cleared' ) {
		return isSeveral
			? __( 'Filters and search cleared.', 'simple-history' )
			: __( 'Filters cleared.', 'simple-history' );
	}

	if ( type === 'combined' ) {
		return __( 'Filters combined.', 'simple-history' );
	}

	return isSeveral
		? __( 'Filters removed.', 'simple-history' )
		: __( 'Filter removed.', 'simple-history' );
}

/**
 * The text said to screen readers when a change has reached the list.
 *
 * @param {string} change "added", "removed", "changed", "restored", "cleared", "searchCleared", "allCleared", "searchRestored" or "allRestored".
 * @param {number} count  Number of matching events.
 * @return {string} Text.
 */
function getChangeText( change, count ) {
	const texts = {
		added: [
			__( 'Filter added. No matching events.', 'simple-history' ),
			/* translators: %s: number of events. */
			_n(
				'Filter added. %s matching event.',
				'Filter added. %s matching events.',
				count,
				'simple-history'
			),
		],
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
	texts.cleared = [
		__( 'Filters cleared. No events.', 'simple-history' ),
		/* translators: %s: number of events. */
		_n(
			'Filters cleared. %s event.',
			'Filters cleared. %s events.',
			count,
			'simple-history'
		),
	];
	texts.searchCleared = [
		__( 'Search cleared. No events.', 'simple-history' ),
		/* translators: %s: number of events. */
		_n(
			'Search cleared. %s event.',
			'Search cleared. %s events.',
			count,
			'simple-history'
		),
	];
	texts.searchRestored = [
		__( 'Search restored. No matching events.', 'simple-history' ),
		/* translators: %s: number of events. */
		_n(
			'Search restored. %s matching event.',
			'Search restored. %s matching events.',
			count,
			'simple-history'
		),
	];
	texts.allCleared = [
		__( 'Filters and search cleared. No events.', 'simple-history' ),
		/* translators: %s: number of events. */
		_n(
			'Filters and search cleared. %s event.',
			'Filters and search cleared. %s events.',
			count,
			'simple-history'
		),
	];
	texts.allRestored = [
		__( 'Filters restored. No matching events.', 'simple-history' ),
		/* translators: %s: number of events. */
		_n(
			'Filters restored. %s matching event.',
			'Filters restored. %s matching events.',
			count,
			'simple-history'
		),
	];

	const [ none, some ] = texts[ change ];

	return count === 0 ? none : sprintf( some, numberFormatI18n( count ) );
}

/**
 * The filters in use, as chips that can be changed and removed one by one, and
 * a button to add one.
 *
 * A chip holds all the values of its filter, and is removed as a whole.
 *
 * The button comes after the last chip, so that Tab goes from the filters to
 * adding one more. It is always there, so the first filter does not push the
 * events down.
 *
 * Shows them however they were set: by hand, from an "Ask in your own words"
 * answer, from a shared link or from an event's menu, so it always says why
 * the list looks as it does.
 *
 * @param {Object}        props
 * @param {Array}         props.chips               Chips from getFilterChips().
 * @param {Object}        props.filters             Filters in use.
 * @param {Object|null}   props.searchOptions       Response from /search-options.
 * @param {Array}         props.dateOptionGroups    Groups of dates to choose from.
 * @param {Function}      props.onUpdateFilters     Changes the filters given to it.
 * @param {Function|null} props.onClearFilters      Clears all filters, null when there are none to clear.
 * @param {Object|null}   props.clearedFilters      What was cleared last, see handleClearFilters in EventsGui.
 * @param {number|null}   props.matchingEventsCount Number of events, or null while they load.
 * @param {boolean}       props.hasLoadingError     Whether the events could not be loaded.
 */
export function ActiveFilters( {
	chips,
	filters,
	searchOptions,
	dateOptionGroups,
	onUpdateFilters,
	onClearFilters,
	clearedFilters,
	matchingEventsCount,
	hasLoadingError,
} ) {
	const rowRef = useRef( null );
	// What to focus after a chip or the editor is gone.
	const focusRef = useRef( null );
	const changeRef = useRef( null );
	// Set by an editor with a text: what leaving it changes.
	const getTextChangesRef = useRef( null );
	// The mouse button is down in the row, and whether a click has come of it.
	const isPressedRef = useRef( false );
	const isClickedRef = useRef( false );
	const leaveEditorRef = useRef( null );
	// The last click that replaced the ready-made filters with chips, or the other way.
	const swapClickRef = useRef( null );

	const rememberSwapClick = ( { timeStamp, clientX, clientY } ) => {
		swapClickRef.current = { timeStamp, clientX, clientY };
	};

	// The chip whose editor is open: its filter now (`id`) and when it was
	// opened (`key`), its label, and what the filters were set to (`before`).
	// `shownId` is the side chosen in the window when it is not used yet, and
	// `draft` a text that could not be used and is edited again.
	const [ editing, setEditing ] = useState( null );
	const [ anchor, setAnchor ] = useState( null );

	// What happened last, "removed", "combined", "cleared" or "unused", and how
	// to undo it (`changes`) or go on with it (`draft`). Gone as soon as the filters change again.
	const [ notice, setNotice ] = useState( null );
	const isNoticeShown =
		! editing &&
		Boolean( notice ) &&
		notice.filtersKey === getFiltersKey( filters );

	// An edited chip stays also when its last value is unticked, so that the
	// editor has somewhere to be.
	const isEmptied =
		Boolean( editing ) && ! chips.some( ( { id } ) => id === editing.id );
	const shownChips = isEmptied
		? sortFilterChips( [
				...chips,
				{
					id: editing.id,
					isExcluded: ( editing.shownId ?? editing.id ).startsWith(
						'exclude'
					),
					label: getFilterLabel( editing.shownId ?? editing.id ),
					values: [],
					fullValues: [],
					without: {},
				},
		  ] )
		: chips;
	const editedIndex = shownChips.findIndex(
		( { id } ) => id === editing?.id
	);
	const editedChip = shownChips[ editedIndex ];

	// The button that had focus is gone with its chip or its editor, so move
	// focus to the same chip, or to the one that took its place.
	useEffect( () => {
		const target = focusRef.current;

		// The notice can come a moment after the chips are gone.
		if ( ! target || editing || ( target.isUndo && ! isNoticeShown ) ) {
			return;
		}

		focusRef.current = null;

		const index = chips.findIndex( ( { id } ) => id === target.id );
		const find = ( name ) =>
			rowRef.current?.querySelectorAll(
				`.SimpleHistory-activeFilters__${ name }`
			) || [];

		const undoButton = find( 'undo' )[ 0 ];

		if ( target.isAddButton || ( chips.length === 0 && ! undoButton ) ) {
			rowRef.current
				?.querySelector( '.SimpleHistory-addFilter__toggle' )
				?.focus();
		} else if ( index !== -1 ) {
			find( 'edit' )[ index ]?.focus();
		} else if ( chips.length > 0 && ! target.isUndo ) {
			find( 'remove' )[
				Math.min( target.index, chips.length - 1 )
			]?.focus();
		} else {
			undoButton?.focus();
		}
	}, [ chips, editing, notice, isNoticeShown ] );

	// Cleared here or from the text shown when no events match.
	const seenClearedRef = useRef( clearedFilters );

	useEffect( () => {
		if ( seenClearedRef.current === clearedFilters ) {
			return;
		}

		seenClearedRef.current = clearedFilters;
		focusRef.current = { isUndo: true };

		const { hasClearedSearch, hasClearedFilters } = clearedFilters;

		if ( ! hasClearedFilters ) {
			changeRef.current = 'searchCleared';
		} else {
			changeRef.current = hasClearedSearch ? 'allCleared' : 'cleared';
		}

		setEditing( null );
		setNotice( {
			type: 'cleared',
			isSeveral: hasClearedSearch,
			isSearch: ! hasClearedFilters,
			changes: clearedFilters.before,
			filtersKey: clearedFilters.filtersKey,
		} );
	}, [ clearedFilters ] );

	// Tell screen readers what the change did to the list.
	useEffect( () => {
		if ( ! changeRef.current ) {
			return;
		}

		if ( matchingEventsCount !== null ) {
			speak( getChangeText( changeRef.current, matchingEventsCount ) );
			changeRef.current = null;
		} else if ( hasLoadingError ) {
			speak( __( 'Could not load events.', 'simple-history' ) );
			changeRef.current = null;
		}
	}, [ matchingEventsCount, hasLoadingError ] );

	// The filters behind "is" and "is not", and those that go with them.
	const getBefore = ( id, from ) => {
		const {
			include,
			exclude,
			fields = [ include, exclude ],
		} = getFilterKind( id ) || { include: id };

		return Object.fromEntries(
			fields.filter( Boolean ).map( ( name ) => [ name, from[ name ] ] )
		);
	};

	const isUnset = ( before ) =>
		! Object.entries( before ).some( ( [ name, value ] ) =>
			isFilterSet( name, value )
		);

	const getAddedOrChanged = ( id ) =>
		isUnset( getBefore( id, filters ) ) ? 'added' : 'changed';

	// Filters removed one after the other come back together.
	const getRemovedNotice = ( id, before, nextFilters, previous ) => {
		const isSeveral =
			previous?.type === 'removed' &&
			previous.filtersKey ===
				getFiltersKey( { ...nextFilters, ...before } );

		return {
			type: 'removed',
			id,
			isSeveral,
			changes: isSeveral ? { ...before, ...previous.changes } : before,
			filtersKey: getFiltersKey( nextFilters ),
		};
	};

	/**
	 * Close the editor, and use the text in it, if any.
	 *
	 * @param {Object}  options
	 * @param {boolean} options.moveFocus   Whether to focus the chip.
	 * @param {boolean} options.isCancelled Whether to leave the filter as it was.
	 * @param {Object}  options.lastChanges Filters to change on the way out.
	 * @return {Object} The filters and the notice after this, as the state is not updated yet.
	 */
	const leaveEditor = ( {
		moveFocus = false,
		isCancelled = false,
		lastChanges,
	} = {} ) => {
		if ( ! editing ) {
			return { filters, notice };
		}

		const {
			changes,
			nextId = editing.id,
			error,
			draft,
		} = ( ! isCancelled && getTextChangesRef.current?.() ) || {
			changes: lastChanges,
		};
		const nextFilters = { ...filters, ...changes };
		const isRemoved = ! isFilterSet( nextId, nextFilters[ nextId ] );
		const isNew = isUnset( editing.before );
		// Added from the menu, and closed with nothing chosen.
		const isUnused = isRemoved && isNew;
		const isCombined = Object.keys( editing.before ).some(
			( name ) =>
				name !== editing.key &&
				isFilterSet( name, editing.before[ name ] ) &&
				isFilterSet( editing.key, editing.before[ editing.key ] ) &&
				! (
					isFilterSet( name, nextFilters[ name ] ) &&
					isFilterSet( editing.key, nextFilters[ editing.key ] )
				)
		);
		let nextNotice = notice;

		if ( error ) {
			nextNotice = {
				type: 'unused',
				isNew,
				error,
				id: editing.id,
				draft,
				filtersKey: getFiltersKey( nextFilters ),
			};
			speak( getNoticeText( nextNotice ) );
		} else if ( isRemoved && ! isUnused ) {
			nextNotice = getRemovedNotice(
				editing.key,
				editing.before,
				nextFilters,
				notice
			);
		} else if ( isCombined ) {
			nextNotice = {
				type: 'combined',
				id: editing.key,
				changes: editing.before,
				filtersKey: getFiltersKey( nextFilters ),
			};
		}

		if ( changes ) {
			changeRef.current = isRemoved
				? 'removed'
				: getAddedOrChanged( editing.id );
			onUpdateFilters( changes );
		} else if ( isUnused ) {
			changeRef.current = null;
		} else if ( isRemoved && matchingEventsCount === null ) {
			changeRef.current = 'removed';
		} else if ( isRemoved ) {
			// The list is already up to date.
			speak( getChangeText( 'removed', matchingEventsCount ) );
		}

		if ( moveFocus ) {
			focusRef.current = {
				id: nextId,
				index: editedIndex,
				isAddButton: isUnused,
			};
		}

		setNotice( nextNotice );
		setEditing( null );

		return { filters: nextFilters, notice: nextNotice };
	};

	leaveEditorRef.current = leaveEditor;

	// Closing the editor can move the chips, and a chip that moves while the
	// mouse button is down never gets its click. So a press in the row closes
	// the editor when the button is up, unless the click already did.
	const handleRowMouseDown = () => {
		if ( ! editing ) {
			return;
		}

		isPressedRef.current = true;
		isClickedRef.current = false;

		window.addEventListener(
			'mouseup',
			() =>
				setTimeout( () => {
					isPressedRef.current = false;

					if ( ! isClickedRef.current ) {
						leaveEditorRef.current();
					}
				} ),
			{ once: true }
		);
	};

	const handleFocusOutside = () => {
		if ( ! isPressedRef.current ) {
			leaveEditor();
		}
	};

	const openEditor = ( id, draft ) => {
		const { filters: nextFilters } = leaveEditor();

		makeRoomBelow( rowRef.current );

		setEditing( {
			id,
			key: id,
			label: getFilterLabel( id ),
			before: getBefore( id, nextFilters ),
			shownId: draft?.id,
			draft,
		} );
	};

	const handleEditClick = ( chip ) => {
		isClickedRef.current = true;

		if ( editing?.id === chip.id ) {
			leaveEditor( { moveFocus: true } );
			return;
		}

		openEditor( chip.id );
	};

	// The menu opens on this click.
	const handleAddPress = () => {
		isClickedRef.current = true;
		leaveEditor();
		makeRoomBelow( rowRef.current, 330 );
	};

	const handleSwitch = ( id, changes, isOn ) => {
		if ( isOn ) {
			changeRef.current = 'added';
		} else {
			changeRef.current = 'removed';
			setNotice(
				getRemovedNotice(
					id,
					getBefore( id, filters ),
					{ ...filters, ...changes },
					notice
				)
			);
		}

		onUpdateFilters( changes );
	};

	// The second click of a double click would hit what took the place of the
	// button, such as a ready-made filter where "Clear filters" was. Stopped
	// already when the mouse button goes down, as that moves focus.
	const stopSecondClick = ( event ) => {
		const first = swapClickRef.current;

		// Keys have no click count.
		if (
			first &&
			event.detail > 0 &&
			event.timeStamp - first.timeStamp < DOUBLE_CLICK_TIME &&
			Math.abs( event.clientX - first.clientX ) <=
				DOUBLE_CLICK_DISTANCE &&
			Math.abs( event.clientY - first.clientY ) <= DOUBLE_CLICK_DISTANCE
		) {
			event.preventDefault();
			event.stopPropagation();
		}
	};

	const handleClear = ( event ) => {
		isClickedRef.current = true;
		rememberSwapClick( event );
		onClearFilters();
	};

	const handleQuickFilter = ( changes, event ) => {
		isClickedRef.current = true;
		rememberSwapClick( event );
		leaveEditor();
		// The buttons go away, so move focus to the first filter they set.
		focusRef.current = { id: Object.keys( changes )[ 0 ], index: 0 };
		changeRef.current = 'added';
		onUpdateFilters( changes );
	};

	const handleRemove = ( chip, index ) => {
		isClickedRef.current = true;

		const isEdited = chip === editedChip;

		if ( isEdited && isEmptied ) {
			leaveEditor( { moveFocus: true, isCancelled: true } );
			return;
		}

		const left = isEdited ? { filters, notice } : leaveEditor();
		const nextFilters = { ...left.filters, ...chip.without };

		setNotice(
			getRemovedNotice(
				isEdited ? editing.key : chip.id,
				isEdited ? editing.before : getBefore( chip.id, left.filters ),
				nextFilters,
				left.notice
			)
		);
		focusRef.current = { id: null, index };
		changeRef.current = 'removed';
		setEditing( null );
		onUpdateFilters( chip.without );
	};

	const handleUndo = () => {
		focusRef.current = { id: notice.id, index: 0 };

		if ( notice.isSearch ) {
			changeRef.current = 'searchRestored';
		} else {
			changeRef.current =
				notice.isSeveral || notice.type === 'cleared'
					? 'allRestored'
					: 'restored';
		}

		setNotice( null );
		onUpdateFilters( notice.changes );
	};

	const handleChange = ( changes, nextId ) => {
		changeRef.current = getAddedOrChanged( editing.id );
		setEditing( { ...editing, id: nextId } );
		onUpdateFilters( changes );
	};

	// The same key for a chip that goes from "is" to "is not", so that it is
	// still the same button.
	const getChipKey = ( { id }, index ) => {
		const kind = getFilterKind( id );
		const isSecond =
			Boolean( kind ) &&
			index > 0 &&
			getFilterKind( shownChips[ index - 1 ].id ) === kind;

		return `${ kind?.include ?? kind?.exclude ?? id }${
			isSecond ? '-2' : ''
		}`;
	};

	return (
		<>
			{ /* Only notes that the mouse is down and stops double clicks. The buttons in the row do the work. */ }
			{ /* eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions, jsx-a11y/click-events-have-key-events */ }
			<div
				className="SimpleHistory-activeFilters"
				ref={ rowRef }
				onMouseDown={ handleRowMouseDown }
				onMouseDownCapture={ stopSecondClick }
				onClickCapture={ stopSecondClick }
				role="group"
				aria-label={ __( 'Filters', 'simple-history' ) }
			>
				{ shownChips.map( ( chip, index ) => {
					const isEdited = chip === editedChip;

					return (
						<span
							key={ getChipKey( chip, index ) }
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
									onClick={ () => handleEditClick( chip ) }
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
				{ /* Kept together, so that one is not alone on a line. */ }
				<span className="SimpleHistory-activeFilters__tools">
					<AddFilterMenu
						filters={ filters }
						searchOptions={ searchOptions }
						onPress={ handleAddPress }
						onPick={ ( id ) => openEditor( id ) }
						onSwitch={ handleSwitch }
					/>
					{ /* The search field has a clear button of its own. */ }
					{ shownChips.length > 0 && onClearFilters && (
						<Button
							icon={ closeSmall }
							iconSize={ 24 }
							className="SimpleHistory-activeFilters__clear"
							onClick={ handleClear }
						>
							{ __( 'Clear filters', 'simple-history' ) }
						</Button>
					) }
				</span>
				{ isNoticeShown && (
					<span className="SimpleHistory-activeFilters__notice">
						{ getNoticeText( notice ) }{ ' ' }
						{ notice.changes && (
							<Button
								variant="link"
								className="SimpleHistory-activeFilters__undo"
								onClick={ handleUndo }
							>
								{ __( 'Undo', 'simple-history' ) }
							</Button>
						) }
						{ notice.draft && (
							<Button
								variant="link"
								className="SimpleHistory-activeFilters__undo"
								onClick={ () =>
									openEditor( notice.id, notice.draft )
								}
							>
								{ __( 'Edit again', 'simple-history' ) }
							</Button>
						) }
					</span>
				) }
				{ /* Also beside the date filter that a very large log starts
				   with. After the notice, so that Undo is not out of sight on
				   phones, where the row is scrolled sideways. */ }
				{ searchOptions && ! editing && ! onClearFilters && (
					<QuickFilters
						searchOptions={ searchOptions }
						onPick={ handleQuickFilter }
					/>
				) }
			</div>
			{ editing && anchor && (
				<FilterEditor
					key={ editing.key }
					anchor={ anchor }
					filterId={ editing.id }
					label={ editing.label }
					values={ editedChip.fullValues }
					filters={ filters }
					searchOptions={ searchOptions }
					dateOptionGroups={ dateOptionGroups }
					eventsCount={ matchingEventsCount }
					onChange={ handleChange }
					hasLoadingError={ hasLoadingError }
					getTextChangesRef={ getTextChangesRef }
					draft={ editing.draft }
					onSideChange={ ( shownId ) =>
						setEditing( { ...editing, shownId } )
					}
					onDone={ ( lastChanges ) =>
						leaveEditor( { moveFocus: true, lastChanges } )
					}
					onCancel={ () =>
						leaveEditor( { moveFocus: true, isCancelled: true } )
					}
					onFocusOutside={ handleFocusOutside }
				/>
			) }
		</>
	);
}
