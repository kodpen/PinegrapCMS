<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the delivery note checks (includes/erp/waybills.php): a note is
 * written only for a finished sale, a carrier or driver number that is too
 * long is refused rather than cut, and the refusal to cancel a note whose
 * invoice is only drafted says what to do.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');

// A cancelled order and a cart never checked out get no delivery note.
function test_erp_waybill_order_refusal_takes_a_finished_sale_only()
{
	pg_assert_same('', erp_waybill_order_refusal('complete'), 'a complete order');
	pg_assert_same('', erp_waybill_order_refusal('exported'), 'an exported order');
	pg_assert_same(lang('A cancelled order gets no delivery note.'), erp_waybill_order_refusal('cancelled'), 'a cancelled order');
	pg_assert_same(lang('The order has not been completed yet; the delivery note is written once it is.'), erp_waybill_order_refusal('incomplete'), 'a cart');
}

// The reader that fills the form and the writer both ask it: a form opened
// before the order was cancelled still reaches the writer.
function test_erp_waybill_reader_and_writer_ask_the_order_refusal()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');

	$from = strpos($source, 'function erp_waybill_data_from_order(');
	$body = substr($source, $from, strpos($source, 'order_items.product_id', $from) - $from);
	pg_assert_contains('erp_waybill_order_refusal(', $body, 'the reader refuses before the lines are read');

	$from = strpos($source, 'function erp_waybill_create_locked(');
	$body = substr($source, $from, strpos($source, 'erp_tx_begin()', $from) - $from);
	pg_assert_contains('erp_waybill_order_refusal(', $body, 'the writer refuses before a number is taken');
}

// A Turkish carrier VKN/TCKN or driver TCKN is judged as typed: twelve digits
// are refused, not cut to eleven and saved as a valid number.
function test_erp_waybill_id_digits_refuses_a_number_too_long()
{
	pg_assert_same('1234567890', erp_waybill_id_digits('123 456 7890', array(10, 11)), 'ten digits with spaces');
	pg_assert_same('12345678901', erp_waybill_id_digits('12345678901', array(11)), 'eleven digits');
	pg_assert_same('', erp_waybill_id_digits('  ', array(11)), 'nothing typed');
	pg_assert_same(null, erp_waybill_id_digits('123456789012', array(10, 11)), 'twelve digits are refused');
	pg_assert_same(null, erp_waybill_id_digits('123456789012', array(11)), 'a twelve-digit TCKN is refused');
	pg_assert_same(null, erp_waybill_id_digits('123456789', array(10, 11)), 'nine digits are refused');
}

// A note whose invoice is a draft is cancelled once the draft is deleted;
// the refusal says so instead of sending the operator to cancel an invoice
// that was never issued.
function test_erp_waybill_cancel_refusal()
{
	pg_assert_same('', erp_waybill_cancel_refusal(array('status' => 'issued', 'invoice_id' => 0)), 'an uninvoiced note');
	pg_assert_same('', erp_waybill_cancel_refusal(array('status' => 'issued', 'invoice_id' => 7, 'invoice_status' => 'cancelled')), 'a note whose invoice was cancelled');
	pg_assert_same(lang('This delivery note is already cancelled.'), erp_waybill_cancel_refusal(array('status' => 'cancelled', 'invoice_id' => 0)), 'a cancelled note');
	pg_assert_same(lang('This delivery note has been invoiced. Cancel or return the invoice instead.'), erp_waybill_cancel_refusal(array('status' => 'issued', 'invoice_id' => 7, 'invoice_status' => 'issued')), 'an invoiced note');
	pg_assert_same(lang('This delivery note has a draft invoice. Delete the draft first, then cancel the note.'), erp_waybill_cancel_refusal(array('status' => 'issued', 'invoice_id' => 7, 'invoice_status' => 'draft')), 'a drafted note');

	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_stock.php');
	pg_assert_contains('erp_waybill_cancel_refusal(', $api, 'the API answers in the same words');
}

// The drawer names a recipient's country when it is not the store's.
function test_erp_drawer_waybill_names_the_country()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/drawer.php');
	$from = strpos($source, 'function erp_drawer_waybill(');
	$body = substr($source, $from, strpos($source, 'erp_drawer_facts(', $from) - $from);

	pg_assert_contains('ship_to_country', $body, 'the address line carries the country');
}

// An order without a billing name was listed as "#9001 - " and nothing.
function test_erp_waybill_picker_names_an_order_without_a_billing_name()
{
	$order = array('order_number' => '9001', 'billing_company' => '', 'billing_first_name' => '', 'billing_last_name' => '',
		'billing_email_address' => 'a@example.com', 'contact_company' => '', 'contact_first_name' => 'Ada');
	pg_assert_same('#9001 - Ada', erp_order_picker_label($order), 'its contact');
	pg_assert_same('#9001 - a@example.com', erp_order_picker_label(array('contact_first_name' => ' ') + $order), 'else the e-mail address');
	pg_assert_same('#9001', erp_order_picker_label(array('order_number' => '9001')), 'no dash before nothing');
	pg_assert_same('#9001 - Acme', erp_order_picker_label(array('billing_company' => 'Acme') + $order), 'the billing company first');
}

// New Invoice listed an order without any name as "#9001 -  - 25.00".
function test_erp_new_invoice_picker_names_an_order_as_the_delivery_notes_do()
{
	$order = array('order_number' => '9001', 'billing_company' => '', 'billing_first_name' => '', 'billing_last_name' => '',
		'billing_email_address' => 'a@example.com', 'contact_company' => '', 'contact_first_name' => '', 'account_title' => 'Counter');
	pg_assert_same('#9001 - Counter', erp_order_picker_label($order), 'the account named on the order');
	pg_assert_same('#9001 - a@example.com', erp_order_picker_label(array('account_title' => '') + $order), 'else the e-mail address');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_invoice.php');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');", $screen, 'the function is loaded');
	pg_assert_contains('erp_order_picker_label($order)', $screen, 'the list uses it');
	pg_assert_contains('orders.billing_email_address', $screen, 'the address is read');
}
