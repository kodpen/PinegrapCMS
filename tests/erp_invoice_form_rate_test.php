<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rate of a draft invoice, quote or purchase order opened again for
 * editing. Its rate box shows the rate the draft took from the history;
 * saved with another date, that figure was read as a rate typed by hand, so
 * the draft kept the old day's rate, marked as entered by hand. The box is
 * now marked as filled from the history, so the editor refreshes it when
 * the date changes, and the save takes the new date's recorded rate. A rate
 * entered by hand stays.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');

function test_erp_invoice_form_rate_kept_only_in_the_stored_currency()
{
	$draft = array('currency' => 'usd', 'exchange_rate' => '34.500000', 'exchange_rate_source' => 'frankfurter');

	pg_assert_same(array('rate' => 34.5, 'source' => 'frankfurter'), erp_invoice_form_rate_kept($draft, 'USD'), 'same currency keeps the stored rate');
	pg_assert_same(array(), erp_invoice_form_rate_kept($draft, 'EUR'), 'another currency keeps nothing');
	pg_assert_same(array(), erp_invoice_form_rate_kept(null, 'USD'), 'a new document keeps nothing');
}

function test_erp_invoice_form_rate_follows_the_new_date_for_a_recorded_rate()
{
	$draft = array('currency' => 'USD', 'exchange_rate' => '34.500000', 'exchange_rate_source' => 'frankfurter');
	$recorded = array('rate' => 36.25, 'rate_date' => '2026-12-01', 'source' => 'frankfurter');

	$pick = erp_invoice_form_rate(34.5, $recorded, '2026-12-01', $draft, 'USD');

	pg_assert_same(36.25, $pick['rate'], 'the new date\'s recorded rate');
	pg_assert_same('frankfurter', $pick['source'], 'not stored as entered by hand');
	pg_assert_same('2026-12-01', $pick['rate_date']);
}

function test_erp_invoice_form_rate_keeps_a_rate_entered_by_hand()
{
	$draft = array('currency' => 'USD', 'exchange_rate' => '34.500000', 'exchange_rate_source' => 'manual');
	$recorded = array('rate' => 36.25, 'rate_date' => '2026-12-01', 'source' => 'frankfurter');

	$pick = erp_invoice_form_rate(34.5, $recorded, '2026-12-01', $draft, 'USD');
	pg_assert_same(34.5, $pick['rate'], 'a stored manual rate stays');
	pg_assert_same('manual', $pick['source']);

	$typed = erp_invoice_form_rate(35.1, $recorded, '2026-12-01', array('currency' => 'USD', 'exchange_rate' => '34.5', 'exchange_rate_source' => 'frankfurter'), 'USD');
	pg_assert_same(35.1, $typed['rate'], 'a newly typed rate stays');
	pg_assert_same('manual', $typed['source']);

	$other = erp_invoice_form_rate(34.5, $recorded, '2026-12-01', $draft + array(), 'EUR');
	pg_assert_same('manual', $other['source'], 'a changed currency reads the box as typed');
}

function test_erp_invoice_form_rate_auto_marks_only_the_stored_recorded_rate()
{
	$draft = array('currency' => 'USD', 'exchange_rate' => '34.500000', 'exchange_rate_source' => 'hexarate');

	pg_assert_true(erp_invoice_form_rate_auto('34.5', $draft, 'USD'), 'the box shows the stored recorded rate');
	pg_assert_true(erp_invoice_form_rate_auto('34,500000', $draft, 'USD'), 'a decimal comma reads the same');
	pg_assert_true(!erp_invoice_form_rate_auto('35', $draft, 'USD'), 'another figure is typed');
	pg_assert_true(!erp_invoice_form_rate_auto('', $draft, 'USD'), 'an empty box is not marked');
	pg_assert_true(!erp_invoice_form_rate_auto('34.5', $draft, 'EUR'), 'another currency is not marked');
	pg_assert_true(!erp_invoice_form_rate_auto('34.5', array('exchange_rate_source' => 'manual') + $draft, 'USD'), 'a rate entered by hand is not marked');
	pg_assert_true(!erp_invoice_form_rate_auto('34.5', null, 'USD'), 'a new document is not marked');
}

function test_erp_invoice_form_rate_wired_into_the_edit_screens()
{
	$dir = PG_FUNCTIONS_DIR . '/';
	$form = (string) file_get_contents($dir . 'includes/erp/invoice_form.php');
	pg_assert_contains('erp_invoice_form_rate($typed, erp_fx_rate_for($currency, $issue_date), $issue_date, $stored, $currency)', $form);
	pg_assert_contains("(\$rate_auto ? '<span class=\"d-none\" data-erp-rate-stored=\"1\"></span>' : '')", $form);
	pg_assert_contains("rateInput.parentNode.querySelector('[data-erp-rate-stored=\"1\"]')", (string) file_get_contents($dir . 'assets/js/erp_invoice_editor.js'));

	pg_assert_contains('erp_invoice_form_read($liveform, $user, $invoice)', (string) file_get_contents($dir . 'edit_erp_invoice_draft.php'));
	pg_assert_contains('erp_invoice_form_read($liveform, $user, $quote)', (string) file_get_contents($dir . 'edit_erp_quote.php'));
	pg_assert_contains('erp_invoice_form_read($liveform, $user, $order)', (string) file_get_contents($dir . 'edit_erp_purchase_order.php'));
	pg_assert_contains("'stored' => \$invoice", (string) file_get_contents($dir . 'edit_erp_invoice_draft.php'));
	pg_assert_contains("'stored' => \$quote", (string) file_get_contents($dir . 'edit_erp_quote.php'));
	pg_assert_contains("'stored' => \$order", (string) file_get_contents($dir . 'edit_erp_purchase_order.php'));
}
