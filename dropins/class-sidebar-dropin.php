<?php

namespace Simple_History\Dropins;

use Simple_History\Helpers;

/**
 * Dropin Name: Sidebar
 * Drop Description: Outputs HTML and filters for a sidebar
 * Dropin URI: https://simple-history.com/
 * Author: Pär Thernström
 */
class Sidebar_Dropin extends Dropin {
	/** @inheritdoc */
	public function loaded() {
		add_action( 'simple_history/history_page/after_gui', array( $this, 'output_sidebar_html' ) );
		add_action( 'simple_history/dropin/sidebar/sidebar_html', array( $this, 'default_sidebar_contents' ), 100 );
	}

	/**
	 * Output default sidebar contents:
	 * - Review box
	 * - Support box
	 */
	public function default_sidebar_contents() {
		// Hide sidebar boxes if promo boxes should not be shown.
		if ( ! Helpers::show_promo_boxes() ) {
			return;
		}

		// One box for help and reviews: where to ask, and how to give back.
		$box_help = sprintf(
			'
			<div class="postbox sh-SidebarCard">
				<div class="sh-SidebarCard-header"><h2 class="sh-SidebarCard-title">%1$s</h2></div>
				<div class="inside">
					<p>%2$s</p>
					<p>%3$s</p>
				</div>
			</div>
			',
			esc_html_x( 'Help and feedback', 'Sidebar box', 'simple-history' ),
			sprintf(
				// translators: 1 is a link to the support forum.
				_x( 'Questions or problems? <a href="%1$s">Ask in the support forum</a>.', 'Sidebar box', 'simple-history' ),
				'https://wordpress.org/support/plugin/simple-history/'
			),
			sprintf(
				// translators: 1 is a link to the review page.
				_x( 'If Simple History is useful to you, <a href="%1$s">a review on WordPress.org</a> helps others find it.', 'Sidebar box', 'simple-history' ),
				'https://wordpress.org/support/plugin/simple-history/reviews/'
			)
		);

		// The review box, key "boxReview", is now part of this one. It keeps the
		// old "boxSupport" key, so code that removes it by key still works.
		$arrBoxes = array(
			'boxSupport' => $box_help,
		);

		/**
		 * Filter the default boxes to output in the sidebar
		 *
		 * @since 2.0.17
		 *
		 * @param array $arrBoxes array with boxes to output. Check the key to determine which box is which.
		 */
		$arrBoxes = apply_filters( 'simple_history/SidebarDropin/default_sidebar_boxes', $arrBoxes );

		echo implode( '', $arrBoxes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Output the outline for the sidebar
	 * Plugins and dropins simple use the filters to output contents to the sidebar
	 * Example HTML code to generate meta box:
	 *
	 *  <div class="postbox sh-SidebarCard">
	 *      <div class="sh-SidebarCard-header"><h2 class="sh-SidebarCard-title">Title</h2></div>
	 *      <div class="inside">
	 *          <p>Lorem ipsum dolor sit amet, consectetur adipiscing elit.</p>
	 *      </div>
	 *  </div>
	 */
	public function output_sidebar_html() {
		?>
		<aside class="SimpleHistory__pageSidebar" aria-label="<?php esc_attr_e( 'Event log sidebar', 'simple-history' ); ?>">

			<div class="metabox-holder">
				<?php
				/**
				 * Allows to output HTML in sidebar
				 *
				 * @since 2.0.16
				 */
				do_action( 'simple_history/dropin/sidebar/sidebar_html' );
				?>
			</div>

		</aside>
		<?php
	}
}
