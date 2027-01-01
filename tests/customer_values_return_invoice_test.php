<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for goods given back on an order nobody has paid yet (on account,
 * cash on delivery): only the return invoice says so, and what the customer
 * is worth falls by it (includes/fn/customer_values.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_values.php');
require_once(__DIR__ . '/helpers/php_run.php');

// Order => what the three readers say: the walk's row (null when the order
// does not count) and the sum in SQL. $erp: the site has return invoices.
function customer_values_return_invoice_run($erp)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run('$erp = ' . ($erp ? 'true' : 'false') . ';' . <<<'PHP'

define('PG_FUNCTIONS_DIR', $pg_dir);
define('BASE_CURRENCY_CODE', 'USD');
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE orders (id INTEGER, order_date INTEGER, order_number INTEGER, billing_email_address TEXT, contact_id INTEGER, total INTEGER, currency_code TEXT DEFAULT 'USD', status TEXT DEFAULT 'complete', refunded_amount INTEGER DEFAULT 0, erp_invoice_id INTEGER DEFAULT 0, gift_card_short INTEGER DEFAULT 0, return_paid INTEGER DEFAULT 0, follows_order_id INTEGER DEFAULT 0, follows_kind TEXT DEFAULT '')");
$pdo->exec("INSERT INTO orders (id, order_date, order_number, billing_email_address, contact_id, total, refunded_amount, erp_invoice_id) VALUES
	(1, 100, 1001, 'a@x.test', 1, 17294, 0, 11),
	(2, 200, 1002, 'b@x.test', 2, 17294, 5000, 12),
	(3, 300, 1003, 'c@x.test', 3, 17294, 7000, 13),
	(4, 400, 1004, 'd@x.test', 4, 17294, 0, 14),
	(5, 500, 1005, 'e@x.test', 5, 17294, 2000, 0),
	(6, 600, 1006, 'f@x.test', 6, 17294, 0, 16)");
// Goods of order 6 worth 60.00 went back: 45.00 paid the exchange order 7.
$pdo->exec("INSERT INTO orders (id, order_date, order_number, billing_email_address, contact_id, total, return_paid, follows_order_id, follows_kind) VALUES (7, 700, 1007, 'f@x.test', 6, 5000, 4500, 6, 'exchange')");
if ($erp) {
	$pdo->exec("CREATE TABLE erp_invoice_items (invoice_id INTEGER, order_id INTEGER DEFAULT 0, line_no INTEGER DEFAULT 1, line_total INTEGER, discount_amount INTEGER, tax_total INTEGER, withholding_amount INTEGER)");
	$pdo->exec("CREATE TABLE erp_invoices (id INTEGER, order_id INTEGER DEFAULT 0, parent_invoice_id INTEGER, doc_type TEXT, status TEXT, grand_total INTEGER)");
	// Two returns of an unpaid order and a cancelled one; the return of a
	// refunded one; a refund above its return; a whole order; and a return
	// of an invoice of no order.
	$pdo->exec("INSERT INTO erp_invoices (id, parent_invoice_id, doc_type, status, grand_total) VALUES (20, 11, 'return', 'issued', 3000), (21, 11, 'return', 'issued', 2000), (22, 11, 'return', 'cancelled', 900),
		(23, 12, 'return', 'issued', 5000), (24, 13, 'return', 'issued', 5000), (25, 14, 'return', 'issued', 17294), (26, 0, 'return', 'issued', 700),
		(27, 16, 'return', 'issued', 6000)");
}
function sqlite_rows($sql, $params) { $q = $GLOBALS['pdo']->prepare(str_replace(array('GREATEST(', 'LEAST(', ' AS SIGNED)'), array('MAX(', 'MIN(', ' AS INTEGER)'), $sql)); $q->execute($params); return $q->fetchAll(PDO::FETCH_ASSOC); }
function pg_schema_has($table, $column = '') { return $GLOBALS['erp'] ? !in_array($column, array('charged_currency', 'cancelled_at'), true) : !in_array($column, array('charged_currency', 'cancelled_at', 'erp_invoice_id'), true); }
require $pg_dir . '/includes/fn/order_currency.php';
function pg_order_line_given_back_sql($line) { return ''; }
function db_value($sql) { $rows = sqlite_rows($sql, array()); return $rows ? reset($rows[0]) : ''; }
function db_item($sql) { $rows = sqlite_rows($sql, array()); return $rows ? $rows[0] : null; }
require $pg_dir . '/includes/fn/order_return_paid.php';
require $pg_dir . '/includes/fn/customer_values.php';
require $pg_dir . '/includes/fn/lead_touch.php';
$walk = array();
list($sql, $params) = pg_customer_value_page_query(1000, 0, 0, 50, array('refunded_amount', 'follows_kind', 'return_paid'));
foreach (sqlite_rows($sql, $params) as $row) {
	$walk[] = pg_customer_value_order_counts($row) ? pg_customer_value_order_amount($row) : null;
}
$spent = array();
foreach (sqlite_rows('SELECT ' . pg_customer_value_order_amount_sql('o', true) . ' AS spent FROM orders AS o ORDER BY o.id', array()) as $row) {
	$spent[] = (int) $row['spent'];
}
$counts = array();
foreach (sqlite_rows("SELECT id FROM orders WHERE " . pg_lead_order_counts_sql() . ' ORDER BY id', array()) as $row) {
	$counts[] = (int) $row['id'];
}
echo json_encode(array($walk, $spent, $counts));
PHP
	);
}

function test_customer_values_return_invoice_of_an_unpaid_order_comes_off()
{
	$read = customer_values_return_invoice_run(true);

	if ($read === null) {
		return;
	}

	pg_assert_same("", (string) ($read["error"] ?? ""));
	pg_assert_same(array(12294, 12294, 10294, null, 15294, 15794, 500), $read[0], 'the Customers Report: goods credited, refunded and credited, refunded above, all credited, refunded only, part of a return in an exchange, the exchange');
	pg_assert_same(array(12294, 12294, 10294, 0, 15294, 15794, 500), $read[1], 'Total spent');
	pg_assert_same(array(1, 2, 3, 5, 6, 7), $read[2], 'the first order all credited gives the customer to the next one in Lead sources too');
}

function test_customer_values_without_the_erp_is_less_the_refunds_alone()
{
	$read = customer_values_return_invoice_run(false);

	if ($read === null) {
		return;
	}

	$read = is_array($read) ? $read : json_decode((string) $read, true);
	pg_assert_same(array(array(17294, 12294, 10294, 17294, 15294, 17294, 500), array(17294, 12294, 10294, 17294, 15294, 17294, 500), array(1, 2, 3, 4, 5, 6, 7)), $read);
}

// Every reader of the customer's figures takes the same amount off.
function test_customer_values_return_invoice_is_read_by_every_reader()
{
	foreach (array('customer_rhythm_report.php', 'lead_touch.php', 'cart_recovery_figures.php') as $file) {
		pg_assert_contains('pg_customer_value_order_back_sql(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file), $file);
	}
}
