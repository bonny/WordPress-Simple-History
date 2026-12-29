import {
	Button,
	ExternalLink,
	Notice,
	__experimentalText as Text,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';
import { getDatabaseErrorMessage, getTrackingUrl } from '../functions';

export function FetchEventsErrorMessage( props ) {
	const {
		eventsLoadingHasErrors,
		eventsLoadingErrorDetails,
		onRetry,
		eventsIsLoading = false,
	} = props;

	if ( ! eventsLoadingHasErrors ) {
		return null;
	}

	// A database error has a cause worth naming and reloading will not fix it,
	// so it gets its own message instead of the generic advice below.
	const databaseErrorMessage = getDatabaseErrorMessage(
		eventsLoadingErrorDetails
	);

	// Build support URL with tracking parameters.
	const baseUrl = getTrackingUrl(
		'https://simple-history.com/support/load-events-error/',
		'support_error_loadevents'
	);

	// Add error details as additional parameter.
	const supportURL = addQueryArgs( baseUrl, {
		error: JSON.stringify( eventsLoadingErrorDetails ),
	} );

	const advice = onRetry
		? __(
				'If trying again does not help, reload the page or wait a while.',
				'simple-history'
		  )
		: __(
				'This can often be resolved by refreshing your browser. If the problem persists, please try again later.',
				'simple-history'
		  );

	const handleClick = () => {
		if ( eventsIsLoading ) {
			return;
		}

		if ( onRetry ) {
			onRetry();
		} else {
			window.location.reload();
		}
	};

	return (
		<div
			style={ {
				margin: '1rem',
			} }
		>
			<Notice
				status="warning"
				isDismissible={ false }
				spokenMessage={ __(
					'There was an error loading the events.',
					'simple-history'
				) }
			>
				<VStack spacing={ 2 }>
					{ /*
					 * Children of VStack must stay flat — it clones each child
					 * to apply spacing, and a React fragment here crashes the
					 * whole admin page instead of rendering this notice.
					 */ }
					<Text as="p">
						{ databaseErrorMessage
							? __(
									'There was an error loading the events. The database reported:',
									'simple-history'
							  )
							: __(
									'There was an error loading the events.',
									'simple-history'
							  ) }
					</Text>

					{ databaseErrorMessage ? (
						<pre
							style={ {
								whiteSpace: 'pre-wrap',
								margin: 0,
							} }
						>
							{ databaseErrorMessage }
						</pre>
					) : null }

					<Text as="p">
						{ databaseErrorMessage
							? __(
									'Reloading will not fix this. The database table holding the history needs attention — your web host can help, or send them the error above.',
									'simple-history'
							  )
							: advice }
					</Text>

					{ databaseErrorMessage ? null : (
						<Text as="p">
							<Button
								variant="secondary"
								isBusy={ eventsIsLoading }
								// Not "disabled", so that focus stays here.
								aria-disabled={ eventsIsLoading }
								onClick={ handleClick }
							>
								{ onRetry
									? __( 'Try again', 'simple-history' )
									: __( 'Reload page', 'simple-history' ) }
							</Button>
						</Text>
					) }

					<details>
						<summary>
							{ __( 'View error details', 'simple-history' ) }
						</summary>

						<Text
							as="pre"
							style={ {
								padding: '1rem',
							} }
						>
							{ JSON.stringify(
								eventsLoadingErrorDetails,
								null,
								2
							) }
						</Text>

						<Text as="p">
							<ExternalLink href={ supportURL }>
								{ __(
									'Look up this error on simple-history.com',
									'simple-history'
								) }
							</ExternalLink>
						</Text>

						<Text variant="muted" as="p">
							{ __(
								'The link sends the error above to simple-history.com. Check first that it has no personal or sensitive information.',
								'simple-history'
							) }
						</Text>
					</details>
				</VStack>
			</Notice>
		</div>
	);
}
