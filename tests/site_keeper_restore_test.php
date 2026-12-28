<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the way back of a large change of the Site keeper
 * (site_keeper_restore.php): past the set number of records of one run only a
 * change that can be taken back, or one its permission names, is written.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_restore.php');
require_once(__DIR__ . '/helpers/php_run.php');

function test_site_keeper_restore_the_number_is_a_setting()
{
	foreach (array('' => 50, '{"records":10}' => 10, '{"records":0}' => 1, '{"records":99999}' => 1000, '{"records":"x"}' => 50, 'broken' => 50) as $text => $records) {
		pg_assert_same($records, ws_keeper_restore_records($text));
	}
}

// Real kinds: words go back; what the record does not keep does not, unless
// the permission names it.
function test_site_keeper_restore_what_has_a_way_back()
{
	$change = function ($type, $action, $fields) {
		return array('record_type' => $type, 'action' => $action, 'record_id' => ($action === 'create') ? 0 : 5, 'fields' => json_encode(array_map(function ($name) {
			return array('name' => $name, 'from' => 'a', 'to' => 'b');
		}, $fields)));
	};

	pg_assert_same(false, ws_keeper_no_way_back($change('page', 'update', array('title'))));
	pg_assert_same(false, ws_keeper_no_way_back($change('calendar_event', 'create', array('name'))), 'a new record is taken away again');
	pg_assert_same(true, ws_keeper_no_way_back($change('order', 'update', array('cancellation_reason'))) || ws_keeper_by_name('order', 'update', array('cancellation_reason')), 'a value the record does not keep');

	$types = array('thing' => array('label' => 'Thing', 'tag' => 'thing', 'right' => '', 'actions' => array('update', 'create'), 'fields' => array('kept' => array('text', 9, 'Kept', 'kept'), 'lost' => array('text', 9, 'Lost', ''))));
	pg_assert_same(array(false, true, true), array(ws_keeper_no_way_back($change('thing', 'update', array('kept')), $types), ws_keeper_no_way_back($change('thing', 'update', array('lost')), $types),
		ws_keeper_no_way_back($change('thing', 'create', array('kept')), $types)), 'nor a new one that cannot be deleted');
}

// Counted over every job of the run, each record once, the one in hand left
// out; said once in the log.
function test_site_keeper_restore_counts_the_records_of_the_run()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$out = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . <<<'PHP'

$pdo = pg_test_sqlite(); $log = ''; $lost = true;
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER, run_id INTEGER)"); $pdo->exec("INSERT INTO ws_assist_jobs VALUES (1, 3), (2, 3), (4, 9)");
$pdo->exec("CREATE TABLE ws_ai_changes (record_type TEXT, record_id INTEGER, status TEXT, applied_by_kind TEXT, assist_job_id INTEGER)");
function e($text) { return $text; }
function db_value($sql) { return (strpos($sql, 'SELECT log') === 0) ? $GLOBALS['log'] : $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function pg_config_text($name) { return '{"records":3}'; }
function ws_assist_log_lines($text) { return array_filter(array_map(function ($line) { return json_decode($line, true); }, explode("\n", $text))); }
function ws_assist_log($id, $kind, $values) { $GLOBALS['log'] .= json_encode(array('kind' => $kind) + $values) . "\n"; }
function ws_agent_undo_reverse($row, $types = null) { return $GLOBALS['lost'] ? null : array(); }
function ws_keeper_by_name() { return false; }
function ws_assist_change_fields($change) { return array(); }
require $pg_dir . '/includes/workspace/site_keeper_restore.php';
$put = function ($id, $job = 1, $status = 'applied', $by = 'assist') { $GLOBALS['pdo']->exec("INSERT INTO ws_ai_changes VALUES ('page', $id, '$status', '$by', $job)"); };
$ask = function ($id = 50) { return ws_keeper_restore_waits(array('id' => 2, 'run_id' => 3), array('record_type' => 'page', 'action' => 'update', 'record_id' => $id)); };
$put(10); $put(10); $put(11, 2); $put(12, 4); $put(13, 1, 'pending'); $put(14, 1, 'applied', 'person'); $out = array($ask());
$put(15); $out[] = $ask(15); $out[] = $log; $out[] = $ask(); $out[] = $ask(); $lost = false; $out[] = $ask(); $out[] = $log;
echo json_encode($out);
PHP
	);

	if ($out !== null) {
		pg_assert_same(array(false, false, '', true, true, false, "{\"kind\":\"restore\",\"records\":3}\n"), $out);
	}
}
