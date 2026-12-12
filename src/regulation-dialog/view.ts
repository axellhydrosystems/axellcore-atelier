/**
 * Regulation dialog (render.php).
 *
 * A click on a regulation link (class aa-regulation-link, or any link to the
 * regulation page's address) anywhere on the page opens the dialog instead of following the link; a modified or middle
 * click still opens the page in a new tab, and without JavaScript the link
 * opens it. The article is fetched once from the REST route and put in a
 * shadow root with the regulation's stylesheets, as a web document
 * (linear.css: one column, a compact cover).
 *
 * Links to the dialog: #regulamento (the page's slug, state.hash) opens it
 * where the landing is; #adesao/regulamento scrolls to the element with the
 * id adesao first. Opening from a link adds the regulation to the hash
 * (#adesao -> #adesao/regulamento); closing drops it again.
 */
import { store, getElement } from '@wordpress/interactivity';

interface State {
	restUrl: string;
	hash: string;
	pageUrl: string;
	cssUrls: string[];
	loading: boolean;
	error: boolean;
}

const LINK = 'a.aa-regulation-link';

/**
 * Whether a link points at the regulation page (its own address, with or
 * without the trailing slash; not /pdf/ or /md).
 *
 * @param link Link to test.
 */
function isPageLink( link: HTMLAnchorElement ): boolean {
	if ( link.matches( LINK ) ) {
		return true;
	}
	if (
		! state.pageUrl ||
		link.target === '_top' ||
		link.hasAttribute( 'download' )
	) {
		return false;
	}
	const page = new URL( state.pageUrl, window.location.href );
	const url = new URL( link.href, window.location.href );
	const path = ( value: string ) => value.replace( /\/+$/, '' );
	return (
		url.origin === page.origin &&
		path( url.pathname ) === path( page.pathname ) &&
		url.search === page.search
	);
}

let dialog: HTMLDialogElement | null = null;
let loaded: Promise< void > | null = null;

/**
 * The section id of a hash pointing at the dialog ('' for #regulamento),
 * or null when the hash is not about the dialog.
 */
function hashTarget(): string | null {
	const name = state.hash;
	const hash = decodeURIComponent( window.location.hash.slice( 1 ) );
	if ( ! name || ! hash ) {
		return null;
	}
	if ( hash === name ) {
		return '';
	}
	return hash.endsWith( '/' + name )
		? hash.slice( 0, -name.length - 1 )
		: null;
}

/**
 * Open the dialog from the hash: scroll to its section, then open.
 */
function openFromHash() {
	const section = hashTarget();
	if ( null === section || ! dialog || dialog.open ) {
		return;
	}
	if ( section ) {
		document
			.getElementById( section )
			?.scrollIntoView( { behavior: 'instant', block: 'start' } );
	}
	dialog.showModal();
	dialog.focus();
	load();
}

/**
 * Put the dialog in the hash when it opens from a link: #adesao becomes
 * #adesao/regulamento, no hash #regulamento (no new history entry).
 */
function setHash() {
	const name = state.hash;
	if ( ! name || null !== hashTarget() ) {
		return;
	}
	const section = decodeURIComponent( window.location.hash.slice( 1 ) );
	const hash = section ? section + '/' + name : name;
	window.history.replaceState(
		window.history.state,
		'',
		window.location.pathname +
			window.location.search +
			'#' +
			encodeURI( hash )
	);
}

/**
 * Drop the dialog part of the hash (#adesao/regulamento -> #adesao,
 * #regulamento -> nothing), without a new history entry or a scroll.
 */
function clearHash() {
	const section = hashTarget();
	if ( null === section ) {
		return;
	}
	const url =
		window.location.pathname +
		window.location.search +
		( section ? '#' + encodeURIComponent( section ) : '' );
	window.history.replaceState( window.history.state, '', url );
}

const { state } = store( 'axell/regulation', {
	state: {} as State,
	actions: {
		maybeOpen( event: MouseEvent ) {
			if (
				event.defaultPrevented ||
				event.button !== 0 ||
				event.metaKey ||
				event.ctrlKey ||
				event.shiftKey ||
				event.altKey ||
				! dialog
			) {
				return;
			}
			const target = event.target as Element | null;
			const link = target?.closest< HTMLAnchorElement >( 'a[href]' );
			if ( ! link || ! isPageLink( link ) || link.closest( 'dialog' ) ) {
				return;
			}
			event.preventDefault();
			setHash();
			dialog.showModal();
			// Opened with the mouse (detail counts the clicks): focus the dialog
			// itself, so no control shows a focus ring. From the keyboard
			// (detail 0): focus "Close", visibly.
			if ( event.detail > 0 ) {
				dialog.focus();
			} else {
				dialog
					.querySelector< HTMLElement >( '.aa-regulation__close' )
					?.focus();
			}
			load();
		},
		close() {
			dialog?.close();
		},
		backdrop( event: MouseEvent ) {
			// A click on the dialog element itself is on its backdrop.
			if ( event.target === dialog ) {
				dialog?.close();
			}
		},
	},
	callbacks: {
		register() {
			const { ref } = getElement();
			dialog = ref as HTMLDialogElement;
			dialog.addEventListener( 'close', clearHash );
			window.addEventListener( 'hashchange', openFromHash );
			openFromHash();
		},
	},
} );

/**
 * Fetch the article once and show it in the dialog's body.
 */
function load(): Promise< void > {
	if ( loaded ) {
		return loaded;
	}
	state.loading = true;
	state.error = false;
	loaded = fetch( state.restUrl, { credentials: 'same-origin' } )
		.then( ( response ) => {
			if ( ! response.ok ) {
				throw new Error( String( response.status ) );
			}
			return response.json();
		} )
		.then( ( data: { html: string } ) => {
			const body = dialog?.querySelector< HTMLElement >(
				'.aa-regulation__body'
			);
			if ( ! body ) {
				return;
			}
			const root =
				body.shadowRoot ?? body.attachShadow( { mode: 'open' } );
			// In this order: linear.css's layer comes after regulation.css's.
			const links = state.cssUrls.map( ( href ) => {
				const link = document.createElement( 'link' );
				link.rel = 'stylesheet';
				link.href = href;
				return link;
			} );
			const doc = document.createElement( 'div' );
			doc.className = 'doc linear linear--embedded hicontrast';
			const main = document.createElement( 'div' );
			main.className = 'doc__main';
			main.innerHTML = data.html;
			doc.append( main );
			root.replaceChildren( ...links, doc );
			// Index links scroll inside the dialog, not the landing.
			root.addEventListener( 'click', ( event ) => {
				const anchor = (
					event.target as Element
				 ).closest< HTMLAnchorElement >( 'a[href^="#"]' );
				const id = anchor?.getAttribute( 'href' )?.slice( 1 );
				const section = id ? root.getElementById( id ) : null;
				if ( section ) {
					event.preventDefault();
					section.scrollIntoView( { block: 'start' } );
				}
			} );
		} )
		.catch( () => {
			state.error = true;
			loaded = null;
		} )
		.finally( () => {
			state.loading = false;
		} );
	return loaded;
}
