import apiFetch from '@wordpress/api-fetch';
import { Button, TextControl } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { getDateSummary, getFiltersSummary } from '../active-filters';
import { AskLogConnectHint } from './AskLogConnectHint';
import { ExperimentalTag } from './ExperimentalTag';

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
 * The parts of a question that no filter covers, as text for screen readers.
 *
 * @param {string[]} phrases Phrases from the question.
 * @return {string} Text, empty without phrases.
 */
function getNotUsedText( phrases = [] ) {
	return phrases.length > 0
		? `${ __(
				'Not used from your question:',
				'simple-history'
		  ) } ${ phrases.join( ', ' ) }.`
		: '';
}

/**
 * The parts of a question that no filter covers.
 *
 * @param {Object}   props
 * @param {string[]} props.phrases Phrases from the question.
 */
function NotUsed( { phrases = [] } ) {
	if ( phrases.length === 0 ) {
		return null;
	}

	return (
		<div className="SimpleHistory-askLog__notUsed">
			<p>{ __( 'Not used from your question:', 'simple-history' ) }</p>
			<ul>
				{ phrases.map( ( phrase ) => (
					<li key={ phrase }>{ phrase }</li>
				) ) }
			</ul>
		</div>
	);
}

/**
 * "Ask in your own words": turns a typed question into log filters.
 *
 * The question goes to the AI provider the site owner connected in
 * WordPress, with the log's filter options. The answer is a set of filters,
 * applied like filters set by hand, so the user sees what was set and can
 * change it. No events are sent anywhere. See Ask_Log_Service.
 *
 * The AI never describes its own answer: the row of active filters shows what
 * was set, and the box adds what the row can't say. The answer is removed as soon as the filters change in some
 * other way, because then neither the text nor its Undo is right any more.
 *
 * Starts closed on every visit. Nothing is kept in the browser.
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
	const [ isOpen, setIsOpen ] = useState( false );
	const [ question, setQuestion ] = useState( '' );
	const [ isAsking, setIsAsking ] = useState( false );
	// The last answer that set filters: { response, applied }. Stays when the
	// next question sets none, so its Undo is there as long as its filters.
	const [ result, setResult ] = useState( null );
	// Why the last question set no filters: { message, isError, details, notUsed }.
	const [ notice, setNotice ] = useState( null );
	// What to tell screen readers, or null to describe the result.
	const [ statusMessage, setStatusMessage ] = useState( '' );
	const isMountedRef = useRef( true );
	const hasReachedAppliedRef = useRef( false );
	const askButtonRef = useRef( null );
	const questionRef = useRef( null );
	const requestRef = useRef( null );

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
			setStatusMessage( ( message ) => message ?? '' );
		}
	}, [ filtersKey, result ] );

	const showNotice = ( nextNotice ) => {
		setNotice( nextNotice );
		setStatusMessage(
			[ nextNotice.message, getNotUsedText( nextNotice.notUsed ) ]
				.filter( Boolean )
				.join( ' ' )
		);
	};

	const handleSubmit = async ( event ) => {
		event.preventDefault();

		if ( isAsking ) {
			return;
		}

		const trimmedQuestion = question.trim();

		if ( trimmedQuestion.length < 2 ) {
			showNotice( {
				message: __( 'Type a question first.', 'simple-history' ),
			} );
			questionRef.current?.focus();

			return;
		}

		const askedWithKey = filtersKey;
		const request = new AbortController();

		requestRef.current = request;

		setIsAsking( true );
		setNotice( null );
		setStatusMessage( __( 'Reading your question…', 'simple-history' ) );

		try {
			const response = await apiFetch( {
				path: '/simple-history/v1/ask-log',
				method: 'POST',
				data: { question: trimmedQuestion, today: getBrowserToday() },
				signal: request.signal,
			} );

			// The user closed the box, or went on to the table view, where it
			// is not shown.
			if ( request.signal.aborted || ! isMountedRef.current ) {
				return;
			}

			if ( ! response.has_filters ) {
				showNotice( {
					message:
						response.user_messages.length > 0
							? [
									__( 'Nothing changed.', 'simple-history' ),
									...response.user_messages,
							  ].join( ' ' )
							: __(
									'No filters fit your question, so nothing changed. Try naming a person, a type of event or a date.',
									'simple-history'
							  ),
					notUsed: response.not_applied,
				} );

				return;
			}

			// The user searched for something else in the meantime.
			if ( latestRef.current.filtersKey !== askedWithKey ) {
				showNotice( {
					message: __(
						'You changed the filters while your question was being read, so the answer was not used. Ask again if you still need it.',
						'simple-history'
					),
				} );

				return;
			}

			hasReachedAppliedRef.current = false;

			const applied = latestRef.current.onApplyFilters(
				response.filters
			);

			setResult( { response, applied } );
			setStatusMessage( null );
		} catch ( error ) {
			if ( request.signal.aborted || ! isMountedRef.current ) {
				return;
			}

			showNotice( {
				isError: true,
				// Only our own errors say what to do. Others, such as "The
				// response is not a valid JSON response", don't help here.
				message: error?.code?.startsWith( 'simple_history_ask_log_' )
					? error.message
					: __(
							'Something went wrong. Try again, or use the filters.',
							'simple-history'
					  ),
				details: error?.data?.provider_message,
			} );
		} finally {
			// A cancelled question must not end the wait for the next one.
			if ( isMountedRef.current && requestRef.current === request ) {
				setIsAsking( false );
			}
		}
	};

	// Closing the box while a question is being read cancels it. The question
	// stays in the field, to ask again.
	const handleToggle = () => {
		if ( isOpen && isAsking ) {
			requestRef.current?.abort();
			requestRef.current = null;
			setIsAsking( false );
			setStatusMessage(
				__(
					'Question cancelled. Your filters are unchanged.',
					'simple-history'
				)
			);
		}

		setIsOpen( ! isOpen );
	};

	const handleExample = ( example ) => {
		if ( isAsking ) {
			return;
		}

		setQuestion( example );
		questionRef.current?.focus();
	};

	const handleUndo = () => {
		result.applied.undo();
		setResult( null );
		setNotice( null );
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
	const isAppliedNow =
		Boolean( applied ) && applied.appliedKey === filtersKey;
	const showsResult = isAppliedNow && ! isAsking;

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
		response?.user_messages.length > 0 &&
		! chips.some( ( chip ) =>
			[ 'users', 'roles', 'excludeUsers', 'excludeRoles' ].includes(
				chip.id
			)
		);

	// What the user should know about the answer, besides the filters.
	const remarks = applied
		? [
				...response.user_messages,
				showsAllUsers &&
					__( 'Events by all users are shown.', 'simple-history' ),
				applied.shownOwnEvents &&
					__(
						'“Hide my own events” was turned off, because you asked about yourself.',
						'simple-history'
					),
				applied.shownAgain.length > 0 &&
					sprintf(
						/* translators: %s: what was hidden, for example a user or a message type. */
						_n(
							'This was hidden and is now shown: %s',
							'These were hidden and are now shown: %s',
							applied.shownAgain.length,
							'simple-history'
						),
						applied.shownAgain.join( ', ' )
					),
		  ].filter( Boolean )
		: [];

	const filtersSetText = __(
		'Filters set from your question.',
		'simple-history'
	);

	// Said once, when the events have loaded. The row of active filters is
	// further down the page, so the filters are named here too.
	const announcement =
		statusMessage ??
		( countText &&
			[
				filtersSetText,
				getFiltersSummary(
					activeFilters,
					chips,
					dateOptionGroups,
					isDateKept
				),
				getNotUsedText( response.not_applied ),
				...remarks,
				countText,
			]
				.filter( Boolean )
				.join( ' ' ) );

	return (
		<div className="SimpleHistory-askLog">
			<Button
				variant="link"
				onClick={ handleToggle }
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
								ref={ questionRef }
								readOnly={ isAsking }
								label={ __(
									'Your question',
									'simple-history'
								) }
								placeholder={
									examples.length > 0
										? undefined
										: __(
												'For example: plugin updates in the last 30 days',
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

					{ examples.length > 0 && ! showsResult && ! notice && (
						<div className="SimpleHistory-askLog__examples">
							<span>{ __( 'Try:', 'simple-history' ) }</span>
							{ examples.map( ( example ) => (
								<Button
									key={ example }
									variant="link"
									aria-disabled={ isAsking }
									onClick={ () => handleExample( example ) }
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

					{ ! isAsking && ! result && ! notice && (
						<p className="SimpleHistory-askLog__note">
							{ __(
								'Your question, today’s date and the log’s filter options, such as message types and roles, are sent to the AI provider connected to this site. The request also includes your site’s address and WordPress version. No events and no list of users are sent.',
								'simple-history'
							) }
						</p>
					) }

					{ notice && (
						<div
							className={ `SimpleHistory-askLog__result${
								notice.isError ? ' is-error' : ''
							}` }
						>
							<p>{ notice.message }</p>
							{ notice.details && (
								<details>
									<summary>
										{ __(
											'Show error message',
											'simple-history'
										) }
									</summary>
									{ notice.details }
								</details>
							) }
							<NotUsed phrases={ notice.notUsed } />
						</div>
					) }

					{ showsResult && (
						<div className="SimpleHistory-askLog__result">
							<p>
								{ filtersSetText }{ ' ' }
								{ getDateSummary(
									activeFilters,
									dateOptionGroups,
									isDateKept
								) }
							</p>

							<NotUsed phrases={ response.not_applied } />

							{ remarks.map( ( remark ) => (
								<p key={ remark }>{ remark }</p>
							) ) }

							<div className="SimpleHistory-askLog__resultActions">
								{ countText && <span>{ countText }</span> }
								<Button
									variant="link"
									onClick={ onEditFilters }
								>
									{ __( 'Edit filters', 'simple-history' ) }
								</Button>
								<Button variant="link" onClick={ handleUndo }>
									{ __( 'Undo', 'simple-history' ) }
								</Button>
							</div>
						</div>
					) }
				</div>
			) }
			<div className="screen-reader-text" aria-live="polite">
				{ announcement }
			</div>
		</div>
	);
}
