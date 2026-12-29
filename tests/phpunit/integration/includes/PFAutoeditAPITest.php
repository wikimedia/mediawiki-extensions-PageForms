<?php

use MediaWiki\Request\FauxRequest;

/**
 * @group PageForms
 * @group PF
 * @covers \PFAutoeditAPI
 */
class PFAutoeditAPITest extends MediaWikiIntegrationTestCase {

	/**
	 * @covers \PFAutoeditAPI::addToArray
	 */
	public function testAddToArrayPreservesScalarValueWhenIsListArrivesAfter(): void {
		$data = [];
		PFAutoeditAPI::addToArray( $data, 'Journaleintrag[Objekt]', 'Testdorf [Test:Objekt_2]' );
		PFAutoeditAPI::addToArray( $data, 'Journaleintrag[Objekt][is_list]', '1' );

		$this->assertSame(
			[
				'Journaleintrag' => [
					'Objekt' => [
						0 => 'Testdorf [Test:Objekt_2]',
						'is_list' => '1',
					],
				],
			],
			$data
		);
	}

	/**
	 * @covers \PFAutoeditAPI::addToArray
	 */
	public function testAddToArrayPreservesScalarValueWhenIsListArrivesBefore(): void {
		$data = [];
		PFAutoeditAPI::addToArray( $data, 'Journaleintrag[Objekt][is_list]', '1' );
		PFAutoeditAPI::addToArray( $data, 'Journaleintrag[Objekt]', 'Testdorf [Test:Objekt_2]' );

		$this->assertSame(
			[
				'Journaleintrag' => [
					'Objekt' => [
						'is_list' => '1',
						0 => 'Testdorf [Test:Objekt_2]',
					],
				],
			],
			$data
		);
	}

	/**
	 * @covers \PFAutoeditAPI::addToArray
	 */
	public function testAddToArrayIgnoresEmptyScalarWhenUpgradingToArray(): void {
		$data = [];
		PFAutoeditAPI::addToArray( $data, 'Journaleintrag[Objekt]', '' );
		PFAutoeditAPI::addToArray( $data, 'Journaleintrag[Objekt][is_list]', '1' );

		$this->assertSame(
			[
				'Journaleintrag' => [
					'Objekt' => [
						'is_list' => '1',
					],
				],
			],
			$data
		);
	}

	/**
	 * @covers \PFAutoeditAPI::addToArray
	 */
	public function testAddToArrayHandlesMultiSelectAndIsList(): void {
		$data = [];
		PFAutoeditAPI::addToArray( $data, 'Journaleintrag[Massnahme][]', 'Entkernung' );
		PFAutoeditAPI::addToArray( $data, 'Journaleintrag[Massnahme][]', 'Sanierung' );
		PFAutoeditAPI::addToArray( $data, 'Journaleintrag[Massnahme][is_list]', '1' );

		$this->assertSame(
			[
				'Journaleintrag' => [
					'Massnahme' => [
						0 => 'Entkernung',
						1 => 'Sanierung',
						'is_list' => '1',
					],
				],
			],
			$data
		);
	}

	/**
	 * @covers \PFAutoeditAPI::addToArray
	 */
	public function testAddToArrayHandlesSquareBracketsInNonListValue(): void {
		$data = [];
		PFAutoeditAPI::addToArray( $data, 'Journaleintrag[Field]', 'Hello [World]' );

		$this->assertSame(
			[
				'Journaleintrag' => [
					'Field' => 'Hello [World]',
				],
			],
			$data
		);
	}

	/**
	 * @covers \PFAutoeditAPI::getRequestData
	 */
	public function testGetRequestDataKeepsOnlyStringsAndArrays(): void {
		$options = [
			'form' => 'Person',
			'target' => 'John Doe',
			'preload' => true,
			'blankTarget' => false,
			'missing' => null,
			'Person' => [ 'Name' => 'John Doe' ],
		];

		$data = PFAutoeditAPI::getRequestData( $options );
		$this->assertSame(
			[
				'form' => 'Person',
				'target' => 'John Doe',
				'Person' => [ 'Name' => 'John Doe' ],
			],
			$data
		);

		// Every value must be able to go through the Unicode normalization
		// of WebRequest::getValues(), which only accepts strings.
		$values = ( new FauxRequest( $data ) )->getValues();
		array_walk_recursive( $values, function ( $value ) {
			$this->assertIsString( $value );
		} );
	}

}
