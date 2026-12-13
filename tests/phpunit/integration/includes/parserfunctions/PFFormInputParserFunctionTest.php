<?php

use MediaWiki\Title\Title;

/**
 * @group Database
 * @covers PFFormInputParserFunction
 * @covers PFAutoEdit::convertQueryString
 */
class PFFormInputParserFunctionTest extends MediaWikiIntegrationTestCase {

	/**
	 * Returns the hidden inputs of the #forminput form, as name => value.
	 */
	private function getHiddenInputs( string $wikitext, string $pageName = 'PFFormInputTest' ): array {
		$result = $this->getServiceContainer()->getParser()->parse(
			$wikitext,
			Title::makeTitle( NS_MAIN, $pageName ),
			ParserOptions::newFromAnon()
		);
		$doc = new DOMDocument();
		$doc->loadHTML(
			'<html><meta charset="utf-8"><body>' . $result->getContentHolderText() . '</body></html>',
			LIBXML_NOERROR
		);
		$inputs = [];
		foreach ( $doc->getElementsByTagName( 'input' ) as $input ) {
			if ( $input->getAttribute( 'type' ) === 'hidden' ) {
				$inputs[$input->getAttribute( 'name' )] = $input->getAttribute( 'value' );
			}
		}
		return $inputs;
	}

	public function testQueryStringKeepsEscapedAmpersandInValue(): void {
		$inputs = $this->getHiddenInputs( '{{#forminput:form=Test'
			. '|query string=Foo[Bar]=Tom &amp; Jerry&Foo[Baz]=x}}' );

		$this->assertSame( 'Tom & Jerry', $inputs['Foo[Bar]'] ?? null );
		$this->assertSame( 'x', $inputs['Foo[Baz]'] ?? null );
	}

	public function testQueryStringKeepsAmpersandFromPageName(): void {
		// {{PAGENAME}} gives "&#38;" for "&".
		$inputs = $this->getHiddenInputs(
			'{{#forminput:form=Test|query string=Foo[Page]={{PAGENAME}}&Foo[Baz]=x}}',
			'PFFormInputTest & Co'
		);

		$this->assertSame( 'PFFormInputTest & Co', $inputs['Foo[Page]'] ?? null );
		$this->assertSame( 'x', $inputs['Foo[Baz]'] ?? null );
	}

	public function testOtherValuesAreStillDecoded(): void {
		$inputs = $this->getHiddenInputs( '{{#forminput:form=Test'
			. '|super_page=Test &#39; quotes &#34; in title}}' );

		$this->assertSame( 'Test \' quotes " in title', $inputs['super_page'] ?? null );
	}

	public function testValuesDecodeCharacterReferencesFromTemplates(): void {
		// {{PAGENAME}} gives "&#38;" for "&" and "&#39;" for "'".
		$inputs = $this->getHiddenInputs(
			'{{#forminput:form=Test|Foo[Page]={{PAGENAME}}|returnto={{FULLPAGENAME}}}}',
			'PFFormInputTest & Co\'s page'
		);

		$this->assertSame( 'PFFormInputTest & Co\'s page', $inputs['Foo[Page]'] ?? null );
		$this->assertSame( 'PFFormInputTest & Co\'s page', $inputs['returnto'] ?? null );
	}

	public function testValuesDoNotExpandEscapedWikitext(): void {
		$inputs = $this->getHiddenInputs( '{{#forminput:form=Test'
			. '|Foo[Name]=&#123;&#123;PAGENAME&#125;&#125;}}' );

		$this->assertSame( '{{PAGENAME}}', $inputs['Foo[Name]'] ?? null );
	}

	public function testConvertQueryStringKeepsEncodedAmpersands(): void {
		$this->assertSame(
			[ 'Foo' => [ 'A' => 'Tom & Jerry', 'B' => 'Tom & Jerry', 'C' => 'Tom & Jerry', 'D' => 'x' ] ],
			PFAutoEdit::convertQueryString(
				'Foo[A]=Tom &amp; Jerry&Foo[B]=Tom &#38; Jerry&Foo[C]=Tom &#x26; Jerry&Foo[D]=x',
				[]
			)
		);
	}

	private function parseFormInput( string $wikitext ): string {
		$result = $this->getServiceContainer()->getParser()->parse(
			$wikitext,
			Title::newFromText( 'PFFormInputTestPage' ),
			ParserOptions::newFromAnon()
		);
		return $result->getContentHolderText();
	}

	/**
	 * Autocomplete ids must be unique within one page.
	 *
	 * @covers PFFormInputParserFunction::run
	 */
	public function testAutocompleteIdsAreUniqueWithinOnePage(): void {
		$html = $this->parseFormInput(
			'{{#forminput:form=PFInputForm|autocomplete on category=MyCategory}}' .
			'{{#forminput:form=PFInputForm|autocomplete on category=OtherCategory}}'
		);

		$this->assertStringContainsString( 'id="input_1"', $html );
		$this->assertStringContainsString( 'id="input_2"', $html );
	}

	/**
	 * The counter is scoped to a parse, so a later page starts from 1 again
	 * instead of inheriting the previous page's ids.
	 *
	 * @covers PFFormInputParserFunction::run
	 */
	public function testAutocompleteIdsRestartForEachParse(): void {
		$wikitext = '{{#forminput:form=PFInputForm|autocomplete on category=MyCategory}}';

		$this->assertStringContainsString( 'id="input_1"', $this->parseFormInput( $wikitext ) );
		$this->assertStringContainsString( 'id="input_1"', $this->parseFormInput( $wikitext ) );
	}
}
