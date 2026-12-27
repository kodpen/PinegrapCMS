<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the words an assistant gives a request up with
 * (includes/workspace/fail_words.php): whoever asked reads them whole, and
 * only ws_ai_requests.error keeps a copy cut at a word's end.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

$workspace_give_up_words = PG_FUNCTIONS_DIR . '/includes/workspace/fail_words.php';

if (is_file($workspace_give_up_words)) {
	require_once($workspace_give_up_words);
}

/**
 * An explanation of several sentences, longer than the column.
 *
 * @return string
 */
function workspace_give_up_reason()
{
	return trim(str_repeat('Üst menü bu sayfada değil, sitenin ortak üst bölümünde duruyor. ', 6)) . "\n\nBunun için “Site” seçeneğini kullanın; değişiklik oradan yapılır.";
}

/**
 * The body of a function of the Workspace.
 *
 * @param string $file
 * @param string $name
 * @return string
 */
function workspace_give_up_source($file, $name)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/' . $file);

	return preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $match) ? $match[0] : '';
}

function test_workspace_give_up_cut_at_a_words_end()
{
	pg_assert_same('It broke.', ws_fail_short(" It \n broke. "), 'a short one is kept as it is, on one line');
	pg_assert_same(str_repeat('ş', 250), ws_fail_short(str_repeat('ş', 250)), 'just as long as the column');

	$short = ws_fail_short(workspace_give_up_reason());
	pg_assert_true(mb_strlen($short) <= 250, 'the column takes it');
	pg_assert_true(mb_check_encoding($short, 'UTF-8'), 'no half letter');
	pg_assert_same('…', mb_substr($short, -1));
	$words = explode(' ', mb_substr($short, 0, -1));
	pg_assert_true(in_array(end($words), preg_split('/[\s.,]+/u', workspace_give_up_reason()), true), 'the last word is whole');

	pg_assert_same('one two…', ws_fail_cut('one two three', 9));
	pg_assert_same('one two…', ws_fail_cut('one two three', 8), 'a word that ends where the room does stays');
	pg_assert_same('one two…', ws_fail_cut('one two, three', 10), 'no comma before the mark');
	pg_assert_same(str_repeat('ş', 249) . '…', ws_fail_short(str_repeat('ş', 400)), 'one long word is cut where the room ends');
	pg_assert_same($short, ws_fail_short($short), 'cut once');
}

function test_workspace_give_up_whole_as_long_as_an_answer()
{
	pg_assert_same(workspace_give_up_reason(), ws_fail_whole(workspace_give_up_reason()), 'nothing is taken off');
	pg_assert_same("One.\n\nTwo.", ws_fail_whole("One. \r\n\r\n\r\n\r\n Two.  "), 'its lines stay');

	$long = ws_fail_whole(str_repeat('kelime ', 900));
	pg_assert_true(mb_strlen($long) <= 3900, 'an answer\'s length');
	pg_assert_same('kelime…', mb_substr($long, -7));
}

// note_reply is read as the reason only where error is its short copy.
function test_workspace_give_up_read_whole()
{
	$whole = workspace_give_up_reason();
	$short = ws_fail_short($whole);

	pg_assert_same($whole, ws_fail_said(array('status' => 'failed', 'error' => $short, 'note_reply' => $whole)));
	pg_assert_same($whole, ws_fail_said(array('status' => 'cancelled', 'error' => $short, 'note_reply' => $whole)));
	pg_assert_same('The note is full.', ws_fail_said(array('status' => 'failed', 'error' => 'The note is full.', 'note_reply' => 'The answer')), 'an answer with no room in its note is no reason');
	pg_assert_same('Cut in the midd', ws_fail_said(array('status' => 'failed', 'error' => 'Cut in the midd', 'note_reply' => '')), 'one cut before stays');
	pg_assert_same('', ws_fail_said(array('status' => 'answered', 'error' => '', 'note_reply' => 'The answer')));
	pg_assert_same('Why', ws_fail_said(array('status' => 'failed', 'error' => 'Why')), 'a row read without the column');
}

// What the person reads is written as an answer is.
function test_workspace_give_up_words_as_an_answer()
{
	$said = ws_fail_reason_said(array('requested_by' => 0, 'channel_id' => 0), 'I could not write it. functions.answer({"text": "x"}) Choose "Site" instead.');

	pg_assert_false(strpos($said, 'functions.') !== false, 'no call of a tool');
	pg_assert_contains('I could not write it.', $said);
}

/**
 * Pinegrap AI's request that failed, on an SQLite database.
 *
 * @param string $scenario echoes one JSON value; $whole and $short are there
 * @return array|null null without SQLite
 */
function workspace_give_up_run($scenario)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$sources = '';

	foreach (array(
		array('workspace/ai.php', 'ws_ai_finish_fail'),
		array('workspace/mcp_agent.php', 'ws_mcp_agent_fail'),
		array('workspace/assistant_task_note.php', 'ws_ai_note_failed'),
		array('workspace/assistant_task_note.php', 'ws_ai_note_talk_post'),
		array('workspace/assistant_task_note.php', 'ws_ai_note_said_fit'),
		array('workspace/delegation.php', 'ws_task_delegation_earlier'),
	) as $function) {
		$sources .= workspace_give_up_source($function[0], $function[1]) . "\n";
	}

	$world = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('WS_MESSAGE_MAX', 4000);
define('WS_DELEGATION_EARLIER', 3);
define('WS_DELEGATION_EARLIER_FAIL', 1200);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$affected = 0;
$told = array();
class db { public static $con = null; }
function affected() { return $GLOBALS['affected']; }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), array_pad((array) $text['vars'], 2, ''), $text['string']) : $text; }
function db($sql) { $result = $GLOBALS['pdo']->query($sql); $GLOBALS['affected'] = $result->rowCount(); return $result; }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db($sql)->fetch(PDO::FETCH_NUM); return $row ? $row[0] : null; }
function pg_schema_has($table, $column = '') { return empty($GLOBALS['old_schema']); }
function ws_channel($id) { return array('id' => (int) $id, 'kind' => 'private'); }
function ws_message($id) { return null; }
function ws_ai_test_site() { return false; }
function ws_ai_app() { return array('id' => 5); }
function ws_ai_owner() { return array('id' => 1); }
function ws_ai_viewer($id) { return array('id' => (int) $id); }
function ws_digest_ai_is_request($row) { return false; }
function ws_request_place($row) { return array('ok' => true); }
function ws_ai_loop_channel_allowed($channel) { return true; }
function ws_assistant_writer($owner, $asker, $channel) { return array('id' => 1); }
function ws_channel_is_assistant_talk($channel) { return false; }
function ws_talk_answer_send($writer, $channel, $row, $text, $options) { $GLOBALS['told']['message'] = $text; return array('ok' => true, 'message_id' => 71); }
function ws_ai_talk_line_send($row, $asker, $text, $options) { $GLOBALS['told']['note line'] = $text; return (mb_strlen($text) > WS_MESSAGE_MAX) ? 0 : 72; }
function ws_ai_note_made_of($row) { return 2; }
function ws_ai_note_line_words($row, $page, $made) { return $made . ' proposals wait'; }
function ws_note_for($asker, $id, $level) { return array('id' => (int) $id); }
function ws_note_locked_by_owner($note) { return false; }
function ws_note_title($asker, $note) { return str_repeat('t', 150); }
function ws_ai_request_proposes($row, $asker) { return true; }
function ws_plain_text($asker, $text) { return $text; }
function ws_talk_screens_base() { return '/pinegrap/'; }
function ws_talk_work_file($id) { return array(); }
function ws_talk_work_file_change($id, $change) {}
function ws_changes_store($row, $line, $rows) {}
function ws_assist_request_failed($row, $reason) { $GLOBALS['told']['job'] = $reason; }
function ws_ai_react($id, $emoji, $on) {}
function ws_task_run_key($row) { return $row['agent']; }
function ws_delegation_ready() { return true; }
function ws_agents_ready() { return true; }
$pdo->exec("CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, channel_id INT DEFAULT 0, message_id INT DEFAULT 0, note_id INT DEFAULT 0, task_id INT DEFAULT 0, page_id INT DEFAULT 0,
	requested_by INT DEFAULT 1, status TEXT DEFAULT 'running', agent TEXT DEFAULT 'ai', note_text TEXT DEFAULT '', note_reply TEXT DEFAULT '', error TEXT DEFAULT '', ai_state TEXT, reply_message_id INT DEFAULT 0,
	answered_at INT DEFAULT 0, claimed_at INT DEFAULT 0, assist_job_id INT DEFAULT 0, created_at INT DEFAULT 0, mcp_task TEXT DEFAULT '', mcp_task_poll INT DEFAULT 0, mcp_task_note TEXT DEFAULT '', mcp_server_id INT DEFAULT 0)");
function row($id) { return db_item("SELECT * FROM ws_ai_requests WHERE id = " . (int) $id); }
function asked($values) { db("INSERT INTO ws_ai_requests (" . implode(', ', array_keys($values)) . ") VALUES ('" . implode("', '", array_map('e', $values)) . "')"); return row($GLOBALS['pdo']->lastInsertId()); }
PHP;

	$run = pg_test_php_run($world . "\neval(" . var_export(str_replace(array('mysqli_affected_rows(db::$con)', "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php');"), array('affected()', ''), $sources), true) . ");\n"
		. "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/fail_words.php');\n"
		. '$whole = ' . var_export(workspace_give_up_reason(), true) . ";\n" . '$short = ws_fail_short($whole);' . "\n" . $scenario);

	pg_assert_same('', (is_array($run) && isset($run['error'])) ? $run['error'] : '', 'the scenario ran');

	return $run;
}

function test_workspace_give_up_reaches_every_place_whole()
{
	$run = workspace_give_up_run(<<<'PHP'
$out = array('whole' => $whole, 'short' => $short);
$row = asked(array('channel_id' => 10, 'message_id' => 60, 'assist_job_id' => 0));
ws_ai_finish_fail($row, $whole);
$out['message'] = $told['message'];
$out['row'] = array(row($row['id'])['error'], row($row['id'])['note_reply'], ws_fail_said(row($row['id'])));
$row = asked(array('channel_id' => 10, 'message_id' => 61));
ws_ai_finish_fail($row, 'It broke.');
$out['small'] = array(row($row['id'])['error'], row($row['id'])['note_reply']);
$row = asked(array('assist_job_id' => 4));
ws_ai_finish_fail($row, $whole);
$out['job'] = array($told['job'], ws_fail_job_said(array('id' => 4, 'error' => $short)), ws_fail_job_said(array('id' => 4, 'error' => 'Another…')), ws_fail_job_said(array('id' => 4, 'error' => 'It broke.')));
$row = asked(array('note_id' => 20, 'note_text' => str_repeat('n ', 300)));
ws_ai_finish_fail($row, $whole);
$out['note'] = array(strpos($told['note line'], $whole) !== false, ws_fail_said(row($row['id'])), (int) row($row['id'])['reply_message_id']);
$row = asked(array('note_id' => 20, 'note_text' => str_repeat('n ', 300)));
ws_ai_finish_fail($row, str_repeat('word ', 2000));
$out['long note'] = array(mb_strlen($told['note line']) <= 4000, (int) row($row['id'])['reply_message_id']);
$row = asked(array('channel_id' => 10, 'message_id' => 62));
ws_ai_finish_fail($row, str_repeat('word ', 2000));
$out['long message'] = mb_strlen($told['message']) <= 4000;
$old_schema = true;
$row = asked(array('channel_id' => 10, 'message_id' => 63));
ws_ai_finish_fail($row, $whole);
$out['old schema'] = array(row($row['id'])['error'], row($row['id'])['note_reply']);
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	$whole = workspace_give_up_reason();
	$short = ws_fail_short($whole);
	pg_assert_same('<@user:1> ' . $whole, $run['message'], 'the message says all of it');
	pg_assert_same(array($short, $whole, $whole), $run['row'], 'the column its short copy, the whole beside it');
	pg_assert_same(array('It broke.', ''), $run['small'], 'a short reason is kept once');
	pg_assert_same(array($whole, $whole, 'Another…', 'It broke.'), $run['job'], 'a flow\'s job reads it from its request');
	pg_assert_same(array(true, $whole . ' 2 proposals wait.', 72), $run['note'], 'the line of a note, and its state');
	pg_assert_same(array(true, 72), $run['long note'], 'the line is a message too: its own words count');
	pg_assert_true($run['long message'], 'a message takes the longest one');
	pg_assert_same(array($short, ''), $run['old schema'], 'before the column');
}

// Every road a fail comes by, and every place that shows the reason.
function test_workspace_give_up_every_road()
{
	foreach (array(
		array('workspace/ai.php', 'ws_ai_step', 'ws_fail_reason_said('),
		array('workspace/ai.php', 'ws_ai_finish_fail', 'ws_fail_columns('),
		array('workspace/api_agent_requests.php', 'ws_api_agent_request_fail', 'ws_fail_columns('),
		array('workspace/api_claude.php', 'ws_api_claude_fail', 'ws_fail_columns('),
		array('workspace/mcp_agent.php', 'ws_mcp_agent_fail', 'ws_fail_columns('),
		array('workspace/assistant_task_note.php', 'ws_ai_note_failed', 'ws_fail_columns('),
		array('workspace/assist_jobs.php', 'ws_assist_request_failed', 'ws_fail_short('),
		array('workspace/assist_jobs.php', 'ws_assist_step_settle', 'ws_fail_job_said('),
		array('workspace/mcp_agent.php', 'ws_mcp_agent_request_state', 'ws_fail_said('),
		array('workspace/notes.php', 'ws_note_claude_state', 'ws_fail_said('),
		array('workspace/delegation.php', 'ws_task_delegation_earlier', 'ws_fail_said('),
		array('workspace/delegation.php', 'ws_task_delegation_detail', 'ws_fail_said('),
		array('workspace/flow_agent_box.php', 'ws_step_agent_settlement', 'ws_fail_said('),
		array('workspace/api_claude.php', 'ws_api_claude_request_present', 'ws_fail_said('),
		array('workspace/api_assist_jobs.php', 'ws_assist_api_job_present', 'ws_fail_job_said('),
		array('designer_ai.php', 'pg_design_ai_request_present', 'ws_fail_said('),
		array('dashboard/v2/cards/ai.php', 'pg_dashboard_v2_ai_digest_request', 'ws_fail_said('),
	) as $road) {
		$source = workspace_give_up_source($road[0], $road[1]);
		pg_assert_contains($road[2], $source, $road[1]);
		pg_assert_contains('/includes/workspace/fail_words.php', $source, $road[1] . ' loads it where it calls it');
		pg_assert_false(preg_match('/reason[^\n]{0,40}, 0, 25[05]\)/', $source) === 1, $road[1] . ' cuts no reason itself');
	}

	foreach (array('api_agent_requests.php', 'api_claude.php') as $file) {
		pg_assert_contains("'name' => 'reason', 'in' => 'body', 'type' => 'string', 'max_length' => 3900", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), $file . ' takes a reason as long as an answer');
	}

	pg_assert_false(strpos(pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php'), 'fail_words.php') !== false, 'not in the list every request loads');
	// Drawn as an answer is: escaped, its links made.
	pg_assert_contains('words(req.error)', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js'));
}
