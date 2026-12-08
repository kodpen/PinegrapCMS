<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the e-Fatura threshold warning (includes/erp/efatura_threshold.php):
 * how the year's gross sales are weighed against the internet-sale and the
 * general threshold, and when the move to e-Fatura falls due.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/efatura_threshold.php');

// 500 Bin TL and 3 Milyon TL in kurus.
function erp_efatura_threshold_test_limits()
{
	return array('web' => 50000000, 'general' => 300000000);
}

// Well under both: one row each, nothing to warn about.
function test_erp_efatura_threshold_below()
{
	$rows = erp_efatura_threshold_rows(array('web' => 10000000, 'all' => 12000000), erp_efatura_threshold_test_limits(), 2026);

	pg_assert_same(2, count($rows));
	pg_assert_same('web', $rows[0]['key']);
	pg_assert_same('below', $rows[0]['state']);
	pg_assert_same(20, $rows[0]['share']);
	pg_assert_same('general', $rows[1]['key']);
	pg_assert_same('below', $rows[1]['state']);
	pg_assert_same(4, $rows[1]['share']);
	pg_assert_same('below', erp_efatura_threshold_worst($rows));
}

// Four fifths of a threshold is near; a kurus less is not.
function test_erp_efatura_threshold_near()
{
	$limits = erp_efatura_threshold_test_limits();

	$rows = erp_efatura_threshold_rows(array('web' => 40000000, 'all' => 40000000), $limits, 2026);
	pg_assert_same('near', $rows[0]['state']);
	pg_assert_same('below', $rows[1]['state']);
	pg_assert_same('near', erp_efatura_threshold_worst($rows));

	$rows = erp_efatura_threshold_rows(array('web' => 39999999, 'all' => 39999999), $limits, 2026);
	pg_assert_same('below', $rows[0]['state']);
	pg_assert_same(79, $rows[0]['share']);
}

// The threshold itself counts as reached ("500 Bin TL or more"), and the move
// falls due on the first day of the seventh month of the next year.
function test_erp_efatura_threshold_reached_and_deadline()
{
	$rows = erp_efatura_threshold_rows(array('web' => 50000000, 'all' => 310000000), erp_efatura_threshold_test_limits(), 2026);

	pg_assert_same('reached', $rows[0]['state']);
	pg_assert_same('reached', $rows[1]['state']);
	pg_assert_same('2027-07-01', $rows[0]['deadline']);
	pg_assert_same('2027-07-01', $rows[1]['deadline']);
	pg_assert_same(103, $rows[1]['share']);
	pg_assert_same('reached', erp_efatura_threshold_worst($rows));

	$rows = erp_efatura_threshold_rows(array('web' => 49999999, 'all' => 49999999), erp_efatura_threshold_test_limits(), 2026);
	pg_assert_same('near', $rows[0]['state']);
}

// A threshold of 0 is switched off and gets no row; with both off there is
// nothing to say.
function test_erp_efatura_threshold_off()
{
	$rows = erp_efatura_threshold_rows(array('web' => 90000000, 'all' => 90000000), array('web' => 0, 'general' => 300000000), 2026);

	pg_assert_same(1, count($rows));
	pg_assert_same('general', $rows[0]['key']);

	$rows = erp_efatura_threshold_rows(array('web' => 90000000, 'all' => 90000000), array('web' => 0, 'general' => -5), 2026);
	pg_assert_same(array(), $rows);
	pg_assert_same('', erp_efatura_threshold_worst($rows));
}

// Values as the database hands them back (strings, a missing key) are read
// as whole kurus, and a negative sum (refunds larger than sales) as nothing.
function test_erp_efatura_threshold_reads_database_values()
{
	$rows = erp_efatura_threshold_rows(array('web' => '50000000'), array('web' => '50000000', 'general' => '300000000'), '2026');

	pg_assert_same('reached', $rows[0]['state']);
	pg_assert_same(0, $rows[1]['sales']);
	pg_assert_same('below', $rows[1]['state']);
	pg_assert_same('2027-07-01', $rows[0]['deadline']);

	$rows = erp_efatura_threshold_rows(array('web' => -100, 'all' => -100), erp_efatura_threshold_test_limits(), 2026);
	pg_assert_same(0, $rows[0]['sales']);
	pg_assert_same(0, $rows[0]['share']);
}

// An order charged in another currency (a marketplace order, a market's cart)
// keeps its amounts in that currency: the year's sum takes it in base units
// at the order's own rate, never its foreign figure as if it were base.
function test_erp_efatura_threshold_sale_in_base_currency()
{
	$sql = erp_efatura_threshold_sale_sql('TRY', true);

	pg_assert_contains("orders.charged_currency IN ('', 'TRY')", $sql);
	pg_assert_contains('* orders.charged_rate', $sql);
	pg_assert_contains('orders.total', $sql);

	// Before the currency columns every order is base, as it was.
	pg_assert_false(strpos(erp_efatura_threshold_sale_sql('TRY', false), 'charged_rate') !== false);
}

// The gift card part of a sale is what the cards really gave
// (applied_gift_cards.amount), never orders.gift_card_discount, which keeps
// what was asked of a card whose redemption failed at checkout.
function test_erp_efatura_threshold_sale_counts_redeemed_gift_cards()
{
	$sql = erp_efatura_threshold_sale_sql('TRY', true);

	pg_assert_contains(pg_order_gift_card_redeemed_sql('orders.id'), $sql);
	pg_assert_false(strpos($sql, 'gift_card_discount') !== false);
}

// Gross sales are counted without VAT: each order's tax comes off its total,
// inside the base-currency conversion so a foreign order's tax is taken at
// the same rate. A NULL tax (old orders) counts as none.
function test_erp_efatura_threshold_sale_without_vat()
{
	$sql = erp_efatura_threshold_sale_sql('TRY', true);

	pg_assert_contains('- CAST(COALESCE(orders.tax, 0) AS SIGNED)', $sql);
	pg_assert_contains('THEN ROUND(((orders.total', $sql);
	pg_assert_contains('COALESCE(orders.tax, 0) AS SIGNED))) * orders.charged_rate', $sql);
	pg_assert_contains('- CAST(COALESCE(orders.tax, 0) AS SIGNED)', erp_efatura_threshold_sale_sql('TRY', false));
}

// Sales of both years, as erp_efatura_threshold_sales() returns them: 2026
// reached the internet threshold, 2027 is near it.
function erp_efatura_threshold_test_two_years()
{
	return array(
		2026 => array('web' => 60000000, 'all' => 250000000),
		2027 => array('web' => 45000000, 'all' => 46000000),
	);
}

// On 31 December only the year itself is weighed.
function test_erp_efatura_threshold_day_rows_31_december()
{
	pg_assert_same(array(2026), erp_efatura_threshold_years('2026-12-31'));

	$rows = erp_efatura_threshold_day_rows(erp_efatura_threshold_test_two_years(), erp_efatura_threshold_test_limits(), '2026-12-31');

	pg_assert_same(2, count($rows));
	pg_assert_same('reached', $rows[0]['state']);
	pg_assert_same(2026, $rows[0]['year']);
	pg_assert_same('2027-07-01', $rows[0]['deadline']);
	pg_assert_same('near', $rows[1]['state']);
}

// On 1 January a threshold reached last year stays red with its own row,
// year and deadline; last year's near one is gone, the new year is weighed
// beside it.
function test_erp_efatura_threshold_day_rows_1_january()
{
	pg_assert_same(array(2026, 2027), erp_efatura_threshold_years('2027-01-01'));

	$rows = erp_efatura_threshold_day_rows(erp_efatura_threshold_test_two_years(), erp_efatura_threshold_test_limits(), '2027-01-01');

	pg_assert_same(3, count($rows));
	pg_assert_same(2026, $rows[0]['year']);
	pg_assert_same('web', $rows[0]['key']);
	pg_assert_same('reached', $rows[0]['state']);
	pg_assert_same('2027-07-01', $rows[0]['deadline']);
	pg_assert_same(2027, $rows[1]['year']);
	pg_assert_same('near', $rows[1]['state']);
	pg_assert_same('2028-07-01', $rows[1]['deadline']);
	pg_assert_same('below', $rows[2]['state']);
	pg_assert_same('reached', erp_efatura_threshold_worst($rows));
}

// 30 June is the last day the year before is weighed; from 1 July it is gone.
function test_erp_efatura_threshold_day_rows_30_june_and_1_july()
{
	$rows = erp_efatura_threshold_day_rows(erp_efatura_threshold_test_two_years(), erp_efatura_threshold_test_limits(), '2027-06-30');
	pg_assert_same(2026, $rows[0]['year']);
	pg_assert_same('reached', erp_efatura_threshold_worst($rows));

	pg_assert_same(array(2027), erp_efatura_threshold_years('2027-07-01'));

	$rows = erp_efatura_threshold_day_rows(erp_efatura_threshold_test_two_years(), erp_efatura_threshold_test_limits(), '2027-07-01');
	pg_assert_same(2, count($rows));
	pg_assert_same(2027, $rows[0]['year']);
	pg_assert_same('near', erp_efatura_threshold_worst($rows));
}

// A year before with nothing read (no sums) and a store that set both
// thresholds to 0 show nothing.
function test_erp_efatura_threshold_day_rows_missing_and_off()
{
	$rows = erp_efatura_threshold_day_rows(array(2027 => array('web' => 1, 'all' => 1)), erp_efatura_threshold_test_limits(), '2027-03-01');
	pg_assert_same(2, count($rows));
	pg_assert_same(2027, $rows[0]['year']);

	$rows = erp_efatura_threshold_day_rows(erp_efatura_threshold_test_two_years(), array('web' => 0, 'general' => 0), '2027-03-01');
	pg_assert_same(array(), $rows);
}

// A year's cached sums serve for a day, but last year's sums read before the
// year was over miss its last hours: on 1 January they are read again, so a
// threshold crossed on the evening of 31 December turns the tile red at once.
function test_erp_efatura_threshold_cache_fresh()
{
	$entry = function ($at) {
		return array('at' => $at, 'sales' => array('web' => 1, 'all' => 1));
	};
	$dec31 = mktime(18, 0, 0, 12, 31, 2026);
	$jan1 = mktime(9, 0, 0, 1, 1, 2027);

	// This year, read a few hours ago: kept; a day old: read again.
	pg_assert_true(erp_efatura_threshold_cache_fresh($entry($dec31 - 3600), 2026, 2026, $dec31));
	pg_assert_false(erp_efatura_threshold_cache_fresh($entry($dec31 - 86400), 2026, 2026, $dec31));

	// Last year read on its last evening: stale on 1 January.
	pg_assert_false(erp_efatura_threshold_cache_fresh($entry($dec31), 2026, 2027, $jan1));

	// Last year read after it ended: kept for the day.
	pg_assert_true(erp_efatura_threshold_cache_fresh($entry($jan1 - 60), 2026, 2027, $jan1));

	// No sums, or a read stamped in the future (a clock set back): read again.
	pg_assert_false(erp_efatura_threshold_cache_fresh(array('at' => $jan1), 2027, 2027, $jan1));
	pg_assert_false(erp_efatura_threshold_cache_fresh(null, 2027, 2027, $jan1));
	pg_assert_false(erp_efatura_threshold_cache_fresh($entry($jan1 + 7200), 2027, 2027, $jan1));
}
