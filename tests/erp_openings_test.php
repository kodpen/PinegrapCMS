<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the opening balances screen (includes/fn/erp_openings.php): what
 * the typed rows book, which rows are refused, and the day the form starts on.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/account_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');

function _erp_openings_read_test($posted, $rate = false)
{
	return erp_openings_read($posted, array(
		7 => array('id' => 7, 'title' => 'Oak Ltd', 'currency' => 'USD'),
		9 => array('id' => 9, 'title' => 'Euro Wood', 'currency' => 'EUR'),
	), '2026-06-30', 'USD', function ($currency, $date) use ($rate) {
		return $rate;
	});
}

// The side chosen gives the sign; an empty or a zero row books nothing.
function test_erp_openings_read_takes_the_side_and_skips_empty_rows()
{
	$read = _erp_openings_read_test(array(7 => array('side' => 'credit', 'amount' => '1.234,50')));
	pg_assert_same(array(), $read['errors']);
	pg_assert_same(1, count($read['entries']));
	pg_assert_same(-123450, $read['entries'][0]['amount'], 'you owe them: negative');
	pg_assert_same('base', $read['entries'][0]['exchange_rate_source']);
	pg_assert_same('2026-06-30', $read['entries'][0]['doc_date']);

	$read = _erp_openings_read_test(array(7 => array('side' => 'debit', 'amount' => '50')));
	pg_assert_same(5000, $read['entries'][0]['amount'], 'they owe you: positive');

	$read = _erp_openings_read_test(array(7 => array('side' => 'debit', 'amount' => ' '), 9 => array('side' => 'debit', 'amount' => '0')));
	pg_assert_same(array(), $read['entries']);
	pg_assert_same(array(), $read['errors'], 'a row left empty asks for no rate');
}

// A wrong figure, a sign, an account that is not on the list.
function test_erp_openings_read_refuses_what_it_cannot_book()
{
	$read = _erp_openings_read_test(array(7 => array('side' => 'debit', 'amount' => 'ten')));
	pg_assert_same('amount', $read['errors'][7]['field']);
	$read = _erp_openings_read_test(array(7 => array('side' => 'debit', 'amount' => '-10')));
	pg_assert_same('amount', $read['errors'][7]['field'], 'the side says who owes, not a minus sign');
	$read = _erp_openings_read_test(array(7 => array('side' => 'debit', 'amount' => '99999999999999999')));
	pg_assert_same('amount', $read['errors'][7]['field'], 'too large');
	$read = _erp_openings_read_test(array(8 => array('side' => 'debit', 'amount' => '10')));
	pg_assert_same('account', $read['errors'][8]['field'], 'opened meanwhile by somebody else');
	$read = _erp_openings_read_test(array(7 => 'x'));
	pg_assert_same(array(), $read['entries']);
}

// A foreign account: the recorded rate, or the typed one where there is none.
function test_erp_openings_read_foreign_account_rate()
{
	$recorded = array('rate' => 1.1, 'rate_date' => '2026-06-29', 'source' => 'ecb');
	$row = array('side' => 'credit', 'amount' => '2000');

	$read = _erp_openings_read_test(array(9 => $row), $recorded);
	pg_assert_same(1.1, $read['entries'][0]['exchange_rate']);
	pg_assert_same('2026-06-29', $read['entries'][0]['exchange_rate_date']);

	$read = _erp_openings_read_test(array(9 => $row));
	pg_assert_same('rate', $read['errors'][9]['field'], 'no rate known and none typed');

	$read = _erp_openings_read_test(array(9 => $row + array('rate' => '1,08')));
	pg_assert_same(array(), $read['errors']);
	pg_assert_same(1.08, $read['entries'][0]['exchange_rate']);
	pg_assert_same('manual', $read['entries'][0]['exchange_rate_source']);

	$read = _erp_openings_read_test(array(9 => $row + array('rate' => '1,5,0')), $recorded);
	pg_assert_same('rate', $read['errors'][9]['field']);
}

// The form starts on the day the last openings were booked, never inside the lock.
function test_erp_openings_start_date()
{
	pg_assert_same('2026-12-23', erp_openings_start_date('', '', '2026-12-23'));
	pg_assert_same('2026-06-30', erp_openings_start_date('2026-06-30', '', '2026-12-23'));
	pg_assert_same('2026-07-01', erp_openings_start_date('2026-06-30', '2026-06-30', '2026-12-23'));
	pg_assert_same('2026-12-23', erp_openings_start_date('', '2026-06-30', '2026-12-23'));
}

// Opening costs: what is written, cleared, left alone and refused.
function test_erp_openings_costs_read()
{
	$products = array(
		3 => array('product_id' => 3, 'avg_cost' => null),
		4 => array('product_id' => 4, 'avg_cost' => '1250'),
	);
	$read = erp_openings_costs_read(array(3 => '7.50', 4 => '12.50'), $products);
	pg_assert_same(array(3 => '7.5'), $read['costs'], 'an unchanged cost is not written again');
	pg_assert_same(array(), $read['errors']);
	$read = erp_openings_costs_read(array(3 => '', 4 => ''), $products);
	pg_assert_same(array(4 => '0'), $read['costs'], 'an emptied box takes the cost away');
	$read = erp_openings_costs_read(array(3 => 'x', 4 => '-1', 9 => '5'), $products);
	pg_assert_same(array(), $read['costs']);
	pg_assert_same(array(3, 4), array_keys($read['errors']), 'a product bought meanwhile keeps its purchase cost');
	pg_assert_same(array('costs' => array(), 'errors' => array()), erp_openings_costs_read('x', $products));
}

// The uncosted note asked for a purchase invoice of goods bought before the
// books began; it names the screen that takes their cost.
function test_erp_openings_costs_reached_from_stock()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_stock.php');
	pg_assert_contains('erp_stock.php?view=costs', $screen);
	pg_assert_true(strpos($screen, 'a purchase invoice gives them one.') === false);
}

// Add Account said "enter the rate" for a day with no recorded one and has
// no box for it; the refusal names the screen that has.
function test_erp_openings_add_account_names_where_the_rate_is_typed()
{
	$recorded = array('rate' => 1.1, 'rate_date' => '2026-06-29', 'source' => 'ecb');
	pg_assert_same('ecb', erp_openings_rate('1.1', $recorded, 'EUR', '2026-06-30')['source'], 'the recorded figure typed again');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_account.php');
	pg_assert_true(strpos($screen, 'or enter the rate.') === false, 'no box on this screen');
	pg_assert_contains('under Accounts, Opening balances, where a rate can be typed.', $screen);
}

// An order placed on or before the day of its customer's opening balance may
// already be in that balance.
function test_erp_openings_order_older_than_the_opening()
{
	$openings = array('account' => array(5 => '2026-06-30'), 'contact' => array(12 => '2026-06-30'));
	$may = mktime(12, 0, 0, 5, 10, 2026);
	$july = mktime(0, 30, 0, 7, 1, 2026);

	pg_assert_same('2026-06-30', erp_opening_covers_order(array('erp_account_id' => 5, 'contact_id' => 0, 'order_date' => $may), $openings));
	pg_assert_same('2026-06-30', erp_opening_covers_order(array('erp_account_id' => 0, 'contact_id' => 12, 'order_date' => $may), $openings));
	pg_assert_same('2026-06-30', erp_opening_covers_order(array('contact_id' => 12, 'order_date' => mktime(23, 59, 0, 6, 30, 2026)), $openings), 'the day itself');
	pg_assert_same('', erp_opening_covers_order(array('contact_id' => 12, 'order_date' => $july), $openings));
	pg_assert_same('', erp_opening_covers_order(array('erp_account_id' => 6, 'contact_id' => 12, 'order_date' => $may), $openings), 'the account named on the order wins');
	pg_assert_same('', erp_opening_covers_order(array('contact_id' => 0, 'order_date' => $may), array('account' => array(), 'contact' => array())));

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_invoice.php');
	pg_assert_same(2, substr_count($screen, 'erp_opening_covers_order('), 'marked in the picker and said on the invoice');
}

// Aging counts invoices only: an opening balance is named under the report,
// each on its own side.
function test_erp_openings_aging_note()
{
	pg_assert_same('', erp_openings_aging_note(0, 0, 'sales'));
	pg_assert_contains('erp_accounts.php', erp_openings_aging_note(3, 3, 'sales'));
	pg_assert_true(erp_openings_aging_note(3, 3, 'sales') !== erp_openings_aging_note(3, 3, 'purchase'));
	pg_assert_contains('erp_openings_aging_note(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_aging.php'));
}
