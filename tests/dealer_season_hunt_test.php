<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a maker who sells to dealers at their own prices: what an
 * account pays on its price list, on the screen, on paper and in the file
 * (erp_account_price_net() in includes/erp/price_lists.php), and the totals
 * of a long quote or invoice kept on one page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/price_lists.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/storefront.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/list_export.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The list told the list price and "12.5" and left the reader to work the
// dealer's price out.
function test_dealer_season_price_list_net_price()
{
	$row = array('list_price' => '1074', 'price' => '0', 'discount_rate' => '12.500');
	pg_assert_same(940, erp_account_price_net($row, 10), 'the product\'s own discount, not the account\'s');

	$row['price'] = '622';
	pg_assert_same(622, erp_account_price_net($row, 10), 'an own price wins over a discount');

	$row = array('list_price' => '1074', 'price' => '0', 'discount_rate' => '0.000');
	pg_assert_same(967, erp_account_price_net($row, '10.000'), 'nothing typed: the discount on everything else');
	pg_assert_same(1074, erp_account_price_net($row, 0), 'no terms: the list price');
}

function test_dealer_season_price_list_file_and_quick_edit_carry_the_net_price()
{
	$cells = erp_list_export_account_price(
		array('net' => pg_list_cell('9,40')),
		array('list_price' => '1074', 'price' => '0', 'discount_rate' => '12.5', 'net' => '9.4')
	);
	pg_assert_same(array('type' => 'money', 'value' => 940), $cells['net']['export'], 'an amount in the file');

	$save = pg_test_function_source('erp_account_price_quick_save');
	pg_assert_contains("'net' => \$cells['net']", $save, 'a changed term draws the net price again');
	pg_assert_contains('p.price AS list_price', $save, 'from the list price');
}

// Sixty lines ended with the grand total alone on a page of its own.
function test_dealer_season_document_totals_stay_on_one_page()
{
	foreach (array('invoice_default', 'purchase_order') as $template) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/templates/' . $template . '.html');
		pg_assert_true(preg_match('/\.totals \{[^}]*page-break-inside: avoid;/', $source) === 1, $template);
	}
}

// The list stopped at 1,000 products by name: the newest season's prices
// applied in the store and on documents, but were not on the list.
function test_dealer_season_price_list_holds_every_product()
{
	$body = pg_test_function_source('erp_account_price_rows_select') . pg_test_function_source('erp_account_price_rows');
	pg_assert_contains('INNER JOIN products', $body, 'the rows are read');
	pg_assert_false(stripos($body, 'LIMIT') !== false, 'no row of the terms in force is left off');
}

// "Uses the prices of" announced the account as just opened, in the audit and
// to every webhook that listens for new accounts: one more for each dealer
// moved to the new season's list.
function test_dealer_season_shared_prices_open_no_account()
{
	$body = pg_test_function_source('erp_account_price_pointer_save');
	pg_assert_contains('UPDATE erp_accounts', $body, 'the pointer is saved');
	pg_assert_false(strpos($body, 'erp_event_account(') !== false, 'an account that exists is not announced as opened');
}
