<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A company that changed its name, tax number or bank account: which old
 * texts are looked for and in which places (includes/fn/company_renamed.php),
 * and the tax number an incoming e-invoice is held against
 * (includes/erp/edoc/inbox.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/company_renamed.php');

function company_tax_number_test_identity($changes = array())
{
	return $changes + array_fill_keys(array_merge(pg_company_seller_fields(), array('email_address')), '');
}

function test_company_tax_number_contract_offered_today_is_looked_through()
{
	$settings = pg_company_renamed_settings();

	foreach (array('ecommerce_preinfo_template', 'ecommerce_contract_template', 'erp_invoice_mail_message', 'opt_in_label', 'ecommerce_tax_exempt_label',
		'ecommerce_product_restriction_message', 'ecommerce_no_shipping_methods_message', 'membership_expiration_warning_email_subject',
		'ecommerce_reward_program_email_subject') as $column) {
		pg_assert_true(isset($settings[$column]), $column . ' is looked through for the old name');
	}
}

function test_company_tax_number_settings_kept_as_texts_are_looked_through()
{
	$texts = pg_company_renamed_texts();

	foreach (array('ecommerce_kvkk_consent_text', 'booking_texts', 'booking_contact', 'a11y_statement', 'ap_settings') as $name) {
		pg_assert_true(isset($texts[$name]), $name . ' is looked through for the old name');
	}

	pg_assert_same(false, isset($texts['company_history']), 'the kept details hold the old name on purpose');

	$labels = array_merge(array_values(pg_company_renamed_settings()), array_values($texts));
	pg_assert_same(count($labels), count(array_unique($labels)), 'each label names one setting');
}

function test_company_tax_number_places_that_reach_a_customer_are_looked_through()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/company_renamed.php');
	$places = substr($source, (int) strpos($source, 'function pg_company_renamed_places()'));
	$places = substr($places, 0, (int) strpos($places, "\n}\n"));

	foreach (array('express_order_pages INNER JOIN page', 'order_preview_pages INNER JOIN page', 'offline_payment_label', 'order_receipt_message', 'gift_card_email_body',
		'erp_quote_templates', 'erp_invoice_recurrences', 'form_fields INNER JOIN page', 'calendar_events', 'shipping_methods', 'login_regions', 'ws_saved_replies',
		'ws_mail_boxes', 'ws_flows', 'sms_campaigns', 'sms_templates', 'feedback_surveys', 'volunteer_programmes', 'application_programs') as $place) {
		pg_assert_contains($place, $places, $place . ' is looked through');
	}

	// A second reading of what the public pages, messages and labels print.
	foreach (array("'page_meta_tags'", "'custom_jsonld'", "'comments_message'", 'form_field_options.label', "array('menu_items'", "array('offers'", 'upsell_message',
		"array('stock_locations'", "array('booking_services'", "array('waiting_places'", "array('volunteer_shifts'", "array('calendar_event_locations'",
		'mail_signature', "provider LIKE 'label") as $place) {
		pg_assert_contains($place, $places, $place . ' is looked through');
	}
}

function test_company_tax_number_old_number_is_looked_for()
{
	$old = company_tax_number_test_identity(array('organization_name' => 'Old Firm', 'erp_seller_vkn' => '1234567890', 'erp_seller_tax_office' => 'Konak'));
	$new = company_tax_number_test_identity(array('organization_name' => 'Old Firm', 'erp_seller_vkn' => '9876543210', 'erp_seller_tax_office' => 'Bornova'));

	pg_assert_same(array('1234567890'), pg_company_renamed_values($old, $new), 'the number; a tax office is the name of a district, found everywhere');
	pg_assert_same(array(), pg_company_renamed_values($new, $new), 'nothing changed');
}

function test_company_tax_number_text_a_json_wrote_with_codes()
{
	list($where, $values) = pg_company_renamed_where(array('draft'), 'Güneş Ltd', 'Ay Ltd');

	pg_assert_same(substr_count($where, '?'), count($values), 'a value for each mark');
	pg_assert_true(in_array('%G\\\\u00fcne\\\\u015f Ltd%', $values, true), 'the letters of a JSON text that keeps them as codes');
}

function test_company_tax_number_december_invoice_arrives_in_january()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/inbox.php');

	$history = pg_company_history_add('', company_tax_number_test_identity(array('erp_seller_vkn' => '123 456 7890')), strtotime('2027-01-01 10:00:00'));

	pg_assert_same('1234567890', erp_edoc_inbox_number_then($history, '2026-12-30'), 'written while the old number was in force');
	pg_assert_same('1234567890', erp_edoc_inbox_number_then($history, '2027-01-01'), 'the day of the change began with it');
	pg_assert_same('', erp_edoc_inbox_number_then($history, '2027-01-02'), 'a later one to the old number is still warned of');
	pg_assert_same('', erp_edoc_inbox_number_then('', '2026-12-30'), 'nothing changed');
	pg_assert_same('', erp_edoc_inbox_number_then($history, ''), 'a document without a date');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/edoc/inbox.php');
	pg_assert_contains("\$customer_vkn !== erp_edoc_inbox_number_then(", $source, 'the warning asks for the number of that day');
}

function test_company_tax_number_old_iban_is_looked_for()
{
	pg_assert_same(array('TR330006100519786457841326', 'TR33 0006 1005 1978 6457 8413 26'), pg_company_iban_written('tr33 0006 1005 1978 6457 8413 26'), 'in one piece and in fours');
	pg_assert_same(array(), pg_company_iban_written(''), 'a drawer has none');
	pg_assert_same(array('003012341234567', '003 01234 1234567'), pg_company_iban_written(' 003 01234 1234567 '), 'an account number in one piece and as entered');
	pg_assert_same(array(), pg_company_iban_written('12-34'), 'too short to be looked for');
	pg_assert_same(array(), pg_company_iban_changed_lines('003 01234 1234567', '00301234-1234567'), 'the same account number, written otherwise');
	pg_assert_same(array(), pg_company_iban_changed_lines('TR33 0006 1005 1978 6457 8413 26', 'TR330006100519786457841326'), 'the same account, written otherwise');
	pg_assert_same(array(), pg_company_iban_changed_lines('', 'TR330006100519786457841326'), 'an account that gets its first IBAN');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_till.php');
	$read = strpos($screen, '$till_before = db_item(');
	$written = strpos($screen, 'erp_query("UPDATE erp_cash_accounts SET');
	$said = strpos($screen, 'pg_company_iban_changed_lines($till_before');

	pg_assert_true(($read !== false) && ($said !== false) && ($read < $written) && ($written < $said), 'the till screen reads the old IBAN and says where it still stands');
}
