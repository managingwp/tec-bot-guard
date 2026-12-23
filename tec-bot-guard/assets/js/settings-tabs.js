/**
 * TEC Bot Guard settings page tab switcher.
 *
 * Vanilla JS (no jQuery). Progressive enhancement: all panels are visible in
 * the raw HTML; this script hides inactive panels and wires up tab clicks.
 * The active tab lives in location.hash (#tec-bot-guard-tab-<slug>) so
 * reloads and back/forward navigation restore the right tab.
 */
( function () {
	'use strict';

	var PANEL_PREFIX = 'tec-bot-guard-tab-';

	/**
	 * The tab nav links.
	 *
	 * @return {NodeList}
	 */
	function getTabs() {
		return document.querySelectorAll( '.tec-bot-guard-tabs .nav-tab' );
	}

	/**
	 * The tab panels.
	 *
	 * @return {NodeList}
	 */
	function getPanels() {
		return document.querySelectorAll( '.tec-bot-guard-tab-panel' );
	}

	/**
	 * Extract the tab slug from the current location hash.
	 *
	 * @return {string} The slug, or '' when the hash is not a tab hash.
	 */
	function slugFromHash() {
		var hash = window.location.hash;
		if ( hash.indexOf( '#' + PANEL_PREFIX ) !== 0 ) {
			return '';
		}
		return hash.slice( PANEL_PREFIX.length + 1 );
	}

	/**
	 * Activate a tab: toggle nav-tab-active on the links and hidden on the
	 * panels.
	 *
	 * @param {string} slug The tab slug.
	 * @return {boolean} True when the slug matched a tab.
	 */
	function activate( slug ) {
		var tabs = getTabs();
		var panels = getPanels();
		var found = false;

		[].forEach.call( tabs, function ( tab ) {
			var active = tab.getAttribute( 'data-tab' ) === slug;
			tab.classList.toggle( 'nav-tab-active', active );
			if ( active ) {
				found = true;
			}
		} );

		[].forEach.call( panels, function ( panel ) {
			panel.hidden = panel.getAttribute( 'data-tab' ) !== slug;
		} );

		return found;
	}

	/**
	 * Resolve the active tab from the hash, falling back to the first tab.
	 *
	 * @return {void}
	 */
	function onHashChange() {
		var slug = slugFromHash();
		var tabs = getTabs();

		if ( ! slug || ! activate( slug ) ) {
			if ( tabs.length ) {
				activate( tabs[ 0 ].getAttribute( 'data-tab' ) );
			}
		}
	}

	/**
	 * Wire up click handlers and the hashchange listener.
	 *
	 * @return {void}
	 */
	function init() {
		var tabs = getTabs();

		if ( ! tabs.length ) {
			return;
		}

		[].forEach.call( tabs, function ( tab ) {
			tab.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				window.location.hash = '#' + PANEL_PREFIX + tab.getAttribute( 'data-tab' );
				activate( tab.getAttribute( 'data-tab' ) );
			} );
		} );

		window.addEventListener( 'hashchange', onHashChange );
		onHashChange();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();