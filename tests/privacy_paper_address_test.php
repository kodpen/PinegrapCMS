<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the address of an erased person on paper: a PDF, a print, a
 * label and an e-document print nothing where it stood, never the person
 * token its column holds (pg_privacy_shown_address()).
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
