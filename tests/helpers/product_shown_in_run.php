<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs includes/fn/product_shown_in.php against stored rows in SQLite, in a
 * process of its own, for tests/product_shown_in_test.php. The answer is one
 * JSON object.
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
set_error_handler(function ($level, $message, $file, $line) {
	throw new ErrorException($message, 0, $level, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$told = array();
$affected = 0;

function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach ((array) $text['vars'] as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}

function db($sql)
{
	global $pdo, $affected;
	$result = $pdo->query($sql);
	$affected = $result->rowCount();

	return $result;
}

function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }
function get_token_query_string_field() { return '&amp;token=t'; }
function pg_catalog_bin_live_sql($table) { return ' AND (' . $table . ".recycled = '0')"; }
function pg_catalog_search_pages_for_groups($groups) { return array(); }
function pg_catalog_rebuild_search_tag_clouds($pages) {}
function pg_product_groups_changed($groups, $user_id) { global $told; $told[] = array('groups', $groups, $user_id); }
function pg_marketplace_products_changed($products) { global $told; $told[] = array('marketplaces', $products); }
function pg_announce($event, $data) { global $told; $told[] = array($event, $data['id']); }

$pdo->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, enabled TEXT, recycled TEXT DEFAULT '0')");
$pdo->exec("CREATE TABLE product_groups (id INTEGER PRIMARY KEY, name TEXT, parent_id TEXT, enabled TEXT, display_type TEXT, recycled TEXT DEFAULT '0')");
$pdo->exec('CREATE TABLE products_groups_xref (product INTEGER, product_group INTEGER, sort_order INTEGER DEFAULT 0)');

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_picture_line.php');

$group = function ($id, $parent, $enabled = 1, $type = 'browse', $recycled = 0) use ($pdo) {
	$pdo->exec("INSERT INTO product_groups VALUES (" . $id . ", 'G" . $id . "', '" . $parent . "', '" . $enabled . "', '" . $type . "', '" . $recycled . "')");
};
$answer = array();

// A shop without a product group.
$pdo->exec("INSERT INTO products VALUES (1, 'NEW-1', '1', '0')");
$answer['empty_top'] = pg_product_top_group();
$answer['empty_message'] = pg_product_no_group_message(1);
$answer['empty_add'] = pg_product_add_to_top_group(1, 5);

$group(31, 0);
$group(37, 31);
$group(40, 31, 0);              // switched off
$group(41, 999);                // under no top group
$group(43, 37, 1, 'select');    // a variant set
$group(44, 31, 1, 'browse', 1); // in the Recycle Bin

$pdo->exec("INSERT INTO products VALUES (2, 'FILED', '1', '0'), (3, 'IN-OFF', '1', '0'), (4, 'IN-LOST', '1', '0'), (5, 'MEMBER', '1', '0'),
	(6, 'IN-BINNED', '1', '0'), (7, 'IN-DELETED', '1', '0'), (8, 'OFF-SALE', '0', '0'), (9, 'BINNED', '1', '1'), (10, 'BOTH', '1', '0')");
$pdo->exec('INSERT INTO products_groups_xref (product, product_group, sort_order) VALUES (2, 37, 0), (3, 40, 0), (4, 41, 0), (5, 43, 0), (6, 44, 0), (7, 98, 0), (10, 44, 0), (10, 37, 0), (2, 31, 4), (NULL, 31, 0), (NULL, NULL, 0)');

$answer['view'] = array_map('intval', db_values('SELECT products.id FROM products WHERE ' . pg_product_on_sale_no_group_where() . pg_catalog_bin_live_sql('products') . ' ORDER BY products.id'));
$answer['asked'] = pg_products_in_no_group(array('1', 2, 6, 8, 9, 0, 'x', 1));
$answer['asked_none'] = pg_products_in_no_group(array());
$answer['top'] = pg_product_top_group();
$answer['message'] = pg_product_no_group_message(1);
$answer['screen'] = pg_product_no_group_after('<p>x</p>', 1);
$answer['message_filed'] = pg_product_no_group_message(2);
$answer['message_off_sale'] = pg_product_no_group_message(8);

// A proposed change that puts a stored product on sale; its own pictures
// are named, so the files are not asked.
$enable = array('enabled' => true, 'images' => array());
$answer['card_update'] = ws_picture_line_change('product', 'update', 8, $enable);
$answer['card_update_filed'] = ws_picture_line_change('product', 'update', 2, $enable);

$answer['first'] = pg_product_add_to_top_group(1, 5);
$answer['told'] = $told;
$told = array();
$answer['second'] = pg_product_add_to_top_group(1, 5);
$answer['filed'] = pg_product_add_to_top_group(2, 5);
$answer['binned'] = pg_product_add_to_top_group(9, 5);
$answer['missing'] = pg_product_add_to_top_group(77, 5);
$answer['told_again'] = $told;
$answer['links'] = db_items('SELECT product_group, sort_order FROM products_groups_xref WHERE product = 1');

$pdo->exec("UPDATE product_groups SET enabled = '0' WHERE id = 31");
$answer['off_top'] = pg_product_top_group();
$pdo->exec("UPDATE product_groups SET enabled = '1', display_type = 'select' WHERE id = 31");
$answer['set_top'] = pg_product_top_group();

print json_encode($answer);
