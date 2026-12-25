<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a plumbing and heating firm in Canada met: the tax the
 * draft of a task's hours opens with, the tax's name on an invoice change
 * card, the contact card's tax number hint outside the EU, and what the
 * visit page of the Home Services template asks the customer to send.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/products.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');

// The box is filled with the customer's own rate, never with one country's.
function test_plumbing_firm_hours_draft_opens_with_the_accounts_rate()
{
	pg_assert_same('5', ws_task_time_invoice_tax(5.0, 'GST %')['rate']);
	pg_assert_same('0', ws_task_time_invoice_tax(0.0, 'GST %')['rate'], 'a customer who is charged none');
	pg_assert_same('14.975', ws_task_time_invoice_tax(14.975, 'GST %')['rate'], 'a rate of three decimals');
	pg_assert_same('GST %', ws_task_time_invoice_tax(5.0, 'GST %')['label'], 'the name the store gives its tax');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_time.js');
	pg_assert_contains("cell(data.tax.label, input('text', data.tax.rate))", $screen);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');
	pg_assert_contains('ws_task_time_invoice_tax(erp_account_zone_rate((int) $account_id), erp_tax_label(\'percent\'))', $source, 'the account\'s rate and the store\'s name');
}

// The first tax is called what the invoice itself calls it, as the second is.
function test_plumbing_firm_change_card_names_the_stores_tax()
{
	$line = array('quantity' => 1, 'description' => 'Labour', 'unit_price' => 9850, 'tax_rate' => 5);

	pg_assert_contains('GST ', ws_change_erp_line_text($line, '', 'GST'));
	pg_assert_false(strpos(ws_change_erp_line_text($line, '', 'GST'), lang('VAT')) !== false, 'not under another country\'s name');
	pg_assert_contains(lang('VAT') . ' ', ws_change_erp_line_text($line), 'without a name of its own');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	pg_assert_contains('ws_change_erp_line_text($line, $currency, ws_change_erp_tax_name())', $source);
}

// An EU VAT id is asked for where it is used: in an EU store.
function test_plumbing_firm_contact_tax_number_hint_follows_the_store()
{
	// The site's settings the card's other parts read.
	foreach (array('AFFILIATE_PROGRAM' => true, 'MEMBER_ID_LABEL' => 'Member ID', 'AFFILIATE_DEFAULT_COMMISSION_RATE' => 10) as $name => $value) {
		if (!defined($name)) {
			define($name, $value);
		}
	}

	$card = function ($country) {
		return pg_contact_form_detail_cards(array(), '', '', array(), $country);
	};

	pg_assert_contains('DE123456789', $card('FR'));
	pg_assert_contains('TCKN', $card('TR'));

	foreach (array('CA', 'US', 'AU', 'CH') as $country) {
		pg_assert_false(strpos($card($country), 'DE123456789') !== false, $country . ': no EU VAT id');
		pg_assert_contains(h(lang('Printed on the customer\'s invoices.')), $card($country), $country);
	}
}

// The messages under a visit booking take no file: its page asks for none.
function test_plumbing_firm_visit_page_asks_for_no_file_it_cannot_take()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-homeservices/visits.php');

	pg_assert_contains("'attachments' => false", $source);
	pg_assert_false(strpos($source, 'photo of the job?') !== false, 'the sentence beside the messages');
}
