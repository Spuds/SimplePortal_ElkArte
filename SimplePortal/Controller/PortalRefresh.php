<?php

/**
 * @package SimplePortal ElkArte
 *
 * @author SimplePortal Team
 * @copyright 2015-2026 SimplePortal Team
 * @license BSD 3-clause
 * @version 2.0.0
 */

namespace Addons\SimplePortal\Controller;

use ElkArte\AbstractController;
use ElkArte\Action;
use ElkArte\Languages\Txt;
use ElkArte\User;

/**
 * Refresh controller.
 *
 * - This class handles requests for block updates
 */
class PortalRefresh extends AbstractController
{
	protected $_request = true;
	protected $_block_id;

	/**
	 * Refresh responses are single block fragments, not pages.
	 *
	 * The board stats block only needs $txt/$scripturl, so it can skip the whole
	 * theme bootstrap (theme object, template layers, user context, language and
	 * BBC parser loading).  The who's online block keeps it: its optional online
	 * today integration loads a template, it may build default avatars from the
	 * theme directories and it re-registers its refresh JS through the theme.
	 */
	public function needTheme($action = '')
	{
		return !in_array($this->_req->getQuery('sa', 'trim|strval', ''), ['boardstats'], true);
	}

	/**
	 * Don't count refreshes as page views.
	 *
	 * These run every few seconds for each open portal tab, they would otherwise
	 * write to the online log and bump the hit stats on every single call.
	 */
	public function trackStats($action = '')
	{
		return false;
	}

	/**
	 * This method is executed before any action handler.
	 * Loads common things for all methods
	 */
	public function pre_dispatch()
	{
		// The theme normally loads the base lexicon (loadUserContext), but the
		// board stats refresh skips the theme, so make sure it is there.  This is
		// a no-op when it has already been loaded.
		Txt::load('index+Addons', true, true);

		Txt::load('SimplePortal');
		require_once(ADDONSDIR . '/SimplePortal/subs/Portal.subs.php');
		require_once(ADDONSDIR . '/SimplePortal/subs/spblocks/SPAbstractBlock.php');

		// Not running via SSI, then we need to get SSI for many block functions
		if (ELK !== 'SSI')
		{
			require_once(BOARDDIR . '/SSI.php');
		}

		sportal_load_permissions();
	}

	/**
	 * Default method
	 */
	public function action_index()
	{
		// Add subaction array to act accordingly
		$subActions = [
			'whos' => [$this, 'action_whos_api'],
			'recent' => [$this, 'action_recent_api'],
			'boardstats' => [$this, 'action_boardstats_api'],
		];

		// Set up the action handler
		$action = new Action();
		$subAction = $action->initialize($subActions);

		if (!empty($subAction) && $this->getApi())
		{
			// Call the action
			$action->dispatch($subAction);
		}

		obExit(false);
	}

	/**
	 * Refresh the who's online block
	 */
	public function action_whos_api()
	{
		$this->_check_access();
		$this->_process();
	}

	/**
	 * Refresh the recent block
	 */
	public function action_recent_api()
	{
		$this->_check_access();
		$this->_process();
	}

	/**
	 * Refresh the boardstats block
	 */
	public function action_boardstats_api()
	{
		$this->_check_access();
		$this->_process();
	}

	/**
	 * Standard block processing, instance, setup, render, return
	 */
	private function _process()
	{
		// Details about the block to refresh, check that it's enabled, and permissions
		$block_details = getBlockInfo(null, $this->_block_id, true, false, true);
		$block_details = array_shift($block_details);

		// Load the block and render it
		$block = sp_instantiate_block($block_details['type'], $this->_block_id);
		$block->setup($block_details['parameters'], $this->_block_id);
		$block->render();

		// Render outputs, jquery .load is expecting just that.
		obExit(false);
	}

	/**
	 * Basic checks to ensure this is a valid request, for a valid source
	 */
	private function _check_access()
	{
		global $modSettings, $settings, $maintenance;

		// Not for guests etc.
		if (User::$info->is_guest || (int) User::$info->id === 0 || User::$info->possibly_robot)
		{
			$this->_request = false;
		}

		// And not if the site or portal is disabled / maintenance / etc
		if (!empty($modSettings['sp_disableMobile'])
			|| !empty($settings['disable_sp'])
			|| empty($modSettings['sp_portal_mode'])
			|| (empty($modSettings['allow_guestAccess']) && User::$info->is_guest)
			|| ((!empty($modSettings['sp_maintenance']) || !empty($maintenance)) && !allowedTo('admin_forum')))
		{
			$this->_request = false;
		}

		// Refreshing what, nothing?
		if (empty($_POST['block']))
		{
			$this->_request = false;
		}

		// Not this time then
		if (!$this->_request)
		{
			obExit(false);
		}

		// You should have a valid session with the request as well
		checkSession();

		// Then let's see if they can refresh this block
		$this->_block_id = (int) $_POST['block'];
	}
}
