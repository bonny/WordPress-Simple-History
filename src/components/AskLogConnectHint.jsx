import apiFetch from '@wordpress/api-fetch';
import { Button } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { ExperimentalTag } from './ExperimentalTag';

/**
 * Shown in place of the "Ask in your own words" box when no AI provider that
 * can answer is connected: the same link, opening what the box does, what it
 * would send and where to connect a provider.
 *
 * Starts closed on every visit, and "Don't show this again" hides it for good
 * for this user. The box itself still appears if a provider is connected later.
 *
 * @param {Object}  props
 * @param {string}  props.connectorsUrl        URL to Settings → Connectors.
 * @param {string}  props.settingsUrl          URL to the experimental features setting.
 * @param {boolean} props.hasConnectedProvider Whether a provider is connected but could not be used.
 */
export function AskLogConnectHint( {
	connectorsUrl,
	settingsUrl,
	hasConnectedProvider,
} ) {
	const [ isOpen, setIsOpen ] = useState( false );
	const [ isDismissing, setIsDismissing ] = useState( false );
	const [ isDismissed, setIsDismissed ] = useState( false );
	const [ hasError, setHasError ] = useState( false );
	const dismissedRef = useRef( null );

	// The button that had focus is gone, so move focus to the text that
	// replaced it. Screen readers then read it too.
	useEffect( () => {
		if ( isDismissed ) {
			dismissedRef.current?.focus();
		}
	}, [ isDismissed ] );

	const handleDismiss = async () => {
		if ( isDismissing ) {
			return;
		}

		setIsDismissing( true );
		setHasError( false );

		try {
			await apiFetch( {
				path: '/simple-history/v1/ask-log/dismiss-hint',
				method: 'POST',
			} );
			setIsDismissed( true );
		} catch ( error ) {
			setHasError( true );
		} finally {
			setIsDismissing( false );
		}
	};

	if ( isDismissed ) {
		return (
			<div className="SimpleHistory-askLog">
				<p
					className="SimpleHistory-askLog__note"
					ref={ dismissedRef }
					tabIndex={ -1 }
				>
					{ __(
						'Hidden. If an AI provider is connected later, you can ask questions here.',
						'simple-history'
					) }
				</p>
			</div>
		);
	}

	return (
		<div className="SimpleHistory-askLog">
			<Button
				variant="link"
				onClick={ () => setIsOpen( ! isOpen ) }
				aria-expanded={ isOpen }
				aria-controls="SimpleHistory-askLog-hint"
				className="SimpleHistory-askLog__toggle"
			>
				{ __( 'Ask in your own words', 'simple-history' ) }
			</Button>{ ' ' }
			<ExperimentalTag href={ settingsUrl } />
			{ isOpen && (
				<div
					className="SimpleHistory-askLog__panel"
					id="SimpleHistory-askLog-hint"
				>
					<p className="SimpleHistory-askLog__hintText">
						{ __(
							'Type a question like “Who deactivated a plugin last week?” and the filters are set for you.',
							'simple-history'
						) }
					</p>
					<p className="SimpleHistory-askLog__hintText">
						{ hasConnectedProvider
							? __(
									'An AI provider is connected, but it can’t answer questions right now. Check its API key under Settings → Connectors, or reload this page in a few minutes.',
									'simple-history'
							  )
							: __(
									'To use it, connect an AI provider that can answer questions. You use your own account with the provider, which may charge for it.',
									'simple-history'
							  ) }
					</p>
					<p className="SimpleHistory-askLog__note">
						{ __(
							'When you ask, the provider gets your question as you typed it, today’s date and the names of the log’s filters, such as event types and user roles. No events and no list of users are sent.',
							'simple-history'
						) }
					</p>
					<div className="SimpleHistory-askLog__hintActions">
						<Button variant="secondary" href={ connectorsUrl }>
							{ __(
								'Open Settings → Connectors',
								'simple-history'
							) }
						</Button>
						<Button
							variant="tertiary"
							onClick={ handleDismiss }
							isBusy={ isDismissing }
							aria-disabled={ isDismissing }
						>
							{ __( 'Don’t show this again', 'simple-history' ) }
						</Button>
					</div>
					<div aria-live="polite">
						{ hasError && (
							<p className="SimpleHistory-askLog__error">
								{ __(
									'Could not save that. Try again.',
									'simple-history'
								) }
							</p>
						) }
					</div>
				</div>
			) }
		</div>
	);
}
