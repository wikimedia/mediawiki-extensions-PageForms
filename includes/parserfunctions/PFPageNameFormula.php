<?php

class PFPageNameFormula {
	public static function run( Parser $parser, PPFrame $frame, array $args ) {
		$params = [];
		foreach ( $args as $arg ) {
			$params[] = trim( $frame->expand( $arg ) );
		}
		$formula = implode( '|', $params );

		$parserOutput = $parser->getOutput();
		$parserOutput->setExtensionData( 'PFPageNameFormula', $formula );
		// The move uses the rights of the user who saves the page. A formula
		// from a template can come from another user, so keep the template authors.
		$parserOutput->setExtensionData(
			'PFPageNameFormulaTemplateAuthors', PFUtils::getTemplateAuthorNames( $parser, $frame )
		);

		// Return nothing
		return '';
	}
}
