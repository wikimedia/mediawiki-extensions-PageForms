'use strict';

/**
 * Node tests for the initial-load redlink marker on existingvaluesonly
 * comboboxes. The production file is an IIFE that expects jQuery, mediaWiki,
 * pageforms and OOUI globals, so it is evaluated here with small stubs.
 */

const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const vm = require( 'node:vm' );

const sourcePath = path.join( __dirname, '../../libs/PF_ComboBoxInput.js' );
const source = fs.readFileSync( sourcePath, 'utf8' );

function chain() {
	const c = {};
	[
		'parent', 'append', 'attr', 'hide', 'before', 'find', 'closest',
		'addClass', 'removeClass', 'toggleClass', 'blur', 'focus', 'keyup',
		'mouseup', 'focusout'
	].forEach( ( method ) => {
		c[ method ] = () => c;
	} );
	c.text = () => '';
	c.val = () => '';
	c.hasClass = () => false;
	return c;
}

function createHarness( options ) {
	options = options || {};
	const configValues = Object.assign( {
		wgPageFormsAutocompleteOnAllChars: true,
		wgPageFormsAutocompleteValues: {},
		wgPageFormsDependentFields: [],
		wgPageFormsScriptPath: '',
		wgScriptPath: ''
	}, options.configValues || {} );
	const calls = { ajax: [], aborted: false };

	function $( arg ) {
		if ( typeof arg === 'string' && arg.indexOf( '[name="' ) === 0 ) {
			return { val: () => options.dependentFieldValue || '' };
		}
		return chain();
	}

	$.ajax = ( opts ) => {
		calls.ajax.push( opts );
		if ( !options.defer ) {
			if ( options.ajaxFail ) {
				if ( opts.error ) {
					opts.error();
				}
			} else if ( opts.success ) {
				opts.success( options.ajaxResponse || { pfautocomplete: [] } );
			}
		}
		return { abort: () => {
			calls.aborted = true;
		} };
	};

	const mw = {
		config: {
			get: ( key ) => Object.prototype.hasOwnProperty.call( configValues, key ) ? configValues[ key ] : null
		},
		util: { wikiScript: () => '/api.php' },
		message: ( key ) => ( { text: () => key } ),
		hook: () => ( { fire: () => {} } )
	};
	function ComboBoxInputWidget() {}
	ComboBoxInputWidget.prototype.setInputId = function() {};

	const OO = {
		ui: {
			ComboBoxInputWidget: ComboBoxInputWidget,
			HiddenInputWidget: function() {
				this.$element = chain();
			}
		},
		inheritClass: ( child, parent ) => {
			child.prototype = Object.create( parent.prototype );
			child.prototype.constructor = child;
			child.super = parent;
		}
	};
	const pageforms = { highlightText: () => '' };

	const context = {
		jQuery: $,
		mediaWiki: mw,
		pageforms: pageforms,
		OO: OO,
		document: { getElementById: () => ( {} ) }
	};
	vm.createContext( context );
	vm.runInContext( source, context, { filename: sourcePath } );
	return { ComboBoxInput: context.pageforms.ComboBoxInput, calls };
}

function fakeInput( attrs ) {
	const state = { attrs: attrs || {}, classes: new Set(), handlers: {} };
	return {
		_state: state,
		val: () => state.attrs.value || '',
		attr: function( name, value ) {
			if ( arguments.length === 2 ) {
				state.attrs[ name ] = value;
				return this;
			}
			return state.attrs[ name ];
		},
		blur: ( fn ) => {
			state.handlers.blur = fn;
			return this;
		},
		focus: ( fn ) => {
			state.handlers.focus = fn;
			return this;
		},
		keyup: ( fn ) => {
			state.handlers.keyup = fn;
			return this;
		},
		toggleClass: ( name, on ) => {
			if ( on === undefined ) {
				on = !state.classes.has( name );
			}
			if ( on ) {
				state.classes.add( name );
			} else {
				state.classes.delete( name );
			}
			return this;
		},
		removeClass: ( name ) => {
			state.classes.delete( name );
			return this;
		},
		hasClass: ( name ) => state.classes.has( name )
	};
}

function createWidget( harness, config ) {
	const widget = new harness.ComboBoxInput( {} );
	widget.config = config;
	widget.$input = fakeInput();
	widget.$element = chain();
	widget.getInputId = () => 'test-input';
	widget.dependentOn = () => null;
	widget.setValues = () => {
		widget.setValuesCalled = true;
	};
	return widget;
}

const NEW_CLASS = 'pfComboBoxNewValue';

test( 'apply(): stale local value is marked, and focus clears the marker', () => {
	const harness = createHarness( {
		configValues: {
			wgPageFormsAutocompleteValues: { Scientists: { Albert_Einstein: 'Albert Einstein' } }
		}
	} );
	const widget = createWidget( harness, {
		existingvaluesonly: 'true',
		autocompletesettings: 'Scientists'
	} );
	widget.setValueAndLabel = ( val, label ) => {
		widget.$input.attr( 'value', label );
		widget.$input.attr( 'data-value', val );
		widget.$input.attr( 'data-label', label );
	};
	widget.setInputAttribute = ( attr, value ) => {
		if ( value !== undefined && value !== false ) {
			widget.$input.attr( attr, value );
		}
	};
	const element = {
		val: () => 'Deleted_Page',
		find: () => ( { text: () => 'Deleted_Page' } ),
		attr: ( name ) => ( {
			id: 'test-input',
			name: 'test',
			existingvaluesonly: 'true',
			autocompletesettings: 'Scientists'
		} )[ name ],
		before: () => {}
	};

	widget.apply( element );

	assert.equal( widget.$input.hasClass( NEW_CLASS ), true, 'stored value with no matching local value is flagged' );
	assert.equal( harness.calls.ajax.length, 0, 'local source needs no API request' );

	widget.$input._state.handlers.focus();
	assert.equal( widget.$input.hasClass( NEW_CLASS ), false, 'focus clears the load-time marker' );
	assert.equal( widget.setValuesCalled, true, 'focus still runs the normal autocomplete lookup' );
} );

test( 'local source: a value matching a static key or label is not marked', () => {
	const harness = createHarness( {
		configValues: {
			wgPageFormsAutocompleteValues: { Scientists: { Albert_Einstein: 'Albert Einstein' } }
		}
	} );

	const byKey = createWidget( harness, {
		existingvaluesonly: 'true',
		autocompletesettings: 'Scientists'
	} );
	byKey.checkInitialValue( 'Albert_Einstein' );
	assert.equal( byKey.$input.hasClass( NEW_CLASS ), false );

	const byLabel = createWidget( harness, {
		existingvaluesonly: 'true',
		autocompletesettings: 'Scientists'
	} );
	byLabel.checkInitialValue( 'Albert Einstein' );
	assert.equal( byLabel.$input.hasClass( NEW_CLASS ), false );
} );

const remoteConfig = () => ( {
	existingvaluesonly: 'true',
	autocompletedatatype: 'category',
	autocompletesettings: 'Scientists'
} );

test( 'remote source: unresolved value is marked as redlink', () => {
	const harness = createHarness( { ajaxResponse: { pfautocomplete: [] } } );
	const widget = createWidget( harness, remoteConfig() );

	widget.checkInitialValue( 'Deleted_Page' );

	assert.equal( harness.calls.ajax.length, 1, 'one lookup is performed' );
	assert.match( harness.calls.ajax[ 0 ].url, /category=Scientists&substr=Deleted_Page$/ );
	assert.equal( widget.$input.hasClass( NEW_CLASS ), true );
} );

test( 'remote source: value returned by the API is not marked', () => {
	[
		{ title: 'Albert_Einstein', displaytitle: 'Albert Einstein' },
		{ title: 'Albert Einstein' }
	].forEach( ( item ) => {
		const harness = createHarness( { ajaxResponse: { pfautocomplete: [ item ] } } );
		const widget = createWidget( harness, remoteConfig() );

		widget.checkInitialValue( item.displaytitle || item.title );

		assert.equal( widget.$input.hasClass( NEW_CLASS ), false );
	} );
} );

test( 'remote source: a failed lookup does not leave a stale marker after focus', () => {
	const harness = createHarness( { ajaxResponse: { pfautocomplete: [] } } );
	const widget = createWidget( harness, remoteConfig() );

	widget.checkInitialValue( 'Deleted_Page' );
	assert.equal( widget.$input.hasClass( NEW_CLASS ), true );

	widget.clearInitialValueMarker();
	assert.equal( harness.calls.aborted, true, 'pending request is aborted on focus' );
	assert.equal( widget.$input.hasClass( NEW_CLASS ), false );

	// A late callback must not re-add the marker.
	harness.calls.ajax[ 0 ].success( { pfautocomplete: [] } );
	assert.equal( widget.$input.hasClass( NEW_CLASS ), false );
} );

test( 'existingvaluesonly unset: no lookup and no marker', () => {
	const harness = createHarness( {
		configValues: {
			wgPageFormsAutocompleteValues: { Scientists: { Albert_Einstein: 'Albert Einstein' } }
		}
	} );
	const widget = createWidget( harness, { autocompletesettings: 'Scientists' } );

	widget.checkInitialValue( 'Deleted_Page' );

	assert.equal( widget.$input.hasClass( NEW_CLASS ), false );
	assert.equal( harness.calls.ajax.length, 0 );
} );

test( 'external data and dependent fields are left to their normal autocomplete handling', () => {
	const values = { Scientists: { Albert_Einstein: 'Albert Einstein' } };
	const external = createWidget(
		createHarness( { configValues: { wgPageFormsAutocompleteValues: values } } ),
		{ existingvaluesonly: 'true', autocompletesettings: 'external data' }
	);
	external.checkInitialValue( 'Deleted_Page' );
	assert.equal( external.$input.hasClass( NEW_CLASS ), false );

	const dependent = createWidget(
		createHarness( { configValues: { wgPageFormsAutocompleteValues: values } } ),
		{ existingvaluesonly: 'true', autocompletesettings: 'Scientists' }
	);
	dependent.dependentOn = () => 'SomeField';
	dependent.checkInitialValue( 'Deleted_Page' );
	assert.equal( dependent.$input.hasClass( NEW_CLASS ), false );
} );

test( 'remote URL builder covers cargo, wikidata placeholders and mapping attributes', () => {
	const cargo = createWidget( createHarness(), {
		autocompletedatatype: 'cargo field',
		autocompletesettings: 'People|Name|Country'
	} );
	assert.equal(
		cargo.buildRemoteAutocompleteUrl( 'Alex' ),
		'/api.php?action=pfautocomplete&format=json&cargo_table=People&cargo_field=Name&substr=Alex&cargo_where=Country'
	);

	const wikidata = createWidget(
		createHarness( { dependentFieldValue: 'Q42' } ),
		{ autocompletedatatype: 'wikidata', autocompletesettings: 'q=Q1&p=[FieldName]' }
	);
	assert.equal(
		wikidata.buildRemoteAutocompleteUrl( 'Alex' ),
		'/api.php?action=pfautocomplete&format=json&wikidata=q%3DQ1%26p%3DQ42&substr=Alex'
	);

	const mapped = createWidget( createHarness(), remoteConfig() );
	mapped.$input.attr( 'mappingproperty', 'P1' );
	mapped.$input.attr( 'mappingtemplate', 'Person' );
	assert.equal(
		mapped.buildRemoteAutocompleteUrl( 'Alex' ),
		'/api.php?action=pfautocomplete&format=json&category=Scientists&substr=Alex&mappingproperty=P1&mappingtemplate=Person'
	);
} );
