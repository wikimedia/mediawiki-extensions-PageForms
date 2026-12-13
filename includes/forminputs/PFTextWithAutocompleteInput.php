<?php
/**
 * @file
 * @ingroup PF
 */

/**
 * @ingroup PFFormInput
 */
class PFTextWithAutocompleteInput extends PFTextInput {
	/**
	 * Metadata methods take no arguments, so they must not depend on a field
	 * instance having been constructed earlier in the process.
	 */
	private const DEFAULT_ALIAS = 'PFComboBoxInput';

	public static function getName(): string {
		return 'text with autocomplete';
	}

	public function __construct(
		OutputPage $out, $input_number, $cur_value, $input_name, $disabled, array $other_args
	) {
		parent::__construct( $out, $input_number, $cur_value, $input_name, $disabled, $other_args );
	}

	public static function getDefaultPropTypes() {
		return call_user_func( self::getAlias() . "::getDefaultPropTypes" );
	}

	public static function getOtherPropTypesHandled() {
		return call_user_func( self::getAlias() . "::getOtherPropTypesHandled" );
	}

	public static function getDefaultPropTypeLists() {
		return call_user_func( self::getAlias() . "::getDefaultPropTypeLists" );
	}

	public static function getOtherPropTypeListsHandled() {
		return call_user_func( self::getAlias() . "::getOtherPropTypeListsHandled" );
	}

	public static function getDefaultCargoTypes() {
		return call_user_func( self::getAlias() . "::getDefaultCargoTypes" );
	}

	public static function getOtherCargoTypesHandled() {
		return call_user_func( self::getAlias() . "::getOtherCargoTypesHandled" );
	}

	public static function getDefaultCargoTypeLists() {
		return call_user_func( self::getAlias() . "::getDefaultCargoTypeLists" );
	}

	public static function getOtherCargoTypeListsHandled() {
		return call_user_func( self::getAlias() . "::getOtherCargoTypeListsHandled" );
	}

	public static function getHTML( $cur_value, $input_name, $is_mandatory, $is_disabled, array $other_args ) {
		$alias = static::getAliasForArgs( $other_args );
		return call_user_func(
			$alias . "::getHTML", $cur_value, $input_name, $is_mandatory, $is_disabled, $other_args
		);
	}

	public static function getAutocompletionParameters() {
		$params = PFEnumInput::getValuesParameters();
		$params[] = [
			'name' => 'values from url',
			'type' => 'string',
			'description' => wfMessage( 'pf_forminputs_valuesfromurl' )->text()
		];
		$params[] = [
			'name' => 'list',
			'type' => 'boolean',
			'description' => wfMessage( 'pf_forminputs_list' )->text()
		];
		$params[] = [
			'name' => 'delimiter',
			'type' => 'string',
			'description' => wfMessage( 'pf_forminputs_delimiter' )->text()
		];
		return $params;
	}

	public static function getParameters() {
		$params = parent::getParameters();
		$params = array_merge( $params, self::getAutocompletionParameters() );
		return $params;
	}

	/**
	 * Alias used by the no-argument metadata methods. Kept overridable for
	 * subclasses, but deliberately fixed so registration is deterministic.
	 *
	 * @return string
	 */
	protected static function getAlias() {
		return self::DEFAULT_ALIAS;
	}

	/**
	 * Alias for a particular field, derived from its arguments rather than
	 * from state left behind by an earlier field.
	 *
	 * @param array $other_args
	 * @return string
	 */
	protected static function getAliasForArgs( array $other_args ): string {
		$isList = array_key_exists( 'is_list', $other_args ) && $other_args['is_list'] == true;
		return $isList ? 'PFTokensInput' : self::DEFAULT_ALIAS;
	}

	/**
	 * Returns the HTML code to be included in the output page for this input.
	 * @return string
	 */
	public function getHtmlText(): string {
		return self::getHTML(
			$this->mCurrentValue,
			$this->mInputName,
			$this->mIsMandatory,
			$this->mIsDisabled,
			$this->mOtherArgs
		);
	}

	public function getResourceModuleNames() {
		// It would have been better to call the getResourceModuleNames()
		// methods for these two classes directly, but that's a little
		// tricky to do because (for no good reason) this is not a
		// static method.
		if ( static::getAliasForArgs( $this->mOtherArgs ) === 'PFTokensInput' ) {
			return [];
		} else {
			return [ 'ext.pageforms.ooui.combobox' ];
		}
	}

}
