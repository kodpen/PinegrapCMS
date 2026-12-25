<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An exchange rate set by hand counts everywhere from that day on: the dated
 * history the documents and the marketplace prices read gets it too, and the
 * next refresh comes after it.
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

require_once PG_FUNCTIONS_DIR . '/includes/erp/fx.php';

function test_exchange_rate_by_hand_moved_only_when_the_rate_did()
{
	$before = array('code' => 'EUR', 'exchange_rate' => '0.02000000', 'base' => 0);

	pg_assert_true(pg_store_currency_rate_by_hand($before, 'EUR', '0.0175', 0), 'another rate');
	pg_assert_true(!pg_store_currency_rate_by_hand($before, 'eur', '0.02', 0), 'the same one saved with a new name');
	pg_assert_true(pg_store_currency_rate_by_hand($before, 'GBP', '0.02', 0), 'the rate is another currency\'s now');
	pg_assert_true(pg_store_currency_rate_by_hand(null, 'EUR', '0.02', 0), 'a new currency');
	pg_assert_true(!pg_store_currency_rate_by_hand($before, 'EUR', '1', 1), 'the base has none');
	pg_assert_true(!pg_store_currency_rate_by_hand($before, 'EUR', '0', 0), 'nor a rate of zero');
}

// The feed's last day is often before the day the rate was typed on: kept
// under its own day the refreshed rate stood behind the typed one, and the
// documents went on with that while the shop sold at the new rate.
function test_exchange_rate_by_hand_gives_way_to_a_later_refresh()
{
	pg_assert_same('2026-12-23', pg_currency_rate_refresh_day('2026-12-23', '', '2026-12-24'), 'none typed: the feed\'s day');
	pg_assert_same('2026-12-24', pg_currency_rate_refresh_day('2026-12-23', '2026-12-24', '2026-12-24'), 'typed today');
	pg_assert_same('2026-12-25', pg_currency_rate_refresh_day('2026-12-24', '2026-12-24', '2026-12-25'), 'typed yesterday: its day keeps it');
	pg_assert_same('2026-12-25', pg_currency_rate_refresh_day('2026-12-25', '2026-12-24', '2026-12-26'), 'typed before the feed\'s day');
}

function test_exchange_rate_by_hand_reaches_history_and_supplier_feeds()
{
	$save = pg_test_function_source('pg_store_currency_save');
	pg_assert_contains('pg_store_currency_rate_by_hand(', $save);
	pg_assert_contains('pg_store_currency_rate_by_hand_keep(', $save);

	$keep = pg_test_function_source('pg_store_currency_rate_by_hand_keep');
	pg_assert_contains("1 / (float) \$rate, 'store')", $keep, 'base units per unit, as the history counts');
	pg_assert_contains('pg_supplier_feed_rates_note(', $keep);

	pg_assert_contains('pg_currency_rate_refresh_day(', pg_test_function_source('pg_store_currency_rates_refresh'));
}

function test_exchange_rate_by_hand_is_a_recorded_rate_with_a_name()
{
	pg_assert_true(erp_fx_rate_source_recorded('store'), 'a document moved to another day follows');
	pg_assert_same(lang('Set in Currencies'), erp_fx_rate_source_label('store'));
}
