import { ExternalLink } from '@wordpress/components';
import { createInterpolateElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { getTrackingUrl } from '../functions';
import { useEventsSettings } from './EventsSettingsContext';

/**
 * Says that the list has ended, and where older events can be.
 *
 * A date filter can hide older events that are in the log, so Premium, which
 * keeps events for longer, is only suggested when all dates are shown.
 *
 * @param {Object}  props
 * @param {boolean} props.hasActiveFilters Whether any filter or search text is in use.
 * @param {boolean} props.isAllDates       Whether events from all dates are shown.
 * @return {JSX.Element} Hint element.
 */
export function EndOfResultsHint( { hasActiveFilters, isAllDates } ) {
	const { hasPremiumAddOn } = useEventsSettings();

	let endText = __( "You've reached the end of the log.", 'simple-history' );

	if ( ! isAllDates ) {
		endText = __( 'No more matching events.', 'simple-history' );
	} else if ( hasActiveFilters ) {
		endText = __(
			'No more matching events. Change the filters or the search text if something is missing.',
			'simple-history'
		);
	}

	return (
		<div className="sh-EndOfResultsHint">
			<p className="sh-EndOfResultsHint__line">{ endText }</p>

			{ ! isAllDates && (
				<p className="sh-EndOfResultsHint__line">
					{ __(
						'Looking for older events? Remove or change the date filter.',
						'simple-history'
					) }
				</p>
			) }

			{ isAllDates && ! hasPremiumAddOn && (
				<p className="sh-EndOfResultsHint__line">
					{ createInterpolateElement(
						__(
							'Looking for older events? <a>Simple History Premium</a> stores events for longer.',
							'simple-history'
						),
						{
							a: (
								<ExternalLink
									href={ getTrackingUrl(
										'https://simple-history.com/add-ons/premium/',
										'premium_events_endofresults'
									) }
								/>
							),
						}
					) }
				</p>
			) }
		</div>
	);
}
