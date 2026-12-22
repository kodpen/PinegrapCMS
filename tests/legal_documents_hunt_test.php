<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the checkout legal documents
 * (includes/fn/legal_documents.php): the payment method a checkout draws as
 * its only one, and the currency an order kept in a market's currency is
 * printed in.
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

// A checkout with one payment method draws it as a hidden field; the page the
// documents fall back to (a modified click, no script) names it too.
function test_legal_documents_hunt_snapshot_reads_the_only_payment_method()
{
	$html = '<form><input type="hidden" name="total" value="10.00">'
		. '<input type="hidden" name="payment_method" value="Offline Payment">'
		. '</form>';

	pg_assert_same('Offline Payment', pg_legal_document_form_snapshot($html)['payment_method'], 'hidden single method');

	// The classic checkout's empty hidden field (filled by its script) names none.
	pg_assert_same('', pg_legal_document_form_snapshot('<input type="hidden" name="payment_method">')['payment_method'], 'empty hidden field');
	pg_assert_same('', pg_legal_document_form_snapshot('<input type="hidden" name="payment_method" value="">')['payment_method'], 'empty value');

	// A ticked choice wins over a hidden field, before or after it.
	$both = '<input type="hidden" name="payment_method" value="Offline Payment">'
		. '<input type="radio" name="payment_method" value="Credit/Debit Card" checked>';
	pg_assert_same('Credit/Debit Card', pg_legal_document_form_snapshot($both)['payment_method'], 'ticked after hidden');

	$both = '<input type="radio" name="payment_method" value="Credit/Debit Card" checked>'
		. '<input type="hidden" name="payment_method" value="Offline Payment">';
	pg_assert_same('Credit/Debit Card', pg_legal_document_form_snapshot($both)['payment_method'], 'ticked before hidden');

	// Choices none of which is ticked name no method, hidden field or not.
	$open = '<input type="radio" name="payment_method" value="Credit/Debit Card">'
		. '<input type="hidden" name="payment_method" value="Offline Payment">';
	pg_assert_same('', pg_legal_document_form_snapshot($open)['payment_method'], 'choices, none ticked');
}

// An order or a cart kept in a market's currency holds its amounts in that
// currency: the documents print them as they are, inside the order's
// display, never converted by the visitor's rate a second time.
function test_legal_documents_hunt_amounts_print_in_the_orders_currency()
{
	$section = legal_documents_hunt_test_function_source('pg_legal_documents_for_order');

	$begin = strpos($section, 'pg_order_display_begin($order_id)');
	$values = strpos($section, 'pg_legal_document_values(');
	$end = strpos($section, 'pg_order_display_end(');

	pg_assert_true($begin !== false, 'the order display begins');
	pg_assert_true($end !== false, 'and ends');
	pg_assert_true(($begin !== false) && ($values !== false) && ($begin < $values), 'before the amounts are written');
	pg_assert_true(($end !== false) && ($values !== false) && ($end > $values), 'after them');
}

function legal_documents_hunt_test_function_source($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php');
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$next = strpos($source, "\nfunction ", $start + 1);

	return ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start);
}
