<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rate a saved foreign-currency form takes. A document re-opened for
 * editing shows the rate it took from the history in its rate box; saved
 * with another date, that figure was read as a rate typed by hand and the
 * document kept the old day's rate, now marked as entered by hand on the
 * new date. And the rate's source is printed in words, not as its code.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');

function test_erp_fx_rate_pick_follows_the_new_date_for_a_recorded_rate()
{
	$kept = array('rate' => 34.5, 'rate_date' => '2026-11-02', 'source' => 'frankfurter');
	$recorded = array('rate' => 36.25, 'rate_date' => '2026-12-01', 'source' => 'frankfurter');

	$pick = erp_fx_rate_pick(34.5, $recorded, '2026-12-01', $kept);

	pg_assert_same(36.25, $pick['rate'], 'the new date\'s recorded rate');
	pg_assert_same('2026-12-01', $pick['rate_date']);
	pg_assert_same('frankfurter', $pick['source']);
	pg_assert_same(false, $pick['missing']);
}

function test_erp_fx_rate_pick_keeps_a_rate_entered_by_hand()
{
	$kept = array('rate' => 34.5, 'rate_date' => '2026-11-02', 'source' => 'manual');
	$recorded = array('rate' => 36.25, 'rate_date' => '2026-12-01', 'source' => 'frankfurter');

	$pick = erp_fx_rate_pick(34.5, $recorded, '2026-12-01', $kept);

	pg_assert_same(34.5, $pick['rate']);
	pg_assert_same('manual', $pick['source']);
	pg_assert_same('2026-12-01', $pick['rate_date']);
}

function test_erp_fx_rate_pick_keeps_a_new_figure_typed_over_a_recorded_rate()
{
	$kept = array('rate' => 34.5, 'rate_date' => '2026-11-02', 'source' => 'hexarate');
	$recorded = array('rate' => 36.25, 'rate_date' => '2026-12-01', 'source' => 'frankfurter');

	$pick = erp_fx_rate_pick(35.1, $recorded, '2026-12-01', $kept);

	pg_assert_same(35.1, $pick['rate']);
	pg_assert_same('manual', $pick['source']);
}

function test_erp_fx_rate_pick_keeps_the_recorded_rate_when_the_new_date_has_none()
{
	$kept = array('rate' => 34.5, 'rate_date' => '2026-11-02', 'source' => 'frankfurter');

	$pick = erp_fx_rate_pick(34.5, false, '2020-01-01', $kept);

	pg_assert_same(34.5, $pick['rate'], 'nothing to follow: the figure stays');
	pg_assert_same('manual', $pick['source']);
	pg_assert_same(false, $pick['missing']);
}

function test_erp_fx_rate_pick_on_a_new_document()
{
	$recorded = array('rate' => 36.25, 'rate_date' => '2026-11-27', 'source' => 'frankfurter');

	$empty = erp_fx_rate_pick(0, $recorded, '2026-11-29');
	pg_assert_same(36.25, $empty['rate'], 'an empty box takes the recorded rate');
	pg_assert_same('2026-11-27', $empty['rate_date'], 'of the last day published');

	$same = erp_fx_rate_pick(36.25, $recorded, '2026-11-29');
	pg_assert_same('frankfurter', $same['source'], 'the recorded figure typed back is still the recorded rate');

	$typed = erp_fx_rate_pick(37, $recorded, '2026-11-29');
	pg_assert_same('manual', $typed['source']);
	pg_assert_same('2026-11-29', $typed['rate_date']);

	$none = erp_fx_rate_pick(0, false, '2026-11-29');
	pg_assert_same(true, $none['missing']);
	pg_assert_same(0.0, $none['rate']);
}

function test_erp_fx_rate_source_label_names_the_source()
{
	pg_assert_same('Entered by hand', erp_fx_rate_source_label('manual'));
	pg_assert_same('Sent through the API', erp_fx_rate_source_label('api'));
	pg_assert_same('Frankfurter (ECB)', erp_fx_rate_source_label('frankfurter'));
	pg_assert_same('HexaRate', erp_fx_rate_source_label('hexarate'));
	pg_assert_same('', erp_fx_rate_source_label('base'));
	pg_assert_same('', erp_fx_rate_source_label(''));
}
