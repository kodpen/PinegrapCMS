<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks what the parts of a cart's sets still miss, what each set may hold and
 * which additions are refused, over an in-memory SQLite copy of their tables,
 * and prints the answers as JSON with the queries each took. A process of its
 * own, because the stand-ins take names the test runner has.
 * Usage: php cart_bundle_forms_run.php
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

class S { public static $pdo; public static $queries = 0; }

function db_items($sql)
{
	S::$queries++;

	return S::$pdo->query(preg_replace('/ # .*$/m', '', $sql))->fetchAll(PDO::FETCH_ASSOC);
}

function pg_schema_has($table, $column = '') { return $column !== 'rules'; }
function pg_order_item_active_sql() { return ' AND (order_items.saved_for_later = 0)'; }
function pg_tr_label($text) { return $text; }
function pg_product_store_name($title, $code) { return ($title !== '') ? $title : $code; }
function pg_stock_web_sql($table) { return $table . '.inventory_quantity'; }
function pg_tr_data_text($text) { return $text; }
function h($text) { return htmlspecialchars($text, ENT_QUOTES); }
function pg_sw_cart_url() { return '/cart-12'; }

function lang($text)
{
	foreach ((array) ($text['vars'] ?? array()) as $n => $var) {
		$text['string'] = str_replace('{var:' . ($n + 1) . '}', $var, $text['string']);
	}

	return is_array($text) ? $text['string'] : $text;
}

foreach (array('bundles', 'cart_form_reads', 'product_form_pieces', 'bundle_piece_limit', 'bundle_part_forms') as $module) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
}

S::$pdo = new PDO('sqlite::memory:');
S::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

foreach (array(
	"CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, short_description TEXT, bundle INTEGER DEFAULT 0, form INTEGER DEFAULT 0, form_name TEXT DEFAULT '',
		form_quantity_type TEXT DEFAULT '', form_label_column_width TEXT DEFAULT '', selection_type TEXT DEFAULT 'quantity', maximum_quantity INTEGER DEFAULT 0,
		inventory INTEGER DEFAULT 0, inventory_quantity INTEGER DEFAULT 0, backorder INTEGER DEFAULT 0)",
	'CREATE TABLE product_bundle_items (id INTEGER PRIMARY KEY, bundle_id INTEGER, product_id INTEGER, quantity INTEGER, sort_order INTEGER DEFAULT 0)',
	'CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, quantity INTEGER, saved_for_later INTEGER DEFAULT 0, product_title TEXT DEFAULT \'\')',
	"CREATE TABLE form_fields (id INTEGER PRIMARY KEY, product_id INTEGER, form_type TEXT DEFAULT 'product', name TEXT, label TEXT, type TEXT, required INTEGER, sort_order INTEGER DEFAULT 0,
		default_value TEXT, use_folder_name_for_default_value INTEGER, multiple INTEGER, size INTEGER, maxlength INTEGER, wysiwyg INTEGER, rows INTEGER, cols INTEGER, information TEXT, upload_folder_id INTEGER)",
	"CREATE TABLE form_data (id INTEGER PRIMARY KEY, order_item_id INTEGER, part_product_id INTEGER, form_id INTEGER DEFAULT 0, quantity_number INTEGER, form_field_id INTEGER, name TEXT DEFAULT '', data TEXT DEFAULT '', file_id INTEGER DEFAULT 0)",
	// 3 a cup asked once a piece, 4 a tray asked once a line, 5 a plain part.
	"INSERT INTO products (id, name, short_description, form, form_quantity_type) VALUES (3, 'CUP', 'Cup', 1, 'One Form per Quantity'), (4, 'TRAY', 'Tray', 1, 'One Form per Product'), (5, 'SPOON', 'Spoon', 0, '')",
	"INSERT INTO form_fields (id, product_id, name, label, type, required) VALUES (30, 3, 'name', 'Name', 'text box', 1), (31, 3, 'logo', 'Logo', 'file upload', 1), (32, 3, 'note', 'Note', 'text box', 0), (40, 4, 'stain', 'Stain', 'text box', 1)",
	// 50 two cups and a tray, 51 a tray, 52 a spoon, 53 101 cups, 54 cups listed twice, 55 and 56 a smaller limit of their own.
	"INSERT INTO products (id, name, short_description, bundle, maximum_quantity, inventory, inventory_quantity) VALUES
		(50, 'GIFT', 'Gift set', 1, 0, 0, 0), (51, 'TRAYS', '', 1, 0, 0, 0), (52, 'SPOONS', '', 1, 0, 0, 0), (53, 'CRATE', 'Crate', 1, 0, 0, 0),
		(54, 'TWICE', '', 1, 0, 0, 0), (55, 'FEW', '', 1, 10, 0, 0), (56, 'STOCK', '', 1, 0, 1, 8)",
	'INSERT INTO product_bundle_items (bundle_id, product_id, quantity) VALUES (50, 3, 2), (50, 4, 1), (51, 4, 1), (52, 5, 1), (53, 3, 101), (54, 3, 3), (54, 3, 1), (55, 3, 2), (56, 3, 2)',
	// Order 1: a filled set, one with gaps, one saved for later; order 2 sets that ask nothing; order 3 none.
	'INSERT INTO order_items (id, order_id, product_id, quantity, saved_for_later) VALUES (7, 1, 50, 1, 0), (8, 1, 50, 1, 0), (9, 1, 50, 1, 1), (10, 2, 52, 5, 0), (11, 3, 5, 500, 0)',
	"INSERT INTO form_data (order_item_id, part_product_id, quantity_number, form_field_id, data, file_id) VALUES
		(7, 3, 1, 30, 'Ada', 0), (7, 3, 1, 31, 'a.png', 5), (7, 3, 2, 30, 'Efe', 0), (7, 3, 2, 31, 'b.png', 6), (7, 4, 1, 40, 'oak', 0),
		(8, 3, 1, 30, 'Ada', 0), (8, 3, 1, 31, 'a.png', 0), (8, 3, 2, 30, '  ', 0), (8, 3, 2, 31, 'b.png', 6), (8, 0, 1, 40, 'own', 0)",
	// Order 4: two cups without a second name, a tray filled, one never filled, one saved for later, a shelf
	// whose field has no label. Order 5: a tray whose form was made again, one whose old form asked something else.
	"INSERT INTO products (id, name, short_description, form, form_quantity_type) VALUES (6, 'SHELF', '', 1, 'One Form per Product')",
	"INSERT INTO form_fields (id, product_id, name, label, type, required) VALUES (59, 6, 'text', '', 'information', 1), (60, 6, 'width', '', 'text box', 1)",
	"INSERT INTO order_items (id, order_id, product_id, quantity, saved_for_later, product_title) VALUES
		(20, 4, 3, 2, 0, 'Big cup'), (21, 4, 4, 1, 0, ''), (22, 4, 4, 3, 0, ''), (23, 4, 4, 1, 1, ''), (24, 4, 6, 1, 0, ''), (25, 5, 4, 1, 0, ''), (26, 5, 4, 1, 0, '')",
	"INSERT INTO form_data (order_item_id, part_product_id, quantity_number, form_field_id, name, data, file_id) VALUES
		(20, 0, 1, 30, 'name', 'Ada', 0), (20, 0, 1, 31, 'logo', 'a.png', 5), (20, 0, 2, 30, 'name', ' ', 0), (20, 0, 2, 31, 'logo', 'b.png', 6), (20, 0, 1, 32, 'note', '', 0),
		(21, 0, 1, 40, 'stain', 'oak', 0), (25, 0, 1, 39, 'stain', 'oak', 0), (26, 0, 1, 38, 'colour', 'red', 0)",
) as $sql) {
	S::$pdo->exec($sql);
}

$out = array();
$ask = function ($name, $what) use (&$out) {
	S::$queries = 0;
	$out[$name] = array('is' => $what(), 'queries' => S::$queries);
};

$ask('missing', function () { return pg_bundle_order_parts_missing(1); });
$ask('missing_none', function () { return pg_bundle_order_parts_missing(2); });
$ask('missing_no_set', function () { return pg_bundle_order_parts_missing(3); });
$ask('told', function () { return pg_product_form_missing_told(1); });
$ask('told_own', function () { return pg_product_form_missing_told(4); });
$ask('told_none', function () { return pg_product_form_missing_told(2); });
$ask('told_changed_form', function () { return pg_product_form_missing_told(5); });
$ask('sold', function () { return array(pg_order_lines_unasked(4), pg_order_lines_unasked(2), pg_order_lines_unasked(5)); });
$ask('view_order', function () { return pg_order_parts_unasked_html(4, 'incomplete') . pg_order_parts_unasked_html(4, 'cancelled'); });
$ask('most', function () { return array_map('pg_bundle_piece_most', pg_bundle_piece_limits(array(50, 51, 52, 53, 54, 3, 0))); });
$ask('most_again', function () { return count(pg_bundle_piece_limits(array(50, 54))); });

$at = function ($product_id, $quantity, $reader = '') {
	return array_values(pg_bundle_quantity_refusals(array(array('product_id' => $product_id, 'quantity' => $quantity)), $reader));
};

$ask('at_limit', function () use ($at) { return array($at(50, 50), $at(54, 25), $at(51, 5000), $at(52, 5000), $at(5, 5000)); });
$ask('over', function () use ($at) { return array($at(50, 51), $at(54, 26), $at(53, 1)); });
$ask('staff', function () use ($at) { return $at(50, 51, 'staff'); });
$ask('smaller', function () use ($at) { return array($at(55, 51), $at(55, 51, 'cart'), $at(56, 51, 'cart')); });
$ask('line', function () { return array(pg_bundle_order_item_refusal(7, 50), pg_bundle_order_item_refusal(8, 51), pg_bundle_order_item_refusal(10, 900), pg_bundle_order_item_refusal(0, 900)); });

echo json_encode($out);
