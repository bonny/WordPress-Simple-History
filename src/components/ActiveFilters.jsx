import { speak } from '@wordpress/a11y';
import { Button } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { closeSmall } from '@wordpress/icons';
import { getChipText } from '../active-filters';

// A longer list of values starts folded, as the first few and "+N more".
const MAX_VALUES = 3;
const VALUES_WHEN_FOLDED = 2;

/**
 * The text of a chip, with the filter's name toned down so the values stand out.
 *
 * @param {Object} props
 * @param {Object} props.chip Chip from getFilterChips().
 */
function ChipText( { chip } ) {
	const [ isUnfolded, setIsUnfolded ] = useState( false );
	const canFold = chip.values.length > MAX_VALUES;
	const isFolded = canFold && ! isUnfolded;
	const hiddenCount = chip.values.length - VALUES_WHEN_FOLDED;

	// Translations decide the order and the punctuation, so split the
	// finished text around the values.
	const placeholder = '\n';
	const [ before, after ] = chip.label
		? getChipText( { label: chip.label, values: [ placeholder ] } ).split(
				placeholder
		  )
		: [ '', '' ];

	return (
		<span className="SimpleHistory-activeFilters__chipText">
			<span className="SimpleHistory-activeFilters__chipLabel">
				{ before }
			</span>
			{ ( isFolded
				? chip.values.slice( 0, VALUES_WHEN_FOLDED )
				: chip.values
			).join( ', ' ) }
			<span className="SimpleHistory-activeFilters__chipLabel">
				{ after }
			</span>
			{ canFold && (
				<>
					{ ' ' }
					<Button
						variant="link"
						aria-expanded={ isUnfolded }
						onClick={ () => setIsUnfolded( ! isUnfolded ) }
					>
						{ isFolded
							? sprintf(
									/* translators: %d: number of values that are not shown, as in "Users: Anna, Ben +3 more". */
									_n(
										'+%d more',
										'+%d more',
										hiddenCount,
										'simple-history'
									),
									hiddenCount
							  )
							: __( 'Show fewer', 'simple-history' ) }
					</Button>
				</>
			) }
		</span>
	);
}

/**
 * The filters in use, as chips that can be removed one by one.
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
 * @param {Function}    props.onUpdateFilters     Changes the filters given to it.
 * @param {Function}    props.onEmptied           Called when the last chip was removed here.
 * @param {number|null} props.matchingEventsCount Number of events, or null while they load.
 */
export function ActiveFilters( {
	chips,
	onUpdateFilters,
	onEmptied,
	matchingEventsCount,
} ) {
	const rowRef = useRef( null );
	const removedIndexRef = useRef( null );
	const isWaitingForCountRef = useRef( false );

	// The button that had focus is gone with its chip, so move focus to the
	// one that took its place.
	useEffect( () => {
		const removedIndex = removedIndexRef.current;

		if ( removedIndex === null ) {
			return;
		}

		removedIndexRef.current = null;
		isWaitingForCountRef.current = true;

		if ( chips.length === 0 ) {
			onEmptied();
			return;
		}

		rowRef.current
			?.querySelectorAll( '.SimpleHistory-activeFilters__remove' )
			[ Math.min( removedIndex, chips.length - 1 ) ]?.focus();
	}, [ chips, onEmptied ] );

	// Tell screen readers what removing a chip did to the list.
	useEffect( () => {
		if ( ! isWaitingForCountRef.current || matchingEventsCount === null ) {
			return;
		}

		isWaitingForCountRef.current = false;

		speak(
			sprintf(
				/* translators: %s: number of events. */
				_n(
					'Filter removed. %s matching event.',
					'Filter removed. %s matching events.',
					matchingEventsCount,
					'simple-history'
				),
				matchingEventsCount.toLocaleString()
			)
		);
	}, [ matchingEventsCount ] );

	if ( chips.length === 0 ) {
		return null;
	}

	return (
		<div
			className="SimpleHistory-activeFilters"
			ref={ rowRef }
			role="group"
			aria-label={ __( 'Filters in use', 'simple-history' ) }
		>
			{ chips.map( ( chip, index ) => (
				<span
					key={ chip.id }
					className={ `SimpleHistory-activeFilters__chip${
						chip.isExcluded ? ' is-excluded' : ''
					}` }
				>
					<ChipText chip={ chip } />
					<Button
						icon={ closeSmall }
						size="small"
						className="SimpleHistory-activeFilters__remove"
						label={ sprintf(
							/* translators: %s: a filter and its values, e.g. "Users: Anna, Ben". */
							__( 'Remove filter %s', 'simple-history' ),
							getChipText( chip )
						) }
						onClick={ () => {
							removedIndexRef.current = index;
							onUpdateFilters( chip.without );
						} }
					/>
				</span>
			) ) }
		</div>
	);
}
