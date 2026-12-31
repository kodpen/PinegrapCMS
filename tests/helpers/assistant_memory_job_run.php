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

// As the column's collation compares: accents left aside.
$pdo = pg_test_sqlite(array('FIND_IN_SET' => function ($one, $list) {
	return in_array(str_replace('ü', 'u', $one), explode(',', str_replace('ü', 'u', $list)), true) ? 1 : 0;
}));
$running = null;
$changed = 0;
$graph = array('nodes' => array(), 'edges' => array());
$context = array('flow_name' => 'Flow', 'channel_id' => 0);
$asked = array();
$waits = array();
$job = array();

function db_items($sql) { return $GLOBALS['pdo']->query(str_replace('m.id FROM', 'm.id AS id FROM', $sql))->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function db($sql) { $GLOBALS['changed'] = $GLOBALS['pdo']->exec($sql); }
function db_q($sql, $values) { $done = $GLOBALS['pdo']->prepare(str_replace('BINARY ', '', $sql)); $done->execute($values); $GLOBALS['changed'] = $done->rowCount(); return $done; }
function db_values($sql) { return array_map("current", db_items($sql)); }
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
function ws_can_read_channel($viewer, $channel) { return !empty($viewer['member']) && is_array($channel) && empty($GLOBALS['unread'][$channel['id']]); }
function ws_can_post_channel($viewer, $channel) { return ws_can_read_channel($viewer, $channel); }
function ws_channel_is_guest($channel) { return false; }
function ws_shares_ready() { return true; }
function ws_thread_parent_channel($channel) { return (is_array($channel) && ((int) $channel['id'] === 9)) ? ws_channel(5) : null; }
function ws_ai_channel_allowed($channel) { return empty($GLOBALS['closed'][$channel['id']]); }
function ws_ai_loop_channel_allowed($channel) { return ws_ai_channel_allowed($channel); }
function ws_flow_run($id) { return array('id' => (int) $id, 'flow_id' => 2); }
function ws_flow($id) { return null; }
function ws_flow_run_graph($run) { return $GLOBALS['graph']; }
function ws_flow_run_context($run) { return $GLOBALS['context']; }
function ws_flow_graph_box_name($graph, $node) { return (string) $node['id']; }
function ws_flow_box_names($nodes) { return array(); }
function ws_flow_box_name($node) { return (string) $node['id']; }
function ws_change_viewer_for_id($id) { return $GLOBALS['actor']; }
function ws_notify($id, $kind, $data) {}
function ws_approval_create($viewer, $channel, $data) { $GLOBALS['asked'][] = array('channel' => (int) $channel['id']) + $data; return array('ok' => true, 'error' => '', 'approval_id' => 77, 'message_id' => 88); }
function ws_flow_approval_wait($step, $approval_id, $text, $data) { $GLOBALS['waits'][] = $data; }
define('WS_MESSAGE_MAX', 8000);
// Functions of a file that is not loaded whole, their connection's own
// calls answered by the rows above.
function load_source($code) { eval(preg_replace('/^ *require_once.*\/(frame|assist_advisor|change_open|report_ai|ai_draft_reads)\.php.*$/m', '', str_replace('mysqli_affected_rows(db::$con)', '$GLOBALS[\'changed\']', $code))); }
function load_functions($file, $names)
{
	$code = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file));

	foreach ($names as $name) {
		preg_match('/^function ' . $name . '\(.*?^}/ms', $code, $found);
		load_source($found[0]);
	}
}
load_functions('guests.php', array('ws_channel_share_open'));
load_functions('flows.php', array('ws_flow_problem'));
load_functions('flow_runs.php', array('ws_flow_effect_approved_id', 'ws_flow_step_let_out'));
// Who reads an answer: the real functions, their files' other loads left out.
function ws_ai_draft_reads_window($row) { return false; }
function ws_guests_ready() { return true; }
function ws_channel_is_thread($channel) { return $channel['kind'] === 'thread'; }
load_functions('report_ai.php', array('ws_report_ai_request_channel'));
load_functions('change_open.php', array('ws_change_told_channel', 'ws_change_channel_outsider'));
load_functions('access.php', array('ws_answer_draws_on', 'ws_viewer_answers_others'));
load_source(substr((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php'), 5));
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
$pdo->exec('CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY, flow_id INT, run_id INT DEFAULT 1, step_id INT, node_id TEXT, channel_id INT, actor_id INT, assistant TEXT DEFAULT \'ai\', config TEXT, log TEXT DEFAULT \'\', created_at INT DEFAULT 1, updated_at INT DEFAULT 0)');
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

foreach (array('flow_assist_box', 'assist_areas', 'assist_deciders', 'assist_second', 'assist_list', 'assist_told', 'assist_outside', 'flow_variables') as $file) {
	require PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php';
}

load_source(substr((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_advisor.php'), 5));
load_source(substr((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_jobs.php'), 5));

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

	foreach (range(1, 8) as $id) {
		$read = ws_assistant_memory_run($actor, ws_assistant_memory_place($more + $row, $actor, $by !== 'ai'), array('id' => $id));

		if (isset($read['id'])) {
			$opens[] = $read['id'];
		}
	}

	return array('held' => $memory['held'], 'texts' => $texts[0], 'ids' => $memory['ids'], 'cut' => $memory['cut'], 'rule' => $memory['rule'], 'text' => $memory['text'], 'opens' => $opens, 'left' => $memory['left'], 'unlooked' => $memory['unlooked'] ?? null,
		'of' => json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = " . (int) $GLOBALS['job']['id']), true)['memory_of'] ?? array(),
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
// The channels the job's other readings draw on.
$draws = function ($more = array()) {
	$asker = ws_ai_asker($more + array('id' => 40, 'assist_job_id' => (int) $GLOBALS['job']['id'], 'channel_id' => (int) $GLOBALS['job']['channel_id'], 'agent' => 'ai', 'requested_by' => 3), $GLOBALS['actor']);

	return array_values(array_filter(array(5, 6, 7, 9), function ($id) use ($asker) {
		return ws_answer_draws_on($asker['answers_in'], ws_channel($id));
	}));
};
$node = function ($id, $kind, $config = array()) {
	return array('id' => $id, 'kind' => $kind, 'config' => $config);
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

// A share made after this process asked, and before a job starts.
$out['asked_again'] = array(ws_channel_share_open(ws_channel(5)));
$share(5, true);
$out['asked_again'][] = ws_channel_share_open(ws_channel(5));
$box('general');
$given();
$out['asked_again'][] = ws_channel_share_open(ws_channel(5));
$share(5, false);

// The channels the flow writes the job's outputs into count as its own.
$assist = $node('n1', 'assist', array('assistant' => 'ai', 'memory' => array('kind' => 'selected', 'ids' => array(1, 3, 8)), 'channel_id' => 5, 'notes' => true));
$graphs = array(
	'reads_nothing' => array($node('p', 'post', array('channel_id' => 7, 'body' => 'Good morning')), $node('m', 'email', array('body' => '{{node.n1.report}}')), $node('h', 'webhook', array('text' => '{{node.n1.report}}'))),
	'same'     => array($node('p', 'post', array('channel_id' => 5, 'body' => '{{node.n1.report}}')), $node('d', 'post', array('channel_id' => 9, 'body' => '{{node.n1.report|none}}'))),
	'private'  => array($node('p', 'post', array('channel_id' => 7, 'body' => '{{node.n1.report}}'))),
	'public'   => array($node('p', 'checkin', array('channel_id' => 6, 'question' => '{{node.n1.title}}'))),
	'team'     => array($node('p', 'task_open', array('channel_id' => 0, 'title' => '{{node.n1.title}}'))),
	'value'    => array($node('p', 'post', array('channel_id' => 7, 'body' => '{{node.v.value}}')), $node('v', 'value', array('a' => '{{node.n1.report}}'))),
	'variable' => array($node('p', 'approval', array('channel_id' => 7, 'text' => '{{var.last}}')), $node('s', 'set_variable', array('name' => 'last', 'value' => '{{node.n1.report}}'))),
	'joined'   => array($node('p', 'post', array('channel_id' => -1, 'body' => '{{node.n1.report}}'))),
	'home'     => array($node('p', 'task', array('title' => '{{node.n1.title}}'))),
);
$context = array('flow_name' => 'Flow', 'channel_id' => 7, 'join_channel_id' => 7);

foreach ($graphs as $name => $nodes) {
	$graph = array('nodes' => array_merge(array($assist), $nodes), 'edges' => array());

	foreach (array('selected' => array('ids' => array(1, 3, 8)), 'general' => array()) as $kind => $more) {
		$box($kind, $more);
		$out['to_' . $name . '_' . $kind] = $given();
	}

	$out['draws_' . $name] = $draws();

	$out['warned_' . $name] = ws_assist_memory_warnings(3, $graph, 7);
	$share(7, true);
	$out['to_' . $name . '_guest'] = $given();
	$out['draws_' . $name . '_guest'] = $draws();
	$share(7, false);
}

// A note its box kept to itself is read where the channel its job reported to,
// and the memory that job read, may be: 5 reads channel 5's, 7 is private.
foreach (array('own' => array(5, array(0, 5)), 'moved' => array(7, array(7))) as $from => $wrote) {
	db("INSERT INTO ws_assist_jobs (flow_id, node_id, channel_id, actor_id, config) VALUES (2, 'n1', " . $wrote[0] . ", 3, '" . e(json_encode(array('kept_notes' => array('KEPT-NOTE'), 'memory_of' => $wrote[1], 'read' => array()))) . "')");

	foreach (array('same', 'public') as $name) {
		$graph = array('nodes' => array_merge(array($assist), $graphs[$name]), 'edges' => array());
		$box('none');
		$out['kept_' . $from . '_' . $name] = $given();
	}

	db("DELETE FROM ws_assist_jobs WHERE config LIKE '%kept_notes%'");
}

// A request that is no job's is answered in one place, as before.
$job = array('id' => 0, 'channel_id' => 5);
$out['place_of_a_request'] = array(ws_ai_answer_place(array('id' => 40, 'channel_id' => 5, 'agent' => 'claude')), ws_ai_answer_place(array('id' => 40, 'channel_id' => 9, 'agent' => 'ai')));
$out['held_guest'] = $out['to_private_guest']['held'];
$out['held_place'] = $out['to_private_general']['held'];
$out['held_same'] = $out['to_same_general']['held'];
$graph = array('nodes' => array(array('config' => array('memory' => array('kind' => 'tag', 'tag' => 'style')) + $assist['config']) + $assist), 'edges' => array());
$out['warned_tag'] = ws_assist_memory_warnings(3, $graph, 0);
$graph['nodes'][0]['config']['memory'] = array('kind' => 'general');
$out['warned_general'] = ws_assist_memory_warnings(3, $graph, 0);
$graph['nodes'][0]['config']['memory'] = array('kind' => 'selected', 'ids' => array(1, 3, 5, 8));
$closed = array(6 => true);
$out['warned_closed'] = ws_assist_memory_warnings(3, $graph, 0);
$closed = array();

// A share made while a run is under way: the job read the general memory,
// then a guest is let into the channel its text is written in.
$post = $node('p', 'post', array('channel_id' => 6, 'body' => '{{node.n1.report}}'));
$graph = array('nodes' => array($assist, $post), 'edges' => array());
$run = array('id' => 1, 'flow_id' => 2);
$hold = function ($text, $step = array(), $box = null) use (&$graph, $run, $actor, $post) {
	$GLOBALS['asked'] = $GLOBALS['waits'] = array();

	return array('waits' => ws_assist_post_hold($run, $step, $box ?? $post, $graph, $actor, array('body' => $text)), 'asked' => $GLOBALS['asked'], 'kept' => $GLOBALS['waits']);
};
db('DELETE FROM ws_assist_jobs');
$box('general');
$out['run_read'] = $given();
$out['hold_team'] = $hold('SAID');
$share(6, true);
$out['hold_shared'] = $hold('SAID');
$step = array('effect' => 'approved:77', 'result' => json_encode(array('text' => '', 'data' => $out['hold_shared']['kept'][0] ?? array())));
$out['hold_let_out'] = $hold('SAID', $step);
$out['hold_other_text'] = $hold('SAID MORE', $step);
$out['hold_unasked'] = $hold('SAID', array('effect' => '') + $step);
$out['hold_email'] = $hold('SAID', array(), $node('p', 'email', array('body' => '{{node.n1.report}}')));
$graph['nodes'][1]['config']['body'] = 'Hello';
$out['hold_own_words'] = $hold('Hello');
$graph['nodes'][1] = $post;
$share(5, true);
$out['hold_both_shared'] = $hold('SAID');
$share(5, false);
$share(6, false);
$out['hold_share_ended'] = $hold('SAID');
// A channel joined after the job had read its report channel's messages.
$graph['nodes'][1] = $node('p', 'post', array('channel_id' => -1, 'body' => '{{node.n1.report}}'));
$context = array('flow_name' => 'Flow', 'channel_id' => 0);
foreach (array('' => 'other', '_orders' => 'orders:read') as $name => $read) {
	db('DELETE FROM ws_assist_jobs');
	$box('none');
	$place = ws_ai_answer_place(array('assist_job_id' => $job['id'], 'channel_id' => 5));
	ws_assist_memory_note((int) $job['id'], ws_assist_reads_of(array($read), $place));
	$context['join_channel_id'] = 7;
	$out['hold_joined' . $name] = $hold('SAID', array(), $graph['nodes'][1]);
	unset($context['join_channel_id']);

	if ($name === '') {
		$out['joined_of'] = json_decode((string) db_value('SELECT config FROM ws_assist_jobs'), true)['memory_of'] ?? array();
	}
}
$graph['nodes'][1] = $post;
// A loop of more jobs than are looked at of earlier runs, the first of which
// read the report channel's memory.
db('DELETE FROM ws_assist_jobs');
$box('none');
ws_assist_memory_note((int) $job['id'], array(5));
for ($i = 0; $i <= WS_ASSIST_READ_JOBS; $i++) {
	$box('none');
}
$out['hold_loop'] = $hold('SAID');
db('DELETE FROM ws_assist_jobs WHERE id <> ' . (int) $job['id']);
// A job that does not say what it read, and one that read nothing.
db("UPDATE ws_assist_jobs SET config = '{}', log = '{\"kind\":\"memory_read\"}'");
$out['hold_unknown'] = $hold('SAID');
db("UPDATE ws_assist_jobs SET log = ''");
$out['hold_nothing_read'] = $hold('SAID');
// One whose chosen record was left out, so that nothing was handed to it.
db('DELETE FROM ws_assist_jobs');
$box('one', array('ids' => array(5), 'notes' => false));
$out['given_nothing'] = $given();
db("UPDATE ws_assist_jobs SET log = '{\"kind\":\"memory_read\"}'");
$out['hold_given_nothing'] = $hold('SAID');
$graph = array('nodes' => array(), 'edges' => array());
$box('general');
$context = array('flow_name' => 'Flow', 'channel_id' => 0);

$running = array('id' => 8);
$out['model_passed'] = $given();
$running = array('id' => 9);
$out['model_untested'] = $given();
$running = null;

// A tag many newer records carry that the person may not read, or that only
// look like it: they take no place of the older ones the person reads. Then
// more readable ones than one job is handed.
$tagged = function ($count, $channel_id, $tag, $text) use ($pdo) {
	$pdo->beginTransaction();

	for ($i = 0; $i < $count; $i++) {
		$pdo->exec("INSERT INTO ws_channel_memory (channel_id, user_id, title, text, tags, pinned, project, updated_at) VALUES (" . $channel_id . ", 0, 'T', '" . $text . "', 'other, " . $tag . "', 0, '', 50)");
	}

	$pdo->commit();
};
$unread = array(7 => true);
$pdo->exec("INSERT INTO ws_channel_memory (id, channel_id, user_id, title, text, tags, pinned, project, updated_at) VALUES
	(10, 6, 0, 'Old', 'TAGGED-OLD', 'ürün', 0, '', 5), (11, 6, 0, 'Pinned', 'TAGGED-PINNED', 'ürün', 1, '', 4), (12, 0, 0, 'General', 'TAGGED-GENERAL', 'ürün', 0, '', 3), (13, 6, 0, 'Over', 'TAGGED-EXPIRED', 'ürün', 0, '', 60)");
$pdo->exec('UPDATE ws_channel_memory SET expires_at = 7 WHERE id IN (6, 13)');
$of_tag = function () use ($box, $given) {
	$box('tag', array('tag' => 'ürün'));

	return array_intersect_key($given(), array('texts' => 1, 'ids' => 1, 'cut' => 1, 'left' => 1, 'unlooked' => 1, 'brief' => 1));
};
$tagged(201, 7, 'ürün', 'x');
$out['tag_past_closed'] = $of_tag();
$tagged(201, 0, 'urun', 'x');
$out['tag_past_alike'] = $of_tag();
$tagged(197, 6, 'ürün', 'x');
$out['tag_most'] = $of_tag();
$tagged(1, 6, 'ürün', 'x');
$out['tag_over'] = $of_tag();

// Newer records the person reads and a reader of the answer may not, of
// another private channel, of the report channel, of a channel the assistant
// is not let into, of any but the one a guest reads: they take no place.
$older = "INSERT INTO ws_channel_memory (id, channel_id, user_id, title, text, tags, pinned, project, updated_at) VALUES
	(10, 6, 0, 'Old', 'TAGGED-OLD', 'ürün', 0, '', 5), (11, 6, 0, 'Pinned', 'TAGGED-PINNED', 'ürün', 1, '', 4), (12, 0, 0, 'General', 'TAGGED-GENERAL', 'ürün', 0, '', 3), (14, 5, 0, 'Own', 'TAGGED-OWN', 'ürün', 0, '', 2)";
$fresh = function () use ($pdo, $older) {
	$pdo->exec('DELETE FROM ws_channel_memory WHERE id > 8');
	$pdo->exec($older);
};
$unread = array();
$fresh();
$tagged(201, 7, 'ürün', 'x');
$out['tag_past_readers'] = $of_tag();
$out['tag_past_readers_app'] = array_intersect_key($given('app'), array('ids' => 1, 'left' => 1));
$unread = array(7 => true);
$out['tag_past_person'] = $of_tag();
$unread = array();
$graph = array('nodes' => array(array('config' => array('memory' => array('kind' => 'tag', 'tag' => 'ürün')) + $assist['config']) + $assist, $post), 'edges' => array());
$fresh();
$tagged(201, 5, 'ürün', 'x');
$out['tag_past_report'] = $of_tag();
$out['tag_warned'] = array_column(ws_assist_memory_warnings(3, $graph, 0), 'code');
$graph = array('nodes' => array(), 'edges' => array());
$fresh();
$tagged(201, 0, 'ürün', 'x');
$share(5, true);
$out['tag_past_guest'] = $of_tag();
$share(5, false);
$fresh();
$pdo->exec('UPDATE ws_channel_memory SET channel_id = 0 WHERE id IN (10, 11)');
$tagged(201, 6, 'ürün', 'x');
$closed = array(6 => true);
$out['tag_past_assistant'] = $of_tag();
$closed = array();

// A tag of more records than one run looks at: those left out hide none of
// those handed over, and what was not looked at is said.
$fresh();
$tagged(10001, 7, 'ürün', 'x');
$out['tag_many_left'] = $of_tag();
$fresh();
$tagged(10001, 6, 'urun', 'x');
$out['tag_many_alike'] = $of_tag();
$fresh();
$tagged(9996, 6, 'urun', 'x');
$out['tag_many_seen'] = $of_tag();
$pdo->exec("DELETE FROM ws_channel_memory WHERE id > 8");
$pdo->exec('UPDATE ws_channel_memory SET expires_at = 0 WHERE id = 6');
$unread = array();
$box('general');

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
