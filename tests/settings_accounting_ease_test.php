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

require_once(__DIR__ . '/helpers/source_reader.php');

// The field names includes/settings/accounting.php posts, read as the other
// accounting tests read them: name="…" and the first argument of the pane's
// switch, choice and tick helpers.
function settings_accounting_ease_test_names()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/accounting.php');
	preg_match_all('/\bname="([a-z0-9_]+)(?:\[\])?"|pg_accounting_settings_(?:switch|choice|tick)\(\'([a-z0-9_]+)\'/', $source, $match);
	$names = array_values(array_filter(array_unique(array_merge($match[1], $match[2])), 'strlen'));
	sort($names);

	return $names;
}

function test_settings_accounting_ease_posts_the_same_fields()
{
	pg_assert_same(array(
		'auto_receipts', 'enable_parasut', 'erp_auto_invoice_marketplace', 'erp_auto_invoice_min_total', 'erp_auto_invoice_on',
		'erp_auto_invoice_tax_number_only', 'erp_books_start_date', 'erp_credit_counter_mode', 'erp_credit_limit_mode', 'erp_default_due_days', 'erp_default_series',
		'erp_edoc_autosend', 'erp_enabled', 'erp_fx_auto_diff', 'erp_fx_enabled', 'erp_invoice_mail_auto',
		'erp_invoice_mail_message', 'erp_notify_collection_min', 'erp_notify_collections', 'erp_notify_low_stock',
		'erp_notify_quote_expiry', 'erp_notify_quote_expiry_days', 'erp_number_style', 'erp_open_account_payment',
		'erp_overdue_notify_customer', 'erp_overdue_notify_days', 'erp_overdue_notify_email',
		'erp_overdue_notify_frequency', 'erp_overdue_notify_hour', 'erp_overdue_notify_panel', 'erp_overdue_notify_push',
		'erp_overdue_notify_recipients', 'erp_quote_expiry_followup', 'erp_shipping_tax', 'erp_stock_documents',
		'erp_storefront_account_prices', 'erp_tax2_name', 'erp_tax_name', 'erp_walkin_account_id', 'erp_web_address',
		'local_sale_prices', 'parasut_default_product_id', 'parasut_default_warehouse_id', 'parasut_tc_in_field',
	), settings_accounting_ease_test_names(), 'the pane posts the same 43 field names, and the mark of the automatic receipts\' row');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_settings_fold.php');

function test_settings_accounting_ease_help_keeps_the_whole_text_for_the_drawer()
{
	$guide = array();
	$line = pg_accounting_help($guide, 'erp-orders', 'Smallest order', 'One line.', 'One line, and the rest of it.');

	pg_assert_same('One line.', $line, 'the field gets the one line');
	pg_assert_same(array('erp-orders' => array(array('title' => 'Smallest order', 'text' => 'One line, and the rest of it.'))), $guide, 'the drawer gets the whole text under the field\'s label');
	pg_assert_same('pg-acc-guide-erp-orders', pg_accounting_guide_id('erp-orders'), 'the drawer id, not pgset-');
	pg_assert_contains('data-bs-target="#pg-acc-guide-erp-orders"', pg_accounting_guide_button('erp-orders'), 'the button opens it');
	pg_assert_contains('pg-button pg-button-ghost pg-button-sm', pg_accounting_guide_button('erp-orders'), 'a ghost button');

	$body = pg_accounting_guide_body(array(array('title' => 'A & B', 'text' => 'More <text>.')), 'Steps', pg_accounting_auto_invoice_steps());
	pg_assert_contains('<div class="pg-field-label">A &amp; B</div>', $body, 'the label, escaped');
	pg_assert_contains('More &lt;text&gt;.', $body, 'the text, escaped');
	pg_assert_same(5, substr_count($body, 'stepper-item'), 'five steps to invoice on its own');
	pg_assert_same(false, strpos(pg_accounting_guide_body(array(), '', pg_accounting_auto_invoice_steps()), 'stepper'), 'no steps without their label');
}

function test_settings_accounting_ease_web_orders_line_says_what_is_on()
{
	$on = pg_accounting_fold_orders('order_paid', true, '', array('min' => '100 $', 'tax_number' => true, 'marketplace' => true));

	pg_assert_same(implode(' · ', array(
		lang('Invoiced once paid'),
		lang(array('string' => 'orders from {var:1}', 'vars' => array('100 $'))),
		lang('buyers with a tax number'),
		lang('marketplace orders too'),
		lang('e-mailed to the customer'),
	)), $on['line'], 'every filter that is on');
	pg_assert_same(pg_accounting_fold_switch_pill(true), $on['pill'], 'On while issued on its own');

	$off = pg_accounting_fold_orders('off', false, '', array('min' => '100 $', 'tax_number' => true, 'marketplace' => true));
	pg_assert_same(lang('Invoiced from the order screen'), $off['line'], 'filters of an off invoice are not named');
	pg_assert_same(pg_accounting_fold_switch_pill(false), $off['pill'], 'Off');
}

function test_settings_accounting_ease_every_kept_line_is_one_line()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/accounting.php');
	preg_match_all('/pg_accounting_help\(\$accounting_guide, \'([a-z-]+)\', .*?\), lang\(\'((?:[^\'\\\\]|\\\\.)*)\'\), lang\(\'((?:[^\'\\\\]|\\\\.)*)\'\)/', $source, $match, PREG_SET_ORDER);

	// 22 calls; the tax number's has two whole texts, by the store's country,
	// and is not read by the pattern.
	pg_assert_same(23, substr_count($source, 'pg_accounting_help($accounting_guide, '), 'the long help texts go through pg_accounting_help()');
	pg_assert_same(22, count($match), 'the calls read by the pattern');

	foreach ($match as $call) {
		$line = stripslashes($call[2]);
		pg_assert_true(strlen($line) <= 130, $call[1] . ': one line, at most 130 characters: ' . $line);
		pg_assert_true(strlen(stripslashes($call[3])) > strlen($line), $call[1] . ': the drawer says more than the line');
		pg_assert_contains("pg_accounting_guide_button('" . $call[1] . "')", $source, $call[1] . ' has its button');
	}

	// Each row with a drawer: Documents, Sales, Web orders, Customer
	// accounts, Foreign currency, Reminders and notices, E-Invoice.
	foreach (array('erp', 'erp-sales', 'erp-orders', 'erp-accounts', 'erp-currency', 'erp-notices', 'invoice') as $row) {
		pg_assert_contains("pg_accounting_help(\$accounting_guide, '" . $row . "'", $source, $row . ' keeps its longer texts');
	}

	pg_assert_contains('$pg_settings_modals[] = pg_settings_drawer(', $source, 'the drawers are printed outside the form');
}

function test_settings_accounting_ease_page_filter_keeps_hidden_cards_hidden()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	pg_assert_contains("document.querySelectorAll('#pg_settings_sections > div')).filter(function (card) {\n        return !card.classList.contains('d-none');", $js, 'a card drawn hidden is left out of the page filter');
}
