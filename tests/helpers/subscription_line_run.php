<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the SQL a subscription's product name and code are read by
 * (includes/fn/subscription_line.php, subscriptions_operator.php) over an
 * in-memory SQLite: one row without an own line, one whose product_id alone
 * differs, one with an own quantity, one changed to another product; and the
 * first one as read before the upgrade. Prints JSON.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$ready = true;
function pg_schema_has($table, $column = '') { global $ready; return $ready || ($table !== 'subscriptions'); }

foreach (array('order_line_title', 'subscription_line', 'subscriptions_operator') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE subscriptions (id INTEGER, product_id INTEGER, order_item_id INTEGER, quantity INTEGER, line_answers TEXT)");
$pdo->exec("CREATE TABLE order_items (id INTEGER, product_id INTEGER, product_name TEXT, product_title TEXT, quantity INTEGER)");
$pdo->exec("CREATE TABLE products (id INTEGER, name TEXT, short_description TEXT)");
$pdo->exec("INSERT INTO products VALUES (44, 'FIRST', 'First'), (45, 'SECOND', 'Second')");
$pdo->exec("INSERT INTO order_items VALUES (9, 44, 'FIRST', 'First title', 2)");
$pdo->exec("INSERT INTO subscriptions VALUES (1, 44, 9, NULL, NULL), (2, 45, 9, NULL, NULL), (3, 44, 9, 3, NULL), (4, 45, 9, 1, '[]')");

$read = function ($id) use ($pdo) {
	return array_map('strval', $pdo->query("SELECT " . pg_subscription_product_name_sql() . ", " . pg_subscription_product_code_sql() . "
		FROM subscriptions AS s
		LEFT JOIN order_items AS oi ON oi.id = s.order_item_id
		LEFT JOIN products AS p ON p.id = s.product_id
		WHERE s.id = " . (int) $id)->fetch(PDO::FETCH_NUM));
};

$out = array();

foreach (array(1, 2, 3, 4) as $id) {
	$out[$id] = $read($id);
}

$ready = false;
$out['old'] = $read(1);

echo json_encode($out);
