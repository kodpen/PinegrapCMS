<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tills Record a Receipt and Record a Payment list when the
 * form fixes the currency (erp_receipt_tills_offered(), includes/erp/cash.php):
 * those the save would take, and one sentence when there is none.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');

function erp_receipt_till_list_tills()
{
	return array(
		array('id' => 1, 'name' => 'Drawer', 'currency' => 'USD'),
		array('id' => 2, 'name' => 'Old drawer', 'currency' => ''),
		array('id' => 3, 'name' => 'Euro account', 'currency' => 'EUR'),
		array('id' => 4, 'name' => 'Euro cash', 'currency' => ' eur '),
		array('id' => 5, 'name' => 'Pound account', 'currency' => 'GBP'),
	);
}

function erp_receipt_till_list_ids($currency, $base, $fx_on, $allowed = true)
{
	return array_map('intval', array_column(erp_receipt_tills_offered(erp_receipt_till_list_tills(), $currency, $base, $fx_on, $allowed), 'id'));
}

function test_erp_receipt_till_list_follows_the_invoice_currency()
{
	pg_assert_same(array(3, 4), erp_receipt_till_list_ids('EUR', 'USD', true), 'a euro invoice, the switch on');
	pg_assert_same(array(3, 4), erp_receipt_till_list_ids('EUR', 'USD', false), 'and off');
	pg_assert_same(array(1, 2), erp_receipt_till_list_ids('USD', 'USD', true), 'a home invoice: the home tills, a blank one among them');
	pg_assert_same(array(5), erp_receipt_till_list_ids('GBP', 'EUR', true), 'a shop whose own currency is the euro');
	pg_assert_same(array(), erp_receipt_till_list_ids('JPY', 'USD', true), 'no till in it');
}

// With the switch off home money is not compared with the till, on a save or
// here: old versions wrote one fixed code on every till.
function test_erp_receipt_till_list_leaves_home_money_alone_with_the_switch_off()
{
	pg_assert_same(array(1, 2, 3, 4, 5), erp_receipt_till_list_ids('USD', 'USD', false), 'every till');
}

function test_erp_receipt_till_list_is_empty_for_a_currency_the_erp_does_not_use()
{
	pg_assert_same(array(), erp_receipt_till_list_ids('EUR', 'USD', true, false), 'the save refuses it into any till');
	pg_assert_same(array(3, 4), erp_receipt_till_list_ids('EUR', 'USD', false, false), 'the switch off: the invoice\'s own currency is taken');
}

// What the list offers is what the save's own check lets through.
function test_erp_receipt_till_list_agrees_with_the_save()
{
	foreach (array(true, false) as $fx_on) {
		foreach (array('USD', 'EUR', 'GBP', 'JPY') as $currency) {
			$taken = array();

			foreach (erp_receipt_till_list_tills() as $till) {
				if ((!$fx_on && ($currency === 'USD')) || (erp_receipt_till_currency_refusal($till['currency'], $currency, 'USD', $fx_on) === '')) {
					$taken[] = $till['id'];
				}
			}

			pg_assert_same($taken, erp_receipt_till_list_ids($currency, 'USD', $fx_on), $currency . ($fx_on ? ' on' : ' off'));
		}
	}
}

function test_erp_receipt_no_till_hint_names_the_currency_and_the_way()
{
	$open = erp_receipt_no_till_hint('EUR', true, true, 'welcome.php#settings/accounting/pgset-erp', true);
	pg_assert_contains(h(lang(array('string' => 'No till or bank account is kept in {var:1} yet.', 'vars' => 'EUR'))), $open, 'the sentence');
	pg_assert_contains('href="add_erp_till.php?currency=EUR"', $open, 'the way opens one in that currency');

	$off = erp_receipt_no_till_hint('EUR', false, false, 'welcome.php#settings/accounting/pgset-erp');
	pg_assert_contains(h(lang(array('string' => 'No till or bank account is kept in {var:1}. Switch foreign currencies on in Site Settings › Accounting › Foreign currency to open one.', 'vars' => 'EUR'))), $off, 'the switch comes first');
	pg_assert_contains('href="welcome.php#settings/accounting/pgset-erp"', $off, 'with the way to it');
	pg_assert_same(false, strpos($off, 'add_erp_till.php'), 'a till in it cannot be opened yet');

	$unused = erp_receipt_no_till_hint('EUR', true, false, '');
	pg_assert_contains(h(lang(array('string' => '{var:1} is not among the ERP\'s foreign currencies. Choose it in Site Settings › Accounting › Foreign currency to record money in it.', 'vars' => 'EUR'))), $unused, 'the currency is not used');
	pg_assert_same(false, strpos($unused, 'href='), 'no way for a person the settings are closed to');
}

// The screen asks both, and prints no list that holds nothing.
function test_erp_receipt_screen_asks_the_till_list()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_receipt.php');

	pg_assert_contains('erp_receipt_tills_offered(', $source, 'the list');
	pg_assert_contains('erp_receipt_no_till_hint(', $source, 'the sentence');
}
