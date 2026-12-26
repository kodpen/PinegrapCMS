<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real reader and writer of an order line's name
 * (includes/fn/order_line_title.php) over an SQLite shop: the names four
 * lines show, and what an order keeps when it is placed and its products
 * are renamed afterwards. Prints JSON after @@RESULT@@.
 *
 * Not a test file: tests/order_line_title_test.php runs it as a process of
 * its own, because it declares its own database helpers.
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
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

$con = new PDO('sqlite::memory:');
$con->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$upgraded = true;
$language = '';

function db_q($sql, array $params = array())
{
	$statement = $GLOBALS['con']->prepare($sql);
	$statement->execute($params);

	return $statement;
}

function db_items($sql)
{
	return db_q($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function lang($text)
{
	return $text;
}

function pg_schema_has($table, $column = null)
{
	return $GLOBALS['upgraded'];
}

// The German page's translations.
function pg_tr_product_fields($product)
{
	$german = array('Red wine 2025' => 'Rotwein 2025');

	if (($GLOBALS['language'] === 'de') && isset($german[$product['short_description']])) {
		$product['short_description'] = $german[$product['short_description']];
	}

	return $product;
}

require PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php';

$con->exec("CREATE TABLE products (id INT, name TEXT, short_description TEXT)");
$con->exec("CREATE TABLE order_items (id INT, order_id INT, product_id INT, product_name TEXT, product_title TEXT DEFAULT '')");
$con->exec("INSERT INTO products VALUES (1, 'W1', 'Red wine 2025'), (2, 'W2', '')");

function names($order_id)
{
	return array_column(db_items("SELECT " . pg_order_line_name_sql() . " AS shown FROM order_items
		LEFT JOIN products ON products.id = order_items.product_id WHERE order_id = " . (int) $order_id . " ORDER BY order_items.id"), 'shown');
}

$out = array();

// Order 1: as it was seen, a product of today, one without a name, one gone.
$con->exec("INSERT INTO order_items VALUES (1, 1, 1, 'W1', 'Red wine 2024'), (2, 1, 1, 'W1', ''), (3, 1, 2, 'W2', ''), (4, 1, 9, 'W9', ''), (5, 1, 9, 'W9', 'White wine')");
$out['names'] = names(1);
$upgraded = false;
$out['before_the_upgrade'] = names(1);
$upgraded = true;

// Order 2 is placed in the source language, order 3 on the German page, and
// order 4 brings a name of its own. Order 5 is a cart still open.
$con->exec("INSERT INTO order_items (id, order_id, product_id, product_name) VALUES (6, 2, 1, 'W1'), (7, 2, 2, 'W2'), (8, 3, 1, 'W1'), (10, 5, 1, 'W1')");
$con->exec("INSERT INTO order_items VALUES (9, 4, 1, 'W1', 'Wine, red, 0.75 l')");
pg_order_line_titles_keep(2);
$language = 'de';
pg_order_line_titles_keep(3);
$language = '';
pg_order_line_titles_keep(4);
$con->exec("UPDATE products SET short_description = 'Red wine 2026' WHERE id = 1");
$out['placed'] = names(2);
$out['german'] = names(3);
$out['named'] = names(4);
$out['cart'] = names(5);

// A name of 300 two-byte characters.
$con->exec("UPDATE products SET short_description = '" . str_repeat('ş', 300) . "' WHERE id = 1");
pg_order_line_titles_keep(5);
$out['long'] = names(5);

// A sold bundle and the answers given for its parts.
$con->exec("CREATE TABLE order_item_components (id INT, order_item_id INT, product_id INT, product_title TEXT DEFAULT '')");
$con->exec("CREATE TABLE form_data (id INT, order_item_id INT, part_product_id INT)");
$con->exec("INSERT INTO products VALUES (21, 'MUG', 'Mug 2026'), (23, 'TRAY', 'Tray 2026')");
$con->exec("INSERT INTO order_item_components VALUES (1, 60, 21, 'Mug 2025'), (2, 60, 22, 'Tea 2025'), (3, 60, 23, ''), (4, 60, 24, ''), (5, 61, 22, 'Another order')");
$con->exec("INSERT INTO form_data VALUES (1, 60, 21), (2, 60, 22), (3, 60, 23), (4, 60, 24)");

function parts($sql)
{
	return array_map(function ($row) {
		return pg_order_part_name($row['shown'], $row['name']);
	}, db_items($sql));
}

function sold_parts()
{
	return parts("SELECT " . pg_order_part_title_sql() . " AS shown, products.name FROM order_item_components
		LEFT JOIN products ON products.id = order_item_components.product_id WHERE order_item_id = 60 ORDER BY order_item_components.id");
}

$out['parts'] = sold_parts();

// The parts of a returned set the buyer kept, of the order alone; product 25
// is in a set whose contents were not kept with the order.
$found = array();
preg_match('/^function pg_return_kept_names\(.*?^\}/ms', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php')), $found);
eval($found[0]);
$con->exec("INSERT INTO products VALUES (25, 'BOX', 'Box')");
$con->exec("INSERT INTO order_items (id, order_id) VALUES (60, 66), (61, 67)");
$out['kept'] = pg_return_kept_names(array(21, 22, 23, 24, 25, 22), 66);
$upgraded = false;
$out['kept_before_the_upgrade'] = pg_return_kept_names(array(21, 22), 66);
$upgraded = true;
$out['part_answers'] = parts("SELECT " . pg_order_part_answer_title_sql() . " AS shown, part.name FROM form_data
	LEFT JOIN products AS part ON part.id = form_data.part_product_id ORDER BY form_data.id");
$upgraded = false;
$out['parts_before_the_upgrade'] = sold_parts();

echo '@@RESULT@@' . json_encode($out);
