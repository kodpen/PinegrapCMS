<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the brake on typing (ws_rate_limited() in
 * includes/workspace/messages.php): twenty messages a minute stop a person
 * who writes by hand; what a flow, a scheduled action or a clock writes in
 * their name is neither stopped by it nor counted in it.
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

// The brake over messages in an in-memory database: how many each way of
// writing gets through, in a process of its own.
function workspace_message_brake_test_run()
{
	if (!in_array('sqlite', class_exists('PDO') ? PDO::getAvailableDrivers() : array(), true)) {
		return null;
	}

	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
$pdo = new PDO("sqlite::memory:"); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, sender_kind, sender_id INTEGER, created_at INTEGER, asked_place DEFAULT \'\', file_group INTEGER DEFAULT 0)");
$column = true;
function db_value($sql) { global $pdo; return $pdo->query($sql)->fetchColumn(); }
function lang($text) { return $text; }
function pg_schema_has($table, $name = null) { global $column; return $column; }
function ws_file_group_counted_sql() { return " AND (file_group = 0 OR file_group = id)"; }
function ws_can_post_channel($viewer, $channel) { return true; }
function ws_tokens_normalise($text) { return $text; }
function ws_mentions_typed_channel($text, $channel) { return $text; }
$source = (string) file_get_contents($pg_dir . "/includes/workspace/messages.php");
$source = str_replace("\r\n", "\n", $source);
$code = "define(\"WS_MESSAGE_MAX\", 4000);";
preg_match_all("/^define\(\x27(WS_MESSAGES_A_MINUTE|WS_MESSAGES_LOOK_BACK|WS_MESSAGE_UNATTENDED)\x27.*$/m", $source, $defines);
$code .= implode("\n", $defines[0]);
foreach (array("ws_message_unattended_ready", "ws_messages_floor", "ws_messages_typed_lately", "ws_message_pressed", "ws_rate_limited", "ws_message_send_check") as $name) {
	if (preg_match("/^function " . $name . "\(.*?^\}/ms", $source, $found)) { $code .= "\n" . $found[0]; }
}
eval($code);
$write = function ($times, $options) use ($pdo) {
	$sent = 0;
	for ($i = 0; $i < $times; $i++) {
		if (ws_message_send_check(array("id" => 5), array(), "Row " . $i, $options)["ok"]) {
			$sent++;
			$pdo->exec("INSERT INTO ws_messages (sender_kind, sender_id, created_at, asked_place) VALUES (\'user\', 5, " . time() . ", \'" . (empty($options["unattended"]) ? "" : WS_MESSAGE_UNATTENDED) . "\')");
		}
	}
	return $sent;
};
$out = array("flow" => $write(50, array("unattended" => true)));
$out["typed after it"] = $write(21, array());
$out["flow while braked"] = $write(5, array("unattended" => true));
$out["scheduled message waits"] = ws_rate_limited(5);
$out["another person"] = ws_rate_limited(6);
$pdo->exec("UPDATE ws_messages SET created_at = created_at - 61");
$out["a minute later"] = $write(3, array());
$column = false;
$out["before the update"] = ws_rate_limited(5);
echo json_encode($out);');
}

function test_workspace_message_brake_leaves_a_flow_alone_and_holds_typing()
{
	$run = workspace_message_brake_test_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array('flow' => 50, 'typed after it' => 20, 'flow while braked' => 5, 'scheduled message waits' => true,
		'another person' => false, 'a minute later' => 3, 'before the update' => false), $run);
}

// Every place that writes in a person's name with nobody typing says so, and
// nothing a request sends can say it.
function test_workspace_message_brake_every_unattended_writer_says_so()
{
	$source = function ($file) {
		return pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php');
	};

	foreach (array('approvals' => 2, 'interact' => 1, 'recurrence' => 1, 'flow_agent_box' => 1) as $file => $times) {
		pg_assert_same($times, substr_count((string) preg_replace('/[ ]+/', ' ', $source($file)), "'unattended' =>"), $file);
	}

	$scheduled = $source('scheduled');
	pg_assert_same(0, preg_match_all('/ws_message_send\((?![^;]*\'unattended\' => true)[^;]*;/', $scheduled), 'no box or scheduled action writes as if typed');
	pg_assert_contains("(string) \$action['question'], 0, 0, true)", $scheduled, 'the check-in box');
	pg_assert_contains("), 0, false, true);", $scheduled, 'the approval box');
	pg_assert_contains("array('new_channel' => true, 'unattended' => true)", $scheduled, "a customer's channel");
	pg_assert_same(2, substr_count($source('steps'), '), 0, true, true);'), 'a box that asks its owner first');

	foreach (array('actions', 'commands', 'scheduled_messages', 'api_resources', 'api_threads', 'api_templates') as $file) {
		pg_assert_same(0, substr_count($source($file), 'unattended'), $file . ' writes for a person');
	}
}

function test_workspace_message_brake_a_template_counts_as_the_brake_does()
{
	$check = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/templates.php');

	pg_assert_contains('ws_messages_typed_lately($viewer[\'id\']) + $messages > WS_MESSAGES_A_MINUTE', $check);
	pg_assert_same(0, substr_count($check, 'FROM ws_messages'), 'no count of its own');
}

// The tag that says so is no place of a talk: no screen shows it.
function test_workspace_message_brake_tag_is_no_place()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_ask.php');

	pg_assert_contains("define('WS_MESSAGE_UNATTENDED', 'unattended');", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php'));
	pg_assert_same(null, ws_talk_place_parse('unattended'));
	pg_assert_same('', ws_talk_place_label('unattended', array()));
}
