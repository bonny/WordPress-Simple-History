import { cloneElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { science } from '../icons';

/**
 * The small "Experimental" tag shown next to experimental features.
 *
 * Same markup and class as Helpers::get_experimental_tag_html() in PHP, so
 * the tag looks the same everywhere. Styles in css/experimental-tag.css.
 *
 * @param {Object} props
 * @param {string} [props.href] Link to the experimental features setting. Without it the tag is plain text.
 * @return {JSX.Element} The tag.
 */
export function ExperimentalTag( { href } ) {
	const icon = cloneElement( science, {
		className: 'sh-ExperimentalTag-icon',
		'aria-hidden': true,
		focusable: false,
	} );

	const label = __( 'Experimental', 'simple-history' );

	if ( ! href ) {
		return (
			<span className="sh-ExperimentalTag">
				{ icon }
				{ label }
			</span>
		);
	}

	return (
		<a className="sh-ExperimentalTag" href={ href }>
			{ icon }
			{ label }
			<span className="screen-reader-text">
				{ __( ': about experimental features', 'simple-history' ) }
			</span>
		</a>
	);
}
