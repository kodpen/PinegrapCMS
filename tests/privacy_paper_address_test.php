<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the address of an erased person: a paper prints nothing where it
 * stood, a screen and an export the words for it, the API answers null,
 * never the person token its column holds (pg_privacy_shown_address()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_privacy_shown_address()
{
	$token = pg_privacy_person_token('defne@example.test', 'a key for the test');

	pg_assert_same('', pg_privacy_shown_address($token), 'an erased person has no address');
	pg_assert_same('defne@example.test', pg_privacy_shown_address('defne@example.test'), 'a living one keeps it');
	pg_assert_same('', pg_privacy_shown_address(null), 'no address');
	pg_assert_same('2026', pg_privacy_shown_address(2026), 'always text');

	pg_assert_same(lang('Erased'), pg_privacy_shown_address($token, 'words'), 'a screen says it in words');
	pg_assert_same(null, pg_privacy_shown_address($token, 'api'), 'the API answers null');
	pg_assert_same('a@example.test', pg_privacy_shown_address('a@example.test', 'api'));
	pg_assert_same('', pg_privacy_shown_address('', 'api'), 'no address is not an erased one');

	// A document that went to several.
	$two = $token . ', b@example.test';
	pg_assert_same('b@example.test', pg_privacy_shown_address($two), 'the others stay');
	pg_assert_same(lang('Erased') . ', b@example.test', pg_privacy_shown_address($two, 'words'));
	pg_assert_same(null, pg_privacy_shown_address($token . ', ' . strrev($token), 'api'), 'all of them erased');
	pg_assert_same('a@example.test,b@example.test', pg_privacy_shown_address('a@example.test,b@example.test'), 'nothing else is rewritten');
}

// A form shows an empty field; saved as it is, the record stays the erased
// person's, and an address typed anew is taken.
function test_privacy_kept_address()
{
	$token = pg_privacy_person_token('defne@example.test', 'a key for the test');

	pg_assert_same($token, pg_privacy_kept_address(' ', $token), 'left empty');
	pg_assert_same('new@example.test', pg_privacy_kept_address('new@example.test', $token), 'typed anew');
	pg_assert_same('', pg_privacy_kept_address('', 'old@example.test'), 'an address somebody emptied');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
	pg_assert_same(array(), pg_booking_agenda_change_errors(array('email' => $token), 'done', 'Deleted customer', '', ''), 'an erased person\'s booking can be saved');
	pg_assert_true(isset(pg_booking_agenda_change_errors(array('email' => 'x@example.test'), 'done', 'Ada', '', '')['email']), 'another one asks for the contact');
}

// Everywhere the columns are shown, exported, answered or sent, by how the
// function is asked: the words, null, or nothing.
function test_privacy_readers_ask_for_the_shown_address()
{
	$readers = array(
		"'words')" => array('view_order.php' => 1, 'view_return.php' => 1, 'view_subscriptions.php' => 1, 'view_order_report.php' => 1, 'edit_erp_invoice.php' => 1, 'edit_erp_quote.php' => 1,
			'edit_erp_purchase_order.php' => 1, 'edit_application_program.php' => 1, 'get_order_receipt.php' => 1, 'get_view_order_screen_content.php' => 1, 'includes/erp/drawer.php' => 1,
			'includes/fn/order_export.php' => 1, 'includes/fn/returns.php' => 1, 'includes/fn/widgets.php' => 1, 'includes/local_sale.php' => 1, 'includes/fn/booking_agenda.php' => 1, 'includes/fn/booking_staff_bell.php' => 1,
			'includes/fn/privacy_requests.php' => 5, 'includes/workspace/approvals.php' => 1, 'includes/workspace/approval_guests.php' => 7, 'includes/workspace/ai_agenda_kinds.php' => 1),
		"'api')" => array('includes/api/resources/orders.php' => 1, 'includes/api/resources/customers.php' => 1, 'includes/api/resources/calendars.php' => 1, 'includes/api/resources/bookings.php' => 1,
			'includes/api/resources/privacy.php' => 1, 'includes/erp/api_resources.php' => 1, 'includes/workspace/api_resources.php' => 1, 'includes/fn/booking_messages.php' => 1),
		'' => array('edit_booking.php' => 1, 'edit_erp_account.php' => 1, 'edit_orders.php' => 1, 'shipworks.php' => 1, 'get_order_receipt_in_plain_text.php' => 1, 'includes/erp/accounts.php' => 1,
			'includes/erp/edoc/account_sync.php' => 1, 'includes/erp/export.php' => 2, 'includes/erp/mail.php' => 3, 'includes/erp/notify.php' => 1, 'includes/erp/order_flow.php' => 1,
			'includes/fn/accounting_sync_xero.php' => 1, 'includes/fn/booking_link_again.php' => 1, 'includes/fn/booking_messages.php' => 5, 'includes/fn/erp_account_address.php' => 2, 'includes/fn/mail.php' => 1,
			'includes/fn/mailchimp_sync.php' => 1, 'includes/fn/order_proof_panel.php' => 1, 'includes/fn/order_ship_mark.php' => 1, 'includes/fn/parasut.php' => 1, 'includes/workspace/changes.php' => 1,
			'includes/workspace/flow_record_get.php' => 1, 'includes/workspace/watch.php' => 1),
	);

	foreach ($readers as $as => $files) {
		foreach ($files as $file => $times) {
			preg_match_all('/pg_privacy_shown_address\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)/', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $calls);
			$asked = count(array_filter($calls[0], function ($call) use ($as) {
				return ($as === '') ? (preg_match("/'(words|api)'\)$/", $call) !== 1) : (substr($call, -strlen($as)) === $as);
			}));
			pg_assert_true($asked >= $times, $file . ' asks ' . $times . ' time(s) for ' . ($as === '' ? 'nothing' : $as) . ', found ' . $asked);
		}
	}
}

// Every file that puts an account's or a buyer's address on a paper asks
// the function; a raw read of the column there would print the token.
function test_privacy_papers_ask_for_the_shown_address()
{
	$papers = array(
		'includes/erp/document.php'       => array("\$invoice['account_email']", "\$invoice['live_email']"),
		'includes/erp/reconciliation.php' => array("\$account_row['email']"),
		'includes/erp/edoc/registry.php'  => array("\$invoice['account_email'] ?? ''", "\$account['email'] ?? ''"),
		'includes/erp/edoc/service.php'   => array("\$account['email'] ?? ''"),
		'order_invoice_print.php'         => array("\$order['billing_email_address']"),
		'print_order.php'                 => array("\$row['billing_email_address']"),
		'includes/fn/legal_documents.php' => array("\$order['billing_email_address'] ?? ''"),
		'includes/fn/shipment_labels.php' => array("\$text(\$order, 'billing_email_address')"),
	);

	foreach ($papers as $file => $reads) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		foreach ($reads as $read) {
			pg_assert_contains('pg_privacy_shown_address(' . $read . ')', $source, $file);
		}
	}

	// Quotes and purchase orders are drawn by the invoice's own builder.
	foreach (array('quotes.php', 'purchase_orders.php') as $file) {
		pg_assert_contains("'live_email' =>", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/' . $file), $file);
	}
}
