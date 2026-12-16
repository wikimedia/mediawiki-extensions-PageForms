/*
 * Focused tests for the rater-js integration in libs/PF_rating.js and
 * libs/PF_AutoEditRating.js. Runnable with `node --test tests/js/rater-js.test.js`;
 * no npm dependencies.
 *
 * The jQuery and rater-js stand-ins below supply only what these two files use.
 * In particular they make it possible to inspect every option handed to
 * rater-js: page-controlled markup must never reach the widget as an option.
 */
'use strict';

const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const test = require( 'node:test' );
const vm = require( 'node:vm' );

const ROOT = path.resolve( __dirname, '..', '..' );

function makeElement( tag, attrs ) {
	const attributes = Object.assign( {}, attrs );
	return {
		tag: tag || 'div',
		attrs: attributes,
		children: [],
		parent: null,
		dataStore: Object.create( null ),
		classes: String( attributes.class || '' ).split( /\s+/ ).filter( Boolean )
	};
}

function append( parent, child ) {
	child.parent = parent;
	parent.children.push( child );
	return child;
}

function matches( element, selector ) {
	if ( selector === ':hidden' ) {
		return element.attrs.type === 'hidden';
	}
	if ( selector.startsWith( '#' ) ) {
		return element.attrs.id === selector.slice( 1 );
	}
	if ( selector.startsWith( '.' ) ) {
		return element.classes.includes( selector.slice( 1 ) );
	}
	if ( selector === 'form.autoedit-data' ) {
		return element.tag === 'form' && element.classes.includes( 'autoedit-data' );
	}
	if ( selector === 'input[name=target]' ) {
		return element.tag === 'input' && element.attrs.name === 'target';
	}
	return element.tag === selector;
}

function Wrapper( elements ) {
	this.length = elements.length;
	this._elements = elements;
	elements.forEach( ( element, index ) => {
		this[ index ] = element;
	} );
}

Wrapper.prototype.get = function ( index ) {
	return this._elements[ index === undefined ? 0 : index ];
};

Wrapper.prototype.each = function ( callback ) {
	this._elements.forEach( ( element, index ) => callback.call( element, index, element ) );
	return this;
};

Wrapper.prototype.attr = function ( name, value ) {
	if ( arguments.length === 1 ) {
		return this.get().attrs[ name ];
	}
	this._elements.forEach( ( element ) => {
		element.attrs[ name ] = value;
	} );
	return this;
};

Wrapper.prototype.data = function ( name, value ) {
	if ( arguments.length === 1 ) {
		return this.get().dataStore[ name ];
	}
	this._elements.forEach( ( element ) => {
		element.dataStore[ name ] = value;
	} );
	return this;
};

Wrapper.prototype.parent = function () {
	return new Wrapper( this._elements.map( ( element ) => element.parent ).filter( Boolean ) );
};

Wrapper.prototype.children = function ( selector ) {
	const found = [];
	this._elements.forEach( ( element ) => {
		element.children.forEach( ( child ) => {
			if ( selector === undefined || matches( child, selector ) ) {
				found.push( child );
			}
		} );
	} );
	return new Wrapper( found );
};

Wrapper.prototype.find = function ( selector ) {
	const found = [];
	function walk( element ) {
		element.children.forEach( ( child ) => {
			if ( matches( child, selector ) ) {
				found.push( child );
			}
			walk( child );
		} );
	}
	this._elements.forEach( walk );
	return new Wrapper( found );
};

Wrapper.prototype.closest = function ( selector ) {
	const found = [];
	this._elements.forEach( ( element ) => {
		for ( let node = element; node; node = node.parent ) {
			if ( matches( node, selector ) ) {
				found.push( node );
				break;
			}
		}
	} );
	return new Wrapper( found );
};

Wrapper.prototype.hasClass = function ( name ) {
	return this.get().classes.includes( name );
};

Wrapper.prototype.addClass = function ( name ) {
	this.get().classes.push( name );
	return this;
};

Wrapper.prototype.removeClass = function ( name ) {
	const element = this.get();
	element.classes = element.classes.filter( ( value ) => value !== name );
	return this;
};

Wrapper.prototype.text = function () {
	return this;
};

Wrapper.prototype.empty = function () {
	return this;
};

Wrapper.prototype.append = function () {
	return this;
};

Wrapper.prototype.serialize = function () {
	return '';
};

Wrapper.prototype.val = function () {
	return 'Some page';
};

/**
 * Load one of the two scripts with fresh stubs, returning the harness.
 *
 * @param {string} file Script under libs/
 * @return {Object} Stubs and the shared VM context
 */
function loadLibrary( file ) {
	const calls = [];
	const documentElement = makeElement( 'document' );
	const jQueryStub = function ( input ) {
		if ( typeof input === 'function' ) {
			input.call( documentElement );
			return new Wrapper( [ documentElement ] );
		}
		if ( input instanceof Wrapper ) {
			return input;
		}
		return new Wrapper( input ? [ input ] : [] );
	};
	jQueryStub.fn = {};
	jQueryStub.ajax = function ( options ) {
		calls.push( { type: 'ajax', options: options } );
	};

	const raterJs = function ( options ) {
		const rater = {
			options: options,
			setRatings: [],
			setRating: function ( rating ) {
				this.setRatings.push( rating );
			},
			getRating: function () {
				return null;
			},
			clear: function () {},
			dispose: function () {}
		};
		calls.push( { type: 'raterJs', options: options, rater: rater } );
		return rater;
	};

	const context = vm.createContext( {
		jQuery: jQueryStub,
		$: jQueryStub,
		window: { raterJs: raterJs },
		mediaWiki: {
			msg: function () {
				return 'message';
			},
			config: {
				get: function () {
					return 'Example User';
				}
			},
			util: {
				wikiScript: function () {
					return '/w/api.php';
				}
			}
		},
		OO: { ui: { confirm: function () {
			return { done: function () {} };
		} } },
		confirm: function () {
			return true;
		},
		console: console
	} );
	// eslint-disable-next-line security/detect-non-literal-fs-filename
	const source = fs.readFileSync( path.join( ROOT, file ), 'utf8' );
	vm.runInContext( source, context, { filename: file } );
	// Real jQuery exposes plugins on the wrapper prototype; mirror that here.
	Object.keys( jQueryStub.fn ).forEach( ( name ) => {
		Wrapper.prototype[ name ] = jQueryStub.fn[ name ];
	} );

	return { context: context, calls: calls, $: jQueryStub, documentElement: documentElement };
}

function raters( calls ) {
	return calls.filter( ( call ) => call.type === 'raterJs' );
}

function assertNumericOptions( options, expected ) {
	const allowed = [ 'element', 'max', 'rating', 'step', 'starSize', 'readOnly', 'rateCallback' ];
	assert.deepEqual( Object.keys( options ).sort(), allowed.slice().sort() );
	assert.equal( typeof options.element, 'object' );
	assert.equal( typeof options.rateCallback, 'function' );
	[ 'max', 'rating', 'step', 'starSize' ].forEach( ( key ) => {
		assert.equal( typeof options[ key ], 'number', key + ' must be numeric' );
	} );
	assert.equal( typeof options.readOnly, 'boolean', 'readOnly must be boolean' );
	assert.ok( !Object.values( options ).some( ( value ) => typeof value === 'string' && /[<>]/u.test( value ) ), 'no markup in options' );
	assert.ok( !Object.keys( options ).some( ( key ) => /rateyo|starSvg|^data-/i.test( key ) ),
		'no rateYo or data-attribute options' );
	assert.deepEqual( {
		max: options.max,
		rating: options.rating,
		step: options.step,
		starSize: options.starSize,
		readOnly: options.readOnly
	}, expected );
}

function ratingInput( attrs ) {
	const wrapper = makeElement( 'div', Object.assign( {
		'data-starwidth': '24px',
		'data-curvalue': '3',
		'data-numstars': '5'
	}, attrs ) );
	const parent = makeElement( 'div' );
	append( parent, wrapper );
	const hidden = append( parent, makeElement( 'input', { type: 'hidden', value: '3' } ) );
	return { wrapper: wrapper, hidden: hidden, parent: parent };
}

test( 'PF_rating passes only numeric and boolean options to rater-js', () => {
	const harness = loadLibrary( 'libs/PF_rating.js' );
	const input = ratingInput( { 'data-allows-half': '1' } );
	harness.$( input.wrapper ).applyRatingInput();
	assert.equal( raters( harness.calls ).length, 1 );
	assertNumericOptions( raters( harness.calls )[ 0 ].options, {
		max: 5, rating: 3, step: 0.5, starSize: 24, readOnly: false
	} );
} );

test( 'PF_rating ignores data-rateyo-* markup and does not read starSvg', () => {
	const harness = loadLibrary( 'libs/PF_rating.js' );
	const input = ratingInput( {
		'data-rateyo-star-svg': '<img src=x onerror="window.xss=true">',
		'data-rateyo-normal-fill': '#f00',
		'data-starwidth': '30px',
		disabled: 'disabled'
	} );
	harness.$( input.wrapper ).applyRatingInput();
	const options = raters( harness.calls )[ 0 ].options;
	assertNumericOptions( options, {
		max: 5, rating: 3, step: 1, starSize: 30, readOnly: true
	} );
	assert.equal( input.wrapper.children.length, 0, 'no markup was injected by PF_rating.js' );
} );

test( 'PF_rating saves the selected rating to the sibling hidden input', () => {
	const harness = loadLibrary( 'libs/PF_rating.js' );
	const input = ratingInput();
	harness.$( input.wrapper ).applyRatingInput();
	const call = raters( harness.calls )[ 0 ];
	let doneCalls = 0;
	call.options.rateCallback.call( call.rater, 2.5, () => {
		doneCalls++;
	} );
	assert.deepEqual( call.rater.setRatings, [ 2.5 ] );
	assert.equal( input.hidden.attrs.value, 2.5 );
	assert.equal( doneCalls, 1 );
} );

test( 'PF_rating reuses the cached rater when re-applied from a calendar', () => {
	const harness = loadLibrary( 'libs/PF_rating.js' );
	const input = ratingInput();
	harness.$( input.wrapper ).applyRatingInput();
	harness.$( input.wrapper ).applyRatingInput( 4 );
	assert.equal( raters( harness.calls ).length, 1, 'only one widget was created' );
	assert.deepEqual( raters( harness.calls )[ 0 ].rater.setRatings, [ 4 ] );
	assert.equal( input.hidden.attrs.value, 4 );
} );

test( 'PF_AutoEditRating passes only numeric and boolean options', () => {
	const harness = loadLibrary( 'libs/PF_AutoEditRating.js' );
	const input = ratingInput( { 'data-rateyo-star-svg': '<img src=x onerror=1>' } );
	harness.$( input.wrapper ).applyRatingInput();
	assert.equal( raters( harness.calls ).length, 1 );
	assertNumericOptions( raters( harness.calls )[ 0 ].options, {
		max: 5, rating: 3, step: 1, starSize: 24, readOnly: false
	} );
} );

test( 'PF_AutoEditRating writes the rating to the autoedit link and reuses the rater', () => {
	const harness = loadLibrary( 'libs/PF_AutoEditRating.js' );
	const autoedit = makeElement( 'div', { class: 'autoedit' } );
	const wrapper = makeElement( 'div', {
		'data-starwidth': '24px', 'data-curvalue': '3', 'data-numstars': '5'
	} );
	const form = append( autoedit, makeElement( 'form', { class: 'autoedit-data' } ) );
	append( autoedit, makeElement( 'span', { class: 'autoedit-result' } ) );
	const ratingField = append( form, makeElement( 'input', { id: 'ratingInput', type: 'hidden', value: '3' } ) );
	append( form, makeElement( 'input', { name: 'target', value: 'Some page' } ) );
	append( form, wrapper );

	harness.context.jQuery( wrapper ).applyRatingInput();
	const call = raters( harness.calls )[ 0 ];
	let doneCalls = 0;
	call.options.rateCallback.call( call.rater, 4.5, () => {
		doneCalls++;
	} );
	assert.equal( ratingField.attrs.value, 4.5 );
	assert.equal( doneCalls, 1 );
	assert.equal( harness.calls.filter( ( c ) => c.type === 'ajax' ).length, 1 );

	harness.context.jQuery( wrapper ).applyRatingInput( 2 );
	assert.equal( raters( harness.calls ).length, 1, 'only one widget was created' );
	assert.deepEqual( call.rater.setRatings, [ 4.5, 2 ] );
} );
