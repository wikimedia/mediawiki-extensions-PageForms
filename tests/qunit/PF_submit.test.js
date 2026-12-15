/**
 * QUnit tests for the save-and-continue handlers of libs/PF_submit.js.
 *
 * The module is loaded after the fixture is in the DOM, because it binds its
 * click handler at load time. The AJAX call is stubbed so the success and
 * error handlers can be driven directly.
 */
QUnit.module( 'ext.pageforms.submit', {
	before() {
		this.config = {
			wgAction: mw.config.get( 'wgAction' ),
			wgCanonicalSpecialPageName: mw.config.get( 'wgCanonicalSpecialPageName' ),
			wgPageName: mw.config.get( 'wgPageName' ),
			wgPageFormsScriptPath: mw.config.get( 'wgPageFormsScriptPath' )
		};
		mw.config.set( {
			wgAction: 'formedit',
			wgCanonicalSpecialPageName: null,
			wgPageName: 'Main_Page',
			wgPageFormsScriptPath: '/w/extensions/PageForms'
		} );
		window.validateAll = () => true;

		$( '<div id="contentSub"></div>' +
			'<form id="pfForm">' +
				'<input id="wpSummary" value="" />' +
				'<span class="pf-save_and_continue" value="Save"><button>Save and continue</button></span>' +
			'</form>' ).appendTo( document.body );

		return mw.loader.using( 'ext.pageforms.submit' ).then( () =>
			// The module binds its handler in a jQuery ready callback, which
			// runs asynchronously when the document is already ready.
			new Promise( ( resolve ) => {
				setTimeout( resolve, 0 );
			} )
		);
	},
	after() {
		mw.config.set( this.config );
		$( '#pfForm, #contentSub' ).remove();
		delete window.validateAll;
	},
	beforeEach() {
		this.ajax = $.ajax;
	},
	afterEach() {
		$.ajax = this.ajax;
	}
} );

QUnit.test( 'stores the target returned by the API', ( assert ) => {
	let request = null;
	$.ajax = ( options ) => {
		request = options;
	};

	$( '.pf-save_and_continue' ).trigger( 'click' );
	request.success( { target: 'My Target', form: { title: 'MyForm' } } );

	assert.strictEqual( $( '#pfForm input[name="target"]' ).attr( 'value' ), 'My Target' );
} );

QUnit.test( 'shows the server error message as text, not HTML', ( assert ) => {
	const payload = '<img id="pf-evil" src="x" onerror="window.pfXss = true">';
	let request = null;
	$.ajax = ( options ) => {
		request = options;
	};

	$( '.pf-save_and_continue' ).trigger( 'click' );
	request.error( { responseText: JSON.stringify( { errors: [ { level: 1, message: payload } ] } ) } );

	const $box = $( '#contentSub .errorbox' );
	assert.strictEqual( $box.length, 1 );
	assert.strictEqual( $box.text().includes( payload ), true, 'the message is shown as text' );
	assert.strictEqual( $( '#pf-evil' ).length, 0, 'no element is created from the message' );
} );
