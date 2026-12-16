( function( $ ) {
	'use strict';

	/**
	 * Read a numeric option from a data attribute. Anything other than a
	 * number falls back to the default: rater-js options are numbers, never
	 * page-controlled markup or strings.
	 *
	 * @param {string|number} value Attribute value
	 * @param {number} fallback Default
	 * @return {number}
	 */
	function numberOption( value, fallback ) {
		const number = parseFloat( value );
		return Number.isFinite( number ) ? number : fallback;
	}

	/**
	 * Store the rating in the hidden input that is a sibling of the widget.
	 *
	 * @param {jQuery} $rating The rating element
	 * @param {number} rating Selected rating
	 */
	function saveRating( $rating, rating ) {
		$rating.parent().children( ':hidden' ).attr( 'value', rating );
	}

	jQuery.fn.applyRatingInput = function( fromCalendar ) {
		return this.each( function() {
			const $rating = $( this );
			const starWidth = $rating.attr( 'data-starwidth' );
			if ( starWidth === undefined ) {
				// This is probably because we're in a multiple-instance
				// template "starter", but, in any case, just exit.
				return;
			}

			let curValue = fromCalendar;
			if ( curValue === undefined ) {
				curValue = $rating.attr( 'data-curvalue' );
			}
			curValue = numberOption( curValue, 0 );

			const max = numberOption( $rating.attr( 'data-numstars' ), 5 );
			const step = $rating.attr( 'data-allows-half' ) === undefined ? 1 : 0.5;
			const readOnly = $rating.attr( 'disabled' ) === 'disabled';

			// A calendar can re-apply the input after it was set up. Reuse the
			// existing widget instead of stacking a second one on the element.
			const rater = $rating.data( 'pfRater' );
			if ( rater ) {
				rater.setRating( curValue );
				if ( fromCalendar !== undefined ) {
					saveRating( $rating, curValue );
				}
				return;
			}

			$rating.data( 'pfRater', window.raterJs( {
				element: this,
				max: max,
				rating: curValue,
				step: step,
				starSize: numberOption( starWidth, 24 ),
				readOnly: readOnly,
				rateCallback: function( rating, done ) {
					this.setRating( rating );
					saveRating( $rating, rating );
					done();
				}
			} ) );
		} );
	};

}( jQuery ) );
