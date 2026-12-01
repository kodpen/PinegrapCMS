<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for direct messages (includes/workspace/direct.php): a ws_channels
 * row of kind "direct" whose two members are its people. Who may talk, the
 * three gates by kind and by the other person's state, the class of every
 * action that takes a channel, and the file verdict. Finding or making the
 * pair's row needs the database and is not run here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_workspace_direct_kind()
{
	pg_assert_true(ws_channel_is_direct(array('kind' => 'direct')));
	pg_assert_false(ws_channel_is_direct(array('kind' => 'private')));
	pg_assert_false(ws_channel_is_direct(null));
}

function test_workspace_direct_pair_two_different_team_accounts()
{
	$a = array('id' => 3, 'role' => 0, 'member' => true);
	$b = array('id' => 7, 'role' => 3, 'member' => true);

	pg_assert_true(ws_direct_can_pair($a, $b));
	pg_assert_false(ws_direct_can_pair($a, $a), 'nobody talks to themselves');
	pg_assert_false(ws_direct_can_pair($a, array('id' => 7, 'role' => 3, 'member' => false)), 'an account outside the team keeps the chat');
	pg_assert_false(ws_direct_can_pair(array('id' => 0, 'role' => 0, 'member' => true), $b), 'no account');
}
