<?php

use MediaWiki\Context\DerivativeContext;
use MediaWiki\Linker\LinkRenderer;
use MediaWiki\MediaWikiServices;
use MediaWiki\Request\FauxRequest;
use MediaWiki\Title\Title;
use Wikimedia\Parsoid\Utils\ContentUtils;
use Wikimedia\Parsoid\Utils\DOMCompat;
use Wikimedia\Parsoid\Utils\DOMUtils;

/**
 * Gets the form(s) used to edit a page, both for existing pages and for
 * not-yet-created, red-linked pages.
 *
 * @author Yaron Koren
 * @file
 * @ingroup PF
 */

class PFFormLinker {

	private static $formPerNamespace = [];

	static function getDefaultForm( ?Title $title ): ?string {
		// The title passed in can be null in at least one
		// situation: if the "namespace page" is being checked, and
		// the project namespace alias contains any non-ASCII
		// characters. There may be other cases too.
		// If that happens, just exit.
		if ( $title === null ) {
			return null;
		}

		$props = MediaWikiServices::getInstance()->getPageProps()
			->getProperties( $title, [ 'PFDefaultForm', 'SFDefaultForm' ] );
		$pageID = $title->getArticleID();

		// Keep backward compatibility with the page property name for Semantic Forms.
		return $props[$pageID]['PFDefaultForm'] ?? $props[$pageID]['SFDefaultForm'] ?? null;
	}

	/**
	 * @param Title $title
	 * @param string $formName
	 * @param array $inQueryArr
	 * @param string[] $requesterNames Users who must be allowed to create the page
	 */
	public static function createPageWithForm( $title, $formName, $inQueryArr, array $requesterNames = [] ) {
		/** @var PFFormPrinter $wgPageFormsFormPrinter */
		global $wgPageFormsFormPrinter;

		$formTitle = Title::makeTitleSafe( PF_NS_FORM, $formName );
		$formDefinition = PFUtils::getPageText( $formTitle );
		$preloadContent = null;

		// Allow outside code to set/change the preloaded text.
		MediaWikiServices::getInstance()->getHookContainer()->run( 'PageForms::EditFormPreloadText', [ &$preloadContent, $title, $formTitle ] );

		// Do not let values from the current web request go into the page.
		$context = new DerivativeContext( RequestContext::getMain() );
		$context->setRequest( new FauxRequest() );
		[ $formText, $pageText, $formPageTitle, $generatedPageName ] =
			$wgPageFormsFormPrinter->formHTML(
				$context, $formDefinition, false, false, null, $preloadContent,
				'Some very long page name that will hopefully never get created ABCDEF123',
				null, PFFormPrinter::CONTEXT_AUTOCREATE, $inQueryArr
			);
		$params = [];

		// Get user "responsible" for all auto-generated
		// pages from red links.
		$userID = 1;
		global $wgPageFormsAutoCreateUser;
		if ( $wgPageFormsAutoCreateUser !== null ) {
			$user = MediaWikiServices::getInstance()->getUserFactory()->newFromName( $wgPageFormsAutoCreateUser );
			if ( $user !== null ) {
				$userID = $user->getId();
			}
		}
		$params['user_id'] = $userID;
		$params['requesters'] = $requesterNames;
		$params['create_only'] = true;
		$params['page_text'] = $pageText;
		$job = new PFCreatePageJob( $title, $params );
		MediaWikiServices::getInstance()->getJobQueueGroup()->push( $job );
	}

	private static function isNonexistentPageFormEditable( Title $title ) {
		global $wgContentNamespaces;
		global $wgPageFormsLinkAllRedLinksToForms;

		$namespace = $title->getNamespace();

		// Quick check.
		if ( $namespace == NS_SPECIAL ) {
			return false;
		}

		if ( self::getDefaultFormForNamespace( $namespace ) !== null ) {
			return true;
		}

		// If there's no default form, return true only if we're
		// modifying "all" red links, and this is a link to a
		// content namespace.
		return $wgPageFormsLinkAllRedLinksToForms &&
			in_array( $namespace, $wgContentNamespaces );
	}

	/**
	 * Called by the HtmlPageLinkRendererEnd hook.
	 * The $target argument is listed in the documentation as being of type
	 * LinkTarget, but in practice it seems to sometimes be of type Title
	 * and sometimes of type TitleValue. So we just leave out a type
	 * declaration for that argument in the header.
	 *
	 * @param LinkRenderer $linkRenderer
	 * @param Title $target
	 * @param bool $isKnown
	 * @param string &$text
	 * @param array &$attribs
	 * @param bool &$ret
	 * @return true
	 */
	static function setBrokenLink( LinkRenderer $linkRenderer, $target, $isKnown, &$text, &$attribs, &$ret ) {
		// If it's not a broken (red) link, exit.
		if ( $isKnown ) {
			return true;
		}

		// The class of $target can be either Title or
		// TitleValue.
		$title = Title::newFromLinkTarget( $target );
		if ( self::isNonexistentPageFormEditable( $title ) ) {
			$attribs['href'] = $title->getLinkURL( [ 'action' => 'formedit', 'redlink' => '1' ] );
		}

		return true;
	}

	/**
	 * Called by the ParserOutputPostCacheTransform hook.
	 *
	 * @param ParserOutput $parserOutput
	 * @param string &$text
	 * @param array &$options
	 * @return void
	 */
	public static function setBrokenLinkParsoid( $parserOutput, &$text, &$options ): void {
		if ( !str_contains( $text, 'mw:WikiLink' ) || !str_contains( $text, 'redlink=1' ) ) {
			// Only run this if Parsoid was used (and the text contains broken links).
			return;
		}

		$fragment = DOMUtils::parseHTMLToFragment( DOMCompat::newDocument( true ), $text );
		$changed = false;
		foreach ( DOMCompat::querySelectorAll( $fragment, 'a[rel~="mw:WikiLink"]' ) as $link ) {
			if ( !DOMCompat::getClassList( $link )->contains( 'new' ) ) {
				// Broken/red links only.
				continue;
			}

			$href = $link->getAttribute( 'href' );
			if ( $href == '' || !str_starts_with( $href, './' ) ) {
				continue;
			}

			// Extract "A" from "./A?B#C" or "./A#B?C".
			$path = explode( '?', explode( '#', substr( $href, 2 ), 2 )[0], 2 )[0];
			$target = Title::newFromText( rawurldecode( $path ) );
			if ( $target === null ) {
				continue;
			}

			if ( !self::isNonexistentPageFormEditable( $target ) ) {
				continue;
			}

			// If we're still here, it's a link to a nonexistent form-editable page -
			// change "action=edit" to "action=formedit".
			$newURL = preg_replace( '/([?&])action=edit(?=&|#|$)/', '$1action=formedit', $href );
			$link->setAttribute( 'href', $newURL );
			$changed = true;
		}

		if ( $changed ) {
			$text = ContentUtils::toXML( $fragment, [ 'innerXML' => true ] );
		}
	}

	/**
	 * Get the form(s) used to edit this page - either:
	 * - the default form(s) for the page itself, if there are any; or
	 * - the default form(s) for a category that this article belongs to,
	 * if there are any; or
	 * - the default form(s) for the article's namespace, if there are any.
	 * @param Title $title
	 * @return array
	 */
	static function getDefaultFormsForPage( $title ) {
		// See if the page itself has a default form (or forms), and
		// return it/them if so.
		// (Disregard category pages for this check.)
		if ( $title->getNamespace() != NS_CATEGORY ) {
			$default_form = self::getDefaultForm( $title );
			if ( $default_form === '' ) {
				// A call to "{{#default_form:}}" (i.e., no form
				// specified) should cancel any inherited forms.
				return [];
			} elseif ( $default_form !== null ) {
				return [ $default_form ];
			}
		}

		// If this is not a category page, look for a default form
		// for its parent category or categories.
		$namespace = $title->getNamespace();
		if ( NS_CATEGORY !== $namespace ) {
			$default_forms = [];
			$categories = PFValuesUtils::getCategoriesForPage( $title );
			foreach ( $categories as $category ) {
				if ( class_exists( 'PSSchema' ) ) {
					// Check the Page Schema, if one exists.
					$psSchema = new PSSchema( $category );
					if ( $psSchema->isPSDefined() ) {
						$formName = PFPageSchemas::getFormName( $psSchema );
						if ( $formName !== null ) {
							$default_forms[] = $formName;
						}
					}
				}
				$categoryPage = Title::makeTitleSafe( NS_CATEGORY, $category );
				$defaultFormForCategory = self::getDefaultForm( $categoryPage );
				if ( $defaultFormForCategory != '' ) {
					$default_forms[] = $defaultFormForCategory;
				}
			}
			if ( count( $default_forms ) > 0 ) {
				// It is possible for two categories to have the same default form, so purge any
				// duplicates from the array to avoid a "more than one default form" warning.
				return array_unique( $default_forms );
			}
		}

		// All that's left is checking for the namespace. If this is
		// a subpage, exit out - default forms for namespaces don't
		// apply to subpages.
		if ( $title->isSubpage() ) {
			return [];
		}

		$default_form = self::getDefaultFormForNamespace( $namespace );
		if ( $default_form != '' ) {
			return [ $default_form ];
		}

		return [];
	}

	public static function getDefaultFormForNamespace( $namespace ) {
		if ( array_key_exists( $namespace, self::$formPerNamespace ) ) {
			return self::$formPerNamespace[$namespace];
		}

		if ( NS_MAIN === $namespace ) {
			// If it's in the main (blank) namespace, check for the
			// file named with the word for "Main" in this language.
			$namespace_label = wfMessage( 'pf_blank_namespace' )->inContentLanguage()->text();
		} else {
			$namespace_labels = PFUtils::getContLang()->getNamespaces();
			if ( !array_key_exists( $namespace, $namespace_labels ) ) {
				// This can happen if it's a custom namespace that
				// was not entirely correctly declared.
				self::$formPerNamespace[$namespace] = null;
				return null;
			}
			$namespace_label = $namespace_labels[$namespace];
		}

		$namespacePage = Title::makeTitleSafe( NS_PROJECT, $namespace_label );
		$defaultForm = self::getDefaultForm( $namespacePage );
		self::$formPerNamespace[$namespace] = $defaultForm;
		return $defaultForm;
	}
}
