<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what View Order's refund and cancel windows say of the order's
 * invoice to a person who may not issue one
 * (includes/fn/order_invoice_kept.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function _order_invoice_kept_load()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_invoice_kept.php');
}

function test_order_invoice_kept_who_issues_invoices()
{
	_order_invoice_kept_load();

	pg_assert_true(pg_order_invoice_writer(array('role' => 2)), 'a manager');
	pg_assert_true(pg_order_invoice_writer(array('role' => 3, 'manage_erp' => '1', 'manage_erp_readonly' => '0')), 'the ERP right');
	pg_assert_false(pg_order_invoice_writer(array('role' => 3, 'manage_erp' => '0')), 'the store right alone');
	pg_assert_false(pg_order_invoice_writer(array('role' => 3, 'manage_erp' => '1', 'manage_erp_readonly' => '1')), 'the accountant only reads');
	pg_assert_false(pg_order_invoice_writer(array()), 'nobody');
}

function test_order_invoice_kept_the_cancel_window_names_who_takes_it_back()
{
	_order_invoice_kept_load();

	$effects = pg_order_cancel_effects(array());
	pg_assert_same($effects, pg_order_invoice_kept_cancel_effects($effects, null), 'no invoice: nothing added');

	$told = pg_order_invoice_kept_cancel_effects($effects, array('number' => 'SAT<1>', 'shared' => false));
	pg_assert_same(count($effects) + 1, count($told));
	$line = $told[count($told) - 1];
	pg_assert_same('invoice', $line['key']);
	pg_assert_same(array('SAT&lt;1&gt;'), $line['text']['vars'], 'the values of a line are HTML');
	pg_assert_contains('someone who uses the ERP has to cancel the invoice or issue a return invoice', $line['text']['string']);

	$shared = pg_order_invoice_kept_cancel_effects($effects, array('number' => 'SAT1', 'shared' => true));
	$text = $shared[count($shared) - 1]['text']['string'];
	pg_assert_contains('which also stands for other orders', $text);
	pg_assert_false(strpos($text, 'has to cancel the invoice'), 'an invoice of several orders is only returned');
}

// The accountant's read-only card offers no step, so the line that promises
// one is replaced, not repeated.
function test_order_invoice_kept_takes_the_place_of_the_cards_promise()
{
	_order_invoice_kept_load();

	$told = pg_order_invoice_kept_cancel_effects(pg_order_cancel_effects(array('invoice' => 'SAT1')), array('number' => 'SAT1', 'shared' => false));
	$lines = array_values(array_filter($told, function ($effect) {
		return $effect['key'] === 'invoice';
	}));

	pg_assert_same(1, count($lines));
	pg_assert_contains('someone who uses the ERP', $lines[0]['text']['string']);
}

function test_order_invoice_kept_the_refund_window_says_it_too()
{
	_order_invoice_kept_load();

	pg_assert_same('', pg_order_invoice_kept_refund_html(null));
	pg_assert_contains('SAT&lt;1&gt;', pg_order_invoice_kept_refund_html(array('number' => 'SAT<1>', 'shared' => false)));

	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');
	pg_assert_contains('pg_order_invoice_kept((int) $id, $user)', $screen);
	pg_assert_contains('pg_order_invoice_kept_cancel_effects($cancel_effects, $invoice_kept)', $screen);
	pg_assert_contains("(\$erp_refund_dialog === '') ? pg_order_invoice_kept_refund_html(\$invoice_kept) : ''", $screen);
}
