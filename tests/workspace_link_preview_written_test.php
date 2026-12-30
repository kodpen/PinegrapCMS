<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which addresses a message no person typed gets a link preview
 * for (includes/workspace/link_preview_written.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_jobs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_outside.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/link_preview_written.php');

function test_workspace_link_preview_written_known_is_the_same_address()
{
	$listed = array('https://news.example/feed', 'http://old.example/a?x=1', 'https://shop.example');

	foreach (array(
		'https://news.example/feed'          => true,
		'https://NEWS.example:443/feed#top'  => true,
		'https://shop.example/'              => true,
		'http://old.example/a?x=1'           => true,
		'https://old.example/a?x=1'          => true,
		'http://news.example/feed'           => false,
		'https://news.example/feed?d=order'  => false,
		'https://news.example/feed/order'    => false,
		'https://news.example/'              => false,
		'https://old.example/a?x=2'          => false,
		'https://old.example/a'              => false,
		'https://news.example.evil.example/feed' => false,
		'https://news.example:8443/feed'     => false,
	) as $url => $known) {
		pg_assert_same($known, ws_link_preview_known($url, $listed, array()), $url);
	}

	pg_assert_true(ws_link_preview_known('https://a.example/one?p=2', array(), array('a.example/one?p=2')), 'opened by the run');
	pg_assert_true(ws_link_preview_known('https://a.example/', array(), array('a.example')), 'a site\'s root as the log names it');
	pg_assert_false(ws_link_preview_known('http://a.example/one?p=2', array(), array('a.example/one?p=2')), 'the log keeps no scheme, so http is not taken for it');
	pg_assert_false(ws_link_preview_known('https://a.example/one?p=3', array(), array('a.example/one?p=2')), 'another query');
}

function test_workspace_link_preview_written_urls_of_a_box()
{
	$graph = array('nodes' => array(array('body' => "See https://a.example/x, and [b](https://b.example/y).\nhttps://c.example/?q={{node.1.text}}"), array('web' => array('https://d.example/')), 7, null));
	$urls = ws_link_preview_urls_of($graph);

	pg_assert_same(array('https://a.example/x', 'https://b.example/y', 'https://c.example/?q={{node.1.text}}', 'https://d.example/'), $urls);
	pg_assert_false(ws_link_preview_known('https://c.example/?q=order', $urls, array()), 'a filled address is not the one of the box');
	pg_assert_false(ws_link_preview_known('https://c.example/?q=', $urls, array()));
}

function test_workspace_link_preview_written_opened_leaves_refused_out()
{
	$log = '';

	foreach (array(
		array('source' => 'web', 'name' => 'a.example/one', 'bytes' => 10, 'cut' => false),
		array('source' => 'web', 'name' => 'b.example/two', 'refused' => 'not_listed'),
		array('source' => 'mcp', 'name' => 'c.example/three', 'bytes' => 3, 'cut' => false),
		array('source' => 'search', 'name' => 'e.example/five', 'bytes' => 3, 'cut' => false),
	) as $values) {
		$log .= ws_assist_log_line(array('t' => 1, 'kind' => 'source_read', 'values' => $values));
	}

	$log .= ws_assist_log_line(array('t' => 1, 'kind' => 'refused', 'values' => array('source' => 'web', 'name' => 'd.example/four')));

	pg_assert_same(array('a.example/one'), ws_link_preview_opened($log));
	pg_assert_same(array(), ws_link_preview_opened(''));
}

// The pass itself, over rows of every kind of writer: which addresses are
// asked for, and which rows are closed with no read.
function test_workspace_link_preview_written_pass_reads_only_what_is_known()
{
	$script = '<?php
define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
define("HOSTNAME_SETTING", "www.example.com");
define("PATH", "/");
define("SOFTWARE_DIRECTORY", "panel");
define("WS_MESSAGE_UNATTENDED", "unattended");
class db { public static $con; }
function pg_tr_prefix_map() { return array(); }
function get_access_control_type($folder) { return "public"; }
function e($text) { return addslashes($text); }
function pg_demo() { return false; }
function pg_config_text($name) { return ""; }
function pg_schema_has($table) { return true; }
function ws_ai_is_app($id) { return $id === 70; }
function ws_agents_ready() { return true; }
function ws_message($id) { return $GLOBALS["messages"][$id] ?? null; }
function ws_assist_log_lines($log) { return json_decode((string) $log, true) ?: array(); }
$messages = json_decode(stream_get_contents(STDIN), true);
foreach ($messages as $id => $m) { $messages[$id] = $m + array("id" => $id, "parent_id" => 0, "sender_kind" => "user", "sender_id" => 5, "asked_place" => "", "deleted_at" => 0, "created_at" => 1000); }
$job = array("flow_id" => 9, "config" => json_encode(array("web" => array("https://filled.example/feed"))), "log" => json_encode(array(array("kind" => "source_read", "values" => array("source" => "web", "name" => "opened.example/a?b=1")))));
$closed = array();
function db($sql) { if (preg_match("/state = .none.\s+WHERE message_id = .(\d+)/", $sql, $m)) { $GLOBALS["closed"][] = (int) $m[1]; } if (preg_match("/SET read_at = .*message_id = .(\d+)/s", $sql, $m)) { $GLOBALS["claimed"][] = (int) $m[1]; } }
$claimed = array();
function db_item($sql) { preg_match("/id = .(\d+)/", $sql, $m); return $GLOBALS["messages"][(int) $m[1]] ?? null; }
function db_value($sql) {
	if (strpos($sql, "FROM ws_agents")) { return (strpos($sql, "app_id = \'71\'") && strpos($sql, "kind = \'model\'")) ? 1 : 0; }
	return 0;
}
function db_values($sql) { return strpos($sql, "f.id IN (9)") ? array(json_encode(array("nodes" => array(array("body" => "Read https://box.example/page and https://box.example/?q={{x}} and {{form.website}}", "web" => array("https://listed.example/feed")))))) : array(); }
function db_items($sql) {
	if (strpos($sql, "FROM ws_link_previews")) { $out = array(); foreach ($GLOBALS["messages"] as $id => $m) { if (!empty($m["row"])) { $out[] = array("message_id" => $id, "url" => $m["row"]); } } return $out; }
	if (strpos($sql, "FROM ws_assist_jobs")) { return (strpos($sql, "flow_id = \'9\'") || strpos($sql, "id = \'3\'")) ? array($GLOBALS["job"]) : array(); }
	if (strpos($sql, "FROM ws_scheduled_actions")) { return array(array("action" => json_encode(array("body" => "https://later.example/x {{result}} https://later.example/{{name}}")), "then_action" => null)); }
	if (strpos($sql, "FROM ws_ai_requests")) { preg_match("/reply_message_id = .(\d+)/", $sql, $m); $r = $GLOBALS["messages"][(int) $m[1]]["request"] ?? null; return $r ? array($r) : array(); }
	return array();
}
require PG_FUNCTIONS_DIR . "/includes/fn/link_resolve.php";
require PG_FUNCTIONS_DIR . "/includes/workspace/link_preview.php";
// Past the claim the pass needs a connection to count its row: the claim
// itself says that the address would be read.
$left = array_keys(array_filter($messages, function ($m) { return !empty($m["row"]); }));
$all = $messages;
foreach ($left as $id) {
	$messages = $all;
	foreach ($messages as $other => $m) { if ($other !== $id) { unset($messages[$other]["row"]); } }
	try { ws_link_preview_run(); } catch (\Throwable $e) { if (!in_array($id, $claimed, true)) { throw $e; } }
}
echo json_encode(array("closed" => $closed, "claimed" => $claimed));
';
	$flow = array('asked_place' => 'unattended:9');
	$ai = array('sender_kind' => 'app', 'sender_id' => 70);
	$rows = array(
		// message => row, read
		1  => array(array('row' => 'https://any.example/?d=1'), true, 'a person\'s message'),
		2  => array(array('row' => 'https://any.example/?d=1', 'sender_kind' => 'app', 'sender_id' => 80), true, 'an application outside the site'),
		3  => array($ai + array('row' => 'https://any.example/?d=1'), false, 'Pinegrap AI, an address nobody named'),
		4  => array(array('row' => 'https://any.example/?d=1', 'sender_kind' => 'app', 'sender_id' => 71), false, 'a model assistant'),
		5  => array($ai + array('row' => 'https://www.example.com/tr'), false, 'a name of this site that leads nowhere'),
		6  => array($ai + array('row' => 'https://www.example.com/'), true, 'this site'),
		7  => array($flow + array('row' => 'https://box.example/page'), true, 'an address of the flow\'s box'),
		8  => array($flow + array('row' => 'https://box.example/?q=order'), false, 'one the box was filled with'),
		9  => array($flow + array('row' => 'https://listed.example/feed'), true, 'listed for the flow\'s job'),
		10 => array($flow + array('row' => 'https://listed.example/feed?d=1'), false, 'the listed host with another query'),
		11 => array($flow + array('row' => 'https://opened.example/a?b=1'), true, 'opened by the flow\'s job'),
		12 => array($flow + array('row' => 'https://opened.example/a?b=1', 'sender_kind' => 'app', 'sender_id' => 80), true, 'a flow writing as an application'),
		13 => array($flow + array('row' => 'https://any.example/', 'sender_kind' => 'app', 'sender_id' => 80), false, 'a flow writing as an application, another address'),
		14 => array(array('asked_place' => 'unattended', 'row' => 'https://later.example/x'), true, 'the person\'s scheduled message'),
		15 => array(array('asked_place' => 'unattended', 'row' => 'https://any.example/'), false, 'a press on a card'),
		16 => array($ai + array('row' => 'https://asked.example/p', 'request' => array('message_id' => 40, 'assist_job_id' => 0)), true, 'an address of the person\'s question'),
		17 => array($ai + array('row' => 'https://asked.example/p?d=1', 'request' => array('message_id' => 40, 'assist_job_id' => 0)), false, 'the question\'s host with a query'),
		18 => array($ai + array('row' => 'https://other.example/p', 'request' => array('message_id' => 41, 'assist_job_id' => 0)), false, 'the question was a flow\'s'),
		19 => array($ai + array('row' => 'https://opened.example/a?b=1', 'request' => array('message_id' => 40, 'assist_job_id' => 3)), true, 'opened by the job it is part of'),
		21 => array($flow + array('row' => 'https://visitor.example/'), false, 'a form\'s field filled into the box'),
		22 => array($flow + array('row' => 'https://filled.example/feed'), false, 'filled into the job\'s list by a placeholder'),
		23 => array(array('asked_place' => 'unattended', 'row' => 'https://later.example/order'), false, 'a placeholder of the scheduled message'),
		24 => array($ai + array('row' => 'https://listed.example/feed', 'request' => array('message_id' => 40, 'assist_job_id' => 3)), true, 'the list of the job\'s flow'),
		25 => array($ai + array('row' => 'https://quoted.example/q?a=1', 'request' => array('message_id' => 42, 'assist_job_id' => 0)), true, 'a text the person pasted into the question'),
		20 => array(array('asked_place' => 'unattended:8', 'row' => 'https://box.example/page'), false, 'another flow\'s box'),
	);
	$messages = array(
		40 => array('body' => 'What is on https://asked.example/p?'),
		42 => array('body' => "> From a mail: https://quoted.example/q?a=1\nWhat is this?"),
		41 => array('body' => 'https://other.example/p', 'asked_place' => 'unattended:9'),
	);

	foreach ($rows as $id => $one) {
		$messages[$id] = $one[0] + array('body' => 'Look: ' . $one[0]['row']);
	}

	$file = tempnam(sys_get_temp_dir(), 'pglw');
	file_put_contents($file, $script);
	$process = proc_open(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr ' . escapeshellarg($file), array(array('pipe', 'r'), array('pipe', 'w'), array('pipe', 'w')), $pipes);
	fwrite($pipes[0], json_encode($messages));
	fclose($pipes[0]);
	$out = stream_get_contents($pipes[1]);
	$errors = stream_get_contents($pipes[2]);
	proc_close($process);
	unlink($file);

	$answer = json_decode($out, true);
	pg_assert_true(is_array($answer), 'the script answers: ' . $out . $errors);

	foreach ($rows as $id => $one) {
		pg_assert_same($one[1], in_array($id, $answer['claimed'], true), $one[2]);
		pg_assert_same(!$one[1], in_array($id, $answer['closed'], true), $one[2] . ': closed for good');
	}
}
