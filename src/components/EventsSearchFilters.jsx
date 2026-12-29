import { Disabled } from '@wordpress/components';
import { useMemo, useState, Fragment } from '@wordpress/element';
import { DefaultFilters } from './DefaultFilters';
import { ActiveFilters } from './ActiveFilters';
import { AskLogPanel } from './AskLogPanel';
import { getFilterChips, getFiltersKey } from '../active-filters';

/**
 * Search text and a button to add filters, and under them the filters in use.
 *
 * Presentational: the /search-options request that fills these controls
 * lives in useSearchOptions(), called by EventsGui. This component can
 * therefore be left unrendered — as the table view does — without the rest
 * of the page losing its data.
 *
 * @param {Object} props
 */
export function EventsSearchFilters( props ) {
	const {
		onReload,
		enteredSearchText,
		setEnteredSearchText,
		searchOptions,
		dateOptionGroups,
		searchOptionsLoaded,
		activeFilters,
		onUpdateFilters,
		currentUserId,
		matchingEventsCount,
		eventsLoadingHasErrors,
		handleClearFilters,
		clearedFilters,
		hasAnyActiveFilters,
		onApplyAskLogFilters,
	} = props;

	// Experimental "Ask in your own words". The server says whether this
	// user may ask; the box itself finds out whether a provider can answer.
	const isAskLogEnabled = Boolean( searchOptions?.ask_log?.enabled );

	const chips = useMemo(
		() =>
			getFilterChips(
				activeFilters,
				searchOptions,
				currentUserId,
				dateOptionGroups
			),
		[ activeFilters, searchOptions, currentUserId, dateOptionGroups ]
	);

	// "Add filter" is shown beside the search field, but belongs to the row
	// of filters under it.
	const [ addFilterSlot, setAddFilterSlot ] = useState( null );

	// Dynamic created <Disabled> elements. Used to disable the whole search component while loading.
	const MaybeDisabledTag = searchOptionsLoaded ? Fragment : Disabled;

	return (
		<MaybeDisabledTag>
			<div className="SimpleHistory-filters">
				<div className="SimpleHistory-filters__searchRow">
					<DefaultFilters
						searchText={ enteredSearchText }
						setSearchText={ setEnteredSearchText }
						onReload={ onReload }
						matchingEventsCount={ matchingEventsCount }
						hasLoadingError={ eventsLoadingHasErrors }
					>
						<div
							className="SimpleHistory-filters__addFilter"
							ref={ setAddFilterSlot }
						/>
						{ isAskLogEnabled && onApplyAskLogFilters && (
							<AskLogPanel
								onApplyFilters={ onApplyAskLogFilters }
								activeFilters={ activeFilters }
								filtersKey={ getFiltersKey( activeFilters ) }
								chips={ chips }
								dateOptionGroups={ dateOptionGroups }
								matchingEventsCount={ matchingEventsCount }
							/>
						) }
					</DefaultFilters>
				</div>
				<ActiveFilters
					chips={ chips }
					filters={ activeFilters }
					searchOptions={ searchOptions }
					dateOptionGroups={ dateOptionGroups }
					addFilterSlot={ addFilterSlot }
					onUpdateFilters={ onUpdateFilters }
					onClearFilters={
						hasAnyActiveFilters ? handleClearFilters : null
					}
					clearedFilters={ clearedFilters }
					matchingEventsCount={ matchingEventsCount }
					hasLoadingError={ eventsLoadingHasErrors }
				/>
			</div>
		</MaybeDisabledTag>
	);
}
