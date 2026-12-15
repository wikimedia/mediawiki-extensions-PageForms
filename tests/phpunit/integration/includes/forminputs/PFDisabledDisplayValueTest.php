<?php

/**
 * Regression tests for resolving DisplayTitle in disabled form inputs.
 *
 * @covers \PFValuesUtils::resolveDisabledDisplayValue
 * @covers \PFTextInput::getHTML
 * @group Database
 */
class PFDisabledDisplayValueTest extends MediaWikiIntegrationTestCase {

	protected function setUp(): void {
		$GLOBALS['wgPageFormsTabIndex'] = 1;
		$GLOBALS['wgPageFormsFieldNum'] = 1;
		parent::setUp();
	}

	public function testPossibleValueLabelIsUsed() {
		$this->assertSame(
			'Label Foo',
			PFValuesUtils::resolveDisabledDisplayValue(
				'Foo', null, [ 'possible_values' => [ 'Foo' => 'Label Foo' ] ]
			)
		);
	}

	public function testDisplayTitleIsUsedForPageTypeValue() {
		$this->setMwGlobals( 'wgRestrictDisplayTitle', false );
		$this->editPage( 'PF Disabled Display Source', '{{DISPLAYTITLE:Shiny title}}' );

		$this->assertSame(
			'Shiny title',
			PFValuesUtils::resolveDisabledDisplayValue(
				'PF Disabled Display Source', null, [ 'property_type' => '_wpg' ]
			)
		);
	}

	public function testPlainValueIsUnchanged() {
		$this->assertSame( 'plain', PFValuesUtils::resolveDisabledDisplayValue( 'plain', null, [] ) );
	}

	public function testListValuesAreResolvedOneByOne() {
		$this->assertSame(
			'A; B',
			PFValuesUtils::resolveDisabledDisplayValue(
				'One; Two', ';', [ 'possible_values' => [ 'One' => 'A', 'Two' => 'B' ] ]
			)
		);
	}

	public function testDisabledTextInputShowsDisplayTitle() {
		$this->setMwGlobals( 'wgRestrictDisplayTitle', false );
		$this->editPage( 'PF Disabled Text Source', '{{DISPLAYTITLE:Shiny title}}' );

		$html = \PFTextInput::getHTML(
			'PF Disabled Text Source', 'pf_test_disabled', false, true,
			[ 'property_type' => '_wpg' ]
		);

		$this->assertStringContainsString( 'value="Shiny title"', $html );
	}
}
