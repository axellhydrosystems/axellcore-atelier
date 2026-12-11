/**
 * Regulation page (includes/class-regulation.php).
 *
 * - "Close" is a link to the Atelier page. With JavaScript it first tries to
 *   close the tab: browsers allow it for a tab opened by script or holding a
 *   single history entry (a new tab opened from the landing). If the tab is
 *   still open, the link is followed.
 */
import { store, getElement } from '@wordpress/interactivity';

store( 'axell/regulation-page', {
	actions: {
		close( event: MouseEvent ) {
			if (
				event.defaultPrevented ||
				event.button !== 0 ||
				event.metaKey ||
				event.ctrlKey ||
				event.shiftKey ||
				event.altKey
			) {
				return;
			}
			const { ref } = getElement();
			const href = ref instanceof HTMLAnchorElement ? ref.href : '';
			event.preventDefault();
			window.close();
			// Still open: closing was not allowed.
			window.setTimeout( () => {
				if ( ! window.closed && href ) {
					window.location.assign( href );
				}
			}, 100 );
		},
	},
} );
