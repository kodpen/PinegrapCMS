<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for ERP documents of several hundred lines. A refund went on to its
 * return invoice with a quantity per line in the address: past a few hundred
 * lines the server refused the address after the money had gone back, and
 * past max_input_vars the last quantities were dropped without a word.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/post_vars.php');

function erp_long_documents_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// Every refunded quantity is read back, on every reading, and the key stays
// short however many lines came back.
function test_erp_long_documents_refund_quantities_are_kept()
{
	$session = $_SESSION ?? null;
	$_SESSION = array();

	$quantities = array_fill_keys(range(1200001, 1200600), 1);
	$quantities[1200600] = 2.5;
	$key = erp_return_hand_off_keep(7, $quantities);

	pg_assert_true(strlen($key) <= 32, 'a short key');
	pg_assert_same($quantities, erp_return_hand_off_read(7, $key));
	pg_assert_same($quantities, erp_return_hand_off_read(7, $key), 'a reload reads the same');
	pg_assert_same(null, erp_return_hand_off_read(8, $key), 'another invoice');
	pg_assert_same(null, erp_return_hand_off_read(7, 'x'), 'an unknown key');
	pg_assert_same(null, erp_return_hand_off_read(7, array($key)), 'a list as the key');

	// A second refund of the same invoice does not replace the first.
	$second = erp_return_hand_off_keep(7, array(1200001 => 3));
	pg_assert_same($quantities, erp_return_hand_off_read(7, $key));
	pg_assert_same(array(1200001 => 3), erp_return_hand_off_read(7, $second));

	// The oldest leave the session first.
	for ($i = 0; $i < ERP_RETURN_HAND_OFFS_KEPT - 1; $i++) {
		erp_return_hand_off_keep(9, array(1 => 1));
	}
	pg_assert_same(null, erp_return_hand_off_read(7, $key));
	pg_assert_same(array(1200001 => 3), erp_return_hand_off_read(7, $second));

	$_SESSION = $session;
}

// The screens: the refund goes on with the key, and the return form carries
// it through a refused save; an address with qty[...] is still read.
function test_erp_long_documents_return_screens_use_the_key()
{
	$refund = erp_long_documents_test_source('view_return.php');
	pg_assert_contains("'refund'     => erp_return_hand_off_keep(", $refund);
	pg_assert_same(false, strpos($refund, "'qty'        =>"), 'no quantity per line in the address');

	$order = erp_long_documents_test_source('view_order.php');
	pg_assert_contains("'refund'     => erp_return_hand_off_keep((int) \$refund_done['source']['invoice_id'], \$refund_done['by_lines']['quantities'])", $order, 'the refund by line on the order screen');
	pg_assert_same(false, strpos($order, "\$return_query['qty']"), 'no quantity per line in its address either');

	$form = erp_long_documents_test_source('add_erp_return.php');
	pg_assert_contains('erp_return_hand_off_read($invoice_id, $refund_key)', $form);
	pg_assert_contains('name="refund" value="', $form);
	pg_assert_contains("'&refund=' . urlencode(\$refund_key)", $form);
	pg_assert_contains("\$_GET['qty']", $form);
}

// A delivery note of 200 lines on a server that takes 300 fields: init.php
// completes the form (pg_post_vars_restore()), which it can do only for a
// form that is not multipart.
function test_erp_long_documents_delivery_note_keeps_its_lines()
{
	$lines = array();
	for ($i = 0; $i < 200; $i++) {
		$lines[$i] = array('product_id' => '0', 'product_name' => '', 'description' => 'Çay & ' . $i, 'quantity' => '2', 'unit_code' => 'C62');
	}

	$post = array('token' => 'abc', 'account_id' => '1', 'lines' => $lines, 'notes' => 'x');
	pg_assert_same($post, pg_post_vars_complete(http_build_query($post), 300, 'abc'));

	$screen = erp_long_documents_test_source('add_erp_waybill.php');
	pg_assert_contains('<form name="form" action="add_erp_waybill.php" method="post"', $screen);
	pg_assert_same(false, stripos($screen, 'multipart/form-data'));
}
