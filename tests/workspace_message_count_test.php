<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for counting the messages of the last moments
 * (includes/workspace/messages.php): the brake on typing and the hour of a
 * flow read the newest rows of ws_messages alone, and give the answer the
 * whole table would.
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

// Runs $steps over messages in an in-memory database, in a process of its
// own. $add($count, $sender, $at, $place, $group) writes messages; $floors
// holds the id each count began at; the moment is always $now.
function workspace_message_count_test_run($steps)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
$pdo = new PDO("sqlite::memory:"); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE ws_messages (id INTEGER PRIMARY KEY AUTOINCREMENT, sender_kind, sender_id INTEGER, created_at INTEGER, asked_place DEFAULT \'\', file_group INTEGER DEFAULT 0)");
$floors = array();
$column = true;
function db_value($sql) { global $pdo, $floors; if (strpos($sql, "COUNT(*)") !== false) { $floors[] = preg_match("/id > \x27([0-9]+)\x27/", $sql, $found) ? (int) $found[1] : -1; } return $pdo->query($sql)->fetchColumn(); }
function pg_schema_has($table, $name = null) { global $column; return $column; }
function ws_file_group_counted_sql() { return " AND (file_group = 0 OR file_group = id)"; }
$source = str_replace("\r\n", "\n", (string) file_get_contents($pg_dir . "/includes/workspace/messages.php"));
preg_match_all("/^define\(\x27(WS_MESSAGES_A_MINUTE|WS_MESSAGES_LOOK_BACK|WS_MESSAGE_UNATTENDED)\x27.*$/m", $source, $defines);
$code = implode("\n", $defines[0]);
foreach (array("ws_message_unattended_ready", "ws_messages_floor", "ws_messages_typed_lately", "ws_messages_of_flow_lately", "ws_flow_writing", "ws_message_pressed", "ws_message_unattended_tag", "ws_rate_limited") as $name) {
	if (preg_match("/^function " . $name . "\(.*?^\}/ms", $source, $found)) { $code .= "\n" . $found[0]; }
}
eval($code);
$now = 1790000000;
$add = function ($count, $sender, $at, $place = "", $group = 0) use ($pdo) {
	$pdo->beginTransaction();
	for ($i = 0; $i < $count; $i++) {
		$pdo->exec("INSERT INTO ws_messages (sender_kind, sender_id, created_at, asked_place, file_group) VALUES (\'user\', " . (int) $sender . ", " . (int) $at . ", \'" . $place . "\', " . (int) $group . ")");
	}
	$pdo->commit();
	return (int) $pdo->lastInsertId();
};
$out = array();
' . $steps . '
echo json_encode($out);');
}

function test_workspace_message_count_reads_the_newest_rows_alone()
{
	$run = workspace_message_count_test_run('
$add(20000, 5, $now - 90000);
$add(7, 5, $now - 10);
$out["typed"] = ws_messages_typed_lately(5, $now);
$out["old rows left unread"] = $floors[0] >= 18000;
');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('typed' => 7, 'old rows left unread' => true), $run);
}

// The rows of one minute may be more than any fixed number of newest rows.
function test_workspace_message_count_holds_while_others_write_a_lot()
{
	$run = workspace_message_count_test_run('
$add(12000, 6, $now - 5000);
$add(20, 5, $now - 50);
$add(9000, 6, $now - 20);
$out["typed"] = ws_messages_typed_lately(5, $now);
$out["old rows left unread"] = $floors[0] > 0;
$out["21st refused"] = ws_rate_limited(5, $now);
$out["a minute later"] = ws_rate_limited(5, $now + 11);
');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('typed' => 20, 'old rows left unread' => true, '21st refused' => true, 'a minute later' => false), $run);
}

function test_workspace_message_count_keeps_the_answers_of_the_brake()
{
	$run = workspace_message_count_test_run('
$add(3000, 6, $now - 5000);
$head = $add(1, 5, $now - 30);
$pdo->exec("UPDATE ws_messages SET file_group = id WHERE id = " . $head);
$add(12, 5, $now - 30, "", $head);
$add(4, 5, $now - 25, "panel:view_orders.php");
$add(60, 5, $now - 25, "unattended");
$add(60, 5, $now - 25, "unattended:12");
$out["typed"] = ws_messages_typed_lately(5, $now);
$pdo->exec("DELETE FROM ws_messages");
$out["empty table"] = ws_messages_typed_lately(5, $now);
$add(3, 5, $now - 1);
$out["ids after a hole"] = ws_messages_typed_lately(5, $now);
$column = false;
$out["before the update"] = ws_messages_typed_lately(5, $now);
');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('typed' => 5, 'empty table' => 0, 'ids after a hole' => 3, 'before the update' => 3), $run);
}

// The hour is the flow's: neither its owner's other flows nor what the
// owner types count in it.
function test_workspace_message_count_of_one_flow_in_an_hour()
{
	$run = workspace_message_count_test_run('
$add(3000, 5, $now - 90000, "unattended:12");
$add(10, 5, $now - 3601, "unattended:12");
$add(700, 5, $now - 3599, "unattended:12");
$add(5000, 6, $now - 1800);
$add(40, 5, $now - 60, "unattended:1");
$add(40, 5, $now - 60, "unattended:120");
$add(40, 5, $now - 60, "unattended");
$add(500, 5, $now, "unattended:12");
$out["flow 12"] = ws_messages_of_flow_lately(12, $now);
$out["old rows left unread"] = $floors[0] > 0;
$out["flow 1"] = ws_messages_of_flow_lately(1, $now);
$out["no flow"] = ws_messages_of_flow_lately(0, $now);
$column = false;
$out["before the update"] = ws_messages_of_flow_lately(12, $now);
');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('flow 12' => 1200, 'old rows left unread' => true, 'flow 1' => 40, 'no flow' => 0, 'before the update' => 0), $run);
}

// A message names the flow whose box is at work, and only while it is.
function test_workspace_message_count_a_message_names_its_flow()
{
	$run = workspace_message_count_test_run('
$out["typed"] = ws_message_unattended_tag(array(), 0);
$out["a clock"] = ws_message_unattended_tag(array("unattended" => true), 0);
$out["an application"] = ws_message_unattended_tag(array("unattended" => true), 3);
$was = ws_flow_writing(12);
$out["a box"] = ws_message_unattended_tag(array("unattended" => true), 0);
$out["a card of an assistant"] = ws_message_unattended_tag(array(), 3);
$inner = ws_flow_writing(13);
$out["a flow it starts"] = ws_message_unattended_tag(array("unattended" => true), 0);
ws_flow_writing($inner);
$out["back in the first"] = ws_message_unattended_tag(array("unattended" => true), 0);
ws_flow_writing($was);
$out["after it"] = ws_message_unattended_tag(array("unattended" => true), 0);
$out["a job started later"] = ws_message_unattended_tag(array("flow_id" => 14), 3);
ws_message_pressed(true);
$out["a pressed card"] = ws_message_unattended_tag(array(), 0);
ws_message_pressed(false);
$out["typed after it"] = ws_message_unattended_tag(array(), 0);
$column = false;
$out["before the update"] = ws_message_unattended_tag(array("unattended" => true), 0);
');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('typed' => '', 'a clock' => 'unattended', 'an application' => '', 'a box' => 'unattended:12', 'a card of an assistant' => 'unattended:12',
		'a flow it starts' => 'unattended:13', 'back in the first' => 'unattended:12', 'after it' => 'unattended', 'a job started later' => 'unattended:14', 'a pressed card' => 'unattended', 'typed after it' => '', 'before the update' => ''), $run);

	pg_assert_contains('ws_message_unattended_tag($options, $app_id)', pg_test_function_source('ws_message_send'));
}

// No tag of a flow's message is a place of a talk, so no screen shows it, and
// a discussion's copy in its channel is no second message of the flow.
function test_workspace_message_count_tag_stays_inside()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_ask.php');

	pg_assert_same(null, ws_talk_place_parse('unattended:12'));
	pg_assert_same('', ws_talk_place_label('unattended:12', array()));

	$copy = pg_test_function_source('ws_thread_copy_sync');
	pg_assert_contains("strpos((string) (\$message['asked_place'] ?? ''), WS_MESSAGE_UNATTENDED) === 0", $copy);
	pg_assert_contains("\", '\" . WS_MESSAGE_UNATTENDED . \"'\"", $copy, 'the copy says nobody typed it and names no flow');
}
