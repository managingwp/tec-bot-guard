/**
 * TEC Bot Guard front-end tag filter typeahead (autocomplete mode).
 *
 * Vanilla JS (no jQuery, no dependencies). On input, queries the public
 * `tec_bot_guard_tag_search` AJAX endpoint (≤ 20 results) and renders a
 * suggestion list; selecting a suggestion navigates to the events list with
 * `?tag=<slug>`.
 *
 * Localized config (window.tecBotGuardTagFilter):
 *   ajaxUrl — admin-ajax.php URL
 *   listUrl — the TEC events list URL (form action target)
 */
( function () {
	'use strict';

	var config = window.tecBotGuardTagFilter || {};

	/**
	 * Debounce a function by a number of milliseconds.
	 *
	 * @param {Function} fn   The function to debounce.
	 * @param {number}   wait Milliseconds to wait.
	 * @return {Function} Debounced wrapper.
	 */
	function debounce( fn, wait ) {
		var timer = null;
		return function () {
			var args = arguments;
			var ctx = this;
			clearTimeout( timer );
			timer = setTimeout( function () {
				fn.apply( ctx, args );
			}, wait );
		};
	}

	/**
	 * Build the events-list URL with a tag query arg.
	 *
	 * @param {string} slug The tag slug.
	 * @return {string} The URL.
	 */
	function tagUrl( slug ) {
		var sep = config.listUrl.indexOf( '?' ) === -1 ? '?' : '&';
		return config.listUrl + sep + 'tag=' + encodeURIComponent( slug );
	}

	/**
	 * Wire up one filter widget.
	 *
	 * @param {HTMLElement} root The widget root element.
	 * @return {void}
	 */
	function initWidget( root ) {
		var input = root.querySelector( '[data-tec-bot-guard-tag-search]' );
		var value = root.querySelector( '[data-tec-bot-guard-tag-value]' );
		var list = root.querySelector( '[data-tec-bot-guard-tag-results]' );
		if ( ! input || ! list ) {
			return;
		}

		var controller = null;

		/**
		 * Close the suggestion list.
		 *
		 * @return {void}
		 */
		function close() {
			list.innerHTML = '';
			list.hidden = true;
		}

		/**
		 * Fetch suggestions for a query and render them.
		 *
		 * @param {string} q The raw query.
		 * @return {void}
		 */
		function search( q ) {
			if ( controller ) {
				controller.abort();
			}
			controller = new AbortController();

			var url = config.ajaxUrl + '?action=tec_bot_guard_tag_search&q=' + encodeURIComponent( q );
			fetch( url, { signal: controller.signal } )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( items ) {
					render( items );
				} )
				.catch( function () {
					// Aborted or network error — leave the list as-is.
				} );
		}

		/**
		 * Render suggestion items into the list.
		 *
		 * @param {Array} items [{slug, name}, ...]
		 * @return {void}
		 */
		function render( items ) {
			list.innerHTML = '';
			if ( ! Array.isArray( items ) || items.length === 0 ) {
				list.hidden = true;
				return;
			}

			items.forEach( function ( item ) {
				var li = document.createElement( 'li' );
				var a = document.createElement( 'a' );
				a.href = tagUrl( item.slug );
				a.textContent = item.name;
				a.addEventListener( 'click', function ( event ) {
					event.preventDefault();
					if ( value ) {
						value.value = item.slug;
					}
					window.location.href = tagUrl( item.slug );
				} );
				li.appendChild( a );
				list.appendChild( li );
			} );
			list.hidden = false;
		}

		input.addEventListener( 'input', debounce( function () {
			var q = input.value.trim();
			if ( q.length < 2 ) {
				close();
				return;
			}
			search( q );
		}, 250 ) );

		input.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key ) {
				close();
			}
		} );

		document.addEventListener( 'click', function ( event ) {
			if ( ! root.contains( event.target ) ) {
				close();
			}
		} );

		close();
	}

	/**
	 * Initialize all tag filter widgets on the page.
	 *
	 * @return {void}
	 */
	function init() {
		if ( ! config.ajaxUrl || ! config.listUrl ) {
			return;
		}
		var widgets = document.querySelectorAll( '[data-tec-bot-guard-tag-filter]' );
		Array.prototype.forEach.call( widgets, initWidget );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();