<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the queries of includes/fn/subscription_answers.php over an in-memory
 * SQLite shop for tests/subscription_answers_test.php and prints JSON.
 * Subscription 1 has no answers of its own, 2 holds a changed number plate,
 * 3 holds none, 4 is cancelled, 5 has taken its last payment; each has a
 * first order and one renewal order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(__DIR__ . '/sqlite.php');

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$ready = true;
$asked = array();
$installed = true;
$pdo = pg_test_sqlite(array('CONCAT' => function () { return implode('', func_get_args()); }));

function pg_schema_has($table, $column = '') { global $ready; return $ready || ($table !== 'subscriptions'); }
function pg_subscriptions_ready() { global $installed; return $installed; }
// No line of this shop starts later than its order.
function pg_subscription_later_start_at($start_date, $now) { return 0; }
function pg_test_query($sql) { global $pdo; return $pdo->query(preg_replace('/(?<![\w])IF\(/', 'IIF(', $sql)); }
function db_items($sql) { return pg_test_query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $GLOBALS['asked'][] = $sql; return pg_test_query($sql)->fetch(PDO::FETCH_ASSOC) ?: null; }
function db_value($sql) { return pg_test_query($sql)->fetchColumn(); }
function db_values($sql) { return pg_test_query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function e($value) { return str_replace("'", "''", (string) $value); }
function pg_form_data_name_sql() { return "IF(form_data.name = '', COALESCE((SELECT form_fields.name FROM form_fields WHERE form_fields.id = form_data.form_field_id LIMIT 1), ''), form_data.name)"; }
function pg_form_data_label_sql() { return "COALESCE((SELECT form_fields.label FROM form_fields WHERE form_fields.id = form_data.form_field_id LIMIT 1), '')"; }

foreach (array('order_line_title', 'subscription_line', 'subscription_renewal', 'subscription_change', 'subscription_answers') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

foreach (array(
	"CREATE TABLE subscriptions (id INTEGER, product_id INTEGER, order_id INTEGER, order_item_id INTEGER, status TEXT, quantity INTEGER, line_answers TEXT, created_at INTEGER DEFAULT 1700000000)",
	"CREATE TABLE subscription_events (id INTEGER PRIMARY KEY, subscription_id INTEGER, kind TEXT, order_id INTEGER)",
	"CREATE TABLE order_items (id INTEGER, order_id INTEGER, product_id INTEGER, recurring_number_of_payments INTEGER, recurring_start_date TEXT DEFAULT '0000-00-00')",
	"CREATE TABLE order_item_components (id INTEGER, order_item_id INTEGER, product_id INTEGER, product_title TEXT)",
	"CREATE TABLE products (id INTEGER, name TEXT, short_description TEXT)",
	"CREATE TABLE files (id INTEGER, name TEXT, description TEXT, attachment INTEGER, folder INTEGER, size INTEGER, type TEXT)",
	"CREATE TABLE form_fields (id INTEGER, name TEXT, label TEXT, sort_order INTEGER)",
	"CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INTEGER DEFAULT 0, form_field_id INTEGER, data TEXT, file_id INTEGER DEFAULT 0, order_id INTEGER, order_item_id INTEGER, quantity_number INTEGER, name TEXT, type TEXT, part_product_id INTEGER DEFAULT 0)",
	"INSERT INTO form_fields VALUES (5, 'plate', 'Number plate:', 1), (6, 'photo', 'Photo', 2)",
	"INSERT INTO files VALUES (9, 'photo.jpg', '', 1, 1, 10, 'jpg')",
) as $sql) {
	$pdo->exec($sql);
}

$own = array(
	2 => json_encode(array(array('field_id' => 5, 'name' => 'plate', 'type' => 'standard', 'data' => '35 NEW 777', 'unit' => 1))),
	3 => '[]',
);

foreach (array(1, 2, 3, 4, 5) as $id) {
	$pdo->prepare("INSERT INTO subscriptions (id, product_id, order_id, order_item_id, status, quantity, line_answers) VALUES (?, 44, ?, ?, ?, NULL, ?)")->execute(array($id, 100 + $id, 200 + $id, ($id === 4) ? 'cancelled' : 'active', $own[$id] ?? null));
	$pdo->exec("INSERT INTO order_items (id, order_id, product_id, recurring_number_of_payments) VALUES (" . (200 + $id) . ", " . (100 + $id) . ", 44, " . (($id === 5) ? 2 : 0) . "), (" . (400 + $id) . ", " . (300 + $id) . ", 44, 0)");
	$pdo->exec("INSERT INTO subscription_events (subscription_id, kind, order_id) VALUES (" . $id . ", 'created', " . (100 + $id) . "), (" . $id . ", 'renewed', " . (300 + $id) . ")");

	foreach (array(200, 400) as $line) {
		$pdo->exec("INSERT INTO form_data (form_field_id, data, order_id, order_item_id, quantity_number, name, type) VALUES (5, '35 OLD 111', " . ($line - 100 + $id) . ", " . ($line + $id) . ", 1, 'plate', 'standard')");
		$pdo->exec("INSERT INTO form_data (form_field_id, data, file_id, order_id, order_item_id, quantity_number, name, type) VALUES (6, 'photo.jpg', 9, " . ($line - 100 + $id) . ", " . ($line + $id) . ", 1, 'photo', 'standard')");
	}
}

$rows = function ($id) {
	return pg_subscription_answers_rows($id);
};
$left = function ($order, $item, $value, $field = 5, $name = 'plate') {
	return pg_subscription_answers_left($order, $item, 1, array($field => array('id' => $field, 'name' => $name)), ($value === null) ? array() : array($field => array($value)));
};

$out = array('rows' => array(), 'left' => array());

foreach (array(1, 2, 3) as $id) {
	$out['rows'][$id] = array_column($rows($id), 'data');
}

$out['label'] = $rows(2)[0]['label'];
$out['left'] = array(
	'first line, no own answers' => $left(101, 201, '35 STAFF 1'),
	'first line, own answers'    => $left(102, 202, '35 STAFF 1'),
	'renewal, no own answers'    => $left(301, 401, '35 STAFF 1'),
	'renewal, own answers'       => $left(302, 402, '35 STAFF 1'),
	'renewal, already so'        => $left(302, 402, '35 NEW 777'),
	'renewal, another question'  => $left(302, 402, 'blue', 8, 'colour'),
	'cancelled'                  => $left(304, 404, '35 STAFF 1'),
	'last payment taken'         => $left(305, 405, '35 STAFF 1'),
	'another order'              => $left(900, 901, '35 STAFF 1'),
	'nothing changed'            => $left(302, 402, null),
);

foreach (array('first' => array(102, 202), 'renewal' => array(302, 402)) as $which => $line) {
	$asked = array();
	$left($line[0], $line[1], '35 STAFF 1');
	$out['asked'][$which] = array_values(array_filter($asked, function ($sql) { return strpos($sql, 'renewed_count') !== false; }));
}

$ready = false;
$out['rows']['old'] = array_column($rows(1), 'data');
$installed = false;
$out['left']['no table'] = $left(302, 402, '35 STAFF 1');

echo json_encode($out);
