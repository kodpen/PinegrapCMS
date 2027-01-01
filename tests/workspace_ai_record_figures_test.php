<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what read_record tells an assistant beyond a change card's
 * fields: an order's amounts as View Order's Payment card shows them
 * (includes/workspace/ai_money.php), and the sentence that says an answer is
 * not all a record keeps, with the tool that reads the rest
 * (includes/workspace/ai_record_note.php).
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

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_note.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');

function workspace_ai_record_figures_say($minor, $currency)
{
	return number_format($minor / 100, 2, '.', '') . ' ' . (($currency === '') ? 'BASE' : $currency);
}

function workspace_ai_record_figures_of($order, $currency = '')
{
	return ws_ai_money_order_amounts($order, $currency, 'workspace_ai_record_figures_say');
}

// The order of the report: a shipping price of 24.90 was told as not kept.
function test_workspace_ai_record_figures_an_order_names_its_amounts()
{
	$told = workspace_ai_record_figures_of(array('subtotal' => '108800', 'discount' => '0', 'shipping' => '2490', 'tax' => '10880', 'surcharge' => '0',
		'gift_card_discount' => '0', 'installment_charges' => '0', 'total' => '122170', 'refunded_amount' => '0', 'prices_include_tax' => '0'));

	pg_assert_same(array(
		'subtotal' => '1088.00 BASE', 'discount' => '0.00 BASE', 'shipping' => '24.90 BASE', 'tax' => '108.80 BASE',
		'total' => '1221.70 BASE', 'total_minor' => 122170, 'refunded_amount' => '0.00 BASE', 'refunded_amount_minor' => 0, 'prices_include_tax' => false,
	), $told, 'a zero discount is told, a fee the order does not have is not');
}

function test_workspace_ai_record_figures_an_order_in_another_currency_with_its_fees()
{
	$told = workspace_ai_record_figures_of(array('subtotal' => 108800, 'discount' => 500, 'shipping' => 2490, 'tax' => 10880, 'surcharge' => 100,
		'gift_card_discount' => 2000, 'installment_charges' => 300, 'total' => 110000, 'refunded_amount' => 1000), 'EUR');

	foreach (array('discount' => '5.00 EUR', 'surcharge' => '1.00 EUR', 'gift_card_discount' => '20.00 EUR', 'installment_charges' => '3.00 EUR', 'total' => '1100.00 EUR') as $name => $text) {
		pg_assert_same($text, $told[$name] ?? null, $name);
	}

	pg_assert_false(array_key_exists('prices_include_tax', $told), 'a site without the column says nothing of it');
}

// An order whose prices hold their tax says it in its screen's own words.
function test_workspace_ai_record_figures_a_tax_inside_the_prices()
{
	$told = workspace_ai_record_figures_of(array('subtotal' => 10800, 'tax' => 800, 'total' => 10800, 'prices_include_tax' => 1));
	pg_assert_same(pg_order_tax_words(1, 800, '8.00 BASE'), $told['tax']);
	pg_assert_true($told['tax'] !== '8.00 BASE');
	pg_assert_same(true, $told['prices_include_tax']);
	pg_assert_same('0.00 BASE', workspace_ai_record_figures_of(array('tax' => 0, 'prices_include_tax' => 1))['tax'], 'no tax is not included');
}

// Every amount the Site API's order carries is read here too.
function test_workspace_ai_record_figures_every_total_of_the_api()
{
	pg_assert_same(array(), array_values(array_diff(api_order_money_fields(), ws_ai_money_order_columns())));

	$row = array_fill_keys(ws_ai_money_order_columns(), 700);
	pg_assert_same(array(), array_diff(ws_ai_money_order_columns(), array_keys(workspace_ai_record_figures_of($row))));
}

// Whoever may not open the store's screens reads no order, and no amount is
// added to the refusal; no tool of the store is named to them either.
function test_workspace_ai_record_figures_not_without_the_store_right()
{
	$viewer = array_fill_keys(array('ecommerce', 'contacts', 'users', 'erp', 'erp_cash', 'forms', 'calendars'), false) + array('id' => 9, 'role' => 3, 'member' => true);
	pg_assert_false(isset(ws_ref_types($viewer)['order']));
	pg_assert_true(isset(ws_ref_types(array('ecommerce' => true) + $viewer)['order']));

	$refused = array('error' => 'There is no such record, or the person who asked may not see it.');
	pg_assert_same($refused, ws_ai_money_record('order', $refused));
	pg_assert_same($refused, ws_ai_record_noted($refused, 'order', 3, array('read_site' => array('orders'))));

	$row = array('id' => 1);
	pg_assert_false(in_array('orders', ws_ai_reads_offered_for($row, $viewer, false), true));
	pg_assert_false(in_array('invoices', ws_ai_module_reads_offered_for($row, $viewer, false), true));
	pg_assert_contains('_offered($row, $asker)', pg_test_function_source('ws_ai_record_reads'));
}

function test_workspace_ai_record_figures_an_answer_says_what_it_leaves_out()
{
	$reads = array('read_site' => array('orders', 'products'), 'read_module' => array('invoices'));

	$note = ws_ai_record_noted(array('name' => 'x', 'fields' => array('status' => 'complete')), 'order', 1045, $reads)['note'];
	pg_assert_contains('the fields a change card can set', $note);
	pg_assert_contains('read_site (kind orders, id 1045)', $note);
	pg_assert_contains('never as something the record does not keep', $note);

	$note = ws_ai_record_noted(array('name' => 'x'), 'invoice', 7, $reads)['note'];
	pg_assert_contains('read_module (kind invoices, id 7)', $note);
	pg_assert_false(strpos($note, 'change card'), 'no card changes an invoice');

	// A tool this request does not have is not named.
	foreach (array(ws_ai_record_note('order', 1045, true, array()), ws_ai_record_note('contact', 5, true, $reads), ws_ai_record_note('erp_quote', 5, true, $reads), ws_ai_record_note('gift_card', 5, false, array('read_site' => array('gift_cards')))) as $note) {
		pg_assert_false(strpos($note, 'read_site') || strpos($note, 'read_module'), $note);
		pg_assert_contains('never as something the record does not keep', $note);
	}

	pg_assert_same('its own', ws_ai_record_noted(array('note' => 'its own'), 'return', 1, $reads)['note']);
	pg_assert_true(strlen(ws_ai_record_note('product_group', 4294967295, true, array('read_site' => array('product_groups')))) < 420, 'short');
}

// Each tool and kind named is there, and reads one record by its id.
function test_workspace_ai_record_figures_every_tool_named_reads_one_record()
{
	$catalogue = array('read_site' => ws_ai_reads_catalogue(), 'read_module' => ws_ai_module_reads_catalogue());
	$walked = 0;

	foreach (ws_ai_record_read_elsewhere() as $type => $where) {
		pg_assert_true(($catalogue[$where[0]][$where[1]]['get'] ?? '') !== '', $type);
		$walked++;
	}

	pg_assert_true($walked >= 10, (string) $walked);
}

// Both ways a record is read, by a request and by a flow's assistant job.
function test_workspace_ai_record_figures_said_on_every_way()
{
	$run = pg_test_function_source('ws_ai_tool_run');
	pg_assert_same(2, substr_count($run, 'ws_ai_record_noted('));
	pg_assert_contains('ws_ai_record_noted($present, $type, $id, array())', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_jobs.php'));
	pg_assert_contains('ws_digest_ai_is_request($row)', pg_test_function_source('ws_ai_record_reads'));
}

// A void and "Mark refund as processed" write no amount: the assistant read
// "refunded 0.00" of an order whose screens say Refunded.
function test_workspace_ai_record_figures_a_refund_without_an_amount()
{
	$order = array('total' => 12100, 'refunded_amount' => 0, 'refund_status' => 'refunded');
	$told = workspace_ai_record_figures_of($order);

	pg_assert_false(array_key_exists('refunded_amount', $told), 'no amount is told');
	pg_assert_false(array_key_exists('refunded_amount_minor', $told), 'nor in hundredths');
	pg_assert_contains('refunded in full', $told['refund'] ?? '');

	$told = workspace_ai_record_figures_of(array('refunded_amount' => 12100) + $order);
	pg_assert_same('121.00 BASE', $told['refunded_amount'], 'an amount that was written is told');
	pg_assert_false(array_key_exists('refund', $told));

	$told = workspace_ai_record_figures_of(array('refund_status' => 'manual_required') + $order);
	pg_assert_same('0.00 BASE', $told['refunded_amount'], 'nothing has gone back yet');

	pg_assert_contains("refund_status", pg_test_function_source('ws_ai_money_record'), 'the state is read with the amounts');
}
