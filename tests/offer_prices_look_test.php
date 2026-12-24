<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the general job's look at what the open offers charge
 * (includes/fn/offer_prices_look.php): which products changed between two
 * looks, when the feeds are built again, and that a change is told once to
 * the price history, Merchant Center, the feeds and the stored pages. The
 * look runs in a namespace whose readers and writers are the stand-ins below.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/offer_prices_look.php');

function test_offer_prices_look_changed()
{
	$sale = pg_offer_prices_look_map(array(9 => 5000.0, 7 => 16666.6), array(7 => '2026-12-25', 9 => '2026-12-25'));

	pg_assert_same(array(7 => '16667|2026-12-25', 9 => '5000|2026-12-25'), $sale);
	pg_assert_same(array(), pg_offer_prices_look_changed($sale, json_decode(json_encode($sale), true)), 'the kept copy reads as the same prices');
	pg_assert_same(array(7, 9), pg_offer_prices_look_changed(array(), $sale), 'a sale starts');
	pg_assert_same(array(7, 9), pg_offer_prices_look_changed($sale, array()), 'a sale ends');
	pg_assert_same(array(9), pg_offer_prices_look_changed($sale, array(9 => '4000|2026-12-25') + $sale), 'one price moves');
	pg_assert_same(array(9), pg_offer_prices_look_changed($sale, array(9 => '5000|2026-12-31') + $sale), 'the last day moves');
}

function test_offer_prices_look_state_of_a_broken_marker()
{
	$empty = array('prices' => array(), 'history' => false, 'feed' => 0);

	pg_assert_same($empty, pg_offer_prices_look_state(null));
	pg_assert_same($empty, pg_offer_prices_look_state(array('prices' => 'x', 'feed' => -5)));
}

function test_offer_prices_look_feed_step()
{
	$now = 1000000;

	pg_assert_same('due', pg_offer_prices_look_feed_step($now, $now - 40000, 0, $now), 'built in the night, the sale starts now');
	pg_assert_same('wait', pg_offer_prices_look_feed_step($now, $now - 60, 0, $now), 'built a minute ago');
	pg_assert_same('wait', pg_offer_prices_look_feed_step($now - 60, $now - 86400, $now + 300, $now), 'a build that runs may have read the prices before');
	pg_assert_same('done', pg_offer_prices_look_feed_step($now - 60, $now - 10, 0, $now), 'built since the change');
}

// One tick with the given kept marker and offer prices; what it told whom.
function _offer_prices_look_tick($raw, $discounted, $history = true, $feed = true, $waits = false)
{
	static $loaded = false;

	if (!$loaded) {
		$loaded = true;
		eval('namespace PgTestOfferPricesLook;
			class Calls { public static $file; public static $discounted; public static $told; public static $history; public static $feed; public static $waits; }
			function pg_base_move_waits() { return Calls::$waits; }
			function pg_offer_prices_look_marker() { return "marker"; }
			function file_get_contents($path) { return Calls::$file; }
			function file_put_contents($path, $text, $flags) { Calls::$file = $text; Calls::$told[] = "write"; }
			function pg_offer_prices_look_state($raw) { return \pg_offer_prices_look_state($raw); }
			function pg_offer_prices_look_map($prices, $ends) { return \pg_offer_prices_look_map($prices, $ends); }
			function pg_offer_prices_look_changed($before, $now) { return \pg_offer_prices_look_changed($before, $now); }
			function get_discounted_product_prices($member, &$ends) { $ends = array(); return Calls::$discounted; }
			function pg_page_cache_bump() { Calls::$told[] = "pages"; }
			function pg_merchant_requeue_products($ids) { Calls::$told[] = "google " . implode(",", $ids); }
			function pg_price_history_ready() { return true; }
			function pg_offer_prices_look_tell_history() { Calls::$told[] = "history"; return Calls::$history; }
			function pg_offer_prices_look_tell_feed($since, $now) { Calls::$told[] = "feed " . $since; return Calls::$feed; }
			' . pg_test_function_source('pg_offer_prices_look_run'));
	}

	$calls = '\PgTestOfferPricesLook\Calls';
	$calls::$file = $raw;
	$calls::$discounted = $discounted;
	$calls::$history = $history;
	$calls::$feed = $feed;
	$calls::$waits = $waits;
	$calls::$told = array();

	\PgTestOfferPricesLook\pg_offer_prices_look_run(500);

	return array($calls::$told, $calls::$file);
}

function test_offer_prices_look_tells_a_sale_once()
{
	list($told, $file) = _offer_prices_look_tick('', array(7 => 5000));
	pg_assert_same(array('pages', 'google 7', 'history', 'feed 500', 'write'), $told, 'the sale starts');

	list($told, $file) = _offer_prices_look_tick($file, array(7 => 5000));
	pg_assert_same(array(), $told, 'a quiet tick writes nothing');

	list($told, $file) = _offer_prices_look_tick($file, array());
	pg_assert_same(array('pages', 'google 7', 'history', 'feed 500', 'write'), $told, 'the sale ends');

	list($told) = _offer_prices_look_tick($file, array());
	pg_assert_same(array(), $told, 'a shop with no offer is told nothing');
}

function test_offer_prices_look_keeps_what_is_still_owed()
{
	list(, $file) = _offer_prices_look_tick('', array(7 => 5000), false, false);
	list($told, $file) = _offer_prices_look_tick($file, array(7 => 5000), true, false);
	pg_assert_same(array('history', 'feed 500', 'write'), $told, 'the history was busy, the feeds too young');

	list($told) = _offer_prices_look_tick($file, array(7 => 5000));
	pg_assert_same(array('feed 500', 'write'), $told);

	list($told) = _offer_prices_look_tick('', array(7 => 5000), true, true, true);
	pg_assert_same(array(), $told, 'nothing while the base currency moves');
}

// The look must come before the history's pass, or the end of a sale waits a
// tick more.
function test_offer_prices_look_runs_before_the_history_pass()
{
	$job = pg_test_read_source(PG_FUNCTIONS_DIR . '/job.php');
	$look = strpos($job, 'pg_offer_prices_look_run(time());');

	pg_assert_true($look !== false);
	pg_assert_true($look < strpos($job, 'if (pg_price_history_offer_pass_due())'));
}
