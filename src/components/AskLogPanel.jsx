import apiFetch from '@wordpress/api-fetch';
import { Button, TextControl } from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { ExperimentalTag } from './ExperimentalTag';

const OPEN_STORAGE_KEY = 'simpleHistoryAskLogOpen';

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
 * Experimental, and only rendered when a provider is connected.
 *
 * @param {Object}   props
 * @param {Function} props.onApplyFilters Applies filters, returns a function that undoes it.
 * @param {string[]} props.examples       Example questions that have events in this log, from the server.
 * @param {string}   props.settingsUrl    URL of the experimental features setting, for the tag.
 */
export function AskLogPanel( { onApplyFilters, examples = [], settingsUrl } ) {
	const [ isOpen, setIsOpen ] = useState( readStoredOpen );
	const [ question, setQuestion ] = useState( '' );
	const [ isAsking, setIsAsking ] = useState( false );
	const [ result, setResult ] = useState( null );
	const [ errorMessage, setErrorMessage ] = useState( '' );
	const [ statusMessage, setStatusMessage ] = useState( '' );
	const undoRef = useRef( null );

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
				data: { question: trimmedQuestion },
			} );

			undoRef.current = onApplyFilters( response.filters );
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
