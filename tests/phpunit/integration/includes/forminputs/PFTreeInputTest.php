<?php

/**
 * @group Database
 * @covers PFTreeInput
 */
class PFTreeInputTest extends MediaWikiIntegrationTestCase {

	/**
	 * The multiple-select flag must come from each call's arguments, not from
	 * state left behind by an earlier tree input.
	 *
	 * @covers PFTreeInput::getHTML
	 */
	public function testMultipleFlagDoesNotLeakBetweenCalls(): void {
		$structure = "* Parent\n** Child";
		$single = PFTreeInput::getHTML( 'Child', 'TreeSingle', false, false, [ 'structure' => $structure ] );
		$multiple = PFTreeInput::getHTML( 'Child', 'TreeMultiple', false, false, [
			'structure' => $structure,
			'is_list' => true,
		] );
		$after = PFTreeInput::getHTML( 'Child', 'TreeAfter', false, false, [ 'structure' => $structure ] );

		$this->assertStringContainsString( '&quot;multiple&quot;:false', $single );
		$this->assertStringContainsString( '&quot;multiple&quot;:true', $multiple );
		$this->assertStringContainsString( '&quot;multiple&quot;:false', $after );
	}
}
