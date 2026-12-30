import { cloneElement } from '@wordpress/element';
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
 * @param {boolean} [props.compact] Show only the icon until the tag is pointed at or focused. It then grows over what is before it, so it can be last in a row.
 * @return {JSX.Element} The tag.
 */
export function ExperimentalTag( { href, compact = false } ) {
	const icon = cloneElement( science, {
		className: 'sh-ExperimentalTag-icon',
		'aria-hidden': true,
		focusable: false,
	} );

	const label = __( 'Experimental', 'simple-history' );

	const className = compact
		? 'sh-ExperimentalTagCompact sh-ExperimentalTagCompact--growToStart'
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
		return <span className={ className }>{ content }</span>;
	}

	return (
		<a className={ className } href={ href }>
			{ content }
			<span className="screen-reader-text">
				{ __( ': about experimental features', 'simple-history' ) }
			</span>
		</a>
	);
}
