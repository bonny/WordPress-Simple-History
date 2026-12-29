import apiFetch from '@wordpress/api-fetch';
import { Button, TextControl } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { getFiltersSummary } from '../active-filters';
import { AskLogConnectHint } from './AskLogConnectHint';
import { ExperimentalTag } from './ExperimentalTag';

const OPEN_STORAGE_KEY = 'simpleHistoryAskLogOpen';

/**
 * Today's date in the browser's time zone, as Y-m-d.
 *
 * The log shows dates in the visitor's time zone, so this is the "today"
 * they mean when they ask about it.
 *
 * @return {string} Date.
 */
function getBrowserToday() {
	const now = new Date();
	const pad = ( number ) => String( number ).padStart( 2, '0' );

	return `${ now.getFullYear() }-${ pad( now.getMonth() + 1 ) }-${ pad(
		now.getDate()
	) }`;
}

/**
 * Read whether the panel was left open, without failing where storage is off.
 *
 * @return {boolean} Whether it was open.
 */
function readStoredOpen() {
	try {
		return window.localStorage.getItem( OPEN_STORAGE_KEY ) === '1';
	} catch ( e ) {
		return false;
	}
}

/**
 * Remember whether the panel is open.
 *
 * @param {boolean} isOpen Whether it is open.
 */
function storeOpen( isOpen ) {
	try {
		window.localStorage.setItem( OPEN_STORAGE_KEY, isOpen ? '1' : '0' );
	} catch ( e ) {
		// Storage can be off; the panel still works for this visit.
	}
}

/**
 * "Ask in your own words": turns a typed question into log filters.
 *
 * The question goes to the AI provider the site owner connected in
 * WordPress, with the log's filter options. The answer is a set of filters,
 * applied like filters set by hand, so the user sees what was set and can
 * change it. No events are sent anywhere. See Ask_Log_Service.
 *
 * What the answer says is read from the filters that were set, never from
 * the AI's own words. It is removed as soon as the filters change in some
 * other way, because then neither the text nor its Undo is right any more.
 *
 * Experimental. Without a connected provider it renders a hint about
 * connecting one instead (AskLogConnectHint), or nothing.
 *
 * @param {Object}      props
 * @param {Function}    props.onApplyFilters      Applies the filters of an answer, see applyAskLogFilters in EventsGui.
 * @param {Function}    props.onEditFilters       Opens the filter panel.
 * @param {Object}      props.activeFilters       Filters in use.
 * @param {string}      props.filtersKey          Key of the filters in use, from getFiltersKey().
 * @param {Array}       props.chips               Filters in use as chips, from getFilterChips().
 * @param {Array}       props.dateOptionGroups    Groups of the date dropdown.
 * @param {number|null} props.matchingEventsCount Number of events, or null while they load.
 */
export function AskLogPanel( {
	onApplyFilters,
	onEditFilters,
	activeFilters,
	filtersKey,
	chips,
	dateOptionGroups,
	matchingEventsCount,
} ) {
	// Whether a provider can answer, the examples and the settings link come
	// from their own request, so the log page never waits for the AI check.
	const [ status, setStatus ] = useState( null );
	const [ isOpen, setIsOpen ] = useState( readStoredOpen );
	const [ question, setQuestion ] = useState( '' );
	const [ isAsking, setIsAsking ] = useState( false );
	// The answer: the response, and what applying it did, or null for
	// `applied` when no filter fit the question.
	const [ result, setResult ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ statusMessage, setStatusMessage ] = useState( '' );
	const isMountedRef = useRef( true );
	const hasReachedAppliedRef = useRef( false );
	const askButtonRef = useRef( null );

	// The answer arrives long after the question was sent, so read the
	// filters as they are then.
	const latestRef = useRef( {} );
	latestRef.current = { filtersKey, onApplyFilters };

	useEffect( () => {
		isMountedRef.current = true;

		apiFetch( { path: '/simple-history/v1/ask-log' } )
			.then( ( response ) => {
				if ( isMountedRef.current ) {
					setStatus( response );
				}
			} )
			.catch( () => {
				// No box when the status can't be read.
			} );

		return () => {
			isMountedRef.current = false;
		};
	}, [] );

	// Remove the answer when the filters are no longer the ones it set. The
	// filters can take more than one render to get there, so only after that.
	useEffect( () => {
		if ( ! result?.applied ) {
			return;
		}

		if ( filtersKey === result.applied.appliedKey ) {
			hasReachedAppliedRef.current = true;
		} else if ( hasReachedAppliedRef.current ) {
			setResult( null );
			setStatusMessage( '' );
		}
	}, [ filtersKey, result ] );

	const toggleOpen = () => {
		setIsOpen( ! isOpen );
		storeOpen( ! isOpen );
	};

	const handleSubmit = async ( event ) => {
		event.preventDefault();

		const trimmedQuestion = question.trim();

		if ( trimmedQuestion.length < 2 || isAsking ) {
			return;
		}

		const askedWithKey = filtersKey;

		setIsAsking( true );
		setError( null );
		setResult( null );
		setStatusMessage( __( 'Reading your question…', 'simple-history' ) );

		try {
			const response = await apiFetch( {
				path: '/simple-history/v1/ask-log',
				method: 'POST',
				data: { question: trimmedQuestion, today: getBrowserToday() },
			} );

			// The user went on to the table view, where this box is not shown.
			if ( ! isMountedRef.current ) {
				return;
			}

			if ( ! response.has_filters ) {
				setResult( { response, applied: null } );
				setStatusMessage(
					__(
						'No filters fit your question, so nothing changed.',
						'simple-history'
					)
				);

				return;
			}

			// The user searched for something else in the meantime.
			if ( latestRef.current.filtersKey !== askedWithKey ) {
				const message = __(
					'You changed the filters while your question was being read, so the answer was not used. Ask again to use it.',
					'simple-history'
				);

				setError( { message } );
				setStatusMessage( message );

				return;
			}

			hasReachedAppliedRef.current = false;

			const applied = latestRef.current.onApplyFilters(
				response.filters
			);

			setResult( { response, applied } );
			setStatusMessage(
				__( 'Filters set from your question.', 'simple-history' )
			);
		} catch ( requestError ) {
			if ( ! isMountedRef.current ) {
				return;
			}

			// Only our own errors say what to do. Others, such as "The
			// response is not a valid JSON response", don't help here.
			const message = requestError?.code?.startsWith(
				'simple_history_ask_log_'
			)
				? requestError.message
				: __(
						'Something went wrong. Try again, or use the filters.',
						'simple-history'
				  );

			setError( {
				message,
				details: requestError?.data?.provider_message,
			} );
			setStatusMessage( message );
		} finally {
			if ( isMountedRef.current ) {
				setIsAsking( false );
			}
		}
	};

	const handleUndo = () => {
		result.applied.undo();
		setResult( null );
		setStatusMessage( __( 'Filters restored.', 'simple-history' ) );

		// The Undo button is gone now.
		askButtonRef.current?.focus();
	};

	if ( status?.show_connect_hint ) {
		return (
			<AskLogConnectHint
				connectorsUrl={ status.connectors_url }
				hasConnectedProvider={ status.has_connected_provider }
				settingsUrl={ status.experimental_setting_url }
			/>
		);
	}

	if ( ! status?.available ) {
		return null;
	}

	const examples = status.examples || [];
	const response = result?.response;
	const applied = result?.applied;
	const isDateKept = ! response?.filters?.date;
	const isAppliedNow = applied?.appliedKey === filtersKey;

	let countText = '';

	if ( isAppliedNow && matchingEventsCount !== null ) {
		countText =
			matchingEventsCount > 0
				? sprintf(
						/* translators: %s: number of events. */
						_n(
							'%s matching event.',
							'%s matching events.',
							matchingEventsCount,
							'simple-history'
						),
						matchingEventsCount.toLocaleString()
				  )
				: __( 'No matching events.', 'simple-history' );

		if (
			matchingEventsCount === 0 &&
			isDateKept &&
			activeFilters.date !== 'allDates'
		) {
			countText += ` ${ __(
				'Try a longer date range.',
				'simple-history'
			) }`;
		}
	}

	// Someone who asks for a person that isn't found should not take the
	// list for that person's events.
	const showsAllUsers =
		applied &&
		response.has_unmatched_users &&
		! chips.some( ( chip ) =>
			/^(users|roles|excludeUsers|excludeRoles):/.test( chip.id )
		);

	return (
		<div className="SimpleHistory-askLog">
			<Button
				variant="link"
				onClick={ toggleOpen }
				aria-expanded={ isOpen }
				aria-controls="SimpleHistory-askLog-panel"
				className="SimpleHistory-askLog__toggle"
			>
				{ __( 'Ask in your own words', 'simple-history' ) }
			</Button>{ ' ' }
			<ExperimentalTag href={ status.experimental_setting_url } />
			{ isOpen && (
				<div
					className="SimpleHistory-askLog__panel"
					id="SimpleHistory-askLog-panel"
				>
					<form
						className="SimpleHistory-askLog__form"
						onSubmit={ handleSubmit }
					>
						<div className="SimpleHistory-askLog__field">
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={ __(
									'Your question',
									'simple-history'
								) }
								placeholder={
									examples.length > 0
										? undefined
										: __(
												'For example: who changed what, and when',
												'simple-history'
										  )
								}
								value={ question }
								onChange={ setQuestion }
								maxLength={ 300 }
								autoComplete="off"
							/>
						</div>
						<Button
							ref={ askButtonRef }
							variant="secondary"
							type="submit"
							__next40pxDefaultSize
							isBusy={ isAsking }
							aria-disabled={ isAsking }
						>
							{ __( 'Ask', 'simple-history' ) }
						</Button>
					</form>

					{ examples.length > 0 && (
						<div className="SimpleHistory-askLog__examples">
							<span>{ __( 'Try:', 'simple-history' ) }</span>
							{ examples.map( ( example ) => (
								<Button
									key={ example }
									variant="tertiary"
									size="small"
									onClick={ () => setQuestion( example ) }
								>
									{ example }
								</Button>
							) ) }
						</div>
					) }

					{ isAsking && (
						<p
							className="SimpleHistory-askLog__note"
							aria-hidden="true"
						>
							{ __( 'Reading your question…', 'simple-history' ) }
						</p>
					) }

					{ ! isAsking && ! result && ! error && (
						<p className="SimpleHistory-askLog__note">
							{ __(
								'Your question, today’s date and the log’s filter options, such as message types and roles, are sent to the AI provider connected to this site. No events are sent.',
								'simple-history'
							) }
						</p>
					) }

					{ error && (
						<div className="SimpleHistory-askLog__error">
							<p>{ error.message }</p>
							{ error.details && (
								<details>
									<summary>
										{ __(
											'Show error message',
											'simple-history'
										) }
									</summary>
									{ error.details }
								</details>
							) }
						</div>
					) }

					{ result && (
						<div className="SimpleHistory-askLog__result">
							<p className="SimpleHistory-askLog__explanation">
								{ applied
									? isAppliedNow &&
									  getFiltersSummary(
											activeFilters,
											chips,
											dateOptionGroups,
											isDateKept
									  )
									: __(
											'No filters fit your question, so nothing changed. Try naming a person, a type of event or a date.',
											'simple-history'
									  ) }
							</p>

							{ response.not_applied.length > 0 && (
								<div className="SimpleHistory-askLog__notApplied">
									<p>
										{ __(
											'Not included:',
											'simple-history'
										) }
									</p>
									<ul>
										{ response.not_applied.map(
											( phrase ) => (
												<li key={ phrase }>
													{ phrase }
												</li>
											)
										) }
									</ul>
								</div>
							) }

							{ showsAllUsers && (
								<p>
									{ __(
										'Events by all users are shown.',
										'simple-history'
									) }
								</p>
							) }

							{ applied?.shownOwnEvents && (
								<p>
									{ __(
										'“Hide my own events” was turned off, because you asked about yourself.',
										'simple-history'
									) }
								</p>
							) }

							{ applied?.shownUsers.length > 0 && (
								<p>
									{ sprintf(
										/* translators: %s: names of users whose events were hidden. */
										__(
											'These users were hidden and are now shown: %s',
											'simple-history'
										),
										applied.shownUsers.join( ', ' )
									) }
								</p>
							) }

							{ applied && (
								<div className="SimpleHistory-askLog__resultActions">
									{ countText && <span>{ countText }</span> }
									<Button
										variant="tertiary"
										size="small"
										onClick={ onEditFilters }
									>
										{ __(
											'Edit filters',
											'simple-history'
										) }
									</Button>
									<Button
										variant="tertiary"
										size="small"
										onClick={ handleUndo }
									>
										{ __( 'Undo', 'simple-history' ) }
									</Button>
								</div>
							) }
						</div>
					) }
				</div>
			) }
			<div className="screen-reader-text" aria-live="polite">
				{ [ statusMessage, countText ].filter( Boolean ).join( ' ' ) }
			</div>
		</div>
	);
}
