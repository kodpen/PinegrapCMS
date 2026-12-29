<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a person asks of the Site keeper
 * (includes/workspace/site_keeper_person.php): who may, what refuses it, one
 * run for one press, the order a run carries, and whom its tokens count on.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_person.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_site_keeper_person_starts_a_duty_once_a_press()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$out = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php"; require $pg_dir . "/includes/fn/site_keeper_number.php";' . "\n" . <<<'PHP'
$pdo = pg_test_sqlite(); $acts = true; $works = false; $stands = ''; $asked = array(); $locked = false; $status = 'active';
$pdo->exec("CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, start_key TEXT, context TEXT)");
$pdo->exec("CREATE TABLE ws_scheduled_runs (id INTEGER PRIMARY KEY AUTOINCREMENT, action_id INTEGER, by_hand INTEGER, detail TEXT)");
function lang($text) { return is_array($text) ? str_replace('{var:1}', (string) $text['vars'], $text['string']) : $text; }
function e($text) { return str_replace("'", "''", (string) $text); }
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function ws_site_keeper_may($viewer) { return is_array($viewer) && ($viewer['role'] === 0); }
function ws_site_keeper_viewer() { return $GLOBALS['acts'] ? array('id' => PG_SITE_KEEPER_ID) : null; }
function ws_site_keeper_live_flows() { return array('a' => array('id' => 8)); }
function ws_site_keeper_works($id, $now) { return $GLOBALS['works']; }
function ws_flow_anchor($id) { return array('id' => 1, 'status' => $GLOBALS['status']); }
function ws_flow_start_token_valid($token) { return is_string($token) && ($token !== ''); }
function ws_flow_start_key($token) { return 'manual:' . sha1($token); }
function ws_flow_run($id) { $row = $GLOBALS['pdo']->query("SELECT * FROM ws_flow_runs WHERE id = " . (int) $id)->fetch(PDO::FETCH_ASSOC); return $row ?: null; }
function ws_flow_run_context($run) { return json_decode($run['context'], true); }
function ws_scheduled_execute($id, $by_hand, $context) {
	$GLOBALS['asked'][] = array($by_hand, $context['by_user'], $context['told']);
	if ($GLOBALS['locked']) { return ''; }
	if ($GLOBALS['stands'] !== '') { $GLOBALS['pdo']->prepare("INSERT INTO ws_scheduled_runs (action_id, by_hand, detail) VALUES (1, 1, ?)")->execute(array(json_encode(array(array('text' => $GLOBALS['stands']))))); return 'skipped'; }
	$GLOBALS['pdo']->prepare("INSERT INTO ws_flow_runs (flow_id, start_key, context) VALUES (8, ?, ?)")->execute(array($context['start_key'], json_encode(array_filter(array('by_hand' => $context['by_user'], 'told' => $context['told'])))));
	return 'ran';
}
eval(str_replace(array('<?php', "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_wakes.php');"), '', (string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_person.php')));
$admin = array('id' => 5, 'role' => 0);
$ask = function ($order = '', $token = '', $viewer = null, $key = 'a') use ($admin) { $done = ws_keeper_run_for($viewer ?: $admin, $key, $order, $token, 1000); return $done['ok'] ? $done['run_id'] : $done['error']; };
$out = array('manager' => $ask('', '', array('id' => 6, 'role' => 1)), 'other duty' => $ask('', '', null, 'b'), 'a list' => $ask(array('x')), 'long' => $ask(str_repeat('ü', 2001)));
$acts = false; $out['paused'] = $ask(); $acts = true;
$works = true; $out['works'] = $ask(); $works = false;
$stands = 'The allowance is used up.'; $out['stands'] = $ask(); $stands = '';
$locked = true; $out['another press at the same moment'] = $ask(); $status = 'done'; $out['ended'] = $ask(); $locked = false; $status = 'active';
$out['press'] = array($ask('', 't1'), $ask('', 't1'), $ask(' Look at order 501 ', 't2'), $ask('', ''), $ask('', ''));
$works = true; $out['press again while it works'] = $ask('', 't2'); $works = false;
$out['asked'] = array_slice($asked, 3, 2);
$pdo->exec("INSERT INTO ws_flow_runs (flow_id, start_key, context) VALUES (8, 'at:1:5', '{\"trigger\":\"schedule\"}')");
foreach (array(1, 2, 5, 99) as $id) { $job = array('actor_id' => PG_SITE_KEEPER_ID, 'run_id' => $id); $out['of'][] = array(ws_keeper_asked_by($job), ws_keeper_order_of($job), ws_keeper_person_mark(ws_keeper_asked_by($job))); }
foreach (array(1, 2, 5) as $id) { $out['told apart'][] = ws_keeper_order_said(array('actor_id' => PG_SITE_KEEPER_ID, 'run_id' => $id, 'created_at' => mktime(8, 30, 0, 3, 11, 2026))); }
$out['a person\'s flow'] = ws_keeper_asked_by(array('actor_id' => 5, 'run_id' => 1));
echo json_encode($out);
PHP
	);

	pg_assert_false(isset($out['error']), substr((string) ($out['error'] ?? ''), 0, 900));
	pg_assert_same(array(
		'manager' => 'Only an administrator sets up or changes the Site keeper.', 'other duty' => 'This duty is paused or no longer allowed.', 'a list' => 'Write it in at most 2000 characters.', 'long' => 'Write it in at most 2000 characters.',
		'paused' => 'The Site keeper is paused or not allowed anything yet.', 'works' => 'This duty is at work already. Try again when it has ended.', 'stands' => 'The allowance is used up.',
		'another press at the same moment' => 'This duty is at work already. Try again when it has ended.', 'ended' => 'The run could not be started.',
		'press' => array(1, 1, 2, 3, 4), 'press again while it works' => 2,
		'asked' => array(array(true, 5, ''), array(true, 5, 'Look at order 501')),
		'of' => array(array(5, '', 'person:5'), array(5, 'Look at order 501', 'person:5'), array(0, '', ''), array(0, '', '')),
		'told apart' => array('', "\n\n" . 'A person with the right to direct you asked for this now, on 2026-03-11, in the place of your duty\'s own text. It opens nothing the duty is not allowed.', ''),
		'a person\'s flow' => 0,
	), $out);
}

// The start box's row hands the order on, and only a press has one.
function test_site_keeper_person_order_stands_in_the_runs_context()
{
	$flow = array('id' => 8, 'name' => 'Watch', 'channel_id' => 0);
	$box = array('id' => 'start', 'kind' => 'schedule', 'config' => array());
	$of = function ($fill) use ($flow, $box) {
		$context = ws_flow_anchor_context($flow, $box, $fill);

		return array($context['by_hand'] ?? 0, $context['told'] ?? '');
	};

	pg_assert_same(array(5, 'Look'), $of(array('by_hand' => true, 'by_user' => 5, 'told' => 'Look')));
	pg_assert_same(array(0, ''), $of(array('told' => 'Look')), 'a wake of its own carries no order');
}

// The order takes the place of the duty's words and of nothing else.
function test_site_keeper_person_order_is_the_jobs_instruction()
{
	$box = array('instruction' => 'Watch the shop', 'values' => 'order 7', 'areas' => array('products' => 'read'), 'tier3' => false);

	pg_assert_same($box, ws_keeper_box_told($box, array('told' => 'Look at order 501')), 'nobody pressed: a wake of its own takes no order');
	pg_assert_same($box, ws_keeper_box_told($box, array('by_hand' => 5)), 'Run now goes by the duty\'s text');
	$told = ws_keeper_box_told($box, array('by_hand' => 5, 'told' => 'Look at order 501'));
	pg_assert_same(array('Look at order 501', ''), array($told['instruction'], $told['values']));
	pg_assert_same(array_diff_key($box, array('instruction' => 1, 'values' => 1)), array_diff_key($told, array('instruction' => 1, 'values' => 1)), 'no right comes with it');

	$start = pg_test_function_source('ws_assist_job_start');
	pg_assert_true(strpos($start, 'ws_keeper_box_told($action,') < strpos($start, 'ws_step_assist_normalize($action)'), 'before the settings are read');

	foreach (array('assist_jobs', 'assist_claude') as $file) {
		pg_assert_contains('ws_keeper_order_said($job) . ws_keeper_wake_brief($job,', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php'), $file . ' tells the run of the order');
	}

	pg_assert_contains('ws_keeper_person_mark(ws_keeper_asked_by($job))', pg_test_function_source('ws_assist_request_mark'));

	foreach (array('ws_assist_request_add', 'ws_assist_second_request') as $name) {
		pg_assert_contains('ws_assist_request_mark($job)', pg_test_function_source($name), 'the second check counts on whom the run counts on');
	}
}

// "Takes more than expected" is said of what the duty does by itself.
function test_site_keeper_person_a_run_asked_for_is_no_cost_of_the_duty()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$out = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php"; require $pg_dir . "/../tests/helpers/function_text.php"; define("PG_SITE_KEEPER_ID", 4294967295);
		$pdo = pg_test_sqlite(array());
		$pdo->exec("CREATE TABLE ws_assist_jobs (node_id TEXT, actor_id INTEGER, trial INTEGER, tokens_in INTEGER, tokens_out INTEGER, started_at INTEGER, config TEXT)");
		function db_items($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
		function ws_keeper_cost_expected($duty) { return array("runs" => 10, "tokens" => 1000); }
		eval(pg_test_function_text("includes/workspace/site_keeper_week.php", "ws_keeper_cost"));
		$put = function ($tokens, $config, $trial = 0) use ($pdo) { $pdo->prepare("INSERT INTO ws_assist_jobs VALUES (\'d_blog\', ?, ?, ?, 0, 5000, ?)")->execute(array(PG_SITE_KEEPER_ID, $trial, $tokens, $config ? json_encode($config) : null)); };
		$put(900, array("instruction" => "Say \"asked_by\": to nobody", "started" => 0)); $put(5000, array("instruction" => "x", "asked_by" => 7, "started" => 0)); $put(3, null); $put(9000, array("instruction" => "x"), 1);
		echo json_encode(ws_keeper_cost(array("duties" => array(array("key" => "blog", "can" => true))), 6000));');

	pg_assert_same(array('blog' => array('runs' => 10, 'tokens' => 1000, 'spent' => 903, 'over' => false)), $out);
}
