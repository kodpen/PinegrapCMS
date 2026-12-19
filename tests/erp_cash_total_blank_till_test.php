<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ERP dashboard's cash total (erp_aging_cash_split(), includes/erp/aging.php)
 * and the cash flow report's in_base flag (erp_till_in_base()): with foreign
 * currency on, a till made before foreign currency has a blank currency and
 * holds the store currency, so it is added in; a till in another currency is
 * still left out.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/aging.php');

function erp_cash_total_blank_till_rows()
{
	return array(
		array('id' => 1, 'currency' => '', 'balance' => 10000),
		array('id' => 2, 'currency' => 'TRY', 'balance' => 2500),
		array('id' => 3, 'currency' => 'USD', 'balance' => 700),
		array('id' => 4, 'currency' => ' try ', 'balance' => 5),
	);
}

// Foreign currency on: the blank till is in the store currency and added in.
function test_erp_cash_total_adds_a_blank_till_with_foreign_currency_on()
{
	$cash = erp_aging_cash_split(erp_cash_total_blank_till_rows(), 'TRY', true);

	pg_assert_same(12505, $cash['total'], 'blank, TRY and padded try tills are summed');
	pg_assert_same(array(1, 2, 4), array_column($cash['tills'], 'id'), 'tills added in');
	pg_assert_same(array(3), array_column($cash['foreign'], 'id'), 'only the USD till is left out');
}

// Foreign currency off: every till is added in, as before.
function test_erp_cash_total_adds_every_till_with_foreign_currency_off()
{
	$cash = erp_aging_cash_split(erp_cash_total_blank_till_rows(), 'TRY', false);

	pg_assert_same(13205, $cash['total'], 'all tills summed');
	pg_assert_same(array(), $cash['foreign'], 'nothing left out');
}

function test_erp_till_in_base_reads_a_blank_till_as_the_base()
{
	pg_assert_same(true, erp_till_in_base('', 'TRY', true), 'blank till is base');
	pg_assert_same(true, erp_till_in_base(null, 'TRY', true), 'missing currency is base');
	pg_assert_same(true, erp_till_in_base('try', 'TRY', true), 'case does not matter');
	pg_assert_same(false, erp_till_in_base('USD', 'TRY', true), 'another currency is not');
	pg_assert_same(true, erp_till_in_base('USD', 'TRY', false), 'foreign currency off adds every till');
}
