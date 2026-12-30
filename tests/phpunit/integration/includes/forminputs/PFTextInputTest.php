<?php
/**
 * Regression test for the upload link built by PFTextInput.
 *
 * @covers \PFTextInput
 * @group Database
 */
class PFTextInputTest extends MediaWikiIntegrationTestCase {
	/**
	 * The default filename becomes a query parameter of the upload link, so
	 * it has to be encoded: "&" would otherwise start a new parameter and a
	 * space would cut the name short.
	 */
	public function testDefaultFilenameIsUrlEncodedInUploadLink(): void {
		$this->setMwGlobals( 'wgPageFormsSimpleUpload', false );
		$html = \PFTextInput::uploadableHTML( 'input_1', null, 'Fish & Chips.jpg' );
		$this->assertStringContainsString( 'wpDestFile=Fish+%26+Chips.jpg', $html );
		$this->assertStringNotContainsString( 'wpDestFile=Fish & Chips.jpg', $html );
	}
}
