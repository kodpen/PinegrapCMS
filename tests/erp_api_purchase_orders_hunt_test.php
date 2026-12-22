<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the purchase orders of the external API
 * (includes/erp/api_purchase_orders.php) that need no database: a rehearsal
 * (X-Dry-Run) meets every refusal the write meets, a call that lost a race
 * gets the documented 409, and a line key the order does not carry is
 * refused.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/purchase_orders.php');

// The body of one function, up to the next top-level function.
function erp_api_purchase_orders_hunt_body($file, $function)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", $start + 1);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

// The rehearsal of an order to an account kept as a customer answered 200
// and the call 422; so did the invoice of an order whose currency was taken
// off the ERP's list, or whose total today's rate cannot convert.
function test_erp_api_purchase_orders_rehearsal_asks_the_supplier()
{
	$body = erp_api_purchase_orders_hunt_body('api_purchase_orders.php', 'erp_api_purchase_order_in');

	pg_assert_contains('erp_purchase_order_account_refusal(', $body, 'read for the create and the update, before either stops');
}

function test_erp_api_purchase_orders_rehearsal_checks_the_draft()
{
	$body = erp_api_purchase_orders_hunt_body('api_purchase_orders.php', 'erp_api_purchase_orders_invoice');
	$check = strpos($body, 'erp_api_document_check(erp_purchase_order_invoice_data(');

	pg_assert_true($check !== false, 'the draft is built and checked');
	pg_assert_true(($check !== false) && ($check < strpos($body, 'api_dry_run_stop(')), 'before the rehearsal stops');
	pg_assert_contains('erp_purchase_order_invoice_data(', erp_api_purchase_orders_hunt_body('purchase_orders.php', 'erp_purchase_order_to_invoice'), 'the same draft the write makes');
}

function test_erp_api_purchase_orders_invoice_data_holds_what_is_left()
{
	$order = array('id' => 9, 'account_id' => 4, 'currency' => erp_base_currency(), 'full_number' => 'PGFP2026000000001', 'notes' => 'Ring first', 'line_data' => json_encode(array(
		array('source_line' => 'aaaa', 'description' => 'Screw', 'quantity' => 10, 'unit_code' => 'C62', 'unit_price' => 125, 'discount_rate' => 5, 'tax_rate' => 20),
		array('source_line' => 'bbbb', 'description' => 'Nut', 'quantity' => 2, 'unit_price' => 50, 'tax_rate' => 20),
	)));
	$progress = erp_purchase_order_progress(erp_purchase_order_lines($order), array('aaaa' => 4, 'bbbb' => 2), array('aaaa' => 1));
	$data = erp_purchase_order_invoice_data($order, $progress, 7);

	pg_assert_same(array('aaaa'), array_column($data['lines'], 'source_line'), 'only the line still to come');
	pg_assert_same(5.0, $data['lines'][0]['quantity'], 'what has not come and is on no draft');
	pg_assert_same(125, $data['lines'][0]['unit_price'], 'at the order\'s price');
	pg_assert_same('purchase', $data['direction']);
	pg_assert_same(9, $data['purchase_order_id']);
	pg_assert_same(0, strpos($data['notes'], "Ring first\n"), 'the order\'s notes, then its number');
}

// The loser of the order's row lock answered 422 with the writer's words,
// which a client reads as its own data being wrong.
function test_erp_api_purchase_orders_lost_race_is_a_409()
{
	$update = erp_api_purchase_orders_hunt_body('api_purchase_orders.php', 'erp_api_purchase_orders_update');
	$invoice = erp_api_purchase_orders_hunt_body('api_purchase_orders.php', 'erp_api_purchase_orders_invoice');

	foreach (array(array($update, 'purchase_order_not_editable'), array($invoice, 'purchase_order_not_invoiceable')) as $case) {
		$after = (string) strstr($case[0], 'api_dry_run_stop(');
		$again = strpos($after, "'" . $case[1] . "'");

		pg_assert_true($again !== false, $case[1] . ' is asked again after a refused write');
		pg_assert_true(($again !== false) && ($again < strpos($after, 'api_fail_validation(')), $case[1] . ' before the 422');
	}
}

// A key the order does not carry was kept as a new line's key: the line lost
// what had come against it, and its goods were drafted and received again.
function test_erp_api_purchase_orders_unknown_line_key_is_found()
{
	$kept = array(array('source_line' => 'ab12cd34'), array('source_line' => 'ef56ab78'));

	pg_assert_same(-1, erp_api_purchase_order_unknown_key(array(array('source_line' => 'AB12cd34'), array('source_line' => '')), $kept), 'its own key in any case, and a new line');
	pg_assert_same(1, erp_api_purchase_order_unknown_key(array(array('source_line' => 'ab12cd34'), array('source_line' => 'ef56ab79')), $kept), 'the line that names another');
	pg_assert_same(-1, erp_api_purchase_order_unknown_key(array(), $kept), 'no lines');
	pg_assert_contains('erp_api_purchase_order_unknown_key(', erp_api_purchase_orders_hunt_body('api_purchase_orders.php', 'erp_api_purchase_order_in'), 'asked before the write');
}
