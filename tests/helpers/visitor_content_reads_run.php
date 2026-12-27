<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads the content lists of Visitors from a small rollup on an in-memory
 * SQLite database, in a PHP of its own so its stubs meet no other test's
 * functions: the queries are the product's own code. Prints one JSON object
 * for tests/visitor_content_reads_test.php: the answers, and the same figures
 * added up here row by row.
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

require __DIR__ . '/sqlite.php';

// The servers compare names without regard to case and to a space at the end.
$fold = function ($name) { return mb_strtolower(rtrim((string) $name), 'UTF-8'); };
$pdo = pg_test_sqlite(array(
	'WEIGHT_STRING' => $fold,
	'CRC32' => function ($text) { return crc32((string) $text); },
	'CONCAT' => function (...$parts) { return implode('', $parts); },
	'REVERSE' => function ($text) { return strrev((string) $text); },
));
$pdo->exec('CREATE TABLE visitor_content_hourly (id INTEGER PRIMARY KEY, stat_date TEXT, stat_hour INTEGER, page_id INTEGER, page_name TEXT COLLATE NOCASE, item_type TEXT, item_id INTEGER, views INTEGER)');

$rows = array();

// Forty pages over three days; page 7 was renamed, page 8's name changed its
// case, names of deleted pages, records drawn by two pages, products, and
// pages with equal views.
foreach (array('2026-12-19', '2026-12-20', '2026-12-21') as $day => $date) {
	for ($page = 1; $page <= 40; $page++) {
		$name = 'page-' . $page;
		$name = (($page === 7) && ($day < 2)) ? 'old-page' : ((($page === 8) && ($day === 1)) ? 'Page-8' : $name);
		$rows[] = array($date, 3 + $page % 20, $page, $name, '', 0, 1 + ($page * 7) % 11);
	}

	$rows[] = array($date, 4, 0, 'gone-a', '', 0, 9);
	$rows[] = array($date, 5, 0, 'Gone-A', '', 0, 5);
	$rows[] = array($date, 6, 0, 'gone-b', '', 0, 3);

	for ($record = 1; $record <= 12; $record++) {
		$rows[] = array($date, 2 + $record, ($record % 2) ? 50 : 51, 'blog/article-' . $record, 'form', $record, 3 + $record % 5);
		$rows[] = array($date, 2 + $record, 60, 'shop', 'product', $record, 2 + $record % 4);
	}

	$rows[] = array($date, 20, 50, 'blog-post', 'form', 0, 99);
}

$insert = $pdo->prepare('INSERT INTO visitor_content_hourly (stat_date, stat_hour, page_id, page_name, item_type, item_id, views) VALUES (?, ?, ?, ?, ?, ?, ?)');

foreach ($rows as $row) {
	$insert->execute($row);
}

function pg_visitor_rollup_ready() { return true; }
function pg_visitor_label_content_rows($rows) { return $rows; }
function e($text) { return str_replace("'", "''", (string) $text); }

$queries = array();

function db_q($sql, array $params = array())
{
	global $pdo, $queries;

	$queries[] = $sql;
	$query = $pdo->prepare(str_replace('USE INDEX (PRIMARY)', '', $sql));

	foreach (array_values($params) as $at => $value) {
		$query->bindValue($at + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
	}

	$query->execute();

	return $query;
}

function db_items($sql) { return db_q($sql)->fetchAll(PDO::FETCH_ASSOC); }

// The product's own functions, their rows read from SQLite.
foreach (array(
	'includes/fn/seo.php' => array('pg_visitor_name_group_sql', 'pg_visitor_content_parts_sql', 'pg_visitor_top_content'),
	'includes/fn/visitor_pages.php' => array('pg_visitor_pages_views'),
	'includes/visitors/content.php' => array('pg_visitors_content_dates', 'pg_visitors_content_read', 'pg_visitors_content_lists', 'pg_visitors_content_sums', 'pg_visitors_content_rank', 'pg_visitors_content_in_order', 'pg_visitors_content_names'),
) as $file => $functions) {
	$code = str_replace('@mysqli_fetch_assoc($result)', '$result->fetch(PDO::FETCH_ASSOC)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	foreach ($functions as $function) {
		preg_match('/^function ' . $function . '\(.*?^}/ms', $code, $match);
		eval($match[0]);
	}
}

define('PG_VISITOR_PAGES_DEPTH', 1000);

// The same figures without SQL: key => views.
$sum = function ($key, $keep) use ($rows) {
	$out = array();

	foreach ($rows as $row) {
		if ($keep($row)) {
			$name = $key($row);
			$out[$name] = ($out[$name] ?? 0) + $row[6];
		}
	}

	ksort($out);

	return $out;
};

$window = array('first' => '2026-12-20', 'last' => '2026-12-21', 'last_hour' => 12);
$inside = function ($row) { return ($row[0] === '2026-12-20') || (($row[0] === '2026-12-21') && ($row[1] <= 12)); };
$two_days = function ($row) { return $row[0] >= '2026-12-20'; };

$answer = array('pages' => pg_visitors_content_read('page', $window, 500));
$answer['pages_queries'] = $queries;
$queries = array();
$answer['top'] = pg_visitors_content_read('page', $window, 10);
$answer['bare'] = pg_visitors_content_read('page', $window, 500, false);
$answer['together'] = pg_visitors_content_lists(array('page' => 500, 'product' => 500), $window);
$answer['products'] = pg_visitors_content_read('product', $window, 500);
$answer['names'] = pg_visitor_pages_views('2026-12-20', '2026-12-21');
$answer['content'] = pg_visitor_top_content('2026-12-20', '2026-12-21', 500);
$answer['queries'] = $queries;

// The same lists with the buckets far apart: each type by its own index.
$pdo->exec('UPDATE visitor_content_hourly SET id = -id');
$pdo->exec('UPDATE visitor_content_hourly SET id = -id * 1000');
$queries = array();
$answer['apart'] = pg_visitors_content_lists(array('page' => 500, 'product' => 500), $window);
$answer['apart_queries'] = $queries;

$answer['in_order'] = array(pg_visitors_content_in_order(1, 20, 1), pg_visitors_content_in_order(1, 21, 1), pg_visitors_content_in_order(5000001, 5010000, 1000));

$answer['expected'] = array(
	'pages' => $sum(function ($row) use ($fold) { return ($row[4] === 'form') ? 'form:' . $row[5] : (($row[2] > 0) ? 'page:' . $row[2] : 'name:' . $fold($row[3])); },
		function ($row) use ($inside) { return $inside($row) && (($row[4] === '') || (($row[4] === 'form') && ($row[5] > 0))); }),
	'products' => $sum(function ($row) { return 'product:' . $row[5]; }, function ($row) use ($inside) { return $inside($row) && ($row[4] === 'product'); }),
	'names' => $sum(function ($row) use ($fold) { return $fold($row[3]) . '|' . $row[4] . '|' . $row[5]; }, $two_days),
	'content' => $sum(function ($row) use ($fold) { return $row[2] . '|' . $fold($row[3]) . '|' . $row[4] . '|' . $row[5]; }, $two_days),
);

echo json_encode($answer);
