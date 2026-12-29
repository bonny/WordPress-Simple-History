import { Button, Disabled, Icon } from '@wordpress/components';
import {
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
	Fragment,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { settings, chevronDown } from '@wordpress/icons';
import { DefaultFilters } from './DefaultFilters';
import { ExpandedFilters } from './ExpandedFilters';
import { ActiveFilters } from './ActiveFilters';
import { AskLogPanel } from './AskLogPanel';
import { getFilterChips, getFiltersKey } from '../active-filters';

/**
 * Search component with a search input visible by default.
 * A "Show search options" button is visible where the user can expand the search to show more options/filters.
 *
 * Presentational: the /search-options request that fills these dropdowns
 * lives in useSearchOptions(), called by EventsGui. This component can
 * therefore be left unrendered — as the table view does — without the rest
 * of the page losing its data.
 *
 * @param {Object} props
 */
export function EventsSearchFilters( props ) {
	const {
		onReload,
		selectedLogLevels,
		setSelectedLogLevels,
		selectedMessageTypes,
		setSelectedMessageTypes,
		selectedDateOption,
		setSelectedDateOption,
		enteredSearchText,
		setEnteredSearchText,
		selectedCustomDateFrom,
		setSelectedCustomDateFrom,
		selectedCustomDateTo,
		setSelectedCustomDateTo,
		selectedUsersWithId,
		setSelectedUsersWithId,
		selectedUserRoles,
		setSelectedUserRoles,
		selectedInitiator,
		setSelectedInitiator,
		selectedContextFilters,
		setSelectedContextFilters,
		enteredMetadataSearch,
		setEnteredMetadataSearch,
		showAIOnly,
		setShowAIOnly,
		searchOptions,
		dateOptionGroups,
		searchOptionsLoaded,
		hideOwnEvents,
		setHideOwnEvents,
		activeFilters,
		onUpdateFilters,
		currentUserId,
		matchingEventsCount,
		handleClearFilters,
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

	// The panel opens only when someone asks for it: with the button, with
	// "Edit filters" or with `show-filters=1` in the URL. Filters that came
	// from a link or an answer are shown by <ActiveFilters> instead.
	const [ isExpanded, setIsExpanded ] = useState(
		() =>
			new URLSearchParams( window.location.search ).get(
				'show-filters'
			) === '1'
	);
	const panelRef = useRef( null );
	const filtersButtonRef = useRef( null );
	const [ editRequests, setEditRequests ] = useState( 0 );

	// "Edit filters" is further down the page than the panel's own button,
	// so take focus along to the panel.
	useEffect( () => {
		if ( editRequests > 0 ) {
			panelRef.current?.focus();
		}
	}, [ editRequests ] );

	const handleEditFilters = () => {
		setIsExpanded( true );
		setEditRequests( editRequests + 1 );
	};

	const focusFiltersButton = useCallback(
		() => filtersButtonRef.current?.focus(),
		[]
	);

	// Wrap parent's clear handler to also close the panel.
	const handleClearFiltersWithUI = () => {
		handleClearFilters();
		setIsExpanded( false );

		// The "Clear filters" button is gone when nothing is left to clear.
		focusFiltersButton();
	};

	const filtersButtonLabel =
		chips.length > 0
			? sprintf(
					/* translators: %d: number of active filters */
					__( 'Filters (%d)', 'simple-history' ),
					chips.length
			  )
			: __( 'Filters', 'simple-history' );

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
					>
						<Button
							variant="secondary"
							__next40pxDefaultSize
							ref={ filtersButtonRef }
							onClick={ () => setIsExpanded( ! isExpanded ) }
							className={ `SimpleHistory-filters__filtersToggle${
								chips.length > 0 ? ' has-active-filters' : ''
							}` }
							aria-expanded={ isExpanded }
							aria-controls="SimpleHistory-expandedFilters"
						>
							<Icon icon={ settings } size={ 16 } />
							{ filtersButtonLabel }
							<Icon
								icon={ chevronDown }
								size={ 20 }
								className="SimpleHistory-filters__filtersToggleChevron"
								aria-hidden="true"
							/>
						</Button>

						{ hasAnyActiveFilters && (
							<Button
								variant="tertiary"
								__next40pxDefaultSize
								onClick={ handleClearFiltersWithUI }
								className="SimpleHistoryFilterDropin-clearFilters"
							>
								{ __( 'Clear filters', 'simple-history' ) }
							</Button>
						) }
					</DefaultFilters>
				</div>
				{ isAskLogEnabled && onApplyAskLogFilters && (
					<AskLogPanel
						onApplyFilters={ onApplyAskLogFilters }
						onEditFilters={ handleEditFilters }
						activeFilters={ activeFilters }
						filtersKey={ getFiltersKey( activeFilters ) }
						chips={ chips }
						dateOptionGroups={ dateOptionGroups }
						matchingEventsCount={ matchingEventsCount }
					/>
				) }
				<ActiveFilters
					chips={ chips }
					filters={ activeFilters }
					searchOptions={ searchOptions }
					onUpdateFilters={ onUpdateFilters }
					onEmptied={ focusFiltersButton }
					matchingEventsCount={ matchingEventsCount }
				/>
				{ isExpanded ? (
					<div
						className="SimpleHistory-filters__expandedFilters"
						id="SimpleHistory-expandedFilters"
						ref={ panelRef }
						role="group"
						aria-label={ __( 'Filters', 'simple-history' ) }
						tabIndex={ -1 }
					>
						<ExpandedFilters
							selectedLogLevels={ selectedLogLevels }
							setSelectedLogLevels={ setSelectedLogLevels }
							selectedMessageTypes={ selectedMessageTypes }
							setSelectedMessageTypes={ setSelectedMessageTypes }
							setSelectedUsersWithId={ setSelectedUsersWithId }
							selectedUsersWithId={ selectedUsersWithId }
							selectedUserRoles={ selectedUserRoles }
							setSelectedUserRoles={ setSelectedUserRoles }
							selectedInitiator={ selectedInitiator }
							setSelectedInitiator={ setSelectedInitiator }
							selectedContextFilters={ selectedContextFilters }
							setSelectedContextFilters={
								setSelectedContextFilters
							}
							enteredMetadataSearch={ enteredMetadataSearch }
							setEnteredMetadataSearch={
								setEnteredMetadataSearch
							}
							showAIOnly={ showAIOnly }
							setShowAIOnly={ setShowAIOnly }
							searchOptions={ searchOptions }
							hideOwnEvents={ hideOwnEvents }
							setHideOwnEvents={ setHideOwnEvents }
						/>
					</div>
				) : null }
			</div>
		</MaybeDisabledTag>
	);
}
