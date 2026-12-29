import { speak } from '@wordpress/a11y';
import apiFetch from '@wordpress/api-fetch';
import {
	ExternalLink,
	__experimentalSpacer as Spacer,
	Notice,
} from '@wordpress/components';
import {
	createInterpolateElement,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { getTrackingUrl } from '../functions';
import { getCountText } from './FilterEditor';
import { useEventsSettings } from './EventsSettingsContext';
import { EventsListItemsList } from './EventsListItemsList';
import { EventsListSkeletonList } from './EventsListSkeletonList.jsx';
import { EventsPagination } from './EventsPagination';
import { FailedLoginLimitNotice } from './FailedLoginLimitNotice';
import { FetchEventsErrorMessage } from './FetchEventsErrorMessage';
import { FetchEventsNoResultsMessage } from './FetchEventsNoResultsMessage';
import { EndOfResultsHint } from './EndOfResultsHint';

/**
 * Notice shown at the end of the event list when backfilled entries
 * exist and some content was not imported due to the per-type limit.
 *
 * Hidden entirely when all available content was imported successfully.
 */
function BackfilledNotice() {
	const [ typeStats, setTypeStats ] = useState( null );

	useEffect( () => {
		apiFetch( { path: '/simple-history/v1/backfill-status' } )
			.then( ( data ) => setTypeStats( data.type_stats ?? null ) )
			.catch( () => {} );
	}, [] );

	// Find types where available > imported (i.e. limit was hit).
	const missed = typeStats
		? Object.entries( typeStats ).filter(
				( [ , s ] ) => s.available > s.imported
		  )
		: [];

	// Don't show notice if everything was imported successfully.
	if ( typeStats && missed.length === 0 ) {
		return null;
	}

	let heading;

	if ( ! typeStats || missed.length === 0 ) {
		heading = __(
			'Your site has even more history to explore.',
			'simple-history'
		);
	} else {
		// Use pre-formatted labels from the REST API (e.g. "247 posts", "12 pages").
		const parts = missed.map( ( [ , s ] ) => s.missed_label );

		// Use Intl.ListFormat for locale-aware list joining (commas, "and", etc.).
		const locale = document.documentElement.lang || 'en';
		const list = new Intl.ListFormat( locale, {
			style: 'long',
			type: 'conjunction',
		} ).format( parts );

		heading = sprintf(
			// translators: %s: list of content types with counts, e.g. "147 more posts and 12 more pages".
			__( 'Backfill %s into your history.', 'simple-history' ),
			list
		);
	}

	return (
		<Notice
			status="info"
			isDismissible={ false }
			className={ 'sh-BackfilledNotice' }
			// Not spoken by itself. It would be read instead of the number
			// of events, every time the filters change.
			spokenMessage=""
		>
			<p>
				<strong>{ heading }</strong>
			</p>
			<p>
				{ createInterpolateElement(
					__(
						'When first installed, Simple History backfilled up to 100 existing items per content type to give you a head start. All new activity is logged automatically — this only affects older content created before the plugin was active. <PremiumLink>Upgrade to Premium</PremiumLink> to backfill your complete history with no limits.',
						'simple-history'
					),
					{
						PremiumLink: (
							<ExternalLink
								href={ getTrackingUrl(
									'https://simple-history.com/add-ons/premium/',
									'premium_events_backfill'
								) }
							/>
						),
					}
				) }
			</p>
		</Notice>
	);
}

/**
 * Renders the main list of events.
 *
 * @param {Object} props
 */
export function EventsList( props ) {
	const {
		events,
		page,
		pagerSize,
		setPage,
		eventsIsLoading,
		eventsMeta,
		prevEventsMaxId,
		failedLoginLimitThreshold,
		failedLoginSuppressedCount,
		eventsLoadingHasErrors,
		eventsLoadingErrorDetails,
		surroundingEventId,
		surroundingCount,
		hasActiveFilters,
		onClearFilters,
		onRetry,
		isAllDates,
		canAdjustFilters,
		eventsView,
	} = props;

	const { hasPremiumAddOn } = useEventsSettings();

	const totalPages = eventsMeta.totalPages;
	const isSurroundingEventsMode = Boolean( surroundingEventId );

	// Show backfilled notice on the last page when the last event is backfilled.
	const lastEvent = events?.length ? events[ events.length - 1 ] : null;
	const isOnLastPage = page === totalPages && totalPages > 0;
	const showBackfilledNotice =
		! eventsIsLoading &&
		! eventsLoadingHasErrors &&
		! hasPremiumAddOn &&
		! isSurroundingEventsMode &&
		isOnLastPage &&
		lastEvent?.backfilled;

	const listRef = useRef( null );
	const isRetryRef = useRef( false );

	const handleRetry = () => {
		isRetryRef.current = true;
		onRetry();
	};

	// "Try again" is gone when it worked, so move focus to the events.
	useEffect( () => {
		if ( ! isRetryRef.current || eventsIsLoading ) {
			return;
		}

		isRetryRef.current = false;
		speak(
			getCountText(
				eventsLoadingHasErrors ? null : eventsMeta.total,
				eventsLoadingHasErrors
			)
		);

		if ( ! eventsLoadingHasErrors ) {
			listRef.current?.focus( { preventScroll: true } );
		}
	}, [ eventsIsLoading, eventsLoadingHasErrors, eventsMeta.total ] );

	const styles = {
		minHeight: '300px',
		display: 'flex',
		flexDirection: 'column',
		outline: 'none',
	};

	return (
		<div style={ styles } ref={ listRef } tabIndex={ -1 }>
			{ /* Show info notice when viewing surrounding events */ }
			{ isSurroundingEventsMode && (
				<Notice status="info" isDismissible={ false }>
					{ sprintf(
						/* translators: 1: event ID, 2: number of surrounding events */
						__(
							'Viewing #%1$d with %2$d surrounding events',
							'simple-history'
						),
						surroundingEventId,
						surroundingCount || 5
					) }
				</Notice>
			) }

			<EventsListSkeletonList
				eventsIsLoading={ eventsIsLoading }
				pagerSize={ pagerSize }
				events={ events }
			/>

			<FailedLoginLimitNotice
				failedLoginLimitThreshold={ failedLoginLimitThreshold }
				failedLoginSuppressedCount={ failedLoginSuppressedCount }
				eventsIsLoading={ eventsIsLoading }
			/>

			{ /* InitiatorFilterHint is switched off for now: no placement
			   on this page worked well enough (issue 327). The component
			   is kept so it can come back with the layout refactor. */ }

			<FetchEventsNoResultsMessage
				eventsIsLoading={ eventsIsLoading }
				hasErrors={ eventsLoadingHasErrors }
				events={ events }
				hasActiveFilters={ hasActiveFilters }
				onClearFilters={ onClearFilters }
				isAllDates={ isAllDates }
			/>

			<FetchEventsErrorMessage
				eventsLoadingHasErrors={ eventsLoadingHasErrors }
				eventsLoadingErrorDetails={ eventsLoadingErrorDetails }
				onRetry={ handleRetry }
				eventsIsLoading={ eventsIsLoading }
			/>

			{ /* The events from before a failed search are not its answer. */ }
			<EventsListItemsList
				eventsIsLoading={ eventsIsLoading }
				events={ eventsLoadingHasErrors ? [] : events }
				prevEventsMaxId={ prevEventsMaxId }
				surroundingEventId={ surroundingEventId }
				eventsView={ eventsView }
			/>

			{ showBackfilledNotice && <BackfilledNotice /> }

			<Spacer margin={ 4 } />

			{ /* End-of-results hint with premium-retention upsell.
			     Shown on the last page with results, regardless of filter
			     state — the date dropdown is always set to something, so
			     there's always context for "adjust filters" or "Premium for
			     longer retention". No precise claim about older events. */ }
			{ ! isSurroundingEventsMode &&
				! eventsLoadingHasErrors &&
				events.length > 0 &&
				totalPages > 0 &&
				page === totalPages && (
					<EndOfResultsHint canAdjustFilters={ canAdjustFilters } />
				) }

			{ /* Hide pagination when viewing surrounding events */ }
			{ ! isSurroundingEventsMode && ! eventsLoadingHasErrors && (
				<EventsPagination
					page={ page }
					totalPages={ totalPages }
					setPage={ setPage }
				/>
			) }

			<Spacer paddingBottom={ 4 } />
		</div>
	);
}
