<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads the Content review list of a small site batch by batch on an
 * in-memory SQLite database, in a PHP of its own so its stubs meet no other
 * test's functions: the list's source, the driver and the visits are the
 * product's own code. The filter and the sort come as JSON in the first
 * argument; prints one JSON object for tests/content_review_traffic_test.php.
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
set_error_handler(function ($severity, $message, $file, $line) {
	if (!(error_reporting() & $severity)) {
		return false;
	}
	throw new ErrorException($message, 0, $severity, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('VISITOR_TRACKING', true);

require __DIR__ . '/sqlite.php';

$pdo = pg_test_sqlite();
$queries = array();
$ask = json_decode((string) $argv[1], true);

$pdo->exec('CREATE TABLE page (page_id INTEGER PRIMARY KEY, page_name TEXT, page_folder INTEGER, page_style INTEGER, page_tree_json TEXT, page_timestamp INTEGER, seo_score INTEGER, seo_checked_at INTEGER)');
$pdo->exec('CREATE TABLE content_review (item_kind TEXT, item_id INTEGER, user_id INTEGER, review_on TEXT, interval_months INTEGER, reviewed_at INTEGER, reviewed_by INTEGER)');
$pdo->exec('CREATE TABLE forms (id INTEGER PRIMARY KEY, page_id INTEGER, reference_code TEXT, last_modified_timestamp INTEGER)');
$pdo->exec('CREATE TABLE form_data (form_id INTEGER, form_field_id INTEGER, data TEXT)');
$pdo->exec('CREATE TABLE form_fields (id INTEGER, rss_field TEXT, office_use_only INTEGER)');
$pdo->exec('CREATE TABLE custom_form_pages (page_id INTEGER, form_name TEXT, collection INTEGER)');
$pdo->exec('CREATE TABLE visitor_content_hourly (page_id INTEGER, item_type TEXT, item_id INTEGER, stat_date TEXT, views INTEGER)');
$pdo->exec("INSERT INTO custom_form_pages VALUES (900, 'Blog', 1)");
$pdo->exec("INSERT INTO form_fields VALUES (1, 'title', 0)");

// 24 pages, every third with a review date, every fourth never visited; each
// visited page also has visits of an old day, which count for none. Six
// records, half of them with a date.
for ($id = 1; $id <= 24; $id++) {
	$pdo->exec('INSERT INTO page VALUES (' . $id . ", 'page-" . $id . "', 1, 1, NULL, 1700000000, 50, 1)");

	if ($id % 3 === 0) {
		$pdo->exec("INSERT INTO content_review VALUES ('page', " . $id . ', 1, ' . "'2026-11-" . (10 + $id % 9) . "', 0, 0, 0)");
	}

	if ($id % 4) {
		$pdo->exec('INSERT INTO visitor_content_hourly VALUES (' . $id . ", '', 0, '2026-12-20', " . ($id % 5 + 1) . '), (' . $id . ", 'form', 7, '2026-12-21', 40), (" . $id . ", '', 0, '2026-01-01', 5000)");
	}
}

for ($id = 1; $id <= 6; $id++) {
	$pdo->exec('INSERT INTO forms VALUES (' . $id . ", 900, 'CODE" . $id . "', 1700000000)");

	if ($id % 2) {
		$pdo->exec("INSERT INTO content_review VALUES ('record', " . $id . ", 1, '2026-11-05', 0, 0, 0)");
	}
}

function db_q($sql, array $params = array())
{
	global $pdo, $queries;

	$queries[] = $sql;

	// SQLite takes no brackets round a part of a UNION and no order inside
	// one: each part is read from a table of its own.
	$sql = preg_replace('/^(SELECT .*? FROM )\(\(SELECT/s', '$1(SELECT * FROM (SELECT', $sql);
	$sql = str_replace(array(' UNION ALL (SELECT', ' <=> NULL'), array(' UNION ALL SELECT * FROM (SELECT', ' IS NULL'), $sql);
	$query = $pdo->prepare($sql);

	foreach (array_values($params) as $at => $value) {
		$query->bindValue($at + 1, is_numeric($value) ? (int) $value : $value, is_numeric($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
	}

	$query->execute();

	return $query;
}

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return str_replace("'", "''", (string) $text); }
function pg_visitor_rollup_ready() { return true; }
function pg_seo_schema_ready() { return true; }
function pg_seo_impact_since($days) { return '2026-12-01'; }
function pg_multi_page_design_ready() { return true; }
function pg_recycle_bin_folder_ids() { return array(9); }
function pg_coll_ready() { return true; }
function pg_content_review_ready() { return true; }
function pg_content_review_today() { return '2026-12-26'; }
function pg_list_search_terms($search) { return array(); }
function pg_list_state($list, $columns, $default) { global $ask; return array('sorts' => array(array('sort' => $ask['sort'], 'order' => $ask['order']))); }

define('PG_CONTENT_REVIEW_DUE_SOON_DAYS', 14);

// The product's file, reading its results from SQLite; what it loads is
// loaded here, and a row is handed back as the record it is drawn from.
function content_review_traffic_run_code($file)
{
	return preg_replace('/^\s*require_once\(.*$/m', '', str_replace(
		array('mysqli_fetch_assoc($result)', 'mysqli_fetch_row($result)', 'function pg_content_review_list_facts(', 'function pg_content_review_list_row('),
		array('$result->fetch(PDO::FETCH_ASSOC)', '$result->fetch(PDO::FETCH_NUM)', 'function content_review_traffic_run_facts(', 'function content_review_traffic_run_row('),
		(string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file)));
}

function pg_content_review_list_facts($records) { return array(); }
function pg_content_review_list_row($record, $facts, $context) { return array('id' => $record['row_id'], 'cells' => array(), 'record' => $record); }

eval('?>' . content_review_traffic_run_code('includes/fn/list_table.php'));
eval('?>' . content_review_traffic_run_code('includes/fn/content_review_list.php'));

foreach (array('pg_seo_traffic_ready', 'pg_seo_impact_window_days', 'pg_seo_traffic_views') as $function) {
	preg_match('/^function ' . $function . '\(.*?^}/ms', content_review_traffic_run_code('seo.php'), $code);
	eval($code[0]);
}

$source = pg_content_review_list_source(array('id' => 1, 'role' => 0), array('filter' => $ask['filter']));
$walk = array('rows' => array(), 'totals' => array(), 'queries' => array());
$cursor = null;

do {
	$queries = array();
	$page = pg_list_table_page($source, array(), $cursor, 5);
	$walk['queries'][] = $queries;
	$walk['totals'][] = $page['total'];
	$walk['rows'] = array_merge($walk['rows'], array_column($page['rows'], 'record'));
	$cursor = $page['next'];
} while ($cursor !== null);

$queries = array();
$walk['selected'] = pg_list_table_selected_ids($source, array('mode' => 'all', 'search' => '', 'except' => array(), 'as_of' => 0));
$walk['selected_queries'] = $queries;

echo json_encode($walk);
