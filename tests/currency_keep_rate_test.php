<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A currency whose rate is kept (currencies.keep_rate): the rate update
 * neither asks for it nor writes it, the base has no such switch, and a site
 * whose database does not have the column yet saves as before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/source_reader.php';

require_once PG_FUNCTIONS_DIR . '/includes/fn/list_table.php';
require_once PG_FUNCTIONS_DIR . '/includes/forms/currency_form.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/currency_list_edit.php';

foreach (array('DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $currency_keep_test_name => $currency_keep_test_value) {
	if (!defined($currency_keep_test_name)) {
		define($currency_keep_test_name, $currency_keep_test_value);
	}
}

function pg_test_currency_keep_row(array $over = array())
{
	return $over + array('id' => 4, 'name' => 'Dong', 'base' => '0', 'code' => 'VND', 'symbol' => '&#8363;', 'exchange_rate' => '25000.00000000', 'keep_rate' => '1');
}

// A shop in the United States keeps its own rate for dongs: the update asks
// for the euro alone, also when the accounting names the dong too.
function test_currency_keep_rate_is_not_asked_for()
{
	pg_assert_same(array('EUR', 'GBP'), pg_store_currency_rates_wanted(array('USD', 'EUR', 'VND'), 'VND,GBP', 'USD', array('VND')));
	pg_assert_same(array('EUR', 'VND', 'GBP'), pg_store_currency_rates_wanted(array('USD', 'EUR', 'VND'), 'VND,GBP', 'USD'), 'none kept: every one, as before');
	pg_assert_same(array(), pg_store_currency_rates_wanted(array('USD', 'VND'), '', 'USD', array('VND')), 'all kept: nothing to ask');
}

function test_currency_keep_rate_of_a_row()
{
	pg_assert_true(pg_store_currency_rate_kept(pg_test_currency_keep_row()));
	pg_assert_false(pg_store_currency_rate_kept(pg_test_currency_keep_row(array('keep_rate' => '0'))));
	pg_assert_false(pg_store_currency_rate_kept(pg_test_currency_keep_row(array('base' => '1'))), 'the base is always 1');
	pg_assert_false(pg_store_currency_rate_kept(array('base' => '0', 'code' => 'VND')), 'a database without the column');
}

// What a save writes: nothing before the column is there, the switch as it
// stands when it was not sent, and never a switch on the base.
function test_currency_keep_rate_in_a_save()
{
	$values = array('name' => 'Dong', 'code' => 'VND', 'symbol' => '', 'exchange_rate' => '25000.00000000', 'base' => 0);

	pg_assert_same($values, pg_store_currency_keep_values($values, true), 'not sent: left as it stands');
	pg_assert_same(1, pg_store_currency_keep_values($values + array('keep_rate' => '1'), true)['keep_rate']);
	pg_assert_same(0, pg_store_currency_keep_values($values + array('keep_rate' => ''), true)['keep_rate']);
	pg_assert_same($values, pg_store_currency_keep_values($values + array('keep_rate' => 1), false), 'no column yet');
	pg_assert_same(0, pg_store_currency_keep_values(array('base' => 1, 'keep_rate' => 1) + $values, true)['keep_rate'], 'the base has none');
	pg_assert_same(0, pg_store_currency_keep_values(array('base' => 1) + $values, true)['keep_rate'], 'a currency made the base loses it');

	list($sets, $row) = pg_store_currency_update_sets($values + array('keep_rate' => 1), array('exchange_rate', 'base'));
	pg_assert_same(array('name = ?', 'code = ?', 'symbol = ?', 'keep_rate = ?'), $sets);
	pg_assert_same(1, $row[3]);
}

// The switch may go on while the feeds are being asked: the kept ones are
// read again once the lock is held, before a rate is written.
function test_currency_keep_rate_is_read_again_before_the_rates_are_written()
{
	$refresh = pg_test_function_source('pg_store_currency_rates_refresh');
	$lock = strpos($refresh, 'pg_base_move_lock()');

	pg_assert_true(strpos($refresh, 'pg_store_currency_rates_kept()') < $lock, 'before the feeds are asked');
	pg_assert_true(strrpos($refresh, 'pg_store_currency_rates_kept()') > $lock, 'and under the lock');
	pg_assert_contains('pg_store_currency_kept_rate_dated(', $refresh, 'the history the ERP reads holds the kept rate');
}

function test_currency_keep_rate_on_the_list()
{
	$fields = pg_currency_edit_columns();
	$cells = pg_currency_list_cells(pg_test_currency_keep_row(array('kept_day' => '2026-12-05')), $fields, 'USD');

	pg_assert_contains(h(pg_currency_list_kept_text('2026-12-05')), $cells['exchange_rate']['html'], 'the rate says that it is kept, and of which day it is');
	pg_assert_contains(h(lang('Kept by hand')), pg_currency_list_cells(pg_test_currency_keep_row(), $fields, 'USD')['exchange_rate']['html'], 'no day stored');
	pg_assert_true(strpos(pg_currency_list_cells(pg_test_currency_keep_row(array('keep_rate' => '0')), $fields, 'USD')['exchange_rate']['html'], lang('Kept by hand')) === false, 'nothing at a rate the update writes');

	$base = pg_test_currency_keep_row(array('base' => '1', 'keep_rate' => '0'));
	pg_assert_false(isset(pg_currency_list_cells($base, $fields, 'VND')['keep_rate']['attributes']['data-pg-edit']), 'the base has no switch');
	pg_assert_false(pg_currency_quick_change($base, 'keep_rate', '1')['ok']);
	pg_assert_same(1, pg_currency_quick_change(pg_test_currency_keep_row(array('keep_rate' => '0')), 'keep_rate', '1')['values']['keep_rate']);
	pg_assert_false(isset(pg_currency_quick_change(pg_test_currency_keep_row(), 'name', 'Dong')['values']['keep_rate']), 'another box leaves the switch');

	pg_assert_false(isset(pg_currency_edit_columns(false)['keep_rate']) || isset(pg_currency_list_columns(true, false)['keep_rate']), 'no column before the update has reached the site');
}
