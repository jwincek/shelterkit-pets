/**
 * Petstablished — Shared Utilities
 *
 * Common functions used across all stores. Extracted from the global store
 * to break the dependency chain — block stores import from here instead
 * of importing the entire global store.
 *
 * @package
 * @since 1.0.0
 */

import { getConfig } from '@wordpress/interactivity';

/* === Configuration === */

/**
 * Get shared configuration.
 *
 * @return {Object} Configuration object from wp_interactivity_config().
 */
export function getSharedConfig() {
	return getConfig( 'petsync' ) || {};
}

/* === Text (#207) === */

/**
 * Fill printf-style placeholders: %s and %d in order, or numbered as %1$s.
 *
 * @param {string}               format The text, with placeholders.
 * @param {Array<string|number>} args   Values, in placeholder order.
 * @return {string} The text with the values in place.
 */
function fill( format, args ) {
	let next = 0;
	return format.replace(
		/%(?:(\d+)\$)?([sd%])/g,
		( match, position, type ) => {
			if ( type === '%' ) {
				return '%';
			}
			const value = args[ position ? Number( position ) - 1 : next++ ];
			if ( value === undefined ) {
				return match;
			}
			return type === 'd'
				? String( parseInt( value, 10 ) )
				: String( value );
		}
	);
}

/**
 * Translated text from the server, with its placeholders filled in.
 *
 * Every piece of text a script shows or announces comes from
 * get_i18n_strings() in includes/blocks/register-stores.php, never from an
 * English literal here. ScriptTextTest checks that each key a script uses
 * exists there.
 *
 * @param {string}             key  A key of get_i18n_strings().
 * @param {...(string|number)} args Values for the placeholders, such as a pet's name.
 * @return {string} The text, or the key if the page has no such text.
 */
export function text( key, ...args ) {
	const format = getSharedConfig().i18n?.[ key ];
	return typeof format === 'string' ? fill( format, args ) : key;
}

/**
 * The status to show on a saved pet that was adopted, or '' (#203).
 *
 * Compares status names, because a pet cached from a card carries only the
 * name. The names come from the server, as the shelter calls them.
 *
 * @param {Object|null} pet A pet from the global pets cache.
 * @return {string} The status name, or ''.
 */
export function adoptedLabel( pet ) {
	const status = pet?.status || '';
	const adopted = getSharedConfig().adoptedStatuses || [];
	return status && adopted.includes( status ) ? status : '';
}

/* === Storage (localStorage + cookie fallback for anonymous users) === */

export const storage = {
	/**
	 * The visitor's own saved list, from the cookie the server reads: never
	 * the page's, which a page cache may have rendered for someone else
	 * (#206). [] when there is none.
	 *
	 * @param {'favorites'|'comparison'} key The list.
	 * @return {number[]} Pet IDs.
	 */
	own( key ) {
		const cookie = document.cookie
			.split( '; ' )
			.find( ( part ) => part.startsWith( `pet_${ key }=` ) );
		try {
			const value = cookie
				? JSON.parse( decodeURIComponent( cookie.split( '=' )[ 1 ] ) )
				: [];
			return Array.isArray( value ) ? value.map( Number ) : [];
		} catch {
			return [];
		}
	},
	get( key, defaultValue = null ) {
		try {
			const stored = localStorage.getItem( `petstablished_${ key }` );
			return stored ? JSON.parse( stored ) : defaultValue;
		} catch {
			return defaultValue;
		}
	},
	set( key, value ) {
		try {
			localStorage.setItem(
				`petstablished_${ key }`,
				JSON.stringify( value )
			);
			// Also set cookie for server-side access.
			const expires = new Date(
				Date.now() + 30 * 24 * 60 * 60 * 1000
			).toUTCString();
			document.cookie = `pet_${ key }=${ encodeURIComponent(
				JSON.stringify( value )
			) };expires=${ expires };path=/`;
		} catch {
			// Storage unavailable.
		}
	},
};

/* === Accessibility Announcer === */

/**
 * Announce a message to screen readers via a live region.
 *
 * @param {string} message  The message to announce.
 * @param {string} priority 'polite' or 'assertive'.
 */
export function announce( message, priority = 'polite' ) {
	if ( window.wp?.a11y?.speak ) {
		window.wp.a11y.speak( message, priority );
		return;
	}
	let region = document.getElementById( 'pet-live-region' );
	if ( ! region ) {
		region = document.createElement( 'div' );
		region.id = 'pet-live-region';
		region.setAttribute( 'role', 'status' );
		region.setAttribute( 'aria-live', priority );
		region.className = 'screen-reader-text';
		document.body.appendChild( region );
	}
	region.textContent = '';
	setTimeout( () => ( region.textContent = message ), 50 );
}

/* === Abilities API Client === */

/**
 * Execute a registered Ability via REST.
 *
 * Routes through the plugin's own thin REST controller at:
 *   /wp-json/petsync/v1/{namespace}/{ability}/run
 *
 * This is necessary because the WP 6.9 core Abilities REST API at
 * /wp-abilities/v1/ requires an authenticated user for ALL endpoints,
 * but favorites and comparison must work for anonymous front-end visitors.
 *
 * Follows WP 6.9 Abilities REST conventions:
 * - POST input is wrapped as { "input": { ... } }
 * - GET input is passed as a URL-encoded `input` query parameter
 * - Endpoint path ends in /run
 *
 * @param {string} abilityName Namespaced ability, e.g. 'petsync/toggle-favorite'.
 * @param {Object} [input]     Input data matching the ability's input_schema.
 * @param {Object} [options]   Override method ('GET'|'POST'|'DELETE') — auto-detected if omitted.
 * @return {Promise<any>}       The ability's output.
 */
export async function executeAbility(
	abilityName,
	input = null,
	options = {}
) {
	const config = getSharedConfig();
	const restUrl = config.restUrl || '/wp-json/';
	let url = `${ restUrl }petsync/v1/${ abilityName }/run`;
	const method = options.method || ( input !== null ? 'POST' : 'GET' );

	const fetchOptions = {
		method,
		credentials: 'same-origin',
		headers: {
			'Content-Type': 'application/json',
			// None for a logged-out visitor: see the shared config (#206).
			...( config.nonce ? { 'X-WP-Nonce': config.nonce } : {} ),
		},
	};

	if ( method === 'POST' && input !== null ) {
		// POST: input wrapped in { input: ... } body.
		fetchOptions.body = JSON.stringify( { input } );
	} else if ( input !== null ) {
		// GET/DELETE with input: URL-encoded `input` query parameter.
		url += `?input=${ encodeURIComponent( JSON.stringify( input ) ) }`;
	}

	const response = await fetch( url, fetchOptions );

	if ( ! response.ok ) {
		const error = await response.json().catch( () => ( {} ) );
		throw new Error( error.message || `Ability ${ abilityName } failed` );
	}

	return response.json();
}

/**
 * Changes to the visitor's favorites or comparison, one at a time (#195).
 *
 * A logged-out visitor's lists live in cookies. A request sent before the
 * previous reply has set the cookie starts from the old list, so its reply
 * drops the previous change: two quick Compare clicks kept only the second
 * pet. Each change to a list now waits for the one before it to finish, and
 * only the reply to the newest change is applied, because an older reply
 * would overwrite clicks made since.
 *
 * Every call that changes a list goes through here, from whichever store.
 *
 * @param {'favorites'|'comparison'} list The list being changed.
 * @param {() => Promise<any>}       run  Sends the change, e.g. an executeAbility() call.
 * @return {Promise<{value: any, isLatest: boolean}>} The reply, and whether no
 *         change to the same list was made after this one. A failure
 *         rejects with the error, its `isLatest` set the same way.
 */
const listQueues = {};
export function updateList( list, run ) {
	if ( ! listQueues[ list ] ) {
		listQueues[ list ] = { tail: Promise.resolve(), latest: 0 };
	}
	const queue = listQueues[ list ];
	const ticket = ++queue.latest;

	// The tail never rejects, so a failed change does not stop the next one.
	const result = queue.tail.then( run );
	queue.tail = result.catch( () => {} );

	return result.then(
		( value ) => ( { value, isLatest: ticket === queue.latest } ),
		( error ) => {
			// A rollback must not write storage either while a later change
			// is waiting: it would put that change's pet in the cookie early.
			error.isLatest = ticket === queue.latest;
			throw error;
		}
	);
}

/* === Utility Functions === */

/**
 * Debounce function execution.
 *
 * @param {Function} fn    Function to debounce.
 * @param {number}   delay Delay in milliseconds.
 * @return {Function} Debounced function.
 */
export function debounce( fn, delay = 300 ) {
	let timeoutId;
	return function ( ...args ) {
		clearTimeout( timeoutId );
		timeoutId = setTimeout( () => fn.apply( this, args ), delay );
	};
}

/**
 * Copy text to clipboard with fallback for non-secure contexts.
 *
 * navigator.clipboard requires HTTPS. Falls back to the legacy
 * execCommand('copy') approach for HTTP dev environments.
 *
 * @param {string} value Text to copy.
 * @return {Promise<boolean>} Whether the copy succeeded.
 */
export async function copyToClipboard( value ) {
	if ( navigator.clipboard ) {
		try {
			await navigator.clipboard.writeText( value );
			return true;
		} catch {
			// clipboard.writeText can throw even when available
			// (e.g. document not focused). Fall through to legacy.
		}
	}

	// Legacy fallback — works on HTTP.
	try {
		const textarea = document.createElement( 'textarea' );
		textarea.value = value;
		textarea.style.cssText = 'position:fixed;opacity:0;left:-9999px';
		document.body.appendChild( textarea );
		textarea.select();
		const ok = document.execCommand( 'copy' );
		document.body.removeChild( textarea );
		return ok;
	} catch {
		return false;
	}
}
export function escapeHtml( str ) {
	return ( str || '' )
		.replace( /&/g, '&amp;' )
		.replace( /</g, '&lt;' )
		.replace( />/g, '&gt;' );
}

/**
 * Highlight search matches in text with <mark> tags.
 *
 * @param {string} value The text to search within.
 * @param {string} query The search query to highlight.
 * @return {string} HTML string with matches wrapped in <mark>.
 */
export function highlightText( value, query ) {
	if ( ! value || ! query ) {
		return escapeHtml( value || '' );
	}

	const escapedText = escapeHtml( value );
	const escapedQuery = query.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
	return escapedText.replace(
		new RegExp( `(${ escapedQuery })`, 'gi' ),
		'<mark class="pet-search-highlight">$1</mark>'
	);
}
