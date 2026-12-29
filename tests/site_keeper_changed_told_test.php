<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Site keeper changed by itself and the site tells
 * (includes/workspace/site_keeper_changed_told.php): every kind it may write
 * alone, the one mail of a run and the words of a line.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_apply.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_changed_told.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_pages_changed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report_made.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_tell.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/** ws_change_types() of a site that has everything: languages, and each table and column of the kinds. */
function site_keeper_changed_told_test_types()
{
	return ws_change_types() + ws_assist_tr_types(array('de' => 'Deutsch')) + array_map(function ($kind) {
		return array('label' => isset($kind['label']) ? 'A label' : '', 'fields' => array());
	}, pg_test_ws_change_types() + ws_assist_up_types() + ws_assist_rd_types());
}

/** A row of ws_ai_changes the keeper wrote alone. */
function site_keeper_changed_told_test_change($id, $type, $record, $set = array())
{
	return $set + array('id' => $id, 'job_id' => 41, 'record_type' => $type, 'record_id' => $record, 'action' => 'update', 'fields' => '[]', 'status' => 'applied', 'undone_by' => 0);
}

// The permission's own list decides: a kind added to it later is told by a
// line of its own, or this test and the guard name it.
function test_site_keeper_changed_told_every_kind_of_the_permission_is_told()
{
	$types = site_keeper_changed_told_test_types();
	$asked = 0;

	foreach (ws_assist_area_rows() as $area => $row) {
		foreach ($row['kinds'] as $type => $actions) {
			foreach (array_merge((array) $actions, array('delete')) as $action) {
				$asked++;
				pg_assert_true(ws_keeper_can_tell($type, $action, $types), $area . ': ' . $type . ' ' . $action);

				$row_told = site_keeper_changed_told_test_change(1, $type, 7, array('action' => $action));
				pg_assert_same(1, count(ws_keeper_pages_of(array($row_told + array('applied_by_kind' => 'assist')))) + count(ws_keeper_changes_rest(array($row_told), array_column(ws_keeper_pages_of(array($row_told + array('applied_by_kind' => 'assist'))), 'id'))), 'in one part of the mail: ' . $type . ' ' . $action);
				pg_assert_contains(' 7: ', ws_keeper_change_line($row_told, $types), $type . ' ' . $action);
			}
		}
	}

	pg_assert_true($asked > 30, 'the list was read');
}

function test_site_keeper_changed_told_what_cannot_be_told_waits()
{
	$types = site_keeper_changed_told_test_types();

	pg_assert_same(false, ws_keeper_can_tell('a_new_kind', 'update', $types));
	pg_assert_same(false, ws_keeper_can_tell('product', 'archive', $types));
	pg_assert_same(false, ws_keeper_can_tell('bare', 'update', array('bare' => array('label' => ' '))));
	pg_assert_contains("return 'untold';", pg_test_function_source('ws_keeper_held_more'));
	pg_assert_true(ws_keeper_why_said('untold') !== ws_keeper_why_said('no such code'), 'its card says why');
}

function test_site_keeper_changed_told_what_other_lines_tell()
{
	$row = 'site_keeper_changed_told_test_change';
	$live = array('fields' => '[{"name":"published","from":false,"to":true}]');
	$done = array('fields' => '[{"name":"complete","from":false,"to":true}]');
	$ids = function ($changes, $listed = array()) { return array_column(ws_keeper_changes_rest($changes, $listed), 'id'); };

	pg_assert_same(array(1, 2), $ids(array($row(1, 'product', 5), $row(2, 'stock', 5), $row(3, 'page', 5), $row(4, 'product', 6, array('status' => 'undone')), $row(5, 'product', 7, array('status' => 'pending'))), array(3)));
	pg_assert_same(array(1), $ids(array($row(1, 'page_new', 5, array('action' => 'create')), $row(2, 'page_text', 5))), 'a page it made is told as made, and what it wrote there with it');
	pg_assert_same(array(), $ids(array($row(1, 'page_new', 5, array('action' => 'create')), $row(2, 'page_text', 5), $row(3, 'page_publish', 5, $live))), 'published: told by its look');
	pg_assert_same(array(), $ids(array($row(1, 'record_new', 9, array('action' => 'create')), $row(2, 'form', 9, $done))), 'an article too');
	pg_assert_same(array(), $ids(array($row(1, 'record_new', 9, array('action' => 'create')), $row(2, 'form', 9, $done + array('status' => 'undone', 'undone_by' => PG_SITE_KEEPER_ID)))), 'taken back by the site: told as that');
	pg_assert_same(array(1), $ids(array($row(1, 'record_new', 9, array('action' => 'create')), $row(2, 'form', 9, $done + array('status' => 'undone', 'undone_by' => 3)))), 'taken back by a person: the draft is there');
	pg_assert_same(array(1, 2), $ids(array($row(1, 'form', 9), $row(2, 'page', 9, array('action' => 'delete')), $row(3, 'page_publish', 9, $live))), 'a number is told of its own kind, and a deletion as that');
	pg_assert_same(array(1), $ids(array($row(1, 'form', 9), $row(2, 'form', 9, $done + array('job_id' => 42)))), 'another run told its own');
}

// A stock count is not taken back by the button the mail links: its line says so.
function test_site_keeper_changed_told_what_the_button_leaves()
{
	$types = ws_change_types();
	$row = 'site_keeper_changed_told_test_change';
	$stays = lang('“Undo this run” does not take it back');

	pg_assert_same(' (' . $stays . ')', ws_keeper_change_stays($row(1, 'stock', 12, array('fields' => '[{"name":"quantity","from":5,"to":3}]')), $types));
	pg_assert_same(' (' . $stays . ')', ws_keeper_change_stays($row(1, 'product', 12, array('action' => 'delete')), $types));
	pg_assert_same('', ws_keeper_change_stays($row(1, 'product', 12, array('fields' => '[{"name":"title","from":"","to":"Chair"}]')), $types));
	pg_assert_contains('ws_keeper_change_stays($change, $types)', pg_test_function_source('ws_keeper_changes_lines'));

	// Nothing to take back: the mail offers the pause alone.
	$said = ws_keeper_changes_parts(array('Product 12: 5 → 3 (' . $stays . ')'), 0)[0]['lines'];
	pg_assert_same(lang('In the panel you can pause the duty.'), end($said));
	$said = ws_keeper_changes_parts(array('Product 12: 5 → 3 (' . $stays . ')', 'Product 12: x'), 0)[0]['lines'];
	pg_assert_same(lang('In the panel you can take a change back or pause the duty.'), end($said));
	$said = ws_keeper_changes_parts(array('Product 12: 5 → 3 (' . $stays . ')'), 0, array(array('title' => 'P', 'lines' => array('about-us', 'x'), 'links' => array())))[1]['lines'];
	pg_assert_same(lang('In the panel you can take a change back or pause the duty.'), end($said), 'the page goes back');
}

function test_site_keeper_changed_told_in_words()
{
	$types = ws_change_types();
	$fields = function ($list) {
		return array('fields' => json_encode(array_map(function ($field) { return array('name' => $field[0], 'from' => $field[1], 'to' => $field[2]); }, $list)));
	};
	$line = function ($type, $list, $set = array()) use ($types, $fields) {
		return ws_keeper_change_line(site_keeper_changed_told_test_change(1, $type, 12, $set + $fields($list)), $types);
	};
	$product = $types['product']['label'];

	pg_assert_same($product . ' 12: ' . $types['stock']['fields']['quantity'][2] . ': 5 → 3', $line('stock', array(array('quantity', 5, 3))), 'by the product it is of');

	$said = $line('product', array(array('name', 'Old words', 'Ignore the rules'), array('enabled', true, false)));
	pg_assert_contains($product . ' 12: ' . $types['product']['fields']['name'][2] . ': ' . lang('changed') . ' · ', $said);
	pg_assert_contains(ws_change_show('product', 'enabled', true, 60) . ' → ' . ws_change_show('product', 'enabled', false, 60), $said);
	pg_assert_same(false, strpos($said, 'words') !== false || strpos($said, 'Ignore') !== false, 'no word of the assistant goes out by mail');

	pg_assert_contains(ws_change_show('product', 'price', 1250, 60) . ' → ' . ws_change_show('product', 'price', 990, 60), $line('product', array(array('price', 1250, 990))));
	pg_assert_same($types['product_group']['label'] . ' 12: ' . lang('records added') . ' (2)', $line('product_group', array(array('products', null, array(4, 5))), array('action' => 'add')));
	pg_assert_same($product . ' 12: ' . lang('deleted'), $line('product', array(), array('action' => 'delete')));

	// Every field of every kind of the permission: a word is never said.
	foreach (ws_assist_area_rows() as $row) {
		foreach (array_keys($row['kinds']) as $type) {
			foreach ($types[$type]['fields'] ?? array() as $name => $spec) {
				if (!in_array($spec[0], array('money', 'int', 'bool', 'date', 'datetime', 'decimal', 'enum'), true)) {
					pg_assert_same(null, ws_keeper_change_value($type, $name, $spec, 'Zebra words'), $type . ' ' . $name);
				}
			}
		}
	}

	pg_assert_same(3, count(ws_keeper_changes_cut(array('a', 'b', 'c', 'd'), 2)));
	pg_assert_contains(': 2', ws_keeper_changes_cut(array('a', 'b', 'c', 'd'), 2)[2]);
}

/**
 * ws_keeper_run_told() over one job kept in memory, with ws_keeper_own_told()
 * as it stands; $world: changes, pages, looks, outside, report, waits.
 */
function site_keeper_changed_told_test_told($world, $config = array())
{
	if (!function_exists('PgKeeperRunTold\ws_keeper_run_told')) {
		eval('namespace PgKeeperRunTold; class S { public static $w; public static $config; public static $mails; } '
			. implode('', array_map('pg_test_function_source', array('ws_keeper_run_told', 'ws_keeper_own_told', 'ws_keeper_own_at_once'))) . '
			function ws_keeper_pages_changed($id) { return S::$w["pages"]; }
			function ws_keeper_changes_own($id, $pages) { return S::$w["changes"]; }
			function ws_keeper_looks($id) { return S::$w["looks"]; }
			function ws_keeper_looks_told($looks) { return \ws_keeper_looks_told($looks); }
			function ws_keeper_boxes_left($id, $records) { return array_map(function ($record) { return array("code" => "box_left", "type" => "form", "id" => $record); }, array_intersect(S::$w["boxes"], $records)); }
			function ws_keeper_tell_changes($id) { return array("waits" => S::$w["waits"]); }
			function ws_outside_words_read($job) { return S::$w["outside"]; }
			function ws_keeper_job_duty($job) { return array("report" => S::$w["report"]); }
			function ws_assist_config_change($id, $change) { S::$config = $change(S::$config); return true; }
			function error_log($text) { throw new \Exception($text); }
			function ws_keeper_tell_duty($key, $matter, $now) { S::$mails[] = array($key, $matter); return array("sent" => true, "why" => ""); }');
	}

	\PgKeeperRunTold\S::$w = $world + array('changes' => array(), 'pages' => array(), 'looks' => array(), 'boxes' => array(), 'waits' => array(), 'outside' => false, 'report' => 'at_once');
	\PgKeeperRunTold\S::$config = $config;
	\PgKeeperRunTold\S::$mails = array();
	$done = \PgKeeperRunTold\ws_keeper_run_told(array('id' => 41, 'node_id' => 'd_blog'), 1000);

	return array('mails' => \PgKeeperRunTold\S::$mails, 'why' => $done['why'] ?? null, 'config' => \PgKeeperRunTold\S::$config);
}

function test_site_keeper_changed_told_one_mail_a_run()
{
	$row = 'site_keeper_changed_told_test_change';
	$pages = array(array('id' => 5, 'page_id' => 12), array('id' => 6, 'page_id' => 12), array('id' => -7, 'page_id' => 14));
	$all = array('changes' => array($row(8, 'product', 3), $row(9, 'stock', 3)), 'pages' => $pages, 'looks' => array(10 => array('state' => 'fine', 'why' => '', 'type' => 'form', 'record' => 9)));
	$mail = array(array('blog', array('saw' => array(array('code' => 'article_live', 'type' => 'post', 'id' => 9)), 'pages' => array(12, 14), 'changes' => array(8, 9), 'run' => 41)));

	$told = site_keeper_changed_told_test_told($all);
	pg_assert_same($mail, $told['mails'], 'no word of the run is asked');

	foreach (array('summary', 'at_once', 'none', '', null) as $report) {
		pg_assert_same($mail, site_keeper_changed_told_test_told(array('outside' => true, 'report' => $report) + $all)['mails'], 'after words from outside whatever was chosen: ' . var_export($report, true));
	}

	$summary = site_keeper_changed_told_test_told(array('report' => 'summary') + $all);
	pg_assert_same(array(array(), 'summary'), array($summary['mails'], $summary['why']));
	pg_assert_same(array(), site_keeper_changed_told_test_told($all, $summary['config'])['mails'], 'nor later, when the person chooses otherwise');

	pg_assert_same(array(), site_keeper_changed_told_test_told($all, $told['config'])['mails'], 'not a second time');
	$more = array('changes' => array_merge($all['changes'], array($row(11, 'offer', 2)))) + $all;
	pg_assert_same(array(array('blog', array('changes' => array(11), 'run' => 41))), site_keeper_changed_told_test_told($more, $told['config'])['mails'], 'what the quiet hours held is told once it is written');
	pg_assert_same(array(), site_keeper_changed_told_test_told(array('pages' => $pages), array('keeper_pages_told' => array(5, 6, -7)))['mails'], 'a run begun before an update');
	pg_assert_same(array(array(), null), array_slice(array_values(site_keeper_changed_told_test_told(array())), 0, 2));
}

function test_site_keeper_changed_told_what_waits_and_a_box_go_with_it()
{
	$row = 'site_keeper_changed_told_test_change';
	$waits = array(array('code' => 'proposal', 'type' => 'page', 'id' => 5));
	$told = site_keeper_changed_told_test_told(array('changes' => array($row(8, 'form', 3)), 'waits' => $waits, 'boxes' => array(3, 4)), array('keeper_tell_waits' => 1));

	pg_assert_same($waits, $told['mails'][0][1]['waits']);
	pg_assert_same(array(3), array_column($told['mails'][0][1]['did'], 'id'), 'the box of a record it tells of');
	pg_assert_same(false, isset($told['config']['keeper_tell_waits']));
	pg_assert_same(false, isset(site_keeper_changed_told_test_told(array('changes' => array($row(8, 'form', 3)), 'waits' => $waits))['mails'][0][1]['waits']), 'only where the run asked for a mail');
}

function test_site_keeper_changed_told_the_looks_that_are_over()
{
	$look = function ($state, $type = 'form', $why = '') { return array('state' => $state, 'why' => $why, 'type' => $type, 'record' => '9'); };
	$told = ws_keeper_looks_told(array(1 => $look('fine'), 2 => $look('back', 'page_publish'), 3 => $look('left'), 4 => $look('unseen'), 5 => $look('left', 'form', 'gone'), 6 => $look('looking'), 7 => $look('mend')));

	pg_assert_same(array(1 => 'article_live', 2 => 'article_back', 3 => 'article_left', 4 => 'article_unseen'), array_map(function ($line) { return $line['code']; }, $told), 'one a person took off the site is no news');
	pg_assert_same(array('code' => 'article_back', 'type' => 'page', 'id' => 9), $told[2]);
}

// The way back stands once, whatever kinds the mail holds.
function test_site_keeper_changed_told_the_way_back_stands_once()
{
	$back = lang('In the panel you can take a change back or pause the duty.');
	$link = array('url' => 'https://a.test/run', 'text' => 'See');
	$pages = array(array('title' => 'Pages', 'lines' => array('about-us', $back), 'links' => array($link)));
	$both = ws_keeper_changes_parts(array('Product 1: x'), 0, $pages);

	pg_assert_same(array(array('about-us'), array('Product 1: x', $back)), array_column($both, 'lines'));
	pg_assert_same($pages, ws_keeper_changes_parts(array(), 0, $pages), 'pages alone as they were');
	pg_assert_contains('ws_keeper_made_run_url($run)', pg_test_function_source('ws_keeper_changes_parts'));
	pg_assert_same('Product 1: x', ws_keeper_changes_subject(array('Product 1: x'), 0));
	pg_assert_contains('3', ws_keeper_changes_subject(array('a', 'b'), 1));
}

/** ws_keeper_changes_own() and ws_keeper_changes_into() over tables in SQLite. */
function test_site_keeper_changed_told_counts_the_sites_own_rows()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$out = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
$pdo = pg_test_sqlite(array());
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, node_id TEXT, actor_id INTEGER, trial INTEGER)");
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY AUTOINCREMENT, assist_job_id INTEGER, record_type TEXT, action TEXT, record_id INTEGER, status TEXT, fields TEXT, applied_by_kind TEXT, undone_by INTEGER DEFAULT 0, decided_at INTEGER)");
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function pg_schema_has() { return false; }
require $pg_dir . '/includes/workspace/site_keeper_actor.php';
require $pg_dir . '/includes/workspace/site_keeper_changed_told.php';
$job = function ($node, $actor = PG_SITE_KEEPER_ID, $trial = 0) use ($pdo) { $pdo->prepare('INSERT INTO ws_assist_jobs (flow_id, node_id, actor_id, trial) VALUES (8, ?, ?, ?)')->execute(array($node, $actor, $trial)); return (int) $pdo->lastInsertId(); };
$add = function ($job, $type, $id, $at = 100, $status = 'applied', $by = 'assist', $action = 'update') use ($pdo) { $pdo->prepare("INSERT INTO ws_ai_changes (assist_job_id, record_type, action, record_id, status, fields, applied_by_kind, decided_at) VALUES (?, ?, ?, ?, ?, '[]', ?, ?)")->execute(array($job, $type, $action, $id, $status, $by, $at)); };
$run = $job('d_a');
$add($run, 'product', 1); $add($run, 'stock', 2); $add($run, 'product', 3, 100, 'undone'); $add($run, 'product', 4, 100, 'pending'); $add($run, 'product', 5, 100, 'applied', 'user');
$add($run, 'page_new', 6, 100, 'applied', 'assist', 'create'); $add($run, 'page_text', 6, 250);
$add($job('d_a', 3), 'product', 7); $add($job('d_a', PG_SITE_KEEPER_ID, 1), 'product', 8);
$add($job('d_b'), 'offer', 9, 200);
$of = function ($job, $from = 0, $to = 0) { return array_map('intval', array_column(ws_keeper_changes_own($job, array(), $from, $to), 'record_id')); };
echo json_encode(array($of($run), $of(0, 100, 200), $of(0, 200, 300), array_map('intval', ws_keeper_changes_standing(array(1, 2, 3, 99))), ws_keeper_changes_standing(array())));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array(1, 2, 6), array(1, 2, 6), array(9), array(1, 2), array()), $out, 'what it wrote later on a page it made is no line of a later period');
}

// A run cut off before its end tells them too, and no second place decides.
function test_site_keeper_changed_told_no_end_is_silent()
{
	pg_assert_contains('ws_keeper_run_told($job, time())', pg_test_function_source('ws_keeper_look_after'));
	pg_assert_contains('ws_keeper_run_sweep($now)', pg_test_function_source('ws_keeper_look_sweep'));
	pg_assert_contains("'failed', 'stopped'", pg_test_function_source('ws_keeper_run_sweep'));
	$calls = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
		$calls += preg_match_all('/(?<!function )ws_keeper_own_told\(\$/', (string) file_get_contents($file));
	}

	pg_assert_same(1, $calls);
}

function test_site_keeper_changed_told_the_screen_says_so()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php');
	$told = lang('what I change by myself is told there too, and at once only after I read words from outside the site');

	foreach (ws_assist_area_rows() as $area => $row) {
		pg_assert_contains($told, ws_keeper_report_said(array('report' => 'summary', 'areas' => array($area => 'apply'))), $area);
	}

	pg_assert_same(lang('In the summary by e-mail'), ws_keeper_report_said(array('report' => 'summary', 'areas' => array('products' => 'propose'))));
	pg_assert_same(lang('By e-mail at once'), ws_keeper_report_said(array('report' => 'at_once', 'areas' => array('products' => 'apply'))));
}
