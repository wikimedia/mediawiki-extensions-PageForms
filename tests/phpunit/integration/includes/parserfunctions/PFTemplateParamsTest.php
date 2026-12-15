<?php

use MediaWiki\Title\Title;

/**
 * Regression test for #template_params output escaping.
 *
 * @covers \PFTemplateParams
 * @group Database
 */
class PFTemplateParamsTest extends MediaWikiIntegrationTestCase {

	/**
	 * @param string $wikitext
	 * @param Title $title
	 * @return ParserOutput
	 */
	private function parseWikitext( string $wikitext, Title $title ) {
		return $this->getServiceContainer()->getParser()->parse(
			$wikitext,
			$title,
			ParserOptions::newFromAnon()
		);
	}

	/**
	 * The function returns final HTML, so the template name and the field
	 * names must be escaped, not inserted as markup.
	 */
	public function testTemplateParamsEscapesTemplateAndFieldNames(): void {
		$result = $this->parseWikitext(
			'{{#template_params:Name <b>bold</b>}}',
			Title::newFromText( 'Template:A & B' )
		);
		$html = $result->getContentHolderText();

		$this->assertStringNotContainsString( '<b>bold</b>', $html );
		$this->assertStringContainsString( '|Name &lt;b&gt;bold&lt;/b&gt;=', $html );
		$this->assertStringContainsString( '{{A &amp; B', $html );
		$this->assertStringNotContainsString( '{{A & B', $html );
	}
}
