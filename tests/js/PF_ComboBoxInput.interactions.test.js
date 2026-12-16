'use strict';

/*
 * Behaviour tests for the combobox interaction fixes ported from gesinn-it.
 *
 * The extension has no DOM/QUnit test dependencies installed in this checkout,
 * so these tests use a tiny fake jQuery/OOUI/mw harness and drive the real
 * prototype methods from libs/PF_ComboBoxInput.js with `node --test`.
 */

const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );

function FakeElement( classes ) {
	this.handlers = {};
	this.classes = new Set( classes || [] );
	this.attributes = {};
	this.value = '';
}

FakeElement.prototype.attr = function ( name, value ) {
	if ( arguments.length === 1 ) {
		return this.attributes[ name ];
	}
	this.attributes[ name ] = value;
	return this;
};

FakeElement.prototype.val = function ( value ) {
	if ( arguments.length === 0 ) {
		return this.value;
	}
	this.value = value;
	return this;
};

FakeElement.prototype.hasClass = function ( name ) {
	return this.classes.has( name );
};

FakeElement.prototype.closest = function () {
	return new FakeElement();
};

FakeElement.prototype.css = function () {
	return this;
};

FakeElement.prototype.hide = function () {
	return this;
};

FakeElement.prototype.show = function () {
	return this;
};

FakeElement.prototype.on = function ( event, handler ) {
	( this.handlers[ event ] = this.handlers[ event ] || [] ).push( handler );
	return this;
};

[ 'blur', 'focus', 'keyup', 'mouseup', 'focusout' ].forEach( ( event ) => {
	FakeElement.prototype[ event ] = function ( handler ) {
		return this.on( event, handler );
	};
} );

let ajaxCalls = [];

function jQuery( arg ) {
	return arg instanceof FakeElement ? arg : new FakeElement();
}

jQuery.when = function ( promise ) {
	return {
		always: function ( handler ) {
			if ( promise && typeof promise.always === 'function' ) {
				promise.always( handler );
			} else {
				handler();
			}
		}
	};
};

jQuery.ajax = function ( options ) {
	ajaxCalls.push( options );
	const jqXHR = {
		aborted: false,
		callbacks: [],
		always: function ( handler ) {
			this.callbacks.push( handler );
			return this;
		},
		abort: function () {
			this.aborted = true;
			return this;
		},
		resolve: function () {
			this.callbacks.forEach( ( handler ) => handler() );
		}
	};
	return jqXHR;
};

global.jQuery = jQuery;
global.mediaWiki = {
	config: {
		get: function ( key ) {
			const values = {
				wgPageFormsAutocompleteOnAllChars: true,
				wgPageFormsAutocompleteValues: {},
				wgPageFormsFieldProperties: {},
				wgPageFormsDependentFields: [],
				wgScriptPath: '',
				wgPageFormsScriptPath: ''
			};
			return Object.prototype.hasOwnProperty.call( values, key ) ? values[ key ] : null;
		}
	},
	util: { wikiScript: function () {
 return '/api.php';
} },
	message: function ( key ) {
 return { text: function () {
 return key;
} };
},
	hook: function () {
 return { fire: function () {} };
}
};
global.OO = {
	ui: {
		ComboBoxInputWidget: function () {},
		MenuOptionWidget: function ( config ) {
 Object.assign( this, config );
},
		HtmlSnippet: function ( html ) {
 this.html = html;
}
	},
	inheritClass: function () {},
	mixinClass: function () {}
};
global.pageforms = global.pageforms || {};

require( '../../libs/PF_ComboBoxInput.js' );

const ComboBoxInput = global.pageforms.ComboBoxInput;

function buildWidget( config ) {
	const widget = Object.create( ComboBoxInput.prototype );
	widget.$input = new FakeElement();
	widget.$input.attr( 'data-label', '' );
	widget.$element = new FakeElement();
	widget.menu = { $element: new FakeElement() };
	widget.config = config || {};
	widget.calls = { setValueAndLabel: [], setValues: 0, setOptions: [] };
	widget.getInputId = function () {
 return 'pfTestInput';
};
	widget.getValue = function () {
 return widget.$input.val();
};
	widget.getHiddenInputValue = function () {
 return widget.$input.attr( 'data-hidden-value' ) || '';
};
	widget.dependentOn = function () {
 return null;
};
	widget.nameAttr = function () {
 return 'name';
};
	widget.highlightText = function () {
 return '';
};
	widget.setInputAttribute = function () {};
	widget.adjustWidth = function () {};
	widget.setValueAndLabel = function ( val, label ) {
		widget.calls.setValueAndLabel.push( [ val, label ] );
		widget.$input.val( label );
		widget.$input.attr( 'data-label', label );
	};
	widget.setOptions = function ( options ) {
		widget.calls.setOptions.push( options );
	};
	widget.setValues = function () {
		widget.calls.setValues++;
	};
	return widget;
}

function useRealSetValues( widget ) {
	widget.setValues = ComboBoxInput.prototype.setValues;
	widget.checkIfAnyWordStartsWithInputValue = function () {
 return false;
};
	widget.getConditionForAutocompleteOnAllChars = function () {
 return false;
};
}

function remoteConfig( extra ) {
	return Object.assign( {
		autocompletedatatype: 'category',
		autocompletesettings: 'TestSource'
	}, extra || {} );
}

test( 'no-match placeholder has data null so Tab is not swallowed', () => {
	ajaxCalls = [];
	const widget = buildWidget( remoteConfig() );
	useRealSetValues( widget );
	widget.$input.val( 'NoSuchValue' );

	widget.setValues( false );
	const ajax = ajaxCalls[ ajaxCalls.length - 1 ];
	ajax.success( { pfautocomplete: [] } );

	const values = widget.calls.setOptions[ 0 ];
	assert.equal( values.length, 1 );
	assert.equal( values[ 0 ].data, null, 'placeholder data must not match the typed value' );
	assert.equal( values[ 0 ].disabled, true );
} );

test( 'blur waits for a pending remote lookup before judging the value', () => {
	ajaxCalls = [];
	const widget = buildWidget( remoteConfig( { existingvaluesonly: '1' } ) );
	useRealSetValues( widget );
	widget.$input.val( 'Foo' );
	widget.$input.attr( 'data-label', '' );
	widget.bindEvents();

	widget.setValues( false );
	const ajax = ajaxCalls[ ajaxCalls.length - 1 ];
	assert.ok( widget.pendingValuesPromise, 'in-flight request is tracked' );

	// Tab away while the request is still pending.
	widget.$input.handlers.blur[ 0 ]();
	assert.equal( widget.calls.setValueAndLabel.length, 0, 'no premature clear' );

	// The response arrives and confirms the typed label exists.
	ajax.success( { pfautocomplete: [ { title: 'Foo' } ] } );
	assert.equal( widget.itemFound, true );
	widget.pendingValuesPromise.resolve();

	assert.ok(
		!widget.calls.setValueAndLabel.some( ( args ) => args[ 0 ] === '' && args[ 1 ] === '' ),
		'valid value is retained, not cleared'
	);
	assert.equal( widget.$input.val(), 'Foo' );
} );

test( 'blur still clears a value with no matching result under existingvaluesonly', () => {
	ajaxCalls = [];
	const widget = buildWidget( remoteConfig( { existingvaluesonly: '1' } ) );
	useRealSetValues( widget );
	widget.$input.val( 'NoSuchValue' );
	widget.$input.attr( 'data-label', '' );
	widget.bindEvents();

	widget.setValues( false );
	const ajax = ajaxCalls[ ajaxCalls.length - 1 ];
	widget.$input.handlers.blur[ 0 ]();

	ajax.success( { pfautocomplete: [] } );
	widget.pendingValuesPromise.resolve();

	assert.deepEqual( widget.calls.setValueAndLabel[ 0 ], [ '', '' ], 'unmatched value is cleared' );
} );

test( 'choosing a menu item marks itemFound and aborts the pending lookup', () => {
	ajaxCalls = [];
	const widget = buildWidget( remoteConfig() );
	useRealSetValues( widget );
	widget.$input.val( 'C' );
	widget.setValues( false );
	const pending = widget.pendingValuesPromise;

	widget.onMenuChoose( {
		getData: function () {
 return 'ChosenValue';
},
		getTitle: function () {
 return 'Chosen Label';
}
	} );

	assert.equal( widget.itemFound, true );
	assert.equal( pending.aborted, true, 'late response cannot clobber the chosen value' );
} );

test( 'mouseup on the scrollbar does not re-fetch (already-fixed upstream behaviour)', () => {
	const widget = buildWidget();
	widget.bindEvents();
	const handler = widget.$element.handlers.mouseup[ 0 ];

	handler( { target: new FakeElement() } );
	assert.equal( widget.calls.setValues, 0, 'scrollbar drag release is ignored' );

	handler( { target: new FakeElement( [ 'oo-ui-labelElement-label' ] ) } );
	assert.equal( widget.calls.setValues, 1, 'clicking an option label still re-fetches' );
} );
