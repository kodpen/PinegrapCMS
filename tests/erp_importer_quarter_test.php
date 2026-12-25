<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a firm that buys abroad in foreign money and sells at home: what
 * a partly paid foreign invoice still asks for in the home currency, the
 * currency a document starts in, the prices a pick wrote when the currency
 * changes, and whose money an account's note names.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/aging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/storefront.php');

// 1,072.50 USD booked at 44.2360485 and paid but for 0.07 USD at other rates:
// the seven cents are 3.10 in the home currency, whatever the payments' rates
// did. Before, they read 746.02, and an invoice paid at higher rates read 0.
function test_erp_importer_open_part_keeps_the_booked_rate()
{
	pg_assert_same(310, erp_aging_open_base(7, 107250, 4744316, 1), 'seven cents left');
	pg_assert_same(475612, erp_aging_open_base(10398, 103983, 4756253, 1), 'a tenth left');
	pg_assert_same(4744316, erp_aging_open_base(107250, 107250, 4744316, 1), 'nothing paid: the booked total');
	pg_assert_same(4744316, erp_aging_open_base(107251, 107250, 4744316, 1), 'never more than the booked total');
	pg_assert_same(5000, erp_aging_open_base(5000, 12000, 12000, 1), 'a home currency invoice');
	pg_assert_same(0, erp_aging_open_base(0, 12000, 12000, 1), 'nothing open');
	pg_assert_same(0, erp_aging_open_base(10, 0, 0, 1), 'an invoice of 0');
}

// Whole units in a home currency without decimals; a document booked with a
// fraction before keeps hundredths.
function test_erp_importer_open_part_in_a_currency_without_decimals()
{
	pg_assert_same(1944700, erp_aging_open_base(10398, 103983, 19447800, 100), 'whole yen');
	pg_assert_same(1300, erp_aging_open_base(7, 107250, 19694200, 100));
	pg_assert_same(1944749, erp_aging_open_base(10398, 103983, 19448050, 100), 'booked with a fraction');
}

function test_erp_importer_overdue_total_reads_the_same_rule()
{
	$sql = pg_erp_overdue_amount_sql('2026-12-15');

	pg_assert_contains('i.grand_total_base * ', $sql);
	pg_assert_contains("SUM(s.amount), 0) FROM erp_settlements s WHERE s.invoice_id = i.id AND s.doc_date <= '2026-12-15'", $sql, 'what is open in its own currency');
	pg_assert_same(false, strpos($sql, 's.amount_base'), 'not the home figures of the payments');
}

// The balance of an account is the ledger's: an invoice of a paid order leaves
// it by what the ledger still holds of it, not by the figure Aging shows.
function test_erp_importer_paid_order_leaves_the_balance_by_the_ledger()
{
	$position = array('base' => -1500, 'fc' => 1000, 'other' => 0, 'currency' => 'EUR');
	$paid = array(array('currency' => 'EUR', 'exchange_rate' => 30, 'open' => 1000, 'open_base' => 30000, 'open_ledger' => -1500));

	pg_assert_same(array('base' => 0, 'fc' => 0, 'other' => 0, 'currency' => 'EUR'), erp_storefront_paid_orders_off($position, $paid, array()));
}
