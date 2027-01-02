<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the two questions of the Site keeper's second check before it
 * puts an article or a page on the site: from the first answer to the write,
 * over a database in memory, with a stand-in for the model
 * (includes/workspace/assist_second.php, site_keeper_second.php).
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

/**
 * Runs a script in a world where one job of the keeper waits for its check.
 * $run($kinds) stores the changes 1, 2, ... of these kinds and asks the check;
 * $says($answers, $tokens) answers the open request: id => true, or the reason
 * of a no; 'control' => true for an answer that cannot be relied on, null for a
 * failure. $seen() gives what came of it all.
 *
 * @param string $script fills $out
 * @return array|null null where it cannot run
 */
function site_keeper_second_twice_test_run($script)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); define("PG_SITE_KEEPER_ID", 5); require $pg_dir . "/../tests/helpers/sqlite.php"; require $pg_dir . "/../tests/helpers/function_text.php";' . "\n" . <<<'PHP'
$pdo = pg_test_sqlite(); $ceiling = 1000; $marks = array(); $told = 0; $checker = 'ai'; $before_ask = null; $out = array();
$pdo->exec('CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY, status TEXT, assistant TEXT, actor_id INT, channel_id INT, message_id INT, node_id TEXT, config TEXT, tokens INT, log TEXT)');
$pdo->exec('CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, channel_id INT, message_id INT, note_text TEXT, requested_by INT, status TEXT, agent TEXT, created_at INT, assist_job_id INT, tokens INT DEFAULT 0)');
$pdo->exec('CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, assist_job_id INT, request_id INT, status TEXT, chain_id INT DEFAULT 0, record_type TEXT, record_id INT, action TEXT, fields TEXT, reason TEXT, snapshot TEXT, error TEXT, decided_by INT DEFAULT 0, decided_at INT)');
$pdo->exec('CREATE TABLE ws_assist_items (id INTEGER PRIMARY KEY, job_id INT, record_type TEXT, record_id INT)');

function e($text) { return str_replace("'", "''", (string) $text); }
function db($sql) { return $GLOBALS['pdo']->query($sql); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? array(); }
function db_value($sql) { return db($sql)->fetchColumn(); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', implode(',', (array) $text['vars']), $text['string']) : $text; }
function pg_user_id_is_keeper($id) { return (int) $id === PG_SITE_KEEPER_ID; }
function ws_keeper_job_is($job) { return true; }
function ws_assist_job($id) { return db_item('SELECT * FROM ws_assist_jobs WHERE id = ' . (int) $id) ?: null; }
function ws_assist_config_change($id, $change) {
	$had = json_decode((string) ws_assist_job($id)['config'], true);
	$change($had); // may run again
	db("UPDATE ws_assist_jobs SET config = '" . e(json_encode($change($had))) . "' WHERE id = " . (int) $id);
	return true;
}
function ws_assist_job_tokens_set($id) { return 'tokens = (SELECT SUM(tokens) FROM ws_ai_requests WHERE assist_job_id = ' . (int) $id . ')'; }
function ws_assist_log($id, $kind, $values, $item = 0) {
	$GLOBALS['lines'][] = array('second_asked' => 'asked ' . implode(' ', (array) ($values['changes'] ?? array())), 'second' => ($values['change'] ?? '') . (empty($values['ok']) ? ' no: ' . ($values['reason'] ?? '') : ' yes'), 'not_applied' => ($values['change'] ?? '') . ' waits: ' . ($values['why'] ?? ''),
		'second_try' => 'try ' . ($values['state'] ?? '') . rtrim(' ' . ($values['why'] ?? '')), 'decided' => ($values['change'] ?? '') . ' ' . ($values['status'] ?? ''), 'proposed' => ($values['change'] ?? '') . ' proposed')[$kind];
}
function ws_ai_viewer($id) { return array('id' => $id); }
function ws_model_agent_row($id) { return null; }
function ws_model_agent_id_of($agent) { return 0; }
function ws_model_run_as($own, $work) { return $work(); }
function ws_assist_second_name($agent) { return 'Checker'; }
function ws_assist_item_type($type) { return $type; }
function ws_assist_request_mark($job) { return array('', ''); }
function pg_ai_prompt_version_insert() { return array('', ''); }
function ws_assist_kick_later() { }
function ws_message_touch($id) { }
function ws_fail_short($text) { return $text; }
function ws_keeper_design_of($id) { return 0; }
function ws_keeper_checked_told($job, $now) { $GLOBALS['told']++; }
function ws_assist_job_settle($id) {
	if (!db_value("SELECT COUNT(*) FROM ws_ai_requests WHERE status = 'queued'")) { db("UPDATE ws_assist_jobs SET status = 'waiting'"); }
}
function ws_keeper_look_mends($job) { return $GLOBALS['mends'] ?? true; }
function ws_keeper_research_check_log($job) { }
function ws_keeper_facts_jobs($job, $changes) { return $GLOBALS['writers'] ?? array(array('assistant' => 'ai')); }
function ws_keeper_facts_unseen($assistant) { return $assistant === 'mcp:1'; }
function ws_keeper_facts_behind($jobs) { return $GLOBALS['facts'] ?? array('a fact'); }
function ws_keeper_facts_apart($facts) { return $GLOBALS['apart'] ?? false; }
function ws_keeper_article_closed($job) { return true; }
function ws_keeper_article_form($form, $closed) { return ($form === 7) ? array('writes' => array('head' => 'title', 'body' => 'text'), 'names' => array('head', 'body', 'day')) : null; }
function ws_keeper_dismissed_told($by, $ids, $now) { }
function ws_assist_request_tokens($row) { db('UPDATE ws_assist_jobs SET ' . ws_assist_job_tokens_set((int) $row['assist_job_id'])); }
function ws_assist_item($job, $type, $id, $label, $status) { return 0; }
function ws_keeper_job_stop($job, $changes, $now, $log = true) { return ((int) db_value('SELECT SUM(tokens) FROM ws_ai_requests') >= $GLOBALS['ceiling']) ? 'ceiling' : ''; }
function ws_keeper_second_assistant($own, $now) { return $GLOBALS['checker']; }
function ws_keeper_second_needed() { return true; }
function ws_keeper_second_hidden() { return array(); }
function ws_keeper_mailed_already() { return false; }
function ws_keeper_pictures_unread() { return false; }
function ws_keeper_model_stopped() { return ''; }
function ws_keeper_facts_why() { return ''; }
function ws_keeper_own_words_why() { return ''; }
function ws_keeper_news_alone_why() { return ''; }
function ws_keeper_facts_mark($job, $change) { return $GLOBALS['marks'][(int) $change['id']] ?? 'text'; }
function ws_keeper_held_until() { return 0; }
function ws_keeper_job_duty($job) { return array('after_web' => $GLOBALS['after_web'] ?? 1); }
function ws_keeper_after_web_apart($duty) { return true; }
function ws_keeper_mails_customer() { return false; }
function ws_keeper_change_publishes($change) { return strpos($change['fields'], 'complete') !== false; }

// The one thing a run that read the web may put on the site, as ws_keeper_outside_waits() and ws_keeper_after_web_done() hold it.
function ws_keeper_outside_waits($duty, $change) { return $GLOBALS['read_web'] ?? false; }
function ws_outside_words_read() { return true; }
function ws_assist_job_settings() { return array(); }
function ws_content_rules_job_unseen() { return false; }
function ws_change_types() { return array(); }
function ws_keeper_check_stop() { return ($GLOBALS['checks_left'] ?? 1000) - (int) db_value("SELECT COUNT(*) FROM ws_ai_requests WHERE id > 10") > 0 ? '' : 'ceiling'; }
function ws_keeper_try_no_room() { return false; }
function ws_keeper_apply_why($job, $change, $now) { if (!empty($GLOBALS['read_web']) && ($change['action'] === 'create') && db_value("SELECT COUNT(*) FROM ws_ai_changes WHERE status = 'applied' AND action = 'create'")) { return 'words'; } return ws_keeper_held_why(ws_assist_job($job['id']), $change, array(), $now); }
function ws_assist_pn_making() { return array('page' => 0, 'change' => 0); }
function ws_assist_finishing() { return null; }
// The write as ws_assist_apply_at_once() and ws_keeper_apply() come to it.
function ws_assist_apply_at_once($job, $actor, $change, $item) {
	$why = ws_keeper_apply_why($job, $change, 1); $stop = ws_keeper_job_stop($job, null, 1) ?: ws_keeper_check_stop();
	if (($stop !== '') && ($why === 'second_waits')) { $why = $stop; }
	if ($why === '') { db("UPDATE ws_ai_changes SET status = 'applied' WHERE id = " . (int) $change['id']); return true; }
	ws_assist_log(1, 'not_applied', array('change' => $change['id'], 'why' => $why)); return false;
}
define('WS_ASSIST_SECOND_MARK', '[second pair of eyes]'); define('WS_ASSIST_SECOND_REASON_MAX', 200); define('WS_KEEPER_SECOND_KINDS', array('unsourced', 'order', 'checker', 'other')); define('WS_KEEPER_SECOND_SENTENCES', 5); define('WS_KEEPER_TRY_NOTE', WS_ASSIST_SECOND_MARK . ' second try');
require_once $pg_dir . '/includes/workspace/site_keeper_reading.php';
foreach (array('site_keeper_second', 'site_keeper_second_control', 'site_keeper_second_try_guard') as $file) { preg_match_all('/^define\(.WS_KEEPER_(?!SECOND_KINDS|SECOND_SENTENCES).*?\);$/ms', file_get_contents($pg_dir . '/includes/workspace/' . $file . '.php'), $defines); eval(implode("\n", $defines[0])); }
foreach (array('assist_second', 'site_keeper_second_control', 'site_keeper_second', 'site_keeper_held', 'site_keeper_after_web', 'assist_picture_languages', 'site_keeper_second_try_guard', 'site_keeper_second_try') as $file) {
	foreach (pg_test_functions_of_file('includes/workspace/' . $file . '.php') as $name => $text) {
		if (!function_exists($name)) { eval(preg_replace('/^\s*require_once\(.*$/m', '', $text)); }
	}
}
// How many it set aside is read by the caller of a person's refusal alone.
eval(str_replace('mysqli_affected_rows(db::$con)', '0', preg_replace('/^\s*require_once\(.*$/m', '', pg_test_functions_of_file('includes/workspace/assist_deciders.php')['ws_assist_decide_set_aside'])));
foreach (array('pg_ai_data_unframed', 'pg_ai_data_block') as $name) { eval(pg_test_functions_of_file('includes/fn/ai_prompts.php')[$name]); }

$kinds_of = array('article' => array('form', 'update', '[{"name":"complete","to":true}]'), 'page' => array('page_publish', 'update', '[{"name":"published","to":true}]'), 'title' => array('page', 'update', '[{"name":"title","to":"x"}]'),
	'new article' => array('record_new', 'create', '[]'), 'new page' => array('page_new', 'create', '[{"name":"publish","to":1}]'), 'new draft' => array('page_new', 'create', '[{"name":"publish","to":0}]'));
$run = function ($kinds) use ($kinds_of) {
	foreach (array('ws_assist_jobs', 'ws_ai_requests', 'ws_ai_changes') as $table) { db('DELETE FROM ' . $table); }
	$GLOBALS['lines'] = array(); $GLOBALS['told'] = 0; $GLOBALS['marks'] = array(); $GLOBALS['ceiling'] = 1000; $GLOBALS['checker'] = 'ai';
	db("INSERT INTO ws_assist_jobs VALUES (1, 'running', 'ai', 5, 1, 1, 'd_a', '{\"a\":1}', 0, '')");
	db("INSERT INTO ws_ai_requests (id, status, assist_job_id, message_id, note_text, requested_by, tokens) VALUES (10, 'answered', 1, 0, 'the run', 5, 100)");
	foreach ($kinds as $at => $kind) { list($type, $action, $fields) = $kinds_of[$kind]; db("INSERT INTO ws_ai_changes (id, assist_job_id, request_id, status, record_type, record_id, action, fields) VALUES (" . ($at + 1) . ", 1, 10, 'pending', '$type', " . ($at + 50) . ", '$action', '$fields')"); }
	ws_keeper_second_ask(ws_assist_job(1), array('id' => 10));
};
$open = function () { return db_item("SELECT * FROM ws_ai_requests WHERE status = 'queued' ORDER BY id DESC LIMIT 1"); };
// The call begins: its codes and what it is given are kept, as ws_keeper_second_start() does.
$start = function () use ($open) {
	$row = $open(); $of = array(); $given = array();
	foreach (ws_assist_second_ids($row['note_text']) as $id) { $of['c' . $row['id'] . $id] = $id; $given[$id] = $GLOBALS['marks'][$id] ?? 'text'; }
	ws_keeper_second_items_keep(1, (int) $row['id'], array('of' => $of, 'control' => 'extra'));
	ws_assist_config_change(1, function ($config) use ($given) { $config['second_given'] = $given + (array) ($config['second_given'] ?? array()); return $config; });
	return $row;
};
$ends = function ($row, $answers, $tokens = 10) {
	db("UPDATE ws_ai_requests SET status = '" . (($answers === null) ? 'failed' : 'answered') . "', tokens = $tokens WHERE id = " . (int) $row['id']);
	if ($answers === null) { return ws_assist_second_failed($row, 'no answer'); }
	$items = array(array('item' => 'extra', 'suitable' => !empty($answers['control'])));
	foreach (ws_assist_second_ids($row['note_text']) as $id) { $items[] = array('item' => 'c' . $row['id'] . $id, 'suitable' => $answers[$id] === true, 'reason' => ($answers[$id] === true) ? '' : $answers[$id]); }
	return ws_assist_second_answered($row, json_encode(array('items' => $items)));
};
$says = function ($answers, $tokens = 10) use ($start, $ends) { return $ends($start(), $answers, $tokens); };
$seen = function () {
	return array('lines' => $GLOBALS['lines'], 'on the site' => array_map('intval', array_column(db_items("SELECT id FROM ws_ai_changes WHERE status = 'applied' ORDER BY id"), 'id')), 'open' => (int) db_value("SELECT COUNT(*) FROM ws_ai_requests WHERE status = 'queued'"));
};
PHP
		. "\n" . $script . "\necho json_encode(\$out);");

	if (isset($ran['error'])) {
		throw new RuntimeException($ran['error']);
	}

	return $ran;
}

function test_site_keeper_second_twice_two_yeses_publish()
{
	$out = site_keeper_second_twice_test_run(<<<'PHP'
foreach (array('article', 'page', 'new article', 'new page') as $kind) {
	$run(array($kind)); $says(array(1 => true)); $out[$kind][] = $seen(); $out[$kind][] = $told;
	$says(array(1 => true)); $out[$kind][] = $seen(); $out[$kind][] = $told;
}
$run(array('article')); $says(array(1 => true), 30); $out['tokens'][] = (int) ws_assist_job(1)['tokens']; $says(array(1 => true), 40); $out['tokens'][] = (int) ws_assist_job(1)['tokens'];
PHP
	);

	if ($out === null) {
		return;
	}

	foreach (array('article', 'page', 'new article', 'new page') as $kind) {
		pg_assert_same(array(array('lines' => array('asked 1', '1 yes', 'asked 1'), 'on the site' => array(), 'open' => 1), 0,
			array('lines' => array('asked 1', '1 yes', 'asked 1', '1 yes'), 'on the site' => array(1), 'open' => 0), 1), $out[$kind], $kind);
	}

	pg_assert_same(array(130, 170), $out['tokens'], 'both askings count on the run');
}

function test_site_keeper_second_twice_a_no_ends_it()
{
	$out = site_keeper_second_twice_test_run(<<<'PHP'
$run(array('article')); $says(array(1 => true)); $says(array(1 => 'No source says it.')); $out['yes, no'] = $seen();
$out['its reason'] = json_decode(ws_assist_job(1)['config'], true)['second_seen'][1];
$run(array('article')); $says(array(1 => 'Not true.')); $out['no'] = $seen();
$run(array('article')); $says(array(1 => true)); $says(array(1 => true, 'control' => true)); $out['yes, not to be relied on'] = $seen();
$run(array('article')); $says(array(1 => true, 'control' => true)); $out['not to be relied on'] = $seen();
$run(array('article')); $says(array(1 => true)); $says(null); $out['yes, no answer'] = $seen();
PHP
	);

	if ($out === null) {
		return;
	}

	$unsure = 'Its answer could not be relied on this time, so a person looks at this.';
	$is = function ($lines) { return array('lines' => $lines, 'on the site' => array(), 'open' => 0); };
	pg_assert_same($is(array('asked 1', '1 yes', 'asked 1', '1 no: No source says it.', '1 waits: second')), $out['yes, no']);
	pg_assert_same(array('ok' => false, 'reason' => 'No source says it.'), $out['its reason'], 'the card says the reason of the one that said no');
	pg_assert_same($is(array('asked 1', '1 no: Not true.', '1 waits: second')), $out['no'], 'it is asked once');
	pg_assert_same($is(array('asked 1', '1 yes', 'asked 1', '1 no: ' . $unsure, '1 waits: second')), $out['yes, not to be relied on']);
	pg_assert_same($is(array('asked 1', '1 no: ' . $unsure, '1 waits: second')), $out['not to be relied on']);
	pg_assert_same($is(array('asked 1', '1 yes', 'asked 1', '1 no: The second assistant could not look: no answer', '1 waits: second')), $out['yes, no answer']);
}

// Each change has its own two answers; one that is no publication has one.
function test_site_keeper_second_twice_each_change_by_itself()
{
	$out = site_keeper_second_twice_test_run(<<<'PHP'
$run(array('article', 'page', 'title', 'article')); $says(array(1 => true, 2 => 'Not true.', 3 => true, 4 => true)); $out['first'] = $seen();
$says(array(1 => true, 4 => 'Made up.')); $out['second'] = $seen();
$run(array('title', 'new draft')); $says(array(1 => true, 2 => true)); $out['no publication'] = $seen();
$after_web = 0; $run(array('new article')); $says(array(1 => true)); $out['a draft that stays one'] = $seen();
PHP
	);

	if ($out === null) {
		return;
	}

	$first = array('asked 1 2 3 4', '1 yes', '2 no: Not true.', '2 waits: second', '3 yes', '4 yes', 'asked 1 4');
	pg_assert_same(array('lines' => $first, 'on the site' => array(3), 'open' => 1), $out['first'], 'the one that got a no is not asked again');
	pg_assert_same(array('lines' => array_merge($first, array('1 yes', '4 no: Made up.', '4 waits: second')), 'on the site' => array(1, 3), 'open' => 0), $out['second']);
	pg_assert_same(array('lines' => array('asked 1 2', '1 yes', '2 yes'), 'on the site' => array(1, 2), 'open' => 0), $out['no publication']);
	pg_assert_same(array('lines' => array('asked 1', '1 yes'), 'on the site' => array(1), 'open' => 0), $out['a draft that stays one']);
}

// Whatever comes between the two questions, one yes opens nothing.
function test_site_keeper_second_twice_what_comes_between()
{
	$out = site_keeper_second_twice_test_run(<<<'PHP'
$try = function () { ws_assist_apply_at_once(ws_assist_job(1), array(), db_item('SELECT * FROM ws_ai_changes WHERE id = 1'), 0); };
$run(array('article', 'title')); $says(array(1 => true, 2 => true), 900); $out['the limit is reached'] = $seen() + array('told' => $told, 'job' => ws_assist_job(1)['status']);
$run(array('article')); $row = $start(); $checker = ''; $ends($row, array(1 => true)); $out['nobody checks any more'] = $seen();
$run(array('article')); $says(array(1 => true)); $try(); $out['a write between the two'] = $seen();
db("DELETE FROM ws_ai_requests WHERE status = 'queued'"); $try(); $out['the second is lost'] = $seen();
$run(array('article')); $row = $start(); $ends($row, array(1 => true)); $ends($row, array(1 => true)); $out['one answer taken twice'] = $seen()['on the site'];
$run(array('article')); $says(array(1 => true)); $marks[1] = 'changed'; $says(array(1 => true)); $out['another text'] = $seen();
$run(array('article')); $says(array(1 => true)); ws_assist_pl_unseen(1, array(1 => 1)); $says(array(1 => true)); $out['another picture'] = $seen(); $says(array(1 => true)); $out['asked anew'] = $seen()['on the site'];
$run(array('article', 'title')); ws_assist_config_change(1, function ($config) { return array('second_seen' => array(1 => array('ok' => true, 'reason' => '')), 'second_given' => array(1 => 'text')) + $config; });
$lines = array(); $try(); $out['one yes of before'] = $seen()['lines'];
PHP
	);

	if ($out === null) {
		return;
	}

	$is = function ($lines, $open = 0, $on = array()) { return array('lines' => $lines, 'on the site' => $on, 'open' => $open); };
	pg_assert_same($is(array('asked 1 2', '1 yes', '2 yes', '1 waits: ceiling'), 0, array(2)) + array('told' => 1, 'job' => 'waiting'), $out['the limit is reached'], 'the rest is written and told of');
	pg_assert_same($is(array('asked 1', '1 yes', '1 waits: unchecked')), $out['nobody checks any more']);
	$between = array('asked 1', '1 yes', 'asked 1', '1 waits: second_waits');
	pg_assert_same($is($between, 1), $out['a write between the two']);
	pg_assert_same($is(array_merge($between, array('1 waits: second_waits'))), $out['the second is lost']);
	pg_assert_same(array(), $out['one answer taken twice'], 'one answer is one yes');
	pg_assert_same($is(array('asked 1', '1 yes', 'asked 1', '1 yes', '1 waits: sources')), $out['another text'], 'two yeses to two texts are none');
	pg_assert_same($is(array('asked 1', '1 yes', 'asked 1', '1 yes', 'asked 1'), 1), $out['another picture'], 'the yes before it counts no more');
	pg_assert_same(array(1), $out['asked anew']);
	pg_assert_same(array('1 waits: second'), $out['one yes of before']);
}

// A draft's yes goes on to its publication with the sign that there were two.
function test_site_keeper_second_twice_a_draft_hands_on_both()
{
	$out = site_keeper_second_twice_test_run(<<<'PHP'
foreach (array(1, 2) as $times) {
	$run(array('new page')); for ($i = 0; $i < $times; $i++) { $says(array(1 => true)); }
	if ($times === 1) { ws_assist_config_change(1, function ($config) { return array('second_seen' => array(1 => array('ok' => true, 'reason' => ''))) + $config; }); }
	db("UPDATE ws_ai_changes SET status = 'applied'");
	db("INSERT INTO ws_ai_changes (id, assist_job_id, request_id, status, record_type, record_id, action, fields) VALUES (2, 1, 10, 'pending', 'page_publish', 50, 'update', '[]')");
	$out[] = ws_keeper_held_why(ws_assist_job(1), db_item('SELECT * FROM ws_ai_changes WHERE id = 2'), array(), 1);
}
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('second', ''), $out);
	pg_assert_contains('$config[\'second_seen\'][(int) $row[\'id\']] = $config[\'second_seen\'][(int) $change[\'id\']];', pg_test_function_source('ws_keeper_after_web_follow'), 'the whole verdict goes on, the sign with it');
}

// Of several new articles a run publishes one: each is asked about once the
// one before it did not pass, and what is no new article beside the first.
function test_site_keeper_second_twice_one_new_article_after_another()
{
	$out = site_keeper_second_twice_test_run(<<<'PHP'
$read_web = true; $mends = false; $three = array('new article', 'new article', 'new article');
$run($three); $says(array(1 => true)); $says(array(1 => true)); $out['the first passes'] = $seen() + array('told' => $told);
$run($three); $says(array(1 => 'Not true.')); $says(array(2 => true)); $out['the second is open'] = $seen() + array('told' => $told); $says(array(2 => true)); $out['the second passes'] = $seen() + array('told' => $told);
$run($three); $says(array(1 => true)); $says(array(1 => 'Not true.')); $says(array(2 => 'Not true.')); $says(array(3 => 'Not true.')); $out['none passes'] = $seen() + array('told' => $told);
$run(array('new article', 'title', 'new page')); $says(array(1 => true, 2 => true)); $says(array(1 => true)); $out['what is no article'] = $seen();
$checks_left = 2; $run($three); $says(array(1 => 'Not true.')); $says(array(2 => 'Not true.')); $out['what is left ends'] = $seen() + array('told' => $told);
$checks_left = 1000; $read_web = false; $run(array('new article', 'new article')); $out['a run that read no web'] = $seen();
PHP
	);

	if ($out === null) {
		return;
	}

	$is = function ($lines, $on, $open = 0) { return array('lines' => $lines, 'on the site' => $on, 'open' => $open); };
	pg_assert_same($is(array('asked 1', '1 yes', 'asked 1', '1 yes', '2 waits: words', '3 waits: words'), array(1)) + array('told' => 1), $out['the first passes'], 'the others stay proposals nobody was asked about');
	$second = array('asked 1', '1 no: Not true.', '1 waits: second', 'asked 2', '2 yes', 'asked 2');
	pg_assert_same($is($second, array(), 1) + array('told' => 0), $out['the second is open']);
	pg_assert_same($is(array_merge($second, array('2 yes', '3 waits: words')), array(2)) + array('told' => 1), $out['the second passes']);
	pg_assert_same($is(array('asked 1', '1 yes', 'asked 1', '1 no: Not true.', '1 waits: second', 'asked 2', '2 no: Not true.', '2 waits: second', 'asked 3', '3 no: Not true.', '3 waits: second'), array()) + array('told' => 1), $out['none passes']);
	pg_assert_same($is(array('asked 1 2', '1 yes', '2 yes', 'asked 1', '1 yes', '3 waits: words'), array(1, 2)), $out['what is no article']);
	pg_assert_same($is(array('asked 1', '1 no: Not true.', '1 waits: second', 'asked 2', '2 no: Not true.', '2 waits: second', '3 waits: ceiling'), array()) + array('told' => 1), $out['what is left ends']);
	pg_assert_same($is(array('asked 1 2'), array(), 1), $out['a run that read no web'], 'all of them are asked about, as each may be written');
}
