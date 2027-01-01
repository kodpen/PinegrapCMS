<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the names of a withdrawal's lines, a return's items and a return's mail
 * on tables of its own: an order of two sizes of a paint with one name, two
 * dates of a workshop and a brush, and another customer's order of one size.
 *
 * Prints @@RESULT@@ and the answers as JSON (tests/order_line_apart_test.php).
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

class apart_db
{
	public static $con = null;
	public static $reads = 0;
	public static $typed = 0;
}

function db_items($sql)
{
	apart_db::$reads++;
	apart_db::$typed += (strpos($sql, 'form_data') !== false) ? 1 : 0;

	return apart_db::$con->query(preg_replace('/\bIF\(/', 'PG_IF(', $sql))->fetchAll(PDO::FETCH_ASSOC);
}

function pg_schema_has($table, $column = '') { return ($table === 'order_items') && ($column === 'product_title'); }
// A translation is looked up by the whole name.
function pg_tr_data_text($text) { return array('Wall paint' => 'Duvar boyası')[$text] ?? $text; }
function pg_product_store_name($title, $name) { return ($title !== '') ? $title : (string) $name; }

require_once(__DIR__ . '/sqlite.php');
require_once(__DIR__ . '/function_text.php');

pg_test_functions_define(array(
	'includes/fn/withdrawal_receipt.php' => array('pg_withdrawal_line_names', 'pg_withdrawal_line_name'),
	'includes/fn/forms.php' => array('pg_form_data_name_sql'),
	'includes/fn/returns.php' => array('pg_return_items_of', 'pg_return_mail_lines'),
));

apart_db::$con = pg_test_sqlite();
$as = method_exists(apart_db::$con, 'createFunction') ? 'createFunction' : 'sqliteCreateFunction';
apart_db::$con->$as('PG_IF', function ($is, $yes, $no) { return $is ? $yes : $no; }, 3);

foreach (array(
	"CREATE TABLE products (id INT, name TEXT, short_description TEXT, form_quantity_type TEXT DEFAULT 'One Form per Quantity')",
	"CREATE TABLE order_items (id INT, order_id INT, product_id INT, product_name TEXT, product_title TEXT, quantity INT DEFAULT 1)",
	"CREATE TABLE order_return_items (id INT, return_id INT, order_item_id INT, quantity INT)",
	// The large tin's product is gone since; the line kept its name and code.
	"INSERT INTO products (id, name, short_description) VALUES (1, 'PAINT-1', 'Wall paint'), (3, 'BRUSH', 'Brush'), (4, 'DAY', 'Workshop'), (5, 'SHIRT-S', 'Shirt'), (6, 'SHIRT-M', 'Shirt')",
	"INSERT INTO order_items (id, order_id, product_id, product_name, product_title) VALUES (1, 5, 1, 'PAINT-1', ''), (2, 5, 2, 'PAINT-10', 'Wall paint'), (3, 5, 3, 'BRUSH', 'Brush'), (4, 5, 4, 'DAY', 'Workshop'), (5, 5, 4, 'DAY', 'Workshop'), (6, 6, 1, 'PAINT-1', 'Wall paint'), (7, 7, 5, 'SHIRT-S', 'Shirt'), (8, 7, 5, 'SHIRT-S', 'Shirt'), (9, 7, 5, 'SHIRT-S', 'Shirt'), (10, 7, 6, 'SHIRT-M', 'Shirt'), (11, 7, 3, 'BRUSH', 'Brush')",
	"UPDATE order_items SET quantity = 2 WHERE id = 8",
	"CREATE TABLE files (id INT, name TEXT)",
	"CREATE TABLE form_fields (id INT, name TEXT, label TEXT, type TEXT, wysiwyg INT, sort_order INT)",
	"CREATE TABLE form_data (id INT, form_field_id INT, order_item_id INT, quantity_number INT, name TEXT, data TEXT, type TEXT, file_id INT)",
	"INSERT INTO form_fields VALUES (1, 'name', 'Name:', 'text box', 0, 1)",
	"INSERT INTO form_data VALUES (1, 1, 7, 1, 'name', 'Ann', 'standard', 0), (2, 1, 8, 1, 'name', 'Ben', 'standard', 0), (3, 1, 8, 2, 'name', 'Cleo', 'standard', 0),
		(4, 1, 9, 1, 'name', '" . str_repeat('x', 200) . "', 'standard', 0), (5, 1, 10, 1, 'name', 'Dan', 'standard', 0)",
	"INSERT INTO order_return_items VALUES (1, 1, 2, 1), (2, 1, 3, 2), (3, 2, 6, 1)",
) as $sql) {
	apart_db::$con->exec($sql);
}

$out = array('withdrawal' => pg_withdrawal_line_names(array(1, 2, 3, 4, 5, 6)));
$out['typed'] = pg_withdrawal_line_names(array(4, 7, 8, 10, 11), true);
$out['long'] = mb_strlen(pg_withdrawal_line_names(array(9), true)[9], 'UTF-8');
apart_db::$typed = 0;
$out['not_asked'] = pg_withdrawal_line_names(array(7));
pg_withdrawal_line_names(array(1, 3, 10, 11), true);
$out['typed_reads'] = apart_db::$typed;
apart_db::$reads = 0;
$items = pg_return_items_of(array(1, 2));
$out['reads'] = apart_db::$reads;
$out['mail'] = array_column(pg_return_mail_lines($items[1]), 'name');
$out['mail_other'] = array_column(pg_return_mail_lines($items[2]), 'name');

echo '@@RESULT@@' . json_encode($out);
