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
}

function db_items($sql)
{
	apart_db::$reads++;

	return apart_db::$con->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function pg_schema_has($table, $column = '') { return ($table === 'order_items') && ($column === 'product_title'); }
// A translation is looked up by the whole name.
function pg_tr_data_text($text) { return array('Wall paint' => 'Duvar boyası')[$text] ?? $text; }
function pg_product_store_name($title, $name) { return ($title !== '') ? $title : (string) $name; }
function pg_return_pieces_ready() { return false; }
function pg_return_pieces_list($pieces) { return array(); }

require_once(__DIR__ . '/sqlite.php');
require_once(__DIR__ . '/function_text.php');

pg_test_functions_define(array(
	'includes/fn/withdrawal_receipt.php' => array('pg_withdrawal_line_names', 'pg_withdrawal_line_name'),
	'includes/fn/returns.php' => array('pg_return_items_of', 'pg_return_mail_lines'),
));

apart_db::$con = pg_test_sqlite();

foreach (array(
	"CREATE TABLE products (id INT, name TEXT, short_description TEXT)",
	"CREATE TABLE order_items (id INT, order_id INT, product_id INT, product_name TEXT, product_title TEXT)",
	"CREATE TABLE order_return_items (id INT, return_id INT, order_item_id INT, quantity INT)",
	// The large tin's product is gone since; the line kept its name and code.
	"INSERT INTO products VALUES (1, 'PAINT-1', 'Wall paint'), (3, 'BRUSH', 'Brush'), (4, 'DAY', 'Workshop')",
	"INSERT INTO order_items VALUES (1, 5, 1, 'PAINT-1', ''), (2, 5, 2, 'PAINT-10', 'Wall paint'), (3, 5, 3, 'BRUSH', 'Brush'), (4, 5, 4, 'DAY', 'Workshop'), (5, 5, 4, 'DAY', 'Workshop'), (6, 6, 1, 'PAINT-1', 'Wall paint')",
	"INSERT INTO order_return_items VALUES (1, 1, 2, 1), (2, 1, 3, 2), (3, 2, 6, 1)",
) as $sql) {
	apart_db::$con->exec($sql);
}

$out = array('withdrawal' => pg_withdrawal_line_names(array(1, 2, 3, 4, 5, 6)));
apart_db::$reads = 0;
$items = pg_return_items_of(array(1, 2));
$out['reads'] = apart_db::$reads;
$out['mail'] = array_column(pg_return_mail_lines($items[1]), 'name');
$out['mail_other'] = array_column(pg_return_mail_lines($items[2]), 'name');

echo '@@RESULT@@' . json_encode($out);
