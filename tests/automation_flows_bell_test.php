<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the bell of a site whose Workspace is off: it shows the
 * Workspace inbox lines flows write (a run of one's flow that ended or
 * failed, Let people know) and no other Workspace line, and Let people know
 * is offered again on the flow canvas.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// The source of a PHP function of a product file, up to its closing brace.
function automation_flows_bell_test_php($file, $name)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$start = strpos($source, "\nfunction " . $name . '(');
	$end = ($start !== false) ? strpos($source, "\n}\n", $start) : false;

	return (($start !== false) && ($end !== false)) ? substr($source, $start, $end - $start) : '';
}

// The lines a flow writes, and nothing the Workspace alone writes.
function test_automation_flows_bell_kinds()
{
	pg_assert_same(array('flow_finished', 'scheduled_notice', 'flow_shared', 'flows_stopped', 'flow_taken_over'), pg_notification_flow_kinds(), 'a run that ended or failed, Let people know, a flow shared, a deleted account\'s flows stopped');
}

// Without the flow tables (the test runner has no database) no Workspace
// row passes the ladder while the Workspace is off.
function test_automation_flows_bell_ladder_without_flows()
{
	pg_assert_false(defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED, 'the Workspace is off in the test runner');
	pg_assert_false(pg_notification_off_line(5, 9), 'no flow tables, no flow line');
	pg_assert_false(pg_notification_off_line(0, 9), 'nobody addressed');
	pg_assert_false(pg_notification_off_line(5, 0), 'no inbox line');

	$row = array('action' => 'workspace', 'target_user_id' => 5, 'reference_id' => 9);
	$rights = array('id' => 5, 'role' => 3, 'manage_ecommerce' => false, 'manage_forms' => false, 'manage_erp' => false, 'manage_erp_cash' => false);

	pg_assert_false(pg_notification_visible($row, $rights), 'a Workspace row with the Workspace off and no flows');
	pg_assert_false(pg_notification_visible(array('action' => 'workspace', 'target_user_id' => 0, 'reference_id' => 9), $rights), 'never unaddressed');
}

// The ladder asks the inbox line's kind with the Workspace off; the columns
// the endpoints read carry the inbox line; describing, reading and the row's
// button follow.
function test_automation_flows_bell_wiring()
{
	pg_assert_contains("return pg_notification_off_line(\$target, (int) (\$notification['reference_id'] ?? 0))\n\t\t\t&& pg_notification_ws_line_open(", automation_flows_bell_test_php('includes/notifications.php', 'pg_notification_visible'), 'the ladder asks the line');
	pg_assert_contains(', target_user_id, reference_id', automation_flows_bell_test_php('includes/notifications.php', 'pg_notification_ladder_columns'), 'the columns carry the line');
	pg_assert_contains("(\$workspace_on || pg_notification_off_lines_on())", automation_flows_bell_test_php('includes/notifications.php', 'pg_notification_display'), 'described while flows run');
	pg_assert_contains("pg_notification_off_lines_on())", automation_flows_bell_test_php('includes/notifications.php', 'pg_notification_mark_read'), 'read in the inbox too');
	pg_assert_contains("'url'   => !ws_enabled() ? '' :", automation_flows_bell_test_php('includes/workspace/notify.php', 'ws_inbox_describe'), 'a notice opens nothing with the Workspace off');
	pg_assert_contains("((\$display['action'] === 'workspace') && ((string) \$display['url'] === '')) ? ''", automation_flows_bell_test_php('includes/panel/notifications.php', 'pg_panel_get_notifications'), 'a row with nowhere to go has no button');
}

// Let people know is offered again with the Workspace off.
function test_automation_flows_bell_notify_runs()
{
	pg_assert_false(in_array('notify', ws_flow_kinds_workspace(), true), 'notify runs without the Workspace');
	pg_assert_false(ws_flow_node_needs_workspace(array('id' => 'n2', 'kind' => 'notify', 'label' => '', 'x' => 0, 'y' => 0, 'config' => array('user_ids' => array(1), 'text' => 'An order came'))), 'whatever its settings');
}

// The push sender asks the bell's ladder for a Workspace line's kind: with
// the Workspace on every kind wakes a device; with it off a flow's line and
// a table share's line do while flows and Data are on, a channel's stays
// silent.
function test_automation_flows_bell_push_gate()
{
	$off = pg_notification_off_kinds(true, false, true);

	pg_assert_true(pg_notification_ws_kind_through('scheduled_notice', true, $off), 'Let people know, Workspace on');
	pg_assert_true(pg_notification_ws_kind_through('wtable_shared', true, $off), 'a table shared, Workspace on');
	pg_assert_true(pg_notification_ws_kind_through('mention', true, $off), 'a mention, Workspace on');
	pg_assert_true(pg_notification_ws_kind_through('mention', true, array()), 'a mention, Workspace on, nothing else on');

	pg_assert_true(pg_notification_ws_kind_through('scheduled_notice', false, $off), 'Let people know, Workspace off');
	pg_assert_true(pg_notification_ws_kind_through('flow_finished', false, $off), 'a run ended, Workspace off');
	pg_assert_true(pg_notification_ws_kind_through('wtable_shared', false, $off), 'a table shared, Workspace off');
	pg_assert_false(pg_notification_ws_kind_through('mention', false, $off), 'a mention, Workspace off');
	pg_assert_false(pg_notification_ws_kind_through('task_assigned', false, $off), 'a task, Workspace off');
	pg_assert_false(pg_notification_ws_kind_through('mail_assigned', false, $off), 'mail off, its line held back');

	pg_assert_false(pg_notification_ws_kind_through('scheduled_notice', false, pg_notification_off_kinds(false, false, true)), 'flows off');
	pg_assert_false(pg_notification_ws_kind_through('wtable_shared', false, pg_notification_off_kinds(true, false, false)), 'Data off');

	// The test runner has no flows, mail or Data and the Workspace off.
	pg_assert_false(pg_notification_ws_kind_through_now('scheduled_notice'), 'nothing on in the runner');
}

// The sender reaches the gate at send time and no longer asks the Workspace
// switch alone; the pending list holds quiet hours with the Workspace off.
function test_automation_flows_bell_push_wiring()
{
	$sender = automation_flows_bell_test_php('includes/push.php', 'pg_push_queue_still_relevant');

	pg_assert_contains("return ws_ready() && ws_push_still_relevant(\$user_id, \$reference_id);", $sender, 'the ws line asked at send time');
	pg_assert_false(strpos($sender, 'WORKSPACE_ENABLED') !== false, 'no Workspace switch of its own');
	pg_assert_contains("if (!pg_notification_ws_kind_through_now((string) \$row['kind'])) {", automation_flows_bell_test_php('includes/workspace/notify.php', 'ws_push_still_relevant'), 'the kind asked of the ladder');
	pg_assert_contains("\$kinds = pg_notification_off_kinds_now();", automation_flows_bell_test_php('includes/notifications.php', 'pg_notification_off_line'), 'the bell reads the same kinds');
	pg_assert_contains("WORKSPACE_ENABLED) || pg_notification_off_lines_on()) {", automation_flows_bell_test_php('includes/panel/notifications.php', 'pg_panel_push_pending'), 'quiet hours hold with the Workspace off');
}
