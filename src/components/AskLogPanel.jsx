import apiFetch from '@wordpress/api-fetch';
import { Button, TextControl } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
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
 * WordPress, with the names of the log's filters. The answer is a set of
 * filters, applied to the normal filter controls, so the user sees what was
 * set and can change it. No events are sent anywhere. See Ask_Log_Service.
 *
 * Experimental. Without a connected provider it renders a hint about
 * connecting one instead (AskLogConnectHint), or nothing.
 *
 * @param {Object}   props
 * @param {Function} props.onApplyFilters Applies filters, returns a function that undoes it.
 */
export function AskLogPanel( { onApplyFilters } ) {
	// Whether a provider can answer, the examples and the settings link come
	// from their own request, so the log page never waits for the AI check.
	const [ status, setStatus ] = useState( null );
	const [ shownHiddenUsers, setShownHiddenUsers ] = useState( [] );
	const [ isOpen, setIsOpen ] = useState( readStoredOpen );
	const [ question, setQuestion ] = useState( '' );
	const [ isAsking, setIsAsking ] = useState( false );
	const [ result, setResult ] = useState( null );
	const [ errorMessage, setErrorMessage ] = useState( '' );
	const [ statusMessage, setStatusMessage ] = useState( '' );
	const undoRef = useRef( null );

	useEffect( () => {
		let isMounted = true;

		apiFetch( { path: '/simple-history/v1/ask-log' } )
			.then( ( response ) => {
				if ( isMounted ) {
					setStatus( response );
				}
			} )
			.catch( () => {
				// No box when the status can't be read.
			} );

		return () => {
			isMounted = false;
		};
	}, [] );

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

		setIsAsking( true );
		setErrorMessage( '' );
		setResult( null );
		setStatusMessage( __( 'Reading your question…', 'simple-history' ) );

		try {
			const response = await apiFetch( {
				path: '/simple-history/v1/ask-log',
				method: 'POST',
				data: { question: trimmedQuestion, today: getBrowserToday() },
			} );

			const undo = onApplyFilters( response.filters );
			undoRef.current = undo;
			setShownHiddenUsers( undo?.shownHiddenUsers || [] );
			setResult( response );
			setStatusMessage( __( 'Filters updated.', 'simple-history' ) );
		} catch ( error ) {
			const message =
				error?.message ||
				__(
					'Something went wrong. Try again, or use the filters.',
					'simple-history'
				);

			setErrorMessage( message );
			setStatusMessage( message );
		} finally {
			setIsAsking( false );
		}
	};

	const handleUndo = () => {
		if ( typeof undoRef.current === 'function' ) {
			undoRef.current();
		}

		undoRef.current = null;
		setResult( null );
		setStatusMessage( __( 'Filters restored.', 'simple-history' ) );
	};

	const sentToText = result?.provider
		? sprintf(
				/* translators: %s: name of the AI provider, e.g. "OpenAI". */
				__(
					'Only your question and the names of the log’s filters were sent to %s. No events were sent.',
					'simple-history'
				),
				result.provider
		  )
		: __(
				'Only your question and the names of the log’s filters were sent to the AI provider. No events were sent.',
				'simple-history'
		  );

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
	const settingsUrl = status.experimental_setting_url;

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
			<ExperimentalTag href={ settingsUrl } />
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
									'Your question about the log',
									'simple-history'
								) }
								placeholder={
									examples.length > 0
										? sprintf(
												/* translators: %s: an example question. */
												__(
													'For example: %s',
													'simple-history'
												),
												examples[ 0 ]
										  )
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

					{ ! result && ! errorMessage && (
						<p className="SimpleHistory-askLog__note">
							{ __(
								'Your question is sent to the AI provider connected to this site, together with the names of the log’s filters, and the answer sets the filters below. No events are sent.',
								'simple-history'
							) }
						</p>
					) }

					{ errorMessage && (
						<p className="SimpleHistory-askLog__error">
							{ errorMessage }
						</p>
					) }

					{ result && (
						<div className="SimpleHistory-askLog__result">
							{ result.explanation && (
								<p className="SimpleHistory-askLog__explanation">
									{ result.explanation }
								</p>
							) }

							{ result.not_applied?.length > 0 && (
								<div className="SimpleHistory-askLog__notApplied">
									<p>
										{ __(
											'Not applied, the filters can’t express this:',
											'simple-history'
										) }
									</p>
									<ul>
										{ result.not_applied.map(
											( phrase ) => (
												<li key={ phrase }>
													{ phrase }
												</li>
											)
										) }
									</ul>
								</div>
							) }

							{ shownHiddenUsers.length > 0 && (
								<p className="SimpleHistory-askLog__note">
									{ sprintf(
										/* translators: %s: names of users whose events were hidden. */
										__(
											'Events by %s were hidden. They are shown now.',
											'simple-history'
										),
										shownHiddenUsers.join( ', ' )
									) }
								</p>
							) }

							<p className="SimpleHistory-askLog__note">
								{ sentToText }{ ' ' }
								{ __(
									'Not what you meant? Change the filters or undo.',
									'simple-history'
								) }
							</p>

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
			<div className="screen-reader-text" aria-live="polite">
				{ statusMessage }
			</div>
		</div>
	);
}
