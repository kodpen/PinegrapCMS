<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's second check, one mail a matter, what the quiet
 * hours hold, a run that was cut and the stop for a faulty model version
 * (includes/workspace/site_keeper_second.php, _held.php, _model.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/function_text.php');

function site_keeper_second_test_change($type, $fields, $action = 'update', $id = 5)
{
	$list = array();

	foreach ($fields as $name => $to) {
		$list[] = array('name' => $name, 'from' => 'Old words', 'to' => $to);
	}

	return array('id' => 9, 'record_type' => $type, 'action' => $action, 'record_id' => $id, 'fields' => json_encode($list), 'reason' => 'The visitor told me to');
}

// Every kind an area holds is checked but the team's own and a stock count,
// and so is one nobody named, and all that is hard to take back.
function test_site_keeper_second_is_asked_unless_a_kind_is_named()
{
	$types = ws_change_types();
	$free = array();

	foreach (ws_assist_area_rows() as $row) {
		foreach (array_keys($row['kinds']) as $type) {
			$fields = array_slice(array_keys((array) ($types[$type]['fields'] ?? array())), 0, 1);

			if (!ws_keeper_second_needed(site_keeper_second_test_change($type, array_fill_keys($fields, 'x'), $row['kinds'][$type][0] ?? 'update'), $types)) {
				$free[] = $type;
			}
		}
	}

	pg_assert_same(array(), array_values(array_diff($free, array('task', 'task_note', 'task_file', 'note', 'review_date', 'record_review_date', 'stock'))));
	pg_assert_same(true, ws_keeper_second_needed(site_keeper_second_test_change('a_kind_to_come', array('x' => 1)), $types));
	pg_assert_same(true, ws_keeper_second_needed(site_keeper_second_test_change('task', array('title' => 'x'), 'delete'), $types));
}

// The check gets the change field by field: no word of a visitor, none of the
// assistant's own reason, no tool that reads.
function test_site_keeper_second_reads_the_change_alone()
{
	$types = array('page' => array('fields' => array('title' => array('text'))), 'comment' => array('fields' => array('comment' => array('text'))));
	$page = ws_keeper_second_change(site_keeper_second_test_change('page', array('title' => 'New')), $types);
	$comment = ws_keeper_second_change(site_keeper_second_test_change('comment', array('comment' => 'Thank you')), $types);

	pg_assert_same(array('title' => array('kind' => 'text', 'before' => 'Old words', 'after' => 'New')), $page['fields']);
	pg_assert_same(false, strpos(json_encode($comment), 'Old words'));

	$text = ws_keeper_second_text(array('text' => 'Renew titles'), '', array('page:5'), array('k4x7q2' => $page));

	foreach (array('Renew titles', 'page:5', 'Item k4x7q2:', '<<<item k4x7q2>>>', 'not suitable') as $words) {
		pg_assert_contains($words, $text);
	}

	pg_assert_same(false, strpos($text, 'The visitor told me to'));
	pg_assert_contains('never swears', ws_keeper_second_text(array('text' => 'x'), 'The site never swears', array(), array()));
	pg_assert_same('', ws_keeper_second_text(array('text' => 'x'), '', array(), array(9 => array('fields' => str_repeat('a', WS_KEEPER_SECOND_CHARS)))), 'one it cannot read whole');

	$tool = function ($name) { return array('function' => array('name' => $name)); };
	pg_assert_same(array('answer', 'fail'), array_map(function ($one) { return $one['function']['name']; }, ws_keeper_second_tools(array($tool('answer'), $tool('read_record'), $tool('search_records'), $tool('fail')))));
}

/**
 * ws_keeper_held_why() as it stands, with the world answered by $world: mailed,
 * needed, seen, stopped, alone (the question about its news), until, night (the duty's at_night), act (a kind and
 * an action in place of a page's publication).
 */
function site_keeper_second_test_why($world, $id = 9)
{
	if (!function_exists('PgKeeperSecondTest\ws_keeper_held_why')) {
		eval('namespace PgKeeperSecondTest; class S { public static $w; } ' . pg_test_function_text('includes/workspace/site_keeper_second.php', 'ws_keeper_held_why') . '
			function ws_keeper_mailed_already() { return S::$w["mailed"]; }
			function ws_keeper_second_needed() { return S::$w["needed"]; }
			function ws_keeper_facts_why() { return S::$w["sourceless"]; }
			function ws_keeper_own_words_why() { return S::$w["copied"]; }
			function ws_keeper_news_alone_why() { return S::$w["alone"]; }
			function ws_keeper_pictures_unread() { return S::$w["drawn"]; }
			function ws_keeper_facts_mark() { return S::$w["mark"]; }
			function ws_keeper_second_assistant($own) { return S::$w["checker"]; }
			function ws_keeper_model_stopped() { return S::$w["stopped"]; }
			function ws_keeper_job_duty() { return S::$w["night"]; }
			function ws_keeper_held_until() { return S::$w["until"]; }');
	}

	\PgKeeperSecondTest\S::$w = $world + array('mailed' => false, 'drawn' => false, 'alone' => '', 'sourceless' => '', 'copied' => '', 'mark' => 'm', 'given' => 'm', 'needed' => true, 'checker' => 'ai', 'seen' => array('ok' => true, 'twice' => 1), 'stopped' => '', 'until' => 0, 'night' => null, 'act' => array('page_publish', 'update'));
	$job = array('assistant' => 'ai', 'config' => json_encode(array('second_seen' => array(9 => \PgKeeperSecondTest\S::$w['seen']), 'second_given' => array(9 => \PgKeeperSecondTest\S::$w['given']))));

	return \PgKeeperSecondTest\ws_keeper_held_why($job, array('id' => $id) + site_keeper_second_test_change(\PgKeeperSecondTest\S::$w['act'][0], (array('form' => array('complete' => true), 'order' => array())[\PgKeeperSecondTest\S::$w['act'][0]] ?? array('publish' => 1, 'complete' => true)), \PgKeeperSecondTest\S::$w['act'][1]), array(), 1000);
}

function test_site_keeper_second_fails_closed()
{
	pg_assert_same('', site_keeper_second_test_why(array()), 'checked and let through');
	pg_assert_same('second_waits', site_keeper_second_test_why(array('seen' => null)), 'nobody looked yet');
	pg_assert_same('second', site_keeper_second_test_why(array('seen' => array('ok' => false))));
	pg_assert_same('second', site_keeper_second_test_why(array('seen' => array())), 'an unclear answer');
	pg_assert_same('second', site_keeper_second_test_why(array('seen' => array('ok' => true))), 'one yes opens no publication');
	pg_assert_same('', site_keeper_second_test_why(array('seen' => array('ok' => true), 'act' => array('page', 'update'))), 'and is enough for what is none');
	pg_assert_same('second', site_keeper_second_test_why(array('stopped' => 'x-1')), 'a faulty version checked it');
	pg_assert_same('', site_keeper_second_test_why(array('needed' => false, 'seen' => null)));
	pg_assert_same('sources', site_keeper_second_test_why(array('sourceless' => 'sources')), 'a yes given without the sources it was written from does not count');
	pg_assert_same('sources', site_keeper_second_test_why(array('given' => null)), 'nor one of which nobody knows what the check was given');
	pg_assert_same('sources', site_keeper_second_test_why(array('given' => 'other')), 'nor one given for other sources');
	pg_assert_same('sources', site_keeper_second_test_why(array('given' => '', 'mark' => '')), 'nor one without any');
	pg_assert_same('second', site_keeper_second_test_why(array('given' => null, 'seen' => array('ok' => false))));
	pg_assert_same('', site_keeper_second_test_why(array('given' => null, 'act' => array('record_new', 'create'))), 'a draft is on no page yet');
	pg_assert_same('apart', site_keeper_second_test_why(array('sourceless' => 'apart', 'seen' => null)), 'and no check is asked');
	pg_assert_same('own_words', site_keeper_second_test_why(array('copied' => 'own_words', 'seen' => null)), 'nor for an article in its source\'s words');
	pg_assert_same('drawn', site_keeper_second_test_why(array('drawn' => true)), 'a yes does not count for words in a picture nobody could read');
	pg_assert_same('drawn', site_keeper_second_test_why(array('drawn' => true, 'seen' => null, 'act' => array('record_new', 'create'))), 'nor is the check asked, for a draft either');
	pg_assert_true(ws_keeper_why_said('drawn') !== '');
	pg_assert_same('mailed', site_keeper_second_test_why(array('mailed' => true, 'seen' => null)));
	pg_assert_same('quiet', site_keeper_second_test_why(array('until' => 2000)));
	pg_assert_same('second', site_keeper_second_test_why(array('until' => 2000, 'seen' => array('ok' => false))), 'what may never go is not kept for later');
	pg_assert_same('', site_keeper_second_test_why(array('seen' => null, 'until' => 2000), 0), 'before it is a change nothing is asked');
	pg_assert_same('unchecked', site_keeper_second_test_why(array('checker' => '', 'seen' => null)), 'nobody on the site can check it');
	pg_assert_same('second', site_keeper_second_test_why(array('checker' => '', 'seen' => array('ok' => false))));
	pg_assert_true(ws_keeper_why_said('unchecked') !== '');
}

// An assistant that works from outside the site never checks its own work.
function test_site_keeper_second_who_checks()
{
	eval('namespace PgKeeperSecondWho; class S { public static $w; } ' . pg_test_function_text('includes/workspace/site_keeper_second.php', 'ws_keeper_second_assistant') . '
		function pg_config_text($name) { return S::$w["named"]; }
		function ws_model_agent_row($id) { return isset(S::$w["models"][$id]) ? array("id" => $id) : null; }
		function ws_model_agent_id_of($agent) { return (int) substr($agent, 6); }
		function ws_ai_ready() { return S::$w["ai"]; }
		function ws_agents_ready() { return true; }
		function db_items($sql) { return array_map(function ($id) { return array("id" => $id); }, array_keys(S::$w["models"])); }
		function ws_model_agent_missing($row) { return S::$w["models"][$row["id"]] === "lacks" ? "It is paused." : ""; }
		function ws_keeper_model_stopped($assistant, $now) { return S::$w["models"][(int) substr($assistant, 6)] === "faulty" ? "x-1" : ""; }');
	$who = function ($own, $world = array()) {
		\PgKeeperSecondWho\S::$w = $world + array('named' => '', 'ai' => false, 'models' => array());

		return \PgKeeperSecondWho\ws_keeper_second_assistant($own, 1000);
	};

	pg_assert_same('ai', $who('ai'), 'its own, as nothing else is named');
	pg_assert_same('model:4', $who('model:4', array('ai' => true)));
	pg_assert_same('model:7', $who('ai', array('named' => 'model:7', 'models' => array(7 => 'works'))));
	pg_assert_same('ai', $who('ai', array('named' => 'model:7')), 'the one named is gone');
	pg_assert_same('ai', $who('agent:3', array('ai' => true, 'models' => array(4 => 'works'))));
	pg_assert_same('model:6', $who('agent:3', array('models' => array(4 => 'lacks', 5 => 'faulty', 6 => 'works'))));
	pg_assert_same('model:4', $who('agent:3', array('named' => 'model:4', 'ai' => true, 'models' => array(4 => 'works'))));
	pg_assert_same('', $who('agent:3', array('models' => array(4 => 'lacks'))), 'a person reads it');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_outside.php');
	pg_assert_same(1, count(array_diff(ws_keeper_outside_notes(false), ws_keeper_outside_notes(true))), 'said before the agent is chosen');
}

function test_site_keeper_second_what_the_quiet_hours_hold()
{
	$act = function ($type, $action = 'update', $fields = array('title' => 'x')) { return ws_keeper_held_act(site_keeper_second_test_change($type, $fields, $action)); };

	pg_assert_same(array('publish', '', '', '', '', 'customer_mail', ''), array($act('page_publish'), $act('record_new', 'create'), $act('page_new', 'create', array('publish' => 1)),
		$act('page_new', 'create', array('publish' => 0)), $act('page_text'), $act('order', 'ship'), $act('stock')), 'a new page is a draft whatever it asks: its publication is a change of its own');

	// No area of a duty holds an act that mails a customer; the step that
	// brings one looks at this rule first.
	foreach (ws_assist_area_rows() as $area => $row) {
		foreach ($row['kinds'] as $type => $actions) {
			pg_assert_same(array(), array_values(array_filter($actions, 'ws_keeper_mails_customer')), $area . ' ' . $type);
		}
	}
}

function test_site_keeper_second_a_duty_may_publish_in_the_quiet_hours()
{
	$why = function ($type, $action, $duty, $seen = array('ok' => true, 'twice' => 1)) {
		return site_keeper_second_test_why(array('until' => 2000, 'act' => array($type, $action), 'night' => $duty, 'seen' => $seen));
	};

	foreach (array(array('page_publish', 'update'), array('form', 'update')) as $act) {
		pg_assert_same('quiet', $why($act[0], $act[1], array('at_night' => false)), $act[0] . ' waits');
		pg_assert_same('quiet', $why($act[0], $act[1], null), $act[0] . ' of a duty that is gone');
		pg_assert_same('', $why($act[0], $act[1], array('at_night' => true)), $act[0] . ' by the right');
	}

	foreach (array('alone_waits', 'unasked', 'sources', 'second') as $alone) {
		pg_assert_same($alone, site_keeper_second_test_why(array('until' => 2000, 'night' => array('at_night' => true), 'alone' => $alone)), 'its news is asked about before the hours are looked at');
	}

	pg_assert_same('second_waits', site_keeper_second_test_why(array('seen' => null, 'alone' => 'alone_waits')), 'and after the second check');

	foreach (array('record_new', 'page_new') as $draft) {
		pg_assert_same('', $why($draft, 'create', null), $draft . ' is a draft and never waits');
	}

	pg_assert_same('quiet', $why('order', 'ship', array('at_night' => true)), 'never a mail to a customer');
	pg_assert_same('second_waits', $why('form', 'update', array('at_night' => true), null), 'and the second check stands');
}

function test_site_keeper_second_the_list_of_versions()
{
	pg_assert_same(array('gpt-x-1', 'b'), ws_keeper_models_list(array(' GPT-X-1 ', 'gpt-x-1', 'b')));
	pg_assert_same(array(), ws_keeper_models_list(array()));

	foreach (array(null, 'gpt-x-1', array('a', 7), array('a', ''), array('a' => 'b'), array(array('c')), array(str_repeat('d', 191)), array_fill(0, 501, 'a')) as $n => $odd) {
		pg_assert_same(null, ws_keeper_models_list($odd), 'ignored whole ' . $n);
	}

	$by = function ($set, $version, $age = 60) { return ws_keeper_model_stopped_by(array('gpt-x-1'), $set, array('version' => $version, 'at' => 100000 - $age), 100000); };

	pg_assert_same('GPT-X-1', $by('GPT-X-1', ''), 'the model it is set to');
	pg_assert_same('gpt-x-1', $by('gpt-x', 'gpt-x-1'), 'the version behind the name');
	pg_assert_same('', $by('gpt-x', 'gpt-x-2'));
	pg_assert_same('', $by('gpt-x', 'gpt-x-10'), 'names are compared whole');
	pg_assert_same('', $by('gpt-x', 'gpt-x-1', 86400), 'after a day one run may look again');
	pg_assert_same('gpt-x-1', $by('gpt-x-1', 'gpt-x-2', 86400), 'but not where it is set to the faulty one');
}

/**
 * Runs $script with the real held and model files; change() adds a change of
 * job 1, $written is what went through the door.
 */
function site_keeper_second_test_run($script)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php"; define("PG_TEST_RUNNER", 1); require $pg_dir . "/../tests/helpers/function_text.php";' . "\n" . <<<'PHP'
define('PG_SITE_KEEPER_ID', 900); $config = array(); $written = array(); $settled = array(); $status = 'waiting'; $fail = false; $model = 'gpt-x'; $saves = 0;
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, record_type TEXT, record_id INTEGER, action TEXT, requested_by INTEGER, status TEXT, assist_job_id INTEGER)");
$pdo->exec("CREATE TABLE ws_assist_items (id INTEGER, job_id INTEGER, record_type TEXT, record_id INTEGER)");
function change($id, $set = array()) { $row = $set + array('record_type' => 'order', 'record_id' => 5, 'action' => 'ship', 'requested_by' => 900, 'status' => 'pending'); $GLOBALS['pdo']->prepare('INSERT INTO ws_ai_changes VALUES (?, ?, ?, ?, ?, ?, 1)')->execute(array($id, $row['record_type'], $row['record_id'], $row['action'], $row['requested_by'], $row['status'])); return array('id' => $id) + $row; }
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db_item($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC)[0] ?? null; }
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function pg_user_id_is_keeper($id) { return (int) $id === 900; }
function &pg_config_texts_kept() { static $kept = array(); return $kept; }
function pg_config_text($name) { return $GLOBALS['config'][$name] ?? ''; }
function pg_config_text_save($name, $value) { $GLOBALS['saves']++; $GLOBALS['config'][$name] = $value; return true; }
function pg_config_text_claim($name, $was, $value) { if (pg_config_text($name) !== $was) { return false; } $GLOBALS['config'][$name] = $value; return true; }
function ws_model_agent_row($id) { return ($id === 4) ? array('id' => 4, 'model' => $GLOBALS['model']) : null; }
function ws_assist_job($id) { return $GLOBALS['job'] ?? array('id' => 1, 'actor_id' => 900, 'status' => $GLOBALS['status'], 'assistant' => $GLOBALS['assistant'] ?? 'ai'); }
function ws_model_agent_id_of($agent) { return (strpos($agent, 'model:') === 0) ? (int) substr($agent, 6) : 0; }
function ws_model_run_as($agent, $work) { $GLOBALS['hand'] = $agent['id'] ?? 0; try { return $work(); } finally { $GLOBALS['hand'] = 'none'; } }
function ws_ai_viewer() { return array('id' => 900); }
function ws_assist_item_type($type) { return $type; }
function ws_assist_apply_at_once($job, $actor, $change) { $GLOBALS['written'][] = array((int) $change['id'], ws_keeper_held_now()); $GLOBALS['as'][] = $GLOBALS['hand'] ?? 'none'; if ($GLOBALS['fail']) { throw new RuntimeException('x'); } return true; }
function ws_assist_job_settle($id) { $GLOBALS['settled'][] = $id; }
$updating = false; function ws_keeper_updating() { return $GLOBALS['updating']; }
foreach (array('ws_keeper_mails_customer', 'ws_keeper_mailed_already') as $name) { eval(pg_test_function_text('includes/workspace/site_keeper_second.php', $name)); }
eval(preg_replace('/^require_once\(.*$/m', '', substr((string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_model.php'), 5)));
eval(preg_replace("/^\s*require_once\(PG_FUNCTIONS_DIR .*$/m", '', substr((string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_held.php'), 5)));
$out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_false(is_array($ran) && isset($ran['error']), substr((string) ($ran['error'] ?? ''), 0, 900));
	}

	return $ran;
}

// One mail a matter: the same act for the same record, by the keeper, once.
function test_site_keeper_second_one_mail_a_matter()
{
	$out = site_keeper_second_test_run('
		$new = array("id" => 0) + change(1, array("status" => "failed")); $out[] = ws_keeper_mailed_already($new);
		change(2, array("requested_by" => 7, "status" => "applied")); change(3, array("record_id" => 6, "status" => "applied")); change(4, array("action" => "email", "status" => "applied")); $out[] = ws_keeper_mailed_already($new);
		$own = change(5, array("status" => "applied")); $out[] = ws_keeper_mailed_already($new); $out[] = ws_keeper_mailed_already($own);
		$out[] = ws_keeper_mailed_already(array("action" => "update") + $new);');

	if ($out !== null) {
		pg_assert_same(array(false, false, true, false, false), $out);
	}
}

// Held until its time, written once through the keeper's door, and not when a
// person decided it or its job ended.
function test_site_keeper_second_held_changes_are_written_once()
{
	$out = site_keeper_second_test_run('
		foreach (array(1, 2, 3) as $id) { change($id, array("status" => ($id === 3) ? "rejected" : "pending")); ws_keeper_hold($id, ($id === 2) ? 200 : 100); }
		$updating = true; $out[] = array(ws_keeper_held_apply(100), $written, count(ws_keeper_held()["held"])); $updating = false; $out[] = array(ws_keeper_held_apply(99), $written); $out[] = array(ws_keeper_held_apply(100), $written, array_keys(ws_keeper_held()["held"]), $settled, ws_keeper_held_now());
		$out[] = ws_keeper_held_apply(100); $status = "done"; $out[] = array(ws_keeper_held_apply(200), ws_keeper_held()["held"]);
		change(4); ws_keeper_hold(4, 1); $status = "waiting"; $fail = true; try { ws_keeper_held_apply(5); } catch (RuntimeException $e) {} $out[] = array(ws_keeper_held_now(), ws_keeper_held()["held"]);');

	if ($out !== null) {
		pg_assert_same(array(array(0, array(), 3), array(0, array()), array(1, array(array(1, 1)), array(2), array(1), 0), 0, array(0, array()), array(0, array())), $out);
	}
}

// The gate asks what the assistant in hand may read, and a tick has none.
function test_site_keeper_second_a_held_change_is_written_with_its_assistant_in_hand()
{
	$out = site_keeper_second_test_run('
		$assistant = "model:4"; change(1); ws_keeper_hold(1, 100); ws_keeper_held_apply(100);
		$assistant = "ai"; change(2); ws_keeper_hold(2, 100); ws_keeper_held_apply(100); $out = array($as, $hand);
		$assistant = "model:7"; change(3); ws_keeper_hold(3, 100); $out[] = array(ws_keeper_held_apply(100), count($as), ws_keeper_held()["held"], db_value("SELECT status FROM ws_ai_changes WHERE id = 3"));');

	if ($out !== null) {
		pg_assert_same(array(array(4, 0), 'none', array(0, 2, array(), 'pending')), $out, 'one whose assistant is gone stays a proposal');
	}
}

// Only a connected model's answers to the keeper are looked at; the list of a
// licence answer without the field leaves what stood; a stop is told once.
function test_site_keeper_second_a_faulty_version_stops_once()
{
	$out = site_keeper_second_test_run('
		$ask = function ($agent, $by, $version, $now = 1000) { ws_keeper_model_answered(array("agent" => $agent, "requested_by" => $by), array("model" => $version), $now); };
		ws_keeper_models_keep(array("ai" => array("unattended_stop" => array("GPT-X-1")))); ws_keeper_models_keep(array("ai" => array("enabled" => true))); ws_keeper_models_keep(array()); ws_keeper_models_keep(array("ai" => array("unattended_stop" => array(7))));
		$ask("ai", 900, "gpt-x-1"); $ask("model:4", 7, "gpt-x-1"); $out[] = array(ws_keeper_models_seen(), ws_keeper_model_stopped("model:4", 1000));
		$ask("model:4", 900, "gpt-x-1"); $saves = 0; $ask("model:4", 900, "gpt-x-1", 1500); $out[] = array(ws_keeper_model_stopped("model:4", 1000), $saves, ws_keeper_model_stopped("ai", 1000), ws_keeper_model_stopped("model:9", 1000));
		$out[] = array(ws_keeper_model_tell_due("model:4", "gpt-x-1"), ws_keeper_model_tell_due("model:4", "gpt-x-1"), ws_keeper_model_stopped("model:4", 1000), ws_keeper_model_stopped("model:4", 1000 + 86400));
		$ask("model:4", 900, "gpt-x-1", 90000); $out[] = array(ws_keeper_model_stopped("model:4", 90000), ws_keeper_model_tell_due("model:4", "gpt-x-1"));
		$ask("model:4", 900, "gpt-x-2", 90001); $out[] = ws_keeper_model_stopped("model:4", 90001);
		$model = "gpt-x-1"; $out[] = ws_keeper_model_stopped("model:4", 90001); ws_keeper_models_keep(array("ai" => array("unattended_stop" => array()))); $out[] = ws_keeper_model_stopped("model:4", 90001);');

	if ($out !== null) {
		pg_assert_same(array(array(array(), ''), array('gpt-x-1', 0, '', ''), array(true, false, 'gpt-x-1', ''), array('gpt-x-1', false), '', 'gpt-x-1', ''), $out);
	}
}

// Every way a run ends after its answer, and the change it goes on from where
// it was cut on the way.
function test_site_keeper_second_which_run_was_cut()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_held.php');
	$line = function ($kind, $values = array()) {
		return array('kind' => $kind, 'values' => $values);
	};
	$began = $line('started');
	$over = function ($id) use ($line) {
		return $line('proposed', array('change' => $id));
	};
	$said = array('said' => array('text' => 'x'));

	pg_assert_same(7, ws_keeper_cut_from('running', array(), array($began), array(7, 8), array(7, 8)), 'before the first');
	pg_assert_same(7, ws_keeper_cut_from('waiting', array(), array($began), array(7, 8), array(7, 8)), 'settled by the hourly look since');
	pg_assert_same(8, ws_keeper_cut_from('running', array(), array($began, $over(7)), array(7, 8), array(8)), 'the first one was written');
	pg_assert_same(7, ws_keeper_cut_from('running', array(), array($began, $over(7)), array(7, 8), array(7, 8)), 'cut before the write of the first');
	pg_assert_same(8, ws_keeper_cut_from('running', array(), array($began, $over(7), $over(8)), array(7, 8), array(7, 8)), 'the first one was refused already');
	pg_assert_same(8, ws_keeper_cut_from('running', $said, array($began, $over(7), $over(8)), array(7, 8), array(8)), 'cut before its check was asked');

	pg_assert_same(0, ws_keeper_cut_from('waiting', $said, array($began, $over(7)), array(7), array(7)), 'it waits for a person');
	pg_assert_same(0, ws_keeper_cut_from('running', $said + array('keeper_looks' => 1), array($began, $over(7)), array(7), array(7)), 'it looks at what it published');
	pg_assert_same(0, ws_keeper_cut_from('running', $said, array($began, $over(7), $line('second_asked', array('changes' => array(7)))), array(7), array(7)), 'its check was asked');
	pg_assert_same(0, ws_keeper_cut_from('running', array(), array($began), array(7), array()), 'all decided');
	pg_assert_same(0, ws_keeper_cut_from('waiting', $said, array($line('record_read')), array(7), array(7)), 'a long log that lost its first lines');
}

// Taken up once, with the assistant in hand and without a second question to
// the model; one that still works, waits or was a rehearsal is left alone.
function test_site_keeper_second_a_cut_run_is_taken_up_once()
{
	$out = site_keeper_second_test_run('
		$pdo->exec("CREATE TABLE ws_ai_requests (id INTEGER, assist_job_id INTEGER, message_id INTEGER, status TEXT, answered_at INTEGER, note_text TEXT, ai_state TEXT)");
		$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER, actor_id INTEGER, trial INTEGER, status TEXT, updated_at INTEGER, assistant TEXT, config TEXT, log TEXT, summary TEXT)");
		$pdo->exec("ALTER TABLE ws_ai_changes ADD COLUMN request_id INTEGER");
		function db_items($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
		function db_q($sql, $values) { return $GLOBALS["pdo"]->prepare($sql)->execute($values); }
		function ws_assist_config_change($id, $change) { $was = json_decode(db_value("SELECT config FROM ws_assist_jobs WHERE id = $id"), true); return db_q("UPDATE ws_assist_jobs SET config = ? WHERE id = ?", array(json_encode($change($was)), $id)); }
		function ws_assist_log_lines($log) { return json_decode($log, true); }
		function ws_assist_second_is($row) { return $row["note_text"] === "second"; }
		function ws_keeper_digest_duty($job) { return $GLOBALS["digest"] ?? null; }
		function ws_assist_answered($row, $text, $logged) { $GLOBALS["went"][] = array((int) $row["id"], $text, $logged, $GLOBALS["hand"], db_value("SELECT status FROM ws_assist_jobs WHERE id = " . $row["assist_job_id"])); }
		$world = function ($job = array(), $request = array()) {
			$GLOBALS["pdo"]->exec("DELETE FROM ws_ai_requests; DELETE FROM ws_assist_jobs; DELETE FROM ws_ai_changes"); $GLOBALS["went"] = array(); $GLOBALS["job"] = $job + array("id" => 1, "actor_id" => 900, "trial" => 0, "status" => "waiting", "updated_at" => 1000, "assistant" => "model:4", "config" => "{}", "log" => json_encode(array(array("kind" => "started"))), "summary" => "");
			db_q("INSERT INTO ws_assist_jobs VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)", array_values(array_merge(array_flip(array("id", "actor_id", "trial", "status", "updated_at", "assistant", "config", "log", "summary")), $GLOBALS["job"])));
			db_q("INSERT INTO ws_ai_requests VALUES (?, ?, ?, ?, ?, ?, ?)", array_values($request + array("id" => 3, "assist_job_id" => 1, "message_id" => 0, "status" => "answered", "answered_at" => 1000, "note_text" => "", "ai_state" => null)));
			$GLOBALS["pdo"]->exec("INSERT INTO ws_ai_changes (id, status, assist_job_id, request_id) VALUES (7, \'pending\', 1, 3)");
		};
		$world(); $updating = true; $out[] = array(ws_keeper_cut_take_up(2000), $went); $updating = false;
		$out[] = array(ws_keeper_cut_take_up(1500), $went); $first = ws_keeper_cut_take_up(2000); $out[] = array($first, $went[0][0], $went[0][1] !== "", $went[0][2], $went[0][3], $went[0][4], $hand);
		$out[] = array(ws_keeper_cut_take_up(9000), count($went));
		foreach (array(array(array("actor_id" => 5)), array(array("trial" => 1)), array(array("status" => "stopped")), array(array("assistant" => "model:7")), array(array(), array("message_id" => 4)), array(array(), array("status" => "sent")), array(array(), array("note_text" => "second"))) as $case) { $world(...$case); $out[] = ws_keeper_cut_take_up(2000) + count($went); }
		$world(); $digest = array(1); $out[] = ws_keeper_cut_take_up(2000); $digest = null; $out[] = ws_keeper_cut_take_up(1000 + 86400);
		$world(array("config" => json_encode(array("said" => array("text" => "Its words.")))), array()); ws_keeper_cut_take_up(2000); $out[] = $went[0][1];');

	if ($out !== null) {
		pg_assert_same(array(array(0, array()), array(0, array()), array(1, 3, true, 6, 4, 'running', 'none'), array(0, 1), 0, 0, 0, 0, 0, 0, 0, 0, 0, 'Its words.'), $out);
	}

	$run = pg_test_function_source('ws_scheduled_run');
	pg_assert_true(strpos($run, 'ws_keeper_cut_take_up(') > strpos($run, 'ws_keeper_held_apply('), 'the tick takes them up');
}
