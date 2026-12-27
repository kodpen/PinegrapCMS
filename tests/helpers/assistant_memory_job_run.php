<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what a flow's assistant job is given of the memory over rows held in
 * SQLite: the real builder, gate, box settings, working notes and the real
 * answer on a model assistant's test, with stand-ins for channels and
 * people. Prints each case's result as JSON.
 *
 * Not a test file: tests/assistant_memory_job_test.php runs it as a process
 * of its own, because it declares its own database helpers.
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

define('PG_TEST_RUNNER', true);
define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

require __DIR__ . '/sqlite.php';

$pdo = pg_test_sqlite(array('FIND_IN_SET' => function ($one, $list) {
	return in_array($one, explode(',', $list), true) ? 1 : 0;
}));
$running = null;
$job = array();

function db_items($sql) { return $GLOBALS['pdo']->query(str_replace('m.id FROM', 'm.id AS id FROM', $sql))->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function db($sql) { $GLOBALS['pdo']->exec($sql); }
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', implode(' | ', (array) $text['vars']), $text['string']) : $text; }
function pg_schema_has() { return true; }
function &pg_config_texts_kept() { static $kept = array(); return $kept; }
function pg_config_text($name) { return (string) db_value("SELECT value FROM config_text WHERE name = '" . e($name) . "'"); }
function pg_ai_data_block($name, $text) { return '<<<' . $name . ">>>\n" . $text . "\n<<<end " . $name . '>>>'; }
function pg_mime_type() { return ''; }
function ws_ai_test_site() { return false; }
function ws_model_running() { return $GLOBALS['running']; }
function ws_design_ai() { return true; }
function ws_channel_is_assistant_talk($channel) { return false; }
function ws_channel($id) { $kinds = array(5 => 'private', 6 => 'public', 7 => 'private', 9 => 'thread'); return isset($kinds[(int) $id]) ? array('id' => (int) $id, 'name' => 'c' . (int) $id, 'kind' => $kinds[(int) $id]) : null; }
function ws_can_read_channel($viewer, $channel) { return !empty($viewer['member']) && is_array($channel); }
function ws_can_post_channel($viewer, $channel) { return ws_can_read_channel($viewer, $channel); }
function ws_channel_is_guest($channel) { return false; }
function ws_shares_ready() { return true; }
function ws_thread_parent_channel($channel) { return (is_array($channel) && ((int) $channel['id'] === 9)) ? ws_channel(5) : null; }
function ws_ai_channel_allowed($channel) { return empty($GLOBALS['closed'][$channel['id']]); }
function ws_ai_loop_channel_allowed($channel) { return ws_ai_channel_allowed($channel); }
function ws_flow_box_names($nodes) { return array(); }
function ws_flow_box_name($node) { return (string) $node['id']; }
function ws_change_viewer_for_id($id) { return $GLOBALS['actor']; }
// Functions of a file that is not loaded whole.
function load_functions($file, $names)
{
	$code = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file));

	foreach ($names as $name) {
		preg_match('/^function ' . $name . '\(.*?^}/ms', $code, $found);
		eval($found[0]);
	}
}
load_functions('guests.php', array('ws_channel_share_open'));
load_functions('flows.php', array('ws_flow_problem'));
function ws_agent_channel_ready() { return true; }
function ws_agent_channel_is($channel) { return false; }
function ws_person_key($id) { return (string) $id; }
function ws_user_may_use_assistants($id) { return true; }
function ws_ai_reads_rows_fit($answer) { return $answer; }
function ws_flow_lines($text) { return trim((string) $text); }
function ws_flow_line($text) { return trim((string) $text); }
function ws_person_name($id) { return 'Ada'; }
function ws_app_sender($id) { return array('name' => 'App'); }

$pdo->exec('CREATE TABLE ws_channel_memory (id INTEGER PRIMARY KEY, channel_id INT, user_id INT, title TEXT, text TEXT, tags TEXT, pinned INT, project TEXT, expires_at INT DEFAULT 0,
	written_via TEXT DEFAULT \'\', author_kind TEXT DEFAULT \'user\', author_id INT DEFAULT 3, updated_by_kind TEXT DEFAULT \'user\', updated_by_id INT DEFAULT 3, created_at INT DEFAULT 1, updated_at INT DEFAULT 1)');
$pdo->exec('CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY, flow_id INT, node_id TEXT, channel_id INT, actor_id INT, config TEXT, assistant TEXT DEFAULT \'ai\')');
$pdo->exec('CREATE TABLE ws_guests (id INTEGER PRIMARY KEY, channel_id INT, ended_at INT DEFAULT 0)');
$pdo->exec('CREATE TABLE short_links (ws_guest_id INT, destination_type TEXT, expires_at INT DEFAULT 0)');
$pdo->exec('CREATE TABLE ws_channels (id INT, agent_channel INT, kind TEXT, archived_at INT)');
$pdo->exec('CREATE TABLE config_text (name TEXT, value TEXT)');
$pdo->exec('CREATE TABLE ws_agents (id INT, kind TEXT, provider TEXT, model TEXT, door_url TEXT)');
$pdo->exec("INSERT INTO ws_agents VALUES (8, 'model', 'openai', 'm1', ''), (9, 'model', 'openai', 'm2', '')");
$pdo->exec("INSERT INTO config_text VALUES ('ws_model_tests', '{\"8\":{\"ok\":1,\"provider\":\"openai\",\"model\":\"m1\",\"base\":\"\"}}')");

require PG_FUNCTIONS_DIR . '/includes/workspace/channel_memory.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/channel_memory_search.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/assist_notes.php';

foreach (array('flow_assist_box', 'assist_areas', 'assist_deciders', 'assist_second', 'assist_list', 'assist_outside', 'assist_jobs') as $file) {
	require PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php';
}

require PG_FUNCTIONS_DIR . '/includes/workspace/assistant_memory.php';

$pdo->exec("INSERT INTO ws_channel_memory (id, channel_id, user_id, title, text, tags, pinned, project) VALUES
	(1, 0, 0, 'Style', 'GENERAL-PINNED', 'style', 1, ''),
	(2, 0, 0, 'Hours', 'GENERAL-PLAIN', '', 0, ''),
	(3, 5, 0, 'Lunch', 'CHANNEL-FIVE', 'style', 0, ''),
	(4, 0, 3, 'Mine', 'PERSON-THREE', 'style', 1, ''),
	(5, 7, 0, 'Other', 'CHANNEL-SEVEN', 'style', 1, ''),
	(6, 5, 0, 'Working notes', '- OWN-NOTE', 'working-notes," . ws_assist_notes_key(2, 'n1') . "', 0, ''),
	(7, 5, 0, 'Working notes of another box', '- OTHER-NOTE', 'working-notes,notes-000000000000', 0, ''),
	(8, 6, 0, 'Open', 'CHANNEL-SIX', 'style', 0, '')");

$actor = array('id' => 3, 'member' => true, 'role' => 1);
$row = array('id' => 40, 'channel_id' => 5, 'assist_job_id' => 0, 'note_text' => '');
$box = function ($kind, $more = array(), $channel_id = 5) {
	$config = array('memory' => $more + array('kind' => $kind), 'channel_id' => $channel_id, 'notes' => true);
	$GLOBALS['pdo']->exec("INSERT INTO ws_assist_jobs (flow_id, node_id, channel_id, actor_id, config) VALUES (2, 'n1', " . (int) $channel_id . ", 3, '" . e(json_encode($config)) . "')");
	$GLOBALS['row']['assist_job_id'] = (int) $GLOBALS['pdo']->lastInsertId();
	$GLOBALS['job'] = ws_assist_job($GLOBALS['row']['assist_job_id']);
};
// Which texts reached the job, and what it may read by number.
$given = function ($by = 'ai', $more = array()) use (&$row, $actor) {
	$memory = ws_assist_memory_given($more + $row, $GLOBALS['job'], $actor, $by);
	preg_match_all('/[A-Z]+-[A-Z]+/', $memory['text'], $texts);
	$opens = array();

	foreach (range(1, 8) as $id) {
		$read = ws_assistant_memory_run($actor, ws_assistant_memory_place($more + $row, $actor, $by !== 'ai'), array('id' => $id));

		if (isset($read['id'])) {
			$opens[] = $read['id'];
		}
	}

	return array('texts' => $texts[0], 'ids' => $memory['ids'], 'cut' => $memory['cut'], 'rule' => $memory['rule'], 'text' => $memory['text'], 'opens' => $opens, 'left' => $memory['left'],
		'brief' => ws_assist_brief('Ada', 'Do it.', $memory, '2026-12-27', 'English'));
};
// A channel shared with a guest, or no longer.
$share = function ($channel_id, $open) {
	db('UPDATE ws_guests SET ended_at = 1 WHERE channel_id = ' . (int) $channel_id);

	if ($open) {
		db('INSERT INTO ws_guests (channel_id) VALUES (' . (int) $channel_id . ')');
		db("INSERT INTO short_links (ws_guest_id, destination_type) VALUES (" . (int) $GLOBALS['pdo']->lastInsertId() . ", 'workspace_guest')");
	}
};
$out = array();

$box('general');
$out['general'] = $given();
$out['general_claude'] = $given('claude');
$out['general_app'] = $given('app');
$out['second'] = $given('ai', array('note_text' => ws_assist_second_note(array(1))));

// Shared after the flow was made, then taken back.
foreach (array('general' => array(), 'selected' => array('ids' => array(1, 3, 5, 8)), 'one' => array('ids' => array(1)), 'tag' => array('tag' => 'style'), 'none' => array()) as $kind => $more) {
	$box($kind, $more);
	$out[$kind . '_team'] = $given();
	$share(5, true);
	$out[$kind . '_shared'] = $given();
	$out[$kind . '_shared_app'] = $given('app');
	$share(5, false);
	$out[$kind . '_again'] = $given();
}

// Another channel's share says nothing of this one.
$box('general');
$share(7, true);
$out['general_other_shared'] = $given();
$share(7, false);

// A public channel's record where the assistant is not let into the channel.
$closed = array(6 => true);
$box('selected', array('ids' => array(1, 8)));
$out['closed'] = $given();
$closed = array();

// Reported in a discussion of the channel.
$box('selected', array('ids' => array(1, 3, 5, 8)), 9);
$out['selected_talk'] = $given();

// A share made after this process asked, and before a job starts.
$out['asked_again'] = array(ws_channel_share_open(ws_channel(5)));
$share(5, true);
$out['asked_again'][] = ws_channel_share_open(ws_channel(5));
$box('general');
$given();
$out['asked_again'][] = ws_channel_share_open(ws_channel(5));
$share(5, false);

// What the canvas is told.
$warned = function ($memory) {
	return ws_assist_memory_warnings(3, array('nodes' => array(array('id' => 'n1', 'kind' => 'assist', 'config' => array('assistant' => 'ai', 'memory' => $memory, 'channel_id' => 5)))));
};
$closed = array(6 => true);
ws_channel_share_open(null, true);
$out['warned_selected'] = $warned(array('kind' => 'selected', 'ids' => array(1, 3, 5, 8)));
$closed = array();
$out['warned_none'] = $warned(array('kind' => 'selected', 'ids' => array(1, 3, 8)));
$out['warned_tag'] = $warned(array('kind' => 'tag', 'tag' => 'style'));
$out['warned_general'] = $warned(array('kind' => 'general'));

$running = array('id' => 8);
$out['model_passed'] = $given();
$running = array('id' => 9);
$out['model_untested'] = $given();
$running = null;

// More than is handed over whole: the index holds the rest.
for ($i = 20; $i < 30; $i++) {
	$pdo->exec("INSERT INTO ws_channel_memory (id, channel_id, user_id, title, text, tags, pinned, project) VALUES (" . $i . ", 0, 0, 'Long " . $i . "', '" . str_repeat('x', 1900) . "', '', 0, '')");
}

$out['long'] = array_diff_key($given(), array('brief' => 1));
$out['long_app'] = array_diff_key($given('app'), array('brief' => 1));

print json_encode($out);
