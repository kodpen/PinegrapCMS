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

	foreach (array('ecommerce_kvkk_consent_text', 'booking_texts', 'a11y_statement', 'ap_settings') as $name) {
		pg_assert_true(isset($texts[$name]), $name . ' is looked through for the old name');
	}

	pg_assert_same(false, isset($texts['company_history']), 'the kept details hold the old name on purpose');

	$labels = array_merge(array_values(pg_company_renamed_settings()), array_values($texts));
	pg_assert_same(count($labels), count(array_unique($labels)), 'each label names one setting');
}
