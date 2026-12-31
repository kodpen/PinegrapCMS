<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which product code may read the order on an invoice's header
 * (erp_invoices.order_id). On an invoice of several orders it is 0, so code
 * that asks it alone shows, pays or returns none of them. The readers that
 * know both kinds are in includes/erp/invoice_orders.php; the list below
 * holds the functions that read the header beside them, each with why it may.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/invoice_order_scan.php');

// 'file function' => why the header's order is enough there.
function invoice_order_readers_test_allowed()
{
	$own = 'answers an invoice of several orders apart, by its lines';
	$counter = 'asks for a counter sale, which never shares an invoice';

	return array(
		'add_erp_return.php top level' => 'hands it to erp_return_unsent_html() beside the orders of the lines',
		'includes/erp/auto_receipt_writer.php erp_auto_receipt_freed_note' => 'looks for the 0 itself, of the invoices the lines name',
		'includes/erp/cash.php erp_receipt_money_invoice' => 'puts the order\'s own invoice before the shared one, both found by erp_invoice_of_orders_sql()',
		'includes/erp/edoc/order_facts.php erp_edoc_order_rows' => $own,
		'includes/erp/edoc/order_facts.php erp_edoc_with_orders' => $own,
		'includes/erp/edoc/service.php erp_edoc_invoice_document_missing' => $own,
		'includes/erp/events.php erp_event_invoice' => 'reports the column as it is, with order_ids beside it',
		'includes/erp/events.php erp_event_waybill' => 'the order of a waybill',
		'includes/erp/held_money.php erp_held_money_paid_credits' => $own,
		'includes/erp/mail.php erp_mail_invoice' => $own,
		'includes/erp/mail.php erp_mail_invoice_lang' => $own,
		'includes/erp/profit_goods_lost.php erp_profit_goods_lost_sales' => $own,
		'includes/erp/refund_cover.php erp_order_returned_own' => $own,
		'includes/erp/refund_elsewhere.php erp_refund_elsewhere_notes' => $own,
		'includes/erp/returns.php erp_invoice_cancel' => $own,
		'includes/erp/returns.php erp_invoice_return' => 'copies it to the return; the lines carry their own orders',
		'includes/erp/returns.php erp_return_build' => $own,
		'includes/erp/settlement.php erp_txn_exchanges_to_wait' => 'the id of the order itself, joined by erp_invoice_one_order_sql()',
		'includes/erp/storefront.php erp_storefront_documents' => 'the difference of an exchange: its return paid a part, so it never shares an invoice',
		'includes/fn/order_part_payment.php pg_order_cancel_nothing_left_sql' => $counter,
		'includes/fn/order_refund_attempts.php pg_refund_attempt_return_invoice' => $own,
		'includes/fn/order_search.php pg_order_search_papers_sql' => $own,
		'includes/fn/order_view.php pg_order_view_counter_tied_sql' => $counter,
		'includes/fn/returns.php pg_return_counter_invoice_cancelled_sql' => $counter,
	);
}

function test_invoice_order_readers_ask_the_shared_ones()
{
	$new = array();

	foreach (array_diff_key(pg_test_invoice_order_readers(PG_FUNCTIONS_DIR), invoice_order_readers_test_allowed()) as $place => $lines) {
		if (strpos($place, 'includes/erp/invoice_orders.php ') !== 0) {
			$new[] = $place . ' (line ' . implode(', ', array_unique($lines)) . ')';
		}
	}

	pg_assert_same(array(), $new, 'reads erp_invoices.order_id: ask includes/erp/invoice_orders.php, the header holds 0 for an invoice of several orders');
}

// The scan itself: what it takes for a read of the header, and what not.
function test_invoice_order_scan_finds_a_read()
{
	$reads = function ($code) {
		return array_column(pg_test_invoice_order_reads("<?php\nfunction asked(\$id)\n{\n" . $code . "\n}\n"), 'function');
	};

	foreach (array(
		'the bare column' => 'return db_value("SELECT id FROM erp_invoices WHERE order_id = \'" . $id . "\'");',
		'a list' => 'return db_items("SELECT id FROM erp_invoices WHERE status = \'issued\' AND order_id IN (" . $id . ")");',
		'an alias' => 'return db_items("SELECT o.id FROM orders o INNER JOIN erp_invoices bill ON bill.order_id = o.id");',
		'the other way round' => 'return db_items("SELECT o.id FROM orders o INNER JOIN erp_invoices i ON o.id = i.order_id");',
		'a union' => 'return "SELECT erp_invoices.order_id FROM erp_invoices";',
		'a row' => '$row = db_item("SELECT * FROM erp_invoices WHERE id = 1"); return (int) $row[\'order_id\'];',
		'a row of a list' => '$rows = db_items("SELECT * FROM erp_invoices"); foreach ($rows as $key => $one) { $all[] = $one[\'order_id\']; }',
		'a row by its name' => 'return (int) ($invoice[\'order_id\'] ?? 0);',
	) as $what => $code) {
		pg_assert_same(array('asked'), $reads($code), $what);
	}

	foreach (array(
		'another table' => 'return db_value("SELECT id FROM erp_waybills WHERE order_id = 1");',
		'the shared condition' => 'return db_value("SELECT id FROM erp_invoices i WHERE " . erp_invoice_of_orders_sql($id));',
		'the column handed to a reader' => '$row = db_item("SELECT i.id, i.order_id FROM erp_invoices i WHERE i.id = 1"); return erp_invoice_orders($row);',
		'a line' => 'return db_items("SELECT l.id FROM erp_invoice_items l WHERE l.order_id = 1");',
		'a value put in' => '$invoice[\'order_id\'] = 5;',
		'a name used again for another table' => '$row = db_item("SELECT * FROM erp_invoices"); $row = db_item("SELECT * FROM orders"); return $row[\'order_id\'];',
		'a comment' => '// SELECT id FROM erp_invoices WHERE order_id = 1' . "\n" . 'return 1;',
	) as $what => $code) {
		pg_assert_same(array(), $reads($code), $what);
	}
}
