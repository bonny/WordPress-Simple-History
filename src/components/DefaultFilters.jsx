import { speak } from '@wordpress/a11y';
import {
	__experimentalInputControl as InputControl,
	__experimentalInputControlPrefixWrapper as InputControlPrefixWrapper,
} from '@wordpress/components';
import { useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Icon, search } from '@wordpress/icons';
import { getCountText } from './FilterEditor';

/**
 * The search field.
 *
 * @param {Object} props
 */
export function DefaultFilters( props ) {
	const {
		searchText,
		setSearchText,
		onReload,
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

	// Many press Enter to search. It also loads the events again, but only
	// once when the key is held down.
	const handleSearchKeyDown = ( event ) => {
		if (
			event.key === 'Enter' &&
			! event.repeat &&
			! event.nativeEvent.isComposing
		) {
			onReload();
		}
	};

	return (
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
						title={ __( 'Press / to search', 'simple-history' ) }
						aria-hidden="true"
					>
						/
					</kbd>
				}
				__next40pxDefaultSize
				className="SimpleHistory-filters__searchControl"
			/>

			{ children }
		</div>
	);
}
