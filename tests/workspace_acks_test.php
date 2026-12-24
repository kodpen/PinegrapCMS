<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for read receipts (includes/workspace/acks.php): what a take back
 * leaves behind in the inbox and the bell.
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
require_once(__DIR__ . '/helpers/php_run.php');

// The source of one function of a file under pinegrap/.
function workspace_acks_test_function($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$next = strpos($source, "\nfunction ", $start + 1);

	return ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start);
}

// Stop asking for read receipts: the day-old reminders it sent stop asking
// too, in the Workspace inbox and in the bell, so no unread line leads to a
// message without its Read it button.
function test_workspace_ack_take_back_reads_the_reminders()
{
	$request = workspace_acks_test_function('includes/workspace/acks.php', 'ws_ack_request');

	pg_assert_contains('ws_ack_reminders_read(array((int) $message[\'id\']))', $request, 'the take back reads them');

	$request = workspace_acks_test_function('includes/workspace/acks.php', 'ws_ack_reminders_read');

	pg_assert_contains("kind = 'ack_reminder'", $request, 'the reminders of the message are found');
	pg_assert_contains('UPDATE ws_inbox SET read_at', $request, 'and marked read');
	pg_assert_contains('ws_bell_sync_read(', $request, 'in the bell of each reminded person as well');
}

// A conversation that was cleared is kept as it was: the button is refused
// there, so a request under the floor waits for nobody. It is on no list of
// what waits, offers no button and sends no reminder, and the reminders it
// already sent stop asking.
function test_workspace_ack_of_a_cleared_conversation_waits_for_nobody()
{
	$acks = 'includes/workspace/acks.php';
	$waiting = workspace_acks_test_function($acks, 'ws_acks_waiting');

	$join = workspace_acks_test_function('includes/workspace/eras.php', 'ws_live_messages_join_sql');

	pg_assert_contains('" . ws_live_messages_join_sql() . "', $waiting, 'the list leaves out what is under the floor before it is cut to twenty');
	pg_assert_same(false, strpos($waiting, 'era_floor'), 'by the rule every such count shares, none of its own');
	pg_assert_contains("' > live.era_floor'", $join);
	pg_assert_contains('ws_eras_ready()', $join, 'on a database that has the floor');
	pg_assert_contains('ws_message_in_past($message)', workspace_acks_test_function($acks, 'ws_ack_set_check'), 'the answer is refused for every caller');
	pg_assert_contains('!ws_message_in_past($row)', workspace_acks_test_function($acks, 'ws_acks_map'), 'the message offers no button');

	$run = workspace_acks_test_function($acks, 'ws_acks_run');

	pg_assert_true(strpos($run, 'ws_message_in_past($message)') !== false && strpos($run, 'ws_message_in_past($message)') < strpos($run, 'ws_notify('), 'no reminder is sent');

	$clear = workspace_acks_test_function('includes/workspace/eras.php', 'ws_channel_clear');

	pg_assert_true(strpos($clear, 'ws_acks_freeze(') > strpos($clear, 'ws_channel_floor_forget()'), 'the clear reads the reminders sent before it');
	pg_assert_contains('ws_ack_reminders_read(', workspace_acks_test_function($acks, 'ws_acks_freeze'));
}

// What waits in a channel is counted alike: approvals, read receipts and the
// channel's line of open items all begin after the message it was cleared at.
function test_workspace_waiting_counts_share_the_floor_of_a_cleared_channel()
{
	$result = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
define("OUTPUT_PATH", "/");
define("OUTPUT_SOFTWARE_DIRECTORY", "pinegrap");
$asked = array();
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function pg_schema_has($table) { return true; }
function waf_table_has_column($table, $column) { return true; }
function db_value($sql) { $GLOBALS["asked"][] = $sql; return 60; }
function db_items($sql) { $GLOBALS["asked"][] = $sql; return array(); }
require PG_FUNCTIONS_DIR . "/includes/workspace/eras.php";
require PG_FUNCTIONS_DIR . "/includes/workspace/acks.php";
require PG_FUNCTIONS_DIR . "/includes/workspace/approvals.php";
ws_acks_waiting(array("id" => 7));
ws_approvals_waiting(array("id" => 7), 5);
echo json_encode(array("asked" => implode(" | ", $asked), "floor" => ws_channel_floor(3)));');

	if ($result === null) {
		return;
	}

	pg_assert_false(isset($result['error']), (string) ($result['error'] ?? ''));

	$asked = (string) preg_replace('/\s+/', ' ', (string) $result['asked']);

	pg_assert_contains('INNER JOIN ws_channels live ON live.id = m.channel_id AND m.id > live.era_floor', $asked, 'read receipts');
	pg_assert_contains('INNER JOIN ws_channels live ON live.id = a.channel_id AND a.message_id > live.era_floor', $asked, 'approvals');
	pg_assert_same(60, $result['floor'], 'the floor the line of open items reads is the same column');
	pg_assert_contains('ws_channel_floor($channel_id)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/open_items.php'), 'the line of open items');
}
