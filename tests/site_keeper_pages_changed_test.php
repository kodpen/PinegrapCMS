<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pages the Site keeper changed by itself
 * (includes/workspace/site_keeper_pages_changed.php): which changes count, the
 * one mail of a run and the summary's line.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_pages_changed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * ws_keeper_pages_changed() and ws_keeper_pages_into() over tables in SQLite:
 * $job() adds a run of the keeper, $add() a change of it.
 *
 * @param string $script fills $out
 * @return mixed $out, null where PHP cannot be started again
 */
function site_keeper_pages_changed_test_run($script)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
$pdo = pg_test_sqlite(array());
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, node_id TEXT, actor_id INTEGER, trial INTEGER)");
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY AUTOINCREMENT, assist_job_id INTEGER, record_type TEXT, action TEXT, record_id INTEGER, status TEXT, fields TEXT, applied_by_kind TEXT, decided_at INTEGER)");
$pdo->exec("CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, assist_job_id INTEGER)");
$pdo->exec("CREATE TABLE design_proposals (id INTEGER PRIMARY KEY, request_id INTEGER, page_id INTEGER, status TEXT, decided_by INTEGER, decided_at INTEGER)");
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
$pdo->exec("CREATE TABLE page (page_id INTEGER, page_name TEXT, page_folder INTEGER)");
function pg_schema_has() { return true; }
function pg_public_folder_ids() { return array(5); }
require $pg_dir . '/includes/workspace/site_keeper_actor.php';
require $pg_dir . '/includes/workspace/site_keeper_pages_changed.php';
$job = function ($set = array()) use ($pdo) { $row = $set + array('flow_id' => 8, 'node_id' => 'd_a', 'actor_id' => PG_SITE_KEEPER_ID, 'trial' => 0); $pdo->prepare('INSERT INTO ws_assist_jobs (' . implode(',', array_keys($row)) . ') VALUES (?,?,?,?)')->execute(array_values($row)); return (int) $pdo->lastInsertId(); };
$add = function ($job, $type, $id, $set = array()) use ($pdo) { $row = $set + array('assist_job_id' => $job, 'record_type' => $type, 'action' => 'update', 'record_id' => $id, 'status' => 'applied', 'fields' => '[]', 'applied_by_kind' => 'assist', 'decided_at' => 100);
	$pdo->prepare('INSERT INTO ws_ai_changes (' . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row)); };
$live = array('fields' => '[{"name":"published","from":false,"to":true}]');
$out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_false(is_array($ran) && isset($ran['error']), substr((string) ($ran['error'] ?? ''), 0, 900));
	}

	return $ran;
}

// What the site itself knows: written by the keeper, on a page, and standing.
function test_site_keeper_pages_changed_counts_the_sites_own_rows()
{
	$out = site_keeper_pages_changed_test_run('
		$run = $job();
		$add($run, "page_text", 12); $add($run, "page", 12); $add($run, "page", 13); $add($run, "page_publish", 14, array("fields" => \'[{"name":"published","from":true,"to":false}]\'));
		$add($run, "page", 20, array("applied_by_kind" => "user")); $add($run, "page", 21, array("status" => "undone")); $add($run, "page", 22, array("status" => "pending")); $add($run, "form", 23); $add($run, "review_date", 24);
		// Made or published by the same run: told as that.
		$add($run, "page_new", 30, array("action" => "create")); $add($run, "page_text", 30);
		$add($run, "page_text", 31); $add($run, "page_publish", 31, $live); $add($run, "page_text", 32); $add($run, "page_publish", 32, $live + array("status" => "pending"));
		$add($run, "page_text", 33); $add($run, "page_publish", 33, $live + array("status" => "dismissed"));
		$pdo->exec("INSERT INTO ws_ai_requests VALUES (1, " . $run . ")");
		$pdo->exec("INSERT INTO design_proposals VALUES (5, 1, 40, \'applied\', " . PG_SITE_KEEPER_ID . ", 100), (6, 1, 41, \'applied\', 3, 100), (7, 1, 42, \'reverted\', " . PG_SITE_KEEPER_ID . ", 100)");
		foreach (array(array("trial" => 1), array("actor_id" => 3)) as $set) { $add($job($set), "page", 50); }
		$other = $job(array("node_id" => "d_b")); $add($other, "page", 60, array("decided_at" => 200));
		$out["run"] = array_column(ws_keeper_pages_changed($run), "page_id");
		$out["design"] = array_slice(array_column(ws_keeper_pages_changed($run), "id"), -1)[0];
		foreach (ws_keeper_pages_into(array("a" => array("runs" => 1)), 100, 200) as $key => $did) { $out["first"][$key] = array_values($did["pages"]); }
		foreach (ws_keeper_pages_into(array("a" => array("runs" => 1)), 200, 300) as $key => $did) { $out["second"][$key] = array_values($did["pages"] ?? array()); }');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(12, 12, 13, 14, 33, 40), $out['run']);
	pg_assert_same(-5, $out['design'], 'a design is no number of a change');
	pg_assert_same(array('a' => array(12, 13, 14, 33, 40)), $out['first'], 'a page once');
	pg_assert_same(array('a' => array(), 'b' => array(60)), $out['second'], 'a duty without an ended run too');
}

/** ws_keeper_pages_told() over one job kept in memory; what goes to the mail. */
function site_keeper_pages_changed_test_told($changes, $outside, $report, $config = array())
{
	if (!function_exists('PgKeeperPagesTold\ws_keeper_pages_told')) {
		eval('namespace PgKeeperPagesTold; class S { public static $w; public static $config; public static $mails; } '
			. implode('', array_map('pg_test_function_source', array('ws_keeper_pages_told', 'ws_keeper_own_told', 'ws_keeper_own_at_once'))) . '
			function ws_keeper_pages_changed($id) { return S::$w["changes"]; }
			function ws_outside_words_read($job) { return S::$w["outside"]; }
			function ws_keeper_job_duty($job) { return array("report" => S::$w["report"]); }
			function ws_assist_config_change($id, $change) { S::$config = $change(S::$config); return true; }
			function ws_keeper_tell_duty($key, $matter, $now) { S::$mails[] = array($key, $matter); return array("sent" => true, "why" => ""); }');
	}

	\PgKeeperPagesTold\S::$w = array('changes' => array_map(function ($change) { return array('id' => $change[0], 'page_id' => $change[1]); }, $changes), 'outside' => $outside, 'report' => $report);
	\PgKeeperPagesTold\S::$config = $config;
	\PgKeeperPagesTold\S::$mails = array();
	$done = \PgKeeperPagesTold\ws_keeper_pages_told(array('id' => 41, 'node_id' => 'd_blog'), 1000);

	return array('mails' => \PgKeeperPagesTold\S::$mails, 'why' => $done['why'] ?? null, 'config' => \PgKeeperPagesTold\S::$config);
}

function test_site_keeper_pages_changed_one_mail_a_run()
{
	$both = array(array(5, 12), array(6, 12), array(7, 14));
	$mail = array(array('blog', array('pages' => array(12, 14), 'run' => 41)));

	$told = site_keeper_pages_changed_test_told($both, false, 'at_once');
	pg_assert_same($mail, $told['mails'], 'no word of the run is asked');
	pg_assert_same($mail, site_keeper_pages_changed_test_told($both, true, 'summary')['mails'], 'after words from outside whatever was chosen');

	$summary = site_keeper_pages_changed_test_told($both, false, 'summary');
	pg_assert_same(array(array(), 'summary'), array($summary['mails'], $summary['why']));
	pg_assert_same(array(), site_keeper_pages_changed_test_told($both, false, 'at_once', $summary['config'])['mails'], 'nor later, when the person chooses otherwise');

	pg_assert_same(array(), site_keeper_pages_changed_test_told($both, false, 'at_once', $told['config'])['mails'], 'not a second time');
	$more = site_keeper_pages_changed_test_told(array_merge($both, array(array(9, 12))), false, 'at_once', $told['config']);
	pg_assert_same(array(array('blog', array('pages' => array(12), 'run' => 41))), $more['mails'], 'what the quiet hours held is told once it is written');
	pg_assert_same(array(), site_keeper_pages_changed_test_told(array(), false, 'at_once')['mails']);
}

function test_site_keeper_pages_changed_are_named()
{
	$page = lang('Page');
	pg_assert_same('about-us, ' . $page . ' 14', ws_keeper_pages_names(array(12, 14, 12), array(12 => 'about-us')), 'by the address, by the number where there is none to say');
	pg_assert_contains($page . ' 20, …', ws_keeper_pages_names(range(1, 30)));
	pg_assert_same(false, strpos(ws_keeper_pages_names(range(1, 30)), ' 21'));
	pg_assert_contains('about-us', ws_keeper_pages_subject(array(12), array(12 => 'about-us')));
	pg_assert_contains('12', ws_keeper_pages_subject(array(12)));
	pg_assert_contains('3', ws_keeper_pages_subject(array(12, 14, 15)));
	pg_assert_contains('(2): about-us, ', ws_keeper_pages_said(array(12, 14), array(12 => 'about-us')));
}

// No word of the assistant and no closed page's address goes out by mail.
function test_site_keeper_pages_changed_whose_address_is_said()
{
	$out = site_keeper_pages_changed_test_run(<<<'PHP'
$pdo->exec("INSERT INTO page VALUES (1, 'about-us', 5), (2, 'staff-only', 6), (3, 'named-by-it', 5), (4, 'made-by-it', 5), (5, 'taken-back', 5), (6, 'a-persons', 5)");
$own = $job(); $flow = $job(array('actor_id' => 9)); $address = array('fields' => '[{"name":"address","from":"a","to":"b"}]');
$add($own, 'page', 1, array('fields' => '[{"name":"title","from":"address","to":"b"}]')); $add($own, 'page', 3, $address); $add($own, 'page_new', 4, array('action' => 'create')); $add($own, 'page', 5, array('status' => 'undone') + $address); $add($flow, 'page', 6, $address);
$out = array(ws_keeper_pages_called(array(1, 2, 3, 4, 5, 6, 7)), ws_keeper_pages_called(array()));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array(1 => 'about-us', 5 => 'taken-back', 6 => 'a-persons'), array()), array_map(function ($named) {
		return array_combine(array_map('intval', array_keys($named)), array_values($named));
	}, $out));
}

// One Undo of a page's change takes the change back and no more; an article's
// pauses its duty. The mail names both presses.
function test_site_keeper_pages_changed_an_undo_is_no_publications()
{
	pg_assert_same(false, ws_keeper_change_publishes(array('record_type' => 'page', 'action' => 'update', 'fields' => '[{"name":"meta_description","from":"a","to":"b"}]')));
	pg_assert_same(false, ws_keeper_change_publishes(array('record_type' => 'page_text', 'action' => 'update', 'fields' => '[]')));
	pg_assert_contains('take a change back or pause the duty', pg_test_function_source('ws_keeper_pages_parts'));
}

// A run cut off before its end tells them too.
function test_site_keeper_pages_changed_no_end_is_silent()
{
	pg_assert_contains('ws_keeper_pages_told($job, time())', pg_test_function_source('ws_keeper_look_after'));
	pg_assert_contains('ws_keeper_pages_sweep($now)', pg_test_function_source('ws_keeper_look_sweep'));
	pg_assert_contains("'failed', 'stopped'", pg_test_function_source('ws_keeper_pages_sweep'));
}

function test_site_keeper_pages_changed_the_screen_says_so()
{
	$told = lang('the pages I change by myself are told there too, and at once only after I read words from outside the site');

	foreach (array('page_info', 'page_text', 'page_design') as $area) {
		pg_assert_contains($told, ws_keeper_report_said(array('report' => 'summary', 'areas' => array($area => 'apply'))), $area);
	}

	pg_assert_same(array(), array_diff(ws_keeper_page_areas(), array_keys(ws_assist_areas())), 'names the permission knows');
	pg_assert_same(lang('In the summary by e-mail'), ws_keeper_report_said(array('report' => 'summary', 'areas' => array('records' => 'apply', 'page_new' => 'apply'))));
	pg_assert_same(lang('In the summary by e-mail'), ws_keeper_report_said(array('report' => 'summary', 'areas' => array('page_info' => 'propose'))));
	pg_assert_same(lang('By e-mail at once'), ws_keeper_report_said(array('report' => 'at_once', 'areas' => array('page_info' => 'apply'))));
}
