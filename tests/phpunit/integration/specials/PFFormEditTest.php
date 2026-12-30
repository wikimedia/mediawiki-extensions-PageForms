<?php

use MediaWiki\Context\RequestContext;
use MediaWiki\Request\FauxRequest;
use MediaWiki\Title\Title;

/**
 * @group PageForms
 * @group PF
 * @group API
 * @group Database
 * @covers \PFFormEdit
 * @covers \PFAutoeditAPI
 */
class PFFormEditTest extends ApiTestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->editPage( 'Template:PFFormEditTest', "'''Color:''' {{{Color|}}}" );
		$this->editPage( 'Form:PFFormEditTest',
			"{{{for template|PFFormEditTest}}}\n" .
			"Color: {{{field|Color}}}\n" .
			"{{{end template}}}\n" .
			"{{{standard input|save}}} {{{standard input|preview}}} {{{standard input|changes}}}"
		);
		$this->editPage( 'PFFormEditTest page', '{{PFFormEditTest|Color=Blue}}' );
	}

	public static function provideSubmitButtons(): array {
		return [
			'Show preview' => [ 'wpPreview', 'id="wikiPreview"' ],
			'Show changes' => [ 'wpDiff', 'id="wikiDiff"' ],
		];
	}

	/**
	 * The page must be rendered only once, by MediaWiki itself, so that
	 * what BeforePageDisplay handlers add to it is not shown twice (T353546).
	 *
	 * @dataProvider provideSubmitButtons
	 */
	public function testPreviewAndDiffDoNotRenderThePageEarly( string $button, string $contentId ): void {
		$hookCalls = 0;
		$this->setTemporaryHook( 'BeforePageDisplay', static function () use ( &$hookCalls ) {
			$hookCalls++;
		} );

		$context = RequestContext::getMain();
		$context->setRequest( new FauxRequest( [
			'PFFormEditTest' => [ 'Color' => 'Green' ],
			$button => '1',
		], true ) );
		$context->setTitle( Title::makeTitle( NS_SPECIAL, 'FormEdit/PFFormEditTest/PFFormEditTest_page' ) );

		$specialPage = new PFFormEdit();
		$specialPage->setContext( $context );
		$specialPage->execute( 'PFFormEditTest/PFFormEditTest_page' );

		$this->assertSame( 0, $hookCalls,
			'BeforePageDisplay ran before MediaWiki printed the page' );
		$html = $context->getOutput()->getHTML();
		$this->assertSame( 1, substr_count( $html, $contentId ),
			'The preview or the diff is on the page once' );
		$this->assertStringContainsString( 'Green', $html );
		$this->assertSame( 1, substr_count( $html, 'id="pfForm"' ) );
	}

	/**
	 * When action=pfautoedit is the API action itself (the Ajax preview),
	 * the rendered page is still returned as the API result.
	 *
	 * @dataProvider provideSubmitButtons
	 */
	public function testApiPreviewAndDiffReturnThePage( string $button, string $contentId ): void {
		// api.php gives every API request this title.
		$this->apiContext->setTitle(
			Title::makeTitle( NS_SPECIAL, 'Badtitle/dummy title for API calls set in api.php' )
		);
		$obLevel = ob_get_level();
		try {
			[ $result ] = $this->doApiRequestWithToken( [
				'action' => 'pfautoedit',
				'form' => 'PFFormEditTest',
				'target' => 'PFFormEditTest page',
				'query' => 'PFFormEditTest[Color]=Green',
				$button => '1',
			] );
		} finally {
			// OutputPage::output() leaves its output buffer open.
			while ( ob_get_level() > $obLevel ) {
				ob_end_clean();
			}
		}

		$this->assertArrayHasKey( 'result', $result );
		$this->assertStringContainsString( $contentId, $result['result'] );
		$this->assertStringContainsString( 'Green', $result['result'] );
	}
}
