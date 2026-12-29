import { Disabled } from '@wordpress/components';
import { useMemo, Fragment } from '@wordpress/element';
import { DefaultFilters } from './DefaultFilters';
import { ActiveFilters } from './ActiveFilters';
import { AskLogPanel } from './AskLogPanel';
import { getDateText, getFilterChips, getFiltersKey } from '../active-filters';

/**
 * Search text and dates, and under them the other filters: the ones in use
 * and a button to add more.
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
		selectedDateOption,
		setSelectedDateOption,
		enteredSearchText,
		setEnteredSearchText,
		selectedCustomDateFrom,
		setSelectedCustomDateFrom,
		selectedCustomDateTo,
		setSelectedCustomDateTo,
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
		() => getFilterChips( activeFilters, searchOptions, currentUserId ),
		[ activeFilters, searchOptions, currentUserId ]
	);

	// Dynamic created <Disabled> elements. Used to disable the whole search component while loading.
	const MaybeDisabledTag = searchOptionsLoaded ? Fragment : Disabled;

	return (
		<MaybeDisabledTag>
			<div className="SimpleHistory-filters">
				<div className="SimpleHistory-filters__searchRow">
					<DefaultFilters
						dateOptionGroups={ dateOptionGroups }
						selectedDateOption={ selectedDateOption }
						setSelectedDateOption={ setSelectedDateOption }
						searchText={ enteredSearchText }
						setSearchText={ setEnteredSearchText }
						selectedCustomDateFrom={ selectedCustomDateFrom }
						setSelectedCustomDateFrom={ setSelectedCustomDateFrom }
						selectedCustomDateTo={ selectedCustomDateTo }
						setSelectedCustomDateTo={ setSelectedCustomDateTo }
						onReload={ onReload }
						dateText={ getDateText(
							activeFilters,
							dateOptionGroups
						) }
						matchingEventsCount={ matchingEventsCount }
						hasLoadingError={ eventsLoadingHasErrors }
					>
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
