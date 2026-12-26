<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for ws_approvals_waiting() (includes/workspace/approvals.php): the
 * requests waiting for a person's answer on the overview, the dashboard's
 * waiting card, the briefing and My day. A request whose deadline went by
 * refuses the answer (ws_approval_decide_check()) until the job lets it
 * expire, so it is not listed as waiting; nor is one asked before the
 * channel's conversation was cleared, which is kept there as it was.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Function definitions only: nothing in the file runs a query when loaded.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php');
require_once(__DIR__ . '/helpers/php_run.php');

// Runs ws_approvals_waiting() in a PHP process of its own, with approvals.php
// loaded on a fake db layer that keeps the query it is asked. Null when PHP
// cannot be started again.
function approvals_waiting_test_query()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgapvwait');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $argv[1]);
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
$GLOBALS['asked'] = '';

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table) { return true; }
function db_items($sql) { $GLOBALS['asked'] = $sql; return array(); }

require PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php';

$out = ws_approvals_waiting(array('id' => 7), 5);
echo json_encode(array('rows' => $out, 'sql' => $GLOBALS['asked'], 'now' => time()));
PHP;

	file_put_contents($file, "<?php\n" . $script);
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' 2>&1', $output);
	@unlink($file);

	$result = json_decode(implode("\n", $output), true);

	return is_array($result) ? $result : array('sql' => implode("\n", $output), 'now' => 0, 'rows' => array());
}

// The overview reads only the requests still open to an answer: a deadline
// passed leaves the request out, one without a deadline or a later one keeps it.
function test_approvals_waiting_leaves_out_a_passed_deadline()
{
	$result = approvals_waiting_test_query();

	if ($result === null) {
		return;
	}

	$sql = preg_replace('/\s+/', ' ', (string) $result['sql']);

	pg_assert_contains("p.user_id = '7' AND p.decision = 'pending'", $sql, 'the person\'s own pending answers');
	pg_assert_contains('a.closed_at = 0', $sql, 'open requests only');
	pg_assert_true(preg_match("/\\(a\\.closes_at = 0 OR a\\.closes_at > '(\\d+)'\\)/", $sql, $match) === 1, 'a request whose deadline passed is not waiting');
	pg_assert_true(isset($match[1]) && (abs((int) $match[1] - (int) $result['now']) <= 5), 'the deadline is laid against now');
}

// The read itself, as it is built for a person at a moment.
function test_approvals_waiting_sql()
{
	$sql = preg_replace('/\s+/', ' ', ws_approvals_waiting_sql(12, 1700000000));

	pg_assert_contains("(a.closes_at = 0 OR a.closes_at > '1700000000')", $sql, 'the deadline laid against the moment given');
	pg_assert_contains("p.user_id = '12'", $sql, 'the person given');
	pg_assert_contains('ORDER BY a.id DESC LIMIT 50', $sql, 'newest first, as before');
}

// Runs a piece of PHP on approvals.php with a fake db layer: channel 3 was
// cleared at $floor, $ready says whether the database has the versions of a
// conversation. $asked keeps every read.
function approvals_waiting_test_cleared($ready, $floor, $script)
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
$ready = ' . var_export($ready, true) . ';
$floor = ' . (int) $floor . ';
' . <<<'PHP'
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
$asked = array();
$notified = array();

class db { public static $con = null; }

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table) { return true; }
function waf_table_has_column($table, $column) { return $GLOBALS['ready']; }
function db_value($sql) { return $GLOBALS['floor']; }
function db_items($sql) { $GLOBALS['asked'][] = preg_replace('/\s+/', ' ', $sql); return $GLOBALS['answers'][count($GLOBALS['asked']) - 1] ?? array(); }
function ws_channel($id) { return array('id' => (int) $id, 'kind' => 'public', 'archived_at' => 0); }
function ws_row_ahead($kind, $id) { return false; }

require PG_FUNCTIONS_DIR . '/includes/workspace/eras.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php';
PHP
	. "\n" . $script);
}

// The floor is read with the requests, by the shared FROM and WHERE, so the
// list, the digest sheet's count and the line about a leaver's requests all
// leave out what was asked before the conversation was cleared.
function test_approvals_waiting_leaves_out_a_cleared_conversation()
{
	$result = approvals_waiting_test_cleared(true, 60, 'ws_approvals_waiting(array("id" => 7), 5); echo json_encode(array("sql" => $asked[0], "from" => preg_replace("/\s+/", " ", ws_approvals_waiting_from_sql(7, 1700000000))));');

	if ($result === null) {
		return;
	}

	pg_assert_false(isset($result['error']), (string) ($result['error'] ?? ''));
	pg_assert_contains('INNER JOIN ws_channels live ON live.id = a.channel_id AND a.message_id > live.era_floor', (string) $result['sql'], 'the list');
	pg_assert_contains('INNER JOIN ws_channels live ON live.id = a.channel_id AND a.message_id > live.era_floor', (string) $result['from'], 'the shared part');
}

// A database without the versions of a conversation has no such column.
function test_approvals_waiting_without_the_versions()
{
	$result = approvals_waiting_test_cleared(false, 0, 'ws_approvals_waiting(array("id" => 7), 5); echo json_encode(array("sql" => $asked[0]));');

	if ($result === null) {
		return;
	}

	pg_assert_false(isset($result['error']), (string) ($result['error'] ?? ''));
	pg_assert_false(strpos((string) $result['sql'], 'era_floor') !== false, 'the column is not asked for');
	pg_assert_contains("p.user_id = '7' AND p.decision = 'pending'", (string) $result['sql'], 'the requests still are');
}

// Today, the dashboard's two cards, GET /workspace/day, the briefing and its
// recap, and the assistant's list all take their requests from that reader,
// none from the table itself.
function test_approvals_waiting_every_reader_uses_the_list()
{
	$readers = array(
		'includes/workspace/home.php' => 'ws_approvals_waiting($viewer, 50)',
		'includes/dashboard/v2/cards/waiting.php' => 'ws_approvals_waiting($rights, 5)',
		'includes/dashboard/widgets/widget_28.php' => 'ws_approvals_waiting($rights, 50)',
		'includes/workspace/api_day.php' => 'ws_approvals_waiting($viewer, 20)',
		'includes/workspace/briefing.php' => 'ws_approvals_waiting($viewer, 20)',
		'includes/workspace/runs_ai.php' => 'ws_approvals_waiting($asker,',
		'includes/workspace/digest_sheet.php' => 'ws_approvals_waiting_from_sql((int) $asker[\'id\'], $now)',
		'includes/workspace/gone_work.php' => 'ws_approvals_waiting_from_sql($user_id, time())');

	foreach ($readers as $file => $call) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains($call, $source, $file);
	}
}

// The reads that ask more of a request keep their own query and take the
// same join: the calendar feed, and the Flows card's two.
function test_approvals_waiting_own_queries_take_the_join()
{
	foreach (array('includes/workspace/calendar_feed.php' => 1, 'includes/dashboard/v2/cards/flows.php' => 2) as $file => $count) {
		pg_assert_same($count, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), '" . ws_approvals_live_join_sql() . "'), $file);
	}
}

// The reminder a day before the deadline goes out for a request that can be
// answered, not for one asked before the conversation was cleared.
function test_approvals_waiting_no_reminder_for_a_cleared_conversation()
{
	$script = 'function db($sql) { $GLOBALS["asked"][] = $sql; }
function mysqli_affected_rows_stub() { return 1; }
function ws_message($id) { return array("id" => (int) $id, "channel_id" => 3, "deleted_at" => 0); }
function db_values($sql) { return array(7); }
function ws_rights_for_id($id) { return array("id" => $id); }
function ws_can_post_channel($viewer, $channel) { return true; }
function ws_notify($user_id, $kind, $about) { $GLOBALS["notified"][] = $about["message_id"]; }
$soon = array("channel_id" => 3, "created_by" => 2, "closes_at" => time() + 3600);
// The reads in turn: past their deadline, left open by an earlier clear, near their deadline.
$answers = array(array(), array(), array($soon + array("id" => 1, "message_id" => 60), $soon + array("id" => 2, "message_id" => 61)));
$source = file_get_contents(PG_FUNCTIONS_DIR . "/includes/workspace/approvals.php");
$start = strpos($source, "function ws_approvals_run(");
$body = substr($source, $start, strpos($source, "\n}", $start) - $start + 2);
eval(str_replace(array("function ws_approvals_run(", "mysqli_affected_rows(db::\$con)"), array("function ws_approvals_run_copy(", "mysqli_affected_rows_stub()"), $body));
$result = ws_approvals_run_copy();
echo json_encode(array("reminded" => $result["reminded"], "messages" => $notified));';
	$result = approvals_waiting_test_cleared(true, 60, $script);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('reminded' => 1, 'messages' => array(61)), $result, 'message 60 is under the floor, 61 is not');
}

// What waits in a channel is counted alike: approvals, read receipts and the
// channel's line of open items all begin after the message it was cleared at.
function test_approvals_waiting_counts_as_receipts_and_open_items_do()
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
function ws_row_ahead($kind, $id) { return false; }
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
	pg_assert_contains('ws_channel_floor($channel_id)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/open_items.php'), 'the line of open items');
}
