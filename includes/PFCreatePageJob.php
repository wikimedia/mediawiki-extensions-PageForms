<?php
/**
 *
 * @file
 * @ingroup PF
 */

use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use MediaWiki\User\UserFactory;

/**
 * Background job to create a new page, for use by the 'CreateClass' special
 * page.
 *
 * @author Yaron Koren
 * @ingroup PF
 */
class PFCreatePageJob extends Job {

	function __construct( Title $title, array $params ) {
		parent::__construct( 'pageFormsCreatePage', $title, $params );
		$this->removeDuplicates = true;
	}

	/**
	 * Run a pageFormsCreatePage job
	 * @return bool success
	 */
	function run() {
		if ( $this->title === null ) {
			$this->error = "pageFormsCreatePage: Invalid title";
			return false;
		}

		try {
			$wikiPage = MediaWikiServices::getInstance()->getWikiPageFactory()->newFromTitle( $this->title );
		// @phan-suppress-next-line PhanUnusedVariableCaughtException
		} catch ( MWException $e ) {
			$this->error = 'pageFormsCreatePage: Wiki page not found "' . $this->title->getPrefixedDBkey() . '"';
			return false;
		}

		$pageText = $this->params['page_text'];
		$editSummary = $this->params['edit_summary'] ?? '';
		$userFactory = MediaWikiServices::getInstance()->getUserFactory();
		$user = $userFactory->newFromId( $this->params['user_id'] );

		// The job can save as another user, for example $wgPageFormsAutoCreateUser.
		// Thus, also check the users who asked for the change.
		$usersToCheck = [ $user ];
		$requesterNames = $this->params['requesters'] ?? [];
		if ( !$requesterNames ) {
			wfDebugLog( 'PageForms', 'pageFormsCreatePage: no requester for "' .
				$this->title->getPrefixedText() . '"; page not saved.' );
			return true;
		}
		foreach ( $requesterNames as $requesterName ) {
			$requester = $userFactory->newFromName( $requesterName, UserFactory::RIGOR_NONE );
			if ( $requester === null ) {
				wfDebugLog( 'PageForms', 'pageFormsCreatePage: invalid requester for "' .
					$this->title->getPrefixedText() . '"; page not saved.' );
				return true;
			}
			$usersToCheck[] = $requester;
		}
		foreach ( $usersToCheck as $userToCheck ) {
			if ( !self::userCanWritePage( $userToCheck, $this->title ) ) {
				wfDebugLog( 'PageForms', 'pageFormsCreatePage: "' . $userToCheck->getName() .
					'" cannot edit "' . $this->title->getPrefixedText() . '"; page not saved.' );
				return true;
			}
		}

		$flags = empty( $this->params['create_only'] ) ? 0 : EDIT_NEW;
		self::createOrModifyPage( $wikiPage, $pageText, $editSummary, $user, $flags );

		return true;
	}

	/**
	 * Check edit rights, blocks and protection for a page, and create
	 * rights if the page does not exist. Does not check rate limits.
	 *
	 * @param User $user
	 * @param Title $title
	 * @return bool
	 */
	public static function userCanWritePage( User $user, Title $title ): bool {
		$actions = $title->exists( IDBAccessObject::READ_LATEST ) ? [ 'edit' ] : [ 'edit', 'create' ];
		foreach ( $actions as $action ) {
			if ( !PFUtils::userCanSecurely( $action, $user, $title ) ) {
				return false;
			}
		}
		return true;
	}

	public static function createOrModifyPage( $wikiPage, $pageText, $editSummary, $user, $flags = 0 ) {
		$newContent = new WikitextContent( $pageText );

		// It's strange that doEditContent() doesn't automatically
		// attach the 'bot' flag when the user is a bot...
		// @TODO - is all this code still necessary?
		$permissionManager = MediaWikiServices::getInstance()->getPermissionManager();
		if ( $permissionManager->userHasRight( $user, 'bot' ) ) {
			$flags |= EDIT_FORCE_BOT;
		}

		$updater = $wikiPage->newPageUpdater( $user );
		$updater->setContent( MediaWiki\Revision\SlotRecord::MAIN, $newContent );
		$updater->saveRevision( CommentStoreComment::newUnsavedComment( $editSummary ), $flags );
	}

}
