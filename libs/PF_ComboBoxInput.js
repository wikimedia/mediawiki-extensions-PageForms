/**
 * PF_ComboBoxInput.js
 *
 * JavaScript code to use OOUI ComboBoxInput widget for comboBox.
 *
 * @class
 * @extends OO.ui.ComboBoxInputWidget
 * @param {jQuery} $
 * @param {Object} mw
 * @param {Object} pf
 * @license GNU GPL v2+
 * @author Jatin Mehta
 * @author Priyanshu Varshney
 * @author Yaron Koren
 * @author Sahaj Khandelwal
 * @author Yash Varshney
 * @author Dennis Groenewegen
 */
(function($, mw, pf) {
	let apiRequest = null;

	pf.ComboBoxInput = function(config) {
		this.config = config || {}
		OO.ui.ComboBoxInputWidget.call(this, config);
	};
	OO.inheritClass(pf.ComboBoxInput, OO.ui.ComboBoxInputWidget);

	/**
	 * Transform select/options to OOUI widget
	 *
	 * @param {HTMLElement} element
	 */
	pf.ComboBoxInput.prototype.apply = function(element) {
		const curVal = element.val(); // 'value'
		const curOptionLabel = element.find('option:selected').text();
		const curLabel = (curOptionLabel !== undefined) ? curOptionLabel : curVal;

		// Add hidden input containing the value
		const hiddenInput = new OO.ui.HiddenInputWidget({
			id: element.attr('id') + '-hidden',
			name: element.attr('name'),
			value: curVal
		});
		element.before(hiddenInput.$element);

		// Apply ComboBoxInput to the element. Omit name.
		this.setInputId(element.attr('id'));
		this.setValueAndLabel(curVal, curLabel);
		this.setInputAttribute('origname', element.attr('origname'));
		this.config['autocompletesettings'] = (element.attr('autocompletesettings') || '').replace(/\\'/g, "'");
		this.config['autocompletedatatype'] = element.attr('autocompletedatatype');
		this.config['existingvaluesonly'] = element.attr('existingvaluesonly');
		this.setInputAttribute('autocompletesettings', this.config['autocompletesettings']);
		this.setInputAttribute('placeholder', element.attr('placeholder'));
		this.setInputAttribute('tabIndex', element.attr('tabindex'));
		this.setInputAttribute('mappingproperty', element.attr('mappingproperty'));
		this.setInputAttribute('mappingtemplate', element.attr('mappingtemplate'));

		// Propagate tabindex to the OOUI widget's visible text input so that
		// keyboard navigation reaches the combobox in the correct order.
		// setInputAttribute() sets it on the underlying hidden input; we also
		// set it explicitly on $input (the visible <input>) and remove it from
		// the dropdown toggle button so focus stays on the text field.
		const tabIndexVal = element.attr('tabindex');
		if ( tabIndexVal !== undefined ) {
			this.$input.attr( 'tabindex', tabIndexVal );
			// Exclude the dropdown toggle button from the tab order; the
			// text input already opens the dropdown on focus/keypress.
			this.$element.find( '.oo-ui-indicatorElement-indicator' ).attr( 'tabindex', '-1' );
		}
		if (this.config.autocompletesettings == 'external data') {
			// this is especially set for dependent on settings
			// when the source field has external data autocompletion
			const input_id = "#" + this.getInputId();
			const name = $(input_id).attr(this.nameAttr($(input_id)));
			const positionOfBracket = name.indexOf('[');
			const sliceFirst = name.slice(0, Math.max(0, positionOfBracket));
			// Previously using substring() :
			const sliceSecond = name.slice(positionOfBracket + 1, name.length - 1);
			const data_autocomplete = sliceFirst + '|' + sliceSecond;
			this.setInputAttribute('data-autocomplete', data_autocomplete);
		}

		this.bindEvents();

		const $loadingIcon = $('<img>').attr( {
			src: mw.config.get( 'wgPageFormsScriptPath' ) + '/skins/loading.gif',
			id: 'loading-' + this.getInputId()
		} );
		$loadingIcon.hide();
		$(document.getElementById(this.getInputId())).parent().append( $loadingIcon );

		// A previously-saved value might no longer resolve to an existing
		// value (e.g. the referenced page was deleted or renamed). The server
		// renders the stored value as-is, for both local and remote sources,
		// so check it once here and flag it like a MediaWiki redlink. This
		// never modifies the value or existingvaluesonly's clear-on-blur
		// enforcement — it only marks a value that was already invalid when
		// the form loaded.
		this.markValueRedIfInvalid( curLabel );

	};

	/**
	 * Bind events (blur, focus, keyup, focusout, etc.)
	 */
	pf.ComboBoxInput.prototype.bindEvents = function() {

		this.$input.blur(() => {
			// A remote autocomplete lookup may still be in action when Tab moves
			// focus away. Wait for it to settle before judging whether the typed
			// value is an existing one; otherwise a valid value is cleared merely
			// because the response had not arrived yet.
			$.when( this.pendingValuesPromise ).always( () => {
				const presentLabel = this.$input.val().trim();
				const selectedLabel = this.$input.attr('data-label').trim();
				if (presentLabel !== selectedLabel && this.config['existingvaluesonly'] && !this.itemFound) {
					//Disallows non-existing value
					this.setValueAndLabel("", "");
				} else if (presentLabel !== selectedLabel) {
					//Update change to non-existing value
					this.setValueAndLabel(presentLabel, presentLabel);
					this.adjustWidth();
				} else {
					// Just resize input according to the value
					this.adjustWidth();
				}
			} );
		});

		this.$input.focus( () => {
			// From here on, blur's existingvaluesonly enforcement governs the
			// field's validity, not the one-time load-time check. Drop the
			// marker and cancel any still-pending load-time lookup so its
			// callback cannot re-add the marker after the user interacts.
			this.clearInvalidValueMarker();
			this.setValues();
		});

		this.$input.keyup( (event) => {
			if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown' && event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') {
				this.setValues(false);
			}
		});

		// Mouseup - click input
		this.$element.mouseup( (event) => {
			// Avoid re-fetching values if the user clicks on the scrollbar.
			if ( $( event.target ).hasClass( 'oo-ui-labelElement-label' ) ) {
				this.setValues( false );
			}
		});

		this.$element.focusout( () => {
			$( '.combobox_map_feed' ).val( this.$input.val() );
		});

	};

	/**
	 * Build the pfautocomplete API URL for a remote autocompletion source.
	 *
	 * @param {string} curValue Current value / search term
	 * @return {string}
	 */
	pf.ComboBoxInput.prototype.buildRemoteAutocompleteUrl = function( curValue ) {
		let data_source = this.config.autocompletesettings,
			my_server = mw.util.wikiScript( 'api' );
		const data_type = this.config.autocompletedatatype;

		if ( data_type === 'cargo field' ) {
			const table_and_field = data_source.split('|');
			my_server += "?action=pfautocomplete&format=json&cargo_table=" + table_and_field[0] + "&cargo_field=" + table_and_field[1] + "&substr=" + curValue;
			if ( table_and_field.length > 2 ) {
				my_server += '&cargo_where=' + table_and_field[2];
			}
		} else {
			if ( data_type === 'wikidata' ) {
				// Support for getting query values from an existing field in
				// the form (see setValues()).
				const terms = data_source.split( "&" );
				terms.forEach( (element) => {
					const subTerms = element.split( "=" );
					const matches = subTerms[1].match( /\[(.*?)\]/ );
					if ( matches ) {
						const dep_value = $( '[name="' + subTerms[1] + '"]' ).val();
						if ( dep_value && dep_value.trim().length ) {
							data_source = data_source.replace( subTerms[1], dep_value );
						}
						return;
					}
				} );
				data_source = encodeURIComponent( data_source );
			}
			my_server += "?action=pfautocomplete&format=json&" + data_type + "=" + data_source + "&substr=" + curValue;

			// Mapping property (Semantic MediaWiki)
			const mappingProperty = this.$input.attr('mappingproperty');
			if (typeof mappingProperty !== 'undefined' && mappingProperty !== false) {
				my_server += "&mappingproperty=" + mappingProperty;
			}
			// Mapping template (exclusive to autocompletion?)
			const mappingTemplate = this.$input.attr('mappingtemplate');
			if (typeof mappingTemplate !== 'undefined' && mappingTemplate !== false) {
				my_server += "&mappingtemplate=" + mappingTemplate;
			}
		}

		return my_server;
	};

	/**
	 * Mark a stored value in red if it's invalid, due to longer being an existing
	 * value in the field's autocompletion source.
	 *
	 * @param {string} displayValue Value shown in the input on form load
	 */
	pf.ComboBoxInput.prototype.markValueRedIfInvalid = function( displayValue ) {
		if ( !this.config['existingvaluesonly'] || !displayValue ) {
			return;
		}
		// External data and dependent fields have no static value list to
		// check cheaply; leave them to their normal autocomplete behaviour.
		if ( this.config['autocompletesettings'] === 'external data' || this.dependentOn() !== null ) {
			return;
		}
		this._initialCheckCancelled = false;

		if ( this.config.autocompletedatatype !== undefined ) {
			const self = this;
			// Use a dedicated request: the shared apiRequest in setValues()
			// is aborted on every new user-triggered lookup.
			this._initialCheckRequest = $.ajax({
				url: this.buildRemoteAutocompleteUrl( displayValue ),
				dataType: 'json',
				success: function( data ) {
					if ( self._initialCheckCancelled ) {
						return;
					}
					const items = ( data && data.pfautocomplete ) || [];
					const exists = items.some( ( item ) => item.title === displayValue || item.displaytitle === displayValue );
					self.$input.toggleClass( 'pfComboBoxInvalidValue', !exists );
				},
				error: function() {
					if ( self._initialCheckCancelled ) {
						return;
					}
					self.$input.toggleClass( 'pfComboBoxInvalidValue', true );
				}
			});
			return;
		}

		// Local static values: keys are the submitted values, values are the
		// displayed labels. A stored value is valid if it matches either.
		const allValues = mw.config.get('wgPageFormsAutocompleteValues') || {};
		const values = allValues[ this.config['autocompletesettings'] ] || {};
		const found = Object.keys( values ).some( ( key ) => key === displayValue || values[ key ] === displayValue );
		this.$input.toggleClass( 'pfComboBoxInvalidValue', !found );
	};

	/**
	 * Remove the load-time redlink marker and cancel a pending lookup.
	 * Called once the user focuses the field, when blur's own
	 * existingvaluesonly enforcement takes over.
	 */
	pf.ComboBoxInput.prototype.clearInvalidValueMarker = function() {
		this._initialCheckCancelled = true;
		if ( this._initialCheckRequest ) {
			this._initialCheckRequest.abort();
			this._initialCheckRequest = null;
		}
		this.$input.removeClass( 'pfComboBoxInvalidValue' );
	};

	/**
	 * Sets the values for combobox
	 *
	 * @param {boolean} showAllValues
	 */
	pf.ComboBoxInput.prototype.setValues = function( showAllValues = true ) {
		let input_id = "#" + this.getInputId(),
			values = [],
			dep_on = this.dependentOn(),
			self = this,
			data,
			i,
			curValue,
			my_server,
			wgPageFormsAutocompleteOnAllChars = mw.config.get( 'wgPageFormsAutocompleteOnAllChars' );

		// First, handle "show on select" stuff.
		const $parentSpan = $(input_id).closest('span');
		if ( $parentSpan.hasClass('pfShowIfSelected') ) {
			mw.hook('pf.comboboxChange').fire($parentSpan);
		}

		this.itemFound = false;
		this.pendingValuesPromise = null;
		if (this.config.autocompletedatatype !== undefined) {
			curValue = this.getValue(); // current label or substring being typed
			const curHiddenVal = this.getHiddenInputValue(); //submitted

			if (curValue.length == 0) {
				values.push({
					data: self.getHiddenInputValue(),
					label: mw.message('pf-autocomplete-input-too-short', 1).text(),
					disabled: true
				});
				this.setOptions(values);
				return;
			}

			my_server = this.buildRemoteAutocompleteUrl( curValue );

			apiRequest = $.ajax({
				url: my_server,
				dataType: 'json',
				beforeSend: function() {
					if ( apiRequest !== null ) {
						apiRequest.abort();
					}
					$( '#loading-' + input_id.replace( '#', '' ) ).show();
				},
				success: function(Data) {
					$( '#loading-' + input_id.replace( '#', '' ) ).hide();
					if (Data.pfautocomplete !== undefined) {
						Data = Data.pfautocomplete;
						if (Data.length == 0) {
							// All "no matches" placeholders below use "data: null" on
							// purpose: ComboBoxInputWidget#onMenuItemsChange looks up an
							// item by data === getValue() and selects/highlights it even
							// when disabled. A placeholder matching the current value
							// would be selected and make the menu swallow the next Tab
							// keypress instead of moving focus.
							values.push({
								data: null,
								label: mw.message('pf-autocomplete-no-matches').text(),
								disabled: true
							});
						} else {
							for ( i = 0; i < Data.length; i++ ) {
								const optionVal = Data[i].title;
								const optionLabel = (Data[i].displaytitle !== undefined) ? Data[i].displaytitle : Data[i].title;
								if (optionLabel == curValue) {
									self.itemFound = true;
								}
								const item = {
									data: optionVal,
									label: optionLabel,
									highlighted: self.highlightText(optionLabel),
									disabled: false
								};
								values.push(item);
							}
						}
					} else {
						values.push({
							data: null,
							label: mw.message('pf-autocomplete-no-matches').text(),
							disabled: true
						});
					}
					self.setOptions(values);
				}
			});
			// Track the in-action request so blur can wait for itemFound to be
			// resolved (see bindEvents).
			this.pendingValuesPromise = apiRequest;
		} else {
			// Autocompletedatatype undefined
			if (dep_on === null) {
				if (this.config['autocompletesettings'] === 'external data') {
					// External data
					curValue = this.getValue();
					if ( showAllValues ) {
						curValue = "";
					}
					const name = $(input_id).attr(this.nameAttr($(input_id)));
					const wgPageFormsEDSettings = mw.config.get('wgPageFormsEDSettings');
					const edgValues = mw.config.get('edgValues');
					data = {};
					if (wgPageFormsEDSettings[name].title !== undefined && wgPageFormsEDSettings[name].title !== "") {
						data.title = edgValues[wgPageFormsEDSettings[name].title];
						if (data.title !== undefined && data.title !== null) {
							i = 0;
							data.title.forEach(() => {
								if ( data.title[i] == curValue ) {
									self.itemFound = true;
								}
								if (wgPageFormsAutocompleteOnAllChars) {
									if (self.getConditionForAutocompleteOnAllChars(data.title[i], curValue)) {
										values.push({
											data: data.title[i],
											label: data.title[i],
											highlighted: self.highlightText(data.title[i])
										});
									}
								} else {
									if (self.checkIfAnyWordStartsWithInputValue(data.title[i], curValue)) {
										values.push({
											data: data.title[i],
											label: data.title[i],
											highlighted: self.highlightText(data.title[i])
										});
									}
								}
								i++;
							});
						}
					}
				} else {
					// Local autocompletion, not dependent, not external data
					const wgPageFormsAutocompleteValues = mw.config.get('wgPageFormsAutocompleteValues');
					data = wgPageFormsAutocompleteValues[this.config['autocompletesettings']];
					curValue = this.getValue();
					if ( showAllValues ) {
						curValue = "";
					}
					const arrayType = (Array.isArray(data)) ? 'indexed' : 'associative';
					if (Array.isArray(data) || typeof data == 'object') {
						for (const key in data) {
							const optionVal = (arrayType == 'indexed') ? data[key] : key;
							const optionLabel = data[key];
							if (optionLabel == curValue) {
								self.itemFound = true;
							}
							if (
								(wgPageFormsAutocompleteOnAllChars && (this.getConditionForAutocompleteOnAllChars(optionLabel, curValue))) ||
								(this.checkIfAnyWordStartsWithInputValue(optionLabel, curValue))
							) {
								values.push({
									data: optionVal,
									label: optionLabel,
									highlighted: this.highlightText(optionLabel)
								});
							}
						}
					}
				}
			} else {
				// Dependent field autocompletion (dep_on is not null)
				const dep_field_opts = this.getDependentFieldOpts(dep_on);
				my_server = mw.config.get('wgScriptPath') + "/api.php";
				my_server += "?action=pfautocomplete&format=json";
				// URL depends on whether Cargo or Semantic MediaWiki
				// is being used.
				if (dep_field_opts.prop !== undefined && dep_field_opts.base_prop !== undefined && dep_field_opts.base_value !== undefined) {
					if (!dep_field_opts.prop.includes('|')) {
						// SMW
						my_server += "&property=" + dep_field_opts.prop + "&baseprop=" + dep_field_opts.base_prop + "&basevalue=" + dep_field_opts.base_value;
					} else {
						// Cargo
						const cargoTableAndFieldStr = dep_field_opts.prop;
						const cargoTableAndField = cargoTableAndFieldStr.split('|');
						const cargoTable = cargoTableAndField[0];
						const cargoField = cargoTableAndField[1];
						const baseCargoTableAndFieldStr = dep_field_opts.base_prop;
						const baseCargoTableAndField = baseCargoTableAndFieldStr.split('|');
						const baseCargoTable = baseCargoTableAndField[0];
						const baseCargoField = baseCargoTableAndField[1];
						my_server += "&cargo_table=" + cargoTable + "&cargo_field=" + cargoField + "&base_cargo_table=" + baseCargoTable + "&base_cargo_field=" + baseCargoField + "&basevalue=" + dep_field_opts.base_value;
					}

					$.ajax({
						url: my_server,
						dataType: 'json',
						async: false,
						success: function(response) {
							if ( response.error !== undefined || response.pfautocomplete.length == 0 ) {
								values.push({
									data: null,
									label: mw.message('pf-autocomplete-no-matches').text(),
									disabled: true
								});
								return values;
							}
							response.pfautocomplete.forEach((item) => {
								curValue = self.getValue();
								if ( item.displaytitle == curValue || item.title == curValue ) {
									self.itemFound = true;
								}
								if (wgPageFormsAutocompleteOnAllChars) {
									// dependent
									if (item.displaytitle !== undefined) {
										if (self.getConditionForAutocompleteOnAllChars(item.displaytitle, curValue)) {
											values.push({
												data: item.displaytitle,
												label: item.displaytitle,
												highlighted: self.highlightText(item.displaytitle)
											});
										}
									} else {
										// no displaytitle
										if (self.getConditionForAutocompleteOnAllChars(item.title, curValue)) {
											values.push({
												data: item.title,
												label: item.title,
												highlighted: self.highlightText(item.title)
											});
										}
									}
								} else {
									// dependent, wgPageFormsAutocompleteOnAllChars = false
									if (item.displaytitle !== undefined) {
										if (self.checkIfAnyWordStartsWithInputValue(item.displaytitle, curValue)) {
											values.push({
												data: item.displaytitle,
												label: item.displaytitle,
												highlighted: self.highlightText(item.displaytitle)
											});
										}
									} else {
										// displaytitle undefined
										if (self.checkIfAnyWordStartsWithInputValue(item.title, curValue)) {
											values.push({
												data: item.title,
												label: item.title,
												highlighted: self.highlightText(item.title)
											});
										}
									}
								}
							});
							return values;
						}
					});
				} else {
					// this condition will come when the wrong parameters are used in form definition
					values.push({
						data: null,
						label: mw.message('pf-autocomplete-no-matches').text(),
						disabled: true
					});
				}
			}
			if (values.length == 0) {
				values.push({
					data: null,
					label: mw.message('pf-autocomplete-no-matches').text(),
					disabled: true
				});
			}
			this.setOptions(values);
		}
	};

	/**
	 * Returns the name attribute of the field depending on
	 * whether it is a part of a multiple instance template or not
	 *
	 * @param {HTMLElement} element
	 *
	 * @return {string}
	 */
	pf.ComboBoxInput.prototype.nameAttr = function(element) {
		return this.partOfMultiple(element) ? "origname" : "name";
	};

	/**
	 * Checks whether the field is part of a multiple instance template or not
	 *
	 * @param {HTMLElement} element
	 *
	 * @return {boolean}
	 */
	pf.ComboBoxInput.prototype.partOfMultiple = function(element) {
		return element.attr("origname") !== undefined ? true : false;
	};

	/**
	 * If a field is dependent on some other field in the form
	 * then it returns its name.
	 *
	 * @return {string}
	 */
	pf.ComboBoxInput.prototype.dependentOn = function() {
		const input_id = "#" + this.getInputId();
		const name_attr = this.nameAttr($(input_id));
		const name = $(input_id).attr(name_attr);

		const wgPageFormsDependentFields = mw.config.get('wgPageFormsDependentFields');
		for (let i = 0; i < wgPageFormsDependentFields.length; i++) {
			const dependentFieldPair = wgPageFormsDependentFields[i];
			if (dependentFieldPair[1] === name) {
				return dependentFieldPair[0];
			}
		}
		return null;
	};

	/**
	 * Gives dependent field options which include
	 * property, base property and base value
	 *
	 * @param {string} dep_on
	 *
	 * @return {Object} dep_field_opts
	 */
	pf.ComboBoxInput.prototype.getDependentFieldOpts = function(dep_on) {
		const input_id = "#" + this.getInputId();
		const dep_field_opts = {};
		let $baseElement;
		if (this.partOfMultiple($(input_id))) {
			$baseElement = $(input_id).closest(".multipleTemplateInstance")
				.find('[origname ="' + dep_on + '" ]');
		} else {
			$baseElement = $('[name ="' + dep_on + '" ]');
		}
		dep_field_opts.base_value = $baseElement.val();
		dep_field_opts.base_prop = mw.config.get('wgPageFormsFieldProperties')[dep_on] ||
			(
				$baseElement.attr("autocompletesettings") == 'external data' ?
				$baseElement.attr("data-autocomplete") : $baseElement.attr("autocompletesettings")
			);
		dep_field_opts.prop = $(input_id).attr("autocompletesettings").split(",")[0];

		return dep_field_opts;
	};

	/**
	 * Returns the array of names of fields in the form which are dependent
	 * on the field passed as a param to this function,
	 *
	 * @param {HTMLElement} element
	 *
	 * @return {Array} dependent_on_me (associative array)
	 */
	pf.ComboBoxInput.prototype.dependentOnMe = function() {
		const input_id = "#" + this.getInputId();
		const name_attr = this.nameAttr($(input_id));
		const name = $(input_id).attr(name_attr);
		const dependent_on_me = [];
		const wgPageFormsDependentFields = mw.config.get('wgPageFormsDependentFields');
		for (let i = 0; i < wgPageFormsDependentFields.length; i++) {
			const dependentFieldPair = wgPageFormsDependentFields[i];
			if (dependentFieldPair[0] === name) {
				dependent_on_me.push(dependentFieldPair[1]);
			}
		}

		return dependent_on_me;
	};

	pf.ComboBoxInput.prototype.highlightText = function(suggestion) {
		return new OO.ui.HtmlSnippet( pf.highlightText( this.getValue(), suggestion ) );
	};

	pf.ComboBoxInput.prototype.checkIfAnyWordStartsWithInputValue = function(string, curValue) {
		const wordSeparators = [
			'/', '(', ')', '|', 's'
		].map((p) => "\\" + p).concat('^', '-', "'", '"');
		const regex = new RegExp('(' + wordSeparators.join('|') + ')' + curValue.toLowerCase());
		return string.toString().toLowerCase().match(regex) !== null;
	};

	pf.ComboBoxInput.prototype.getConditionForAutocompleteOnAllChars = function(str, curStr) {
		return str.toString().toLowerCase().includes(curStr.toLowerCase());
	};

	pf.ComboBoxInput.prototype.setInputAttribute = function(attr, value) {
		if (typeof value !== 'undefined' && value !== false) {
			this.$input.attr(attr, value);
		}
	};

	/**
	 * Override default to handle menu item 'choose' event
	 * Update two inputs to clicked item
	 * Use getTitle not getLabel to get non-highlighted label
	 *
	 * @param {OO.ui.MenuOptionWidget} item Selected item
	 */
	pf.ComboBoxInput.prototype.onMenuChoose = function(item) {
		const inputVal = item.getData();
		const inputLabel = item.getTitle();
		const inputId = this.getInputId();
		this.$input.attr("data-input-id", inputId);
		this.setValueAndLabel(inputVal, inputLabel);
		this.adjustWidth();
		// The user explicitly picked an existing value, so mark it as found.
		// Otherwise a blur triggered by Tab could clear an existingvaluesonly
		// field because the typed search term never equals the chosen label.
		this.itemFound = true;
		// Abort an in-action remote lookup so a late response cannot re-render
		// the menu and discard the value just chosen.
		if ( apiRequest !== null ) {
			apiRequest.abort();
			apiRequest = null;
		}
	};

	/**
	 * Return hidden input associated with combobox, which contains the value
	 * Accepts id of combobox input
	 *
	 * @return {HTMLElement}
	 */
	pf.ComboBoxInput.prototype.getHiddenInput = function() {
		const inputId = this.getInputId();
		return this.$input.closest('.comboboxSpan').find('#' + inputId + '-hidden');
	};

	pf.ComboBoxInput.prototype.getHiddenInputValue = function() {
		const inputId = this.getInputId();
		const $hiddenInput = this.$input.closest('.comboboxSpan').find('#' + inputId + '-hidden');
		return $hiddenInput.val();
	};

	/**
	 * Set value and label for combobox and hidden input
	 *
	 * @param {string} val
	 * @param {string} label
	 */
	pf.ComboBoxInput.prototype.setValueAndLabel = function(val, label) {
		const hiddenInput = this.getHiddenInput();
		$(hiddenInput).val(val);
		this.setValue(label);
		this.setTitle(label);
		this.$input.attr('data-value', val); // required as reference
		this.$input.attr('data-label', label); // required as reference
		const stringType = (val == label) ? 'value' : 'label';
		this.updateStringType(stringType);
	};

	/**
	 * Override default to create options in dropdown
	 * Allow for values, labels, highlighted text and boolean 'disabled'
	 *
	 * @param {Object[]} options
	 * @return {OO.ui.Widget}
	 */
	pf.ComboBoxInput.prototype.setOptions = function(options) {
		this.getMenu()
			.clearItems()
			.addItems(options.map((opt) => {
				const isDisabled = (opt.disabled !== undefined) ? opt.disabled : false;
				const label = (opt.label !== undefined) ? opt.label : opt.data;
				const highlighted = (opt.highlighted !== undefined) ? opt.highlighted : label;
				return new OO.ui.MenuOptionWidget({
					data: opt.data,
					label: highlighted,
					title: label,
					disabled: isDisabled
				});
			}));
		return this;
	};

	/**
	 * Allow for distinct styling of labels and values
	 * Assume 'label' when value and label are not identical
	 * Not fully reality-proof as displaytitle may be
	 * identical with pagename
	 *
	 * @param {string} newType
	 */
	pf.ComboBoxInput.prototype.updateStringType = function(newType) {
		const className = 'pf-string-type--' + newType;
		// The following classes are used here:
		// * pf-string-type--label
		// * pf-string-type--value
		this.$input.removeClass([ 'pf-string-type--label', 'pf-string-type--value' ]).addClass([ className ]);
		this.setInputAttribute('data-string-type', newType);
	};

	pf.ComboBoxInput.prototype.adjustWidth = function() {
		const suggWidth = this.getValue().length * 11;
		this.$element.css("width", "100%");
		const maxWidth = parseInt(this.$element.css("width"));
		const newWidth = (suggWidth >= maxWidth) ? maxWidth : suggWidth;
		this.$element.css("width", newWidth);
	};

}(jQuery, mediaWiki, pageforms));
