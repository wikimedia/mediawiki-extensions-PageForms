<?php

use MediaWiki\Context\RequestContext;

/**
 * @covers \PFTextWithAutocompleteInput
 */
class PFTextWithAutocompleteInputTest extends MediaWikiIntegrationTestCase {

	private static function newInput( bool $isList ): PFTextWithAutocompleteInput {
		return new PFTextWithAutocompleteInput(
			RequestContext::getMain()->getOutput(),
			'1',
			'',
			'TestTemplate[Field]',
			false,
			[ 'is_list' => $isList ]
		);
	}

	public function testMetadataIsUnaffectedByConstructedInstances(): void {
		$before = PFTextWithAutocompleteInput::getOtherPropTypesHandled();
		self::newInput( true );
		$after = PFTextWithAutocompleteInput::getOtherPropTypesHandled();

		$this->assertSame( $before, $after );
		$this->assertSame( [ '_wpg', '_str' ], $after );
	}

	public function testFormPrinterInputTypesAreDeterministic(): void {
		$first = ( new PFFormPrinter() )->getPossibleInputTypesSMW( false, '_txt' );
		self::newInput( true );
		$second = ( new PFFormPrinter() )->getPossibleInputTypesSMW( false, '_txt' );

		$this->assertSame( $first, $second );
		$this->assertNotContains( 'text with autocomplete', $second );
	}

	public function testResourceModulesFollowEachField(): void {
		$listInput = self::newInput( true );
		$singleInput = self::newInput( false );

		$this->assertSame( [], $listInput->getResourceModuleNames() );
		$this->assertSame( [ 'ext.pageforms.ooui.combobox' ], $singleInput->getResourceModuleNames() );

		// A later list field must not change what an earlier field reports.
		self::newInput( true );
		$this->assertSame( [ 'ext.pageforms.ooui.combobox' ], $singleInput->getResourceModuleNames() );
	}
}
