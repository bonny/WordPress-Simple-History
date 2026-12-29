import {
	BaseControl,
	Button,
	DatePicker,
	Popover,
} from '@wordpress/components';
import { getSettings as getDateSettings } from '@wordpress/date';
import { __ } from '@wordpress/i18n';
import { getCountText } from './FilterEditor';

// Future dates are invalid.
const isInvalidDate = ( date ) => date > new Date();

// The picked day at UTC midnight.
const toUtcDate = ( value ) => {
	const date = new Date( value );

	return new Date(
		Date.UTC( date.getFullYear(), date.getMonth(), date.getDate() )
	);
};

/**
 * Small window under the date menu, to choose the first and last date.
 * Changes are used at once.
 *
 * @param {Object}      props
 * @param {Element}     props.anchor          Element to open under.
 * @param {Date|string} props.from            First date.
 * @param {Date|string} props.to              Last date.
 * @param {Function}    props.onChangeFrom    Called with the new first date.
 * @param {Function}    props.onChangeTo      Called with the new last date.
 * @param {number|null} props.eventsCount     Number of matching events, or null while they load.
 * @param {boolean}     props.hasLoadingError Whether the events could not be loaded.
 * @param {Function}    props.onClose         Called when closed from inside.
 * @param {Function}    props.onFocusOutside  Called when something else on the page is used.
 */
export function DateRangePopover( {
	anchor,
	from,
	to,
	onChangeFrom,
	onChangeTo,
	eventsCount,
	hasLoadingError,
	onClose,
	onFocusOutside,
} ) {
	const renderCalendar = ( label, date, onChange ) => (
		<div
			className="SimpleHistory-dateRange__calendar"
			role="group"
			aria-label={ label }
		>
			<BaseControl.VisualLabel>{ label }</BaseControl.VisualLabel>
			<DatePicker
				startOfWeek={ getDateSettings().l10n.startOfWeek }
				onChange={ ( value ) => onChange( toUtcDate( value ) ) }
				currentDate={ date }
				isInvalidDate={ isInvalidDate }
			/>
		</div>
	);

	return (
		<Popover
			anchor={ anchor }
			placement="bottom-start"
			offset={ 4 }
			flip={ false }
			shift
			animate={ false }
			role="dialog"
			aria-label={ __( 'Custom date range', 'simple-history' ) }
			className="SimpleHistory-filterPopover SimpleHistory-dateRangePopover"
			onClose={ onClose }
			onFocusOutside={ onFocusOutside }
		>
			<div className="SimpleHistory-dateRange">
				<div className="SimpleHistory-dateRange__calendars">
					{ renderCalendar(
						__( 'From date', 'simple-history' ),
						from,
						onChangeFrom
					) }
					{ renderCalendar(
						__( 'To date', 'simple-history' ),
						to,
						onChangeTo
					) }
				</div>
				<div className="SimpleHistory-filterEditor__footer">
					<span role="status">
						{ getCountText( eventsCount, hasLoadingError ) }
					</span>
					<Button variant="secondary" onClick={ onClose }>
						{ __( 'Done', 'simple-history' ) }
					</Button>
				</div>
			</div>
		</Popover>
	);
}
