<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for one made-to-order job in the ERP, from its quote to its last
 * payment: the money already held in the invoice's e-mail, the postcode on a
 * delivery note, the days and the language of what the customer opens.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

function erp_kitchen_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// The invoice's e-mail names the money the account already holds.
function test_erp_kitchen_mail_names_the_held_money()
{
	$invoice = array('doc_type' => 'invoice', 'currency' => 'EUR', 'grand_total' => 1458472, 'paid_total' => 0, 'returned_total' => 0);
	$held = array(array('currency' => 'EUR', 'held' => 553805, 'open' => 1458472, 'left' => 904667));

	pg_assert_same('', erp_mail_invoice_held_text($invoice), 'nothing held, nothing said');
	pg_assert_same('', erp_mail_invoice_held_text(array('held' => $held, 'paid_total' => 1458472) + $invoice), 'a paid invoice asks for nothing');
	pg_assert_same('', erp_mail_invoice_held_text(array('held' => $held, 'doc_type' => 'return') + $invoice), 'nor does a return');

	pg_assert_contains("\$invoice['held'] = erp_mail_invoice_held(\$invoice);", erp_kitchen_test_source('includes/erp/mail.php'), 'read before the mail is written');
	pg_assert_contains("return implode(' ', erp_held_money_texts((array) (\$invoice['held'] ?? array())));", erp_kitchen_test_source('includes/erp/mail.php'), 'in the words of My Invoices');
	pg_assert_contains('$held_text = erp_mail_invoice_held_text($invoice);', erp_kitchen_test_source('includes/erp/mail.php'), 'and written in it');
}

// Only the invoice's own currency: money in another one cannot close it.
function test_erp_kitchen_mail_held_money_of_the_invoice_currency()
{
	$rows = array(
		array('currency' => 'EUR', 'held' => 100, 'open' => 500, 'left' => 400),
		array('currency' => 'CHF', 'held' => 200, 'open' => 0, 'left' => 0),
	);

	pg_assert_same(array($rows[0]), erp_mail_invoice_held_rows($rows, 'EUR'));
	pg_assert_same(array(), erp_mail_invoice_held_rows($rows, 'USD'));
}

// The street of an account's delivery address carries its postcode, as an
// order's does: a delivery note has no field of its own for it.
function test_erp_kitchen_waybill_address_has_the_postcode()
{
	$account = array('title' => 'J. Kunde', 'address' => 'Lindenweg 12', 'postcode' => '79102', 'district' => '', 'city' => 'Freiburg', 'state' => '', 'country_code' => 'DE');

	pg_assert_same('Lindenweg 12 79102', erp_waybill_account_address($account));
	pg_assert_same('Lindenweg 12', erp_waybill_account_address(array('postcode' => '') + $account), 'none on the card');
	pg_assert_same('Lindenweg 12, 79102', erp_waybill_account_address(array('address' => 'Lindenweg 12, 79102') + $account), 'not a second time');
	pg_assert_same('Hof 791021 79102', erp_waybill_account_address(array('address' => 'Hof 791021') + $account), 'a longer number is not the postcode');
	pg_assert_same('Lindenweg 12 79102', erp_waybill_ship_to_fill(array('ship_to_title' => '', 'ship_to_country' => ''), $account)['ship_to_address'], 'an empty recipient');

	$source = erp_kitchen_test_source('includes/erp/waybills.php');
	$from = strpos($source, 'function erp_waybill_data_from_invoice(');
	pg_assert_contains("'ship_to_address' => is_array(\$account) ? erp_waybill_account_address(\$account) : ''", substr($source, $from, 5000), 'a note from a typed invoice');
}

// The quote's page writes its days as the e-mail and the PDF beside it do.
function test_erp_kitchen_quote_page_dates()
{
	foreach (array('en', 'tr', 'de') as $language) {
		list($page, $document) = pg_tr_hold_language($language, function () {
			return array(erp_quote_page_date('2027-01-31'), erp_document_date('2027-01-31'));
		});
		pg_assert_same($document, $page, $language);
	}

	$page = erp_kitchen_test_source('erp_quote.php');
	pg_assert_same(2, substr_count($page, "erp_quote_page_date((string) \$quote['valid_until'])"), 'the open and the expired page');
	pg_assert_false(strpos($page, 'prepare_form_data_for_output(') !== false, 'none in the panel\'s way');
}

// One letter, one way to write a day.
function test_erp_kitchen_letter_footer_date()
{
	pg_assert_contains("'generated_at' => erp_document_date(date('Y-m-d H:i:s'), 'date and time')", erp_kitchen_test_source('includes/erp/reconciliation.php'));
}

// A guest link copied from the screen opens in the customer's language, as
// the one the e-mail carries.
function test_erp_kitchen_guest_link_language()
{
	pg_assert_contains("= erp_quote_link_for_account(erp_quote_link_url(\$issued['token']), (int) \$quote['account_id']);", erp_kitchen_test_source('edit_erp_quote.php'));
	pg_assert_contains("\$link_url = erp_quote_link_for_account(\$link_url, (int) \$quote['account_id']);", erp_kitchen_test_source('includes/erp/quotes.php'));
}

// An invoice without a discount shows no "minus zero".
function test_erp_kitchen_invoice_without_discount()
{
	pg_assert_contains("(((int) \$invoice['discount_total'] !== 0) ? '&minus;' : '') . \$money((int) \$invoice['discount_total'])", erp_kitchen_test_source('edit_erp_invoice.php'));
}

// "The earlier guest link no longer works" is said only when there was one.
function test_erp_kitchen_first_guest_link_mail()
{
	$page = erp_kitchen_test_source('edit_erp_quote.php');

	pg_assert_contains("\$answer['had_link'] = (erp_quote_link_live(\$quote_id) !== null);", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/quote_links.php'));
	pg_assert_contains("\$sent['had_link'] ? lang('The quote was e-mailed with a new guest link. The earlier guest link no longer works.') : lang('The quote was e-mailed with a guest link.')", $page);
}
