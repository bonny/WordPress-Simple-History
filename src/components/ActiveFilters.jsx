import { Button } from '@wordpress/components';
import { useEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { closeSmall } from '@wordpress/icons';
import { getChipText } from '../active-filters';

// Removes everything that is hidden, whatever hides it.
const NOTHING_HIDDEN = {
	excludeUsers: [],
	excludeRoles: [],
	excludeMessages: [],
	excludeLevels: [],
	excludeLoggers: [],
	excludeInitiator: [],
	excludeSearch: '',
	excludeContext: '',
};

/**
 * The filters in use, as chips that can be removed one by one.
 *
 * Shows them however they were set: by hand, from an "Ask in your own words"
 * answer, from a shared link or from an event's menu. So the filter panel can
 * stay closed without hiding why the list looks as it does. Exclusions have
 * no field in the panel, except "Hide my own events", so for them this is
 * the only place.
 *
 * @param {Object}   props
 * @param {Array}    props.chips           Chips from getFilterChips().
 * @param {Function} props.onUpdateFilters Changes the filters given to it.
 * @param {Function} props.onEmptied       Called when the last chip was removed here.
 */
export function ActiveFilters( { chips, onUpdateFilters, onEmptied } ) {
	const rowRef = useRef( null );
	const removedIndexRef = useRef( null );

	// The button that had focus is gone with its chip, so move focus to the
	// one that took its place.
	useEffect( () => {
		const removedIndex = removedIndexRef.current;

		if ( removedIndex === null ) {
			return;
		}

		removedIndexRef.current = null;

		if ( chips.length === 0 ) {
			onEmptied();
			return;
		}

		rowRef.current
			?.querySelectorAll( '.SimpleHistory-activeFilters__remove' )
			[ Math.min( removedIndex, chips.length - 1 ) ]?.focus();
	}, [ chips, onEmptied ] );

	if ( chips.length === 0 ) {
		return null;
	}

	const shown = chips.filter( ( chip ) => ! chip.isExcluded );
	const hidden = chips.filter( ( chip ) => chip.isExcluded );

	const renderGroup = ( heading, groupChips, getRemoveLabel, after ) =>
		groupChips.length > 0 && (
			<div
				className="SimpleHistory-activeFilters__group"
				role="group"
				aria-label={ heading }
			>
				<span aria-hidden="true">{ heading }</span>
				{ groupChips.map( ( chip ) => {
					const text = getChipText( chip );

					return (
						<span
							key={ chip.id }
							className="SimpleHistory-activeFilters__chip"
						>
							<span
								className="SimpleHistory-activeFilters__chipText"
								title={ text }
							>
								{ text }
							</span>
							<Button
								icon={ closeSmall }
								size="small"
								className="SimpleHistory-activeFilters__remove"
								label={ getRemoveLabel( text ) }
								onClick={ () => {
									removedIndexRef.current =
										chips.indexOf( chip );
									onUpdateFilters( chip.without );
								} }
							/>
						</span>
					);
				} ) }
				{ after }
			</div>
		);

	return (
		<div className="SimpleHistory-activeFilters" ref={ rowRef }>
			{ renderGroup(
				__( 'Showing:', 'simple-history' ),
				shown,
				( text ) =>
					sprintf(
						/* translators: %s: a filter and its value, e.g. "Users: Anna". */
						__( 'Remove filter %s', 'simple-history' ),
						text
					)
			) }
			{ renderGroup(
				__( 'Hiding:', 'simple-history' ),
				hidden,
				( text ) =>
					sprintf(
						/* translators: %s: what is hidden, e.g. "Users: Anna". */
						__( 'Stop hiding %s', 'simple-history' ),
						text
					),
				hidden.length > 1 && (
					<Button
						variant="link"
						onClick={ () => {
							removedIndexRef.current = chips.length;
							onUpdateFilters( NOTHING_HIDDEN );
						} }
					>
						{ __( 'Show all', 'simple-history' ) }
					</Button>
				)
			) }
		</div>
	);
}
