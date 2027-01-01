<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Orders without an Invoice (includes/fn/erp_order_invoice_list.php)
 * as somebody with the ERP right alone reads it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/list_view_export_rows.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// View Order asks for the store right: without it the number is text, not a
// link that ends in "Access denied".
function test_erp_order_invoice_list_links_the_order_only_for_who_may_open_it()
{
	$order = array(
		'id' => '12', 'order_number' => '1042', 'order_date' => '1795000000', 'total' => '125050', 'status' => 'complete',
		'payment_method' => 'Credit/Debit Card', 'transaction_id' => '', 'paid_at' => '1795000000', 'gift_card_short' => '0', 'billing_company' => 'Acme',
	);
	$cell = function ($opens) use ($order) {
		return pg_erp_order_invoice_list_rows(array($order), '/erp_orders_to_invoice.php', $opens)[0]['cells']['order']['html'];
	};

	pg_assert_contains('href="view_order.php?id=12&amp;send_to=', $cell(true));
	pg_assert_same('#1042', $cell(false));

	$source = pg_test_function_source('pg_erp_order_invoice_list_source');
	pg_assert_contains("\$opens = ((int) \$user['role'] < 3) || !empty(\$user['manage_ecommerce'])", $source, 'the gate of View Order');
}

function test_erp_order_invoice_list_says_who_sets_the_day_the_books_start()
{
	pg_assert_contains('Site Settings', pg_erp_order_invoice_list_no_start_line(array('role' => 2)));

	$line = pg_erp_order_invoice_list_no_start_line(array('role' => 3));
	pg_assert_contains('a manager can set the day the books start', $line);
	pg_assert_false(strpos($line, 'Site Settings'), 'no way to a screen that is closed to the reader');
	pg_assert_contains('pg_erp_order_invoice_list_no_start_line($user)', pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_orders_to_invoice.php'));
}
