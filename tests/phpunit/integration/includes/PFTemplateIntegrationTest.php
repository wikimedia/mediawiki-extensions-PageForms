<?php

use MediaWiki\Page\PageProps;

/**
 * Integration tests for the parts of PFTemplate that need MediaWiki services.
 *
 * @group PageForms
 * @coversDefaultClass \PFTemplate
 *
 * @license GPL-2.0-or-later
 */
class PFTemplateIntegrationTest extends MediaWikiIntegrationTestCase {

	/**
	 * Stub the page property with a serialized value and load it.
	 *
	 * @param string $serialized
	 * @return array|null
	 */
	private function loadParamsFromProperty( string $serialized ) {
		$pageProps = $this->createMock( PageProps::class );
		$pageProps->method( 'getProperties' )->willReturn( [
			1 => [ 'PageFormsTemplateParams' => $serialized ],
		] );
		$this->setService( 'PageProps', $pageProps );

		$template = new \PFTemplate( 'PFSerializedPayloadTemplate', [] );
		$template->loadTemplateParams();
		return $template->getTemplateParams();
	}

	/**
	 * @covers ::loadTemplateParams
	 */
	public function testLoadTemplateParamsRejectsObjectPayload(): void {
		$this->assertNull( $this->loadParamsFromProperty( serialize( new \stdClass() ) ) );
	}

	/**
	 * @covers ::loadTemplateParams
	 */
	public function testLoadTemplateParamsKeepsValidArray(): void {
		$params = [
			'FieldA' => [ 'label' => 'Label A', 'property' => 'Has some property', 'list' => true ],
		];

		$this->assertSame( $params, $this->loadParamsFromProperty( serialize( $params ) ) );
	}
}
