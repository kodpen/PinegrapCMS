<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The period of the accountant's pack (erp_accountant_period()): two dates
 * are read only when both are days of the calendar. MySQL 8 refuses a query
 * that compares a DATE column with another text, and the screen ended there.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026–2027 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/accountant.php');

function test_erp_accountant_period_takes_days_of_the_calendar()
{
	pg_assert_same(array('from' => '2026-02-01', 'to' => '2026-02-28', 'error' => ''), erp_accountant_period(array('from' => '2026-02-01', 'to' => '2026-02-28')));

	foreach (array(array('2026-02-31', '2026-03-31'), array('2026-02-01', '2026-02-31'), array('2026-13-01', '2026-13-02'), array('0000-00-00', '2026-03-31')) as $dates) {
		$period = erp_accountant_period(array('from' => $dates[0], 'to' => $dates[1]));

		pg_assert_same('', $period['from'], implode(' ', $dates));
		pg_assert_true($period['error'] !== '', implode(' ', $dates) . ' is told');
	}
}

function test_erp_accountant_period_of_a_month()
{
	pg_assert_same('2026-02-28', erp_accountant_period(array('month' => '2026-02'))['to']);
}
