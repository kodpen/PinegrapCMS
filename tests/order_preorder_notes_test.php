<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The day a pre-order ships from, told to staff on View Order and on the
 * printed order (pg_order_view_preorders()): the lines still waiting, with
 * the product's own day, those of a counter sale included and those given back
 * left out, on an SQLite shop in a process of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

function order_preorder_notes_run()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	return pg_test_php_run('$helpers = ' . var_export(__DIR__ . '/helpers', true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_TEST_RUNNER', true);
require $helpers . '/sqlite.php';
$pdo = pg_test_sqlite();
$pdo->exec('CREATE TABLE products (id INT, inventory INT, inventory_quantity INT, preorder INT, preorder_date TEXT, shippable INT DEFAULT 1, grant_private_access INT DEFAULT 0, private_folder INT DEFAULT 0, send_to_page INT DEFAULT 0, gift_card INT DEFAULT 0)');
$pdo->exec('CREATE TABLE orders (id INT, status TEXT, type TEXT)');
$pdo->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, product_id INT, quantity INT, shipped_quantity INT DEFAULT 0, stock_taken INT DEFAULT 0, stock_returned INT, saved_for_later INT DEFAULT 0, preorder_date TEXT, access_from TEXT, show_shipped_quantity INT DEFAULT 0)');
$pdo->exec('CREATE TABLE forms (id INT, made_by_order_item_id INT)');
$day = date('Y-m-d', time() + 86400 * 100);
$moved = date('Y-m-d', time() + 86400 * 130);
// The harvest (1), its day moved since; bottles (2); a vintage that came early (3).
$pdo->exec("INSERT INTO products (id, inventory, inventory_quantity, preorder, preorder_date) VALUES (1, 1, 0, 1, '$moved'), (2, 1, 9, 0, NULL), (3, 1, 5, 1, '$moved')");
// The e-book of it, not shipped.
$pdo->exec("INSERT INTO products VALUES (4, 0, 0, 1, '$moved', 0, 1, 7, 0, 0)");
$pdo->exec("INSERT INTO orders (id, status) VALUES (7, 'complete'), (6, 'complete'), (5, 'complete'), (1, 'complete'), (2, 'complete'), (3, 'cancelled'), (4, 'complete')");
$pdo->exec("INSERT INTO order_items (id, order_id, ship_to_id, product_id, quantity, shipped_quantity, preorder_date) VALUES
	(1, 1, 0, 1, 4, 0, '$day'), (2, 1, 0, 2, 2, 0, NULL), (3, 1, 0, 3, 1, 0, '$day'),
	(4, 2, 8, 1, 6, 0, '$day'), (5, 2, 9, 1, 6, 6, '$day'), (6, 3, 0, 1, 1, 0, '$day'),
	(7, 4, 0, 1, 2, 0, '$day'), (8, 4, 0, 1, 3, 0, '$day'), (9, 4, 0, 1, 1, 0, '$day'), (10, 4, 0, 1, 4, 1, '$day'), (11, 4, 0, 1, 4, 1, '$day'),
	(12, 5, 0, 1, 1, 0, '$day'), (13, 5, 0, 4, 1, 0, '$day'),
	(14, 6, 10, 1, 1, 0, '$day'), (15, 6, 0, 4, 1, 0, '$day')");
// Two e-books of an earlier run, one opened on its day and one whose payment is still waited for.
$pdo->exec("INSERT INTO order_items (id, order_id, ship_to_id, product_id, quantity, preorder_date, access_from) VALUES (16, 7, 0, 4, 1, '$day', '$day'), (17, 7, 0, 4, 1, '$day', '9999-12-31')");

function e($value) { return str_replace("'", "''", (string) $value); }
function db_items($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function pg_schema_has($table, $column = null) { return !in_array($table, array('order_item_components', 'product_bundle_items', 'event_tickets', 'order_return_items'), true); }
function pg_bundles_ready() { return false; }
// No line here had a unit refunded before it came (tests/preorder_address_left_test.php).
function pg_order_line_has_rest_sql() { return ''; }
function pg_stock_web_sql($table) { return $table . '.inventory_quantity'; }
function pg_order_item_active_sql() { return ' AND (order_items.saved_for_later = 0)'; }
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'][0], $text['string']) : $text; }
// Of order 4 the first line went back whole, of the second one unit did. Of
// the last two one unit was handed over and three and two were refunded.
function pg_credit_points_orders_counted($order_ids) { return array_intersect_key(array(4 => array(7 => array('paid' => 2), 8 => array('screen' => 1), 10 => array('screen' => 3), 11 => array('screen' => 2))), array_flip($order_ids)); }
function pg_credit_points_units_taken($quantity, $counts) { return array_sum($counts); }
function pg_returns_ready() { return false; }
require PG_FUNCTIONS_DIR . '/includes/fn/preorder.php';
require PG_FUNCTIONS_DIR . '/includes/fn/order_view.php';
require PG_FUNCTIONS_DIR . '/includes/fn/order_made_state.php';

$read = function ($order_id, $counter) use ($moved) {
	return array_map(function ($note) use ($moved) { return str_replace($moved, 'MOVED', $note); }, pg_order_view_preorders($order_id, $counter));
};
echo json_encode(array('opened before' => $read(7, true), 'counter' => $read(1, true), 'counter print' => $read(1, false), 'sent' => $read(2, true), 'sent print' => $read(2, false), 'cancelled' => $read(3, false), 'given back' => $read(4, true), 'with its e-book' => $read(5, true), 'sent with its e-book' => $read(6, true), 'sent with its e-book print' => $read(6, false), 'not coming' => array(array_keys(pg_order_lines_not_coming(1)), array_keys(pg_order_lines_not_coming(3)), array_keys(pg_order_lines_not_coming(4)))));
PHP
	);
}

function test_order_preorder_notes_of_the_lines_that_wait()
{
	$run = order_preorder_notes_run();

	if ($run === null) {
		pg_assert_true(true, 'SQLite or a second PHP is not available here');
		return;
	}

	$note = 'Pre-order, ships from MOVED';
	pg_assert_same(array(
		'opened before' => array('17' => 'Pre-order, available from MOVED'),
		'counter'       => array('1' => $note),
		'counter print' => array('1' => $note),
		'sent'          => array(),
		'sent print'    => array('4' => $note),
		'cancelled'     => array(),
		'given back'    => array('8' => $note, '9' => $note, '11' => $note),
		'with its e-book' => array('12' => $note, '13' => 'Pre-order, available from MOVED'),
		'sent with its e-book' => array('15' => 'Pre-order, available from MOVED'),
		'sent with its e-book print' => array('14' => $note, '15' => 'Pre-order, available from MOVED'),
		'not coming'    => array(array(), array(6), array(7)),
	), $run, 'the harvest, not the bottles, what came early, was sent, was given back whole or was cancelled');
}

function test_order_preorder_notes_places()
{
	$view = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');
	pg_assert_contains('pg_order_view_preorders($id, true)', $view, 'a line with no address says it too');
	pg_assert_contains("\$line_states[(int) \$order_item_id] ?? (\$no_address_notes[(int) \$order_item_id] ?? '')", $view, 'beside an address');
	pg_assert_contains("\$counter_waiting[(int) \$order_item_id]['pills'] ?? (\$no_address_notes[(int) \$order_item_id] ?? '')", $view, 'in an order with no address');

	$print = (string) file_get_contents(PG_FUNCTIONS_DIR . '/print_order.php');
	pg_assert_contains('pg_order_view_preorders($id)', $print);
	pg_assert_same(2, substr_count($print, "\$preorder_notes[(int) \$order_item_id] ?? ''"), 'the lines of an address and those without one');

	$order_page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_view_order_screen_content.php');
	pg_assert_contains("array_diff_key(\$preorder_labels, pg_order_lines_not_coming(\$row['id']))", $order_page, "the member's order page drops a line given back or cancelled");
	$widget = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains("isset(\$_ov_gone[(int) \$r['item_id']]) ? '' : pg_preorder_order_line_label(", $widget, 'and so does the order widget');
}
