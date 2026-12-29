import { speak } from '@wordpress/a11y';
import {
	SelectControl,
	__experimentalInputControl as InputControl,
	__experimentalInputControlPrefixWrapper as InputControlPrefixWrapper,
} from '@wordpress/components';
import { Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Icon, search } from '@wordpress/icons';
import { toDay } from '../active-filters';
import { makeRoomBelow } from '../functions';
import { DateRangePopover } from './DateRangePopover';
import { getCountText } from './FilterEditor';

// Choice in the date menu that opens the window with the dates.
const CHANGE_RANGE = 'changeCustomRange';

export function DefaultFilters( props ) {
	const {
		dateOptionGroups,
		selectedDateOption,
		setSelectedDateOption,
		searchText,
		setSearchText,
		selectedCustomDateFrom,
		setSelectedCustomDateFrom,
		selectedCustomDateTo,
		setSelectedCustomDateTo,
		onReload,
		dateText,
		matchingEventsCount,
		hasLoadingError,
		children,
	} = props;

	const searchInputRef = useRef( null );
	const previousFocusRef = useRef( null );
	const focusedViaShortcutRef = useRef( false );

	// "/" focuses the search input, Escape restores focus to the previous element.
	useEffect( () => {
		function handleKeyDown( event ) {
			if ( event.key === 'Escape' ) {
				if ( document.activeElement === searchInputRef.current ) {
					if (
						focusedViaShortcutRef.current &&
						previousFocusRef.current &&
						previousFocusRef.current !== document.body
					) {
						previousFocusRef.current.focus();
					} else {
						searchInputRef.current.blur();
					}
					previousFocusRef.current = null;
					focusedViaShortcutRef.current = false;
				}
				return;
			}

			if ( event.key !== '/' ) {
				return;
			}

			const tag = event.target.tagName;
			if (
				tag === 'INPUT' ||
				tag === 'TEXTAREA' ||
				tag === 'SELECT' ||
				event.target.isContentEditable
			) {
				return;
			}

			event.preventDefault();
			previousFocusRef.current = document.activeElement;
			focusedViaShortcutRef.current = true;
			searchInputRef.current?.focus();
		}

		// Once the user leaves the search input (tab, click elsewhere),
		// the shortcut context is over — clear the return point.
		function handleFocusOut( event ) {
			if ( event.target === searchInputRef.current ) {
				previousFocusRef.current = null;
				focusedViaShortcutRef.current = false;
			}
		}

		document.addEventListener( 'keydown', handleKeyDown );
		document.addEventListener( 'focusout', handleFocusOut );
		return () => {
			document.removeEventListener( 'keydown', handleKeyDown );
			document.removeEventListener( 'focusout', handleFocusOut );
		};
	}, [] );

	// The other date follows when a range would end before it starts.
	const handleFromChange = ( date ) => {
		setSelectedCustomDateFrom( date );

		if ( toDay( date ) > toDay( selectedCustomDateTo ) ) {
			setSelectedCustomDateTo( date );
		}
	};

	const handleToChange = ( date ) => {
		setSelectedCustomDateTo( date );

		if ( toDay( date ) < toDay( selectedCustomDateFrom ) ) {
			setSelectedCustomDateFrom( date );
		}
	};

	// The log is searched while typing, so tell screen readers when it is done.
	const isChangedRef = useRef( false );

	useEffect( () => {
		if (
			! isChangedRef.current ||
			( matchingEventsCount === null && ! hasLoadingError )
		) {
			return;
		}

		isChangedRef.current = false;
		speak( getCountText( matchingEventsCount, hasLoadingError ) );
	}, [ matchingEventsCount, hasLoadingError ] );

	// Many press Enter to search. It also loads the events again.
	const handleSearchKeyDown = ( event ) => {
		if ( event.key === 'Enter' && ! event.nativeEvent.isComposing ) {
			onReload();
		}
	};

	const dateSelectRef = useRef( null );
	const [ isRangeOpen, setIsRangeOpen ] = useState( false );
	const isCustomRange = selectedDateOption === 'customRange';

	const handleDateChange = ( value ) => {
		if ( value !== CHANGE_RANGE && value !== 'customRange' ) {
			isChangedRef.current = true;
			setSelectedDateOption( value );
			setIsRangeOpen( false );
			return;
		}

		setSelectedDateOption( 'customRange' );
		makeRoomBelow( dateSelectRef.current );
		setIsRangeOpen( true );
	};

	const handleRangeClose = () => {
		setIsRangeOpen( false );
		dateSelectRef.current?.focus();
	};

	// Choosing the same thing again in a menu does nothing, so a range in use
	// is shown with its dates, and has a choice of its own to change them.
	const renderOption = ( { value, label } ) =>
		value === 'customRange' && isCustomRange ? (
			<Fragment key={ value }>
				<option value={ value }>{ dateText }</option>
				<option value={ CHANGE_RANGE }>
					{ __( 'Change dates…', 'simple-history' ) }
				</option>
			</Fragment>
		) : (
			<option key={ value } value={ value }>
				{ label }
			</option>
		);

	return (
		<>
			<div className="SimpleHistory-filters__defaultRow">
				<InputControl
					ref={ searchInputRef }
					type="search"
					value={ searchText }
					onChange={ ( value ) => {
						isChangedRef.current = true;
						setSearchText( value || '' );
					} }
					onKeyDown={ handleSearchKeyDown }
					placeholder={ __( 'Search events', 'simple-history' ) }
					aria-label={ __( 'Search events', 'simple-history' ) }
					prefix={
						<InputControlPrefixWrapper>
							<Icon
								icon={ search }
								size={ 20 }
								style={ { color: '#646970' } }
							/>
						</InputControlPrefixWrapper>
					}
					suffix={
						<kbd
							className="SimpleHistory-filters__searchShortcut"
							title={ __(
								'Press / to search',
								'simple-history'
							) }
							aria-hidden="true"
						>
							/
						</kbd>
					}
					__next40pxDefaultSize
					className="SimpleHistory-filters__searchControl"
				/>

				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					value={ selectedDateOption }
					onChange={ handleDateChange }
					ref={ dateSelectRef }
					aria-label={ __( 'Dates', 'simple-history' ) }
					className="SimpleHistory-filters__dateSelect"
				>
					{ dateOptionGroups.map( ( group, groupIndex ) => {
						const groupKey =
							group.label || `__ungrouped_${ groupIndex }`;
						const options = group.options.map( renderOption );

						if ( ! group.label ) {
							return (
								<Fragment key={ groupKey }>
									{ options }
								</Fragment>
							);
						}

						return (
							<optgroup key={ groupKey } label={ group.label }>
								{ options }
							</optgroup>
						);
					} ) }
				</SelectControl>

				{ children }
			</div>

			{ isRangeOpen && isCustomRange && (
				<DateRangePopover
					anchor={ dateSelectRef.current }
					from={ selectedCustomDateFrom }
					to={ selectedCustomDateTo }
					onChangeFrom={ handleFromChange }
					onChangeTo={ handleToChange }
					eventsCount={ matchingEventsCount }
					hasLoadingError={ hasLoadingError }
					onClose={ handleRangeClose }
					onFocusOutside={ () => setIsRangeOpen( false ) }
				/>
			) }
		</>
	);
}
