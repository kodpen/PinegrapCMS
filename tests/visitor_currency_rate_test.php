<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A visitor's chosen currency is used only while it has an exchange rate
 * above zero: a rate of 0 (a row kept hidden from the pickers, or a rate
 * the feeds rounded away) showed every price as 0.00 and stopped donation
 * pages, which divide the typed amount by that rate.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_visitor_currency_row_keeps_a_currency_with_a_rate()
{
	$row = array('id' => '3', 'code' => 'EUR', 'symbol' => '&euro;', 'exchange_rate' => '0.02650');

	pg_assert_same($row, pg_visitor_currency_row($row));
}

function test_visitor_currency_row_drops_a_zero_rate()
{
	pg_assert_same(array(), pg_visitor_currency_row(array('id' => '4', 'code' => 'GBP', 'symbol' => '&pound;', 'exchange_rate' => '0.00000')));
	pg_assert_same(array(), pg_visitor_currency_row(array('id' => '4', 'code' => 'GBP', 'symbol' => '&pound;', 'exchange_rate' => '0')));
}

function test_visitor_currency_row_drops_a_negative_or_missing_rate()
{
	pg_assert_same(array(), pg_visitor_currency_row(array('id' => '5', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => '-1')));
	pg_assert_same(array(), pg_visitor_currency_row(array('id' => '5', 'code' => 'USD', 'symbol' => '$')));
	pg_assert_same(array(), pg_visitor_currency_row(array('id' => '5', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => 'abc')));
}

function test_visitor_currency_row_drops_no_row()
{
	pg_assert_same(array(), pg_visitor_currency_row(false));
	pg_assert_same(array(), pg_visitor_currency_row(''));
	pg_assert_same(array(), pg_visitor_currency_row(array('id' => '', 'code' => 'EUR', 'exchange_rate' => '1')));
}

function test_init_reads_the_visitor_currency_through_the_rate_check()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/init.php');

	pg_assert_true(strpos($source, '$visitor_currency = pg_visitor_currency_row(db_item(') !== false, 'init.php passes the visitor currency row through pg_visitor_currency_row()');
}

// A pick is kept only when the site offers a choice and the currency can be
// used: before, update_currency.php stored any posted id and wrote its code
// on the cart's order and the visitor, also with markets on (the picker is
// hidden, the market's currency prices the cart) or for a currency with a
// rate of 0, so the order read "EUR" while it was shown and charged in
// another currency.
function test_visitor_currency_choice_needs_the_picker_and_a_rate()
{
	$row = array('id' => '3', 'code' => 'EUR', 'symbol' => '&euro;', 'exchange_rate' => '0.02650');

	pg_assert_same($row, pg_visitor_currency_choice($row, true));
	pg_assert_same(array(), pg_visitor_currency_choice($row, false), 'no picker on the site');
	pg_assert_same(array(), pg_visitor_currency_choice(array_merge($row, array('exchange_rate' => '0.00000')), true), 'a rate of 0');
	pg_assert_same(array(), pg_visitor_currency_choice(false, true), 'no such currency');
}

function test_update_currency_keeps_only_a_usable_choice()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_currency.php');

	pg_assert_contains('pg_visitor_currency_choice(', $source, 'the pick goes through the check');
	pg_assert_contains('pg_currency_choice_shown()', $source, 'the site must offer the picker');
	pg_assert_true(strpos($source, "\$_SESSION['ecommerce']['currency_id'] = \$_REQUEST['currency_id'];") === false, 'the posted id is not stored unchecked');
}
