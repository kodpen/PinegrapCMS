<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a removed Site keeper leaves (site_keeper_removed.php): who
 * reads it and how long, what the file leaves out, the notebook kept for a
 * new keeper, and what is deleted after 30 days.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/site_keeper_notebook_run.php');

/**
 * Runs $script beside a keeper with the duties `orders` and `blog`, set up at
 * the second 1000. remove() removes it, another() sets up the next one, run()
 * writes an ended run of a duty with its record, request and change.
 *
 * @param string $script fills $out
 * @return mixed $out, null where PHP cannot be started again
 */
function site_keeper_removed_test_run($script)
{
	return site_keeper_notebook_run(<<<'PHP'
foreach (array('created_at INTEGER DEFAULT 0', 'started_at INTEGER DEFAULT 0', 'updated_at INTEGER DEFAULT 0', "status TEXT DEFAULT 'done'", "outcome TEXT DEFAULT ''", "mode TEXT DEFAULT 'single'", 'trial INTEGER DEFAULT 0', "error TEXT DEFAULT ''", "summary TEXT DEFAULT ''", 'tokens_in INTEGER DEFAULT 0', 'tokens_out INTEGER DEFAULT 0', 'proposed INTEGER DEFAULT 0') as $column) { $pdo->exec("ALTER TABLE ws_assist_jobs ADD COLUMN " . $column); }
$pdo->exec("CREATE TABLE ws_assist_items (id INTEGER PRIMARY KEY AUTOINCREMENT, job_id INTEGER, position INTEGER DEFAULT 1, record_type TEXT, record_id INTEGER, title TEXT, status TEXT DEFAULT 'done', tokens INTEGER DEFAULT 0, question TEXT, answer TEXT, note TEXT)");
$pdo->exec("CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY AUTOINCREMENT, assist_job_id INTEGER DEFAULT 0, message_id INTEGER DEFAULT 0, agent TEXT, status TEXT DEFAULT 'answered', note_text TEXT, note_reply TEXT, ai_state TEXT, error TEXT, created_at INTEGER)");
$pdo->exec("CREATE TABLE ws_flows (id INTEGER PRIMARY KEY AUTOINCREMENT, owner_id INTEGER, name TEXT, status TEXT, draft TEXT, created_at INTEGER)");
$pdo->exec("CREATE TABLE ws_flow_versions (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, graph TEXT)");
$pdo->exec("CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, context TEXT)");
$pdo->exec("CREATE TABLE ws_scheduled_actions (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, name TEXT)");
$pdo->exec("CREATE TABLE ws_site_keeper_wakes (id INTEGER PRIMARY KEY AUTOINCREMENT, keeper_id INTEGER, note TEXT)");
$pdo->exec("CREATE TABLE ws_scheduled_runs (id INTEGER PRIMARY KEY AUTOINCREMENT, action_id INTEGER, detail TEXT)");
function pg_config_text_save($name, $value) { if ($value === '') { unset($GLOBALS['config'][$name]); } else { $GLOBALS['config'][$name] = $value; } return true; }
function &pg_config_texts_kept() { static $kept = array(); return $kept; }
function pg_email_one_spelling($address) { return (string) $address; }
function ws_person_name($id) { return 'Person ' . $id; }
function ws_assistant_name($key) { return ($key === 'ai') ? 'Pinegrap AI' : $key; }
function ws_assist_ready() { return true; }
function ws_assist_cut_says() { return ''; }
function ws_flows_ready() { return true; }
function ws_change_kind_numbered($kind, $id) { return ucfirst($kind) . ' #' . $id; }
function ws_events_catalog() { return array(); }
function pg_time_format_code() { return 'H:i'; }
function ws_assist_log_line($line) { return json_encode($line) . "\n"; }
function ws_assist_counts($items, $changes) { return array('looked' => count($items), 'skipped' => 0, 'applied' => count($changes), 'rejected' => 0); }
require_once $pg_dir . '/includes/workspace/assist_card.php';
// The change of a job's config is the notebook's own above.
eval(substr(preg_replace('/^function ws_assist_config_change\(.*?^}$/ms', '', file_get_contents($pg_dir . '/includes/workspace/assist_advisor.php')), 5));
require_once $pg_dir . '/includes/workspace/assist_record.php'; require_once $pg_dir . '/includes/workspace/assist_notes.php';
$source = str_replace('mysqli_affected_rows(', 'mysqli_affected(', file_get_contents($pg_dir . '/includes/workspace/site_keeper_removed.php'));
eval('?>' . str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notebook.php');", '', $source));
function remove($at = 9000, $by = 4) { db_q("UPDATE ws_site_keepers SET living = NULL, state = 'ended', ended_at = ?, updated_by = ?, updated_at = ? WHERE living = 1", array($at, $by, $at)); }
function another($id, $at, $duties) {
	$row = array($id, 1, 'set_up', 'ai', json_encode(array('v' => 1, 'rev' => 1, 'allowed' => array('v' => 1, 'assistant' => 'ai', 'duties' => $duties))), 30, '{"to":["new@example.com"]}', 1, $at, 1, $at, 0, 0, 0);
	db_q('INSERT INTO ws_site_keepers VALUES (' . implode(',', array_fill(0, 14, '?')) . ')', $row);
}
function run($duty, $at) {
	$log = '';
	foreach (array(array('started', array()), array('proposed', array('record_type' => 'order', 'record_id' => 7, 'title' => 'Ayşe Yılmaz')), array('failed', array('error' => 'Ayşe wrote back')), array('not_applied', array('error' => 'Ayşe is away')), array('note', array('note' => 'Ayşe waits')), array('undone', array('record_type' => 'order', 'record_id' => 7, 'by' => 3))) as $line) { $log .= json_encode(array('t' => $at, 'kind' => $line[0], 'values' => $line[1], 'tokens' => 0, 'item' => 0)) . "\n"; }
	db_q("INSERT INTO ws_assist_jobs (node_id, actor_id, assistant, config, log, created_at, started_at, finished_at, outcome, summary, error) VALUES (?, ?, 'ai', ?, ?, ?, ?, ?, 'changed', 'Ayşe is told', 'Ayşe')", array('d_' . $duty, PG_SITE_KEEPER_ID, json_encode(array('instruction' => 'Look at the new orders')), $log, $at, $at, $at));
	$id = insert_id(null);
	db_q("INSERT INTO ws_assist_items (job_id, record_type, record_id, title, question, answer, note) VALUES (?, 'order', 7, 'Ayşe Yılmaz', 'Refund Ayşe?', 'Yes', 'Ayşe')", array($id));
	db_q("INSERT INTO ws_ai_requests (assist_job_id, agent, note_text, note_reply, ai_state, error, created_at) VALUES (?, 'ai', 'Look at the new orders', 'Ayşe', '{}', '', ?)", array($id, $at));
	db_q("INSERT INTO ws_ai_changes VALUES (?, 'order', 'update', 7, ?, 'applied', 0)", array($id, $id));
	return $id;
}
function dump() { $out = ''; foreach (array('ws_site_keepers', 'ws_channel_memory', 'ws_assist_jobs', 'ws_assist_items', 'ws_ai_requests', 'ws_flows', 'ws_flow_versions', 'ws_scheduled_actions') as $table) { $out .= json_encode(db_items('SELECT * FROM ' . $table), JSON_UNESCAPED_UNICODE); } return $out; }
const DAYS = 30 * 86400;
PHP
		. "\n" . $script);
}

// An administrator reads it to the last second of the 30 days, with the day
// and the person of the removal; nobody else does, and a living keeper is none.
function test_site_keeper_removed_is_read_by_an_administrator_for_30_days()
{
	$out = site_keeper_removed_test_run(<<<'PHP'
$out['living'] = ws_keeper_removed_list($admin, 9000);
say(job('blog'), array('text' => 'Write about spring', 'kind' => 'decided', 'about' => 'subject')); say(job('blog'), array('text' => 'Old way', 'kind' => 'way')); say(job('blog'), array('text' => 'New way', 'kind' => 'way'));
run('orders', 3000); $last = run('blog', 4000);
remove(); ws_keeper_upkeep(9500);
$head = ws_keeper_removed_list($admin, 9000 + DAYS - 1)[0]; $out['head'] = array($head['removed_at'], $head['removed_by'], $head['until'], $head['assistant']);
$out['late'] = array(ws_keeper_removed_list($admin, 9000 + DAYS), ws_keeper_removed($admin, 1, 9000 + DAYS), ws_keeper_removed_file($admin, 1, 9000 + DAYS));
$out['others'] = array(ws_keeper_removed_list($manager, 9001), ws_keeper_removed($manager, 1, 9001), ws_keeper_removed_runs($manager, 1, 9001), ws_keeper_removed_file($manager, 1, 9001), ws_keeper_removed(null, 1, 9001));
$left = ws_keeper_removed($admin, 1, 9001);
$out['duties'] = array_column($left['duties'], 'text', 'key'); $out['rights'] = $left['duties'][0]['rights'];
$out['pages'] = array_map(function ($page) { return array($page['name'], array_column($page['lines'], 'text')); }, $left['pages']); $out['runs'] = $left['runs'];
$out['newest'] = array_column(ws_keeper_removed_runs($admin, 1, 9001), 'duty'); $out['older'] = array_column(ws_keeper_removed_runs($admin, 1, 9001, $last), 'duty');
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(), $out['living']);
	pg_assert_same(array(9000, 'Person 4', 9000 + 30 * 86400, 'Pinegrap AI'), $out['head']);
	pg_assert_same(array(array(), null, null), $out['late']);
	pg_assert_same(array(array(), null, null, null, null), $out['others']);
	pg_assert_same(array('orders', 'blog'), array_keys($out['duties']));
	pg_assert_true(count($out['rights']) >= 1, 'what the duty was allowed');
	pg_assert_same(array(array('Blog', array('Write about spring', 'New way'))), $out['pages'], 'the lines that stood, not those replaced before');
	pg_assert_same(2, $out['runs']);
	pg_assert_same(array('Blog', 'Orders'), $out['newest']);
	pg_assert_same(array('Orders'), $out['older']);
}

// The file names records by number and holds nobody's words: no title, no
// error, no note, no report address, no line written after outside words.
function test_site_keeper_removed_file_holds_no_words_of_a_customer()
{
	$out = site_keeper_removed_test_run(<<<'PHP'
$history = array(array('at' => 2000, 'by' => 1, 'code' => 'allowed', 'lines' => array(array('side' => 'came', 'code' => 'duty', 'duty' => 'Blog', 'key' => 'blog', 'about' => '', 'to' => ''), array('side' => 'came', 'code' => 'address', 'duty' => '', 'key' => '', 'about' => 'owner@example.com', 'to' => ''))));
keeper(array(duty('blog')), array('permission' => json_encode(array('v' => 1, 'rev' => 1, 'allowed' => array('v' => 1, 'assistant' => 'ai', 'report_to' => array('owner@example.com'), 'duties' => array(duty('blog'))), 'history' => $history))));
say(job('blog', array('outside_words' => 1)), array('text' => 'A visitor asked for free parcels')); say(job('blog'), array('text' => 'Spring is next'));
$pdo->exec('DELETE FROM ws_assist_jobs'); run('blog', 3000); remove();
$file = ws_keeper_removed_file($admin, 1, 9001); $out['name'] = $file['name']; $out['text'] = $file['text']; $out['log'] = end($log);
$out['read'] = json_encode(ws_keeper_removed_runs($admin, 1, 9001), JSON_UNESCAPED_UNICODE);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same('site-keeper-1970-01-01.txt', $out['name']);

	foreach (array('Look at the new orders every morning', 'A new duty', 'Spring is next', 'Order #7', 'outside the team: 1', 'Person 3', '1970-01-01 00:50:00') as $has) {
		pg_assert_contains($has, $out['text']);
	}

	foreach (array('Ayşe', 'Refund', 'owner@example.com', 'free parcels') as $not) {
		pg_assert_false(strpos($out['text'], $not) !== false, $not . ' stands in the file');
	}

	pg_assert_false(strpos($out['read'], 'Ayşe') !== false, 'nor in the runs that are read');
	pg_assert_contains('downloaded', $out['log']);
}

// A new keeper starts empty; kept, the lines are its own with their day and
// mark, stay through the upkeep, and are no longer the removed one's.
function test_site_keeper_removed_notebook_is_kept_by_a_choice()
{
	$out = site_keeper_removed_test_run(<<<'PHP'
say(job('blog'), array('text' => 'Old common', 'common' => true)); say(job('blog', array('outside_words' => 1)), array('text' => 'Marked', 'about' => 'm'));
$out['early'] = ws_keeper_notebook_keep($admin, 8000)['ok'];
remove(); $out['none'] = ws_keeper_notebook_keep($admin, 9100)['ok'];
ws_keeper_upkeep(9200); another(2, 9500, array(duty('blog')));
$out['empty'] = page(''); $out['manager'] = ws_keeper_notebook_keep($manager, 9600)['ok'];
$out['kept'] = ws_keeper_notebook_keep($admin, 9600); $out['twice'] = ws_keeper_notebook_keep($admin, 9601)['ok'];
$out['common'] = page(''); $line = ws_keeper_lines(ws_site_keeper(), 'blog')[0]; $out['line'] = array($line['text'], $line['at'], $line['outside'], $line['why']);
ws_keeper_upkeep(9700); $out['after'] = page('');
$left = ws_keeper_removed($admin, 1, 9700); $out['left'] = array($left['pages'], $left['notebook_taken']);
ws_keeper_removed_sweep(9000 + DAYS); $out['swept'] = array(page(''), page('blog'), ws_site_keeper()['id']);
remove(9000 + DAYS + 10); $out['second'] = count(ws_keeper_removed($admin, 2, 9000 + DAYS + 20)['pages']);
ws_keeper_removed_sweep(9000 + 2 * DAYS + 10); $out['end'] = array(db_value('SELECT COUNT(*) FROM ws_channel_memory'), isset($config['ws_site_keeper_kept']));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(false, false, array(), false), array($out['early'], $out['none'], $out['empty'], $out['manager']));
	pg_assert_same(array('ok' => true, 'error' => ''), $out['kept']);
	pg_assert_false($out['twice']);
	pg_assert_same(array('Old common'), $out['common']);
	pg_assert_same(array('Marked', 2000, true, ''), $out['line']);
	pg_assert_same(array('Old common'), $out['after']);
	pg_assert_same(array(array(), true), $out['left']);
	pg_assert_same(array(array('Old common'), array('Marked'), 2), $out['swept'], 'the first one\'s end takes nothing of the second');
	pg_assert_same(2, $out['second'], 'and they are the second one\'s once it is removed');
	pg_assert_same(array(0, false), array((int) $out['end'][0], $out['end'][1]));
}

// A page that would pass its size keeps nothing and says so.
function test_site_keeper_removed_notebook_that_does_not_fit_is_refused()
{
	$out = site_keeper_removed_test_run(<<<'PHP'
$config['ws_site_keeper_context'] = json_encode(array('page_kb' => 1)); $long = str_repeat('word ', 60);
foreach (array('a', 'b') as $about) { say(job('blog'), array('text' => $about . $long, 'about' => $about, 'kind' => 'decided')); }
remove(); another(2, 9500, array(duty('blog'))); foreach (array('c', 'd') as $about) { say(job('blog'), array('text' => $about . $long, 'about' => $about, 'kind' => 'decided'), 9600); }
$out['said'] = ws_keeper_notebook_keep($admin, 9700); $out['page'] = count(page('blog')); $out['row'] = isset($config['ws_site_keeper_kept']);
PHP
	);

	if ($out !== null) {
		pg_assert_same(array(false, 'That page is full. Delete a line of it first.'), array($out['said']['ok'], $out['said']['error']));
		pg_assert_same(array(2, false), array($out['page'], $out['row']));
	}
}

// After 30 days no word is left anywhere; the rows of the runs, the changes
// and everything of a new keeper stay. Before that nothing goes.
function test_site_keeper_removed_words_are_deleted_after_30_days()
{
	$out = site_keeper_removed_test_run(<<<'PHP'
$flow = function ($at, $status) { db_q("INSERT INTO ws_flows (owner_id, name, status, draft, created_at) VALUES (?, 'Orders', ?, 'Look at the new orders', ?)", array(PG_SITE_KEEPER_ID, $status, $at)); $id = insert_id(null); db_q("INSERT INTO ws_flow_versions (flow_id, graph) VALUES (?, 'Look at the new orders')", array($id)); db_q("INSERT INTO ws_flow_runs (flow_id, context) VALUES (?, 'Tell Ayşe')", array($id)); foreach (array(1, 2) as $wake) { db_q("INSERT INTO ws_scheduled_actions (flow_id, name) VALUES (?, 'Orders')", array($id)); db_q("INSERT INTO ws_scheduled_runs (action_id, detail) VALUES (?, 'Ayşe wrote')", array(insert_id(null))); } return $id; };
$question = '{"keeper_plan":{"duties":["Look at the new orders"]}}'; $ask = function ($at, $status = 'answered') use ($question) { db_q("INSERT INTO ws_ai_requests (agent, status, ai_state, created_at) VALUES ('agent:3', ?, ?, ?)", array($status, $question, $at)); };
db_q("UPDATE ws_site_keepers SET report = ?", array('{"to":["owner@example.com"]}'));
$flow(1500, 'binned'); $kept = $flow(1600, 'paused'); $ask(900); say(job('orders'), array('text' => 'The old line')); $pdo->exec('DELETE FROM ws_assist_jobs'); $old = run('orders', 3000);
$config['ws_site_keeper_stops'] = '{"keeper":1,"failed":{"orders":1}}'; $config['ws_site_keeper_seen'] = '{"keeper":1,"mails":{"a":{"duty":"Orders"}}}'; remove();
foreach (array(1, 2) as $of) { db_q("INSERT INTO ws_site_keeper_wakes (keeper_id, note) VALUES (?, 'Ask Ayşe again')", array($of)); }
$before = dump(); $out['early'] = ws_keeper_removed_sweep(9000 + DAYS - 1); $out['same'] = ($before === dump());
another(2, 9500, array(duty('blog', array('text' => 'The new duty')))); $new = run('blog', 9600); $live = $flow(9600, 'live'); $ask(9600); say(job('blog'), array('text' => 'The new line'), 9600);
db_q("INSERT INTO ws_assist_jobs (node_id, actor_id, config, log, created_at) VALUES ('x', 5, 'By a person', '', 3000)", array());
$out['count'] = ws_keeper_removed_sweep(9000 + DAYS); $out['again'] = ws_keeper_removed_sweep(9000 + DAYS + 1);
$job = ws_assist_job($old); $out['job'] = array($job['log'], $job['summary'], $job['error'], $job['config'], (int) $job['finished_at'], $job['outcome']);
$out['item'] = db_item("SELECT title, question, answer, note FROM ws_assist_items WHERE job_id = " . $old); $out['request'] = db_item("SELECT note_text, note_reply, ai_state FROM ws_ai_requests WHERE assist_job_id = " . $old);
$out['keeper'] = db_item("SELECT permission, report, ended_at, updated_by FROM ws_site_keepers WHERE id = 1"); $out['stops'] = isset($config['ws_site_keeper_stops']) || isset($config['ws_site_keeper_seen']); $out['orders'] = array_column(db_items('SELECT context FROM ws_flow_runs ORDER BY id'), 'context');
$out['flow'] = db_item("SELECT f.name, f.draft, v.graph, s.name AS start FROM ws_flows f JOIN ws_flow_versions v ON v.flow_id = f.id JOIN ws_scheduled_actions s ON s.flow_id = f.id WHERE f.id = 1");
$out['questions'] = array_column(db_items("SELECT ai_state FROM ws_ai_requests WHERE agent = 'agent:3' ORDER BY id"), 'ai_state'); $out['changes'] = (int) db_value('SELECT COUNT(*) FROM ws_ai_changes');
$out['new'] = array(strpos(ws_assist_job($new)['log'], 'Ayşe') !== false || strpos(ws_assist_job($new)['log'], 'Ay\u015fe') !== false, db_value("SELECT graph FROM ws_flow_versions WHERE flow_id = " . $live), page('blog'), db_value("SELECT config FROM ws_assist_jobs WHERE actor_id = 5"));
$out['wakes'] = array_map(function ($id) { return array_column(db_items("SELECT s.name || r.detail AS said FROM ws_scheduled_actions s JOIN ws_scheduled_runs r ON r.action_id = s.id WHERE s.flow_id = " . $id), 'said'); }, array(1, $kept, $live)); $out['notes'] = array_column(db_items('SELECT note FROM ws_site_keeper_wakes ORDER BY id'), 'note'); $out['kept'] = db_value("SELECT graph FROM ws_flow_versions WHERE flow_id = " . $kept); $out['lines'] = (int) db_value("SELECT COUNT(*) FROM ws_channel_memory");
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(0, true), array($out['early'], $out['same']), 'the last second of the 30 days');
	pg_assert_same(array(1, 0), array($out['count'], $out['again']));
	pg_assert_same(array('', '', '', '{}', 3000, 'changed'), $out['job'], 'the row stays, its words do not');
	pg_assert_same(array('title' => '#7', 'question' => '', 'answer' => '', 'note' => ''), $out['item']);
	pg_assert_same(array('note_text' => '', 'note_reply' => null, 'ai_state' => null), $out['request']);
	pg_assert_same(array(null, null, 9000, 4), array($out['keeper']['permission'], $out['keeper']['report'], (int) $out['keeper']['ended_at'], (int) $out['keeper']['updated_by']));
	pg_assert_false($out['stops']);
	pg_assert_same(array('{}', 'Tell Ayşe', 'Tell Ayşe'), $out['orders'], 'what a person told it');
	pg_assert_same(array('name' => '', 'draft' => null, 'graph' => null, 'start' => ''), $out['flow']);
	pg_assert_same(array(array('', ''), array('OrdersAyşe wrote', 'OrdersAyşe wrote'), array('OrdersAyşe wrote', 'OrdersAyşe wrote')), $out['wakes'], 'each wake of the duty, its further ones too');
	pg_assert_same(array('', 'Ask Ayşe again'), $out['notes'], 'the notes of its single wakes, not those of the keeper there is now');
	pg_assert_same('Look at the new orders', $out['kept'], 'a flow that is not in the bin is left alone');
	pg_assert_same(null, $out['questions'][0]);
	pg_assert_contains('keeper_plan', (string) $out['questions'][1]);
	pg_assert_same(2, $out['changes'], 'the changes it made stay');
	pg_assert_same(array(true, 'Look at the new orders', array('The new line'), 'By a person'), $out['new']);
	pg_assert_same(1, $out['lines']);
}

// More runs than one pass takes: the keeper's own row waits, so that the next
// pass goes on where this one ended.
function test_site_keeper_removed_goes_on_with_the_next_pass()
{
	$out = site_keeper_removed_test_run(<<<'PHP'
$pdo->beginTransaction(); for ($i = 0; $i < 501; $i++) { db_q("INSERT INTO ws_assist_jobs (node_id, actor_id, config, log, created_at) VALUES ('d_blog', ?, '{\"a\":1}', 'x', 3000)", array(PG_SITE_KEEPER_ID)); } $pdo->commit(); remove();
foreach (array(1, 2) as $pass) { $out[] = array(ws_keeper_removed_sweep(9000 + DAYS + $pass), (int) db_value("SELECT COUNT(*) FROM ws_assist_jobs WHERE log <> ''"), db_value('SELECT permission FROM ws_site_keepers') !== null); }
PHP
	);

	if ($out !== null) {
		pg_assert_same(array(array(0, 1, true), array(1, 0, false)), $out);
	}
}

// Nothing writes the row of a keeper that is no longer living, or the day and
// the person of its removal would be lost.
function test_site_keeper_removed_row_is_written_by_its_deletion_alone()
{
	$found = 0;

	foreach (glob(dirname(__DIR__) . '/pinegrap/includes/workspace/*.php') as $file) {
		preg_match_all('/UPDATE ws_site_keepers SET.*?;/s', (string) file_get_contents($file), $writes);

		foreach ($writes[0] as $write) {
			$found++;
			pg_assert_true((strpos($write, 'living = 1') !== false) || (basename($file) === 'site_keeper_removed.php'), basename($file) . ': ' . $write);
		}
	}

	pg_assert_true($found >= 5, 'the writes are found');
}
