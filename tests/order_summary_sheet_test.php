<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The buyer's printed sheet is an order summary with the order page's own
 * payment state, and the button that opens it says which document it opens.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _order_summary_sheet_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

function _order_summary_button($text, $type = 'content')
{
	$button = array('type' => $type, 'props' => array('contentType' => 'link', 'text' => $text, 'href' => '#', '_bindings' => array('href' => '__order_invoice_pdf_url')));

	return array('type' => 'semantic', 'props' => array('text' => 'Print Invoice'), 'children' => array($button));
}

// "Status: Complete" stood on the sheet of an order nobody had paid.
function test_order_summary_unpaid_order_awaits_payment()
{
	$order = array('status' => 'complete', 'payment_method' => 'Offline Payment', 'transaction_id' => '', 'total' => 5000, 'paid_at' => 0, 'order_date' => time());

	pg_assert_same(array('text' => lang('Awaiting Payment'), 'stage' => 'pending'), pg_order_customer_state($order, true), 'a bank transfer that has not arrived');
	pg_assert_same(array('text' => lang('Awaiting Payment'), 'stage' => 'pending'), pg_order_customer_state(array('status' => 'exported') + $order, true), 'exported too');
	pg_assert_same(array('text' => lang('Complete'), 'stage' => 'complete'), pg_order_customer_state(array('paid_at' => time()) + $order, true), 'paid');
	pg_assert_same(array('text' => lang('Cancelled'), 'stage' => 'cancelled'), pg_order_customer_state(array('status' => 'cancelled') + $order, true), 'cancelled');
	pg_assert_same(array('text' => lang('Complete'), 'stage' => 'complete'), pg_order_customer_state(array('total' => 0) + $order, true), 'nothing to pay');
	pg_assert_same(array('text' => lang('Complete'), 'stage' => 'complete'), pg_order_customer_state($order, false), 'a site that keeps no payment time');
}

function test_order_summary_sheet_and_page_ask_one_function()
{
	$sheet = _order_summary_sheet_source('order_invoice_print.php');

	pg_assert_contains('pg_order_customer_state_of($order)', $sheet, 'the sheet');
	pg_assert_same(false, strpos($sheet, "'complete'   => lang('Complete')"), 'no list of its own');
	pg_assert_contains('pg_order_customer_state($order, $_order_view_has_paid_at_col)', _order_summary_sheet_source('includes/fn/widgets.php'), 'the order page');
}

function test_order_summary_sheet_is_no_invoice()
{
	$sheet = _order_summary_sheet_source('order_invoice_print.php');

	pg_assert_same(2, substr_count($sheet, "lang('Order summary')"), 'the title and the heading');
	pg_assert_same(false, strpos($sheet, "lang('Invoice')"), 'not headed Invoice');
	pg_assert_same(false, strpos($sheet, "lang('Print Invoice')"), 'nor printed as one');
	pg_assert_contains('pg_order_summary_seller_lines(', $sheet, 'the seller\'s address');
}

function test_order_summary_seller_lines()
{
	pg_assert_same(
		array('Hauptstr. 1', '10115 Berlin'),
		array_slice(pg_order_summary_seller_lines(array('address_1' => ' Hauptstr. 1 ', 'address_2' => '', 'zip_code' => '10115', 'city' => 'Berlin', 'state' => 'Berlin', 'country' => '')), 0, 3),
		'a province equal to the city is printed once');
	pg_assert_same(array(), pg_order_summary_seller_lines(array('country' => 'DE')), 'a country alone is no address');
	pg_assert_same(array(), pg_order_summary_seller_lines(array()), 'none kept');
}

// The words are saved in each page's layout, in the language it was made in.
function test_order_summary_button_words_change_on_a_saved_page()
{
	foreach (array('Print Invoice', 'Rechnung drucken', 'Imprimir factura', 'Imprimer la facture', 'Faturayı Yazdır') as $text) {
		$tree = _order_summary_button($text);
		pg_order_summary_button_stamp($tree, '');
		pg_assert_same(lang('Order summary'), $tree['children'][0]['props']['text'], $text);
		pg_assert_same('__order_invoice_pdf_url', $tree['children'][0]['props']['_bindings']['href'], 'still the summary');
		pg_assert_same('Print Invoice', $tree['props']['text'], 'words outside the button stay');
	}
}

function test_order_summary_button_opens_the_erp_invoice()
{
	$tree = _order_summary_button('Order summary');
	pg_order_summary_button_stamp($tree, '/pinegrap/get_account_document.php?id=9');
	pg_assert_same(lang('Invoice'), $tree['children'][0]['props']['text'], 'the words');
	pg_assert_same('/pinegrap/get_account_document.php?id=9', $tree['children'][0]['props']['href'], 'the document');
	pg_assert_same(false, isset($tree['children'][0]['props']['_bindings']['href']), 'no longer the summary');

	$tree = _order_summary_button('Print Invoice', 'semantic');
	pg_order_summary_button_stamp($tree, '/x?id=9');
	pg_assert_same(array(array('name' => 'href', 'value' => '/x?id=9')), $tree['children'][0]['props']['_attrs'], 'an <a> element');
}

function test_order_summary_button_keeps_the_shops_own_words()
{
	$own = _order_summary_button('Beleg herunterladen');
	$tree = $own;
	pg_order_summary_button_stamp($tree, '/x?id=9');
	pg_assert_same($own, $tree, 'its words and the summary');
}

// A default the designer gives must be one the page can rename later.
function test_order_summary_button_defaults_hold_every_shipped_language()
{
	$defaults = pg_order_summary_button_defaults();

	foreach (array('de', 'es', 'fr', 'tr') as $language) {
		foreach (array('Print Invoice' => 'p', 'Order summary' => 'o') as $key => $shard) {
			$words = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/' . $language . '/' . $shard . '.json'), true);
			if (isset($words[$key])) {
				pg_assert_true(in_array($words[$key], $defaults, true), $language . ': ' . $key);
			}
		}
	}
}
