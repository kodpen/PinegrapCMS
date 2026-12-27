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
$shared = array();
$running = null;
$job = array();

function db_items($sql) { return $GLOBALS['pdo']->query(str_replace('m.id FROM', 'm.id AS id FROM', $sql))->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function db_values($sql) { return array_map("current", db_items($sql)); }
function db_q($sql, $values = array()) {
	$done = $GLOBALS['pdo']->prepare(str_replace('BINARY ', '', $sql));
	$done->execute($values);
	$GLOBALS['changed'] = $done->rowCount();

	return $done;
}
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', implode('', (array) $text['vars']), $text['string']) : $text; }
function pg_schema_has() { return true; }
function &pg_config_texts_kept() { static $kept = array(); return $kept; }
function pg_config_text($name) { return (string) db_value("SELECT value FROM config_text WHERE name = '" . e($name) . "'"); }
function pg_ai_data_block($name, $text) { return '<<<' . $name . ">>>\n" . $text . "\n<<<end " . $name . '>>>'; }
function pg_mime_type() { return ''; }
function ws_ai_test_site() { return false; }
function ws_model_running() { return $GLOBALS['running']; }
function ws_design_ai() { return true; }
function ws_channel_is_assistant_talk($channel) { return false; }
function ws_channel($id) { return in_array((int) $id, array(5, 7), true) ? array('id' => (int) $id, 'kind' => ((int) $id === 5) ? 'public' : 'private') : null; }
function ws_can_read_channel($viewer, $channel) { return !empty($viewer['member']) && is_array($channel); }
function ws_can_post_channel($viewer, $channel) { return ws_can_read_channel($viewer, $channel); }
function ws_channel_is_guest($channel) { return false; }
function ws_channel_share_open($channel) { return is_array($channel) && !empty($GLOBALS['shared'][$channel['id']]); }
function ws_thread_parent_channel($channel) { return null; }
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
$pdo->exec('CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY, flow_id INT, run_id INT, step_id INT, node_id TEXT, channel_id INT, actor_id INT, assistant TEXT, config TEXT, created_at INT DEFAULT 1, updated_at INT DEFAULT 0)');
$pdo->exec('CREATE TABLE ws_channels (id INT, agent_channel INT, kind TEXT, archived_at INT)');
$pdo->exec('CREATE TABLE config_text (name TEXT, value TEXT)');
$pdo->exec('CREATE TABLE ws_agents (id INT, kind TEXT, provider TEXT, model TEXT, door_url TEXT)');
$pdo->exec("INSERT INTO ws_agents VALUES (8, 'model', 'openai', 'm1', ''), (9, 'model', 'openai', 'm2', '')");
$pdo->exec("INSERT INTO config_text VALUES ('ws_model_tests', '{\"8\":{\"ok\":1,\"provider\":\"openai\",\"model\":\"m1\",\"base\":\"\"}}')");

require PG_FUNCTIONS_DIR . '/includes/workspace/channel_memory.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/channel_memory_search.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/assist_notes.php';

foreach (array('flow_assist_box', 'assist_areas', 'assist_deciders', 'assist_second', 'assist_list', 'assist_outside') as $file) {
	require PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php';
}

eval(str_replace(array('<?php', 'mysqli_affected_rows(db::$con)'), array('', '$GLOBALS[\'changed\']'), (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_jobs.php')));

require PG_FUNCTIONS_DIR . '/includes/workspace/assistant_memory.php';

$pdo->exec("INSERT INTO ws_channel_memory (id, channel_id, user_id, title, text, tags, pinned, project) VALUES
	(1, 0, 0, 'Style', 'GENERAL-PINNED', 'style', 1, ''),
	(2, 0, 0, 'Hours', 'GENERAL-PLAIN', '', 0, ''),
	(3, 5, 0, 'Lunch', 'CHANNEL-FIVE', 'style', 0, ''),
	(4, 0, 3, 'Mine', 'PERSON-THREE', 'style', 1, ''),
	(5, 7, 0, 'Other', 'CHANNEL-SEVEN', 'style', 1, ''),
	(6, 5, 0, 'Working notes', '- OWN-NOTE', 'working-notes," . ws_assist_notes_key(2, 'n1') . "', 0, ''),
	(7, 5, 0, 'Working notes of another box', '- OTHER-NOTE', 'working-notes,notes-000000000000', 0, '')");

$actor = array('id' => 3, 'member' => true, 'role' => 1);
$row = array('id' => 40, 'channel_id' => 5, 'assist_job_id' => 0, 'note_text' => '');
$box = function ($kind, $more = array()) {
	$config = array('memory' => $more + array('kind' => $kind), 'channel_id' => 5, 'notes' => true);
	$GLOBALS['pdo']->exec("INSERT INTO ws_assist_jobs (flow_id, node_id, channel_id, actor_id, config) VALUES (2, 'n1', 5, 3, '" . e(json_encode($config)) . "')");
	$GLOBALS['row']['assist_job_id'] = (int) $GLOBALS['pdo']->lastInsertId();
	$GLOBALS['job'] = ws_assist_job($GLOBALS['row']['assist_job_id']);
};
// Which texts reached the job, and what it may read by number.
$given = function ($by = 'ai', $more = array()) use (&$row, $actor) {
	$memory = ws_assist_memory_given($more + $row, $GLOBALS['job'], $actor, $by);
	preg_match_all('/[A-Z]+-[A-Z]+/', $memory['text'], $texts);
	$opens = array();

	foreach (range(1, 7) as $id) {
		$read = ws_assistant_memory_run($actor, ws_assistant_memory_place($more + $row, $actor, $by !== 'ai'), array('id' => $id));

		if (isset($read['id'])) {
			$opens[] = $read['id'];
		}
	}

	return array('texts' => $texts[0], 'ids' => $memory['ids'], 'cut' => $memory['cut'], 'rule' => $memory['rule'], 'text' => $memory['text'], 'opens' => $opens,
		'brief' => ws_assist_brief('Ada', 'Do it.', $memory, '2026-12-27', 'English'));
};
$out = array();

$box('general');
$out['general'] = $given();
$out['general_claude'] = $given('claude');
$out['general_app'] = $given('app');
$out['second'] = $given('ai', array('note_text' => ws_assist_second_note(array(1))));

// Shared after the flow was made, then taken back.
foreach (array('general' => array(), 'selected' => array('ids' => array(1, 3, 5)), 'one' => array('ids' => array(1)), 'tag' => array('tag' => 'style'), 'none' => array()) as $kind => $more) {
	$box($kind, $more);
	$shared = array();
	$out[$kind . '_team'] = $given();
	$shared = array(5 => true);
	$out[$kind . '_shared'] = $given();
	$out[$kind . '_shared_app'] = $given('app');
	$shared = array();
	$out[$kind . '_again'] = $given();
}

// Another channel's share says nothing of this one.
$box('general');
$shared = array(7 => true);
$out['general_other_shared'] = $given();
$shared = array();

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

// A working note makes the job know words from outside unless a job of its
// box vouches for it: kept in the channel's memory, or with the box.
$notes = function ($text, $by, $kept = false) use ($box, $given, $pdo) {
	$pdo->exec("DELETE FROM ws_assist_jobs");
	$pdo->exec("UPDATE ws_channel_memory SET text = '" . e($kept ? '' : $text) . "' WHERE id = 6");
	$box('none');
	$writer = (int) $GLOBALS['job']['id'];

	if ($kept) {
		ws_assist_notes_keep($GLOBALS['job'], ws_assist_notes_line(substr($text, 2)));
	}

	foreach ($by as $note) {
		ws_assist_notes_vouch($writer, $note);
	}

	$box('none');
	$told = $given()['text'];
	$now = json_decode(ws_assist_job($GLOBALS['job']['id'])['config'], true);

	return array('told' => (strpos($told, 'FIRST-NOTE') !== false), 'marked' => !empty($now['outside_words']));
};
$out['notes'] = array(
	'nobody'      => $notes('- FIRST-NOTE', array()),
	'vouched'     => $notes('- FIRST-NOTE', array(' FIRST-NOTE ')),
	'one of two'  => $notes("- FIRST-NOTE\n- typed by hand", array('FIRST-NOTE')),
	'both'        => $notes("- FIRST-NOTE\n- typed by hand", array('typed  by hand', 'FIRST-NOTE')),
	'box'         => $notes('- FIRST-NOTE', array(), true),
	'box vouched' => $notes('- FIRST-NOTE', array('FIRST-NOTE'), true),
	'none'        => $notes('', array()),
);


// A record an application wrote with no person's press marks the job that is
// given it; a person's does not.
$app = function ($id, $kind, $more = array()) use ($box, $given, $pdo) {
	$pdo->exec("UPDATE ws_channel_memory SET updated_by_kind = 'user', text = CASE WHEN id = 6 THEN '' ELSE text END");
	$pdo->exec("UPDATE ws_channel_memory SET updated_by_kind = 'app' WHERE id = " . (int) $id);
	$box($kind, $more);
	$given();

	return !empty(json_decode(ws_assist_job($GLOBALS['job']['id'])['config'], true)['outside_words']);
};
$out['app'] = array(
	'nobody'           => $app(0, 'general'),
	'general'          => $app(2, 'general'),
	'channel'          => $app(3, 'general'),
	'another channel'  => $app(5, 'general'),
	'a person'         => $app(4, 'general'),
	'another box'      => $app(7, 'general'),
	'its own notes'    => $app(6, 'general'),
	'chosen'           => $app(3, 'one', array('ids' => array(3))),
	'not chosen'       => $app(2, 'one', array('ids' => array(3))),
	'no memory'        => $app(2, 'none'),
);
print json_encode($out);
