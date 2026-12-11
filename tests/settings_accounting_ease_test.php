<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Accounting, the ease round: the pane posts the same field
 * names as before, and every help text drawn in a row is one line, the rest
 * standing in the row's "How does this work?" drawer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The field names includes/settings/accounting.php posts, read as the other
// accounting tests read them: name="…" and the first argument of the pane's
// switch, choice and tick helpers.
function settings_accounting_ease_test_names()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/accounting.php');
	preg_match_all('/\bname="([a-z0-9_]+)(?:\[\])?"|pg_accounting_settings_(?:switch|choice|tick)\(\'([a-z0-9_]+)\'/', $source, $match);
	$names = array_values(array_filter(array_unique(array_merge($match[1], $match[2])), 'strlen'));
	sort($names);

	return $names;
}

function test_settings_accounting_ease_posts_the_same_fields()
{
	pg_assert_same(array(
		'enable_parasut', 'erp_auto_invoice_marketplace', 'erp_auto_invoice_min_total', 'erp_auto_invoice_on',
		'erp_auto_invoice_tax_number_only', 'erp_credit_limit_mode', 'erp_default_due_days', 'erp_default_series',
		'erp_edoc_autosend', 'erp_enabled', 'erp_fx_auto_diff', 'erp_fx_enabled', 'erp_invoice_mail_auto',
		'erp_invoice_mail_message', 'erp_notify_collection_min', 'erp_notify_collections', 'erp_notify_low_stock',
		'erp_notify_quote_expiry', 'erp_notify_quote_expiry_days', 'erp_number_style', 'erp_open_account_payment',
		'erp_overdue_notify_customer', 'erp_overdue_notify_days', 'erp_overdue_notify_email',
		'erp_overdue_notify_frequency', 'erp_overdue_notify_hour', 'erp_overdue_notify_panel', 'erp_overdue_notify_push',
		'erp_overdue_notify_recipients', 'erp_quote_expiry_followup', 'erp_shipping_tax', 'erp_stock_documents',
		'erp_storefront_account_prices', 'erp_tax2_name', 'erp_tax_name', 'erp_walkin_account_id', 'erp_web_address',
		'local_sale_prices', 'parasut_default_product_id', 'parasut_default_warehouse_id', 'parasut_tc_in_field',
	), settings_accounting_ease_test_names(), 'the pane posts the same 41 field names');
}
