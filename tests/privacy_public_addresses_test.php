<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the addresses that open a paper without a sign-in once the
 * person is erased (includes/fn/privacy_public_addresses.php): each stops
 * working, and one made later by the staff works.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_public_addresses.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets.php');

function test_privacy_order_erased()
{
	$token = pg_privacy_person_token('defne@example.test', 'k');

	pg_assert_true(pg_privacy_order_erased(array('billing_email_address' => $token, 'billing_first_name' => 'x')), 'by the address');
	pg_assert_true(pg_privacy_order_erased(array('billing_email_address' => '', 'billing_first_name' => lang('Deleted customer'))), 'an order that never had one, by the name');
	pg_assert_false(pg_privacy_order_erased(array('billing_email_address' => 'defne@example.test', 'billing_first_name' => 'Deleted customer')), 'an address in use');
	pg_assert_false(pg_privacy_order_erased(array('billing_email_address' => '', 'billing_first_name' => 'Defne')), 'a buyer without an address');
	pg_assert_false(pg_privacy_order_erased(array()), 'nothing read');
}

// The link of a line's proof and of an order's tickets: the one sent before
// closes with the erasure, one made after it opens.
function test_privacy_public_addresses_of_an_order()
{
	$line = array('id' => 4, 'order_id' => 9, 'order_status' => 'complete', 'reference_code' => 'AB', 'billing_email_address' => 'defne@example.test', 'billing_first_name' => 'Defne');
	$erased = array('billing_email_address' => pg_privacy_person_token('defne@example.test', 'k'), 'billing_first_name' => 'Deleted customer') + $line;
	$before = pg_order_proof_link_token($line, 'key');
	$after = pg_order_proof_link_token($erased, 'key');

	pg_assert_same(hash_hmac('sha256', "order-line-proof\n9\n4\nAB", 'key'), $before, 'links already sent keep working');
	pg_assert_true(pg_order_proof_link_opens($line, $before, 'key'), 'open while the person is not erased');
	pg_assert_false(pg_order_proof_link_opens($erased, $before, 'key'), 'closed by the erasure');
	pg_assert_true(pg_order_proof_link_opens($erased, $after, 'key'), 'a link the staff makes later');

	$before = pg_event_tickets_link_token(9, 'key');
	pg_assert_same(hash_hmac('sha256', 'event-tickets:9', 'key'), $before, 'links already sent keep working');
	pg_assert_false(pg_event_tickets_link_token_valid(9, $before, 'key', true), 'closed by the erasure');
	pg_assert_true(pg_event_tickets_link_token_valid(9, pg_event_tickets_link_token(9, 'key', true), 'key', true), 'a link made later');

	// Both readers of a line's link know the order's bill, and so does the
	// page of the tickets.
	foreach (array('order_proofs.php', 'order_proofs_buyer.php', 'event_tickets_page.php') as $file) {
		pg_assert_contains('billing_email_address', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file), $file);
	}
}

// Counted in the dry run by what is found, and taken back by the functions
// the panel's own buttons use.
function test_privacy_public_addresses_closed()
{
	$open = array('invoices' => array(3, 4), 'quotes' => array(7 => 2), 'cart_quotes' => array(), 'approvals' => array(1), 'tickets' => array(9), 'proofs' => array(4, 5));

	pg_assert_same(7, pg_privacy_public_addresses_close($open, false), 'every address once');
	pg_assert_same(0, pg_privacy_public_addresses_close(array(), true), 'nobody, as a retention rule runs it');

	$close = pg_test_function_source('pg_privacy_public_addresses_close');
	pg_assert_contains('erp_invoice_public_link_revoke($id)', $close, 'an invoice as "Take the address back"');
	pg_assert_contains('erp_quote_link_drop($quote_id, $id)', $close, 'every link of a quote, a used one too');

	$page = pg_test_function_source('pg_event_tickets_page_find');
	pg_assert_contains('pg_privacy_order_erased($order)', $page, 'the page of the tickets asks');
}
