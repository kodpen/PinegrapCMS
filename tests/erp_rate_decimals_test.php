<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP exchange rates keep eight decimals. A weak currency against a strong
 * home currency (IDR in USD, 0.00006130) was written, printed and compared
 * at six, so 100,000,000 IDR came to 6,100.00 USD instead of 6,130.00.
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

function test_erp_rate_text_writes_eight_decimals()
{
	pg_assert_same('0.00006130', erp_rate_text(0.0000613), 'a weak currency\'s rate is written whole');
	pg_assert_same('34.50000000', erp_rate_text(34.5));
	pg_assert_same('0.00006130', erp_rate_text('0.0000613'), 'a stored string');
	pg_assert_same(false, strpos(erp_rate_text(0.0000613), 'E'), 'never the scientific form of a float cast');
}

function test_erp_rate_text_converts_the_issue_example()
{
	$rate = (float) erp_rate_text(0.0000613);

	pg_assert_same(613000, erp_to_base(10000000000, $rate), '100,000,000 IDR is 6,130.00 USD');
}

function test_erp_fx_rate_out_prints_up_to_eight_decimals()
{
	pg_assert_same('0.0000613', erp_fx_rate_out(0.0000613), 'every digit a weak currency\'s rate has');
	pg_assert_same('0.00006131', erp_fx_rate_out(0.00006131));
	pg_assert_same('34.5000', erp_fx_rate_out(34.5), 'four decimals as before');
	pg_assert_same('1.0000', erp_fx_rate_out(1));
	pg_assert_same('34.123456', erp_fx_rate_out(34.123456));
}

function test_erp_rate_same_compares_at_the_last_kept_decimal()
{
	pg_assert_same(true, erp_rate_same(0.0000613, '0.00006130'));
	pg_assert_same(false, erp_rate_same(0.0000613, 0.000061), 'six decimals of the rate are another rate');
	pg_assert_same(false, erp_rate_same(0.00006130, 0.00006131), 'the eighth decimal counts');
	pg_assert_same(true, erp_rate_same(34.5, 34.500000001), 'past the eighth it does not');
}

function test_erp_fx_rate_pick_tells_a_weak_currency_rate_from_a_cut_one()
{
	$recorded = array('rate' => 0.0000613, 'rate_date' => '2026-12-01', 'source' => 'frankfurter');

	$pick = erp_fx_rate_pick(0.000061, $recorded, '2026-12-02');

	pg_assert_same('manual', $pick['source'], 'a figure cut to six decimals is not the recorded rate');

	$pick = erp_fx_rate_pick(0.0000613, $recorded, '2026-12-02');

	pg_assert_same('frankfurter', $pick['source']);
	pg_assert_same('2026-12-01', $pick['rate_date']);
}
