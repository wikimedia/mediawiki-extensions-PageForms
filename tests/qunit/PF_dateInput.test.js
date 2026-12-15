/**
 * QUnit tests for the date validation of libs/PageForms.js.
 *
 * The date input has separate day, month and year fields. A day that the
 * month does not have (31 September, 29 February in a common year) must be
 * rejected, while text years such as "300 BC" keep the old behavior.
 */
QUnit.module( 'ext.pageforms.dateInput' );

/**
 * Build the span that validateDateField() is called on.
 *
 * @param {string} day
 * @param {string} month
 * @param {string} year
 * @return {jQuery}
 */
function createDateSpan( day, month, year ) {
	return $( '<span>' )
		.append( $( '<input>' ).addClass( 'dayInput' ).val( day ) )
		.append(
			$( '<select>' )
				.addClass( 'monthInput' )
				.append( $( '<option>' ).val( month ).text( month ) )
		)
		.append( $( '<input>' ).addClass( 'yearInput' ).val( year ) );
}

QUnit.test( 'validateDateField accepts a day that the month has', ( assert ) => {
	assert.true( createDateSpan( '30', '09', '2026' ).validateDateField() );
	assert.true( createDateSpan( '29', '02', '2028' ).validateDateField(), 'leap day' );
} );

QUnit.test( 'validateDateField rejects a day that the month does not have', ( assert ) => {
	assert.false( createDateSpan( '31', '09', '2026' ).validateDateField() );
	assert.false( createDateSpan( '29', '02', '2026' ).validateDateField(), 'no leap day in a common year' );
	assert.false( createDateSpan( '0', '09', '2026' ).validateDateField() );
	assert.false( createDateSpan( '32', '01', '2026' ).validateDateField() );
} );

QUnit.test( 'validateDateField does not check the month if year or month is not a plain number', ( assert ) => {
	assert.true( createDateSpan( '31', '', '2026' ).validateDateField(), 'no month' );
	assert.true( createDateSpan( '31', '02', '300 BC' ).validateDateField(), 'year with text' );
} );

QUnit.test( 'validateDateField does nothing without a day or a year', ( assert ) => {
	assert.true( createDateSpan( '', '09', '2026' ).validateDateField() );
	assert.true( createDateSpan( '31', '09', '' ).validateDateField() );
} );
