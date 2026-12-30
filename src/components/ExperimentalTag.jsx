import { cloneElement, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { science } from '../icons';

/**
 * The small "Experimental" tag shown next to experimental features.
 *
 * Same markup and class as Helpers::get_experimental_tag_html() in PHP, so
 * the tag looks the same everywhere. Styles in css/experimental-tag.css.
 *
 * @param {Object}  props
 * @param {string}  [props.href]    Link to the experimental features setting. Without it the tag is plain text.
 * @param {boolean} [props.compact] Show only the icon until the tag is pointed at or focused. It then grows over what is after it.
 * @return {JSX.Element} The tag.
 */
export function ExperimentalTag( { href, compact = false } ) {
	// Esc closes the open tag, as it can cover something (WCAG 1.4.13). It can
	// be open without focus, so the key is listened for on the whole page.
	const [ isOpen, setIsOpen ] = useState( false );
	const [ isDismissed, setIsDismissed ] = useState( false );

	useEffect( () => {
		if ( ! isOpen ) {
			return;
		}

		const handleKeyDown = ( event ) => {
			if ( event.key === 'Escape' ) {
				setIsDismissed( true );
			}
		};

		document.addEventListener( 'keydown', handleKeyDown );

		return () => document.removeEventListener( 'keydown', handleKeyDown );
	}, [ isOpen ] );

	const open = () => {
		setIsOpen( true );
		setIsDismissed( false );
	};
	const close = () => setIsOpen( false );
	const openHandlers = compact && {
		onMouseEnter: open,
		onMouseLeave: close,
		onFocus: open,
		onBlur: close,
	};

	const icon = cloneElement( science, {
		className: 'sh-ExperimentalTag-icon',
		'aria-hidden': true,
		focusable: false,
	} );

	const label = __( 'Experimental', 'simple-history' );

	const className = compact
		? `sh-ExperimentalTagCompact${ isDismissed ? ' is-dismissed' : '' }`
		: 'sh-ExperimentalTag';

	const content = compact ? (
		<span className="sh-ExperimentalTag">
			{ icon }
			<span className="sh-ExperimentalTag-label">{ label }</span>
		</span>
	) : (
		<>
			{ icon }
			{ label }
		</>
	);

	if ( ! href ) {
		return (
			<span className={ className } { ...openHandlers }>
				{ content }
			</span>
		);
	}

	return (
		<a className={ className } href={ href } { ...openHandlers }>
			{ content }
			<span className="screen-reader-text">
				{ __( ': about experimental features', 'simple-history' ) }
			</span>
		</a>
	);
}
