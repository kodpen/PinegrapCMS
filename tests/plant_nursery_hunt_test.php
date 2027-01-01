<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a nursery whose customers order in January what is lifted in
 * April: goods in stock that wait beside a pre-order for the same address,
 * and the return invoices an order shows of an invoice it shares.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');

// 30 maples for April and 50 yews in stock for one address, ordered in
// January: the yews wait as long as the maples, and no other address's do.
function test_plant_nursery_goods_beside_a_pre_order_wait_with_it()
{
	$now = mktime(12, 0, 0, 4, 20, 2027);
	$units = function ($order_date, array $lines) use ($now) {
		foreach ($lines as $i => $line) {
			$lines[$i] = $line + array('id' => $i + 1, 'quantity' => 50, 'shipped_quantity' => 0);
		}

		return array_map(function ($line) {
			return array($line['to_send'], $line['known']);
		}, array_values(pg_units_to_send(array('type' => 'online', 'order_date' => $order_date), $lines, $now, 90)));
	};
	$january = mktime(12, 0, 0, 1, 5, 2027);
	$maples = array('ship_to_id' => 7, 'quantity' => 30, 'preorder_date' => '2027-04-10');

	pg_assert_same(array(array(30, true), array(50, true)), $units($january, array($maples, array('ship_to_id' => 7))), 'the yews of the same address');
	pg_assert_same(array(array(30, true), array(0, false)), $units($january, array($maples, array('ship_to_id' => 8))), 'not those of another one');
	pg_assert_same(array(array(30, true), array(0, false)), $units($january, array(array('ship_to_id' => 0) + $maples, array('ship_to_id' => 0))), 'lines on no address are not beside each other');
	pg_assert_same(array(array(0, false), array(0, false)), $units($january, array(array('preorder_date' => '2027-01-10') + $maples, array('ship_to_id' => 7))), 'the pre-order came out long ago');
	pg_assert_same(array(array(30, true), array(50, true)), $units($january, array(array('preorder_date' => '2027-01-10', 'moved' => 1) + $maples, array('ship_to_id' => 7))), 'it was put off since');
	pg_assert_same(array(array(0, false), array(0, false)), $units(mktime(12, 0, 0, 1, 5, 2026), array($maples, array('ship_to_id' => 7))), 'more than a year ago');
	pg_assert_same(array(array(0, true), array(50, true)), $units($january, array(array('shipped_quantity' => 30, 'show_shipped_quantity' => 1) + $maples, array('ship_to_id' => 7))), 'the maples left alone: the yews are still to send');
}

// The goods that come in and the units a shelf count holds are read by SQL,
// over the same lines.
function test_plant_nursery_goods_beside_a_pre_order_are_read()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$now = mktime(12, 0, 0, 4, 20, 2027);
	$january = mktime(12, 0, 0, 1, 5, 2027);
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

	foreach (array(
		'CREATE TABLE orders (id INT, order_date INT)',
		'CREATE TABLE order_items (id INT, order_id INT, ship_to_id INT, product_id INT, preorder_date TEXT)',
		'CREATE TABLE order_item_components (order_item_id INT, product_id INT)',
		'CREATE TABLE products (id INT, preorder_date TEXT)',
		'CREATE TABLE ship_tos (id INT, arrival_date TEXT)',
		"INSERT INTO products VALUES (1, '2027-04-10'), (2, NULL), (3, '2027-01-10')",
		'INSERT INTO orders VALUES (1, ' . $january . '), (2, ' . $january . '), (3, ' . mktime(12, 0, 0, 1, 5, 2026) . ')',
		// Order 1: maples and yews for address 7, yews for 8, a service.
		"INSERT INTO order_items VALUES (1, 1, 7, 1, '2027-04-10'), (2, 1, 7, 2, NULL), (3, 1, 8, 2, NULL), (4, 1, 0, 2, NULL)",
		// Order 2: sold for January and put off to April since; order 3 is too old.
		"INSERT INTO order_items VALUES (5, 2, 9, 1, '2027-01-10'), (6, 2, 9, 2, NULL), (7, 3, 10, 1, '2027-04-10'), (8, 3, 10, 2, NULL)",
	) as $statement) {
		$db->exec($statement);
	}

	$lines = function ($ready) use ($db, $now) {
		return array_map('intval', $db->query('SELECT oi.id FROM orders o JOIN order_items oi ON oi.order_id = o.id WHERE '
			. pg_preorder_line_recent_sql(90, $now, 'o', 'oi', $ready, true) . ' ORDER BY oi.id')->fetchAll(PDO::FETCH_COLUMN));
	};

	pg_assert_same(array(1, 2, 5, 6), $lines(true), 'the pre-orders and what waits beside them');
	pg_assert_same(array(), $lines(false), 'before the upgrade the order date alone');
}

// An invoice two orders share: a return of the other order's plants is no
// paper of this one, and one that gives back lines of both names its part.
function test_plant_nursery_an_order_lists_its_own_return_invoices()
{
	if (!extension_loaded('pdo_sqlite')) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$found = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, order_id INTEGER, parent_invoice_id INTEGER, doc_type, full_number, issue_date, currency, grand_total INTEGER, status)");
$pdo->exec("CREATE TABLE erp_invoice_items (id INTEGER PRIMARY KEY, invoice_id INTEGER, order_id INTEGER, line_total INTEGER, discount_amount INTEGER, tax_total INTEGER, withholding_amount INTEGER)");
$pdo->exec("INSERT INTO erp_invoices VALUES (5, 0, 0, 'invoice', 'A-5', '2027-04-01', 'EUR', 9000, 'issued'), (7, 0, 5, 'return', 'R-1', '2027-04-03', 'EUR', 1090, 'issued'),
	(8, 0, 5, 'return', 'R-2', '2027-04-04', 'EUR', 545, 'issued'), (9, 0, 5, 'return', 'R-3', '2027-04-05', 'EUR', 3270, 'issued'), (10, 0, 5, 'return', 'R-4', '2027-04-06', 'EUR', 109, 'cancelled')");
$pdo->exec("INSERT INTO erp_invoice_items VALUES (1, 5, 101, 6000, 0, 540, 0), (2, 5, 102, 2257, 0, 203, 0), (3, 7, 101, 1000, 0, 90, 0), (4, 8, 102, 500, 0, 45, 0),
	(5, 9, 101, 2000, 0, 180, 0), (6, 9, 102, 1000, 0, 90, 0), (7, 10, 101, 100, 0, 9, 0)");
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function erp_invoice_shares_order($invoice, $order_id) { return ((int) $invoice['order_id'] === 0) && in_array((int) $order_id, array(101, 102), true); }
function erp_invoice_line_payable_sql($line) { return "$line.line_total - $line.discount_amount + $line.tax_total - $line.withholding_amount"; }
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'][0], $text['string']) : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_NOQUOTES); }
function prepare_form_data_for_output($day, $type) { return $day; }
function erp_money_out_currency($amount, $code) { return $code . ' ' . $amount; }
function erp_invoice_status_label($status) { return $status; }
function pg_pill($text, $theme) { return '[' . $text . ']'; }
require PG_FUNCTIONS_DIR . '/includes/erp/order_flow_returns.php';
$invoice = array('id' => 5, 'order_id' => 0, 'status' => 'issued');
$read = function ($order_id) use ($invoice) {
	return array_map(function ($row) { return array($row['full_number'], (int) ($row['own'] ?? -1)); }, erp_order_flow_returns($invoice, $order_id));
};
print json_encode(array($read(101), $read(102), $read(0), erp_order_flow_returns_rows(erp_order_flow_returns($invoice, 101))));
PHP
	);

	pg_assert_same(array(array('R-1', 1090), array('R-3', 2180), array('R-4', 109)), $found[0], 'the first order, a cancelled one of its own among them');
	pg_assert_same(array(array('R-2', 545), array('R-3', 1090)), $found[1], 'the second');
	pg_assert_same(4, count($found[2]), 'an invoice read for itself: all of them');
	pg_assert_contains("EUR 3270 · this order's part EUR 2180", $found[3], 'its part of a return of both');
	pg_assert_contains('2027-04-03 · EUR 1090</div>', $found[3], 'nothing more on one that is its own');
}
