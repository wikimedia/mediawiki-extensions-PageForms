<?php

use MediaWiki\Title\Title;

/**
 * @group Database
 * @covers PFFormLink
 */
class PFFormLinkTest extends MediaWikiIntegrationTestCase {

	private function getLinkUrl( string $wikitext, string $pageName = 'PFFormLinkTest' ): string {
		$result = $this->getServiceContainer()->getParser()->parse(
			$wikitext,
			Title::makeTitle( NS_MAIN, $pageName ),
			ParserOptions::newFromAnon()
		);
		$html = $result->getContentHolderText();
		$this->assertMatchesRegularExpression( '/href="([^"]*)"/', $html );
		preg_match( '/href="([^"]*)"/', $html, $matches );
		return urldecode( html_entity_decode( $matches[1] ) );
	}

	public function testQueryValuesKeepWikiLinksAndUrlsAsText(): void {
		$url = $this->getLinkUrl( '{{#formlink:form=Test|link text=Add entry'
			. '|Test[Title]=[[Nemo]] test'
			. '|Test[Link]=https://www.example.org/page}}' );

		$this->assertStringContainsString( 'Test[Title]=[[Nemo]] test', $url );
		$this->assertStringContainsString( 'Test[Link]=https://www.example.org/page', $url );
	}

	public function testQueryStringParameterKeepsWikiLinksAsText(): void {
		$url = $this->getLinkUrl( '{{#formlink:form=Test|link text=Add entry'
			. '|query string=Test[Title]=[[Nemo]] test&wpSummary=New entry}}' );

		$this->assertStringContainsString( 'Test[Title]=[[Nemo]] test', $url );
		$this->assertStringContainsString( 'wpSummary=New entry', $url );
	}

	public function testQueryStringKeepsEscapedAmpersandInValue(): void {
		$url = $this->getLinkUrl( '{{#formlink:form=Test|link text=Add entry'
			. '|query string=Foo[Bar]=Tom &amp; Jerry&Foo[Baz]=x}}' );

		$this->assertStringContainsString( 'Foo[Bar]=Tom & Jerry&Foo[Baz]=x', $url );
	}

	public function testQueryValuesDecodeCharacterReferencesFromTemplates(): void {
		// {{FULLPAGENAME}} gives "&#38;" for "&".
		$url = $this->getLinkUrl(
			'{{#formlink:form=Test|link text=Add entry|returnto={{FULLPAGENAME}}}}',
			'PFFormLinkTest & Co'
		);

		$this->assertStringContainsString( 'returnto=PFFormLinkTest & Co', $url );
	}

	public function testQueryValuesDoNotExpandEscapedWikitext(): void {
		$url = $this->getLinkUrl( '{{#formlink:form=Test|link text=Add entry'
			. '|Test[Name]=&#123;&#123;PAGENAME&#125;&#125;}}' );

		$this->assertStringContainsString( 'Test[Name]={{PAGENAME}}', $url );
	}

	public function testLinkTextIsStillParsed(): void {
		$result = $this->getServiceContainer()->getParser()->parse(
			"{{#formlink:form=Test|link text='''Add''' entry}}",
			Title::makeTitle( NS_MAIN, 'PFFormLinkTest' ),
			ParserOptions::newFromAnon()
		);

		$this->assertStringContainsString( '<b>Add</b> entry', $result->getContentHolderText() );
	}
}
