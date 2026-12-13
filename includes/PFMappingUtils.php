<?php
/**
 * Methods for mapping values to labels
 * @file
 * @ingroup PF
 */

use MediaWiki\Context\RequestContext;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Title\Title;

class PFMappingUtils {

	/**
	 * @param array $args
	 * @param bool $useDisplayTitle
	 * @return string|null
	 */
	public static function getMappingType( array $args, bool $useDisplayTitle = false ) {
		$mappingType = null;
		if ( array_key_exists( 'mapping property', $args ) ) {
			$mappingType = 'mapping property';
		} elseif ( array_key_exists( 'mapping template', $args ) ) {
			$mappingType = 'mapping template';
		} elseif ( array_key_exists( 'mapping cargo table', $args ) &&
		array_key_exists( 'mapping cargo field', $args ) ) {
			// @todo: or use 'cargo field'?
			$mappingType = 'mapping cargo field';
		} elseif ( array_key_exists( 'mapping using translate', $args ) ) {
			$mappingType = 'mapping using translate';
		} elseif ( $useDisplayTitle ) {
			$mappingType = 'displaytitle';
		}
		return $mappingType;
	}

	/**
	 * Map values if possible and return a named (associative) array
	 * @param array $values
	 * @param array $args
	 * @return array
	 */
	public static function getMappedValuesForInput( array $values, array $args = [] ) {
		global $wgPageFormsUseDisplayTitle;
		$mappingType = self::getMappingType( $args, $wgPageFormsUseDisplayTitle );
		if ( self::isIndexedArray( $values ) == false ) {
			// already named associative
			$pages = array_keys( $values );
			$values = self::getMappedValues( $pages, $mappingType, $args, $wgPageFormsUseDisplayTitle );
			$res = $values;
		} elseif ( $mappingType !== null ) {
			$res = self::getMappedValues( $values, $mappingType, $args, $wgPageFormsUseDisplayTitle );
		} else {
			$res = [];
			foreach ( $values as $key => $value ) {
				$res[$value] = $value;
			}
		}
		return $res;
	}

	/**
	 * Check if array is indexed/sequential (true), else named/associative (false)
	 * @param array $arr
	 * @return bool
	 */
	private static function isIndexedArray( $arr ) {
		if ( array_keys( $arr ) == range( 0, count( $arr ) - 1 ) ) {
			return true;
		} else {
			return false;
		}
	}

	/**
	 * Return named array of mapped values
	 * Static version of PF_FormField::setMappedValues
	 * @param array $values
	 * @param string|null $mappingType
	 * @param array $args
	 * @param bool $useDisplayTitle
	 * @return array
	 */
	public static function getMappedValues(
		array $values,
		?string $mappingType,
		array $args,
		bool $useDisplayTitle
	) {
		$mappedValues = null;
		switch ( $mappingType ) {
			case 'mapping property':
				$mappingProperty = $args['mapping property'];
				$mappedValues = self::getValuesWithMappingProperty( $values, $mappingProperty );
				break;
			case 'mapping template':
				$mappingTemplate = $args['mapping template'];
				$mappedValues = self::getValuesWithMappingTemplate( $values, $mappingTemplate );
				break;
			case 'mapping cargo field':
				$mappingCargoField = $args['mapping cargo field'] ?? null;
				$mappingCargoValueField = $args['mapping cargo value field'] ?? null;
				$mappingCargoTable = $args['mapping cargo table'];
				$mappedValues = self::getValuesWithMappingCargoField( $values, $mappingCargoField, $mappingCargoValueField, $mappingCargoTable, $useDisplayTitle );
				break;
			case 'mapping using translate':
				$translateMapping = $args[ 'mapping using translate' ];
				$mappedValues = self::getValuesWithTranslateMapping( $values, $translateMapping );
				break;
			case 'displaytitle':
				$isReverseLookup = ( array_key_exists( 'reverselookup', $args ) && ( $args['reverselookup'] == 'true' ) );
				$mappedValues = self::getLabelsForTitles(
					$values,
					$isReverseLookup,
					self::getNamespaceForValues( $args )
				);
				// @todo - why just array_values ?
				break;
		}
		$res = ( $mappedValues !== null ) ? self::disambiguateLabels( $mappedValues ) : $values;
		return $res;
	}

	/**
	 * Helper function to get a named array of labels from
	 * an indexed array of values given a mapping property.
	 * Originally in PF_FormField
	 * @param array $values
	 * @param string $propertyName
	 * @return array
	 */
	public static function getValuesWithMappingProperty(
		array $values,
		string $propertyName
	): array {
		$store = PFUtils::getSMWStore();
		if ( $store == null || empty( $values ) ) {
			return [];
		}
		$res = [];
		foreach ( $values as $index => $value ) {
			// @todo - does this make sense?
			// if ( $useDisplayTitle ) {
			// $value = $index;
			// }
			$subject = Title::newFromText( $value );
			if ( $subject != null ) {
				$vals = PFValuesUtils::getSMWPropertyValues( $store, $subject, $propertyName );
				if ( count( $vals ) > 0 ) {
					$res[$value] = trim( $vals[0] );
				} else {
					// @todo - make this optional
					$label = self::removeNSPrefixFromLabel( trim( $value ) );
					$res[$value] = $label;
				}
			} else {
				$res[$value] = $value;
			}
		}
		return $res;
	}

	/**
	 * Helper function to get an array of labels from an array of values
	 * given a mapping template.
	 * @todo remove $useDisplayTitle?
	 * @param array $values
	 * @param string $mappingTemplate
	 * @param bool $useDisplayTitle
	 * @return array
	 */
	public static function getValuesWithMappingTemplate(
		array $values,
		string $mappingTemplate,
		bool $useDisplayTitle = false
	): array {
		$title = Title::makeTitleSafe( NS_TEMPLATE, $mappingTemplate );
		$templateExists = $title->exists();
		$res = [];

		if ( $templateExists ) {
			$parser = self::createMappingParser();
		}

		foreach ( $values as $index => $value ) {
			// if ( $useDisplayTitle ) {
			// $value = $index;
			// }
			if ( $templateExists ) {
				$label = trim( $parser->recursiveTagParse( '{{' . $mappingTemplate .
					'|' . $value . '}}' ) );
				if ( $label == '' ) {
					$res[$value] = $value;
				} else {
					$res[$value] = $label;
				}
			} else {
				$res[$value] = $value;
			}
		}
		return $res;
	}

	/**
	 * Helper function to get an array of labels from an array of values
	 * given a mapping Cargo table/field.
	 * Derived from PFFormField::setValuesWithMappingCargoField
	 * @todo does $useDisplayTitle make sense here?
	 * @todo see if check for $mappingCargoValueField works
	 * @param array $values
	 * @param string|null $mappingCargoField
	 * @param string|null $mappingCargoValueField
	 * @param string|null $mappingCargoTable
	 * @param bool $useDisplayTitle
	 * @return array
	 */
	public static function getValuesWithMappingCargoField(
		$values,
		$mappingCargoField,
		$mappingCargoValueField,
		$mappingCargoTable,
		bool $useDisplayTitle = false
	) {
		$labels = [];
		foreach ( $values as $index => $value ) {
			if ( $useDisplayTitle ) {
				$value = $index;
			}
			$labels[$value] = $value;
			// Check if this works
			if ( $mappingCargoValueField !== null ) {
				$valueField = $mappingCargoValueField;
			} else {
				$valueField = '_pageName';
			}
			$vals = PFValuesUtils::getValuesForCargoField(
				$mappingCargoTable,
				$mappingCargoField,
				$valueField . '="' . $value . '"'
			);
			if ( count( $vals ) > 0 && trim( $vals[0] ) != '' ) {
				$labels[$value] = html_entity_decode( trim( $vals[0] ) );
			}
		}
		return $labels;
	}

	/**
	 * Mapping with the Translate extension
	 * @param array $values
	 * @param string $translateMapping
	 * @return array
	 */
	public static function getValuesWithTranslateMapping(
		array $values,
		string $translateMapping
	) {
		$res = [];
		$parser = self::createMappingParser();

		foreach ( $values as $key ) {
			$res[$key] = $parser->recursiveTagParse( '{{int:' . $translateMapping . $key . '}}' );
		}
		return $res;
	}

	/**
	 * The namespace that "values from namespace" saves its values in.
	 * Those values are page names without the namespace prefix, so they
	 * must be looked up in that namespace. A field with several namespaces
	 * saves prefixed page names, which need no default.
	 *
	 * @param array $args
	 * @return int
	 */
	private static function getNamespaceForValues( array $args ): int {
		$namespace = $args['values from namespace'] ?? '';
		if ( $namespace === '' || $namespace === 'Main' || str_contains( $namespace, ',' ) ) {
			return NS_MAIN;
		}
		$index = MediaWikiServices::getInstance()->getContentLanguage()
			->getNsIndex( str_replace( ' ', '_', $namespace ) );
		return $index === false ? NS_MAIN : $index;
	}

	/**
	 * Get a named array of display titles
	 *
	 * @param array $values = pagenames
	 * @param bool $doReverseLookup
	 * @param int $defaultNamespace Namespace for values without a prefix
	 * @return array
	 */
	public static function getLabelsForTitles(
		array $values,
		bool $doReverseLookup = false,
		int $defaultNamespace = NS_MAIN
	) {
		$labels = [];
		$pageNamesForValues = [];
		$allTitles = [];
		foreach ( $values as $k => $value ) {
			if ( trim( $value ) === "" ) {
				continue;
			}

			// In some (rare) cases the provided key is the actual page name, resulting
			// in errors when saving the form (since the display title was only shown).
			if ( is_string( $k ) ) {
				$titleFromKey = Title::newFromText( $k, $defaultNamespace );
				if ( $titleFromKey instanceof Title && $titleFromKey->exists() ) {
					$allTitles[] = $titleFromKey;
					$pageNamesForValues[$k] = $titleFromKey->getPrefixedText();
					continue;
				}
			}

			if ( $doReverseLookup ) {
				// Before attempting to extract a page name from parentheses,
				// check whether the entire value is itself an existing page.
				// Pages like "Pagename (foobar)" have parentheses in their
				// actual title; without this check the regex below would
				// incorrectly extract "foobar" as the page name.
				$titleDirect = Title::newFromText( $value, $defaultNamespace );
				if ( $titleDirect instanceof Title && $titleDirect->exists() ) {
					$pageNamesForValues[$value] = $titleDirect->getPrefixedText();
					$allTitles[] = $titleDirect;
					continue;
				}

				// The regex matches every 'real' page inside the last brackets; for example
				//  'Privacy (doel) (Privacy (doel)concept)',
				//  'Pagina (doel) (Pagina)',
				// will match on (Privacy (doel)concept), (Pagina), ect
				// If no matches were found, leave the value as is: it can be
				// a page that does not exist yet (a red link), which must
				// not be dropped. (T444564)
				if ( preg_match_all( '/\((?:[^)(]*(?R)?)*+\)/', $value, $matches ) ) {
					$firstMatch = reset( $matches );
					// The actual match is always in the last group
					$lastMatch = end( $firstMatch );
					// The match still contains the first ( and last ) character, remove them
					$realPage = substr( $lastMatch, 1, -1 );
					// Labels of the form "Display title (Page)" are only made
					// for existing pages, and start with that page's display
					// title. Otherwise the value is a red link whose name has
					// parentheses, such as "Foo (bar)" or "Springfield
					// (Illinois)", so leave it as is.
					$realTitle = Title::newFromText( $realPage, $defaultNamespace );
					if ( $realTitle instanceof Title && $realTitle->exists()
						&& str_ends_with( $value, $lastMatch )
					) {
						$displayPart = trim( substr( $value, 0, -strlen( $lastMatch ) ) );
						$displayTitles = self::getDisplayTitles( [ $realTitle ] );
						$displayTitle = $displayTitles[$realTitle->getPrefixedText()];
						if ( strtolower( $displayTitle ) === strtolower( $displayPart ) ) {
							$value = $realPage;
						}
					}
				}
			}
			$titleInstance = Title::newFromText( $value, $defaultNamespace );
			// If the title is invalid, just leave the value as is
			if ( $titleInstance === null ) {
				continue;
			}
			$pageNamesForValues[$value] = $titleInstance->getPrefixedText();
			$allTitles[] = $titleInstance;
		}

		$allDisplayTitles = self::getDisplayTitles( $allTitles );
		foreach ( $pageNamesForValues as $value => $pageName ) {
			if ( isset( $allDisplayTitles[ $pageName ] )
				&& strtolower( $allDisplayTitles[ $pageName ] ) !== strtolower( $value )
			) {
				$displayValue = sprintf( '%s (%s)', $allDisplayTitles[ $pageName ], $value );
			} else {
				$displayValue = $value;
			}
			$labels[$value] = $displayValue;
		}

		return $labels;
	}

	/**
	 * Returns pages each with their display title as the value.
	 * @param array $titlesUnfiltered
	 * @return array
	 */
	public static function getDisplayTitles(
		array $titlesUnfiltered
	) {
		$pages = $titles = [];
		foreach ( $titlesUnfiltered as $k => $title ) {
			if ( $title instanceof Title ) {
				$titles[ $k ] = $title;
			}
		}
		$properties = MediaWikiServices::getInstance()->getPageProps()
			->getProperties( $titles, [ 'displaytitle', 'defaultsort' ] );
		foreach ( $titles as $title ) {
			if ( array_key_exists( $title->getArticleID(), $properties ) ) {
				$titleprops = $properties[$title->getArticleID()];
			} else {
				$titleprops = [];
			}
			$titleText = $title->getPrefixedText();
			if ( array_key_exists( 'displaytitle', $titleprops ) &&
				trim( str_replace( '&#160;', '', strip_tags( $titleprops['displaytitle'] ) ) ) !== '' ) {
				$pages[$titleText] = htmlspecialchars_decode( $titleprops['displaytitle'] );
			} else {
				$pages[$titleText] = $titleText;
			}
		}
		return $pages;
	}

	/**
	 * Fresh parser in HTML mode for expanding mapping templates and {{int:}} labels.
	 *
	 * Callers such as pre-save transform leave the shared Parser service in OT_WIKI.
	 * With Parsoid as the default page parser, a later legacy parse no longer resets
	 * that instance to OT_HTML, so reusing it skips template expansion.
	 */
	private static function createMappingParser(): Parser {
		$parser = MediaWikiServices::getInstance()->getParserFactory()->create();
		$parserOptions = ParserOptions::newFromContext( RequestContext::getMain() );
		$parser->startExternalParse( Title::newMainPage(), $parserOptions, Parser::OT_HTML, true );
		return $parser;
	}

	/**
	 * Remove namespace prefix (if any) from label
	 * @param string $label
	 * @return string
	 */
	private static function removeNSPrefixFromLabel( string $label ) {
		$labelArr = explode( ':', trim( $label ) );
		if ( count( $labelArr ) > 1 ) {
			$prefix = array_shift( $labelArr );
			$res = implode( ':', $labelArr );
		} else {
			$res = $label;
		}
		return $res;
	}

	/**
	 * Doing "mapping" on values can potentially lead to more than one
	 * value having the same "label". To avoid this, we find duplicate
	 * labels, if there are any, add on the real value, in parentheses,
	 * to all of them.
	 *
	 * @param array $labels
	 * @return array
	 */
	public static function disambiguateLabels( array $labels ) {
		if ( count( $labels ) == count( array_unique( $labels ) ) ) {
			return $labels;
		}
		$fixed_labels = [];
		foreach ( $labels as $value => $label ) {
			$fixed_labels[$value] = $labels[$value];
		}
		$counts = array_count_values( $fixed_labels );
		foreach ( $counts as $current_label => $count ) {
			if ( $count > 1 ) {
				$matching_keys = array_keys( $labels, $current_label );
				foreach ( $matching_keys as $key ) {
					$fixed_labels[$key] .= ' (' . $key . ')';
				}
			}
		}
		if ( count( $fixed_labels ) == count( array_unique( $fixed_labels ) ) ) {
			return $fixed_labels;
		}
		// If that didn't work, just add on " (value)" to *all* the
		// labels. @TODO - is this necessary?
		foreach ( $labels as $value => $label ) {
			$labels[$value] .= ' (' . $value . ')';
		}
		return $labels;
	}

	/**
	 * Similar sort of concept as disambiguateLabels(), but this one has to
	 * do with display titles specifically.
	 *
	 * @param array $labels
	 * @return array
	 */
	public static function createDisplayTitleLabels( array $labels ) {
		foreach ( $labels as $value => $label ) {
			if ( $label !== $value ) {
				$labels[$value] .= ' (' . $value . ')';
			}
		}
		return $labels;
	}
}
