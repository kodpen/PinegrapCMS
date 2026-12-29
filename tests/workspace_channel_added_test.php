<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reply a person writes in a channel under their own question
 * while an assistant works on it (includes/workspace/assistant_channel_added.php):
 * the asker's alone goes into the work, each once and in order; a late one is
 * asked next; an application reads them on its route; the short answer others
 * read says no contact value.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_channel_cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude_added.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Runs a scenario over an SQLite channel 12 of persons 1 and 2: person 1
 * asked with line 62 and request 1 of $agent works on it. say() is a
 * message sent there, call() the application's route.
 *
 * @param string $scenario echoes one JSON value
 * @param string $agent    ai | claude | agent:5 | model:6
 * @return array|null null without SQLite
 */
function workspace_channel_added_run($scenario, $agent = 'ai')
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$sources = '';

	foreach (array('ws_talk_work_file', 'ws_talk_work_file_change', 'ws_message_asked_none', 'ws_message_ask_assistants', 'ws_message_ask_added', 'ws_message_ask_skip', 'ws_message_by_person',
		'ws_message_everyone', 'ws_ai_made_window', 'ws_agent_request_value', 'ws_thread_agents_named', 'ws_talk_open_requests', 'ws_talk_model_id', 'ws_claude_added_settle',
		'ws_api_agent_added', 'ws_api_added_answer', 'ws_api_claude_added_take', 'ws_api_claude_added_told', 'ws_talk_cut', 'pg_ai_data_block', 'pg_ai_data_unframed', 'pg_ai_prompt_rules', 'pg_ignore_user_abort') as $name) {
		$sources .= pg_test_function_source($name) . "\n";
	}

	// Whether the question's place still answers has its own tests.
	$sources = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php');", '', $sources);

	$result = pg_test_php_run('$agent = ' . var_export($agent, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_API_PANEL', true);
define('WS_MESSAGE_UNATTENDED', 'unattended');
define('WS_TALK_TOLD_WHOLE', 4000);
require_once($pg_dir . '/../tests/helpers/sqlite.php');
$pdo = pg_test_sqlite();
$dir = sys_get_temp_dir() . '/pg_channel_added_' . getmypid();
register_shutdown_function(function () use ($dir) { array_map('unlink', (array) glob($dir . '/*')); @rmdir($dir); });
$queries = 0; $log = array(); $reads = true; $may = true; $dry = false; $approval = false; $scopes = array('workspace:read'); $reach = array(5, 6); $touched = array(); $calls = array(); $short = 'It goes in.'; $during = '';
class db { public static $con = null; }
class Answer extends Exception { public $data; }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db($sql) { return $GLOBALS['pdo']->query($sql); }
function db_items($sql) { $GLOBALS['queries']++; return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : null; }
function say_answer($data) { $answer = new Answer(); $answer->data = $data; throw $answer; }
function api_fail($status, $code, $message) { say_answer(array('code' => $code)); }
function api_ok($data) { say_answer($data); }
function api_dry_run_stop($what, $type, $data) { if ($GLOBALS['dry']) { say_answer(array('dry' => $data)); } }
function ws_api_log($text) { $GLOBALS['log'][] = $text; }
function ws_api_agent_caller() { return array('id' => 5, 'handle' => 'helper', 'app_id' => 50, 'kind' => 'app'); }
function ws_api_agent_request_or_404($agent, $id) { return db_item("SELECT * FROM ws_ai_requests WHERE agent = 'agent:5' AND id = " . (int) $id) ?: say_answer(array('code' => 'not_found')); }
function ws_api_agent_request_kept_stop($row) {}
function ws_api_agent_request_deleted_stop($agent, $row) {}
function ws_api_agent_request_reach_stop($agent, $row) { if (!in_array(5, $GLOBALS['reach'], true)) { say_answer(array('code' => 'not_here')); } }
function ws_api_request_place_stop($row) {}
function ws_ai_files_to_read($message, $group) { return array(); }
function ws_ai_cards_load() {}
function ws_ai_seen_add($state, $text) { return $state; }
function ws_ai_tw_seen($text) { return array(); }
function ws_viewer_scoped($viewer, $scopes) { return ($scopes === null) ? $viewer : array('scopes' => $scopes) + $viewer; }
function ws_change_reader_scopes() { return $GLOBALS['scopes']; }
function ws_talk_work_path($id) { return $GLOBALS['dir'] . '/request-' . $id . '.json'; }
function ws_channel($id) { return array('id' => (int) $id, 'kind' => 'channel', 'name' => 'General'); }
function ws_channel_is_assistant_talk($channel) { return false; }
function ws_channel_is_thread($channel) { return false; }
function ws_channel_floor($id) { return 0; }
function ws_can_read_channel($viewer, $channel) { return $GLOBALS['reads']; }
function ws_user_may_use_assistants($user) { return $GLOBALS['may']; }
function ws_ai_channel_allowed($channel) { return true; }
function ws_claude_channel_allowed($channel) { return true; }
function ws_agent_reach_rows($channel) { return array_map(function ($id) { return array('id' => $id, 'kind' => ($id === 6) ? 'model' : 'app', 'handle' => ($id === 6) ? 'mod' : 'helper'); }, $GLOBALS['reach']); }
function ws_agent_wake_matches($row, $body) { return strpos($body, '@' . $row['handle']) !== false; }
function ws_message($id) { return db_item("SELECT * FROM ws_messages WHERE id = " . (int) $id); }
function ws_message_touch($id) { $GLOBALS['touched'][] = $id; }
function ws_tokens_normalise($text) { return $text; }
function ws_mentions_typed_channel($text, $channel) { return $text; }
function ws_claude_asked($body) { return strpos($body, '@claude') !== false; }
function ws_ai_asked($body) { return strpos($body, '@ai') !== false; }
function ws_mcp_ask_server($body, $id = 0) { return (strpos($body, '@tool') !== false) ? array('id' => 1) : null; }
function ws_approval_agent_request_of($row) { return $GLOBALS['approval'] ? array('id' => 1) : null; }
function ws_ai_viewer($id) { return array('id' => (int) $id, 'member' => true); }
function ws_channel_is_guest($channel) { return false; }
function ws_guests_ready() { return false; }
function ws_talk_ai_spent() { return false; }
function ws_ai_ready() { return true; }
function ws_model_agent_id_of($agent) { return (int) substr((string) strstr((string) $agent, 'model:'), 6); }
function ws_assistants_off_line($named) { return ''; }
function ws_message_tags_added($old, $new) { return implode(' ', array_diff(explode(' ', $new), explode(' ', $old))); }
function ws_viewer_answers_others($viewer) { return isset($viewer['answers_in']); }
function ws_talk_assistant_on($assistant) { return true; }
function ws_talk_lines($asker, $channel, $where, $order, $limit)
{
	$GLOBALS['reader'] = $asker;
	return array_map(function ($row) { return array('text' => str_replace('<@user:4>', 'Tag (tag@example.com)', $row['text'])) + $row + array('asked_on' => ''); }, db_items("SELECT id, body AS text, created_at, '' AS place FROM ws_messages WHERE deleted_at = 0 AND channel_id = " . (int) $channel['id'] . $where . " ORDER BY id " . $order . " LIMIT " . (int) $limit));
}
function ws_talk_leave_ended_by_line($row) { return 1; }
function ws_file_group_rows($message) { return array(); }
function ws_file_group_files($message, $group) { return array(); }
function ask($message_id, $agent) { $GLOBALS['pdo']->exec("INSERT INTO ws_ai_requests (channel_id, message_id, status, agent) VALUES (12, $message_id, 'queued', '$agent')"); return true; }
function ws_ai_after_send($viewer, $channel, $id, $body, $followed = false) { return ($followed || ws_ai_asked($body)) ? ask($id, 'ai') : false; }
function ws_claude_after_send($viewer, $channel, $id, $body, $followed = false) { return ($followed || ws_claude_asked($body)) ? ask($id, 'claude') : false; }
function ws_agent_after_send($viewer, $channel, $id, $body, $followed = '', $only = false, $extra = array())
{
	$made = array_values(array_diff(($followed !== '') ? array($followed) : ws_thread_agents_named(ws_agent_reach_rows($channel), $body), $extra['skip'] ?? array()));
	foreach ($made as $value) { ask($id, $value); }
	return $made;
}
function ws_ai_config() { return array('hold_until' => 0); }
function ws_ai_model() { return 'small'; }
function ws_ai_usage_request($set = false) { return 0; }
function ws_ai_http($method, $path, $payload, $timeout) { $GLOBALS['calls'][] = $payload; if ($GLOBALS['during'] !== '') { db($GLOBALS['during']); } return array('http' => 200, 'json' => array('choices' => array(array('message' => array('content' => $GLOBALS['short']))))); }
function ws_model_run_as($agent, $work) { return $work(); }
function ws_ai_text_answer($text) { return $text; }
function ws_ai_clean($text) { return $text; }
function ws_ai_mentions_tools($text) { return false; }
function ws_ai_claims_done($text, $state) { return false; }
function ws_ai_request_language($text, $message = false) { return 'English'; }
function ws_talk_person_words($text, $tag = '') { return $text; }
function ws_talk_assistant_name($assistant) { return 'Pinegrap AI'; }
$pdo->exec("CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INT DEFAULT 12, parent_id INT DEFAULT 0, sender_kind TEXT DEFAULT 'user', sender_id INT DEFAULT 1, via_client_id INT DEFAULT 0, body TEXT, file_name TEXT DEFAULT '', asked_place TEXT DEFAULT '', created_at INT DEFAULT 0, edited_at INT DEFAULT 0, deleted_at INT DEFAULT 0);
INSERT INTO ws_messages (id, body) VALUES (62, 'The question');
CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, channel_id INT, message_id INT, requested_by INT DEFAULT 1, status TEXT, agent TEXT, claimed_at INT DEFAULT 0, held_until INT DEFAULT 0, page_id INT DEFAULT 0, note_id INT DEFAULT 0, task_id INT DEFAULT 0, assist_job_id INT DEFAULT 0, mcp_server_id INT DEFAULT 0);
INSERT INTO ws_ai_requests (channel_id, message_id, status, agent, claimed_at) VALUES (12, 62, 'running', '$agent', 100);");
$viewer = array('id' => 1, 'member' => true);
/** Sends a message in the channel and asks with it as the screen does. */
function say($body, $parent = 62, $with = array())
{
	$row = $with + array('body' => $body, 'parent_id' => $parent);
	$GLOBALS['pdo']->exec("INSERT INTO ws_messages (" . implode(', ', array_keys($row)) . ") VALUES ('" . implode("', '", array_map('e', $row)) . "')");
	$id = (int) $GLOBALS['pdo']->lastInsertId();
	ws_message_ask_assistants(array('id' => (int) ($row['sender_id'] ?? 1), 'member' => true), ws_channel(12), $id, $body);
	return $id;
}
function status($to, $id = 1) { $GLOBALS['pdo']->exec("UPDATE ws_ai_requests SET status = '$to' WHERE id = $id"); }
function asked() { return array_map(function ($row) { return $row['message_id'] . ' ' . $row['agent']; }, array_slice(db_items("SELECT message_id, agent FROM ws_ai_requests ORDER BY id"), 1)); }
/** A work ends with a line it had not read, and the next request is claimed. */
function ended($id = 1, $claim = true) { status('answered', $id); ws_talk_added_settle($id); if ($claim) { $GLOBALS['pdo']->exec("UPDATE ws_ai_requests SET status = 'running', claimed_at = 200 WHERE status = 'queued'"); } }
function held($id = 1) { return array_keys(ws_talk_added_of(ws_talk_work_file($id))); }
function drawn($viewer = 1) { return ws_channel_added_map(array('id' => $viewer), db_items("SELECT * FROM ws_messages ORDER BY id")); }
function marks($viewer = 1) { return array_map(function ($one) { return $one['mark']; }, drawn($viewer)); }
/** One step of a work: the messages it adds, its state kept between two. */
function take($id = 1) { static $states = array(); $state = array('messages' => array()) + ($states[$id] ?? array()); ws_talk_added_take(db_item("SELECT * FROM ws_ai_requests WHERE id = $id"), $state); $states[$id] = $state; return array('messages' => $state['messages']); }
function call($params = array(), $id = 1) { try { ws_api_agent_added(array('id' => $id) + $params); } catch (Answer $answer) { return $answer->data; } return null; }
PHP
		. "\n" . $sources . "require_once(\$pg_dir . '/includes/workspace/assistant_channel_added.php');\n"
		. $scenario);

	if (is_array($result) && isset($result['error']) && is_string($result['error'])) {
		pg_assert_same('', $result['error'], 'the scenario ran');
	}

	return $result;
}

// Two replies under the question, one under the other: no request of their
// own, each told once, in order, with the mark every reader sees.
function test_workspace_channel_added_the_askers_replies_join_once_and_in_order()
{
	foreach (array('ai', 'model:6') as $agent) {
		$run = workspace_channel_added_run(<<<'PHP'
$a = say('Blue please'); $b = say('And bigger', $a); $before = marks(2);
$first = take(); $between = marks(2); $c = say('Third'); $second = take(); $third = take();
echo json_encode(array('ids' => array($a, $b, $c), 'asked' => asked(), 'before' => $before, 'first' => $first, 'after' => $between, 'second' => $second, 'third' => $third, 'touched' => array_values(array_unique($touched))));
PHP
			, $agent);

		if ($run === null) {
			return;
		}

		pg_assert_same(array(63, 64, 65), $run['ids']);
		pg_assert_same(array(), $run['asked'], 'no request of their own');
		pg_assert_same(array('63' => 'waiting', '64' => 'waiting'), $run['before'], 'another member sees the mark');
		pg_assert_same(array('63' => 'taken', '64' => 'taken'), $run['after']);
		$told = json_encode($run['first']['messages']);
		pg_assert_true((strpos($told, 'Blue please') !== false) && (strpos($told, 'Blue please') < strpos($told, 'And bigger')), 'oldest first');
		pg_assert_contains('Third', json_encode($run['second']['messages']));
		pg_assert_false(strpos(json_encode($run['second']['messages']), 'Blue please'), 'each once');
		pg_assert_same(array(), $run['third']['messages']);
		pg_assert_same(array(63, 64, 65), $run['touched'], 'the open screens draw them again');
	}
}

// Another member's, a guest's, an application's and one written through a
// connection stay what they are; so do the asker's own line outside the
// question and one that tags another assistant, a tool's alias or everybody.
function test_workspace_channel_added_nobody_and_nothing_else_joins()
{
	$run = workspace_channel_added_run(<<<'PHP'
$pdo->exec("INSERT INTO ws_messages (id, sender_id, body) VALUES (80, 2, 'Of another')");
say('A member', 62, array('sender_id' => 2)); say('A guest', 62, array('sender_kind' => 'guest')); say('A bot', 62, array('sender_kind' => 'app')); say('A connection', 62, array('via_client_id' => 3));
say('No reply', 0); say('Under another line', 80); say('@everyone look'); say('@tool look');
$asked = asked(); say('@claude look'); say('@helper look'); say('@ai and @helper look');
$tagged = asked(); $own = say('@ai also this');
echo json_encode(array('asked' => $asked, 'tagged' => $tagged, 'then' => array_diff(asked(), $tagged), 'held' => held(), 'own' => $own, 'marks' => marks()));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(), $run['asked']);
	pg_assert_same(array('89 claude', '90 agent:5', '91 ai', '91 agent:5'), $run['tagged'], 'a tagged assistant is asked as before');
	pg_assert_same(array(), $run['then'], 'the working assistant named alone takes the line');
	pg_assert_same(array($run['own']), $run['held']);
	pg_assert_same(array((string) $run['own'] => 'waiting'), $run['marks']);
}

// Only a request an assistant holds takes a line, and not while the asker
// may not be answered there; one under a reply that did not join neither.
function test_workspace_channel_added_only_a_claimed_request_takes_one()
{
	$run = workspace_channel_added_run(<<<'PHP'
$pdo->exec("UPDATE ws_ai_requests SET status = 'queued', claimed_at = 0"); say('Early'); status('sent'); say('Still early');
$pdo->exec("UPDATE ws_ai_requests SET status = 'running', claimed_at = 9"); say('Under an early one', 63);
$may = false; say('Off'); $may = true; $reads = false; say('Out'); $reads = true;
$pdo->exec("UPDATE ws_ai_requests SET task_id = 4"); say('A task'); $pdo->exec("UPDATE ws_ai_requests SET task_id = 0");
foreach (array('answered', 'failed', 'cancelled') as $status) { status($status); say($status); }
echo json_encode(array('held' => held(), 'asked' => asked(), 'marks' => marks()));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array('held' => array(), 'asked' => array(), 'marks' => array()), $run);
	}
}

// Two assistants asked by one line: a reply that names nobody goes to both,
// and its mark says taken when both have it; one that names one, to that one.
function test_workspace_channel_added_with_two_assistants()
{
	$run = workspace_channel_added_run(<<<'PHP'
$pdo->exec("INSERT INTO ws_ai_requests (channel_id, message_id, status, agent, claimed_at) VALUES (12, 62, 'running', 'agent:5', 100)");
say('For both'); say('@ai yours'); $out = array('ai' => held(1), 'app' => held(2));
take(); $out['half'] = marks(); call(array(), 2); $out['both'] = marks();
echo json_encode($out);
PHP
	);

	if ($run !== null) {
		pg_assert_same(array('ai' => array(63, 64), 'app' => array(63), 'half' => array('63' => 'waiting', '64' => 'taken'), 'both' => array('63' => 'taken', '64' => 'taken')), $run);
	}
}

// Too late for the last step: asked next of the same assistant, once, and
// drawn no more as waiting; a work that was stopped asks nobody.
function test_workspace_channel_added_a_late_line_is_an_ordinary_question()
{
	foreach (array('ai', 'claude', 'agent:5', 'model:6') as $agent) {
		$run = workspace_channel_added_run(<<<'PHP'
say('Late'); status('cancelled'); $out = array('stopped' => ws_talk_added_settle(1));
status('answered'); ws_claude_added_settle(array('id' => 1, 'channel_id' => 12)); ws_talk_added_settle(1);
echo json_encode($out + array('asked' => asked(), 'marks' => marks()));
PHP
			, $agent);

		if ($run !== null) {
			pg_assert_same(array('stopped' => 0, 'asked' => array('63 ' . $agent), 'marks' => array()), $run, $agent);
		}
	}
}

// The late line stands beside the next one, under the same question: its work
// takes them, one after another and under one another, and what a second and
// a third late one leave goes on the same way.
function test_workspace_channel_added_a_late_lines_work_takes_the_next_ones()
{
	foreach (array('ai', 'claude', 'agent:5', 'model:6') as $agent) {
		$run = workspace_channel_added_run(<<<'PHP'
say('Late one'); ended(); $b = say('Total too'); $c = say('What day is it', $b); $under = say('Under the late one', 63);
$out = array('held' => held(2), 'marks' => marks(2)); take(2); $out['after'] = marks(2);
say('Late two'); ended(2); say('Joins the third'); $out['third'] = held(3); ended(3); say('Joins the fourth'); say('Under a taken one', $b); $out['fourth'] = held(4);
status('answered', 4); ws_talk_added_settle(4); $pdo->exec("UPDATE ws_ai_requests SET status = 'answered'"); $asked = asked(); say('Nothing runs'); $out['quiet'] = array_diff(asked(), $asked);
echo json_encode($out + array('asked' => $asked));
PHP
			, $agent);

		if ($run === null) {
			return;
		}

		pg_assert_same(array(64, 65, 66), $run['held'], $agent);
		pg_assert_same(array('64' => 'waiting', '65' => 'waiting', '66' => 'waiting'), $run['marks'], 'every reader sees the marks');
		pg_assert_same(array('64' => 'taken', '65' => 'taken', '66' => 'taken'), $run['after']);
		pg_assert_same(array(68), $run['third']);
		pg_assert_same(array(69, 70), $run['fourth']);
		pg_assert_same(array('63 ' . $agent, '67 ' . $agent, '68 ' . $agent, '69 ' . $agent, '70 ' . $agent), $run['asked']);
		pg_assert_same(array(), $run['quiet'], 'a plain reply with nothing running asks nobody');
	}
}

// Every rule of the question's own work holds for the late line's.
function test_workspace_channel_added_a_late_lines_work_takes_no_others()
{
	$run = workspace_channel_added_run(<<<'PHP'
say('Late one'); ended(); $n = count(asked());
say('A member', 62, array('sender_id' => 2)); say('A connection', 62, array('via_client_id' => 3)); say('No reply', 0); say('@helper look');
$pdo->exec("INSERT INTO ws_messages (id, body) VALUES (80, 'Another question')"); say('Under another', 80);
$reads = false; say('Out'); $reads = true; $may = false; say('Off'); $may = true;
$pdo->exec("UPDATE ws_ai_requests SET agent = 'mcp' WHERE id = 2"); say('A tool'); $pdo->exec("UPDATE ws_ai_requests SET agent = 'ai' WHERE id = 2");
$approval = true; say('An approval'); $approval = false;
$pdo->exec("UPDATE ws_ai_requests SET task_id = 4 WHERE id = 2"); say('A task'); $pdo->exec("UPDATE ws_ai_requests SET task_id = 0, requested_by = 2 WHERE id = 2"); say('Asked by another');
echo json_encode(array('held' => held(2), 'asked' => array_slice(asked(), $n), 'marks' => marks()));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array('held' => array(), 'asked' => array('67 agent:5'), 'marks' => array()), $run);
	}
}

// Written while the late question is queued: its brief reads the channel's
// latest messages, so the reply waits for nothing and is told there.
function test_workspace_channel_added_a_reply_before_the_late_question_is_claimed()
{
	$run = workspace_channel_added_run(pg_test_function_source('ws_ai_channel_context') . <<<'PHP'

function ws_messages_page($channel, $before, $limit) { return array_reverse(db_items("SELECT *, 0 AS task_id, 0 AS file_id FROM ws_messages WHERE channel_id = $channel ORDER BY id DESC LIMIT $limit")); }
function ws_rows_as_read($viewer, $rows) { return $rows; }
function ws_tokens($text) { return array(); }
function ws_refs_resolve($viewer, $tokens) { return array(); }
function ws_ai_text($viewer, $text, $refs, $cut) { return mb_substr($text, 0, $cut); }
function ws_ai_author($row, $mail = array()) { return 'Person ' . $row['sender_id']; }
function ws_tasks_list($viewer, $args) { return array(); }
if (!function_exists('ws_people')) { function ws_people($ids) { return array(); } }
if (!function_exists('ws_can_read_channel')) { function ws_can_read_channel($viewer, $channel) { return false; } }
if (!function_exists('ws_channel_is_thread')) { function ws_channel_is_thread($channel) { return false; } }
$pdo->exec("CREATE TABLE ws_channel_members (channel_id INT, user_id INT)"); $pdo->exec("ALTER TABLE ws_messages ADD COLUMN kind TEXT DEFAULT ''"); $pdo->exec("ALTER TABLE ws_messages ADD COLUMN marked_at INT DEFAULT 0");
say('Late one'); ended(1, false); $id = say('Total too');
echo json_encode(array('id' => $id, 'held' => held(2), 'asked' => asked(), 'told' => ws_ai_channel_context($viewer, array('id' => 12, 'name' => 'General', 'kind' => 'channel', 'summary' => ''), 30, 400, 3500)));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(), array('63 ai')), array($run['held'], $run['asked']));
	pg_assert_true((bool) preg_match('/\[' . $run['id'] . ' [^\n]*\(answers 62\)[^\n]*Total too/', $run['told']), $run['told']);
	pg_assert_contains("ws_ai_channel_context(\$asker, \$channel, (\$tries > 0) ? 15 : 30", pg_test_function_source('ws_ai_briefing'));
}

// Two assistants asked by one question, one of them on its late line: a
// reply goes once to each, and a late line's work takes only its own's.
function test_workspace_channel_added_a_late_line_with_two_assistants()
{
	$run = workspace_channel_added_run(<<<'PHP'
$pdo->exec("INSERT INTO ws_ai_requests (channel_id, message_id, status, agent, claimed_at) VALUES (12, 62, 'running', 'agent:5', 100)");
say('For both'); call(array(), 2); ended(); $out = array('asked' => asked());
$b = say('Next'); say('@ai yours'); say('@helper yours'); say('Under the late one', 63); say('Under the next', $b);
echo json_encode($out + array('first' => held(1), 'app' => held(2), 'late' => held(3), 'then' => asked(), 'marks' => marks()));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('62 agent:5', '63 ai'), $run['asked']);
	pg_assert_same($run['asked'], $run['then'], 'nobody is asked twice');
	pg_assert_same(array(array(63), array(63, 64, 66, 67, 68), array(64, 65, 67, 68)), array($run['first'], $run['app'], $run['late']));
	pg_assert_same(array(63, 64, 66, 67, 68, 65), array_keys($run['marks']));
}

// An edit, a deletion, the short answer and a cut process follow the late
// line's work as they do the question's.
function test_workspace_channel_added_a_late_lines_work_edits_marks_and_short_answer()
{
	$run = workspace_channel_added_run(<<<'PHP'
function edit($id, $new) { $old = ws_message($id)['body']; $GLOBALS['pdo']->exec("UPDATE ws_messages SET body = '$new' WHERE id = $id"); ws_message_ask_added($GLOBALS['viewer'], ws_channel(12), $id, $old, $new); }
say('Late one'); ended(); $a = say('Red'); $b = say('Gone'); $asked = count(asked());
$out = array('due' => array(drawn(1)[$a]['due'], drawn(2)[$a]['due'])); $out['said'] = ws_channel_added_short($viewer, $a); $out['shown'] = drawn(2)[$a]['short'];
edit($a, '@ai Blue'); $out['edit'] = array_slice(asked(), $asked); $pdo->exec("UPDATE ws_messages SET deleted_at = 5 WHERE id = $b");
$out['told'] = json_encode(take(2)['messages']); $out['marks'] = marks(); $c = say('Left'); status('answered', 2); marks(2); $out['another'] = array_slice(asked(), $asked); marks(1); $out['own'] = array_slice(asked(), $asked);
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(1, 0), 'It goes in.', 'It goes in.'), array($run['due'], $run['said'], $run['shown']));
	pg_assert_same(array(), $run['edit'], 'named, the assistant it waits for is asked nothing more');
	pg_assert_contains('Blue', $run['told']);
	pg_assert_false(strpos($run['told'], 'Gone'));
	pg_assert_same(array('64' => 'taken'), $run['marks']);
	pg_assert_same(array(array(), array('66 ai')), array($run['another'], $run['own']));
}

// What a reply costs: one query where nothing of its writer runs, however
// deep it stands and however many late lines came before.
function test_workspace_channel_added_queries_of_a_reply()
{
	$run = workspace_channel_added_run(<<<'PHP'
function cost($id) { $GLOBALS['queries'] = 0; ws_channel_added_open(ws_message($id)); return $GLOBALS['queries'] - 1; }
say('Late one'); ended(); $a = say('Next'); $b = say('Deeper', $a); $out = array('runs' => array(cost($a), cost($b)));
status('answered', 2); ws_talk_added_settle(2); $pdo->exec("UPDATE ws_ai_requests SET status = 'answered'"); $c = say('Later', $b);
echo json_encode($out + array('quiet' => array(cost($a), cost($c))));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(1, 1), $run['quiet']);
		pg_assert_true(max($run['runs']) <= 8, json_encode($run['runs']));
	}
}

// An end whose process was cut before it asked: the writer's own screen
// asks the line, another reader's does not.
function test_workspace_channel_added_the_writers_screen_asks_what_was_left()
{
	$run = workspace_channel_added_run(<<<'PHP'
say('Late'); status('failed'); marks(2); $out = array('another' => asked()); marks(1); marks(1);
echo json_encode($out + array('own' => asked()));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array('another' => array(), 'own' => array('63 ai')), $run);
	}
}

// Taken as it stands when it is read; a deleted one is not taken nor asked;
// one that names another assistant since is that one's, and one that names
// the assistant it waits for asks it nothing more.
function test_workspace_channel_added_edited_and_deleted_lines()
{
	$run = workspace_channel_added_run(<<<'PHP'
function edit($id, $new) { $old = ws_message($id)['body']; $GLOBALS['pdo']->exec("UPDATE ws_messages SET body = '$new' WHERE id = $id"); ws_message_ask_added($GLOBALS['viewer'], ws_channel(12), $id, $old, $new); }
say('Red'); say('Gone'); say('Mine'); say('Named'); edit(63, 'Blue'); $pdo->exec("UPDATE ws_messages SET deleted_at = 5 WHERE id = 64"); edit(65, '@helper mine'); edit(66, '@ai Named');
$told = json_encode(take()['messages']); $marks = marks(); status('answered'); ws_talk_added_settle(1);
echo json_encode(array('told' => $told, 'marks' => $marks, 'asked' => asked()));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_contains('Blue', $run['told']);

	foreach (array('Red', 'Gone', 'mine') as $word) {
		pg_assert_false(strpos($run['told'], $word), $word);
	}

	pg_assert_same(array('63' => 'taken', '66' => 'taken'), $run['marks']);
	pg_assert_same(array('65 agent:5'), $run['asked'], 'asked by the edit alone');
}

// The short answer: asked for by the writer's window alone, from what the
// answer's readers may read, without a contact value the line did not name,
// and drawn for every reader.
function test_workspace_channel_added_the_short_answer_others_read()
{
	$run = workspace_channel_added_run(<<<'PHP'
$short = 'Noted: ayse@example.com is written, not to veli@example.org or 0532 111 22 33.';
$id = say('Write it to ayse@example.com');
$out = array('due' => array(drawn(1)[$id]['due'], drawn(2)[$id]['due']), 'another' => ws_channel_added_short(array('id' => 2, 'member' => true), $id), 'question' => ws_channel_added_short($viewer, 62));
$out['said'] = ws_channel_added_short($viewer, $id); $out['again'] = ws_channel_added_short($viewer, $id);
echo json_encode($out + array('calls' => count($calls), 'reader' => isset($reader['answers_in']), 'system' => $calls[0]['messages'][0]['content'], 'told' => $calls[0]['messages'][1]['content'], 'shown' => drawn(2)[$id]['short'], 'later' => drawn(1)[$id]['due']));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(1, 0), $run['due']);
	pg_assert_same(null, $run['another'], 'another member asks for none');
	pg_assert_same('', $run['question'], 'the question has none');
	pg_assert_contains('ayse@example.com', $run['said'], 'what the line itself says stands there already');
	pg_assert_false(strpos($run['said'], 'veli@'));
	pg_assert_false(strpos($run['said'], '111 22'));
	pg_assert_same(array($run['said'], $run['said'], 1, 0), array($run['again'], $run['shown'], $run['calls'], $run['later']));
	pg_assert_true($run['reader'], 'read as an answer others read');
	pg_assert_contains('Others read this answer too', $run['system']);
	pg_assert_contains('No list is kept here', $run['told']);
}

// The lines before it are known in a channel too. A contact value one of them
// was typed with may be repeated; one its tag names, one of a line deleted
// while the model wrote, or one the line does not hold may not.
function test_workspace_channel_added_the_short_answer_knows_the_lines_before()
{
	$run = workspace_channel_added_run(<<<'PHP'
$short = 'ayse@example.com, tag@example.com, veli@example.org.';
$tag = say('Also ask <@user:4>'); $first = say('Write it to ayse@example.com'); $next = say('And the country');
$out = array('said' => ws_channel_added_short($viewer, $next), 'told' => $calls[0]['messages'][1]['content']);
status('answered'); ws_talk_added_settle(1);
echo json_encode($out);
PHP
	);
	$gone = workspace_channel_added_run(<<<'PHP'
$short = 'ayse@example.com is noted.';
$first = say('Write it to ayse@example.com'); $next = say('And the country');
$during = "UPDATE ws_messages SET deleted_at = 5 WHERE id = $first";
echo json_encode(array('said' => ws_channel_added_short($viewer, $next)));
PHP
	);
	$elsewhere = workspace_channel_added_run(<<<'PHP'
$first = say('Write it to ayse@example.com'); $next = say('And the country');
$pdo->exec("UPDATE ws_messages SET body = '@claude write it to ayse@example.com' WHERE id = $first");
ws_channel_added_short($viewer, $next);
echo json_encode(array('told' => $calls[0]['messages'][1]['content']));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_contains("1. Also ask Tag (tag@example.com)\n2. Write it to ayse@example.com", $run['told']);
	pg_assert_contains('ayse@example.com', $run['said'], 'typed in a line that stands there');
	pg_assert_false(strpos($run['said'], 'tag@'), 'a tag typed no address');
	pg_assert_false(strpos($run['said'], 'veli@'));
	pg_assert_false(strpos($gone['said'], 'ayse@'), 'the line was deleted meanwhile');
	pg_assert_false(strpos($elsewhere['told'], 'ayse@'), 'a line that asks another is not told');
}

// The site cannot ask the model of Claude or an application: the mark alone.
function test_workspace_channel_added_no_short_answer_from_outside()
{
	foreach (array('claude', 'agent:5') as $agent) {
		$run = workspace_channel_added_run(<<<'PHP'
$id = say('More'); echo json_encode(array(drawn(1)[$id]['due'], ws_channel_added_short($viewer, $id), count($calls)));
PHP
			, $agent);

		if ($run !== null) {
			pg_assert_same(array(0, '', 0), $run, $agent);
		}
	}
}

// The application's route: the claimed request's lines, in order, each once
// as new, read by the key's scopes; refused before the claim, after the end
// and outside a channel.
function test_workspace_channel_added_the_applications_route()
{
	$run = workspace_channel_added_run(<<<'PHP'
say('First'); say('Second'); say('Not mine', 62, array('sender_id' => 2));
$dry = true; $out = array('dry' => call()); $dry = false; $out['first'] = call(); $out['marks'] = marks(); $out['log'] = $log; $out['scopes'] = $reader['scopes'] ?? null; $out['place'] = isset($reader['answers_in']);
say('Third'); $out['second'] = call()['lines']; $out['third'] = call()['lines']; $out['again'] = array_column(call(array('again' => true))['lines'], 'new', 'id');
foreach (array('queued', 'answered', 'cancelled') as $status) { status($status); $out[$status] = call()['code']; } status('running');
$pdo->exec("UPDATE ws_ai_requests SET task_id = 4"); $out['task'] = call()['code']; $pdo->exec("UPDATE ws_ai_requests SET task_id = 0");
$reach = array(6); $out['reach'] = call()['code']; $out['missing'] = call(array(), 9)['code'];
echo json_encode($out);
PHP
		, 'agent:5');

	if ($run === null) {
		return;
	}

	pg_assert_same(2, $run['dry']['dry']['lines']);
	pg_assert_same(array(array('id' => 63, 'new' => true), array('id' => 64, 'new' => true)), $run['first']['lines']);
	pg_assert_true(strpos($run['first']['text'], "<<<line>>>\nFirst\n<<<end line>>>") < strpos($run['first']['text'], "<<<line>>>\nSecond\n<<<end line>>>"));
	pg_assert_contains('no rule', $run['first']['text']);
	pg_assert_same(array('63' => 'taken', '64' => 'taken'), $run['marks']);
	pg_assert_same(1, count($run['log']));
	pg_assert_same(array('workspace:read'), $run['scopes'], 'records are named by the key\'s scopes');
	pg_assert_same(array(array(array('id' => 66, 'new' => true)), array()), array($run['second'], $run['third']));
	pg_assert_same(array('63' => false, '64' => false, '66' => false), $run['again']);
	pg_assert_same(array('not_claimed', 'closed', 'closed', 'not_talk', 'not_here', 'not_found'), array($run['queued'], $run['answered'], $run['cancelled'], $run['task'], $run['reach'], $run['missing']));
}

// Every end of an application's request looks for a late line, a claim
// starts from lines not told, and the brief and the route name the reading.
function test_workspace_channel_added_the_applications_words()
{
	foreach (array('ws_api_agent_request_answer', 'ws_api_agent_request_fail', 'ws_agent_queue_expire') as $name) {
		pg_assert_same(1, substr_count(pg_test_function_source($name), 'ws_claude_added_settle($row)'), $name);
	}

	pg_assert_contains('ws_talk_added_again((int) $row[\'id\'])', pg_test_function_source('ws_api_agent_request_claim'));
	pg_assert_contains("'/workspace/agent-requests/' . (int) \$row['id'] . '/added", str_replace('POST /', "'/", pg_test_function_source('ws_agent_brief')));
	$route = array_column(ws_api_routes(), null, 'id')['workspace.agent_requests.added'] ?? array();
	pg_assert_same(array('POST', '/workspace/agent-requests/{id}/added', 'workspace:write', 'agent', true, 'workspace/api_claude_added.php'), array($route['method'] ?? '', $route['path'] ?? '', $route['scope'] ?? '', $route['mcp'] ?? null, $route['dry_run'] ?? null, $route['file'] ?? ''));
}
