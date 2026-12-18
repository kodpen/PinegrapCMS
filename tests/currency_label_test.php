<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how a stored currency is shown in the panel
 * (pg_currency_label() in includes/fn/ecommerce.php): the English names the
 * starter data stores go through lang(), a name the site owner wrote stays
 * as it is; the currency list writes its rate with the panel's separators.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/language_map.php');

// A name the starter data does not store is printed as written.
function test_currency_label_keeps_an_owner_written_name()
{
	pg_assert_same('Bitcoin', pg_currency_label('Bitcoin'));
	pg_assert_same('', pg_currency_label(''));
	pg_assert_same('british POUND sterling', pg_currency_label('british POUND sterling'));
}

// Every starter name is a lang() key and has Turkish wording.
function test_currency_label_starter_names_are_translated()
{
	$tr = pg_test_language_map('tr');

	foreach (array('US Dollar', 'British pound', 'Canadian dollar', 'Euro', 'Japanese yen', 'Australian dollar') as $name) {
		pg_assert_same(lang($name), pg_currency_label($name), $name . ' goes through lang()');
		pg_assert_true(isset($tr[$name]) && ($tr[$name] !== ''), $name . ' has a Turkish key');
	}
}

// The list and the dashboard card name a currency through the label, and
// the list writes the rate like the card does.
function test_currency_screens_use_the_label()
{
	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/currency_list_edit.php');
	$card = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_16.php');

	pg_assert_contains('h(pg_currency_label((string) ($currency[\'name\'] ?? \'\')))', $list, 'the list names by label');
	pg_assert_contains('$rate = (float) ($currency[\'exchange_rate\'] ?? 0);', $list, 'the list reads the rate as a number');
	pg_assert_contains('pg_format_number($rate, pg_store_currency_rate_shown_decimals($rate))', $list, 'the list formats the rate');
	pg_assert_contains('h(pg_currency_label($currency[\'name\']))', $card, 'the card names by label');
}

// The ERP currency select (invoice, receipt, expense and account forms) and
// the order report's currency filter name a currency through the label too.
// Before, a Turkish panel showed "GBP - British pound" there while the
// settings screen said "GBP - İngiliz Sterlini".
function test_currency_erp_select_and_order_report_use_the_label()
{
	$fx = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
	$report = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order_report.php');

	pg_assert_contains("' - ' . pg_currency_label(\$names[\$base])", $fx, 'the base currency names by label');
	pg_assert_contains("' - ' . pg_currency_label(\$names[\$code])", $fx, 'the allowed currencies name by label');
	pg_assert_contains("pg_currency_label(\$row['name']) . ' (' . \$row['code'] . ')'", $report, 'the report filter names by label');
}

// The site's currency pickers (classic pages, custom layouts, the cart and
// checkout widgets) and the note under a converted total name a currency
// through the label, as the classic picker did: before, a Turkish site read
// "US Dollar (USD)" in one picker and "ABD Doları (USD)" in the other, and
// "...exchange rate to US Dollar" under the total. The order list's and the
// visitor report's currency filters likewise.
function test_currency_site_pickers_and_total_note_use_the_label()
{
	$files = array('get_catalog.php', 'get_catalog_detail.php', 'get_order_preview.php', 'get_order_form.php',
		'get_express_order.php', 'get_shipping_method.php', 'get_shopping_cart.php', 'get_order_receipt.php',
		'get_order_receipt_in_plain_text.php', 'get_view_order_screen_content.php', 'view_visitor_report.php',
		'includes/fn/widgets_cart.php', 'includes/fn/widgets_express_order.php', 'includes/fn/forms.php');

	foreach ($files as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_true(preg_match('/\$(currency|currency_row|c|row)\[\'name\'\] \. \' \(\'/', $source) === 0, $file . ' names no currency by its stored name');
		pg_assert_true(strpos($source, 'h($row[\'name\']) . \' (\'') === false, $file . ' names no filter option by its stored name');
		pg_assert_true(strpos($source, "SELECT name FROM currencies WHERE id = '\" . BASE_CURRENCY_ID") === false, $file . ' reads the base name through pg_base_currency_label()');
	}
}
