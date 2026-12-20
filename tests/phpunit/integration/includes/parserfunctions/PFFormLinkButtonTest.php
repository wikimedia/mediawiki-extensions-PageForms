<?php

use MediaWiki\MainConfigNames;
use MediaWiki\Title\Title;

/**
 * @group Database
 * @covers PFFormLink
 */
class PFFormLinkButtonTest extends MediaWikiIntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->overrideConfigValues( [
			MainConfigNames::Script => '/w/index.php',
			MainConfigNames::ArticlePath => '/wiki/$1',
		] );
	}

	/**
	 * Returns the "action" and "method" of the button's form, and the
	 * names and values of its hidden inputs.
	 */
	private function getButtonForm( string $wikitext ): array {
		$html = $this->getServiceContainer()->getParser()->parse(
			$wikitext,
			Title::makeTitle( NS_MAIN, 'PFFormLinkButtonTest' ),
			ParserOptions::newFromAnon()
		)->getContentHolderText();

		$this->assertMatchesRegularExpression( '/<form [^>]*action="([^"]*)"/', $html );
		preg_match( '/<form [^>]*action="([^"]*)"[^>]*method="([^"]*)"/', $html, $matches );
		$hiddenInputs = [];
		preg_match_all( '/<input [^>]*type="hidden"[^>]*>/', $html, $inputs );
		foreach ( $inputs[0] as $input ) {
			preg_match( '/name="([^"]*)"/', $input, $name );
			preg_match( '/value="([^"]*)"/', $input, $value );
			$hiddenInputs[html_entity_decode( $name[1] )] = html_entity_decode( $value[1] );
		}
		return [ html_entity_decode( $matches[1] ), $matches[2], $hiddenInputs ];
	}

	public function testGetButtonWithoutFormNameKeepsTarget(): void {
		[ $action, $method, $hidden ] = $this->getButtonForm(
			'{{#formlink:target=Some page|link text=Edit|link type=button}}'
		);

		$this->assertSame( 'get', $method );
		$this->assertSame( '/w/index.php', $action );
		$this->assertSame( [ 'title' => 'Special:FormEdit', 'target' => 'Some page' ], $hidden );
	}

	public function testGetButtonKeepsTitleWithIndexPhpUrls(): void {
		$this->overrideConfigValue( MainConfigNames::ArticlePath, '/w/index.php?title=$1' );

		[ $action, , $hidden ] = $this->getButtonForm(
			'{{#formlink:form=Test|link text=Add|link type=button|query string=preload=Stub}}'
		);

		$this->assertSame( '/w/index.php', $action );
		$this->assertSame( [ 'title' => 'Special:FormEdit/Test', 'preload' => 'Stub' ], $hidden );
	}

	public function testGetButtonWithSlashInFormNameKeepsFormAndTarget(): void {
		[ $action, , $hidden ] = $this->getButtonForm(
			'{{#formlink:form=Test/Sub|target=Some page|link text=Add|link type=button}}'
		);

		$this->assertSame( '/w/index.php', $action );
		$this->assertSame(
			[ 'title' => 'Special:FormEdit', 'form' => 'Test/Sub', 'target' => 'Some page' ],
			$hidden
		);
	}

	public function testGetButtonWithShortUrlIsUnchanged(): void {
		[ $action, , $hidden ] = $this->getButtonForm(
			'{{#formlink:form=Test|link text=Add|link type=button|query string=preload=Stub}}'
		);

		$this->assertSame( '/wiki/Special:FormEdit/Test', $action );
		$this->assertSame( [ 'preload' => 'Stub' ], $hidden );
	}

	public function testPostButtonKeepsQueryStringInAction(): void {
		[ $action, $method, $hidden ] = $this->getButtonForm(
			'{{#formlink:target=Some page|link text=Edit|link type=post button}}'
		);

		$this->assertSame( 'post', $method );
		$this->assertSame( '/w/index.php?title=Special:FormEdit&target=Some+page', $action );
		$this->assertSame( [], $hidden );
	}
}
