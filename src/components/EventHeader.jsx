import { EventDate } from './EventDate';
import { EventInitiatorName } from './EventInitiatorName';
import { EventIPAddresses } from './EventIPAddresses';
import { EventVia } from './EventVia';
import { EventAIOrigin } from './EventAIOrigin';
import { EventBackfilledIndicator } from './EventBackfilledIndicator';
import { EventNetworkFallbackIndicator } from './EventNetworkFallbackIndicator';

/**
 * Outputs event "meta": name of the event initiator (who), the date, and the via text (if any).
 *
 * @param {Object} props
 * @param {Object} props.leading Optional node placed before everything else.
 *                               The compact row puts its avatar here, since it
 *                               has no left column to put it in.
 */
export function EventHeader( props ) {
	const { event, eventVariant, isSurroundingEventsMode, leading } = props;

	return (
		<div className="SimpleHistoryLogitem__header">
			{ leading }

			{ isSurroundingEventsMode && (
				<span className="SimpleHistoryLogitem__eventId">
					#{ event.id }
				</span>
			) }

			<EventInitiatorName event={ event } eventVariant={ eventVariant } />

			<EventAIOrigin event={ event } />

			<EventDate event={ event } eventVariant={ eventVariant } />

			<EventIPAddresses event={ event } eventVariant={ eventVariant } />

			<EventVia event={ event } />
			<EventBackfilledIndicator event={ event } />
			<EventNetworkFallbackIndicator event={ event } />
		</div>
	);
}
