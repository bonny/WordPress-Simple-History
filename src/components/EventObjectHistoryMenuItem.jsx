import { MenuItem } from '@wordpress/components';
import { search } from '@wordpress/icons';

/**
 * Menu item that opens the log filtered to the object the event is about,
 * for example "Show all events for this page".
 *
 * The server decides which events get one and builds both the URL and the
 * label (see Logger::get_object_history_link()), so this renders nothing
 * when the event has no `object_history_link`.
 *
 * The log reads its filters from the URL only on page load, so this
 * navigates like the other "find similar events" items do.
 *
 * @param {Object} props
 * @param {Object} props.event The event object
 */
export function EventObjectHistoryMenuItem( { event } ) {
	const link = event?.object_history_link;

	if ( ! link?.url || ! link?.label ) {
		return null;
	}

	return (
		<MenuItem
			icon={ search }
			onClick={ () => {
				window.location.href = link.url;
			} }
		>
			{ link.label }
		</MenuItem>
	);
}
