<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a bug hunt found in the shares of a workflow table
 * (includes/workspace/wtable_shares.php): whom the bell line of a new share
 * goes to.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_shares.php');

function test_workspace_wtable_shares_hunt_tells()
{
	pg_assert_true(ws_wtable_share_tells(true, 'user', 7, 3), 'a colleague newly shared with is told');
	pg_assert_false(ws_wtable_share_tells(false, 'user', 7, 3), 'a level change tells nobody');
	pg_assert_false(ws_wtable_share_tells(true, 'channel', 7, 3), 'a channel share has nobody to tell');

	// A channel's table may be shared by its manager with themselves: they
	// are not told by a bell line of their own doing.
	pg_assert_false(ws_wtable_share_tells(true, 'user', 3, 3), 'nobody is told of a share they made with themselves');
	pg_assert_false(ws_wtable_share_tells(true, 'user', 0, 3), 'no account, nobody told');
}

function test_workspace_wtable_shares_hunt_tell_wired()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_shares.php');

	preg_match('/^function ws_wtable_share_set\(\$viewer, \$table, \$data\)\n\{\n(.*?)\n\}\n/ms', $source, $match);
	pg_assert_contains("if (ws_wtable_share_tells(\$created, \$type, \$target_id, (int) \$viewer['id']))", isset($match[1]) ? $match[1] : '', 'the write asks the rule');
}
