<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rules of an archived channel's board
 * (includes/workspace/channel_board_rules.php): they are shown, cannot be
 * changed and do not run.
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

// An archived channel's rules are read-only; a channel in use, or one with
// no archive time, keeps them changeable.
function test_workspace_channel_board_rules_archived_frozen()
{
	pg_assert_true(ws_board_rules_frozen(array('id' => 4, 'archived_at' => 1700000000)), 'archived');
	pg_assert_true(ws_board_rules_frozen(array('id' => 4, 'archived_at' => '1700000000')), 'archived, read as a string');
	pg_assert_true(!ws_board_rules_frozen(array('id' => 4, 'archived_at' => 0)), 'in use');
	pg_assert_true(!ws_board_rules_frozen(array('id' => 4)), 'no archive time');
	pg_assert_true(!ws_board_rules_frozen(null), 'no channel');
}

// A task event of an archived channel starts none of the channel's rules:
// a flow narrowed to the channel, or narrowed to none at home in it. Other
// flows, other events and channels in use start as before.
function test_workspace_channel_board_rules_archived_start()
{
	$event = 'workspace.task.completed';

	pg_assert_true(ws_board_rule_start_stopped($event, 7, 0, 7, true), 'narrowed to the archived channel');
	pg_assert_true(ws_board_rule_start_stopped($event, 0, 7, 7, true), 'narrowed to none, at home in it');
	pg_assert_true(ws_board_rule_start_stopped('workspace.task.overdue', 7, 3, 7, true), 'overdue, home elsewhere');
	pg_assert_true(ws_board_rule_start_stopped('workspace.task.column_changed', 7, 0, 7, true));
	pg_assert_true(ws_board_rule_start_stopped('workspace.task.status_changed', 7, 0, 7, true));
	pg_assert_true(!ws_board_rule_start_stopped($event, 7, 0, 7, false), 'channel in use');
	pg_assert_true(!ws_board_rule_start_stopped($event, 0, 3, 7, true), 'narrowed to none, at home elsewhere: not a rule of this channel');
	pg_assert_true(!ws_board_rule_start_stopped($event, 0, 0, 7, true), 'no home, no narrowing');
	pg_assert_true(!ws_board_rule_start_stopped('workspace.message.posted', 7, 7, 7, true), 'not a board event');
	pg_assert_true(!ws_board_rule_start_stopped($event, 0, 0, 0, true), 'no channel in the event');
}

// The channels a flow is a rule of: each board start's narrowing, or the
// home for a start narrowed to none; other starts are not rules.
function test_workspace_channel_board_rules_archived_graph_channels()
{
	$graph = array('nodes' => array(
		array('id' => 'a', 'kind' => 'event', 'config' => array('event' => 'workspace.task.completed', 'channel_id' => 0)),
		array('id' => 'b', 'kind' => 'event', 'config' => array('event' => 'workspace.task.overdue', 'channel_id' => 9)),
		array('id' => 'c', 'kind' => 'event', 'config' => array('event' => 'workspace.message.posted', 'channel_id' => 11)),
		array('id' => 'd', 'kind' => 'event', 'config' => array('event' => 'workspace.task.completed', 'channel_id' => 9)),
		array('id' => 'e', 'kind' => 'post', 'config' => array('channel_id' => 12)),
	));

	pg_assert_same(array(4, 9), ws_board_rule_graph_channels($graph, 4));
	pg_assert_same(array(9), ws_board_rule_graph_channels($graph, 0), 'no home: the narrowed one only');
	pg_assert_same(array(), ws_board_rule_graph_channels(array('nodes' => array()), 4), 'empty');
}

// Every path: the list says it is archived and draws no rule lines, a change
// is refused before anything is read or made, and the event start asks
// before it queues a flow.
function test_workspace_channel_board_rules_archived_paths()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board_rules.php');
	$set = substr($source, strpos($source, 'function ws_board_rule_set('));
	$set = substr($set, 0, strpos($set, "\n}\n"));
	$for = substr($source, strpos($source, 'function ws_board_rules_for('));
	$for = substr($for, 0, strpos($for, "\n}\n"));

	pg_assert_true(strpos($set, 'ws_board_rules_frozen(') !== false, 'a change is refused');
	pg_assert_true(strpos($set, 'ws_board_rules_frozen(') < strpos($set, 'ws_board_rule_flows('), 'before the rules are read');
	pg_assert_true(strpos($for, "'archived'") !== false, 'the list tells the screen');

	$watch = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/watch.php');
	$start = substr($watch, strpos($watch, 'function ws_events_start('));
	$start = substr($start, 0, strpos($start, "\n}\n"));

	pg_assert_true(strpos($start, 'ws_board_rule_stopped(') !== false, 'the event start asks');
	pg_assert_true(strpos($start, 'ws_board_rule_stopped(') < strpos($start, 'INSERT INTO ws_scheduled_queue'), 'before it queues');

	$flows = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
	$save = substr($flows, strpos($flows, 'function ws_flow_save_check('));
	$save = substr($save, 0, strpos($save, "\n}\n"));

	pg_assert_true(strpos($save, 'ws_board_rules_frozen(') !== false, 'no new flow at home in an archived channel');
}

// The screen offers no switch, answer or new rule on an archived channel.
function test_workspace_channel_board_rules_archived_screen()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');

	pg_assert_true(strpos($js, 'rules.archived') !== false, 'the drawer reads it');
	pg_assert_true(strpos($js, "t('cb_auto_archived')") !== false, 'the drawer says why');
}
