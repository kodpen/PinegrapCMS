<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the round of questions Pinegrap AI or Claude asks before a job (ask, answer,
 * stop) over rows held in memory: the real round, job and vote rules, with
 * stand-ins for what writes a poll, a message and a vote. Takes the case's
 * name; prints what it leaves as JSON after @@RESULT@@.
 *
 * Not a test file: tests/assistant_job_questions_test.php and
 * tests/claude_job_questions_test.php run it as a process of its own, because it declares its own database helpers and
 * turns the switch on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('WS_TALK_QUESTIONS', ($argv[2] ?? 'on') === 'on');
define('JOB_QUESTIONS_DIR', sys_get_temp_dir() . '/pg_job_questions_' . getmypid());

class db
{
	public static $con = true;
	public static $pdo;
	public static $changed = 0;
}

db::$pdo = new PDO('sqlite::memory:');
db::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
db::$pdo->exec("CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY AUTOINCREMENT, channel_id INT, message_id INT, note_id INT DEFAULT 0, task_id INT DEFAULT 0, page_id INT DEFAULT 0,
	assist_job_id INT DEFAULT 0, mcp_server_id INT DEFAULT 0, requested_by INT, status TEXT, agent TEXT, reply_message_id INT DEFAULT 0, answered_at INT DEFAULT 0, created_at INT DEFAULT 0, error TEXT DEFAULT '', ai_state TEXT)");
db::$pdo->exec("CREATE TABLE ws_messages (id INTEGER PRIMARY KEY AUTOINCREMENT, channel_id INT, body TEXT, file_id INT DEFAULT 0, file_name TEXT DEFAULT '', deleted_at INT DEFAULT 0, asked_place TEXT DEFAULT '')");
db::$pdo->exec("CREATE TABLE ws_polls (id INTEGER PRIMARY KEY AUTOINCREMENT, channel_id INT, message_id INT, multiple INT, agent_question INT DEFAULT 1, app_id INT DEFAULT 0, closed_at INT DEFAULT 0, withdrawn_at INT DEFAULT 0)");
db::$pdo->exec("CREATE TABLE ws_poll_options (id INTEGER PRIMARY KEY AUTOINCREMENT, poll_id INT, label TEXT, other INT)");
db::$pdo->exec("CREATE TABLE votes (poll_id INT, user_id INT, option_id INT, other_text TEXT)");
db::$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY AUTOINCREMENT, request_id INT)");
db::$pdo->exec("CREATE TABLE ws_ai_drafts (id INTEGER PRIMARY KEY AUTOINCREMENT, request_id INT)");
db::$pdo->exec("CREATE TABLE api_apps (id INT, scopes TEXT)");

function db($sql)
{
	$done = db::$pdo->query($sql);
	db::$changed = $done->rowCount();

	return $done;
}

function db_items($sql)
{
	return db($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function db_item($sql)
{
	return db_items($sql)[0] ?? '';
}

function db_values($sql)
{
	return db($sql)->fetchAll(PDO::FETCH_COLUMN);
}

function db_value($sql)
{
	return db_values($sql)[0] ?? '';
}

function e($text)
{
	return str_replace("'", "''", (string) $text);
}

function lang($text)
{
	return is_array($text) ? str_replace('{var:1}', (string) $text['vars'], $text['string']) : $text;
}

// The real code, its connection's own calls answered by the rows above.
function job_questions_load($file, $functions = array())
{
	$code = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file));

	if ($functions) {
		$parts = array();

		foreach ($functions as $name) {
			if (!preg_match('/^function ' . $name . '\(.*?^}/ms', $code, $found)) {
				fwrite(STDERR, $name . ' is not in ' . $file . "\n");
				exit(1);
			}

			$parts[] = $found[0];
		}

		$code = implode("\n\n", $parts);
	} else {
		$code = (string) preg_replace('/^<\?php/', '', $code);
	}

	$code = (string) preg_replace('/^\s*require_once\(.*$/m', '', $code);
	// What it keeps in data/ stands in this run's own folder.
	$code = str_replace(array("PG_FUNCTIONS_DIR . '/data/assistant_talk/", "PG_FUNCTIONS_DIR . '/data/temp/"), "JOB_QUESTIONS_DIR . '/", $code);
	eval(str_replace(array('mysqli_affected_rows(db::$con)', 'mysqli_insert_id(db::$con)'), array('db::$changed', 'db::$pdo->lastInsertId()'), $code));
}

define('WS_TALK_JOB_MOST', 20);

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

define('WS_CONVERSATION_OPEN', 4294967295);
define('WS_TALK_PLACE_MAX', 100);
    define('WS_AI_SCREEN_WATCH_TTL', 60);
job_questions_load('assistant_talk_questions.php');
job_questions_load('assistant_screen_question.php');
job_questions_load('ai_screen.php', array('ws_ai_screen_path', 'ws_ai_screen_watch_fresh', 'ws_ai_screen_watching', 'ws_ai_screen_watch_mark'));
job_questions_load('assistant_talk_screen_view.php');
job_questions_load('assistant_talk_screen_picture.php');
job_questions_load('assistant_talk_ask.php', array('ws_talk_place_parse', 'ws_talk_place_origins'));
job_questions_load('ai_own_plans.php', array('ws_ai_own_plans_talk'));
job_questions_load('access.php', array('ws_channel_is_assistant_talk'));
job_questions_load('assistant_talk_ask.php', array('ws_talk_questions_on'));
job_questions_load('assistant_talk_cards.php', array('ws_talk_work_file', 'ws_talk_work_file_change'));
job_questions_load('assistant_talk_leave.php', array('ws_talk_leave_request', 'ws_talk_job_first_of', 'ws_talk_job_ids', 'ws_talk_job_holds', 'ws_talk_job_add'));
job_questions_load('assistant_talk_view.php', array('ws_talk_stop'));
job_questions_load('interact.php', array('ws_poll_vote_choice'));
job_questions_load('poll_parts.php', array('ws_poll_other_text', 'ws_poll_other_check'));
job_questions_load('agent_question.php', array('ws_agent_question_answer_text'));

$GLOBALS['ready'] = true;
$GLOBALS['spent'] = '';
$GLOBALS['fail_from'] = 0;
$GLOBALS['dispatched'] = 0;
$GLOBALS['claude_reacted'] = array();

function ws_talk_work_path($id) { return ((int) $id > 0) ? JOB_QUESTIONS_DIR . '/request-' . (int) $id . '.json' : ''; }
function ws_talk_read_refused($row, $channel) { return ((string) ($channel['kind'] ?? '') === 'assistant') && ((int) $row['requested_by'] === (int) $channel['created_by']) ? '' : 'no'; }
function ws_channel_floor($id) { return (int) ($GLOBALS['floor'] ?? 0); }
function ws_conversation_parts($viewer, $key, $row = array()) { return $GLOBALS['parts'] ?? array(); }
function ws_ai_outside_forget($user_id) {}
function ws_ai_fill_look_clean($raw) { return is_string($raw) ? json_decode($raw, true) : null; }
function pg_assistant_panel_place($asked) { return in_array($asked, array('dashboard', 'workspace', 'canvas'), true) ? $asked : 'panel'; }
function ws_talk_model_id($key) { return preg_match('/^model:([0-9]+)$/D', (string) $key, $found) ? (int) $found[1] : 0; }
function ws_talk_model_rows() { return array('model:5' => array('app_id' => 15)); }
function ws_talk_assistant_on($key) { return $GLOBALS['ready']; }
function ws_model_agent_row($id) { return array('id' => (int) $id); }
function ws_setup_sentence($agent) { return ''; }
function ws_channel($id) { return $GLOBALS['channels'][(int) $id] ?? null; }
function ws_message($id) { return db_item('SELECT * FROM ws_messages WHERE id = ' . (int) $id) ?: null; }
function ws_interact_ready() { return true; }
function ws_agent_question_ready() { return true; }
function ws_poll_again_ready() { return true; }
function ws_poll_parts_ready() { return true; }
function ws_ai_config() { return array('app_id' => 9); }
function ws_ai_viewer($id) { return array('id' => (int) $id); }
function ws_ai_ready() { return $GLOBALS['ready']; }
function ws_ai_channel_allowed($talk) { return true; }
function ws_ai_react($message_id, $emoji, $on) {}
function ws_claude_config() { return array('app_id' => 11); }
function ws_claude_ready() { return $GLOBALS['ready']; }
function ws_claude_channel_allowed($talk) { return (string) ($talk['assistant'] ?? '') === 'claude'; }
function ws_claude_react($message_id, $emoji, $on) { $GLOBALS['claude_reacted'][] = (int) $message_id; }
function ws_claude_dispatch() { $GLOBALS['dispatched']++; }
function ws_talk_answer_writer($viewer, $channel) { return $viewer; }
function ws_talk_answering($channel, $write) { return $write(); }
function ws_talk_ask_refusal($assistant, $length, $spent) { return $GLOBALS['spent']; }
function ws_talk_ai_spent() { return array(); }
function ws_talk_open_requests($viewer, $talk) { return db_values("SELECT id FROM ws_ai_requests WHERE channel_id = " . (int) $talk['id'] . " AND status IN ('queued', 'running')"); }
function ws_agent_request_cancel($id, $reason) { return db("UPDATE ws_ai_requests SET status = 'cancelled' WHERE id = " . (int) $id) && (db::$changed > 0); }
function ws_can_post_channel($viewer, $talk) { return true; }
function ws_viewer_of_app($viewer, $app) { return $viewer; }
function ws_person_name($id) { return 'Person ' . (int) $id; }
function ws_plain_text($viewer, $text) { return $text; }
function ws_tokens_normalise($text) { return $text; }
function ws_message_touch($id) {}
function ws_message_system($channel_id, $text) { $GLOBALS['system'][] = $text; }
function ws_file_kind($name) { return 'image'; }
function pg_ai_prompt_version_insert() { return array('', ''); }
function ws_poll_in_past($poll) { return false; }
function ws_poll_other_id($poll_id) { return (int) db_value('SELECT id FROM ws_poll_options WHERE other = 1 AND poll_id = ' . (int) $poll_id); }

function ws_poll_create($viewer, $channel, $question, $app_id)
{
	if (($GLOBALS['fail_from'] > 0) && ((int) db_value('SELECT COUNT(*) FROM ws_polls') + 1 >= $GLOBALS['fail_from'])) {
		return array('ok' => false, 'error' => 'not written');
	}

	db("INSERT INTO ws_messages (channel_id, body) VALUES (" . (int) $channel['id'] . ", '" . e($question['question']) . "')");
	$message_id = (int) db::$pdo->lastInsertId();
	db('INSERT INTO ws_polls (channel_id, message_id, multiple, app_id) VALUES (' . (int) $channel['id'] . ', ' . $message_id . ', ' . (empty($question['multiple']) ? 0 : 1) . ', ' . (int) $app_id . ')');
	$poll_id = (int) db::$pdo->lastInsertId();

	foreach ($question['options'] as $option) {
		db("INSERT INTO ws_poll_options (poll_id, label, other) VALUES (" . $poll_id . ", '" . e($option['label']) . "', " . (empty($option['other']) ? 0 : 1) . ')');
	}

	return array('ok' => true, 'error' => '', 'poll_id' => $poll_id, 'message_id' => $message_id, 'id' => $poll_id);
}

function ws_poll_withdraw_write($poll, $by)
{
	db('UPDATE ws_polls SET withdrawn_at = 5 WHERE withdrawn_at = 0 AND closed_at = 0 AND id = ' . (int) $poll['id']);

	return db::$changed > 0;
}

function ws_agent_question_settle($viewer, $poll)
{
	db('UPDATE ws_polls SET closed_at = 5 WHERE withdrawn_at = 0 AND closed_at = 0 AND id = ' . (int) $poll['id']);

	return db::$changed > 0;
}

function ws_poll_vote_write($poll_id, $user_id, $app_id, $chosen, $other_id, $text, $replace)
{
	foreach ($chosen as $option_id) {
		db('INSERT INTO votes VALUES (' . (int) $poll_id . ', ' . (int) $user_id . ', ' . (int) $option_id . ", '" . (($option_id === $other_id) ? e($text) : '') . "')");
	}
}

function ws_agent_question_line_write($viewer, $poll)
{
	db('INSERT INTO ws_messages (channel_id, body) VALUES (' . (int) $poll['channel_id'] . ", 'answer line')");

	return (int) db::$pdo->lastInsertId();
}

function ws_agent_question_answer_of($poll_id)
{
	$rows = db_items('SELECT o.label, o.other, v.other_text FROM votes v INNER JOIN ws_poll_options o ON o.id = v.option_id WHERE v.poll_id = ' . (int) $poll_id . ' ORDER BY o.id');
	$out = array('labels' => array(), 'other_text' => '');

	foreach ($rows as $row) {
		if ((int) $row['other'] === 1) {
			$out['other_text'] = $row['other_text'];
		} else {
			$out['labels'][] = $row['label'];
		}
	}

	return $out;
}

/* The cases ------------------------------------------------------------- */

// Person 7's own talk, a channel with the assistant in it, person 8's talk.
$GLOBALS['channels'] = array(
	1 => array('id' => 1, 'kind' => 'assistant', 'assistant' => 'ai', 'created_by' => 7),
	2 => array('id' => 2, 'kind' => 'public', 'assistant' => '', 'created_by' => 7),
	3 => array('id' => 3, 'kind' => 'assistant', 'assistant' => 'claude', 'created_by' => 7),
	4 => array('id' => 4, 'kind' => 'assistant', 'assistant' => 'model:5', 'created_by' => 7),
);
$GLOBALS['system'] = array();

function job_questions_request($more = array())
{
	$place = $more['place'] ?? '';
	unset($more['place']);
	$row = $more + array('channel_id' => 1, 'requested_by' => 7, 'status' => 'running', 'agent' => 'ai');

	if (!isset($row['message_id'])) {
		db('INSERT INTO ws_messages (channel_id, body, asked_place) VALUES (' . (int) $row['channel_id'] . ", 'Make a campaign', '" . e($place) . "')");
		$row['message_id'] = (int) db::$pdo->lastInsertId();
	}

	db('INSERT INTO ws_ai_requests (' . implode(', ', array_keys($row)) . ") VALUES ('" . implode("', '", $row) . "')");

	return db_item('SELECT * FROM ws_ai_requests WHERE id = ' . (int) db::$pdo->lastInsertId());
}

function job_questions_round($count = 2)
{
	$list = array();

	foreach (array_slice(array('Which products?', 'Which channels?', 'How long?', 'What price?'), 0, $count) as $index => $question) {
		$list[] = array('question' => $question, 'choices' => array('First', 'Second'), 'multiple' => ($index === 1));
	}

	return array('questions' => json_encode($list));
}

// The first choice of each poll asked.
function job_questions_answers($polls)
{
	return array_map(function ($poll_id) {
		return array('poll_id' => (int) $poll_id, 'option_ids' => array((int) db_value('SELECT id FROM ws_poll_options WHERE poll_id = ' . (int) $poll_id . ' ORDER BY id LIMIT 1')));
	}, $polls);
}

// The requests made to answer, and what each is told.
function job_questions_woken()
{
	return array_map(function ($row) {
		return array('id' => (int) $row['id'], 'agent' => $row['agent'], 'message_id' => (int) $row['message_id'], 'status' => $row['status'], 'round' => ws_talk_questions_of($row));
	}, db_items("SELECT * FROM ws_ai_requests WHERE ai_state LIKE '%asked_round%' ORDER BY id"));
}

// A request of a line sent from a panel screen that asked to see it: the
// request, what refused it, and the ids of its choices.
function job_questions_screen($more = array(), &$code = '')
{
	$row = job_questions_request($more + array('place' => 'panel:add_product.php'));
	$code = 'unset';
	$refused = ws_talk_questions_ask($row, array(), array('screen' => true), $code);
	$round = ws_talk_work_file((int) $row['id'])['asked'] ?? array();

	return array('row' => $row, 'refused' => $refused, 'code' => $code, 'poll' => (int) ($round['polls'][0] ?? 0), 'screen' => $round['screen'] ?? null);
}

// The person's press on one choice (watch, picture or no), with what their
// browser read; another person's with $by.
function job_questions_press($asked, $choice, $browser, $by = 7)
{
	$ids = array_map('intval', db_values('SELECT id FROM ws_poll_options WHERE poll_id = ' . $asked['poll'] . ' ORDER BY id'));
	$option = ($choice === 'no') ? end($ids) : (int) ($asked['screen'][$choice] ?? 0);
	$answers = ($choice === '') ? array() : array(array('poll_id' => $asked['poll'], 'option_ids' => array($option)));
	$sent = ws_talk_questions_send(array('id' => $by), ws_channel((int) $asked['row']['channel_id']), $asked['row']['id'], $answers, $choice === '', $browser);
	$next = $sent['request_id'] ? db_item('SELECT * FROM ws_ai_requests WHERE id = ' . (int) $sent['request_id']) : array('id' => 0);
	$file = $next['id'] ? ws_talk_work_file((int) $next['id']) : array();

	return array('ok' => $sent['ok'], 'watch' => $sent['watch'] ?? null, 'on' => array(!empty($_SESSION['pg_assistant_panel_watch']), ws_ai_screen_watching(7)), 'agent' => $next['agent'] ?? '',
		'view' => $file['screen_view'] ?? '', 'form' => $file['screen_form'] ?? null, 'picture' => $file['screen_picture'] ?? null, 'frame' => is_file(JOB_QUESTIONS_DIR . '/screen-' . (int) $asked['row']['message_id'] . '.jpg'),
		'told' => $next['id'] ? implode("\n", ws_talk_questions_brief_lines(ws_talk_questions_of($next), ($next['agent'] === 'claude') ? (int) $next['id'] : 0)) : '', 'next' => $next);
}

// The switch and the conversation's question as at first.
function job_questions_screen_reset()
{
	$_SESSION = array();
	unset($GLOBALS['parts'], $GLOBALS['floor']);
	db('DELETE FROM ws_polls');
	array_map('unlink', array_filter(array_merge((array) glob(JOB_QUESTIONS_DIR . '/asked-screen-*'), (array) glob(JOB_QUESTIONS_DIR . '/assistant_watch_*'), (array) glob(JOB_QUESTIONS_DIR . '/*.jpg'))));
	clearstatcache();
}

$person = array('id' => 7);
$talk = $GLOBALS['channels'][1];
$out = array();

switch ((string) ($argv[1] ?? '')) {
	case 'round':
		$row = job_questions_request();
		ws_talk_work_file_change((int) $row['id'], function ($file) { return array('think' => 1, 'secret' => 1) + $file; });
		$out['refused'] = ws_talk_questions_ask($row, array(), job_questions_round(3));
		$out['asker'] = db_item('SELECT * FROM ws_ai_requests WHERE id = ' . (int) $row['id']);
		$polls = array_map('intval', array_column(ws_talk_questions_open(1), 'id'));
		$out['polls'] = $polls;
		$out['woken_before'] = job_questions_woken();
		$answers = job_questions_answers($polls);
		$out['part'] = ws_talk_questions_send($person, $talk, $row['id'], array_slice($answers, 0, 2));
		$out['other_person'] = ws_talk_questions_send(array('id' => 8), $talk, $row['id'], $answers);
		$out['other_talk'] = ws_talk_questions_send($person, $GLOBALS['channels'][3], $row['id'], $answers);
		$out['left_by_refusals'] = array(count(job_questions_woken()), count(ws_talk_questions_open(1)), (int) db_value('SELECT COUNT(*) FROM votes'));
		$out['sent'] = ws_talk_questions_send($person, $talk, $row['id'], array_slice($answers, 0, 2), true);
		$out['woken'] = job_questions_woken();
		$out['again'] = ws_talk_questions_send($person, $talk, $row['id'], $answers, true);
		$out['woken_after'] = count(job_questions_woken());
		$out['withdrawn'] = (int) db_value('SELECT withdrawn_at FROM ws_polls WHERE id = ' . $polls[2]);
		$next = db_item('SELECT * FROM ws_ai_requests WHERE id = ' . (int) $out['sent']['request_id']);
		$out['next_file'] = ws_talk_work_file((int) $next['id']);
		$out['first_file'] = ws_talk_work_file((int) $row['id']);
		$out['second_round'] = ws_talk_questions_ask($next, array(), job_questions_round());
		$out['polls_after'] = (int) db_value('SELECT COUNT(*) FROM ws_polls');
		break;

	case 'where':
		foreach (array('talk' => array(), 'channel' => array('channel_id' => 2), 'claude' => array('channel_id' => 3), 'other' => array('requested_by' => 8),
			'note' => array('note_id' => 4), 'task' => array('task_id' => 4), 'studio' => array('page_id' => 4), 'flow' => array('assist_job_id' => 4), 'server' => array('mcp_server_id' => 4)) as $name => $more) {
			db('DELETE FROM ws_polls');
			$row = job_questions_request($more);
			$tools = ws_talk_questions_tools(function ($name, $description, $properties, $required) { return $name; }, $row, ws_channel((int) $row['channel_id']));
			$refused = ws_talk_questions_ask($row, array(), job_questions_round());
			$out[$name] = array('offered' => $tools, 'refused' => $refused, 'polls' => (int) db_value('SELECT COUNT(*) FROM ws_polls'));
		}
		break;

	case 'begun':
		$row = job_questions_request();
		$state = array('proposals' => array(array('id' => 1)));
		$out['refused'] = ws_talk_questions_ask($row, $state, job_questions_round());
		$out['begun'] = ws_talk_questions_begun($state);
		$out['polls'] = (int) db_value('SELECT COUNT(*) FROM ws_polls');
		break;

	case 'gone':
		foreach (array('stop', 'cancelled_first', 'line_deleted', 'questions_deleted') as $how) {
			db('DELETE FROM ws_polls');
			$row = job_questions_request();

			if ($how === 'cancelled_first') {
				// Stopped while the questions were being written.
				db("UPDATE ws_ai_requests SET status = 'cancelled' WHERE id = " . (int) $row['id']);
			}

			$asked = ws_talk_questions_ask($row, array(), job_questions_round());
			$polls = db_values('SELECT id FROM ws_polls');
			$stopped = null;

			if ($how === 'stop') {
				$stopped = ws_talk_stop($person, $talk);
			} elseif ($how === 'line_deleted') {
				db('UPDATE ws_messages SET deleted_at = 5 WHERE id = ' . (int) $row['message_id']);
			} elseif ($how === 'questions_deleted') {
				db('UPDATE ws_messages SET deleted_at = 5 WHERE channel_id = 1');
			}

			$sent = ws_talk_questions_send($person, $talk, $row['id'], job_questions_answers($polls));
			$out[$how] = array('asked' => $asked, 'stopped' => $stopped, 'ok' => $sent['ok'], 'error' => $sent['error'], 'woken' => count(job_questions_woken()), 'votes' => (int) db_value('SELECT COUNT(*) FROM votes'));
		}
		break;

	case 'standing':
		$row = job_questions_request();
		$out['first'] = ws_talk_questions_ask($row, array(), job_questions_round());
		$other = job_questions_request();
		$out['second'] = ws_talk_questions_ask($other, array(), job_questions_round());
		$out['open'] = count(ws_talk_questions_open(1));
		$out['spared'] = empty(ws_talk_work_file((int) $other['id'])['asked_round']);
		break;

	case 'unwritten':
		$GLOBALS['fail_from'] = 2;
		$row = job_questions_request();
		$out['refused'] = ws_talk_questions_ask($row, array(), job_questions_round());
		$out['open'] = count(ws_talk_questions_open(1));
		$out['status'] = db_value('SELECT status FROM ws_ai_requests WHERE id = ' . (int) $row['id']);
		break;

	case 'not_ready':
		$row = job_questions_request();
		ws_talk_questions_ask($row, array(), job_questions_round());
		$answers = job_questions_answers(db_values('SELECT id FROM ws_polls'));
		$GLOBALS['ready'] = false;
		$out['off'] = ws_talk_questions_send($person, $talk, $row['id'], $answers);
		$GLOBALS['ready'] = true;
		$GLOBALS['spent'] = 'The limit is reached.';
		$out['spent'] = ws_talk_questions_send($person, $talk, $row['id'], $answers);
		$GLOBALS['spent'] = '';
		$out['open'] = count(ws_talk_questions_open(1));
		$out['later'] = ws_talk_questions_send($person, $talk, $row['id'], $answers);
		break;

	case 'screen':
		if (!is_dir(JOB_QUESTIONS_DIR)) {
			mkdir(JOB_QUESTIONS_DIR);
		}

		$canvas = imagecreatetruecolor(40, 20);
		ob_start();
		imagejpeg($canvas);
		$frame = 'data:image/jpeg;base64,' . base64_encode((string) ob_get_clean());
		$read = array('watch' => 1, 'place' => '', 'screen_view' => "Create Product\nEnable Product Form", 'screen_form' => '{"fields":[1]}');

		foreach (array('watch' => array('watch', $read), 'unasked_picture' => array('watch', $read + array('screen_picture' => $frame)), 'picture' => array('picture', $read + array('screen_picture' => $frame)),
			'unshared' => array('picture', $read), 'secret' => array('picture', array('screen_view' => ws_talk_screen_picture_secret_words()[0], 'screen_picture' => $frame) + $read), 'no' => array('no', $read + array('screen_picture' => $frame)),
			'skipped' => array('', $read), 'not_the_browser' => array('watch', null), 'elsewhere' => array('watch', array('place' => 'canvas') + $read)) as $name => $press) {
			job_questions_screen_reset();
			$asked = job_questions_screen();
			$out[$name] = array('asked' => array($asked['refused'], $asked['code'], count((array) $asked['screen']))) + job_questions_press($asked, $press[0], $press[1]);
		}

		foreach (array('claude' => 3, 'model' => 4) as $name => $channel_id) {
			job_questions_screen_reset();
			$asked = job_questions_screen(array('channel_id' => $channel_id, 'agent' => ws_channel($channel_id)['assistant']));
			$out[$name] = array('asked' => array($asked['refused'], $asked['code'], count((array) $asked['screen'])), 'app' => (int) db_value('SELECT app_id FROM ws_polls WHERE id = ' . $asked['poll'])) + job_questions_press($asked, 'watch', $read);
		}

		job_questions_screen_reset();
		$asked = job_questions_screen();
		$out['other_person'] = job_questions_press($asked, 'watch', $read, 8);
		break;

	case 'screen_once':
		$asked = job_questions_screen();
		$no = job_questions_press($asked, 'no', array('watch' => 1));
		// The job goes on: its own questions may follow, the screen's not.
		$out['same_job'] = ws_talk_screen_ask_prepare($no['next'], null)['code'];
		$out['own_after'] = ws_talk_questions_ask($no['next'], array(), job_questions_round());
		$out['own_after_code'] = ws_talk_screen_ask_prepare($no['next'], null)['code'];
		$sent = ws_talk_questions_send($person, $talk, (int) $no['next']['id'], null, true);
		$out['own_sent'] = $sent['ok'];
		$last = db_item('SELECT * FROM ws_ai_requests WHERE id = ' . (int) $sent['request_id']);
		$out['after_own'] = ws_talk_screen_ask_prepare($last, null)['code'];
		$later = job_questions_screen(array(), $code);
		$out['later'] = $code;
		$out['later_told'] = $later['refused'];
		$out['later_polls'] = (int) db_value('SELECT COUNT(*) FROM ws_polls WHERE id > ' . $asked['poll'] . " AND message_id IN (SELECT id FROM ws_messages WHERE body LIKE 'May I%')");
		// A conversation taken up again brings its question along, a new one does not.
		$GLOBALS['parts'] = array(array('talk' => 1, 'first' => 1, 'last' => 1000), array('talk' => 1, 'first' => 2000, 'last' => WS_CONVERSATION_OPEN));
		$out['continued'] = ws_talk_screen_ask_prepare($later['row'], null)['code'];
		$GLOBALS['parts'] = array(array('talk' => 1, 'first' => (int) $later['row']['message_id'], 'last' => WS_CONVERSATION_OPEN));
		$out['new_conversation'] = ws_talk_screen_ask_prepare($later['row'], null)['code'];
		unset($GLOBALS['parts']);
		$GLOBALS['floor'] = (int) $later['row']['message_id'] - 1;
		$out['cleared'] = ws_talk_screen_ask_prepare($later['row'], null)['code'];
		// The job's own questions first: the screen's comes too late.
		job_questions_screen_reset();
		$row = job_questions_request(array('place' => 'panel:add_product.php'));
		ws_talk_questions_ask($row, array(), job_questions_round());
		$sent = ws_talk_questions_send($person, $talk, $row['id'], null, true);
		$out['after_round'] = ws_talk_screen_ask_prepare(db_item('SELECT * FROM ws_ai_requests WHERE id = ' . (int) $sent['request_id']), null)['code'];
		// Not written: it was not asked.
		job_questions_screen_reset();
		$GLOBALS['fail_from'] = 1;
		$failed = job_questions_screen();
		$GLOBALS['fail_from'] = 0;
		$out['unwritten'] = array($failed['refused'] !== '', job_questions_screen()['refused']);
		break;

	case 'screen_where':
		foreach (array('talk' => array(), 'claude' => array('channel_id' => 3, 'agent' => 'claude'), 'model' => array('channel_id' => 4, 'agent' => 'model:5'), 'channel' => array('channel_id' => 2), 'other' => array('requested_by' => 8), 'note' => array('note_id' => 4), 'task' => array('task_id' => 4),
			'design' => array('page_id' => 4), 'flow' => array('assist_job_id' => 4), 'server' => array('mcp_server_id' => 4), 'studio' => array('place' => 'studio:4'), 'canvas' => array('place' => 'canvas'),
			'workspace' => array('place' => 'workspace'), 'dashboard' => array('place' => 'dashboard'), 'nowhere' => array('place' => ''), 'wrong_agent' => array('agent' => 'model:5')) as $name => $more) {
			job_questions_screen_reset();
			$row = job_questions_request($more + array('place' => 'panel:add_product.php'));
			$tools = ws_talk_screen_ask_tools(function ($name, $description, $properties, $required) { return $name; }, $row, ws_channel((int) $row['channel_id']));
			$code = 'unset';
			$refused = ws_talk_questions_ask($row, array(), array('screen' => true), $code);
			$out[$name] = array('offered' => $tools, 'code' => $code, 'polls' => (int) db_value('SELECT COUNT(*) FROM ws_polls'), 'claude' => count(ws_talk_screen_ask_claude_told($row)));
		}

		job_questions_screen_reset();
		ws_talk_screen_view_keep_switch(true, 7);
		$out['watching'] = job_questions_screen()['code'];
		job_questions_screen_reset();
		$row = job_questions_request(array('place' => 'panel:add_product.php'));
		ws_talk_work_file_change((int) $row['id'], function ($file) { return array('screen_view' => 'Create Product') + $file; });
		$out['read_already'] = ws_talk_screen_ask_prepare($row, null)['code'];
		job_questions_screen_reset();
		$row = job_questions_request(array('place' => 'panel:add_product.php'));
		ws_talk_work_file_change((int) $row['id'], function ($file) { return array('documents' => array(array('id' => 1))) + $file; });
		$out['begun'] = ws_talk_screen_ask_prepare($row, null)['code'];
		break;

	case 'ai_begun':
		foreach (array('documents', 'voices', 'pictures', 'feedback', 'lines') as $made) {
			db('DELETE FROM ws_polls');
			$row = job_questions_request();
			ws_talk_work_file_change((int) $row['id'], function ($file) use ($made) { return array($made => array(array('id' => 1))) + $file; });
			$refused = ws_talk_questions_ask($row, array(), job_questions_round());
			$out[$made] = array('refused' => $refused, 'polls' => (int) db_value('SELECT COUNT(*) FROM ws_polls'));
		}
		break;

	case 'claude_round':
		$talk = $GLOBALS['channels'][3];
		$row = job_questions_request(array('channel_id' => 3, 'agent' => 'claude'));
		$before = ws_talk_questions_prepare($row, array(), job_questions_round(3));
		$out['prepared'] = array($before['code'], $before['app_id'], (int) db_value('SELECT COUNT(*) FROM ws_polls'), ws_talk_work_file((int) $row['id']));
		$code = 'unset';
		$out['refused'] = ws_talk_questions_ask($row, array(), job_questions_round(3), $code);
		$out['code'] = $code;
		$out['asker'] = db_item('SELECT * FROM ws_ai_requests WHERE id = ' . (int) $row['id']);
		$out['apps'] = array_map('intval', db_values('SELECT app_id FROM ws_polls'));
		$out['reacted'] = $GLOBALS['claude_reacted'];
		$polls = array_map('intval', array_column(ws_talk_questions_open(3), 'id'));
		$out['woken_before'] = array(count(job_questions_woken()), $GLOBALS['dispatched']);
		$answers = job_questions_answers($polls);
		$out['other_person'] = ws_talk_questions_send(array('id' => 8), $talk, $row['id'], $answers);
		$out['sent'] = ws_talk_questions_send($person, $talk, $row['id'], array_slice($answers, 0, 2), true);
		$out['woken'] = job_questions_woken();
		$out['again'] = ws_talk_questions_send($person, $talk, $row['id'], $answers, true);
		$out['woken_after'] = array(count(job_questions_woken()), $GLOBALS['dispatched']);
		$next = db_item('SELECT * FROM ws_ai_requests WHERE id = ' . (int) $out['sent']['request_id']);
		$out['second_dry'] = ws_talk_questions_prepare($next, array(), job_questions_round())['code'];
		$out['second'] = ws_talk_questions_ask($next, array(), job_questions_round(), $code);
		$out['second_code'] = $code;
		$out['polls_after'] = (int) db_value('SELECT COUNT(*) FROM ws_polls');
		$out['system'] = $GLOBALS['system'];
		break;

	case 'claude_where':
		foreach (array('talk' => array(), 'channel' => array('channel_id' => 2), 'ai_talk' => array('channel_id' => 1), 'ai_request' => array('agent' => 'ai'), 'other' => array('requested_by' => 8),
			'note' => array('note_id' => 4), 'task' => array('task_id' => 4), 'studio' => array('page_id' => 4), 'flow' => array('assist_job_id' => 4), 'server' => array('mcp_server_id' => 4)) as $name => $more) {
			db('DELETE FROM ws_polls');
			$row = job_questions_request($more + array('channel_id' => 3, 'agent' => 'claude'));
			$code = 'unset';
			ws_talk_questions_ask($row, array(), job_questions_round(), $code);
			$out[$name] = array('code' => $code, 'polls' => (int) db_value('SELECT COUNT(*) FROM ws_polls'), 'status' => db_value('SELECT status FROM ws_ai_requests WHERE id = ' . (int) $row['id']));
		}
		break;

	case 'claude_begun':
		foreach (array('documents' => true, 'canvas' => true, 'feedback' => true, 'voices' => true, 'change' => true, 'draft' => true, 'page_design' => true, 'lines' => false, 'screen_view' => false, 'own_plans' => false) as $made => $begun) {
			db('DELETE FROM ws_polls');
			$row = job_questions_request(array('channel_id' => 3, 'agent' => 'claude'));

			if ($made === 'change') {
				db('INSERT INTO ws_ai_changes (request_id) VALUES (' . (int) $row['id'] . ')');
			} elseif ($made === 'draft') {
				db('INSERT INTO ws_ai_drafts (request_id) VALUES (' . (int) $row['id'] . ')');
			} elseif ($made === 'page_design') {
				job_questions_request(array('channel_id' => 3, 'agent' => 'claude', 'page_id' => 4, 'message_id' => $row['message_id']));
			} else {
				ws_talk_work_file_change((int) $row['id'], function ($file) use ($made) { return array($made => array(array('id' => 1))) + $file; });
			}

			$code = 'unset';
			ws_talk_questions_ask($row, array(), job_questions_round(), $code);
			$out[$made] = array('code' => $code, 'expected' => $begun ? 'begun' : '', 'polls' => (int) db_value('SELECT COUNT(*) FROM ws_polls'));
		}
		break;

	case 'claude_refused':
		$row = job_questions_request(array('channel_id' => 3, 'agent' => 'claude'));
		$code = '';
		ws_talk_questions_ask($row, array(), array('questions' => array()), $code);
		$out['invalid'] = $code;
		db("UPDATE ws_ai_requests SET status = 'cancelled' WHERE id = " . (int) $row['id']);
		ws_talk_questions_ask($row, array(), job_questions_round(), $code);
		$out['closed'] = $code;
		$out['closed_open'] = count(ws_talk_questions_open(3));
		$first = job_questions_request(array('channel_id' => 3, 'agent' => 'claude'));
		ws_talk_questions_ask($first, array(), job_questions_round(), $code);
		$out['first'] = $code;
		$row = job_questions_request(array('channel_id' => 3, 'agent' => 'claude'));
		ws_talk_questions_ask($row, array(), job_questions_round(), $code);
		$out['waiting'] = $code;
		$GLOBALS['ready'] = false;
		$answers = job_questions_answers(array_column(ws_talk_questions_open(3), 'id'));
		$out['off'] = ws_talk_questions_send($person, $GLOBALS['channels'][3], $first['id'], $answers)['ok'];
		$out['off_open'] = count(ws_talk_questions_open(3));
		$GLOBALS['ready'] = true;
		$out['on'] = ws_talk_questions_send($person, $GLOBALS['channels'][3], $first['id'], $answers)['ok'];
		break;
}

foreach ((array) glob(JOB_QUESTIONS_DIR . '/*') as $file) {
	unlink($file);
}

if (is_dir(JOB_QUESTIONS_DIR)) {
	rmdir(JOB_QUESTIONS_DIR);
}

echo '@@RESULT@@' . json_encode($out);
