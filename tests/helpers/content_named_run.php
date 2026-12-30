<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks which records a person is told by name on an in-memory SQLite
 * database, in a PHP of its own so its stubs meet no other test's functions:
 * the rule of the dashboard's Content moves card, the card itself and the
 * lists of the Content section of Visitors, all the product's own code.
 * Prints one JSON object for tests/content_named_test.php.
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

$pdo = pg_test_sqlite(array('CONCAT' => function (...$parts) { return implode('', $parts); }));
$pdo->exec('CREATE TABLE visitor_content_hourly (id INTEGER PRIMARY KEY, stat_date TEXT, stat_hour INTEGER, page_id INTEGER, page_name TEXT, item_type TEXT, item_id INTEGER, views INTEGER)');
$pdo->exec('CREATE TABLE forms (id INTEGER PRIMARY KEY, page_id INTEGER, submitted_timestamp INTEGER, complete INTEGER)');
$pdo->exec('CREATE TABLE page (page_id INTEGER PRIMARY KEY, page_name TEXT, page_folder INTEGER)');
$pdo->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, enabled INTEGER, created_timestamp INTEGER)');

// Form 10 and form 20 are articles' forms in folders 1 and 2, form 30 is
// another form in folder 1. Form 10's record page shows records 1 to 9 to
// the signed-in person, form 20 has no record page.
$pdo->exec("INSERT INTO page VALUES (10, 'form-a', 1), (20, 'form-b', 2), (30, 'contact', 1), (40, 'news/today', 1), (50, 'about', 1)");
$pdo->exec('INSERT INTO forms VALUES (1, 10, 100, 1), (2, 10, 100, 0), (11, 10, 100, 1), (21, 20, 100, 1), (31, 30, 100, 1)');

// Thirty records nobody but who edits folder 2 may see, the most viewed.
for ($id = 101; $id <= 130; $id++) {
	$pdo->exec('INSERT INTO forms VALUES (' . $id . ', 20, 100, 1)');
	$pdo->exec("INSERT INTO visitor_content_hourly (stat_date, stat_hour, page_id, page_name, item_type, item_id, views) VALUES ('2026-12-20', 1, 21, 'b/r-" . $id . "', 'form', " . $id . ", 500)");
}

$pdo->exec('INSERT INTO products VALUES (1, 1, 100), (2, 0, 100)');

foreach (array(1, 2, 11, 21, 31, 99) as $id) {
	$pdo->exec("INSERT INTO visitor_content_hourly (stat_date, stat_hour, page_id, page_name, item_type, item_id, views) VALUES ('2026-12-20', 2, 21, 'a/r-" . $id . "', 'form', " . $id . ", 40)");
}

$pdo->exec("INSERT INTO visitor_content_hourly (stat_date, stat_hour, page_id, page_name, item_type, item_id, views) VALUES ('2026-12-20', 3, 50, 'about', '', 0, 5), ('2026-12-20', 3, 60, 'shop', 'product', 1, 30), ('2026-12-20', 3, 60, 'shop', 'product', 2, 30), ('2026-12-20', 3, 60, 'shop', 'product_group', 2, 30)");

$queries = array();
$folders_read = 0;

function e($text) { return str_replace("'", "''", (string) $text); }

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
function db_values($sql) { return db_q($sql)->fetchAll(PDO::FETCH_COLUMN); }
function pg_visitor_rollup_ready() { return true; }

// What other modules answer: person 7 edits folder 1, person 8 folder 2.
function get_folders_that_user_has_access_to($user_id) { global $folders_read; $folders_read++; return array(7 => array(1), 8 => array(2))[$user_id] ?? array(); }
function pg_page_judged_folder_sql($folders) { return $folders ? 'page.page_folder IN (' . implode(',', $folders) . ')' : '0'; }
function pg_form_content_context() { return array(); }
function pg_form_content_sql($table) { return $table . '.page_id IN (10, 20)'; }
function pg_designer_not_binned_sql($column) { return ' AND ' . $column . ' <> 9'; }
function pg_catalog_bin_live_sql($table) { return ''; }
function pg_form_reference_has_record_page($form_page_id) { return (int) $form_page_id === 10; }
function pg_reference_shown_sql($form_page_id, $strict) { return 'forms.id < 10'; }
function pg_visitor_pages_home_names() { return array('home'); }
function pg_visitor_records_read(array $ids) { $out = array(); foreach ($ids as $id) { $out[$id] = array('title' => 'Record ' . $id, 'form_name' => '', 'reference_code' => ''); } return $out; }

foreach (array(
	'includes/fn/visitor_pages.php' => array('pg_visitor_page_key'),
	'includes/fn/visitor_records.php' => array('pg_visitor_record_is_address', 'pg_visitor_record_key_map', 'pg_visitor_record_views_read', 'pg_visitor_record_keys', 'pg_visitor_record_keys_told', 'pg_visitor_record_lower'),
	'includes/dashboard/v2/cards/moves.php' => array('pg_content_named', 'pg_content_named_keep', 'pg_content_named_articles', 'pg_content_named_products', 'pg_content_named_lists', 'pg_content_moves_shown', 'pg_content_moves_articles', 'pg_content_moves_products', 'pg_content_move_is_new'),
	'includes/visitors/content.php' => array('pg_visitors_content_dates', 'pg_visitors_content_lists', 'pg_visitors_content_sums', 'pg_visitors_content_rank', 'pg_visitors_content_in_order', 'pg_visitors_content_names', 'pg_visitors_content_lower_names', 'pg_visitors_content_landing_records'),
) as $file => $functions) {
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$code = str_replace('@mysqli_fetch_assoc($result)', '$result->fetch(PDO::FETCH_ASSOC)', $code);
	$code = preg_replace('/^\s*require_once\(.*$/m', '', $code);

	preg_match_all('/^const (PG_\w+) = ([^;]+);/m', $code, $constants, PREG_SET_ORDER);

	foreach ($constants as $constant) {
		if (!defined($constant[1])) {
			define($constant[1], is_numeric($constant[2]) ? (int) $constant[2] : trim($constant[2], "'"));
		}
	}

	foreach ($functions as $function) {
		if (!preg_match('/^function ' . $function . '\(.*?^}/ms', $code, $match)) {
			exit('no function ' . $function);
		}

		eval($match[0]);
	}
}

$people = array(
	'staff'    => array('id' => 1, 'role' => 2),
	'folder_1' => array('id' => 7, 'role' => 3, 'manage_ecommerce' => 0),
	'folder_2' => array('id' => 8, 'role' => 3, 'manage_ecommerce' => 0),
	'nothing'  => array('id' => 9, 'role' => 3, 'manage_ecommerce' => 0),
	'shop'     => array('id' => 9, 'role' => 3, 'manage_ecommerce' => 1),
);
$ids = array('form' => array(1, 2, 11, 21, 31, 99), 'product' => array(1, 2));
$window = array('first' => '2026-12-20', 'last' => '2026-12-21', 'last_hour' => 23);
$period = array('from_ts' => 50, 'to_ts' => 200);
$answer = array();

// What a list names, in its order: form:1, product:2, page:50.
$told = function (array $rows) {
	return array_map(function ($row) {
		return ($row['item_type'] === '') ? 'page:' . $row['page_id'] : $row['item_type'] . ':' . $row['item_id'];
	}, array_values($rows));
};
$count = function ($does) use (&$queries, &$folders_read) {
	$queries = array();
	$folders_read = 0;
	$out = $does();

	return array($out, count($queries), $folders_read);
};

foreach ($people as $name => $user) {
	$named = pg_content_named($user, $ids);
	$rows = array('form' => array(), 'product' => array());

	foreach ($ids as $type => $list) {
		foreach ($list as $id) {
			$rows[$type][$id] = array('type' => $type, 'id' => $id, 'now' => 50, 'before' => 60);
		}
	}

	list($lists, $reads, $rights) = $count(function () use ($window, $user) {
		return pg_visitors_content_lists(array('page' => 5, 'product' => 5, 'product_group' => 5), $window, true, $user);
	});

	$landing = array();

	foreach (array('about', 'b/r-101', 'a/r-1', 'a/r-11', 'a/r-31', 'gone/post', 'news/today') as $value) {
		$landing[] = array('value' => $value, 'home' => false, 'visits' => 3);
	}

	list($landed, $landing_reads, $landing_rights) = $count(function () use ($landing, $window, $user) {
		return pg_visitors_content_landing_records($landing, $window, $user, 10);
	});

	$answer[$name] = array(
		'named'   => array_map('array_keys', $named),
		'card'    => array(
			array_column(pg_content_moves_articles($rows['form'], $named['form'], $period), 'id'),
			array_column(pg_content_moves_products($rows['product'], $named['product'], $period), 'id'),
		),
		'lists'   => array_map($told, $lists),
		'landing' => array_column($landed, 'value'),
		'titles'  => array_values(array_filter(array_map(function ($row) { return $row['record']['title'] ?? ''; }, $landed))),
		'reads'   => array($reads, $rights, $landing_reads, $landing_rights),
		'cut'     => array_column(pg_visitors_content_landing_records($landing, $window, $user, 2), 'value'),
	);
}

// Twice the records, the same reads.
$pdo->exec("INSERT INTO visitor_content_hourly (stat_date, stat_hour, page_id, page_name, item_type, item_id, views) SELECT stat_date, stat_hour, page_id, page_name || 'x', item_type, item_id + 1000, views FROM visitor_content_hourly WHERE item_type = 'form'");
$pdo->exec('INSERT INTO forms SELECT id + 1000, page_id, submitted_timestamp, complete FROM forms');
$answer['twice'] = array_slice($count(function () use ($window, $people) {
	return pg_visitors_content_lists(array('page' => 5, 'product' => 5, 'product_group' => 5), $window, true, $people['nothing']);
}), 1);

echo json_encode($answer);
