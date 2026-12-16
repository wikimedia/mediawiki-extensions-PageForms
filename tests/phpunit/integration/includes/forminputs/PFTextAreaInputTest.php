<?php

declare( strict_types=1 );

use MediaWiki\Context\RequestContext;
use MediaWiki\SpecialPage\SpecialPage;

/**
 * @covers \PFTextAreaInput
 * @group Database
 */
class PFTextAreaInputTest extends MediaWikiIntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();

		global $wgPageFormsTabIndex, $wgPageFormsFieldNum;
		$wgPageFormsTabIndex = 1;
		$wgPageFormsFieldNum = 1;
	}

	private function getHtml(
		string $curValue = '',
		bool $isMandatory = false,
		bool $isDisabled = false,
		array $extraArgs = [],
		$out = null
	): string {
		if ( $isMandatory ) {
			$extraArgs['mandatory'] = true;
		}
		$out ??= RequestContext::getMain()->getOutput();
		$input = new PFTextAreaInput( $out, 1, $curValue, 'PFTAField01', $isDisabled, $extraArgs );
		return $input->getHtmlText();
	}

	private function skipUnlessCiteAndWikiEditorAreRegistered(): void {
		$registered = RequestContext::getMain()->getOutput()
			->getResourceLoader()->getModuleNames();
		if ( !in_array( 'ext.wikiEditor', $registered ) ||
			!in_array( 'ext.cite.wikiEditor', $registered ) ) {
			$this->markTestSkipped( 'WikiEditor and Cite are required' );
		}
	}

	public function testWikiEditorLoadsCiteModuleWhenCiteIsRegistered(): void {
		$this->skipUnlessCiteAndWikiEditorAreRegistered();
		$out = RequestContext::getMain()->getOutput();

		$this->getHtml( '', false, false, [ 'editor' => 'wikieditor' ], $out );

		$this->assertContains( 'ext.wikiEditor', $out->getModules() );
		$this->assertContains( 'ext.cite.wikiEditor', $out->getModules() );
	}

	public function testWikiEditorWithCiteMarksSpecialPageBodyAsSubject(): void {
		$this->skipUnlessCiteAndWikiEditorAreRegistered();
		$out = RequestContext::getMain()->getOutput();
		$out->setTitle( SpecialPage::getTitleFor( 'FormEdit' ) );

		$this->getHtml( '', false, false, [ 'editor' => 'wikieditor' ], $out );

		$property = new ReflectionProperty( $out, 'mAdditionalBodyClasses' );
		$property->setAccessible( true );
		$this->assertContains( 'ns-subject', $property->getValue( $out ) );
	}

	public function testGetHtmlRendersTextareaElement(): void {
		$html = $this->getHtml();

		$this->assertStringContainsString( '<textarea ', $html );
		$this->assertStringContainsString( 'name="PFTAField01"', $html );
	}

	public function testGetHtmlDefaultRowsAndStyle(): void {
		$html = $this->getHtml();

		$this->assertStringContainsString( 'rows="5"', $html );
		$this->assertStringContainsString( 'cols="90"', $html );
		$this->assertStringContainsString( 'style="width: 100%"', $html );
	}

	public function testGetHtmlPreloadValueIsRenderedAsContent(): void {
		$html = $this->getHtml( 'PFTAPreloadedContent01' );

		$this->assertStringContainsString( '>PFTAPreloadedContent01</textarea>', $html );
	}

	public function testGetHtmlMandatoryAddsMandatoryFieldClass(): void {
		$html = $this->getHtml( '', true );

		$this->assertStringContainsString( 'mandatoryField', $html );
		$this->assertStringContainsString( 'mandatoryFieldSpan', $html );
	}

	public function testGetNameReturnsTextarea(): void {
		$this->assertSame( 'textarea', PFTextAreaInput::getName() );
	}
}
