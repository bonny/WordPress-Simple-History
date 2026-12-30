import { BaseControl, Button, DatePicker } from '@wordpress/components';
import { useInstanceId } from '@wordpress/compose';
import { getSettings as getDateSettings } from '@wordpress/date';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { getMonthLabel } from '../active-filters';
import { getPeriodAsRange, toUtcYmd } from '../functions';
import { Choice, Footer } from './FilterEditor';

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
 * Two calendars, for the first and the last date.
 *
 * @param {Object}   props
 * @param {Object}   props.filters  Filters in use.
 * @param {Function} props.onChange Called with the filters to change.
 */
function Calendars( { filters, onChange } ) {
	const { from, to } = filters;

	// The other date follows when a range would end before it starts.
	const handleFromChange = ( date ) =>
		onChange( {
			from: date,
			...( toUtcYmd( date ) > toUtcYmd( to ) ? { to: date } : {} ),
		} );

	const handleToChange = ( date ) =>
		onChange( {
			to: date,
			...( toUtcYmd( date ) < toUtcYmd( from ) ? { from: date } : {} ),
		} );

	const renderCalendar = ( label, date, onDateChange ) => (
		<div
			className="SimpleHistory-dateRange__calendar"
			role="group"
			aria-label={ label }
		>
			<BaseControl.VisualLabel>{ label }</BaseControl.VisualLabel>
			<DatePicker
				startOfWeek={ getDateSettings().l10n.startOfWeek }
				onChange={ ( value ) => onDateChange( toUtcDate( value ) ) }
				currentDate={ `${ toUtcYmd( date ) }T00:00:00` }
				isInvalidDate={ isInvalidDate }
			/>
		</div>
	);

	return (
		<div className="SimpleHistory-dateRange__calendars">
			{ renderCalendar(
				__( 'From date', 'simple-history' ),
				from,
				handleFromChange
			) }
			{ renderCalendar(
				__( 'To date', 'simple-history' ),
				to,
				handleToChange
			) }
		</div>
	);
}

/**
 * Editor for the date filter: a list of periods and months, or two calendars
 * for a range of its own. Changes are used at once.
 *
 * @param {Object}      props
 * @param {string}      props.title            Name of the filter.
 * @param {Object}      props.filters          Filters in use.
 * @param {Object|null} props.searchOptions    Response from /search-options.
 * @param {Array}       props.dateOptionGroups Groups of dates to choose from.
 * @param {number|null} props.eventsCount      Number of matching events, or null while they load.
 * @param {boolean}     props.hasLoadingError  Whether the events could not be loaded.
 * @param {Function}    props.onChange         Called with the filters to change and the filter to go on editing.
 * @param {Function}    props.onDone           Called when done, with the filters still to change, if any.
 */
export function DateEditor( {
	title,
	filters,
	searchOptions,
	dateOptionGroups,
	eventsCount,
	hasLoadingError,
	onChange,
	onDone,
} ) {
	const inputName = useInstanceId( DateEditor, 'SimpleHistory-dateEditor' );
	const [ isRange, setIsRange ] = useState( filters.date === 'customRange' );
	const contentRef = useRef( null );
	const hasSwitchedRef = useRef( false );

	// The button that had focus is gone when switching to and from the calendars.
	useEffect( () => {
		if ( ! hasSwitchedRef.current ) {
			return;
		}

		hasSwitchedRef.current = false;

		const find = ( selector ) =>
			contentRef.current?.querySelector( selector );

		( find( 'input:checked' ) ?? find( 'input, button' ) )?.focus();
	}, [ isRange ] );

	const switchTo = ( nextIsRange ) => {
		hasSwitchedRef.current = true;
		setIsRange( nextIsRange );
	};

	const handleRangeClick = () => {
		switchTo( true );

		if ( filters.date !== 'customRange' ) {
			// The same days as before, until another day is picked.
			onChange(
				{ date: 'customRange', ...getPeriodAsRange( filters.date ) },
				'date'
			);
		}
	};

	// Enter chooses the date in focus, and is done.
	const handleListKeyDown = ( event ) => {
		if ( event.key !== 'Enter' || event.target.type !== 'radio' ) {
			return;
		}

		event.preventDefault();

		const { value } = event.target;

		onDone( value === filters.date ? undefined : { date: value } );
	};

	// A month from an older link can be missing from the list.
	const [ initialDate ] = useState( filters.date );
	const isInitialDateMissing = ! dateOptionGroups.some( ( { options } ) =>
		options.some( ( { value } ) => value === initialDate )
	);
	const missingMonthLabel =
		isInitialDateMissing && getMonthLabel( initialDate );

	const groups = dateOptionGroups
		.map( ( { label, options } ) => ( {
			label,
			options: options.filter( ( { value } ) => value !== 'allDates' ),
		} ) )
		.filter( ( { options } ) => options.length > 0 );

	if ( missingMonthLabel ) {
		const months = groups.find( ( { options } ) =>
			options[ 0 ].value.startsWith( 'month:' )
		);
		const option = { label: missingMonthLabel, value: initialDate };

		if ( months ) {
			months.options.push( option );
		} else {
			groups.push( {
				label: __( 'Months', 'simple-history' ),
				options: [ option ],
			} );
		}
	}

	return (
		<div
			className={ `SimpleHistory-dateEditor${
				isRange ? ' is-range' : ''
			}` }
			ref={ contentRef }
		>
			<div className="SimpleHistory-filterEditor__header">
				<p className="SimpleHistory-filterEditor__title">{ title }</p>
			</div>

			{ searchOptions?.dates.daysToShow > 0 && (
				<p className="SimpleHistory-filterEditor__help">
					{ __(
						'This log is very large, so only the latest days are shown at first. Searching all dates can be slow.',
						'simple-history'
					) }
				</p>
			) }

			{ isRange ? (
				<Calendars
					filters={ filters }
					onChange={ ( changes ) =>
						onChange( { date: 'customRange', ...changes }, 'date' )
					}
				/>
			) : (
				// Only for Enter on the radio buttons inside.
				// eslint-disable-next-line jsx-a11y/no-static-element-interactions
				<div
					className="SimpleHistory-filterEditor__options"
					onKeyDown={ handleListKeyDown }
				>
					{ groups.map( ( { label, options } ) => (
						<fieldset
							key={ label }
							className="SimpleHistory-dateEditor__group"
						>
							<legend>{ label }</legend>
							{ options.map( ( option ) => (
								<Choice
									key={ option.value }
									type="radio"
									name={ inputName }
									value={ option.value }
									label={ option.label }
									checked={ filters.date === option.value }
									onChange={ () =>
										onChange(
											{ date: option.value },
											'date'
										)
									}
								/>
							) ) }
						</fieldset>
					) ) }
				</div>
			) }

			<div className="SimpleHistory-dateEditor__switch">
				{ isRange ? (
					<Button variant="link" onClick={ () => switchTo( false ) }>
						{ __( 'Choose a period or month', 'simple-history' ) }
					</Button>
				) : (
					<Button variant="link" onClick={ handleRangeClick }>
						{ __( 'Custom range…', 'simple-history' ) }
					</Button>
				) }
			</div>

			<Footer
				eventsCount={ eventsCount }
				hasLoadingError={ hasLoadingError }
				onDone={ onDone }
			/>
		</div>
	);
}
