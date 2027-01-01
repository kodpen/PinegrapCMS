<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A cancelled order restored after the ERP answered the cancel
 * (includes/erp/order_restored.php, includes/fn/order_restore_erp.php). Its
 * money paid back from the order's card, it was restored as paid all the
 * same; its invoice returned in full, it kept that invoice as its own and
 * could never be invoiced again.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_restore_erp.php');

function order_restored_erp_test_run()
{
	static $seen = null;

	if ($seen === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_restored_erp_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$seen = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($seen) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $seen;
}

// The invoice before, whether the order let go, the invoice after, how many
// it let go of.
function test_order_restored_erp_lets_go_of_a_returned_invoice()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$seen = order_restored_erp_test_run()['free'];

	pg_assert_same(array(10, false, 10, 0), $seen['stands'], 'an invoice that stands stays');
	pg_assert_same(array(10, false, 10, 0), $seen['returned in part'], 'a part returned: it stays');
	pg_assert_same(array(10, true, 0, 1), $seen['returned in full'], 'returned in full: the order can be invoiced again');
	pg_assert_same(array(0, false, 0, 0), $seen['cancelled'], 'a cancelled one was let go of by its cancel');
	pg_assert_same(array(10, true, 0, 1), $seen['free order'], 'an invoice of 0.00 with its return');
	pg_assert_same(array(10, false, 10, 0), $seen['shared'], 'other orders stand on it too');
	pg_assert_same(array(10, false, 10, 0), $seen['never pointed at'], 'one not returned is the order\'s, pointed at or not');
}

// Other orders stand on the invoice too: it is not let go of, and until the
// return invoice is cancelled nobody asks the customer for the order.
function test_order_restored_erp_part_of_a_shared_invoice()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$seen = order_restored_erp_test_run()['share'];

	pg_assert_same(null, $seen['own'], 'an invoice of its own is let go of');
	pg_assert_same(null, $seen['a part']);
	pg_assert_same(null, $seen['nothing back']);
	pg_assert_same(array('F10', array('R10')), $seen['all of it']);

	$text = pg_order_restore_erp_invoice_text(array('returned' => false, 'returned_share' => array('invoice' => 'F10', 'returns' => 'R10')));
	pg_assert_contains('F10', $text);
	pg_assert_contains('Cancel the return invoice', $text);
	pg_assert_contains('R10', $text);

	pg_assert_contains('erp_order_returned_share($order_id)', pg_test_function_source('pg_order_restore_erp_preview'), 'the question and the answer');
}

function test_order_restored_erp_new_invoice_beside_it()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$seen = order_restored_erp_test_run();

	pg_assert_same(11, $seen['beside'][0], 'the order stands on the new one');
	pg_assert_same(array(10), $seen['beside'][1]);
	pg_assert_same(array('facts' => array(array('text' => 'Invoice F10 was returned in full: R10.')), 'links' => array(array('label' => 'R10', 'url' => 'edit_erp_invoice.php?id=110'))), $seen['beside'][2], 'the card names the return');

	pg_assert_same(array(4000, array('gift card of 10', 'freed 1', 'tied 4000 of 21 to 11')), $seen['moved'], 'the receipt closes the new invoice, the gift card is posted by it again');
	pg_assert_same(array(0, array('gift card of 10', 'freed 1', "log: The money of the returned invoice (F10) could not be moved to the order's new invoice: locked")), $seen['refused'], 'what stays is said');
}

function test_order_restored_erp_money_paid_back()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	pg_assert_same(array(
		'none'             => array(0, false),
		'a part'           => array(1500, false),
		'all'              => array(4000, true),
		'all in two'       => array(4000, true),
		'no receipt, all'  => array(4000, true),
		'no receipt, part' => array(1000, false),
		'no invoice'       => array(0, false),
	), order_restored_erp_test_run()['back']);
}

function test_order_restored_erp_sentences()
{
	pg_assert_same('', pg_order_restore_erp_money_text(array()) . pg_order_restore_erp_invoice_text(array()), 'the ERP off: nothing');
	pg_assert_same('', pg_order_restore_erp_money_text(array('paid_back' => '', 'returned' => true)));
	pg_assert_contains('15.00 USD', pg_order_restore_erp_money_text(array('paid_back' => '15.00 USD')));
	pg_assert_contains('new invoice', pg_order_restore_erp_invoice_text(array('returned' => true)));
}

// Every door asks through the one refusal and the one restore.
function test_order_restored_erp_is_wired()
{
	$refused = pg_test_function_source('pg_order_restore_refused');
	pg_assert_contains('pg_order_restore_erp_paid_back($order_id)', $refused);
	pg_assert_contains("!defined('ERP_ENABLED') || !ERP_ENABLED", pg_test_function_source('pg_order_restore_erp_on'), 'nothing is asked with the ERP off');

	$restore = pg_test_function_source('pg_order_restore_cancelled_locked');
	pg_assert_true(strpos($restore, 'pg_order_restore_erp_free($order_id)') > strpos($restore, 'db(pg_order_restore_sql('), 'once the order is restored');

	pg_assert_contains('erp_order_let_go_money_move($order_id, $invoice_id,', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php'));
}
