<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads the lists that name records from the visit counts for several people
 * on an in-memory SQLite database, in a PHP of its own so its stubs meet no
 * other test's functions: the most viewed content, the busiest content of an
 * hour and of a day, and the joined pages, all the product's own code. Prints
 * one JSON object for tests/visitor_records_told_test.php.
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
define('ECOMMERCE', true);

require __DIR__ . '/sqlite.php';

$pdo = pg_test_sqlite(array(
	'WEIGHT_STRING' => function ($name) { return mb_strtolower(rtrim((string) $name), 'UTF-8'); },
	'CRC32' => function ($text) { return crc32((string) $text); },
	'CONCAT' => function (...$parts) { return implode('', $parts); },
	'REVERSE' => function ($text) { return strrev((string) $text); },
));
$pdo->exec('CREATE TABLE visitor_content_hourly (id INTEGER PRIMARY KEY, stat_date TEXT, stat_hour INTEGER, page_id INTEGER, page_name TEXT, item_type TEXT, item_id INTEGER, views INTEGER)');
$pdo->exec('CREATE TABLE page (page_id INTEGER PRIMARY KEY, page_name TEXT COLLATE NOCASE, page_home TEXT)');
$pdo->exec("INSERT INTO page VALUES (1, 'home', 'yes'), (50, 'about', 'no'), (51, 'News/Today', 'no'), (52, 'contact', 'no')");

$insert = $pdo->prepare('INSERT INTO visitor_content_hourly (stat_date, stat_hour, page_id, page_name, item_type, item_id, views) VALUES (?, ?, ?, ?, ?, ?, ?)');

// Forty records the user is not told, each viewed most; then what they are
// told: record 1, product 1, a group and the pages. Record 3 is told and
// viewed least.
foreach (array('2026-12-19', '2026-12-20') as $date) {
	for ($id = 101; $id <= 140; $id++) {
		$insert->execute(array($date, 9, 20, 'b/r-' . $id, 'form', $id, 500 + $id));
	}

	foreach (array(
		array(9, 21, 'a/r-1', 'form', 1, 40),
		array(9, 60, 'shop', 'product', 1, 30),
		array(9, 60, 'shop', 'product', 2, 300),
		array(9, 60, 'shop', 'product_group', 1, 20),
		array(10, 50, 'about', '', 0, 25),
		array(10, 60, 'shop', 'product', 2, 90),
		array(11, 20, 'b/r-101', 'form', 101, 5),
		array(12, 52, 'contact', '', 0, 3),
		array(12, 21, 'a/r-3', 'form', 3, 1),
	) as $row) {
		$insert->execute(array_merge(array($date), $row));
	}
}

$queries = array();
$judged = 0;
$person = null;
$sent = null;

function e($text) { return str_replace("'", "''", (string) $text); }

function db_q($sql, array $params = array())
{
	global $pdo, $queries;

	$queries[] = $sql;
	$query = $pdo->prepare($sql);

	foreach (array_values($params) as $at => $value) {
		$query->bindValue($at + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
	}

	$query->execute();

	return $query;
}

function db_items($sql) { return db_q($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return db_q($sql)->fetchAll(PDO::FETCH_COLUMN); }
function pg_visitor_rollup_ready() { return true; }

// The rule itself has its own test; here it names records under 100 and
// product 1.
function pg_content_named_lists(array $lists, $user)
{
	global $judged;

	$judged++;

	foreach ($lists as $name => $rows) {
		$lists[$name] = array_values(array_filter($rows, function ($row) use ($user) {
			return ((int) $user['role'] < 3) || (($row['item_type'] === 'form') ? ((int) $row['item_id'] < 100) : (($row['item_type'] !== 'product') || ((int) $row['item_id'] === 1)));
		}));
	}

	return $lists;
}

// What other modules answer.
function pg_visitor_label_content_rows($rows)
{
	foreach ($rows as $index => $row) {
		$rows[$index]['label'] = ($row['item_type'] === '') ? $row['page_name'] : $row['item_type'] . ' ' . $row['item_id'];
		$rows[$index]['url'] = '/' . $row['page_name'];
	}

	return $rows;
}

function pg_visitor_records_read(array $ids) { $out = array(); foreach ($ids as $id) { $out[$id] = array('title' => 'Record ' . $id, 'form_name' => 'Stories', 'reference_code' => 'AB'); } return $out; }
function encode_url_path($path) { return $path; }
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), array_map('strval', $text['vars']), $text['string']) : $text; }
function pg_format_number($number, $decimals) { return (string) $number; }
function pg_gsc_schema_ready() { return true; }
function pg_gsc_linked() { return true; }
function pg_gsc_site_url() { return 'https://example.org/'; }
function pg_visitor_pages_records(array $keys) { return array(); }
function pg_visitor_pages_google_path($address, $site_url) { return (string) $address; }
function pg_gsc_ctr($clicks, $impressions) { return 0.0; }
function pg_seo_record_scores(array $ids, $fresh = false) { return array(); }
function pg_visitor_breakdown($by, $from, $to, $depth)
{
	$rows = array();

	foreach (array('about', 'b/r-101', 'a/r-1', 'gone/post', 'news/today', 'b/r-102') as $value) {
		$rows[] = array('value' => $value, 'visits' => 9, 'forms_submitted' => 0, 'orders_completed' => 0);
	}

	return array('rows' => $rows, 'summary_days' => 2, 'raw_days' => 0, 'summary_to' => '2026-12-20');
}
function pg_gsc_top($kind, $first, $last, $depth)
{
	$rows = array(array('name' => 'b/r-103', 'clicks' => 90, 'impressions' => 900, 'position' => 1), array('name' => 'a/r-3', 'clicks' => 80, 'impressions' => 900, 'position' => 1));

	return $rows;
}

function api_visitors_window($params, $days) { return array('first' => '2026-12-19', 'last' => '2026-12-20'); }
function api_reads_for($owner = null) { global $person; return $person; }
function api_ok_list($rows, $limit, $next) { global $sent; $sent = array('data' => $rows); }
function api_ok($answer) { global $sent; $sent = $answer; }

foreach (array(
	'includes/fn/seo.php' => array('pg_visitor_name_group_sql', 'pg_visitor_content_parts_sql', 'pg_visitor_top_content', 'pg_visitor_top_content_by_hour'),
	'includes/fn/visitor_pages.php' => array('pg_visitor_page_key', 'pg_visitor_pages_join', 'pg_visitor_pages_sort', 'pg_visitor_pages_home_names', 'pg_visitor_pages_views', 'pg_visitor_pages_with_records', 'pg_visitor_pages_with_record_scores', 'pg_visitor_pages', 'pg_visitor_page_busiest'),
	'includes/fn/visitor_records.php' => array('pg_visitor_record_is_address', 'pg_visitor_record_address_url', 'pg_visitor_record_key_map', 'pg_visitor_record_drop_drawing', 'pg_visitor_record_merge_rows', 'pg_visitor_record_apply', 'pg_visitor_records_base', 'pg_visitor_records_home_ids', 'pg_visitor_record_rows', 'pg_visitor_records_told_sql', 'pg_visitor_record_top_content', 'pg_visitor_record_keys_told', 'pg_visitor_record_lower', 'pg_visitor_record_views_read', 'pg_visitor_record_keys'),
	'includes/visitors/traffic.php' => array('pg_visitors_traffic_ranges', 'pg_visitors_traffic_note', 'pg_visitors_traffic_notes', 'pg_visitors_traffic_top_notes'),
	'includes/api/resources/visitors.php' => array('api_top_content_present', 'api_reports_top_content', 'api_reports_top_content_for', 'api_reports_pages', 'api_reports_pages_for', 'api_page_figures'),
) as $file => $functions) {
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$code = str_replace('@mysqli_fetch_assoc($result)', '$result->fetch(PDO::FETCH_ASSOC)', $code);
	$code = preg_replace('/^\s*require_once\(.*$/m', '', $code);

	preg_match_all("/^(?:const |    define\\(')(PG_\\w+)(?: = |', )([^;)]+)\\)?;/m", $code, $constants, PREG_SET_ORDER);

	foreach ($constants as $constant) {
		if (!defined($constant[1])) {
			define($constant[1], is_numeric($constant[2]) ? (int) $constant[2] : trim($constant[2], "'"));
		}
	}

	foreach ($functions as $function) {
		if (preg_match('/^function ' . $function . '\(.*?^}/ms', $code, $match)) {
			eval($match[0]);
		}
	}
}

// What a call answers, the queries it asked and how often the rule was asked.
$count = function ($does) use (&$queries, &$judged) {
	$queries = array();
	$judged = 0;
	$out = $does();

	return array('says' => $out, 'reads' => count($queries), 'judged' => $judged);
};
$read = function ($user) use ($count, &$person, &$sent) {
	$person = $user;

	return array(
		'top' => $count(function () use (&$sent) {
			api_reports_top_content(array('limit' => 4));
			return array_column($sent['data'], 'label');
		}),
		'pages' => $count(function () use (&$sent) {
			api_reports_pages(array('limit' => 3, 'sort' => 'clicks'));
			return array('total' => $sent['total'], 'paths' => array_column($sent['rows'], 'path'), 'titles' => array_column($sent['rows'], 'title'));
		}),
		'hours' => $count(function () use ($user) {
			return array_filter(pg_visitors_traffic_notes(array('grain' => 'hour', 'from' => '2026-12-20', 'to' => '2026-12-20'), array(), $user));
		}),
		'days' => $count(function () use ($user) {
			return pg_visitors_traffic_notes(array('grain' => 'day', 'from' => '2026-12-19', 'to' => '2026-12-20'), array('2026-12-19', '2026-12-20'), $user);
		}),
		'all_pages' => $count(function () use ($user) {
			$rows = array_map('strval', array_keys(pg_visitor_pages('2026-12-19', '2026-12-20', true, $user)['rows']));
			sort($rows);
			return $rows;
		}),
	);
};

$answer = array(
	'manager' => $read(array('id' => 1, 'role' => 2)),
	'user'    => $read(array('id' => 7, 'role' => 3, 'manage_ecommerce' => false)),
);

// Twice the records, the same reads.
$pdo->exec("INSERT INTO visitor_content_hourly (stat_date, stat_hour, page_id, page_name, item_type, item_id, views) SELECT stat_date, stat_hour, page_id, page_name || 'x', item_type, item_id + 1000, views FROM visitor_content_hourly WHERE item_type = 'form'");
$answer['twice'] = $read(array('id' => 7, 'role' => 3, 'manage_ecommerce' => false));

echo json_encode($answer);
