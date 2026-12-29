<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a run of the Site keeper reads
 * (includes/workspace/site_keeper_context.php): its first message, the counts
 * of what changed since the duty last looked, short lists, and the ceilings
 * of records opened and tool calls.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_site_keeper_context_ceilings_have_defaults_and_bounds()
{
	$defaults = array('records' => 50, 'calls' => 80, 'page_kb' => 16, 'refusals' => 5);

	pg_assert_same($defaults, ws_keeper_context_settings(''));
	pg_assert_same($defaults, ws_keeper_context_settings('not json'));
	pg_assert_same(array('records' => 500, 'calls' => 5, 'page_kb' => 16, 'refusals' => 5), ws_keeper_context_settings('{"records":100000,"calls":0,"page_kb":[1]}'), 'held between the least and the most');
}

function test_site_keeper_context_first_message_holds_the_wake_alone()
{
	$none = array('note' => '', 'page' => '', 'common' => '');
	$settings = ws_keeper_context_settings('');
	$news = array('order' => array('count' => 5000, 'ids' => range(5000, 4981)), 'comment' => array('count' => 0, 'ids' => array()));
	$text = ws_keeper_wake_said($none, '', '', '2026-03-10 08:00', $news, $settings);

	pg_assert_true(strpos($text, 'order: 5000 (the newest: 5000, 4999,') !== false, 'a count with numbers');
	pg_assert_true(strpos($text, "comment: 0\n") !== false, $text);
	pg_assert_same(false, strpos($text, 'notebook'), 'no place is shown while it is empty');
	pg_assert_true(strlen($text) < 2000, 'however many changed');
	pg_assert_true(strpos(ws_keeper_wake_said($none, 'order:7', '', '', array(), $settings), 'the record <#order:7>. It is not opened yet, and it may stand for others') !== false);
	pg_assert_true(strpos(ws_keeper_wake_said($none, '', '', '', array(), $settings), 'nothing is counted') !== false);
	pg_assert_contains("\n\nGo on after 50.\n\n", ws_keeper_wake_said($none, '', 'Go on after 50.', '', array(), $settings), 'what the runs before did');

	$long = ws_keeper_wake_said(array('note' => 'Look at order 9', 'page' => str_repeat('ğ', 40000), 'common' => 'x'), '', '', '', array(), array('page_kb' => 1) + $settings);
	pg_assert_true((strlen($long) < 4500) && (preg_match('//u', $long) === 1), 'a page is cut at its size, on a whole letter');
	pg_assert_true(strpos($long, 'proves nothing') !== false);
}

function test_site_keeper_context_counts_only_what_the_duty_reads()
{
	pg_assert_same(array('order', 'comment'), ws_keeper_news_of(array('comments' => 'read', 'products' => 'off'), array('order')));
	pg_assert_same(array(), ws_keeper_news_of(array(), array()));
}

function test_site_keeper_context_a_call_over_a_ceiling()
{
	$kept = array('calls' => 3, 'opened' => array('order:1', 'order:2'), 'over' => '');
	$most = array('records' => 2, 'calls' => 4);

	pg_assert_same('records', ws_keeper_call_over($kept, $most, 'read_record', array('type' => 'order', 'id' => 3)));
	pg_assert_same('', ws_keeper_call_over($kept, $most, 'read_record', array('type' => 'Order', 'id' => '2')), 'an opened one is read again');
	pg_assert_same('records', ws_keeper_call_over($kept, $most, 'read_site', array('kind' => 'orders', 'id' => 3)), 'by whichever tool');
	pg_assert_same('', ws_keeper_call_over($kept, $most, 'read_site', array('kind' => 'orders')), 'a list opens none');
	pg_assert_same('', ws_keeper_call_over($kept, $most, 'propose_change', array('type' => 'product', 'id' => 9)));
	pg_assert_same('calls', ws_keeper_call_over(array('calls' => 4) + $kept, $most, 'propose_change', array()));
	pg_assert_same('calls', ws_keeper_call_over(array('calls' => 4) + $kept, $most, 'read_record', array('type' => array(), 'id' => array())));
}

function test_site_keeper_context_what_a_call_opened()
{
	pg_assert_same(array('order:5'), ws_keeper_opened_by('read_record', array('type' => 'order', 'id' => 5), array('name' => '100'), array()));
	pg_assert_same(array('order:5'), ws_keeper_opened_by('read_site', array('kind' => 'orders', 'id' => 5), array('read' => array('data' => array('tag' => '<#order:5>'))), array()));
	pg_assert_same(array(), ws_keeper_opened_by('read_site', array('kind' => 'orders', 'id' => 5), array('read' => array('data' => array('tag' => '<#order:6>'))), array()));
	pg_assert_same(array(), ws_keeper_opened_by('read_site', array('kind' => 'orders'), array('read' => array('data' => array(array('tag' => '<#order:6>')))), array()), 'a row of a list is not opened');
	pg_assert_same(array(), ws_keeper_opened_by('search_records', array('type' => 'order', 'id' => 5), array('results' => array()), array()));
	pg_assert_same(array('comment:3', 'comment:4'), ws_keeper_opened_by('read_site', array('kind' => 'comments'), array('kind' => 'comments', 'read' => array('data' => array(array('id' => 3), array('id' => 4)))), array()), 'a comment stands whole in its list');
	pg_assert_same(array('comment:3'), ws_keeper_opened_by('read_site', array('kind' => 'comments', 'id' => 3), array('kind' => 'comments', 'read' => array('id' => 3)), array()));
	pg_assert_same(array('redirect:5'), ws_keeper_opened_by('search_records', array(), array(), array('redirect:5')), 'a kind with no tag the call itself marked as read');
}

function test_site_keeper_context_a_search_says_no_insides()
{
	$found = array('results' => array(array('tag' => '<#order:1>', 'name' => '100', 'details' => array('notes' => 'x'), 'left_out' => array('a'))), 'count' => 5000, 'shown' => 10);
	$lean = ws_keeper_list_lean('search_records', $found);

	pg_assert_same(array(array('tag' => '<#order:1>', 'name' => '100')), $lean['results']);
	pg_assert_same(array(5000, 10), array($lean['count'], $lean['shown']), 'the total stays');
	pg_assert_same($found, ws_keeper_list_lean('read_site', $found));
	pg_assert_same(array('error' => 'x'), ws_keeper_list_lean('search_records', array('error' => 'x')));
}

/**
 * Runs $script with the real file over tables in SQLite.
 *
 * @param string $script fills $out
 * @return mixed $out, null where PHP cannot be started again
 */
function site_keeper_context_test_run($script)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY, start_key TEXT, context TEXT DEFAULT '')");
$pdo->exec("CREATE TABLE ws_site_keeper_wakes (id INTEGER PRIMARY KEY, duty TEXT, matter TEXT, note TEXT DEFAULT '', outside INTEGER DEFAULT 0, chain INTEGER DEFAULT 0, due_at INTEGER DEFAULT 0, run_id INTEGER)");
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY, run_id INTEGER, flow_id INTEGER, node_id TEXT, actor_id INTEGER, status TEXT, outcome TEXT, config TEXT, log TEXT NULL, started_at INTEGER, finished_at INTEGER)");
$pdo->exec("CREATE TABLE orders (id INTEGER, last_modified_timestamp INTEGER, status TEXT)");
$pdo->exec("ALTER TABLE ws_assist_jobs ADD COLUMN trial INTEGER DEFAULT 0");
function e($text) { return str_replace("'", "''", $text); }
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function db_item($sql) { $row = $GLOBALS['pdo']->query($sql)->fetch(PDO::FETCH_ASSOC); return $row ?: null; }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function ws_assist_log_lines($text) { return array_values(array_filter(array_map(function ($line) { return json_decode($line, true); }, explode("\n", $text)), 'is_array')); }
function db_values($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function pg_config_text($name) { return $GLOBALS['settings'] ?? ''; }
function ws_ai_seen_record(&$state, $type, $id) { $state['seen'][] = $type . ':' . $id; }
function ws_assist_job($id) { return db_item('SELECT * FROM ws_assist_jobs WHERE id = ' . (int) $id); }
function ws_assist_area_rows() { return array(); }
function ws_change_types() { return array('comment' => array('tag' => ''), 'order' => array('tag' => 'order')); }
function ws_assist_config_change($id, $change) { $config = json_encode($change(json_decode(db_value("SELECT config FROM ws_assist_jobs WHERE id = " . $id), true))); $GLOBALS['pdo']->prepare("UPDATE ws_assist_jobs SET config = ? WHERE id = ?")->execute(array($config, $id)); return true; }
function ws_ai_tool_run($row, &$state, $name, $args) { $GLOBALS['asked'][] = array($name, $args, !empty($state['keeper_in'])); $answer = $GLOBALS['answer']; return $answer($name, $args); }
$pdo->exec("CREATE TABLE ws_site_keepers (id INTEGER PRIMARY KEY, living INTEGER NULL, state TEXT, assistant TEXT, permission TEXT NULL, share INTEGER, report TEXT, allowed_by INTEGER, allowed_at INTEGER, created_by INTEGER, created_at INTEGER, updated_by INTEGER, updated_at INTEGER, ended_at INTEGER)");
function pg_schema_has($table) { return true; }
function api_load_owner($id) { return ($id === 5) ? array('id' => 5) : null; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function ws_viewer_rights($viewer, $user) { return $viewer + array('ecommerce' => true, 'contacts' => true, 'forms' => true, 'calendars' => true, 'emails' => true, 'erp' => false, 'erp_cash' => false); }
function ws_channel($id) { return array('id' => $id, 'kind' => 'public', 'archived_at' => 0); }
function ws_channel_share_guests($id, $fresh) { return array(); }
require $pg_dir . '/includes/workspace/site_keeper_context.php';
function job($id, $set = array()) {
	$row = $set + array('id' => $id, 'run_id' => $id, 'flow_id' => 1, 'node_id' => 'd_a', 'actor_id' => 900, 'status' => 'done', 'outcome' => 'nothing', 'config' => '{}', 'log' => null, 'started_at' => $id * 100, 'finished_at' => $id * 100 + 5);
	$GLOBALS['pdo']->prepare('INSERT INTO ws_assist_jobs (' . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
	return $row;
}
$out = array(); $asked = array();
PHP
	. "\n" . $script . "\n" . 'echo json_encode($out);');
}

function test_site_keeper_context_since_the_run_that_came_to_its_end()
{
	$out = site_keeper_context_test_run(<<<'PHP'
job(1); job(2, array('outcome' => 'failed', 'status' => 'failed')); job(3, array('outcome' => 'partial', 'log' => '{"t":1,"kind":"stopped"}')); job(4, array('node_id' => 'd_b')); job(5, array('actor_id' => 7));
$pdo->exec("INSERT INTO ws_flow_runs (id, start_key, context) VALUES (1, 'at:4:100', '{}'), (7, 'event:12-1', '{}'), (8, 'wake:3', '{}'), (10, 'manual:a', '{\"by_hand\":5,\"told\":\"Order 7\"}'), (11, 'manual:b', '{\"by_hand\":5}')");
$out[] = ws_keeper_last_look(job(6, array('status' => 'running', 'finished_at' => 0)));
$out[] = ws_keeper_last_look(array('id' => 1, 'flow_id' => 1, 'node_id' => 'd_a', 'actor_id' => 900));
$pdo->beginTransaction();
for ($i = 1; $i <= 5000; $i++) { $pdo->exec("INSERT INTO orders VALUES ($i, $i, 'complete')"); }
$pdo->exec("INSERT INTO orders VALUES (9000, 9000, 'incomplete')");
$pdo->commit();
job(7); job(8);
$out['one matter'] = ws_keeper_last_look(job(9, array('status' => 'running', 'finished_at' => 0)));
$out['events alone'] = ws_keeper_last_look(array('id' => 9, 'flow_id' => 1, 'node_id' => 'd_a', 'actor_id' => 900), false);
job(10); $next = array('id' => 12, 'flow_id' => 1, 'node_id' => 'd_a', 'actor_id' => 900); $pdo->exec('DELETE FROM ws_assist_jobs WHERE id = 9');
$out['an order'] = ws_keeper_last_look($next); job(11); $out['run now'] = ws_keeper_last_look($next);
$news = ws_keeper_news(array('order'), 1001)['order'];
$out[] = array($news['count'], count($news['ids']), $news['ids'][0]);
$out[] = ws_keeper_news(array('order'), 5001)['order'];
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(100, $out[0] ?? $out, 'not the failed one, the cut one, another duty\'s or a person\'s');
	pg_assert_same(0, $out[1], 'the first run');
	pg_assert_same(700, $out['events alone'] ?? null, 'where no wake goes by the clock an event\'s run is the look, a single wake\'s never');
	pg_assert_same(100, $out['one matter'], 'a run for an event or a single wake looked at one matter alone');
	pg_assert_same(array(100, 1100), array($out['an order'], $out['run now']), 'a person\'s order is one matter, Run now the whole duty');
	pg_assert_same(array(4000, 20, 5000), $out[2], 'a count, and the newest numbers alone');
	pg_assert_same(array('kind' => 'order', 'count' => 0, 'ids' => array()), $out[3]);
}

function test_site_keeper_context_a_run_stops_at_its_ceilings()
{
	$out = site_keeper_context_test_run(<<<'PHP'
$settings = json_encode(array('records' => 3, 'calls' => 6)); $row = array('assist_job_id' => 1); $job = job(1); $state = array();
$answer = function ($name, $args) { return ($name === 'read_record') ? (($args['id'] === 99) ? array('error' => 'no') : array('name' => 'Order')) : array('read' => array()); };
$read = function ($id) use ($row, &$state) { return ws_keeper_tool_run($row, $state, 'read_record', array('type' => 'order', 'id' => $id)); };
ws_keeper_tool_run($row, $state, 'read_site', array('kind' => 'orders', 'limit' => 500));
array_map($read, array(1, 99, 2, 2));
$out = array($asked[0], ws_keeper_run_kept(1), ws_keeper_context_full($job), $read(3), $read(4));
$out[] = array(count($asked), ws_keeper_context_full($job), isset($state['keeper_in']));
$pdo->exec("UPDATE ws_assist_jobs SET config = '{\"keeper\":{\"calls\":1,\"opened\":[\"order:1\",\"order:2\",\"order:3\"]}}'");
$out[] = $read(4);
$out[] = ws_keeper_context_full($job);
$before = count($asked);
$out[] = isset(ws_keeper_tool_run($row, $state, 'read_module', array('kind' => 'Decisions'))['error']) && (count($asked) === $before);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('read_site', array('kind' => 'orders', 'limit' => 20), true), $out[0] ?? $out, 'a list is asked for in short pages');
	pg_assert_same(array('calls' => 5, 'opened' => array('order:1', 'order:2'), 'over' => ''), $out[1], 'one read twice is one, a refused read none');
	pg_assert_same(array(), $out[2]);
	pg_assert_true(empty($out[3]['error']));
	pg_assert_true(strpos($out[4]['error'], 'as many tool calls') !== false, $out[4]['error']);
	pg_assert_same(array(6, array('why' => 'ceiling', 'of' => 'calls', 'ceiling' => 6, 'spent' => 6), false), $out[5], 'the call over it was not made');
	pg_assert_true(strpos($out[6]['error'] ?? '', 'as many records') !== false);
	pg_assert_same(array('why' => 'ceiling', 'of' => 'records', 'ceiling' => 3, 'spent' => 3), $out[7]);
	pg_assert_same(true, $out[8], 'what earlier runs proposed is not read');
}

function test_site_keeper_context_a_cut_run_that_moved_on()
{
	$out = site_keeper_context_test_run(<<<'PHP'
$cut = function ($id, $opened, $more = array()) { return job($id, $more + array('log' => '{"kind":"stopped"}', 'config' => json_encode(array('keeper' => array('calls' => 9, 'opened' => $opened))))); };
$out[] = ws_keeper_moved_on($cut(1, array('order:1', 'order:2')));
$out[] = ws_keeper_moved_on($cut(2, array('order:2', 'order:3')));
$out[] = ws_keeper_moved_on($cut(3, array('order:3', 'order:2')));
$out[] = ws_keeper_moved_on($cut(4, array('order:3'), array('node_id' => 'd_b')));
$out[] = ws_keeper_moved_on($cut(5, array()));
$out[] = ws_keeper_moved_on($cut(6, array('order:3'), array('log' => null)));
$out[] = ws_keeper_moved_on($cut(7, array('order:3')));
$told = function ($id, $words, $opened, $shut = array()) { return job($id, array('log' => '{"kind":"stopped"}', 'config' => json_encode(array('keeper_run' => array('words' => $words), 'keeper' => array('opened' => $opened, 'shut' => $shut))))); };
$out[] = ws_keeper_moved_on($told(8, 'one', array('order:3')));
$out[] = ws_keeper_moved_on($told(9, 'two', array('order:3')));
$out[] = ws_keeper_moved_on($told(10, 'three', array()));
$out[] = ws_keeper_moved_on($told(11, 'three', array('order:3'), array('order:3')));
$out[] = ws_keeper_moved_on($told(12, 'three', array('order:3')));
$out[] = ws_keeper_moved_on($told(13, 'three', array('order:3')));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, true, false, true, false, true, true), array_slice($out, 0, 7), 'the first cut one, a new record, the same ones, another duty, none, and after a run that was not cut');
	pg_assert_same(array(false, true, false, true, true, false), array_slice($out, 7), 'a run without a mark before it, other words begin the list anew, but opening none is no move; what was only looked at is new, and the same again is not');
}

// A record opened while no change is left was only looked at: the run that goes
// on opens it again, unless this one still came to it with a change left.
function test_site_keeper_context_opened_with_no_change_left_is_not_done()
{
	$code = pg_test_function_text('includes/workspace/site_keeper_context.php', 'ws_keeper_call_kept')
		. pg_test_function_text('includes/workspace/site_keeper_run.php', 'ws_keeper_changes_left') . pg_test_function_text('includes/workspace/site_keeper_run.php', 'ws_keeper_duty_changes');
	$out = pg_test_php_run('$code = ' . var_export(preg_replace('~require_once\(PG_FUNCTIONS_DIR[^;]*;~', '', $code), true) . ";\n" . <<<'PHP'
define('WS_ASSIST_CHANGES_DEFAULT', 20); $left = 1; $level = 'propose'; $config = array();
function ws_assist_job($id) { return array('id' => $id, 'config' => '{}'); }
function ws_keeper_job_duty($job) { return array('key' => 'a', 'text' => 'x', 'areas' => array('pages' => 'read', 'orders' => $GLOBALS['level'])); }
function ws_assist_changes_cap($box, $proposed) { return max(0, min($box, $proposed + $GLOBALS['left'])); }
function ws_assist_proposed_count($id) { return 0; }
function ws_assist_config_change($id, $change) { $GLOBALS['config'] = $change($GLOBALS['config']); }
function ws_keeper_read_keep($id, $opened) {}
eval($code);
$open = function ($id, $turn) { ws_keeper_call_kept(1, array('order:' . $id), $turn); };
$shut = function () { return $GLOBALS['config']['keeper']['shut'] ?? array(); };
$open(1, 1); $out['one left'] = $shut();
$left = 0; $open(1, 2); $open(2, 3); $open(3, 4); $out['none left'] = $shut();
$out['opened'] = $config['keeper']['opened'];
$left = 1; $open(3, 5); $out['again with one'] = $shut();
$level = 'read'; $left = 0; $open(4, 6); $out['only looks'] = $shut();
echo json_encode($out);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(), $out['one left'] ?? $out);
	pg_assert_same(array('order:2', 'order:3'), $out['none left'], 'the one opened before stays done');
	pg_assert_same(array('order:1', 'order:2', 'order:3'), $out['opened']);
	pg_assert_same(array('order:2'), $out['again with one']);
	pg_assert_same(array('order:2'), $out['only looks'], 'a duty that changes nothing needs none');
}

function test_site_keeper_context_who_reads_for_the_keeper()
{
	$out = site_keeper_context_test_run(<<<'PHP'
require_once $pg_dir . '/includes/workspace/site_keeper_actor.php';
$pdo->exec("INSERT INTO ws_site_keepers VALUES (1, 1, 'set_up', 'ai', '{\"v\":1}', 30, '{\"channel_id\":1}', 5, 1, 5, 1, 5, 1, 0)");
$ask = function ($id) { $owner = ws_ai_asker_owner(array('id' => $id)); return $owner ? array($owner['id'] === PG_SITE_KEEPER_ID ? 'keeper' : $owner['id'], $owner['role'] ?? null) : null; };
$out['outside a run'] = $ask(PG_SITE_KEEPER_ID); $out['a person'] = $ask(5); $out['nobody'] = $ask(0);
$seen = array(); $row = array('assist_job_id' => 1); $state = array(); job(1);
$answer = function () use ($ask, &$seen) { $seen[] = array($ask(PG_SITE_KEEPER_ID), $ask(PG_SITE_KEEPER_ID - 1), $ask(5)); return array('read' => array()); };
foreach (array('acts' => '', 'paused' => "UPDATE ws_site_keepers SET state = 'paused'", 'not allowed' => "UPDATE ws_site_keepers SET state = 'set_up', permission = NULL",
	'ended' => "UPDATE ws_site_keepers SET permission = '{\"v\":1}', state = 'ended', living = NULL", 'none' => 'DELETE FROM ws_site_keepers') as $name => $sql) {
	if ($sql !== '') { $pdo->exec($sql); }
	ws_keeper_tool_run($row, $state, 'read_site', array('kind' => 'orders')); $out[$name] = array_pop($seen);
}
$pdo->exec("INSERT INTO ws_site_keepers VALUES (2, 1, 'set_up', 'ai', '{\"v\":1}', 30, '{\"channel_id\":1}', 5, 1, 5, 1, 5, 1, 0)");
$answer = function () { throw new Exception('broken'); };
try { ws_keeper_tool_run($row, $state, 'read_site', array('kind' => 'orders')); } catch (Exception $e) { $out['broke'] = array($e->getMessage(), $ask(PG_SITE_KEEPER_ID)); }
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(null, array(5, null), null), array($out['outside a run'] ?? null, $out['a person'] ?? $out, $out['nobody'] ?? null));
	pg_assert_same(array(array('keeper', 2), null, array(5, null)), $out['acts'], 'its own number alone, in its run');

	foreach (array('paused', 'ended', 'not allowed', 'none') as $name) {
		pg_assert_same(array(null, null, array(5, null)), $out[$name], $name);
	}

	pg_assert_same(array('broken', null), $out['broke'] ?? null, 'a call that breaks leaves nothing open');
}

// A key, OAuth, a device and a person's session load who asks with
// api_load_owner(), which finds no account under the keeper's number.
function test_site_keeper_context_only_the_reading_tools_read_as_the_keeper()
{
	$callers = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		if ((substr($file->getFilename(), -4) === '.php') && preg_match('/ws_(?:ai_asker_owner|site_keeper_reading)\(/', (string) file_get_contents($file->getPathname()))) {
			$callers[] = $file->getFilename();
		}
	}

	sort($callers);
	pg_assert_same(array('ai_module_reads.php', 'ai_posts.php', 'ai_reads.php', 'record_ai_site.php', 'report_ai.php', 'site_keeper_actor.php', 'site_keeper_context.php'), $callers);
	pg_assert_same(false, strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/owner.php'), 'keeper'));
}

// The gate is asked before a reader, and a duty that does not name what a
// reading holds gets none of it, whichever of the readers would answer.
function test_site_keeper_context_a_reading_the_permission_does_not_hold_reaches_no_reader()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

	$asked = 0;
	$other = ws_keeper_duty(array('key' => 'a', 'text' => 'x', 'can' => true, 'areas' => array('translations' => 'read'), 'reads' => array('order')));

	foreach (ws_assist_reading_rows() as $tool => $kinds) {
		foreach (is_array($kinds) ? array_keys($kinds) : array('') as $kind) {
			$of = ws_assist_reading_of($tool, $kind);

			if ($of['area'] === 'translations') {
				continue;
			}

			$asked++;
			$watched = ws_assist_reading_watched($of, $kind);
			pg_assert_same('off', ws_keeper_gate_allows($other, '', 'read', $watched, $of['area']), $tool . ' ' . $kind);
			pg_assert_same('off', ws_keeper_gate_allows(null, '', 'read', $watched, $of['area']), $tool . ' ' . $kind . ', no duty');
		}
	}

	pg_assert_true($asked > 80, $asked . ' readings asked');

	$run = pg_test_function_source('ws_assist_reading_run');
	$gate = strpos($run, 'ws_assist_gate($job');

	foreach (array('ws_ai_module_reads_read(', 'ws_report_ai_read(', 'ws_ai_reads_read(', 'ws_content_look_tool_run(') as $reader) {
		pg_assert_true(($gate !== false) && (strpos($run, $reader) > $gate), $reader . ' comes after the gate');
	}
}

function test_site_keeper_context_the_empty_memory_has_every_part_a_job_reads()
{
	$keys = function ($source, $from) {
		preg_match_all("/'([a-z]+)'\s*=>/", (string) substr($source, (int) strpos($source, $from), 900), $found);

		return $found[1];
	};
	$given = pg_test_function_source('ws_assist_memory_given');
	preg_match("/\\\$memory = \\\$keeper \? (array\(.*\)) : ws_assist_memory_given\(/", pg_test_function_source('ws_assist_start'), $empty);

	pg_assert_same($keys($given, "return array(\n"), $keys($empty[1] ?? '', 'array('));
}

// A run that sets a wake counts from the hour it began at; the day alone
// stands in every job's brief.
function test_site_keeper_context_says_when_the_run_began()
{
	$given = array('note' => '', 'page' => '', 'common' => '');
	$said = ws_keeper_wake_said($given, '', '', '', array(), ws_keeper_context_settings(''), '2026-03-11 08:30');

	pg_assert_contains("\n\nThis run began at 2026-03-11 08:30 by the site's clock.", $said);
	pg_assert_false(strpos(ws_keeper_wake_said($given, '', '', '', array(), ws_keeper_context_settings('')), 'began at'));
}

// What stands done of a duty's list: the runs before that were cut, as far
// back as the last one that came to its own end.
function test_site_keeper_context_goes_on_with_the_list_of_the_runs_before()
{
	$out = site_keeper_context_test_run(<<<'PHP'
require_once $pg_dir . '/includes/workspace/site_keeper_goes_on.php';
$ran = function ($id, $opened, $last, $set = array()) { return job($id, $set + array('log' => '{"kind":"stopped","values":{"why":"steps"}}', 'config' => json_encode(array('keeper' => array('opened' => $opened, 'last' => $last))))); };
$now = function ($id, $wake = 'at:1') { return array('id' => $id, 'flow_id' => 1, 'node_id' => 'd_a', 'actor_id' => 900, 'config' => json_encode(array('keeper_run' => array('wake' => $wake)))); };
$ran(1, array('order:1'), array());
$ran(2, array('order:2'), array(), array('log' => null));
$out['ended'] = ws_keeper_pass($now(3), true);
$ran(3, array('order:3', 'order:4', 'order:5'), array('order:5'));
$ran(4, array('order:90'), array(), array('status' => 'failed', 'outcome' => 'failed', 'log' => '{"kind":"failed"}'));
$ran(5, array('order:91'), array(), array('node_id' => 'd_b'));
$ran(6, array('order:92'), array(), array('trial' => 1));
$ran(7, array('order:93'), array()); $pdo->exec("INSERT INTO ws_flow_runs (id, start_key) VALUES (7, 'event:9')");
$ran(8, array('order:5', 'order:6', 'order:7'), array('order:6', 'order:7'), array('status' => 'waiting', 'finished_at' => 0));
$out['goes on'] = ws_keeper_pass($now(9), true);
$out['one matter'] = array(ws_keeper_pass($now(9, 'event:12'), true)['runs'], ws_keeper_pass($now(9, 'wake:12'), true)['runs']);
$out['events alone'] = ws_keeper_pass($now(9, 'event:12'), false)['runs'];
$ran(9, array('order:94'), array('order:94')); $ran(10, array('order:95'), array(), array('log' => null)); $pdo->exec("INSERT INTO ws_flow_runs (id, start_key, context) VALUES (9, 'manual:c', '{\"by_hand\":5,\"told\":\"Order 94\"}'), (10, 'manual:d', '{\"by_hand\":5,\"told\":\"Order 95\"}')");
$out['orders between'] = ws_keeper_pass($now(11), true);
// Whose run it is asks for the keeper's own number.
function ws_flow_run($id) { return db_items('SELECT * FROM ws_flow_runs WHERE id = ' . (int) $id)[0] ?? null; }
function ws_flow_run_context($run) { return json_decode((string) $run['context'], true); }
$pdo->exec("INSERT INTO ws_flow_runs (id, start_key, context) VALUES (12, 'manual:e', '{\"by_hand\":5,\"told\":\"Order 96\"}'), (13, 'manual:f', '{\"by_hand\":5}')");
$ran(13, array('order:7'), array(), array('actor_id' => PG_SITE_KEEPER_ID));
$out['its own order'] = array(ws_keeper_pass(array('run_id' => 12, 'actor_id' => PG_SITE_KEEPER_ID) + $now(14, 'manual:e'), true)['runs'], ws_keeper_pass(array('run_id' => 13, 'actor_id' => PG_SITE_KEEPER_ID) + $now(14, 'manual:f'), true)['runs']);
$pdo->exec('DELETE FROM ws_assist_jobs WHERE id > 8'); $pdo->exec('DELETE FROM ws_flow_runs WHERE id > 8');
$ran(9, array('order:8'), array(), array('actor_id' => PG_SITE_KEEPER_ID));
// Run 12 is the site's own wake after a cut run, run 13 one the assistant set.
$pdo->exec("INSERT INTO ws_flow_runs (id, start_key) VALUES (12, 'wake:4'), (13, 'wake:5')");
$listed = array('keeper_run' => array('wake' => 'wake:4', 'in_list' => true));
$out['by a wake'] = array(ws_keeper_pass(array('config' => json_encode($listed)) + $now(12), true)['runs'], ws_keeper_pass($now(12, 'wake:5'), true)['runs']);
$ran(11, array('order:9', 'order:10'), array()); $out['after the button'] = ws_keeper_pass($now(12), true)['runs']; db_items("DELETE FROM ws_assist_jobs WHERE id = 11");
job(12, array('log' => '{"kind":"stopped","values":{"why":"steps"}}', 'config' => json_encode($listed + array('keeper' => array('opened' => array('order:8')))))); $ran(13, array('order:96'), array());
$out['after a wake'] = array(ws_keeper_pass($now(14), true)['runs'], in_array('order:8', ws_keeper_pass($now(14), true)['done'], true), in_array('order:96', ws_keeper_pass($now(14), true)['done'], true));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('runs' => 0, 'done' => array(), 'open' => array()), $out['ended'] ?? $out, 'the run before ended by itself');
	pg_assert_same(array('runs' => 2, 'done' => array('order:3', 'order:4', 'order:5'), 'open' => array('order:6', 'order:7')), $out['goes on'], 'one that waits for a person was cut too; a failed one closes nothing');
	pg_assert_same(array(0, 0), $out['one matter']);
	pg_assert_same(3, $out['events alone'], 'a duty with no wake by the clock');
	pg_assert_same($out['goes on'], $out['orders between'], 'a person\'s order is no part of the list and closes none');
	pg_assert_same(array(0, 1), $out['its own order'], '"Run now" does the duty\'s own work');
	pg_assert_same(array(2, 0), $out['by a wake'], 'the site\'s own wake goes on with the list, one for a matter does not');
	pg_assert_same(3, $out['after the button'], 'a run that is no wake counts');
	pg_assert_same(array(3, true, false), $out['after a wake']);
}

// A list longer than one run, over days: each run reads the list anew, opens
// what stands in it unopened and is cut. No record is left out, none is done
// twice, and once the list is through it begins anew.
function test_site_keeper_context_a_list_longer_than_a_run_is_gone_through()
{
	$out = site_keeper_context_test_run(<<<'PHP'
$settings = json_encode(array('records' => 50, 'calls' => 500));
$answer = function ($name, $args) {
	if ($name === 'read_record') { return array('name' => 'Order'); }
	$from = (int) ($args['cursor'] ?? 0); $rows = array();
	for ($id = $from + 1; $id <= min(95, $from + $args['limit']); $id++) { $rows[] = array('tag' => '<#order:' . $id . '>'); }
	return array('kind' => 'orders', 'total' => 95, 'read' => array('has_more' => $from + $args['limit'] < 95) + (($from + $args['limit'] < 95) ? array('next_cursor' => (string) ($from + $args['limit'])) : array()) + array('data' => $rows));
};
for ($day = 1; $day <= 5; $day++) {
	job($day, array('status' => 'running', 'finished_at' => 0)); $state = array(); $opened = array(); $turn = 0; $cursor = array(); $calls = 0; $more = true; $list = array();
	// 28 turns of tools: one reads a page, each of the others opens one record.
	while (($turn < 28) && ($list || $more)) {
		$row = array('assist_job_id' => $day, 'ai_steps' => $turn++);
		if (!$list) {
			$page = ws_keeper_tool_run($row, $state, 'read_site', array('kind' => 'orders') + $cursor); $calls++;
			foreach ($page['read']['data'] as $one) { if (empty($one['opened_before'])) { $list[] = (int) preg_replace('/\D/', '', $one['tag']); } }
			$more = !empty($page['read']['has_more']); $cursor = $more ? array('cursor' => $page['read']['next_cursor']) : array(); continue;
		}
		$opened[] = $id = array_shift($list); ws_keeper_tool_run($row, $state, 'read_record', array('type' => 'order', 'id' => $id));
	}
	$cut = $list || $more;
	$pdo->exec("UPDATE ws_assist_jobs SET status = 'done', finished_at = 1, log = " . ($cut ? "'{\"kind\":\"stopped\",\"values\":{\"why\":\"steps\"}}'" : 'NULL') . " WHERE id = $day");
	$out[$day] = array(reset($opened), end($opened), count($opened), $calls, $cut);
}
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(1, 26, 26, 2, true), $out[1] ?? $out);
	pg_assert_same(array(26, 51, 26, 2, true), $out[2], 'begins at the one the last turn opened, with no turn spent on the page that is done');
	pg_assert_same(array(51, 76, 26, 2, true), $out[3]);
	pg_assert_same(array(76, 95, 20, 2, false), $out[4], 'the list is through');
	pg_assert_same(array(1, 26, 26, 2, true), $out[5], 'and begins anew');
}
