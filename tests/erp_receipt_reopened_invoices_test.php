<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which invoices ask for money again once a payment is cancelled
 * (erp_txn_reopened_ids(), includes/erp/cash.php): one its returns cover
 * without that money stays closed and is not counted as reopened.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');

function test_erp_txn_reopened_ids_leaves_out_what_the_returns_cover()
{
	$row = array('invoice_id' => 4, 'invoice_doc_type' => 'invoice', 'invoice_status' => 'paid', 'grand_total' => '10000', 'paid_total' => '10000', 'amount' => '5000');

	pg_assert_same(array(4), erp_txn_reopened_ids(array($row), array()), 'nothing given back');
	pg_assert_same(array(4), erp_txn_reopened_ids(array($row), array(4 => 4999)), 'a kurus still owed');
	pg_assert_same(array(), erp_txn_reopened_ids(array($row), array(4 => 6000)), 'the other payment covers the rest');
	pg_assert_same(array(), erp_txn_reopened_ids(array(array('invoice_status' => 'cancelled') + $row), array()), 'a cancelled invoice');
	pg_assert_same(array(4, 6), erp_txn_reopened_ids(array($row, array('invoice_id' => 5) + $row, array('invoice_id' => 6) + $row), array(5 => 10000)), 'each on its own');
}

// The API's rehearsal names the same invoices as the cancel.
function test_erp_txn_reopened_ids_is_asked_by_the_dry_run()
{
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');
	$cash = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');

	pg_assert_contains("'reopened_invoice_ids' => erp_txn_reopened_ids(", $api);
	pg_assert_contains('$reopened = erp_txn_reopened_ids($settlements);', $cash);
}
