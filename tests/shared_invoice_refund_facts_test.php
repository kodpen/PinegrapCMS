<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a refund asks of an order that stands on an invoice with others:
 * whether goods of it went back (pg_order_has_return()), and which invoice's
 * currency and rate its money takes while foreign currencies are off
 * (erp_receipt_money_invoice()). Both run against an SQLite database in a PHP
 * process of their own. The orders are invented.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Runs $script over the invoices and lines given; null without SQLite.
// $missing: the columns, as 'table.column', the site does not have.
function shared_invoice_refund_facts_test_run(array $invoices, array $lines, $script, array $missing = array())
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
$db = new PDO("sqlite::memory:"); $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE order_refunds (order_id INTEGER, refund_type TEXT)");
$db->exec("CREATE TABLE erp_invoices (id INTEGER, order_id INTEGER, account_id INTEGER, direction TEXT, doc_type TEXT, status TEXT, currency TEXT, grand_total INTEGER DEFAULT 100, parent_invoice_id INTEGER DEFAULT 0)");
$db->exec("CREATE TABLE orders (id INTEGER, erp_invoice_id INTEGER)");
$db->exec("CREATE TABLE erp_invoice_items (invoice_id INTEGER, order_id INTEGER)");
foreach (' . var_export($invoices, true) . ' as $row) { $db->prepare("INSERT INTO erp_invoices (id, order_id, account_id, direction, doc_type, status, currency) VALUES (?, ?, 7, \'sales\', ?, ?, \'EUR\')")->execute($row); }
foreach (' . var_export($lines, true) . ' as $row) { $db->prepare("INSERT INTO erp_invoice_items VALUES (?, ?)")->execute($row); }
function db_values($sql) { return $GLOBALS["db"]->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $row = db_values($sql); return $row ? (string) $row[0] : ""; }
function pg_schema_has($table, $column) { return !in_array($table . "." . $column, ' . var_export($missing, true) . ', true); }
function escape($text) { return $text; }
function erp_base_currency() { return "TRY"; }
function erp_receipt_invoice_row($id) { return $id ? (int) $id : null; }
require_once $pg_dir . "/includes/erp/invoice_orders.php";
' . pg_test_function_source('pg_order_has_return') . pg_test_function_source('erp_receipt_money_invoice') . $script);
}

// An invoice of four orders (header 0) with one line of order 4 returned:
// that order had goods back, the other three did not.
function test_shared_invoice_return_counts_for_the_order_whose_line_went_back()
{
	$asked = 'echo json_encode(array_map("pg_order_has_return", array(1, 2, 3, 4, 9)));';
	$lines = array(array(1, 1), array(1, 2), array(1, 3), array(1, 4), array(2, 4), array(3, 9), array(4, 9));
	$invoices = function ($status) {
		return array(array(1, 0, 'invoice', 'issued'), array(2, 0, 'return', $status), array(3, 9, 'invoice', 'issued'), array(4, 9, 'return', 'issued'));
	};
	$seen = shared_invoice_refund_facts_test_run($invoices('issued'), $lines, $asked);

	if ($seen === null) {
		return;
	}

	pg_assert_same(array(false, false, false, true, true), $seen);
	pg_assert_same(array(false, false, false, false, true), shared_invoice_refund_facts_test_run($invoices('cancelled'), $lines, $asked), 'a cancelled return');
	pg_assert_same(array(false, false, false, false, true), shared_invoice_refund_facts_test_run($invoices('issued'), $lines, $asked, array('erp_invoice_items.order_id')), 'lines without orders: by the header');
	pg_assert_same(array(false, false, false, false, false), shared_invoice_refund_facts_test_run($invoices('issued'), $lines, $asked, array('erp_invoices.doc_type')), 'a site without the ERP tables');
}

// With foreign currencies off, a refund takes the currency and rate of the
// invoice the order stands on.
function test_shared_invoice_refund_takes_its_currency_and_rate()
{
	$asked = '$of = function ($order_id, $more = array()) { return erp_receipt_money_invoice($more + array("direction" => "payment", "order_id" => $order_id, "account_id" => 7, "currency" => "EUR"), null, false); };
echo json_encode(array($of(1), $of(2), $of(3), $of(4), $of(1, array("currency" => "USD")), $of(1, array("account_id" => 8))));';
	$seen = shared_invoice_refund_facts_test_run(
		array(array(5, 2, 'invoice', 'cancelled'), array(6, 0, 'invoice', 'issued'), array(7, 3, 'invoice', 'issued'), array(8, 0, 'return', 'issued')),
		array(array(5, 2), array(6, 1), array(6, 2), array(7, 3), array(8, 1)),
		$asked
	);

	if ($seen !== null) {
		pg_assert_same(array(6, 6, 7, null, null, null), $seen, 'the shared one, the shared one after its own cancelled one, its own, none, another currency, another account');
	}
}

// The tax number, and the number of an event's tickets, are closed while an
// invoice of the order stands, whether it is the order's own or a shared one.
function test_shared_invoice_closes_the_figures_of_each_of_its_orders()
{
	$asked = '$db->exec("CREATE TABLE erp_waybills (id INTEGER, order_id INTEGER, status TEXT)");
$db->exec("INSERT INTO erp_waybills VALUES (1, 5, \'issued\'), (2, 6, \'cancelled\')");
' . pg_test_function_source('pg_order_tax_edit_document') . '
echo json_encode(array_map(function ($id) { return pg_order_tax_edit_document(array("id" => $id, "parasut_invoice_id" => "", "parasut_shipment_id" => "")); }, array(1, 2, 3, 5, 6, 7)));';
	$lines = array(array(1, 1), array(1, 2), array(2, 3), array(3, 7));
	$invoices = array(array(1, 0, 'invoice', 'issued'), array(2, 3, 'invoice', 'paid'), array(3, 0, 'invoice', 'cancelled'));
	$seen = shared_invoice_refund_facts_test_run($invoices, $lines, $asked);

	if ($seen === null) {
		return;
	}

	pg_assert_same(array(true, true, true, true, false, false), $seen, 'two orders of one invoice, an invoice of its own, a delivery note; not a cancelled note or invoice');
}
