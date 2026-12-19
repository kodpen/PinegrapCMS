<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found in the rules of a channel's board
 * (includes/workspace/channel_board_rules.php): what turning a made rule on
 * or off does once its flow was deleted meanwhile, the lock a ready rule is
 * made under, the approvers checked before a flow is made, a flow whose
 * publish was refused deleted again, and the flows' shares read at once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/language_map.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_conditions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_anchors.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board_rules.php');

// A flow deleted between the list and the switch is gone, never "Open this
// flow in Flows to publish it."; the rest keeps what the switch did.
function test_workspace_channel_board_rules_hunt_set_way()
{
	pg_assert_same('gone', ws_board_rule_set_way('binned', 10, 'done_post', false, true), 'binned meanwhile');
	pg_assert_same('gone', ws_board_rule_set_way('', 0, '', true, false), 'no row');
	pg_assert_same('same', ws_board_rule_set_way('live', 10, 'done_post', true, true));
	pg_assert_same('pause', ws_board_rule_set_way('live', 10, '', true, false));
	pg_assert_same('resume', ws_board_rule_set_way('paused', 10, '', false, true));
	pg_assert_same('publish', ws_board_rule_set_way('draft', 0, 'done_post', false, true), 'a ready rule made and never published');
	pg_assert_same('refuse', ws_board_rule_set_way('draft', 0, '', false, true), 'another flow is published on its canvas');
	pg_assert_same('refuse', ws_board_rule_set_way('paused', 0, '', false, true), 'paused with no version');
}

// One lock a channel and rule, the database in its name, within the 64
// characters GET_LOCK takes.
function test_workspace_channel_board_rules_hunt_lock_name()
{
	$name = ws_board_rule_lock_name(12, 'done_post', 'site@localhost');

	pg_assert_true(strlen($name) <= 64);
	pg_assert_same($name, ws_board_rule_lock_name('12', 'done_post', 'site@localhost'));
	pg_assert_true($name !== ws_board_rule_lock_name(12, 'overdue_remind', 'site@localhost'), 'another rule');
	pg_assert_true($name !== ws_board_rule_lock_name(13, 'done_post', 'site@localhost'), 'another channel');
	pg_assert_true($name !== ws_board_rule_lock_name(12, 'done_post', 'other@localhost'), 'another site');
}

// Making a ready rule: the approvers checked against the channel before the
// flow is saved, the rules read again under the lock, and a flow whose
// publish was refused deleted again so the rule asks its answer anew.
function test_workspace_channel_board_rules_hunt_make()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board_rules.php');
	$make = substr($source, strpos($source, 'function ws_board_rule_make('));

	pg_assert_true(strpos($make, 'ws_approval_eligible(') !== false, 'approvers checked');
	pg_assert_true(strpos($make, 'ws_approval_eligible(') < strpos($make, 'ws_flow_save('), 'before the flow is made');
	pg_assert_true(strpos($make, 'GET_LOCK') < strpos($make, 'ws_board_rule_flows('), 'read again under the lock');
	pg_assert_true(strpos($make, 'ws_board_rule_flows(') < strpos($make, 'ws_flow_save('));
	pg_assert_true(strpos($make, 'RELEASE_LOCK') !== false);
	pg_assert_same(1, preg_match('/if \(!\$result\[\'ok\'\]\) \{\s+ws_flow_bin\(\$viewer, \$flow\);/', $make), 'a refused publish deletes the flow');
}

// The shares of the listed flows are read in one query, not one a flow.
function test_workspace_channel_board_rules_hunt_shares_primed()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board_rules.php');
	$flows = substr($source, strpos($source, 'function ws_board_rule_flows('), 2000);

	pg_assert_true(strpos($flows, 'ws_flow_share_rows_prime(') !== false);
	pg_assert_true(strpos($flows, 'ws_flow_share_rows_prime(') < strpos($flows, 'ws_flow_access($viewer, $row)'));
}
