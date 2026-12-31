<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks which records a person is told by name on an in-memory SQLite
 * database, in a PHP of its own so its stubs meet no other test's functions:
 * the rule of the dashboard's Content moves card, the card itself and the
 * lists of the Content tab of Visitors, all the product's own code.
 * With "off" the shop is switched off. Prints one JSON object for
 * tests/content_named_test.php.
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
define('ECOMMERCE', !in_array('off', $argv, true));

require __DIR__ . '/sqlite.php';

$pdo = pg_test_sqlite(array(
	'CONCAT' => function (...$parts) { return implode('', $parts); },
	'FIELD' => function ($value, ...$list) { $at = array_search((string) $value, $list, true); return ($at === false) ? 0 : $at + 1; },
	'GREATEST' => function (...$values) { return max($values); },
));
$pdo->exec('CREATE TABLE visitor_content_hourly (id INTEGER PRIMARY KEY, stat_date TEXT, stat_hour INTEGER, page_id INTEGER, page_name TEXT, item_type TEXT, item_id INTEGER, views INTEGER)');
$pdo->exec('CREATE TABLE forms (id INTEGER PRIMARY KEY, page_id INTEGER, submitted_timestamp INTEGER, complete INTEGER)');
$pdo->exec('CREATE TABLE page (page_id INTEGER PRIMARY KEY, page_name TEXT, page_folder INTEGER)');
$pdo->exec('CREATE TABLE custom_form_pages (page_id INTEGER PRIMARY KEY, form_name TEXT, collection INTEGER)');
$pdo->exec("INSERT INTO custom_form_pages VALUES (10, 'Blog', 1), (20, 'News', 1), (30, 'Contact', 0)");
$pdo->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, enabled INTEGER, created_timestamp INTEGER, name TEXT, short_description TEXT, address_name TEXT)');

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

// Product 1 has a code and a name, product 2 a code alone, product 3 a name
// alone.
$pdo->exec("INSERT INTO products VALUES (1, 1, 100, 'LAMP-01', 'Desk Lamp', 'desk-lamp'), (2, 0, 100, 'CHAIR-02', ' ', 'chair'), (3, 0, 100, '', 'Stool', 'stool')");

// Product 1 stands in group 2, product 2 in groups 2 and 3; group 4 is in
// the recycle bin, group 5 is no longer there and group 6 is off sale.
$pdo->exec('CREATE TABLE product_groups (id INTEGER PRIMARY KEY, name TEXT, short_description TEXT, enabled INTEGER, address_name TEXT)');
$pdo->exec("INSERT INTO product_groups VALUES (2, 'Lamps', 'All our lamps', 1, 'lamps'), (3, '', 'Chairs', 1, 'chairs'), (4, 'Old', '', 1, 'old'), (6, 'Closed', '', 0, 'closed')");
$pdo->exec('CREATE TABLE products_groups_xref (product INTEGER, product_group INTEGER, sort_order INTEGER)');
$pdo->exec('INSERT INTO products_groups_xref VALUES (1, 2, 1), (2, 2, 1), (2, 3, 2), (2, 4, 3)');

foreach (array(1, 2, 11, 21, 31, 99) as $id) {
	$pdo->exec("INSERT INTO visitor_content_hourly (stat_date, stat_hour, page_id, page_name, item_type, item_id, views) VALUES ('2026-12-20', 2, 21, 'a/r-" . $id . "', 'form', " . $id . ", 40)");
}

$pdo->exec("INSERT INTO visitor_content_hourly (stat_date, stat_hour, page_id, page_name, item_type, item_id, views) VALUES ('2026-12-20', 3, 50, 'about', '', 0, 5), ('2026-12-20', 3, 60, 'shop', 'product', 1, 30), ('2026-12-20', 3, 60, 'shop', 'product', 2, 30), ('2026-12-20', 3, 60, 'shop', 'product_group', 2, 30), ('2026-12-20', 3, 60, 'shop', 'product_group', 5, 30), ('2026-12-20', 3, 60, 'shop', 'product_group', 4, 30), ('2026-12-20', 3, 60, 'shop', 'product_group', 6, 20)");

// The two days before: record 1 rose, record 11 and product 1 fell, and what
// nobody but some may see rose the most.
$pdo->exec("INSERT INTO visitor_content_hourly (stat_date, stat_hour, page_id, page_name, item_type, item_id, views) VALUES ('2026-12-18', 1, 21, 'a/r-1', 'form', 1, 20), ('2026-12-19', 1, 21, 'a/r-11', 'form', 11, 100), ('2026-12-19', 1, 21, 'b/r-101', 'form', 101, 20), ('2026-12-19', 1, 21, 'a/r-2', 'form', 2, 20), ('2026-12-18', 1, 60, 'shop', 'product', 1, 90)");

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

function content_named_run_query($sql) { return db_q($sql); }
function db_items($sql) { return db_q($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_value($sql) { return db_q($sql)->fetchColumn(); }
function db_values($sql) { return db_q($sql)->fetchAll(PDO::FETCH_COLUMN); }
function pg_visitor_rollup_ready() { return true; }
function pg_visitor_records_home_ids() { return array(); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }

// What other modules answer: person 7 edits folder 1, person 8 folder 2.
function get_folders_that_user_has_access_to($user_id) { global $folders_read; $folders_read++; return array(7 => array(1), 8 => array(2))[$user_id] ?? array(); }
function pg_page_judged_folder_sql($folders) { return $folders ? 'page.page_folder IN (' . implode(',', $folders) . ')' : '0'; }
function pg_form_content_context() { return array('blog_page_id' => 0, 'collections' => true); }
function pg_form_content_sql($table) { return $table . '.page_id IN (10, 20)'; }
function pg_designer_not_binned_sql($column) { return ' AND ' . $column . ' <> 9'; }
function pg_catalog_bin_live_sql($table) { return ($table === 'product_groups') ? ' AND product_groups.id <> 4' : ''; }
function pg_form_reference_has_record_page($form_page_id) { return (int) $form_page_id === 10; }
function pg_reference_shown_sql($form_page_id, $strict) { return 'forms.id < 10'; }
function encode_url_path($path) { return $path; }
function escape_like($text) { return $text; }
function pg_row_own_name($name, $id) { return $name; }
function pg_visitor_pages_home_names() { return array('home'); }
function pg_content_moves_published($form_page_id, array $submitted) { return $submitted; }
function pg_page_clicks_records_ready() { return true; }
function pg_visitors_record_url($period, $type, $id) { return $type . '.' . $id; }
function pg_format_number($number, $decimals) { return (string) $number; }

// The counter knows every record it is asked about, viewed as its id says.
function pg_page_clicks_records_on(array $ids, array $page_ids)
{
	$out = array();

	foreach ($page_ids as $page_id) {
		foreach ($ids as $type => $list) {
			foreach ($list as $id) {
				$out[$page_id][$type . '.' . $id] = array('views' => 1000 - $id, 'clicks' => 0);
			}
		}
	}

	return $out;
}

function pg_visitor_records_read(array $ids) { $out = array(); foreach ($ids as $id) { $out[$id] = array('title' => 'Record ' . $id, 'form_name' => '', 'reference_code' => ''); } return $out; }

foreach (array(
	'includes/fn/visitor_pages.php' => array('pg_visitor_page_key'),
	'includes/fn/visitor_records.php' => array('pg_visitor_record_drop_drawing', 'pg_visitor_record_is_address', 'pg_visitor_record_key_map', 'pg_visitor_record_views_read', 'pg_visitor_record_keys', 'pg_visitor_record_keys_told', 'pg_visitor_record_lower', 'pg_visitor_records_base', 'pg_visitor_record_apply'),
	'includes/fn/widget_helpers.php' => array('pg_product_store_name'),
	'includes/fn/seo.php' => array('pg_visitor_label_content_rows'),
	'includes/api/resources/visitors.php' => array('api_top_content_present'),
	'includes/dashboard/v2/cards/moves.php' => array('pg_content_named', 'pg_content_named_keep', 'pg_content_named_articles', 'pg_content_named_products', 'pg_content_named_groups', 'pg_content_named_lists', 'pg_content_moves_shown', 'pg_content_move', 'pg_content_moves_candidates', 'pg_content_moves_pick', 'pg_content_moves_names', 'pg_content_moves_articles', 'pg_content_moves_products', 'pg_content_move_is_new'),
	'includes/visitors/shell.php' => array('pg_visitors_change_data'),
	'includes/visitors/record.php' => array('pg_visitors_records_told'),
	'includes/visitors/clicks.php' => array('pg_visitors_clicks_records', 'pg_visitors_clicks_rest'),
	'includes/panel/designer_clicks.php' => array('pg_designer_clicks_told'),
	'includes/visitors/content.php' => array('pg_visitors_content_window', 'pg_visitors_content_choice', 'pg_visitors_content_read', 'pg_visitors_content_split', 'pg_visitors_content_sort', 'pg_visitors_content_ids', 'pg_visitors_content_search', 'pg_visitors_content_members', 'pg_visitors_content_groups', 'pg_visitors_content_names', 'pg_visitors_content_data', 'pg_visitors_content_moves', 'pg_visitors_content_lower_names', 'pg_visitors_content_landing_records'),
	'includes/visitors/alerts.php' => array('pg_visitors_alerts_fall', 'pg_visitors_alerts_fold', 'pg_visitors_alerts_page_losses', 'pg_visitors_alerts_landing', 'pg_visitors_alerts_landing_told'),
) as $file => $functions) {
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$code = str_replace('@mysqli_fetch_assoc($result)', '$result->fetch(PDO::FETCH_ASSOC)', $code);
	$code = str_replace('@mysqli_query(db::$con, ', 'content_named_run_query(', $code);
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
$ids = array('form' => array(1, 2, 11, 21, 31, 99), 'product' => array(1, 2), 'product_group' => array(2, 4, 5, 6));
$window = array('first' => '2026-12-20', 'last' => '2026-12-21', 'last_hour' => 23);
$period = array('from_ts' => 50, 'to_ts' => 200);
$days = array('compare' => true, 'from_ts' => strtotime('2026-12-20'), 'to_ts' => strtotime('2026-12-22'), 'previous_from_ts' => strtotime('2026-12-18'), 'previous_to_ts' => strtotime('2026-12-20'));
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

// The groups each place names, and what it asks of their table.
$groups_told = function ($user) use ($count, $days, $ids, $told, &$queries) {
	$asked = array('product_group' => $ids['product_group']);
	$rows = array_map(function ($id) { return array('item_type' => 'product_group', 'item_id' => $id); }, $asked['product_group']);
	$places = array(
		'rule'    => function () use ($user, $asked) { return array_keys(pg_content_named($user, $asked)['product_group'] ?? array()); },
		'lists'   => function () use ($user, $rows) { return array_column(pg_content_named_lists(array('rows' => $rows), $user)['rows'], 'item_id'); },
		'record'  => function () use ($user, $asked) { return array_keys(pg_visitors_records_told($user, $asked)['product_group']); },
		'layer'   => function () use ($user, $asked) { return pg_designer_clicks_told($user, $asked)['product_group']; },
		'content' => function () use ($user, $days, $told) { return $told(pg_visitors_content_data($days, $user, array())['lists']['product']); },
	);

	return array_map(function ($does) use ($count, &$queries) {
		$out = $count($does)[0];

		return array($out, array_values(array_filter($queries, function ($sql) { return strpos($sql, 'SELECT id FROM product_groups') === 0; })));
	}, $places);
};

if (!ECOMMERCE) {
	echo json_encode(array_map($groups_told, $people));
	exit;
}

foreach ($people as $name => $user) {
	$named = pg_content_named($user, $ids);
	$rows = array('form' => array(), 'product' => array());

	foreach (array_intersect_key($ids, $rows) as $type => $list) {
		foreach ($list as $id) {
			$rows[$type][$id] = array('type' => $type, 'id' => $id, 'now' => 50, 'before' => 60);
		}
	}

	list($data, $reads, $rights) = $count(function () use ($days, $user) {
		$data = pg_visitors_content_data($days, $user, array());

		return $data + array('moves' => pg_visitors_content_moves($data, $days));
	});

	$groups = array();

	foreach (array(0, 2, 3, 4) as $group) {
		$chosen = pg_visitors_content_data($days, $user, array('content_kind' => 'product', 'content_collection' => $group));
		$groups[$group] = $told($chosen['rows']);
	}

	$landing = array();

	foreach (array('about', 'b/r-101', 'a/r-1', 'a/r-11', 'a/r-31', 'gone/post', 'news/today') as $value) {
		$landing[] = array('value' => $value, 'home' => false, 'visits' => 3);
	}

	list($landed, $landing_reads, $landing_rights) = $count(function () use ($landing, $window, $user) {
		return pg_visitors_content_landing_records($landing, $window, $user, 10);
	});

	$answer[$name] = array(
		'named'   => array_map('array_keys', $named),
		'told'    => $groups_told($user),
		'card'    => array(
			array_column(pg_content_moves_articles($rows['form'], $named['form'], $period), 'id'),
			array_column(pg_content_moves_products($rows['product'], $named['product'], $period), 'id'),
		),
		'lists'   => array_map($told, $data['lists']),
		'kind'    => $data['choice']['kind'],
		'shown'   => $told($data['rows']),
		'moves'   => array_map(function ($ways) { return array_map(function ($rows) { return array_column($rows, 'id'); }, $ways); }, $data['moves']),
		'names'   => $data['collections'],
		'groups'  => array($chosen['collections'], $groups),
		'landing' => array_column($landed, 'value'),
		'titles'  => array_values(array_filter(array_map(function ($row) { return $row['record']['title'] ?? ''; }, $landed))),
		'reads'   => array($reads, $rights, $landing_reads, $landing_rights),
		'alerts'  => array_column(pg_visitors_alerts_landing_told(array(), array_map(function ($row) {
			return array('value' => $row['value'], 'visits' => 100 + strlen($row['value']));
		}, $landing), $window, $user), 'page'),
		'cut'     => array_column(pg_visitors_content_landing_records($landing, $window, $user, 2), 'value'),
	);
}

// How a product is written: on the cards, in the lists of Visitors, which all
// take their labels here, and in the API.
$shown = array();

foreach (array(array('product', 1), array('product', 2), array('product', 3), array('product_group', 2)) as $item) {
	$shown[] = array('item_type' => $item[0], 'item_id' => $item[1], 'page_id' => 60, 'page_name' => 'shop', 'views' => 5);
}

$cards = pg_content_moves_names(array('rising' => array(array('type' => 'product', 'id' => 1), array('type' => 'product', 'id' => 2), array('type' => 'product', 'id' => 3))));
$labelled = pg_visitors_content_names($shown);
$answer['written'] = array(
	'cards'  => array_column($cards['rising'], 'name'),
	'lists'  => array_column($labelled, 'label'),
	'api'    => array_column(array_map('api_top_content_present', $labelled), 'label'),
	'found'  => array(pg_visitors_content_search($shown, 'Desk Lamp'), pg_visitors_content_search($shown, 'LAMP-01')),
);

// Twice the records, the same reads.
$pdo->exec("INSERT INTO visitor_content_hourly (stat_date, stat_hour, page_id, page_name, item_type, item_id, views) SELECT stat_date, stat_hour, page_id, page_name || 'x', item_type, item_id + 1000, views FROM visitor_content_hourly WHERE item_type = 'form'");
$pdo->exec('INSERT INTO forms SELECT id + 1000, page_id, submitted_timestamp, complete FROM forms');
$answer['twice'] = array_slice($count(function () use ($days, $people) {
	$data = pg_visitors_content_data($days, $people['nothing'], array());

	return pg_visitors_content_moves($data, $days);
}), 1);

// Forty groups off sale, each viewed more than the one on sale, on one page.
for ($id = 201; $id <= 240; $id++) {
	$pdo->exec("INSERT INTO product_groups VALUES (" . $id . ", 'Closed " . $id . "', '', 0, 'closed-" . $id . "')");
	$pdo->exec("INSERT INTO visitor_content_hourly (stat_date, stat_hour, page_id, page_name, item_type, item_id, views) VALUES ('2026-12-20', 4, 70, 'groups', 'product_group', " . $id . ", 90)");
}

$pdo->exec("INSERT INTO visitor_content_hourly (stat_date, stat_hour, page_id, page_name, item_type, item_id, views) VALUES ('2026-12-20', 4, 70, 'groups', 'product_group', 2, 9)");

foreach (array('staff', 'nothing', 'shop') as $name) {
	$page = pg_visitors_clicks_records(array(array('page_id' => 70)), array('from' => '2026-12-20', 'to' => '2026-12-20'), '', $people[$name])[70] ?? array('rows' => array(), 'rest' => '');
	$answer['clicks'][$name] = array(array_column($page['rows'], 'url'), $page['rest']);
}

echo json_encode($answer);
