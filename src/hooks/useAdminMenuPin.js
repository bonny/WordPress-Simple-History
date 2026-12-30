import { useEffect } from '@wordpress/element';

/**
 * Keep WordPress up to date on whether the admin menu fits beside the log.
 *
 * WordPress measures the page once, when it has loaded. If the admin menu is
 * shorter than the page, it is detached from the page while scrolling. The log
 * is often tall at that moment, because of the loading placeholders, and then
 * gets shorter than the menu. WordPress would still detach the menu, which was
 * what kept the page tall, so the page shrinks and jumps to the top.
 *
 * WordPress is only told when the answer changes, not on every new height,
 * since it moves the menu when it measures again.
 */
export function useAdminMenuPin() {
	useEffect( () => {
		const page = document.getElementById( 'wpwrap' );
		const menu = document.getElementById( 'adminmenuwrap' );

		if ( ! page || ! menu || ! window.ResizeObserver ) {
			return;
		}

		let couldPin = null;

		const observer = new window.ResizeObserver( () => {
			const adminBarHeight =
				document.getElementById( 'wpadminbar' )?.offsetHeight ?? 0;

			// Same rule as pinMenu() in WordPress' common.js.
			const canPin =
				menu.offsetHeight + adminBarHeight + 20 <= page.offsetHeight;

			if ( canPin === couldPin ) {
				return;
			}

			couldPin = canPin;
			document.dispatchEvent( new window.Event( 'wp-pin-menu' ) );
		} );

		observer.observe( page );

		return () => observer.disconnect();
	}, [] );
}
