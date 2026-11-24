<?php

/**
 * '#formredlink' is called in a very similar way to 'formlink' - the only
 * difference is that it lacks the 'link text', 'link type' and 'tooltip'
 * parameters. Its behavior is quite similar to that of 'formlink' as well;
 * the only difference is that, when the 'target' is an existing page, it
 * creates a link directly to that page, instead of to a form to edit the
 * page.
 */

class PFFormRedLink extends PFFormLink {

	/**
	 * Called with Parser::SFH_OBJECT_ARGS, so that "create page" can
	 * find the templates that hold the call.
	 *
	 * @param Parser $parser
	 * @param PPFrame $frame
	 * @param array $args
	 * @return array
	 */
	public static function runWithFrame( Parser $parser, PPFrame $frame, array $args ) {
		$params = [];
		foreach ( $args as $arg ) {
			$params[] = trim( $frame->expand( $arg ) );
		}
		$str = self::createFormLink( $parser, $params, $frame );
		return [ $str, 'noparse' => true, 'isHTML' => true ];
	}

}
