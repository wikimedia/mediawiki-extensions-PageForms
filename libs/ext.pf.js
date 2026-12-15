/*
* ext.pf.js
*
* @file
*
*
* @licence GNU GPL v2+
* @author Jatin Mehta
*
*/

window.pf = ( function ( $, undefined ) {
	'use strict';
	/**
	 *
	 * Declares methods and properties that are available through the pf
	 * namespace.
	 *
	 * @class pf
	 * @classdesc alternateClassName pageforms
	 * @singleton
	 */
	return {
		/**
		 * Escape text for insertion into HTML.
		 *
		 * @param {*} text
		 * @return {string}
		 */
		escapeHtml: function ( text ) {
			var replacements = {
				'&': '&amp;',
				'<': '&lt;',
				'>': '&gt;',
				'"': '&quot;',
				"'": '&#39;'
			};
			return String( text ).replace( /[&<>"']/g, ( character ) => replacements[ character ] );
		},

		/**
		 * Highlight the first case-insensitive occurrence of searchTerm inside
		 * suggestion with <strong> tags.
		 *
		 * Both strings are treated as plain text and escaped; autocomplete
		 * values come from page content (property values, display titles,
		 * external data) and must never be parsed as HTML. The result is
		 * HTML, so callers wrap it in an OO.ui.HtmlSnippet.
		 *
		 * @param {string} searchTerm
		 * @param {string} suggestion
		 * @return {string}
		 */
		highlightText: function ( searchTerm, suggestion ) {
			suggestion = String( suggestion );
			searchTerm = String( searchTerm == null ? '' : searchTerm );
			if ( searchTerm === '' ) {
				return pf.escapeHtml( suggestion );
			}
			var searchRegexp = new RegExp(
				searchTerm.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ), 'i'
			);
			var match = searchRegexp.exec( suggestion );
			if ( !match ) {
				return pf.escapeHtml( suggestion );
			}
			var start = match.index;
			var end = start + match[ 0 ].length;
			return pf.escapeHtml( suggestion.slice( 0, start ) ) +
				'<strong>' + pf.escapeHtml( suggestion.slice( start, end ) ) + '</strong>' +
				pf.escapeHtml( suggestion.slice( end ) );
		}

	};
}( jQuery ) );

// Assigning namespace.
window.pf = window.pageforms = pf;
