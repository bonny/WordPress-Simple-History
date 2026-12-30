import {
	Button,
	Icon,
	__experimentalText as Text,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * What to try when no events match, for what is in use.
 *
 * @param {Object}  props
 * @param {boolean} props.hasSearch    Whether there is a search text.
 * @param {boolean} props.isOnlySearch Whether there are no filters to clear.
 * @param {boolean} props.isAllDates   Whether events from all dates are shown.
 * @return {string} Text.
 */
function getAdvice( { hasSearch, isOnlySearch, isAllDates } ) {
	if ( ! hasSearch && ! isOnlySearch ) {
		return isAllDates
			? __( 'Change or remove a filter.', 'simple-history' )
			: __(
					'Change or remove a filter, or try a longer date range.',
					'simple-history'
			  );
	}

	if ( hasSearch && isOnlySearch ) {
		return isAllDates
			? __( 'Change the search text.', 'simple-history' )
			: __(
					'Change the search text, or try a longer date range.',
					'simple-history'
			  );
	}

	return isAllDates
		? __( 'Change the search text or the filters.', 'simple-history' )
		: __(
				'Change the search text or the filters, or try a longer date range.',
				'simple-history'
		  );
}

export function FetchEventsNoResultsMessage( props ) {
	const {
		eventsIsLoading,
		events,
		onClearFilters,
		hasErrors = false,
		hasSearch = false,
		isAllDates = false,
		isOnlySearch = false,
	} = props;

	// A failed request is not "no results": the error notice rendered next
	// to this component already explains why nothing is showing.
	if ( eventsIsLoading || hasErrors ) {
		return null;
	}

	if ( events.length && events.length > 0 ) {
		return null;
	}

	// "Search" icon (plain magnifying glass).
	// https://fonts.google.com/icons?selected=Material+Symbols+Outlined:search
	const icon = (
		<svg
			xmlns="http://www.w3.org/2000/svg"
			height="24px"
			viewBox="0 -960 960 960"
			width="24px"
		>
			<path d="M784-120 532-372q-30 24-69 38t-83 14q-109 0-184.5-75.5T120-580q0-109 75.5-184.5T380-840q109 0 184.5 75.5T640-580q0 44-14 83t-38 69l252 252-56 56ZM380-400q75 0 127.5-52.5T560-580q0-75-52.5-127.5T380-760q-75 0-127.5 52.5T200-580q0 75 52.5 127.5T380-400Z" />
		</svg>
	);

	const containerStyles = {
		margin: '1.5rem 0 2rem 1.5rem',
		display: 'flex',
		flexDirection: 'row',
		alignItems: 'flex-start',
		gap: '0.75rem',
	};

	return (
		<div style={ containerStyles } role="status" aria-live="polite">
			<Icon
				icon={ icon }
				fill="var(--sh-color-gray-3)"
				size={ 32 }
				style={ { flexShrink: 0, marginTop: '2px' } }
			/>

			<div>
				<Text
					as="p"
					style={ {
						fontSize: '1rem',
						fontWeight: '600',
						marginBlock: '0 .25rem',
						color: 'var(--sh-color-gray-3)',
					} }
				>
					{ __( 'No matching events', 'simple-history' ) }
				</Text>

				<Text
					as="p"
					style={ {
						fontSize: '0.9rem',
						fontWeight: '400',
						marginBlock: '.25rem',
						color: 'var(--sh-color-gray-3)',
					} }
				>
					{ getAdvice( { hasSearch, isOnlySearch, isAllDates } ) }
				</Text>

				{ onClearFilters && (
					<Button
						variant="secondary"
						onClick={ onClearFilters }
						style={ { marginTop: '0.5rem' } }
					>
						{ isOnlySearch
							? __( 'Clear search', 'simple-history' )
							: __( 'Clear filters', 'simple-history' ) }
					</Button>
				) }
			</div>
		</div>
	);
}
